<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mnemonic extends Model
{
    protected $fillable = ['term_id', 'text', 'image_path'];
}
