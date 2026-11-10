<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Deck extends Model
{
    public const KINDS = ['grade' => '학년', 'exam' => '시험', 'user' => '사용자'];

    protected $fillable = ['language', 'name', 'kind', 'description', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(Term::class)->withPivot('order')->orderByPivot('order');
    }
}
