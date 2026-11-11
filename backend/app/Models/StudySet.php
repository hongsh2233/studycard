<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class StudySet extends Model
{
    protected $fillable = ['course_id', 'language', 'name', 'description', 'status', 'sort_order'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(Term::class)->withPivot('order')->orderByPivot('order');
    }
}
