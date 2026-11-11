<?php

namespace App\Support;

use App\Models\StudyLog;
use Illuminate\Support\Facades\DB;

/** 학습 통계 — 관리자 통계 화면과 GPT(MCP) get_stats가 같이 쓴다 */
class StudyStats
{
    public static function summary(int $days, int $limit = 20): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $logs = fn () => StudyLog::query()->where('study_logs.created_at', '>=', $since);

        return [
            'totals' => [
                'events' => $logs()->count(),
                'active_members' => $logs()->distinct('user_id')->count('user_id'),
                'term_views' => $logs()->where('event', 'term_viewed')->count(),
                'example_views' => $logs()->where('event', 'example_viewed')->count(),
            ],
            'top_terms' => $logs()->where('event', 'term_viewed')
                ->join('terms', 'terms.id', '=', 'study_logs.term_id')
                ->select('terms.id', 'terms.text', 'terms.language', DB::raw('count(*) as views'), DB::raw('count(distinct study_logs.user_id) as members'))
                ->groupBy('terms.id', 'terms.text', 'terms.language')->orderByDesc('views')->limit($limit)->get(),
            'top_examples' => $logs()->where('event', 'example_viewed')
                ->join('examples', 'examples.id', '=', 'study_logs.example_id')
                ->join('terms', 'terms.id', '=', 'examples.term_id')
                ->select('examples.id', 'examples.text', 'terms.text as term', DB::raw('count(*) as views'))
                ->groupBy('examples.id', 'examples.text', 'terms.text')->orderByDesc('views')->limit($limit)->get(),
            'top_members' => $logs()
                ->join('users', 'users.id', '=', 'study_logs.user_id')
                ->select('users.id', 'users.nickname', 'users.email', DB::raw('count(*) as events'), DB::raw('count(distinct date(study_logs.created_at)) as active_days'))
                ->groupBy('users.id', 'users.nickname', 'users.email')->orderByDesc('events')->limit($limit)->get(),
        ];
    }
}
