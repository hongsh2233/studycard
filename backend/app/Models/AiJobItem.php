<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 상태 QUEUED | GENERATING | REVIEW_REQUIRED | COMPLETED | FAILED (18.4) */
class AiJobItem extends Model
{
    public const STATUSES = ['queued' => '대기', 'generating' => '생성 중', 'review_required' => '검수 필요', 'completed' => '완료', 'failed' => '실패'];

    protected $fillable = ['ai_job_id', 'input', 'word_id', 'status', 'attempts', 'error'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'ai_job_id');
    }

    public function word(): BelongsTo
    {
        return $this->belongsTo(Word::class);
    }
}
