<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Setting;
use App\Models\StudyLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\UserWordState;
use App\Models\Word;
use App\Services\Review\ReviewScheduler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 학습 흐름(설계서 28장) — 세션 생성 → 복습 우선 큐 → 신규 단어 → 평가 저장 → 복습 일정 계산 → 통계 반영.
 * 큐 우선순위(8장): 오늘 복습 예정 → 오답 단어(RELEARNING) → 신규 단어. 복습이 하루 목표보다 많으면 신규 0개.
 */
class StudyService
{
    /** 온보딩 수준(6장 STEP 2) → CEFR. "잘 모르겠어요"는 MVP에서 A1 */
    public const LEVEL_MAP = ['beginner' => 'A1', 'elementary' => 'A2', 'intermediate' => 'B1', 'advanced' => 'B2', 'unknown' => 'A1'];

    public const SECONDS_PER_WORD = 30; // 10단어 5분(1.3 성공 기준)

    public function __construct(private ReviewScheduler $scheduler) {}

    /** 레벨 기반 과정 자동 배정(20.3). 관리자가 지정한 과정은 바꾸지 않는다. */
    public function assignCourse(User $user): ?Course
    {
        if ($user->course_id && $user->course_assigned_by === 'admin') {
            return $user->course;
        }
        $published = Course::where('status', 'published');
        $course = ($user->level ? (clone $published)->where('level', $user->level)->orderBy('sort_order')->orderBy('id')->first() : null)
            ?? (Setting::read('default_course_id') ? (clone $published)->find(Setting::read('default_course_id')) : null)
            ?? (clone $published)->orderBy('sort_order')->orderBy('id')->first();
        $user->forceFill(['course_id' => $course?->id, 'course_assigned_by' => $course ? 'auto' : null])->save();

        return $course;
    }

    /** 배정된 과정의 게시 단어(세트 순서 → 세트 안 순서). 과정이 없으면 회원 레벨의 게시 단어 */
    public function courseWordIds(User $user): Collection
    {
        $q = Word::published()->select('words.id');
        if ($user->course_id) {
            $q->join('study_set_words', 'study_set_words.word_id', '=', 'words.id')
                ->join('study_sets', 'study_sets.id', '=', 'study_set_words.study_set_id')
                ->where('study_sets.course_id', $user->course_id)->where('study_sets.status', 'published')
                ->orderBy('study_sets.sequence')->orderBy('study_sets.id')->orderBy('study_set_words.sequence');
        } else {
            $q->when($user->level, fn ($w, $lv) => $w->where('words.level', $lv))->orderBy('words.id');
        }

        return $q->pluck('words.id')->unique()->values();
    }

    /** 오늘 복습할 단어(복습 예정 + 오답) — 오답(RELEARNING) 먼저 */
    public function dueWordIds(User $user): Collection
    {
        return UserWordState::where('user_id', $user->id)
            ->where('status', '!=', 'new')
            ->where('next_review_at', '<=', now()->endOfDay())
            ->whereHas('word', fn ($w) => $w->published())
            ->orderByRaw("case when status = 'relearning' then 0 else 1 end")
            ->orderBy('next_review_at')
            ->pluck('word_id');
    }

    /** 오늘 큐: [review ids, new ids] — 하루 목표 안에서 */
    public function todayQueue(User $user): array
    {
        $goal = $user->preferenceOrDefault()->effective()['daily_goal'];
        $doneToday = $this->ratedTodayIds($user);
        $due = $this->dueWordIds($user)->diff($doneToday)->values();
        $remaining = max(0, $goal - $doneToday->count());

        $newToday = StudyLog::where('user_id', $user->id)->where('type', 'learn')->where('created_at', '>=', today())->distinct('word_id')->count('word_id');
        $newCap = max(0, (int) Setting::read('max_new_words_per_day') - $newToday);
        $known = UserWordState::where('user_id', $user->id)->pluck('word_id');
        $fresh = $this->courseWordIds($user)->diff($known)->diff($doneToday)->values();

        if (Setting::read('review_first')) {
            $reviews = $due->take($remaining);
            $news = $fresh->take(min($newCap, $remaining - $reviews->count()));
        } else {
            $news = $fresh->take(min($newCap, $remaining));
            $reviews = $due->take($remaining - $news->count());
        }

        return [$reviews->values()->all(), $news->values()->all()];
    }

    /** 오늘 평가한 단어 */
    public function ratedTodayIds(User $user): Collection
    {
        return StudyLog::where('user_id', $user->id)->whereIn('type', ['learn', 'review'])->where('created_at', '>=', today())->distinct()->pluck('word_id');
    }

