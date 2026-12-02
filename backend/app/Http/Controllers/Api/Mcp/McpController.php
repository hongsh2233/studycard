<?php

namespace App\Http\Controllers\Api\Mcp;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Word;
use App\Support\Audit;
use App\Support\StudyStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * GPT 연동 MCP 서버(대표님 지시 2026-11-11) — Streamable HTTP(JSON 응답) 방식의 JSON-RPC 2.0.
 * 주소: POST /api/mcp/{key}  (키는 서버 .env의 MCP_API_KEYS — jia-board처럼 주소에 키를 넣는 방식이라
 * ChatGPT 커넥터에 "인증 없음"으로 등록할 수 있다).
 *
 * GPT가 할 수 있는 것: 영단어 검색·조회, 카테고리 조회, 단어 초안 등록(항상 '검수대기' — 자동 게시 금지, 설계서 15·18장),
 * 검수대기 목록, 학습 통계 조회. 게시·삭제·회원 정보는 일부러 열지 않는다.
 */
class McpController extends Controller
{
    private const PROTOCOL = '2025-06-18';

    private const ACTOR = 'GPT(MCP)';

    public function handle(Request $request, string $key): JsonResponse|Response
    {
        // 관리자 화면에서 만든 키 + 서버 .env(MCP_API_KEYS) 키
        $keys = array_values(array_filter([...config('studycard.mcp_keys'), \App\Http\Controllers\Api\Admin\McpKeyController::storedKey()]));
        if (! $keys ||! collect($keys)->contains(fn ($k) => hash_equals($k, $key))) {
            return response()->json(['message' => 'Not Found'], 404);
        }

        $msg = $request->json()->all();
        $id = $msg['id'] ?? null;
        $method = $msg['method'] ?? '';

        // 알림(id 없음)은 응답 본문 없이 202
        if ($id === null) {
            return response('', 202);
        }

        try {
            $result = match ($method) {
                'initialize' => [
                    'protocolVersion' => $msg['params']['protocolVersion'] ?? self::PROTOCOL,
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => ['name' => 'studycard', 'version' => '2.0.0'],
                    'instructions' => '영단어 스터디 카드 콘텐츠 도구(영어 단어만). 단어를 만들 땐 create_word_draft를 쓰고, 등록된 단어는 사람이 검수 화면에서 승인한 뒤에만 앱에 나간다. 같은 단어는 search_words로, 카테고리는 list_categories로 먼저 확인할 것.',
                ],
                'ping' => (object) [],
                'tools/list' => ['tools' => $this->tools()],
                'tools/call' => $this->call($msg['params']['name'] ?? '', $msg['params']['arguments'] ?? []),
                default => throw new \DomainException("지원하지 않는 메서드: {$method}", -32601),
            };

            return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
        } catch (\DomainException $e) {
            return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $e->getCode() ?: -32602, 'message' => $e->getMessage()]]);
        }
    }

    private function tools(): array
    {
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];

        // ChatGPT 등은 annotations가 없는 도구를 모두 쓰기로 보고 확인·차단한다(12-02) — 조회는 읽기 전용,
        // 등록은 삭제·외부 영향 없음으로 표시. create_word_draft만 쓰기(항상 검수대기).
        $readOnly = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $annotations = [
            'search_words' => ['title' => '단어 검색'] + $readOnly,
            'get_word' => ['title' => '단어 보기'] + $readOnly,
            'list_categories' => ['title' => '카테고리 목록'] + $readOnly,
            'create_word_draft' => ['title' => '단어 초안 등록(검수대기)', 'readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            'list_review_queue' => ['title' => '검수대기 목록'] + $readOnly,
            'get_stats' => ['title' => '학습 통계'] + $readOnly,
        ];

        return array_map(fn (array $t) => $t + ['title' => $annotations[$t['name']]['title'], 'annotations' => $annotations[$t['name']]], [
            ['name' => 'search_words', 'description' => '영단어 검색(단어나 한국어 뜻). 등록 전 중복 확인용.', 'inputSchema' => ['type' => 'object', 'properties' => [
                'q' => $str('검색어'), 'status' => $str('draft / review / published / hidden / failed'),
                'limit' => ['type' => 'integer', 'description' => '최대 50'],
            ]]],
            ['name' => 'get_word', 'description' => '단어 한 개의 전체 내용(한국어 뜻·영영 정의·예문·해석·CEFR·카테고리·상태).', 'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']]],
            ['name' => 'list_categories', 'description' => '카테고리 이름 목록(create_word_draft의 category에 이 이름을 쓴다).', 'inputSchema' => ['type' => 'object', 'properties' => (object) []]],
            ['name' => 'create_word_draft', 'description' => '영단어 초안 등록. 항상 검수대기(review)로 들어가며 관리자가 검수 화면에서 승인해야 앱에 나간다. 예문은 직접 지은 문장만(다른 앱·사전 문장 복사 금지).', 'inputSchema' => ['type' => 'object', 'properties' => [
                'word' => $str('영단어'), 'part_of_speech' => $str('품사(noun, verb …)'), 'meaning_ko' => $str('한국어 뜻(여러 뜻은 " · "로)'),
                'definition_en' => $str('쉬운 영영 정의'), 'example_en' => $str('영문 예문'), 'example_ko' => $str('예문 해석'),
                'level' => $str('CEFR A1~C2'), 'category' => $str('카테고리 이름(list_categories)'), 'pronunciation_text' => $str('발음기호'),
                'synonyms' => ['type' => 'array', 'items' => ['type' => 'string']], 'antonyms' => ['type' => 'array', 'items' => ['type' => 'string']],
            ], 'required' => ['word', 'part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level']]],
            ['name' => 'list_review_queue', 'description' => '검수대기 단어 목록.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]],
            ['name' => 'get_stats', 'description' => '학습 통계 — 관리 KPI, 많이 본 단어·예문, 오답률 높은 단어, 활동 많은 회원(닉네임).', 'inputSchema' => ['type' => 'object', 'properties' => ['days' => ['type' => 'integer', 'description' => '기간(일), 기본 30']]]],
        ]);
    }

    private function call(string $name, array $args): array
    {
        $data = match ($name) {
            'search_words' => $this->searchWords($args),
            'get_word' => $this->getWord($args),
            'list_categories' => Category::orderBy('sort_order')->orderBy('name')->pluck('name'),
            'create_word_draft' => $this->createDraft($args),
            'list_review_queue' => Word::where('status', 'review')->orderBy('review_requested_at')->limit(min(100, (int) ($args['limit'] ?? 30)))->get()
                ->map(fn ($w) => ['id' => $w->id, 'word' => $w->word, 'meaning_ko' => $w->meaning_ko ?? ($w->ai_draft['meaning_ko'] ?? null), 'source' => $w->source]),
            'get_stats' => $this->stats($args),
            default => throw new \DomainException("없는 도구: {$name}", -32602),
        };

        return ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]]];
    }

    private function searchWords(array $args): mixed
    {
        $q = trim((string) ($args['q'] ?? ''));

        return Word::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('word', 'like', "%{$q}%")->orWhere('meaning_ko', 'like', "%{$q}%")))
            ->when($args['status'] ?? null, fn ($w, $v) => $w->where('status', $v))
            ->orderBy('word')->limit(min(50, (int) ($args['limit'] ?? 20)))->get()
            ->map(fn ($w) => $w->only(['id', 'word', 'part_of_speech', 'meaning_ko', 'level', 'status']));
    }

    private function getWord(array $args): array
    {
        $word = Word::with('category')->find((int) ($args['id'] ?? 0));
        if (! $word) {
            throw new \DomainException('단어를 찾을 수 없습니다.', -32602);
        }

        return $word->only(['id', 'word', 'part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level', 'pronunciation_text', 'synonyms', 'antonyms', 'status'])
            + ['category' => $word->category?->name];
    }

    private function createDraft(array $args): array
    {
        $v = Validator::make($args, [
            'word' => ['required', 'string', 'max:120'],
            'part_of_speech' => ['required', 'string', 'max:40'],
            'meaning_ko' => ['required', 'string', 'max:255'],
            'definition_en' => ['required', 'string', 'max:1000'],
            'example_en' => ['required', 'string', 'max:1000'],
            'example_ko' => ['required', 'string', 'max:1000'],
            'level' => ['required', Rule::in(Word::CEFR)],
            'category' => ['nullable', 'string', 'max:40'],
            'pronunciation_text' => ['nullable', 'string', 'max:120'],
            'synonyms' => ['nullable', 'array', 'max:5'],
            'antonyms' => ['nullable', 'array', 'max:5'],
        ]);
        if ($v->fails()) {
            throw new \DomainException('입력 오류: '.implode(' ', $v->errors()->all()), -32602);
        }
        $d = $v->validated();
        if (Word::where('word', $d['word'])->where('part_of_speech', $d['part_of_speech'])->exists()) {
            throw new \DomainException("이미 등록된 단어입니다: {$d['word']} ({$d['part_of_speech']})", -32602);
        }
        $category = isset($d['category']) ? Category::where('name', $d['category'])->first() : null;
        if (isset($d['category']) && ! $category) {
            throw new \DomainException("없는 카테고리: {$d['category']} — list_categories로 확인하세요.", -32602);
        }

        $word = Word::create([
            'word' => $d['word'], 'part_of_speech' => $d['part_of_speech'], 'category_id' => $category?->id,
            'pronunciation_text' => $d['pronunciation_text'] ?? null,
            'status' => 'review', 'source' => 'mcp', 'review_requested_at' => now(),
            // 검수 화면 오른쪽(AI 생성값)으로 들어간다 — 승인해야 실제 칸에 반영·게시
            'ai_draft' => array_intersect_key($d, array_flip(['part_of_speech', 'meaning_ko', 'definition_en', 'example_en', 'example_ko', 'level', 'synonyms', 'antonyms'])),
        ]);
        Audit::log('word.created', $word, null, ['word' => $word->word, 'status' => 'review'], self::ACTOR);

        return ['id' => $word->id, 'status' => 'review', 'message' => '검수대기로 등록했습니다. 관리자가 검수 화면에서 승인하면 앱에 나갑니다.'];
    }

    private function stats(array $args): array
    {
        $days = min(365, max(1, (int) ($args['days'] ?? 30)));
        $s = StudyStats::summary($days, 10);
        // GPT에는 회원 이메일을 넘기지 않는다(닉네임만)
        $s['top_members'] = collect($s['top_members'])->map(fn ($m) => ['nickname' => $m->nickname, 'events' => $m->events, 'active_days' => $m->active_days]);

        return ['days' => $days] + $s;
    }
}
