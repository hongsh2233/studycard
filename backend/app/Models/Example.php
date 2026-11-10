<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Example extends Model
{
    public const SOURCES = ['self' => '자체 작성', 'ai_draft' => 'AI 초안'];
    public const STATUSES = ['draft' => '검수 전', 'reviewed' => '검수 완료'];

    protected $fillable = ['term_id', 'text', 'translation', 'topic', 'source', 'review_status', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
