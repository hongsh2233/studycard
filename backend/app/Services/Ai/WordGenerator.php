<?php

namespace App\Services\Ai;

/**
 * AI 단어 내용 생성(설계서 18.3) — 단어만 넣으면 품사 · 한국어 뜻 · 쉬운 영영 정의 · 예문 · 해석 · CEFR 추정 · 유의어/반의어 · 이미지 프롬프트.
 * 결과는 절대 자동 게시하지 않는다(검수대기로만). API 키는 서버 전용(29장).
 */
interface WordGenerator
{
    /**
     * @return array{part_of_speech:string, meaning_ko:string, definition_en:string, example_en:string, example_ko:string, level:string, synonyms:list<string>, antonyms:list<string>, image_prompt:string}
     *
     * @throws GenerationException timeout · 결과 스키마 불일치 · 금칙 콘텐츠 · 키 없음
     */
    public function generate(string $word, ?string $partOfSpeech = null): array;
}
