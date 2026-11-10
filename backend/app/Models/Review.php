<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $fillable = ['user_id', 'term_id', 'due_on', 'interval_days', 'ease', 'streak'];

    protected $casts = ['due_on' => 'date', 'ease' => 'float'];
}
