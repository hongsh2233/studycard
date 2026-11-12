<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** UserWordState — status NEW | LEARNING | REVIEW | RELEARNING | MASTERED (9.2) */
class UserWordState extends Model
{
    public const STATUSES = ['new', 'learning', 'review', 'relearning', 'mastered'];

    protected $fillable = ['user_id', 'word_id', 'status', 'stability', 'difficulty', 'last_reviewed_at', 'next_review_at', 'review_count', 'correct_count', 'wrong_count'];

    protected $casts = ['last_reviewed_at' => 'datetime', 'next_review_at' => 'datetime', 'stability' => 'float', 'difficulty' => 'float'];

    public function word(): BelongsTo
    {
        return $this->belongsTo(Word::class);
    }
}
