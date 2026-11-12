<?php

namespace Tests\Unit;

use App\Models\UserWordState;
use App\Services\Review\DefaultReviewScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** 설계서 9.3 MVP 기본값 — AGAIN 1분 · HARD 6시간 · GOOD 1일 · EASY 3일, 이후 간격은 늘어난다 */
class ReviewSchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_ratings_use_spec_defaults(): void
    {
        Cache::flush();
        $s = new DefaultReviewScheduler;
        foreach (['again' => [1, 'learning'], 'hard' => [360, 'learning'], 'good' => [1440, 'review'], 'easy' => [4320, 'review']] as $rating => [$minutes, $status]) {
            $r = $s->calculateNextReview(new UserWordState(['status' => 'new']), $rating);
            $this->assertSame($status, $r->status, $rating);
            $this->assertEqualsWithDelta(now()->addMinutes($minutes)->timestamp, $r->nextReviewAt->timestamp, 2, $rating);
        }
    }

    public function test_intervals_grow_relearn_and_master(): void
    {
        Cache::flush();
        $s = new DefaultReviewScheduler;
        $state = new UserWordState(['status' => 'review', 'stability' => 1440, 'last_reviewed_at' => now()->subDay()]);
        $this->assertSame(3600.0, $s->calculateNextReview($state, 'good')->stability); // 1일 × 2.5
        $this->assertSame('relearning', $s->calculateNextReview($state, 'again')->status);

        $long = new UserWordState(['status' => 'review', 'stability' => 14 * 1440, 'last_reviewed_at' => now()->subDays(14)]);
        $this->assertSame('mastered', $s->calculateNextReview($long, 'good')->status); // 35일 ≥ 21일
    }
}
