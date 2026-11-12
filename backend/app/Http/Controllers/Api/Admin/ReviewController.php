<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiJobItem;
use App\Models\Word;
use App\Services\Ai\AiContentService;
use App\Services\Ai\GenerationException;
use App\Support\Audit;
use App\Support\WordPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 콘텐츠 검수(설계서 19장) — 좌: 원본/입력값, 우: AI 생성/수정값. 행동: 승인 · 수정 후 승인 · 반려 · 재생성.
 * 승인하면 REVIEW → PUBLISHED, 승인자·시간 기록. AI 콘텐츠는 이 화면을 거치지 않으면 공개되지 않는다.
 */
class ReviewController extends Controller
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $page = Word::with('category:id,name')->where('status', 'review')
            ->when($request->query('source'), fn ($q, $v) => $q->where('source', $v))
            ->orderBy('review_requested_at')->orderBy('id')->paginate(50);

        return response()->json($this->paginated($page, fn (Word $w) => WordPresenter::row($w) + [
            'review_requested_at' => $w->review_requested_at,
            'overdue' => $w->review_requested_at && $w->review_requested_at->lt(now()->subDay()),
        ]));
    }

    /** 승인(우측 값 그대로) / 수정 후 승인(우측을 고친 값) — values가 오면 그 값으로 저장 */
    public function approve(Request $request, Word $word): JsonResponse
    {
        abort_unless($request->user()->canPublish(), 403, '게시 권한이 없습니다.');
        abort_unless($word->status === 'review', 422, '검수대기 상태가 아닙니다.');
        $data = $request->validate([
            'values' => ['nullable', 'array'],
            'values.part_of_speech' => ['nullable', 'string', 'max:40'],
            'values.meaning_ko' => ['nullable', 'string', 'max:255'],
            'values.definition_en' => ['nullable', 'string', 'max:1000'],
            'values.example_en' => ['nullable', 'string', 'max:1000'],
            'values.example_ko' => ['nullable', 'string', 'max:1000'],
            'values.level' => ['nullable', Rule::in(Word::CEFR)],
            'values.category_id' => ['nullable', 'exists:categories,id'],
            'values.synonyms' => ['nullable', 'array'],
            'values.antonyms' => ['nullable', 'array'],
            'values.image_prompt' => ['nullable', 'string', 'max:500'],
        ]);
        $before = $word->only(WordPresenter::FIELDS);
        $edited = array_key_exists('values', $data) && $data['values'] !== null;
        $values = $edited ? $data['values'] : array_intersect_key($word->ai_draft ?? [], array_flip(Word::AI_FIELDS));
        $word->fill(array_filter($values, fn ($v) => $v !== null && $v !== ''));

        if ($missing = $word->missingRequired()) {
            return response()->json(['message' => '필수 칸을 채워야 승인할 수 있습니다: '.implode(', ', $missing), 'errors' => ['missing' => $missing]], 422);
        }
        $word->fill(['status' => 'published', 'published_at' => now(), 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'ai_draft' => null, 'review_note' => null])->save();
        AiJobItem::where('word_id', $word->id)->where('status', 'review_required')->update(['status' => 'completed']);
        Audit::log($edited ? 'word.approved_edited' : 'word.approved', $word, $before, $word->only(WordPresenter::FIELDS));

        return response()->json(['word' => WordPresenter::admin($word->fresh()), 'message' => $edited ? '수정 후 승인했습니다(게시).' : '승인했습니다(게시).']);
    }

    /** 반려 — 사유와 함께 임시저장으로 돌려보낸다 */
    public function reject(Request $request, Word $word): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => '반려 사유']);
        abort_unless($word->status === 'review', 422, '검수대기 상태가 아닙니다.');
        $word->update(['status' => 'draft', 'review_note' => $data['reason'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        AiJobItem::where('word_id', $word->id)->where('status', 'review_required')->update(['status' => 'failed', 'error' => '반려: '.$data['reason']]);
        Audit::log('word.rejected', $word, null, ['reason' => $data['reason']]);

        return response()->json(['message' => '반려했습니다. 단어는 임시저장으로 돌아갑니다.']);
    }

    /** 재생성 — 우측(AI 생성값)만 새로. 원본은 그대로 */
    public function regenerate(Word $word, AiContentService $ai): JsonResponse
    {
        abort_if($word->status === 'published', 422, '게시된 단어는 단어 수정 화면에서 고치세요.');
        try {
            $draft = $ai->generate($word->word, $word->part_of_speech);
        } catch (GenerationException $e) {
            return response()->json(['message' => 'AI 재생성 실패: '.$e->getMessage()], 422);
        }
        $word->update(['ai_draft' => $draft, 'status' => 'review', 'review_requested_at' => $word->review_requested_at ?? now()]);
        Audit::log('word.regenerated', $word, null, ['word' => $word->word]);

        return response()->json(['word' => WordPresenter::admin($word->fresh()), 'message' => 'AI 생성값을 새로 만들었습니다.']);
    }
}
