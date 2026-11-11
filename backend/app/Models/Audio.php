<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Audio extends Model
{
    protected $table = 'audios';

    protected $fillable = ['term_id', 'example_id', 'language', 'accent', 'voice', 'path'];
}
