<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\StudyLog;
use App\Models\StudySession;
use App\Models\UserWordState;
use App\Models\Word;
use App\Services\StudyService;
use App\Support\WordPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 테스트(10장) — MVP 3종: 객관식 뜻 맞추기(choice) · 스펠링 입력(spelling) · 문장 빈칸(blank).
 * 학습한 단어만 출제, 오답은 즉시 RELEARNING(우선 복습 큐). 스펠링은 대소문자 무시·앞뒤 공백 제거.
 */
class QuizController extends Controller
{
    private const SIZE = 10;

    public function __construct(private StudyService $study) {}

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(StudySession::QUIZ_TYPES))]]);
        $user = $request->user();
        $ids = UserWordState::where('user_id', $user->id)->where('status', '!=', 'new')
            ->whereHas('word', fn ($w) => $w->published()->when($data['type'] === 'blank', fn ($q) => $q->whereNotNull('example_en')))
            ->orderByRaw("case when status = 'relearning' then 0 else 1 end")->orderByDesc('wrong_count')->inRandomOrder()
            ->limit(self::SIZE)->pluck('word_id')->shuffle()->values();
        if ($ids->isEmpty()) {
            return response()->json(['message' => '먼저 오늘학습에서 단어를 익혀 주세요. 학습한 단어만 출제됩니다.'], 422);
        }
        $session = StudySession::create(['user_id' => $user->id, 'kind' => 'quiz', 'quiz_type' => $data['type'], 'session_date' => today(), 'started_at' => now(),
            'queue' => $ids->map(fn ($id) => ['id' => $id])->all()]);

        return response()->json(['session' => $this->sessionData($session)], 201);
    }

    public function next(Request $request, StudySession $session): JsonResponse
    {
        $this->own($request, $session);
        $answered = StudyLog::where('session_id', $session->id)->pluck('word_id')->all();
        $item = collect($session->queue)->first(fn ($q) => ! in_array($q['id'], $answered, true));
        if (! $item) {
            return response()->json(['question' => null, 'done' => true, 'session' => $this->sessionData($session)]);
        }
        $word = Word::findOrFail($item['id']);

        return response()->json(['question' => $this->question($session->quiz_type, $word), 'done' => false, 'session' => $this->sessionData($session)]);
    }

    /** 선택 즉시 피드백 — 정답·오답 + 정답 내용 */
    public function answer(Request $request, StudySession $session): JsonResponse
    {
        $this->own($request, $session);
        abort_if($session->completed_at, 422, '이미 끝난 테스트입니다.');
        $data = $request->validate([
            'word_id' => ['required', 'integer', Rule::in(collect($session->queue)->pluck('id')->all())],
            'answer' => ['required'],
        ]);
        abort_if(StudyLog::where('session_id', $session->id)->where('word_id', $data['word_id'])->exists(), 422, '이미 답한 문제입니다.');
        $word = Word::findOrFail($data['word_id']);
        $correct = match ($session->quiz_type) {
            'spelling' => mb_strtolower(trim((string) $data['answer'])) === mb_strtolower(trim($word->word)),
            default => (int) $data['answer'] === $word->id,   // choice · blank: 고른 보기의 word id
        };
        $this->study->quizResult($request->user(), $session, $word->id, $correct);

        return response()->json([
            'correct' => $correct,
            'answer' => ['word' => $word->word, 'meaning_ko' => $word->meaning_ko, 'example_en' => $word->example_en],
            'session' => $this->sessionData($session->fresh()),
        ]);
    }

    public function complete(Request $request, StudySession $session): JsonResponse
    {
        $this->own($request, $session);
        if (! $session->completed_at) {
            $session->update(['completed_at' => now()]);
        }
        $total = $session->correct_count + $session->wrong_count;

        return response()->json(['result' => ['total' => $total, 'correct' => $session->correct_count, 'wrong' => $session->wrong_count,
            'accuracy' => $total ? (int) round($session->correct_count / $total * 100) : 0]]);
    }

    private function question(string $type, Word $word): array
    {
        $others = Word::published()->whereKeyNot($word->id)->whereNotNull('meaning_ko')->inRandomOrder()->limit(3)->get(['id', 'word', 'meaning_ko']);
        $options = $others->push($word)->shuffle()->values();

        return match ($type) {
            'choice' => ['type' => 'choice', 'word_id' => $word->id, 'prompt' => $word->word, 'part_of_speech' => $word->part_of_speech,
                'options' => $options->map(fn ($w) => ['id' => $w->id, 'label' => $w->meaning_ko])],
            'spelling' => ['type' => 'spelling', 'word_id' => $word->id, 'prompt' => $word->meaning_ko, 'part_of_speech' => $word->part_of_speech, 'length' => mb_strlen($word->word)],
            'blank' => ['type' => 'blank', 'word_id' => $word->id, 'prompt' => WordPresenter::blank($word->example_en, $word->word) ?? $word->example_en, 'hint' => $word->example_ko,
                'options' => $options->map(fn ($w) => ['id' => $w->id, 'label' => $w->word])],
        };
    }

    private function own(Request $request, StudySession $session): void
    {
        abort_unless($session->user_id === $request->user()->id && $session->kind === 'quiz', 404);
    }

    private function sessionData(StudySession $s): array
    {
        return $s->only(['id', 'quiz_type', 'correct_count', 'wrong_count', 'completed_at']) + ['total' => count($s->queue ?? [])];
    }
}
