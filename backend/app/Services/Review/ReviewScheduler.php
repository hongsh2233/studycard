<?php

namespace App\Services\Review;

use App\Models\UserWordState;

/**
 * 설계서 9.3 — 복습 스케줄은 별도 서비스 모듈로 분리한다(화면/API에 간격 하드코딩 금지).
 * interface ReviewScheduler { calculateNextReview(state, rating): ReviewSchedule }
 * 기본 구현은 DefaultReviewScheduler. 나중에 FSRS 등으로 바꿀 때 이 인터페이스만 새로 구현해 바인딩을 바꾼다.
 */
interface ReviewScheduler
{
    public const RATINGS = ['again', 'hard', 'good', 'easy'];

    public function calculateNextReview(UserWordState $state, string $rating): ReviewSchedule;
}
