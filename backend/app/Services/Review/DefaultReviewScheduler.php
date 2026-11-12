<?php

namespace App\Services\Review;

use App\Models\Setting;
use App\Models\UserWordState;

/**
 * MVP 기본값(9.3) — AGAIN 1분 · HARD 6시간 · GOOD 1일 · EASY 3일. 값은 서비스 설정(interval_*_minutes)에서 읽는다.
 * 두 번째 평가부터는 직전 간격(stability)에 배수를 곱해 늘린다. 간격이 mastered_after_days를 넘으면 MASTERED.
 * 상태: NEW → LEARNING/REVIEW, 틀리면(AGAIN) RELEARNING.
 */
class DefaultReviewScheduler implements ReviewScheduler
{
    private const GROWTH = ['hard' => 1.2, 'good' => 2.5, 'easy' => 3.5];

    public function calculateNextReview(UserWordState $state, string $rating): ReviewSchedule
    {
        if (! in_array($rating, self::RATINGS, true)) {
            throw new \InvalidArgumentException("알 수 없는 평가: {$rating}");
        }

        $base = (float) Setting::read("interval_{$rating}_minutes");
        $isNew = $state->status === 'new' || ! $state->last_reviewed_at;
        $previous = (float) ($state->stability ?? 0);
        $difficulty = (float) ($state->difficulty ?? 5);
        $difficulty = max(0, min(10, $difficulty + ['again' => 2, 'hard' => 1, 'good' => -0.5, 'easy' => -1.5][$rating]));

        if ($rating === 'again') {
            $minutes = $base;
            $status = $isNew ? 'learning' : 'relearning';
        } else {
            $minutes = $isNew || $state->status === 'relearning' ? $base : max($base, $previous * self::GROWTH[$rating]);
            $status = $rating === 'hard' && $isNew ? 'learning' : 'review';
            if ($minutes >= (float) Setting::read('mastered_after_days') * 1440) {
                $status = 'mastered';
            }
        }

        return new ReviewSchedule($status, now()->addMinutes((int) round($minutes)), $minutes, $difficulty);
    }
}
