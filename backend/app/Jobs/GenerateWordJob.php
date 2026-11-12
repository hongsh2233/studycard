<?php

namespace App\Jobs;

use App\Models\AiJobItem;
use App\Models\StudySet;
use App\Services\Ai\AiContentService;
use App\Services\Ai\GenerationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** AI 대량 생성 한 항목 — QUEUED → GENERATING → REVIEW_REQUIRED(검수 대기) / FAILED */
class GenerateWordJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // 재시도는 AiContentService가 설정값대로

    public function __construct(public int $itemId) {}

    public function handle(AiContentService $ai): void
    {
        $item = AiJobItem::with('job')->find($this->itemId);
        if (! $item || ! in_array($item->status, ['queued', 'failed'], true)) {
            return;
        }
        $item->update(['status' => 'generating', 'error' => null]);
        try {
            $set = $item->job->study_set_id ? StudySet::find($item->job->study_set_id) : null;
            $word = $ai->draftWord($item->input, null, $item, $set);
            $item->update(['status' => 'review_required', 'word_id' => $word->id]);
        } catch (GenerationException $e) {
            $item->update(['status' => 'failed', 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            $item->update(['status' => 'failed', 'error' => 'partial failure: '.mb_substr($e->getMessage(), 0, 400)]);
        }
    }
}
