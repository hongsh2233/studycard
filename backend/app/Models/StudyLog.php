<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyLog extends Model
{
    public const EVENTS = ['term_viewed', 'example_viewed', 'word_rated', 'quiz_answered'];

    public $timestamps = false;

    protected $fillable = ['user_id', 'term_id', 'example_id', 'event', 'result', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
