<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\StudyLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** 조회 이벤트(단어·예문을 펼쳐 봄) — 관리자 통계 "많이 본 단어·예문"의 근거. 평가·퀴즈는 학습 API가 직접 남긴다. */
class StudyLogController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'events' => ['required', 'array', 'max:100'],
            'events.*.type' => ['required', Rule::in(['view', 'example_view'])],
            'events.*.word_id' => ['required', 'integer', 'exists:words,id'],
        ]);
        $now = now();
        StudyLog::insert(array_map(fn ($e) => ['user_id' => $request->user()->id, 'word_id' => $e['word_id'], 'type' => $e['type'], 'created_at' => $now], $data['events']));

        return response()->json(['saved' => count($data['events'])], 201);
    }

    /** 앱 공지 — 지금 게시 중인 것(팝업 여부 포함) */
    public function notices(): JsonResponse
    {
        return response()->json(['data' => Notice::visible()->latest('id')->get(['id', 'title', 'body', 'is_popup', 'starts_at', 'ends_at'])]);
    }
}
