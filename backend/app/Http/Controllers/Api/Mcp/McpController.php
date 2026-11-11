<?php

namespace App\Http\Controllers\Api\Mcp;

use App\Http\Controllers\Controller;
use App\Models\Term;
use App\Support\Audit;
use App\Support\StudyStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * GPT 연동 MCP 서버(대표님 지시 2026-11-11) — Streamable HTTP(JSON 응답) 방식의 JSON-RPC 2.0.
 * 주소: POST /api/mcp/{key}  (키는 서버 .env의 MCP_API_KEYS — jia-board처럼 주소에 키를 넣는 방식이라
 * ChatGPT 커넥터에 "인증 없음"으로 등록할 수 있다).
 *
 * GPT가 할 수 있는 것: 단어 검색·조회, 단어 초안 등록(항상 '검수대기' — 자동 게시 금지, 설계서 14·15장),
 * 검수대기 목록, 학습 통계 조회. 게시·삭제·회원 정보는 일부러 열지 않는다.
 */
class McpController extends Controller
{
    private const PROTOCOL = '2025-06-18';

    private const ACTOR = 'GPT(MCP)';

    public function handle(Request $request, string $key): JsonResponse|Response
    {
        $keys = config('studycard.mcp_keys');
        if (! $keys || ! collect($keys)->contains(fn ($k) => hash_equals($k, $key))) {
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
                    'serverInfo' => ['name' => 'studycard', 'version' => '1.0.0'],
                    'instructions' => '영단어 스터디 카드 콘텐츠 도구. 단어를 만들 땐 create_term_draft를 쓰고, 등록된 단어는 사람이 검수한 뒤에만 앱에 나간다. 같은 단어가 있는지 search_terms로 먼저 확인할 것.',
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

        return [
            ['name' => 'search_terms', 'description' => '단어 검색(단어 표기나 한국어 뜻). 등록 전 중복 확인용.', 'inputSchema' => ['type' => 'object', 'properties' => [
                'q' => $str('검색어'), 'language' => $str('en / ja / zh'), 'status' => $str('draft / review / published / hidden'),
                'limit' => ['type' => 'integer', 'description' => '최대 50'],
            ]]],
            ['name' => 'get_term', 'description' => '단어 한 개의 전체 내용(뜻·영영 정의·예문·상태).', 'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']]],
            ['name' => 'create_term_draft', 'description' => '단어 초안 등록. 항상 검수대기(review) 상태로 들어가며 사람이 승인해야 앱에 나간다. 예문은 자체 작성 문장만(다른 앱·사전 문장 복사 금지).', 'inputSchema' => ['type' => 'object', 'properties' => [
                'language' => $str('en / ja / zh (기본 en)'), 'text' => $str('단어'), 'reading' => $str('발음기호'),
                'part_of_speech' => $str('품사(noun, verb …)'), 'level' => $str('CEFR A1~C2'), 'category' => $str('카테고리(생활·여행 등)'),
                'definition' => $str('영영 정의'),
                'meanings' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '한국어 뜻(여러 개)'],
                'examples' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['text' => $str('예문'), 'translation' => $str('해석')], 'required' => ['text']]],
            ], 'required' => ['text', 'meanings']]],
            ['name' => 'list_review_queue', 'description' => '검수대기 단어 목록.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]],
            ['name' => 'get_stats', 'description' => '학습 통계 — 많이 본 단어·예문, 활동 많은 회원(닉네임), 합계.', 'inputSchema' => ['type' => 'object', 'properties' => ['days' => ['type' => 'integer', 'description' => '기간(일), 기본 30']]]],
        ];
    }

    private function call(string $name, array $args): array
    {
        $data = match ($name) {
            'search_terms' => $this->searchTerms($args),
            'get_term' => $this->getTerm($args),
            'create_term_draft' => $this->createDraft($args),
            'list_review_queue' => Term::with('senses')->where('status', 'review')->latest('id')->limit(min(100, (int) ($args['limit'] ?? 30)))->get()
                ->map(fn ($t) => ['id' => $t->id, 'text' => $t->text, 'meanings' => $t->senses->pluck('meaning'), 'source' => $t->source]),
            'get_stats' => $this->stats($args),
            default => throw new \DomainException("없는 도구: {$name}", -32602),
        };

        return ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]]];
    }

    private function searchTerms(array $args): mixed
    {
        $q = trim((string) ($args['q'] ?? ''));

        return Term::with('senses')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('text', 'like', "%{$q}%")->orWhereHas('senses', fn ($s) => $s->where('meaning', 'like', "%{$q}%"))))
            ->when($args['language'] ?? null, fn ($w, $v) => $w->where('language', $v))
            ->when($args['status'] ?? null, fn ($w, $v) => $w->where('status', $v))
            ->orderBy('text')->limit(min(50, (int) ($args['limit'] ?? 20)))->get()
            ->map(fn ($t) => ['id' => $t->id, 'language' => $t->language, 'text' => $t->text, 'part_of_speech' => $t->part_of_speech, 'level' => $t->level, 'status' => $t->status, 'meanings' => $t->senses->pluck('meaning')]);
    }

    private function getTerm(array $args): array
    {
        $term = Term::with(['senses', 'examples'])->find((int) ($args['id'] ?? 0));
        if (! $term) {
            throw new \DomainException('단어를 찾을 수 없습니다.', -32602);
        }

        return $term->only(['id', 'language', 'text', 'reading', 'part_of_speech', 'level', 'category', 'definition', 'status'])
            + ['meanings' => $term->senses->pluck('meaning'), 'examples' => $term->examples->map->only(['text', 'translation', 'review_status'])];
    }

    private function createDraft(array $args): array
    {
        $args['language'] ??= 'en';
        $v = Validator::make($args, [
            'language' => ['required', Rule::in(array_keys(Term::LANGUAGES))],
            'text' => ['required', 'string', 'max:120'],
            'reading' => ['nullable', 'string', 'max:160'],
            'part_of_speech' => ['nullable', 'string', 'max:40'],
            'level' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:40'],
            'definition' => ['nullable', 'string', 'max:2000'],
            'meanings' => ['required', 'array', 'min:1', 'max:10'],
            'meanings.*' => ['string', 'max:255'],
            'examples' => ['nullable', 'array', 'max:10'],
            'examples.*.text' => ['required', 'string', 'max:2000'],
            'examples.*.translation' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($v->fails()) {
            throw new \DomainException('입력 오류: '.implode(' ', $v->errors()->all()), -32602);
        }
        $d = $v->validated();
        $pos = ($d['part_of_speech'] ?? null) ?: null;
        if (Term::where('language', $d['language'])->where('text', $d['text'])->where('part_of_speech', $pos)->exists()) {
            throw new \DomainException("이미 등록된 단어입니다: {$d['text']}".($pos ? " ({$pos})" : ''), -32602);
        }

        $term = DB::transaction(function () use ($d, $pos) {
            $term = Term::create([
                'language' => $d['language'], 'text' => $d['text'], 'reading' => $d['reading'] ?? null, 'part_of_speech' => $pos,
                'level' => $d['level'] ?? null, 'category' => $d['category'] ?? null, 'definition' => $d['definition'] ?? null,
                'status' => 'review', 'source' => 'mcp',
            ]);
            foreach (array_values($d['meanings']) as $i => $m) {
                $term->senses()->create(['meaning' => $m, 'order' => $i]);
            }
            foreach ($d['examples'] ?? [] as $ex) {
                $term->examples()->create(['text' => $ex['text'], 'translation' => $ex['translation'] ?? null, 'source' => 'ai_draft']);
            }

            return $term;
        });
        Audit::log('term.created', $term, null, ['text' => $term->text, 'status' => 'review'], self::ACTOR);

        return ['id' => $term->id, 'status' => 'review', 'message' => '검수대기로 등록했습니다. 관리자가 승인하면 앱에 나갑니다.'];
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
