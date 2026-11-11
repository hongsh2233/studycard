<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Term extends Model
{
    /** 지원 언어 — 같은 구조로 넓힌다(docs/03-data-model.md) */
    public const LANGUAGES = ['en' => '영어', 'ja' => '일본어', 'zh' => '중국어'];

    public const STATUSES = ['draft' => '임시저장', 'review' => '검수대기', 'published' => '게시', 'hidden' => '숨김', 'failed' => '오류'];

    public const CEFR = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];

    protected $fillable = ['language', 'text', 'reading', 'part_of_speech', 'level', 'category', 'definition', 'status', 'source'];

    public function senses(): HasMany
    {
        return $this->hasMany(Sense::class)->orderBy('order');
    }

    public function examples(): HasMany
    {
        return $this->hasMany(Example::class);
    }

    public function mnemonics(): HasMany
    {
        return $this->hasMany(Mnemonic::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(TermImage::class);
    }

    public function audios(): HasMany
    {
        return $this->hasMany(Audio::class);
    }

    public function studySets(): BelongsToMany
    {
        return $this->belongsToMany(StudySet::class)->withPivot('order');
    }
}