    /** 오늘학습 홈(7장) */
    public function today(User $user): array
    {
        $pref = $user->preferenceOrDefault()->effective();
        $done = $this->ratedTodayIds($user)->count();
        [$reviews, $news] = $this->todayQueue($user);
        $open = StudySession::where('user_id', $user->id)->where('kind', 'study')->whereDate('session_date', today())->whereNull('completed_at')->latest('id')->first();
        $remaining = count($reviews) + count($news);
        $state = $done === 0 && ! $open ? 'not_started' : ($remaining === 0 ? 'completed' : 'in_progress');

        $yesterday = StudyLog::where('user_id', $user->id)->whereNotNull('is_correct')->whereBetween('created_at', [today()->subDay(), today()]);
        $yTotal = (clone $yesterday)->count();

        return [
            'state' => $state,                                   // not_started / in_progress / completed
            'cta' => ['not_started' => '오늘 학습 시작', 'in_progress' => '이어하기', 'completed' => '오늘 학습 완료'][$state],
            'goal' => $pref['daily_goal'],
            'done' => $done,
            'remaining_words' => $remaining,
            'remaining_minutes' => (int) ceil($remaining * self::SECONDS_PER_WORD / 60),
            'review_due' => count($reviews),
            'new_words' => count($news),
            'extra_review_available' => $state === 'completed' ? min(3, $this->dueWordIds($user)->diff($this->ratedTodayIds($user))->count()) : 0,
            'streak_days' => $this->streak($user)['current'],
            'yesterday_accuracy' => $yTotal ? (int) round((clone $yesterday)->where('is_correct', true)->count() / $yTotal * 100) : null,
            'open_session_id' => $open?->id,
        ];
    }

    /**
     * 세션 시작. mode:
     *  today  — 오늘학습(이어하기: 오늘 안 끝난 세션이 있으면 그것)
     *  extra  — 완료 후 "복습 3개 더 하기"(7.2)
     *  review — 복습 탭: 오늘 복습 예정 + 오답 전부(최대 50)
     *  words  — 약점 단어 "다시 학습"(11.3): 고른 단어
     */
    public function startSession(User $user, string $mode = 'today', array $wordIds = []): StudySession
    {
        if ($mode === 'today') {
            $open = StudySession::where('user_id', $user->id)->where('kind', 'study')->whereDate('session_date', today())->whereNull('completed_at')->latest('id')->first();
            if ($open) {
                return $open;
            }
        }
        $news = [];
        if ($mode === 'extra') {
            $reviews = $this->dueWordIds($user)->diff($this->ratedTodayIds($user))->take(3)->values()->all();
        } elseif ($mode === 'review') {
            $reviews = $this->dueWordIds($user)->take(50)->values()->all();
        } elseif ($mode === 'words') {
            $reviews = Word::published()->whereIn('id', $wordIds)->pluck('id')->take(50)->values()->all();
        } else {
            [$reviews, $news] = $this->todayQueue($user);
        }

        return StudySession::create([
            'user_id' => $user->id, 'kind' => 'study', 'session_date' => today(), 'started_at' => now(),
            'queue' => array_merge(array_map(fn ($id) => ['id' => $id, 'kind' => 'review'], $reviews), array_map(fn ($id) => ['id' => $id, 'kind' => 'new'], $news)),
        ]);
    }

    /** 세션에서 아직 안 한 다음 단어 */
    public function nextInSession(StudySession $session): ?array
    {
        $done = StudyLog::where('session_id', $session->id)->pluck('word_id')->all();
        foreach ($session->queue ?? [] as $item) {
            if (! in_array($item['id'], $done, true) && Word::published()->whereKey($item['id'])->exists()) {
                return $item;
            }
        }

        return null;
    }

    /** 카드 평가 저장(8.3) → UserWordState + ReviewScheduler → nextReviewAt */
    public function rate(User $user, StudySession $session, int $wordId, string $rating): UserWordState
    {
        return DB::transaction(function () use ($user, $session, $wordId, $rating) {
            $state = UserWordState::firstOrNew(['user_id' => $user->id, 'word_id' => $wordId], ['status' => 'new']);
            $wasNew = ! $state->exists || $state->status === 'new';
            $schedule = $this->scheduler->calculateNextReview($state, $rating);
            $state->fill([
                'status' => $schedule->status, 'next_review_at' => $schedule->nextReviewAt,
                'stability' => $schedule->stability, 'difficulty' => $schedule->difficulty, 'last_reviewed_at' => now(),
                'review_count' => $state->review_count + 1,
                'correct_count' => $state->correct_count + ($rating === 'again' ? 0 : 1),
                'wrong_count' => $state->wrong_count + ($rating === 'again' ? 1 : 0),
            ])->save();

            StudyLog::create(['user_id' => $user->id, 'word_id' => $wordId, 'session_id' => $session->id, 'type' => $wasNew ? 'learn' : 'review',
                'rating' => $rating, 'is_correct' => $rating !== 'again', 'created_at' => now()]);
            $session->increment($wasNew ? 'new_count' : 'review_count');
            $session->increment($rating === 'again' ? 'wrong_count' : 'correct_count');

            return $state;
        });
    }

