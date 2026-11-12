<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\StudySet;
use App\Models\Word;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** 학습세트(20.1) — 제목 · 설명 · 난이도 · 카테고리 · 단어 목록 · 순서 · 게시 상태. 단어 순서는 드래그 앤 드롭. */
class StudySetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => StudySet::with('course:id,title', 'category:id,name')->withCount('words')
            ->when($request->query('course_id'), fn ($q, $v) => $q->where('course_id', $v))
            ->orderBy('course_id')->orderBy('sequence')->orderBy('id')->get()]);
    }

    public function show(Request $request, StudySet $studySet): JsonResponse
    {
        $studySet->load('words', 'course:id,title', 'category:id,name');
        $candidates = [];
        if ($q = trim((string) $request->query('q'))) {
            $candidates = Word::whereNotIn('id', $studySet->words->pluck('id'))
                ->where(fn ($w) => $w->where('word', 'like', "%{$q}%")->orWhere('meaning_ko', 'like', "%{$q}%"))
                ->orderBy('word')->limit(30)->get()->map(fn ($w) => $this->wordRow($w));
        }

        return response()->json([
            'study_set' => $studySet->only(['id', 'course_id', 'title', 'description', 'level', 'category_id', 'sequence', 'status']) + ['course' => $studySet->course, 'category' => $studySet->category],
            'words' => $studySet->words->map(fn ($w) => $this->wordRow($w)),
            'candidates' => $candidates,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $set = StudySet::create($this->validated($request));
        Audit::log('study_set.created', $set, null, $set->only(['title', 'status', 'course_id']));

        return response()->json(['study_set' => $set, 'message' => '학습세트를 만들었습니다.'], 201);
    }

    public function update(Request $request, StudySet $studySet): JsonResponse
    {
        $before = $studySet->only(['title', 'status', 'course_id', 'sequence']);
        $studySet->update($this->validated($request));
        Audit::log('study_set.updated', $studySet, $before, $studySet->only(['title', 'status', 'course_id', 'sequence']));

        return response()->json(['study_set' => $studySet, 'message' => '학습세트를 저장했습니다.']);
    }

    public function destroy(StudySet $studySet): JsonResponse
    {
        Audit::log('study_set.deleted', $studySet, $studySet->only(['title']));
        $studySet->delete();

        return response()->json(['message' => '학습세트를 지웠습니다(단어는 그대로 남습니다).']);
    }

    public function attach(Request $request, StudySet $studySet): JsonResponse
    {
        $ids = $request->validate(['word_ids' => ['required', 'array', 'max:500'], 'word_ids.*' => ['integer', 'exists:words,id']])['word_ids'];
        $seq = (int) $studySet->words()->max('study_set_words.sequence');
        foreach ($ids as $id) {
            if (! $studySet->words()->whereKey($id)->exists()) {
                $studySet->words()->attach($id, ['sequence' => ++$seq]);
            }
        }
        Audit::log('study_set.words_added', $studySet, null, ['word_ids' => $ids]);

        return response()->json(['message' => count($ids).'개 단어를 넣었습니다.']);
    }

    public function detach(StudySet $studySet, Word $word): JsonResponse
    {
        $studySet->words()->detach($word->id);
        Audit::log('study_set.word_removed', $studySet, ['word_id' => $word->id, 'word' => $word->word]);

        return response()->json(['message' => '단어를 뺐습니다.']);
    }

    /** POST /study-sets/:id/reorder (24장) — 드래그 앤 드롭 결과 순서 */
    public function reorder(Request $request, StudySet $studySet): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        DB::transaction(function () use ($ids, $studySet) {
            foreach ($ids as $i => $id) {
                DB::table('study_set_words')->where('study_set_id', $studySet->id)->where('word_id', $id)->update(['sequence' => $i + 1]);
            }
        });
        Audit::log('study_set.reordered', $studySet, null, ['ids' => $ids]);

        return response()->json(['message' => '단어 순서를 저장했습니다.']);
    }

    private function wordRow(Word $w): array
    {
        return ['id' => $w->id, 'word' => $w->word, 'part_of_speech' => $w->part_of_speech, 'meaning_ko' => $w->meaning_ko, 'level' => $w->level, 'status' => $w->status];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'course_id' => ['nullable', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'level' => ['nullable', Rule::in(Word::CEFR)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'status' => ['required', Rule::in(array_keys(Course::STATUSES))],
            'sequence' => ['nullable', 'integer', 'min:0'],
        ], [], ['title' => '세트 제목']);
        $data['sequence'] = (int) ($data['sequence'] ?? 0);

        return $data;
    }
}
