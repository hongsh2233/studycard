<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserWordState extends Model
{
    protected $fillable = ['user_id', 'term_id', 'state', 'next_review_at', 'interval_minutes', 'ease', 'streak'];

    protected $casts = ['next_review_at' => 'datetime', 'ease' => 'float'];
}
