<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Course { title, description, level, cover, status } — 과정 → 세트 → 단어(16장) */
class Course extends Model
{
    public const STATUSES = ['draft' => '임시저장', 'published' => '공개', 'hidden' => '비공개'];

    protected $fillable = ['title', 'description', 'level', 'cover_path', 'status', 'sort_order'];

    public function studySets(): HasMany
    {
        return $this->hasMany(StudySet::class)->orderBy('sequence')->orderBy('id');
    }
}
