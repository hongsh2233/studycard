<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\StudySet;
use App\Models\Term;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// 학습세트(설계서 13장) — 단어 묶음. 과정에 속하거나 단독.
class StudySetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => StudySet::with('course:id,name')->withCount('terms')
            ->when($request->query('course_id'), fn ($q, $v) => $q->where('course_id', $v))
            ->orderBy('language')->orderBy('course_id')->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function show(Request $request, StudySet $studySet): JsonResponse
    {
        $studySet->load('terms.senses', 'course:id,name');
        $candidates = [];
        if ($q = trim((string) $request->query('q'))) {
            $candidates = Term::with('senses')->where('language', $studySet->language)
                ->whereNotIn('id', $studySet->terms->pluck('id'))
                ->where('text', 'like', "%{$q}%")->orderBy('text')->limit(20)->get()
                ->map(fn ($t) => ['id' => $t->id, 'text' => $t->text, 'status' => $t->status, 'meanings' => $t->senses->pluck('meaning')]);
        }

        return response()->json([
            'study_set' => $studySet->only(['id', 'course_id', 'language', 'name', 'description', 'status', 'sort_order']) + ['course' => $studySet->course],
            'terms' => $studySet->terms->map(fn ($t) => ['id' => $t->id, 'text' => $t->text, 'status' => $t->status, 'meanings' => $t->senses->pluck('meaning')]),
            'candidates' => $candidates,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $set = StudySet::create($this->validated($request));
        Audit::log('study_set.created', $set, null, $set->only(['name', 'status']));

        return response()->json(['study_set' => $set, 'message' => '학습세트를 만들었습니다.'], 201);
    }

    public function update(Request $request, StudySet $studySet): JsonResponse
    {
        $data = $this->validated($request);
        if ($data['language'] !== $studySet->language && $studySet->terms()->exists()) {
            return response()->json(['message' => '단어가 들어 있어 언어는 바꿀 수 없습니다.'], 422);
        }
        $before = $studySet->only(['name', 'status', 'course_id']);
        $studySet->update($data);
        Audit::log('study_set.updated', $studySet, $before, $studySet->only(['name', 'status', 'course_id']));

        return response()->json(['study_set' => $studySet, 'message' => '학습세트를 저장했습니다.']);
    }

    public function destroy(StudySet $studySet): JsonResponse
    {
        Audit::log('study_set.deleted', $studySet, $studySet->only(['name']));
        $studySet->delete();

        return response()->json(['message' => '학습세트를 지웠습니다(단어는 그대로 남습니다).']);
    }

    public function attach(Request $request, StudySet $studySet): JsonResponse
    {
        $data = $request->validate(['term_id' => ['required', Rule::exists('terms', 'id')->where('language', $studySet->language)]]);
        if (! $studySet->terms()->whereKey($data['term_id'])->exists()) {
            $studySet->terms()->attach($data['term_id'], ['order' => (int) $studySet->terms()->max('study_set_term.order') + 1]);
        }

        return response()->json(['message' => '단어를 넣었습니다.']);
    }

    public function detach(StudySet $studySet, Term $term): JsonResponse
    {
        $studySet->terms()->detach($term->id);

        return response()->json(['message' => '단어를 뺐습니다.']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'course_id' => ['nullable', 'exists:courses,id'],
            'language' => ['required', Rule::in(array_keys(Term::LANGUAGES))],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(array_keys(Course::STATUSES))],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ], [], ['name' => '세트명']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
