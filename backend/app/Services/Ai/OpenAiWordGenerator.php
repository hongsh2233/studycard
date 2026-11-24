<?php

namespace App\Services\Ai;

use App\Models\Setting;
use App\Models\Word;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * OpenAI 호환 Chat Completions(JSON 응답)로 생성. 키·주소는 관리자 「서버 연동 설정」(없으면 .env OPENAI_API_KEY·OPENAI_BASE_URL), 모델·timeout은 서비스 설정.
 * 예문은 새로 지은 문장만(다른 앱·사전 문장 복사 금지 — CLAUDE.md 저작권 원칙).
 */
class OpenAiWordGenerator implements WordGenerator
{
    public function generate(string $word, ?string $partOfSpeech = null): array
    {
        $key = \App\Support\ServerConfig::get('openai_api_key');
        if (! $key) {
            throw new GenerationException('AI 키가 설정되지 않았습니다(관리자 > 서버 연동 설정에서 OpenAI 키 등록).', retryable: false);
        }

        $prompt = "English word: \"{$word}\"".($partOfSpeech ? " (part of speech: {$partOfSpeech})" : '')."\n"
            .'Return JSON with keys: part_of_speech (noun/verb/adjective/adverb/...), meaning_ko (Korean meaning, 1-3 short senses joined by " · "), '
            .'definition_en (easy English definition, max 15 words), example_en (a NEW simple sentence you wrote yourself using the word, max 12 words), '
            .'example_ko (Korean translation of example_en), level (CEFR A1-C2 estimate), synonyms (array, max 3), antonyms (array, max 3), '
            .'image_prompt (one-line prompt for a calm illustration of the meaning). Learners are Korean adults aged 40-70.';

        try {
            $res = Http::withToken($key)
                ->timeout((int) Setting::read('ai_timeout_seconds'))
                ->post(rtrim((string) \App\Support\ServerConfig::get('openai_base_url'), '/').'/chat/completions', [
                    'model' => Setting::read('ai_model'),
                    'response_format' => ['type' => 'json_object'],
                    'temperature' => 0.4,
                    'messages' => [
                        ['role' => 'system', 'content' => 'You write vocabulary card content for an English learning app. Answer with JSON only.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new GenerationException('AI 응답 시간 초과 또는 연결 실패: '.$e->getMessage());
        }
        if (! $res->successful()) {
            throw new GenerationException("AI 호출 실패(HTTP {$res->status()})", retryable: $res->status() >= 500 || $res->status() === 429);
        }

        return self::normalize(json_decode((string) $res->json('choices.0.message.content'), true));
    }

    /** 결과 스키마 검사 + 금칙 콘텐츠 필터(25장) */
    public static function normalize(mixed $data): array
    {
        if (! is_array($data)) {
            throw new GenerationException('결과 스키마 불일치 — JSON이 아닙니다.');
        }
        $out = [];
        foreach (['part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level', 'image_prompt'] as $k) {
            if (! isset($data[$k]) || ! is_string($data[$k]) || trim($data[$k]) === '') {
                throw new GenerationException("결과 스키마 불일치 — {$k} 없음");
            }
            $out[$k] = trim($data[$k]);
        }
        $out['level'] = strtoupper($out['level']);
        if (! in_array($out['level'], Word::CEFR, true)) {
            throw new GenerationException("결과 스키마 불일치 — 레벨 '{$out['level']}'");
        }
        foreach (['synonyms', 'antonyms'] as $k) {
            $out[$k] = array_values(array_slice(array_filter(array_map('strval', (array) ($data[$k] ?? [])), 'strlen'), 0, 5));
        }
        $text = mb_strtolower(implode(' ', [$out['meaning_ko'], $out['definition_en'], $out['example_en'], $out['example_ko']]));
        foreach ((array) Setting::read('ai_banned_words') as $banned) {
            if ($banned !== '' && str_contains($text, mb_strtolower((string) $banned))) {
                throw new GenerationException("금칙 콘텐츠 포함('{$banned}')", retryable: true);
            }
        }

        return $out;
    }
}
