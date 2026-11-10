<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Answer extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'term_id', 'source', 'result', 'answered_at'];

    protected $casts = ['answered_at' => 'datetime'];
}
