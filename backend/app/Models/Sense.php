<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sense extends Model
{
    protected $fillable = ['term_id', 'meaning_lang', 'meaning', 'order'];
}
