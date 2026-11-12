<?php

namespace App\Support;

use App\Models\StudyLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\UserWordState;
use Illuminate\Support\Facades\DB;

/** 관리자 통계 — 설계서 30장 관리 KPI + 많이 본 단어·예문, 활동 많은 회원(대표님 요청 2026-11-11). GPT(MCP) get_stats도 같이 쓴다. */
class StudyStats
{
    public static function summary(int $days, int $limit = 20): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $logs = fn () => StudyLog::query()->where('study_logs.created_at', '>=', $since);
        $members = User::where('role', 'member');

        // 가입 → 첫 학습 전환율
        $signups = (clone $members)->where('created_at', '>=', $since)->pluck('id');
        $studied = $signups->isEmpty() ? 0 : StudyLog::whereIn('user_id', $signups)->whereIn('type', ['learn', 'review'])->distinct('user_id')->count('user_id');

        // 7일 잔존율 — 8~14일 전 가입자 중 가입 7일 뒤 이후 학습한 비율
        $cohort = (clone $members)->whereBetween('created_at', [now()->subDays(14)->startOfDay(), now()->subDays(7)->endOfDay()])->get(['id', 'created_at']);
        $retained = $cohort->filter(fn ($u) => StudyLog::where('user_id', $u->id)->where('created_at', '>=', $u->created_at->copy()->addDays(7))->exists())->count();

        $sessions = StudySession::where('kind', 'study')->where('started_at', '>=', $since)->whereNotNull('completed_at')->get(['started_at', 'completed_at']);
        $avgSeconds = $sessions->isEmpty() ? 0 : (int) $sessions->avg(fn ($s) => $s->completed_at->diffInSeconds($s->started_at, true));

        $dau = StudyLog::where('created_at', '>=', today())->distinct('user_id')->count('user_id');
        $completedToday = StudySession::where('kind', 'study')->whereDate('session_date', today())->whereNotNull('completed_at')->distinct('user_id')->count('user_id');

        return [
            'kpi' => [
                'dau' => $dau,
                'wau' => StudyLog::where('created_at', '>=', now()->subDays(6)->startOfDay())->distinct('user_id')->count('user_id'),
                'signup_to_first_study' => $signups->count() ? (int) round($studied / $signups->count() * 100) : null,
                'daily_completion_rate' => $dau ? (int) round($completedToday / $dau * 100) : null,
                'retention_7d' => $cohort->count() ? (int) round($retained / $cohort->count() * 100) : null,
                'avg_session_seconds' => $avgSeconds,
                'signups' => $signups->count(),
            ],
            'totals' => [
                'events' => $logs()->count(),
                'active_members' => $logs()->distinct('user_id')->count('user_id'),
                'word_views' => $logs()->where('type', 'view')->count(),
                'example_views' => $logs()->where('type', 'example_view')->count(),
            ],
            'top_words' => $logs()->where('type', 'view')
                ->join('words', 'words.id', '=', 'study_logs.word_id')
                ->select('words.id', 'words.word', DB::raw('count(*) as views'), DB::raw('count(distinct study_logs.user_id) as members'))
                ->groupBy('words.id', 'words.word')->orderByDesc('views')->limit($limit)->get(),
            'top_examples' => $logs()->where('type', 'example_view')
                ->join('words', 'words.id', '=', 'study_logs.word_id')
                ->select('words.id', 'words.word', 'words.example_en', DB::raw('count(*) as views'))
                ->groupBy('words.id', 'words.word', 'words.example_en')->orderByDesc('views')->limit($limit)->get(),
            // 단어당 오답률 — 평가·퀴즈 결과 기준
            'wrong_words' => $logs()->whereNotNull('is_correct')
                ->join('words', 'words.id', '=', 'study_logs.word_id')
                ->select('words.id', 'words.word', DB::raw('count(*) as attempts'), DB::raw('sum(case when study_logs.is_correct then 0 else 1 end) as wrong'))
                ->groupBy('words.id', 'words.word')->orderByDesc('wrong')->limit($limit)->get()
                ->map(fn ($r) => ['id' => $r->id, 'word' => $r->word, 'attempts' => (int) $r->attempts, 'wrong' => (int) $r->wrong, 'rate' => $r->attempts ? (int) round($r->wrong / $r->attempts * 100) : 0]),
            // 레벨별 이탈 — 레벨별 회원 중 7일 미접속 비율
            'level_churn' => (clone $members)->where('status', 'active')
                ->selectRaw("coalesce(level, '미정') as level, count(*) as members, sum(case when last_login_at is null or last_login_at < ? then 1 else 0 end) as inactive", [now()->subDays(7)])
                ->groupByRaw("coalesce(level, '미정')")->orderBy('level')->get()
                ->map(fn ($r) => ['level' => $r->level, 'members' => (int) $r->members, 'inactive' => (int) $r->inactive, 'rate' => $r->members ? (int) round($r->inactive / $r->members * 100) : 0]),
            'top_members' => $logs()
                ->join('users', 'users.id', '=', 'study_logs.user_id')
                ->select('users.id', 'users.nickname', 'users.email', DB::raw('count(*) as events'), DB::raw('count(distinct date(study_logs.created_at)) as active_days'))
                ->groupBy('users.id', 'users.nickname', 'users.email')->orderByDesc('events')->limit($limit)->get(),
        ];
    }

    /** 회원 한 명의 학습 요약(회원 상세 14.2 · 회원 목록 정답률) */
    public static function member(User $user): array
    {
        $graded = StudyLog::where('user_id', $user->id)->whereNotNull('is_correct');
        $total = (clone $graded)->count();

        return [
            'total_words' => UserWordState::where('user_id', $user->id)->count(),
            'total_reviews' => StudyLog::where('user_id', $user->id)->where('type', 'review')->count(),
            'mastered' => UserWordState::where('user_id', $user->id)->where('status', 'mastered')->count(),
            'accuracy' => $total ? (int) round((clone $graded)->where('is_correct', true)->count() / $total * 100) : null,
        ];
    }
}
