<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** StudySession { sessionDate, newCount, reviewCount, correctCount, wrongCount, startedAt, completedAt } */
class StudySession extends Model
{
    public const QUIZ_TYPES = ['choice' => '객관식 뜻 맞추기', 'spelling' => '스펠링 입력', 'blank' => '문장 빈칸'];

    protected $fillable = ['user_id', 'kind', 'quiz_type', 'session_date', 'queue', 'new_count', 'review_count', 'correct_count', 'wrong_count', 'started_at', 'completed_at'];

    protected $casts = ['queue' => 'array', 'session_date' => 'date', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
}
