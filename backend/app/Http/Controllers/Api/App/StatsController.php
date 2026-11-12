<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\StudyLog;
use App\Models\StudySession;
use App\Services\StudyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** 통계(11장) — 오늘 · 주간(7칸 bar + 지난주 대비) · 약점 단어(최근 오답률 상위 20개). 복잡한 그래프 없이 큰 숫자. */
class StatsController extends Controller
{
    public function today(Request $request): JsonResponse
    {
        $uid = $request->user()->id;
        $logs = StudyLog::where('user_id', $uid)->where('created_at', '>=', today());
        $graded = (clone $logs)->whereNotNull('is_correct');
        $total = (clone $graded)->count();

        return response()->json([
            'learned' => (clone $logs)->where('type', 'learn')->distinct('word_id')->count('word_id'),
            'reviewed' => (clone $logs)->where('type', 'review')->distinct('word_id')->count('word_id'),
            'accuracy' => $total ? (int) round((clone $graded)->where('is_correct', true)->count() / $total * 100) : null,
            'study_seconds' => $this->seconds($uid, today(), now()),
        ]);
    }

    public function week(Request $request, StudyService $study): JsonResponse
    {
        $user = $request->user();
        $from = today()->subDays(6);
        $days = [];
        for ($d = $from->copy(); $d->lte(today()); $d->addDay()) {
            $days[$d->toDateString()] = 0;
        }
        StudyLog::where('user_id', $user->id)->whereIn('type', ['learn', 'review'])->where('created_at', '>=', $from)
            ->selectRaw('date(created_at) as d, count(distinct word_id) as n')->groupByRaw('date(created_at)')->get()
            ->each(function ($r) use (&$days) {
                $days[\Illuminate\Support\Carbon::parse($r->d)->toDateString()] = (int) $r->n;
            });
        $acc = fn ($since, $until) => StudyLog::where('user_id', $user->id)->whereNotNull('is_correct')->whereBetween('created_at', [$since, $until])
            ->selectRaw('count(*) as total, sum(case when is_correct then 1 else 0 end) as correct')->first();
        $thisWeek = $acc($from, now());
        $lastWeek = $acc($from->copy()->subDays(7), $from);
        $lastWeekWords = StudyLog::where('user_id', $user->id)->whereIn('type', ['learn', 'review'])->whereBetween('created_at', [$from->copy()->subDays(7), $from])->distinct('word_id')->count('word_id');
        $streak = $study->streak($user);

        return response()->json([
            'days' => collect($days)->map(fn ($n, $d) => ['date' => $d, 'words' => $n])->values(),
            'study_days' => collect($days)->filter()->count(),
            'total_words' => array_sum($days),
            'accuracy' => $thisWeek->total ? (int) round($thisWeek->correct / $thisWeek->total * 100) : null,
            'streak_days' => $streak['current'],
            'longest_streak_days' => $streak['longest'],
            'vs_last_week' => ['words' => array_sum($days) - $lastWeekWords,
                'accuracy' => $thisWeek->total && $lastWeek->total ? (int) round($thisWeek->correct / $thisWeek->total * 100) - (int) round($lastWeek->correct / $lastWeek->total * 100) : null],
        ]);
    }

    /** 약점 단어 — 최근 30일 오답률 상위 20개, 클릭 시 다시 학습 */
    public function weakWords(Request $request): JsonResponse
    {
        $rows = StudyLog::where('study_logs.user_id', $request->user()->id)->whereNotNull('is_correct')->where('study_logs.created_at', '>=', now()->subDays(30))
            ->join('words', 'words.id', '=', 'study_logs.word_id')
            ->select('words.id', 'words.word', 'words.meaning_ko', DB::raw('count(*) as attempts'), DB::raw('sum(case when is_correct then 0 else 1 end) as wrong'))
            ->groupBy('words.id', 'words.word', 'words.meaning_ko')->havingRaw('sum(case when is_correct then 0 else 1 end) > 0')
            ->orderByRaw('sum(case when is_correct then 0 else 1 end) * 1.0 / count(*) desc')->limit(20)->get();

        return response()->json(['words' => $rows->map(fn ($r) => ['id' => $r->id, 'word' => $r->word, 'meaning_ko' => $r->meaning_ko, 'wrong_rate' => (int) round($r->wrong / $r->attempts * 100)])]);
    }

    private function seconds(int $uid, $from, $to): int
    {
        return (int) StudySession::where('user_id', $uid)->whereBetween('started_at', [$from, $to])->get(['started_at', 'completed_at', 'updated_at'])
            ->sum(fn ($s) => ($s->completed_at ?? $s->updated_at)->diffInSeconds($s->started_at, true));
    }
}
