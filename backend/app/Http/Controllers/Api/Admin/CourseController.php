<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Term;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// 학습과정(설계서 13장) — 과정 → 학습세트 → 단어
class CourseController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Course::withCount('studySets')->orderBy('language')->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function show(Course $course): JsonResponse
    {
        return response()->json(['course' => $course, 'study_sets' => $course->studySets()->withCount('terms')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $course = Course::create($this->validated($request));
        Audit::log('course.created', $course, null, $course->only(['name', 'status']));

        return response()->json(['course' => $course, 'message' => '과정을 만들었습니다.'], 201);
    }

    public function update(Request $request, Course $course): JsonResponse
    {
        $before = $course->only(['name', 'status']);
        $course->update($this->validated($request));
        Audit::log('course.updated', $course, $before, $course->only(['name', 'status']));

        return response()->json(['course' => $course, 'message' => '과정을 저장했습니다.']);
    }

    public function destroy(Course $course): JsonResponse
    {
        Audit::log('course.deleted', $course, $course->only(['name']));
        $course->delete();

        return response()->json(['message' => '과정을 지웠습니다(학습세트는 남습니다).']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'language' => ['required', Rule::in(array_keys(Term::LANGUAGES))],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'target_level' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(array_keys(Course::STATUSES))],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ], [], ['name' => '과정명']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
