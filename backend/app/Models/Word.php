<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/** 설계서 17장 단어 콘텐츠 — 필수: word, partOfSpeech, meaningKo, definitionEn, exampleEn, exampleKo, level, categoryId */
class Word extends Model
{
    public const STATUSES = ['draft' => '임시저장', 'review' => '검수대기', 'published' => '게시', 'hidden' => '숨김', 'failed' => '오류'];

    public const SOURCES = ['manual' => '직접 입력', 'csv' => 'CSV', 'ai' => 'AI 생성', 'mcp' => 'GPT(MCP)'];

    public const CEFR = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];

    /** 검수요청·게시 전에 채워져 있어야 하는 칸(17장 필수) */
    public const REQUIRED = [
        'word' => '단어', 'part_of_speech' => '품사', 'meaning_ko' => '한국어 뜻', 'definition_en' => '영영 정의',
        'example_en' => '영문 예문', 'example_ko' => '예문 해석', 'level' => 'CEFR', 'category_id' => '카테고리',
    ];

    /** AI가 만드는 칸(18.3) — 검수 화면 좌우 비교 대상 */
    public const AI_FIELDS = ['part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level', 'synonyms', 'antonyms', 'image_prompt'];

    protected $fillable = [
        'word', 'part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level', 'category_id',
        'pronunciation_text', 'pronunciation_us_path', 'pronunciation_uk_path', 'image_path', 'image_license',
        'synonyms', 'antonyms', 'tags', 'contexts', 'image_prompt', 'status', 'source', 'ai_draft', 'review_note',
        'review_requested_at', 'reviewed_by', 'reviewed_at', 'published_at',
    ];

    protected $casts = [
        'synonyms' => 'array', 'antonyms' => 'array', 'tags' => 'array', 'contexts' => 'array', 'ai_draft' => 'array',
        'review_requested_at' => 'datetime', 'reviewed_at' => 'datetime', 'published_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function studySets(): BelongsToMany
    {
        return $this->belongsToMany(StudySet::class, 'study_set_words')->withPivot('sequence');
    }

    /** 사용자에게 노출되는 단어 — 게시 상태만(Acceptance 11: REVIEW 콘텐츠는 노출 안 됨) */
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('words.status', 'published');
    }

    /** 비어 있는 필수 칸 이름 목록 */
    public function missingRequired(): array
    {
        return array_values(array_filter(self::REQUIRED, fn ($label, $field) => blank($this->{$field}), ARRAY_FILTER_USE_BOTH));
    }

    public function fileUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
