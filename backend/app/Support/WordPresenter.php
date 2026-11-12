<?php

namespace App\Support;

use App\Models\Word;

/** 단어 응답 모양 — 관리자(전체 칸) / 앱 카드(8장: 앞면·뒷면, 뜻 표시·발음 모드 적용) */
class WordPresenter
{
    public const FIELDS = ['word', 'part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level', 'category_id',
        'pronunciation_text', 'synonyms', 'antonyms', 'tags', 'image_prompt'];

    public static function row(Word $w): array
    {
        $draft = $w->ai_draft ?? [];

        return [
            'id' => $w->id, 'word' => $w->word, 'part_of_speech' => $w->part_of_speech,
            'meaning_ko' => $w->meaning_ko ?: ($draft['meaning_ko'] ?? null), 'level' => $w->level ?: ($draft['level'] ?? null),
            'category' => $w->category?->name, 'status' => $w->status, 'source' => $w->source,
            'has_us' => (bool) $w->pronunciation_us_path, 'has_uk' => (bool) $w->pronunciation_uk_path, 'has_image' => (bool) $w->image_path,
            'missing' => $w->missingRequired(), 'updated_at' => $w->updated_at,
        ];
    }

    public static function admin(Word $w): array
    {
        return $w->only(array_merge(['id'], self::FIELDS, ['contexts', 'image_license', 'status', 'source', 'ai_draft', 'review_note', 'review_requested_at', 'reviewed_at', 'published_at', 'created_at', 'updated_at']))
            + [
                'category' => $w->category?->name,
                'reviewer' => $w->reviewer?->name,
                'pronunciation_us_url' => $w->fileUrl($w->pronunciation_us_path),
                'pronunciation_uk_url' => $w->fileUrl($w->pronunciation_uk_path),
                'image_url' => $w->fileUrl($w->image_path),
                'missing' => $w->missingRequired(),
                'study_sets' => $w->studySets()->get(['study_sets.id', 'study_sets.title'])->map->only(['id', 'title']),
            ];
    }

    /**
     * 앱 학습 카드 — 앞면: 영단어·품사·미국/영국 발음·예문 빈칸 / 뒷면: 영한(뜻·예문·해석) · 영영(정의·예문) · 영한+영영(전부).
     * 발음 URL이 없으면 null(앱은 버튼 비활성 또는 TTS fallback, 25장). 이미지가 없으면 null(영역 숨김).
     */
    public static function card(Word $w, array $pref): array
    {
        $mode = $pref['definition_mode'];
        $pron = $pref['pronunciation_mode'];
        // 발음 음성 방식(서비스 설정): device면 파일 주소를 보내지 않아 앱이 휴대폰 음성으로 읽는다
        $source = $pref['audio_source'] ?? 'device';
        $file = fn (?string $path) => $source === 'device' ? null : $w->fileUrl($path);

        return [
            'id' => $w->id,
            'front' => [
                'word' => $w->word,
                'part_of_speech' => $w->part_of_speech,
                'pronunciation_text' => $w->pronunciation_text,
                'audio_us' => in_array($pron, ['us', 'both'], true) ? $file($w->pronunciation_us_path) : null,
                'audio_uk' => in_array($pron, ['uk', 'both'], true) ? $file($w->pronunciation_uk_path) : null,
                'example_blank' => self::blank($w->example_en, $w->word),
            ],
            'back' => array_filter([
                'word' => $w->word,
                'meaning_ko' => in_array($mode, ['ko', 'ko_en'], true) ? $w->meaning_ko : null,
                'definition_en' => in_array($mode, ['en', 'ko_en'], true) ? $w->definition_en : null,
                'example_en' => $w->example_en,
                'example_ko' => in_array($mode, ['ko', 'ko_en'], true) ? $w->example_ko : null,
                'image_url' => $w->fileUrl($w->image_path),
            ], fn ($v) => $v !== null),
            'contexts' => $w->contexts ?? [],
            'definition_mode' => $mode,
            'pronunciation_mode' => $pron,
            'audio_source' => $source,
        ];
    }

    /** "He had to abandon the car." → "He had to ______ the car." (abandoned·abandons 같은 변화형도) */
    public static function blank(?string $sentence, string $word): ?string
    {
        if (! $sentence) {
            return null;
        }
        $out = preg_replace('/\b'.preg_quote($word, '/').'\w*\b/iu', '______', $sentence, 1);

        return $out === $sentence ? null : $out;
    }
}
