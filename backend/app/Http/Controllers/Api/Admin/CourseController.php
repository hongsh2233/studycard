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
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** 학습과정(20.2) — 과정명 · 설명 · 대상 레벨 · 커버 이미지 · StudySet 배열 · 공개/비공개 */
class CourseController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Course::withCount('studySets')->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (Course $c) => $this->present($c) + ['study_sets_count' => $c->study_sets_count])]);
    }

    public function show(Course $course): JsonResponse
    {
        return response()->json([
            'course' => $this->present($course),
            'study_sets' => $course->studySets()->withCount('words')->get(['id', 'course_id', 'title', 'sequence', 'status']),
            'members' => \App\Models\User::where('course_id', $course->id)->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $course = Course::create($this->validated($request));
        $this->syncCover($request, $course);
        Audit::log('course.created', $course, null, $course->only(['title', 'level', 'status']));

        return response()->json(['course' => $this->present($course), 'message' => '과정을 만들었습니다.'], 201);
    }

    public function update(Request $request, Course $course): JsonResponse
    {
        $before = $course->only(['title', 'level', 'status']);
        $course->update($this->validated($request));
        $this->syncCover($request, $course);
        Audit::log('course.updated', $course, $before, $course->only(['title', 'level', 'status']));

        return response()->json(['course' => $this->present($course), 'message' => '과정을 저장했습니다.']);
    }

    public function destroy(Course $course): JsonResponse
    {
        if ($course->cover_path) {
            Storage::disk('public')->delete($course->cover_path);
        }
        Audit::log('course.deleted', $course, $course->only(['title']));
        $course->delete();

        return response()->json(['message' => '과정을 지웠습니다(학습세트는 단독으로 남습니다).']);
    }

    /** 과정 안 세트 순서(드래그 앤 드롭) */
    public function reorder(Request $request, Course $course): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        DB::transaction(function () use ($ids, $course) {
            foreach ($ids as $i => $id) {
                StudySet::where('course_id', $course->id)->whereKey($id)->update(['sequence' => $i + 1]);
            }
        });
        Audit::log('course.reordered', $course, null, ['ids' => $ids]);

        return response()->json(['message' => '세트 순서를 저장했습니다.']);
    }

    private function present(Course $c): array
    {
        return $c->only(['id', 'title', 'description', 'level', 'status', 'sort_order', 'created_at']) + ['cover_url' => $c->cover_path ? Storage::disk('public')->url($c->cover_path) : null];
    }

    private function syncCover(Request $request, Course $course): void
    {
        if (($request->boolean('remove_cover') || $request->hasFile('cover')) && $course->cover_path) {
            Storage::disk('public')->delete($course->cover_path);
            $course->cover_path = null;
        }
        if ($request->hasFile('cover')) {
            $course->cover_path = $request->file('cover')->store("courses/{$course->id}", 'public');
        }
        $course->save();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'level' => ['nullable', Rule::in(Word::CEFR)],
            'status' => ['required', Rule::in(array_keys(Course::STATUSES))],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'cover' => ['nullable', 'image', 'max:4096'],
            'remove_cover' => ['nullable', 'boolean'],
        ], [], ['title' => '과정명', 'cover' => '커버 이미지']);
        unset($data['cover'], $data['remove_cover']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
