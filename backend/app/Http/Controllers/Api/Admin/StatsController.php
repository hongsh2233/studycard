<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Support\StudyStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// 통계 — 설계서 30장 관리 KPI + 많이 본 단어·예문 · 활동 많은 회원(대표님 요청 2026-11-11)
class StatsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $days = min(365, max(1, (int) $request->query('days', 30)));

        return response()->json(['days' => $days] + StudyStats::summary($days, 20));
    }
}
