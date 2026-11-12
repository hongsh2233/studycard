<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiJobItem;
use App\Models\AuditLog;
use App\Models\StudyLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Word;
use App\Models\WordImport;
use Illuminate\Http\JsonResponse;

/**
 * 관리자 대시보드(설계서 13장) — 운영자가 "오늘 어디에 문제가 있는지" 한 번에.
 * KPI: 전체 회원 · 오늘 신규 · DAU · 오늘 학습완료율 · 검수대기 · 오류 콘텐츠
 * 경고: CSV 업로드 실패 · AI 생성 실패 · 발음 파일 누락 · 검수대기 24시간 초과
 */
class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $today = today();
        $members = User::where('role', 'member');
        $dau = StudyLog::where('created_at', '>=', $today)->distinct('user_id')->count('user_id');
        $completed = StudySession::where('kind', 'study')->whereDate('session_date', $today)->whereNotNull('completed_at')->distinct('user_id')->count('user_id');
        $week = now()->subDays(7);

        $csvRows = (int) WordImport::where('created_at', '>=', $week)->where('status', '!=', 'cancelled')->sum('invalid_rows');
        $csvFiles = WordImport::where('created_at', '>=', $week)->where('status', 'failed')->count();
        $aiFailed = AiJobItem::where('status', 'failed')->count();
        // 휴대폰 음성 방식이면 녹음 파일이 없어도 문제가 아니다
        $noAudio = \App\Models\Setting::read('audio_source') === 'device' ? 0
            : Word::published()->where(fn ($w) => $w->whereNull('pronunciation_us_path')->orWhereNull('pronunciation_uk_path'))->count();
        $overdue = Word::where('status', 'review')->where('review_requested_at', '<', now()->subDay())->count();

        return response()->json([
            'kpi' => [
                'members' => (clone $members)->count(),
                'new_today' => (clone $members)->where('created_at', '>=', $today)->count(),
                'dau' => $dau,
                'completion_rate' => $dau ? (int) round($completed / $dau * 100) : null,
                'review_queue' => Word::where('status', 'review')->count(),
                'error_content' => Word::where('status', 'failed')->count(),
            ],
            'warnings' => array_values(array_filter([
                $csvRows || $csvFiles ? ['level' => 'error', 'text' => 'CSV 오류 '.number_format($csvRows).'행'.($csvFiles ? " · 파일 실패 {$csvFiles}건" : '').' (최근 7일)', 'href' => '/admin/import'] : null,
                $aiFailed ? ['level' => 'error', 'text' => "AI 생성 실패 {$aiFailed}건", 'href' => '/admin/ai'] : null,
                $noAudio ? ['level' => 'warn', 'text' => "발음 파일 누락 {$noAudio}건 (게시 단어 · 미국/영국)", 'href' => '/admin/words?status=published&missing_audio=1'] : null,
                $overdue ? ['level' => 'warn', 'text' => "검수대기 24시간 초과 {$overdue}건", 'href' => '/admin/review'] : null,
            ])),
            'word_counts' => Word::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'recent_activity' => AuditLog::latest('id')->limit(10)->get(['id', 'actor', 'action', 'target_type', 'target_id', 'after', 'created_at']),
        ]);
    }
}
