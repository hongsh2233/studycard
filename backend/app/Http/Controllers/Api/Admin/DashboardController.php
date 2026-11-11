<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Example;
use App\Models\StudyLog;
use App\Models\Term;
use App\Models\User;
use Illuminate\Http\JsonResponse;

// 관리자 대시보드(설계서 10장) — "오늘 어디에 문제가 있는지" 한 번에
class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $today = now()->startOfDay();
        $members = User::where('role', 'member');

        return response()->json([
            'members' => (clone $members)->count(),
            'new_today' => (clone $members)->where('created_at', '>=', $today)->count(),
            'dau' => StudyLog::where('created_at', '>=', $today)->distinct('user_id')->count('user_id'),
            'review_queue' => Term::where('status', 'review')->count() + Example::where('review_status', 'draft')->count(),
            'term_counts' => Term::where('status', 'published')->selectRaw('language, count(*) as total')->groupBy('language')->pluck('total', 'language'),
            'warnings' => array_values(array_filter([
                ($n = Term::where('status', 'failed')->count()) ? ['level' => 'error', 'text' => "오류 상태 단어 {$n}건"] : null,
                ($n = Term::where('status', 'published')->where('language', 'en')->doesntHave('audios')->count()) ? ['level' => 'warn', 'text' => "발음 파일 없는 게시 단어 {$n}건"] : null,
                ($n = Term::where('status', 'review')->where('updated_at', '<', now()->subDay())->count()) ? ['level' => 'warn', 'text' => "검수대기 24시간 초과 {$n}건"] : null,
            ])),
            'recent_activity' => AuditLog::latest('id')->limit(8)->get(['actor', 'action', 'target_type', 'target_id', 'created_at']),
        ]);
    }
}
