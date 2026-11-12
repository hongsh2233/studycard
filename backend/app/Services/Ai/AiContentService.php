<?php

namespace App\Services\Ai;

use App\Models\AiJobItem;
use App\Models\Setting;
use App\Models\StudySet;
use App\Models\Word;

/**
 * AI 생성 결과를 단어에 넣는다 — 원본(왼쪽)은 입력값 그대로, AI 생성값은 ai_draft(오른쪽)에. 상태는 항상 검수대기(REVIEW).
 * 재시도는 서비스 설정 ai_retry_count만큼. 실패는 숨기지 않고 FAILED로 남긴다(21장 운영 원칙).
 */
class AiContentService
{
    public function __construct(private WordGenerator $generator) {}

    /** 재시도 정책 포함 생성 */
    public function generate(string $word, ?string $pos = null, ?AiJobItem $item = null): array
    {
        $tries = 1 + max(0, (int) Setting::read('ai_retry_count'));
        $last = null;
        for ($i = 0; $i < $tries; $i++) {
            $item?->increment('attempts');
            try {
                return $this->generator->generate($word, $pos);
            } catch (GenerationException $e) {
                $last = $e;
                if (! $e->retryable) {
                    break;
                }
            }
        }
        throw $last;
    }

    /** 새 단어를 AI 초안으로 만들기(검수대기) — 이미 있으면 그 단어의 ai_draft만 새로 */
    public function draftWord(string $text, ?string $pos = null, ?AiJobItem $item = null, ?StudySet $set = null): Word
    {
        $published = Word::where('word', $text)->when($pos, fn ($q) => $q->where('part_of_speech', $pos))->where('status', 'published')->exists();
        if ($published) {
            throw new GenerationException("이미 게시된 단어입니다: {$text} — 단어 수정 화면에서 고치세요.", retryable: false);
        }
        $result = $this->generate($text, $pos, $item);
        $word = Word::where('word', $text)->where('part_of_speech', $pos ?? $result['part_of_speech'])->first()
            ?? Word::create(['word' => $text, 'part_of_speech' => $pos ?? $result['part_of_speech'], 'source' => 'ai', 'status' => 'review']);
        if ($word->status === 'published') {
            throw new GenerationException("이미 게시된 단어입니다: {$text} ({$word->part_of_speech})", retryable: false);
        }
        $word->forceFill(['ai_draft' => $result, 'status' => 'review', 'review_requested_at' => now(), 'review_note' => null])->save();
        if ($set && ! $set->words()->whereKey($word->id)->exists()) {
            $set->words()->attach($word->id, ['sequence' => (int) $set->words()->max('study_set_words.sequence') + 1]);
        }

        return $word;
    }
}
