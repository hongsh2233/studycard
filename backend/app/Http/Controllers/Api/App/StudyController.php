<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\StudySession;
use App\Services\Context\Contexts;
use App\Services\Context\ContextService;
use App\Models\Word;
use App\Services\Review\ReviewScheduler;
use App\Services\StudyService;
use App\Support\WordPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 학습(24장) — GET /study/today · POST /study/sessions · GET /study/sessions/:id/next · POST …/review · POST …/complete · GET /review/due
 * 재접속해도 오늘 안 끝난 세션을 이어서 준다(Acceptance 8).
 */
class StudyController extends Controller
{
    public function __construct(private StudyService $study) {}

    /** 오늘학습 홈 + "지금 어울리는 단어"(상황별 노출 — 시간대·날씨·계절·공휴일) */
    public function today(Request $request, ContextService $contexts): JsonResponse
    {
        $user = $request->user();
        $data = $this->study->today($user);
        if (Setting::read('context_exposure_enabled')) {
            $now = $contexts->now($user->preferenceOrDefault()->effective()['region']);
            $data['context'] = ['labels' => $now['labels'], 'weather' => $now['weather']];
            $data['context_words'] = $contexts->matchingWords($now['keys'], 3)->map(fn ($r) => [
                'id' => $r['word']->id, 'word' => $r['word']->word, 'meaning_ko' => $r['word']->meaning_ko,
                'reason' => implode(' · ', array_map(fn ($k) => Contexts::shortLabel($k), $r['matched'])),
            ])->values();
        }

        return response()->json($data);
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['today', 'extra', 'review', 'words'])],
            'word_ids' => ['required_if:mode,words', 'array', 'max:50'],
            'word_ids.*' => ['integer'],
        ]);
        $mode = $data['mode'] ?? ($request->boolean('extra_review') ? 'extra' : 'today');
        $session = $this->study->startSession($request->user(), $mode, $data['word_ids'] ?? []);
        if (empty($session->queue)) {
            return response()->json(['message' => '오늘 학습할 단어가 없습니다.', 'session' => $this->sessionData($session)], 200);
        }

        return response()->json(['session' => $this->sessionData($session)], 201);
    }

    public function next(Request $request, StudySession $session): JsonResponse
    {
        $this->own($request, $session, 'study');
        $item = $this->study->nextInSession($session);
        if (! $item) {
            return response()->json(['card' => null, 'done' => true, 'session' => $this->sessionData($session)]);
        }
        $pref = $request->user()->preferenceOrDefault()->effective();

        return response()->json([
            'card' => WordPresenter::card(Word::findOrFail($item['id']), $pref) + ['kind' => $item['kind']],
            'done' => false,
            'session' => $this->sessionData($session),
        ]);
    }

    public function review(Request $request, StudySession $session): JsonResponse
    {
        $this->own($request, $session, 'study');
        abort_if($session->completed_at, 422, '이미 끝난 세션입니다.');
        $data = $request->validate([
            'word_id' => ['required', 'integer', Rule::in(collect($session->queue)->pluck('id')->all())],
            'rating' => ['required', Rule::in(ReviewScheduler::RATINGS)],
        ]);
        $state = $this->study->rate($request->user(), $session, $data['word_id'], $data['rating']);

        return response()->json(['state' => $state->only(['status', 'next_review_at', 'review_count', 'correct_count', 'wrong_count']), 'session' => $this->sessionData($session->fresh())]);
    }

    /** 완료(27장 E) — 결과 숫자 3개 + 다음 행동 1개 */
    public function complete(Request $request, StudySession $session): JsonResponse
    {
        $this->own($request, $session, 'study');
        if (! $session->completed_at) {
            $session->update(['completed_at' => now()]);
        }
        $today = $this->study->today($request->user());

        return response()->json([
            'result' => ['learned' => $session->new_count + $session->review_count, 'correct' => $session->correct_count, 'streak_days' => $today['streak_days']],
            'next' => $today['extra_review_available'] ? ['action' => 'extra_review', 'label' => "복습 {$today['extra_review_available']}개 더 하기"] : ['action' => 'home', 'label' => '홈으로'],
        ]);
    }

    /** 복습 탭 — 오늘 복습 예정 + 오답 단어 */
    public function due(Request $request): JsonResponse
    {
        $ids = $this->study->dueWordIds($request->user());
        $words = Word::whereIn('id', $ids)->get(['id', 'word', 'meaning_ko'])->keyBy('id');

        return response()->json(['count' => $ids->count(), 'words' => $ids->map(fn ($id) => $words[$id] ?? null)->filter()->values()]);
    }

    private function own(Request $request, StudySession $session, string $kind): void
    {
        abort_unless($session->user_id === $request->user()->id && $session->kind === $kind, 404);
    }

    private function sessionData(StudySession $s): array
    {
        return $s->only(['id', 'new_count', 'review_count', 'correct_count', 'wrong_count', 'started_at', 'completed_at']) + ['total' => count($s->queue ?? [])];
    }
}