    /** 퀴즈 오답(10.3) — wrongCount +1, RELEARNING, 바로 우선복습 큐 */
    public function quizResult(User $user, StudySession $session, int $wordId, bool $correct): void
    {
        DB::transaction(function () use ($user, $session, $wordId, $correct) {
            $state = UserWordState::firstOrNew(['user_id' => $user->id, 'word_id' => $wordId], ['status' => 'new']);
            if ($correct) {
                $state->correct_count++;
            } else {
                $state->fill(['wrong_count' => $state->wrong_count + 1, 'status' => 'relearning', 'next_review_at' => now()]);
            }
            $state->save();
            StudyLog::create(['user_id' => $user->id, 'word_id' => $wordId, 'session_id' => $session->id, 'type' => 'quiz', 'is_correct' => $correct, 'created_at' => now()]);
            $session->increment($correct ? 'correct_count' : 'wrong_count');
        });
    }

    /**
     * 잠금화면 카드 묶음 — 앱이 미리 받아 기기에 두고 인터넷 없이도 보여준다.
     * 순서: 오늘 복습 예정·오답 → 아직 외우지 못한 학습 중 단어 → 배정 과정의 새 단어. 게시 단어만.
     */
    public function lockCards(User $user, int $limit = 30): Collection
    {
        $due = $this->dueWordIds($user);
        $learning = UserWordState::where('user_id', $user->id)->whereIn('status', ['learning', 'relearning', 'review'])
            ->whereHas('word', fn ($w) => $w->published())->orderBy('next_review_at')->pluck('word_id');
        $known = UserWordState::where('user_id', $user->id)->pluck('word_id');
        $fresh = $this->courseWordIds($user)->diff($known);

        return $due->concat($learning)->concat($fresh)->unique()->take($limit)->values();
    }

    /**
     * 잠금화면 알아요/몰라요 — 복습할 때가 된 단어(또는 처음 보는 단어)만 복습 일정에 반영한다.
     * 아직 때가 안 된 단어를 화면 켤 때마다 "알아요"로 눌러 간격이 부풀지 않게 하기 위함. 기록은 모두 남긴다.
     */
    public function lockAnswer(User $user, int $wordId, bool $known, ?Carbon $at = null): void
    {
        $at ??= now();
        DB::transaction(function () use ($user, $wordId, $known, $at) {
            $state = UserWordState::firstOrNew(['user_id' => $user->id, 'word_id' => $wordId], ['status' => 'new']);
            $isDue = ! $state->exists || $state->status === 'new' || ! $state->next_review_at || $state->next_review_at->lte($at);
            $rating = $known ? 'good' : 'again';
            if ($isDue || ! $known) {
                $schedule = $this->scheduler->calculateNextReview($state, $rating);
                $state->fill(['status' => $schedule->status, 'next_review_at' => $schedule->nextReviewAt, 'stability' => $schedule->stability,
                    'difficulty' => $schedule->difficulty, 'last_reviewed_at' => $at, 'review_count' => $state->review_count + 1]);
            }
            $state->fill([$known ? 'correct_count' : 'wrong_count' => ($known ? $state->correct_count : $state->wrong_count) + 1])->save();
            StudyLog::create(['user_id' => $user->id, 'word_id' => $wordId, 'type' => 'lock', 'rating' => $rating, 'is_correct' => $known, 'created_at' => $at]);
        });
    }

    /** 연속학습(현재·최장) — 학습(평가) 기록이 있는 날 */
    public function streak(User $user): array
    {
        $days = StudyLog::where('user_id', $user->id)->whereIn('type', ['learn', 'review', 'quiz', 'lock'])
            ->selectRaw('date(created_at) as d')->distinct()->orderBy('d')->pluck('d')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $set = array_flip($days);
        $current = 0;
        $cursor = isset($set[today()->toDateString()]) ? today() : today()->subDay();
        while (isset($set[$cursor->toDateString()])) {
            $current++;
            $cursor = $cursor->subDay();
        }
        $longest = 0;
        $run = 0;
        $prev = null;
        foreach ($days as $d) {
            $run = $prev && Carbon::parse($prev)->addDay()->toDateString() === $d ? $run + 1 : 1;
            $longest = max($longest, $run);
            $prev = $d;
        }

        return ['current' => $current, 'longest' => $longest];
    }
}
