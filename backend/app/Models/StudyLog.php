<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** StudyLog { userId, wordId, sessionId, type, rating?, isCorrect? } — view/example_view는 통계(많이 본 단어·예문)용 */
class StudyLog extends Model
{
    // lock: 잠금화면 카드에서 알아요/몰라요
    public const TYPES = ['learn', 'review', 'quiz', 'lock', 'view', 'example_view'];

    public $timestamps = false;

    protected $fillable = ['user_id', 'word_id', 'session_id', 'type', 'rating', 'is_correct', 'created_at'];

    protected $casts = ['created_at' => 'datetime', 'is_correct' => 'boolean'];
}
