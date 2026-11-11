<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\StudyLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// 학습 이벤트 기록 — 앱이 단어·예문을 보거나 평가할 때 모아서 보낸다(통계의 근거).
class StudyLogController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'events' => ['required', 'array', 'max:100'],
            'events.*.event' => ['required', Rule::in(StudyLog::EVENTS)],
            'events.*.term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'events.*.example_id' => ['nullable', 'integer', 'exists:examples,id'],
            'events.*.result' => ['nullable', 'string', 'max:20'],
        ]);
        $now = now();
        StudyLog::insert(array_map(fn ($e) => [
            'user_id' => $request->user()->id,
            'term_id' => $e['term_id'] ?? null,
            'example_id' => $e['example_id'] ?? null,
            'event' => $e['event'],
            'result' => $e['result'] ?? null,
            'created_at' => $now,
        ], $data['events']));

        return response()->json(['saved' => count($data['events'])], 201);
    }
}
