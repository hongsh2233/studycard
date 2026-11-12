<?php

namespace App\Services\Review;

use Illuminate\Support\Carbon;

final class ReviewSchedule
{
    public function __construct(
        public readonly string $status,          // new / learning / review / relearning / mastered
        public readonly Carbon $nextReviewAt,
        public readonly float $stability,        // 다음 간격(분)
        public readonly float $difficulty,       // 0(쉬움) ~ 10(어려움)
    ) {}
}
