<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    public const STATUSES = ['draft' => '임시저장', 'published' => '게시', 'hidden' => '숨김'];

    protected $fillable = ['language', 'name', 'description', 'target_level', 'status', 'sort_order'];

    public function studySets(): HasMany
    {
        return $this->hasMany(StudySet::class)->orderBy('sort_order')->orderBy('id');
    }
}
