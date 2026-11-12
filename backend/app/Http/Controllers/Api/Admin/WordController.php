<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Word;
use App\Services\Ai\AiContentService;
use App\Services\Ai\GenerationException;
use App\Support\Audit;
use App\Support\WordPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * 콘텐츠관리 · 단어(설계서 16·17·18.1장). 개별 등록 버튼: 임시저장(draft) · 검수요청(review) · 게시(published, 권한 보유자만).
 * 검수요청·게시는 17장 필수 칸이 다 차야 한다. 변경은 감사로그에 이전값 → 변경값으로.
 */
class WordController extends Controller
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $page = Word::query()->with('category:id,name')
            ->when($request->query('level'), fn ($q, $v) => $q->where('level', $v))
            ->when($request->query('category_id'), fn ($q, $v) => $q->where('category_id', $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('source'), fn ($q, $v) => $q->where('source', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('word', 'like', "%{$v}%")
                ->orWhere('meaning_ko', 'like', "%{$v}%")->orWhere('tags', 'like', "%{$v}%")))
            ->when($request->query('missing_audio'), fn ($q) => $q->where(fn ($w) => $w->whereNull('pronunciation_us_path')->orWhereNull('pronunciation_uk_path')))
            ->orderBy($request->query('sort') === 'recent' ? 'updated_at' : 'word', $request->query('sort') === 'recent' ? 'desc' : 'asc')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 50))));

        return response()->json($this->paginated($page, fn (Word $w) => WordPresenter::row($w)) + [
            'status_counts' => Word::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(Word $word): JsonResponse
    {
        return response()->json(['word' => WordPresenter::admin($word->load('category', 'reviewer'))]);
    }

    public function store(Request $request): JsonResponse
    {
        [$data, $status] = $this->validated($request);
        $word = DB::transaction(function () use ($request, $data, $status) {
            $word = Word::create($data + ['source' => 'manual', 'status' => 'draft']);
            $this->syncFiles($request, $word);
            $this->applyStatus($request, $word, $status);

            return $word;
        });
        Audit::log('word.created', $word, null, $this->auditable($word));

        return response()->json(['word' => WordPresenter::admin($word->fresh()), 'message' => $this->savedMessage($word->status)], 201);
    }

    public function update(Request $request, Word $word): JsonResponse
    {
        [$data, $status] = $this->validated($request, $word);
        $before = $this->auditable($word);
        DB::transaction(function () use ($request, $word, $data, $status) {
            $word->update($data);
            $this->syncFiles($request, $word);
            $this->applyStatus($request, $word, $status);
        });
        Audit::log('word.updated', $word, $before, $this->auditable($word->fresh()));

        return response()->json(['word' => WordPresenter::admin($word->fresh()), 'message' => $this->savedMessage($word->status)]);
    }

    public function destroy(Word $word): JsonResponse
    {
        foreach (['pronunciation_us_path', 'pronunciation_uk_path', 'image_path'] as $f) {
            if ($word->{$f}) {
                Storage::disk('public')->delete($word->{$f});
            }
        }
        Audit::log('word.deleted', $word, $this->auditable($word));
        $word->delete();

        return response()->json(['message' => '단어를 지웠습니다.']);
    }

    /** 여러 단어 한 번에 — 검수요청 · 게시 · 숨김 · 임시저장 */
    public function bulkStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in(['draft', 'review', 'published', 'hidden'])],
        ]);
        if ($data['status'] === 'published' && ! $request->user()->canPublish()) {
            return response()->json(['message' => '게시 권한이 없습니다.'], 403);
        }
        $words = Word::whereIn('id', $data['ids'])->get();
        $skipped = [];
        foreach ($words as $w) {
            if (in_array($data['status'], ['review', 'published'], true) && $w->missingRequired()) {
                $skipped[] = $w->word;

                continue;
            }
            $w->update($this->statusFields($data['status'], $request));
        }
        $done = $words->count() - count($skipped);
        Audit::log('word.bulk_status', null, ['ids' => $data['ids']], ['status' => $data['status'], 'count' => $done, 'skipped' => $skipped]);

        return response()->json([
            'message' => "{$done}개를 ".Word::STATUSES[$data['status']].'(으)로 바꿨습니다.'.($skipped ? ' 필수 칸이 빈 '.count($skipped).'개는 건너뜀: '.implode(', ', array_slice($skipped, 0, 10)) : ''),
            'skipped' => $skipped,
        ]);
    }

    /** AI 단건 생성(18.3) — 단어만 넣으면 내용을 만들어 검수대기로. 자동 게시 금지. */
    public function aiGenerate(Request $request, AiContentService $ai): JsonResponse
    {
        $data = $request->validate([
            'word' => ['required', 'string', 'max:120'],
            'part_of_speech' => ['nullable', 'string', 'max:40'],
        ], [], ['word' => '단어']);
        try {
            $word = $ai->draftWord(trim($data['word']), $data['part_of_speech'] ?? null);
        } catch (GenerationException $e) {
            return response()->json(['message' => 'AI 생성 실패: '.$e->getMessage()], 422);
        }
        Audit::log('word.ai_generated', $word, null, ['word' => $word->word]);

        return response()->json(['word' => WordPresenter::admin($word), 'message' => 'AI가 내용을 만들었습니다. 검수 화면에서 확인 후 승인하세요.'], 201);
    }

    /** @return array{0: array, 1: ?string} */
    private function validated(Request $request, ?Word $word = null): array
    {
        $data = $request->validate([
            'word' => ['required', 'string', 'max:120',
                Rule::unique('words')->where(fn ($q) => $q->where('part_of_speech', $request->input('part_of_speech') ?: null))->ignore($word?->id)],
            'part_of_speech' => ['nullable', 'string', 'max:40'],
            'meaning_ko' => ['nullable', 'string', 'max:255'],
            'definition_en' => ['nullable', 'string', 'max:1000'],
            'example_en' => ['nullable', 'string', 'max:1000'],
            'example_ko' => ['nullable', 'string', 'max:1000'],
            'level' => ['nullable', Rule::in(Word::CEFR)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'pronunciation_text' => ['nullable', 'string', 'max:120'],
            'image_license' => ['nullable', 'string', 'max:120'],
            'synonyms' => ['nullable', 'string', 'max:500'],
            'antonyms' => ['nullable', 'string', 'max:500'],
            'tags' => ['nullable', 'string', 'max:500'],
            'contexts' => ['nullable', 'array'],
            'contexts.*' => [Rule::in(array_keys(\App\Services\Context\Contexts::all()))],
            'action' => ['nullable', Rule::in(['draft', 'review', 'publish', 'hide', 'keep'])],
            'audio_us' => ['nullable', 'file', 'mimes:mp3,m4a,ogg,wav,aac', 'max:4096'],
            'audio_uk' => ['nullable', 'file', 'mimes:mp3,m4a,ogg,wav,aac', 'max:4096'],
            'image' => ['nullable', 'image', 'max:4096'],
            'remove_audio_us' => ['nullable', 'boolean'],
            'remove_audio_uk' => ['nullable', 'boolean'],
            'remove_image' => ['nullable', 'boolean'],
        ], [], ['word' => '단어', 'audio_us' => '미국 발음', 'audio_uk' => '영국 발음', 'image' => '이미지', 'category_id' => '카테고리']);

        $list = fn (?string $v) => $v === null || trim($v) === '' ? null : array_values(array_filter(array_map('trim', preg_split('/[,;]/', $v))));

        return [[
            'word' => trim($data['word']),
            'part_of_speech' => ($data['part_of_speech'] ?? null) ?: null,
            'meaning_ko' => $data['meaning_ko'] ?? null, 'definition_en' => $data['definition_en'] ?? null,
            'example_en' => $data['example_en'] ?? null, 'example_ko' => $data['example_ko'] ?? null,
            'level' => $data['level'] ?? null, 'category_id' => $data['category_id'] ?? null,
            'pronunciation_text' => $data['pronunciation_text'] ?? null, 'image_license' => $data['image_license'] ?? null,
            'synonyms' => $list($data['synonyms'] ?? null), 'antonyms' => $list($data['antonyms'] ?? null), 'tags' => $list($data['tags'] ?? null),
            // 상황별 노출 꼬리표 — 화면은 항상 보내므로(빈 배열 포함) 없으면 비움
            'contexts' => array_values(array_unique($data['contexts'] ?? [])) ?: null,
        ], $data['action'] ?? 'keep'];
    }

    /** 버튼에 따른 상태 — 검수요청·게시는 필수 칸 검사, 게시는 권한 검사 */
    private function applyStatus(Request $request, Word $word, ?string $action): void
    {
        $target = ['draft' => 'draft', 'review' => 'review', 'publish' => 'published', 'hide' => 'hidden'][$action] ?? null;
        if (! $target) {
            return;
        }
        if ($target === 'published' && ! $request->user()->canPublish()) {
            abort(response()->json(['message' => '게시 권한이 없습니다. 검수요청으로 저장해 주세요.'], 403));
        }
        if (in_array($target, ['review', 'published'], true) && ($missing = $word->fresh()->missingRequired())) {
            abort(response()->json(['message' => '필수 칸을 채워 주세요: '.implode(', ', $missing), 'errors' => ['missing' => $missing]], 422));
        }
        $word->update($this->statusFields($target, $request));
    }

    private function statusFields(string $status, Request $request): array
    {
        return ['status' => $status] + match ($status) {
            'review' => ['review_requested_at' => now(), 'review_note' => null],
            'published' => ['published_at' => now(), 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()],
            default => [],
        };
    }

    private function syncFiles(Request $request, Word $word): void
    {
        $disk = Storage::disk('public');
        foreach (['audio_us' => 'pronunciation_us_path', 'audio_uk' => 'pronunciation_uk_path', 'image' => 'image_path'] as $input => $column) {
            if (($request->boolean("remove_{$input}") || $request->hasFile($input)) && $word->{$column}) {
                $disk->delete($word->{$column});
                $word->{$column} = null;
            }
            if ($request->hasFile($input)) {
                $word->{$column} = $request->file($input)->store($input === 'image' ? "words/{$word->id}" : "audio/{$word->id}", 'public');
            }
        }
        $word->save();
    }

    private function auditable(Word $w): array
    {
        return $w->only(['word', 'part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level', 'category_id', 'status']);
    }

    private function savedMessage(string $status): string
    {
        return ['draft' => '임시저장했습니다.', 'review' => '검수요청했습니다.', 'published' => '게시했습니다.', 'hidden' => '숨김으로 저장했습니다.', 'failed' => '저장했습니다.'][$status] ?? '저장했습니다.';
    }
}
