<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** StudySet { courseId, title, description, level, categoryId, sequence, status } + 단어 순서(20.1) */
class StudySet extends Model
{
    protected $fillable = ['course_id', 'title', 'description', 'level', 'category_id', 'sequence', 'status'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function words(): BelongsToMany
    {
        return $this->belongsToMany(Word::class, 'study_set_words')->withPivot('sequence')->orderByPivot('sequence');
    }
}
