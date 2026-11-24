<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\ServerConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * 서버 연동 설정(회의 11-24 §1) — 최고관리자만. 키·메일 계정을 .env 대신 여기서 등록(암호화 저장).
 * 비밀값은 화면에 끝 4자리만 내보내고, 감사로그에는 바뀐 항목 이름만 남긴다(값 없음).
 */
class ServerConfigController extends Controller implements HasMiddleware
{
    /** 이 화면에서 다루는 항목(MCP 키는 'GPT·제미나이 연결' 화면에서) */
    private const EDITABLE = ['openai_api_key', 'openai_base_url', 'mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from_address', 'mail_from_name', 'reset_password_url', 'terms_version'];

    public static function middleware(): array
    {
        return [function ($request, $next) {
            if (! $request->user()->isSuperAdmin()) {
                return response()->json(['message' => '최고관리자만 사용할 수 있습니다.'], 403);
            }

            return $next($request);
        }];
    }

    public function show(): JsonResponse
    {
        $items = [];
        foreach (self::EDITABLE as $name) {
            $items[$name] = [
                'secret' => ServerConfig::FIELDS[$name]['secret'],
                'value' => ServerConfig::masked($name),
                'env' => ServerConfig::stored($name) === null && ServerConfig::hasEnvFallback($name),
            ];
        }

        return response()->json(['items' => $items, 'mail_active' => $this->mailActive()]);
    }

    /**
     * 보낸 항목만 바꾼다. 비밀값은 빈칸으로 보내면 '그대로 둠', 지우려면 clear[]에 이름을 넣는다.
     */
    public function update(Request $request): JsonResponse
    {
        $rules = ['clear' => ['nullable', 'array'], 'clear.*' => ['string', 'in:'.implode(',', self::EDITABLE)]];
        foreach (self::EDITABLE as $name) {
            $f = ServerConfig::FIELDS[$name];
            $rules[$name] = array_filter(['nullable', 'string', 'max:'.$f['max'], ! empty($f['url']) ? 'url:http,https' : null]);
        }
        $rules['mail_port'] = ['nullable', 'integer', 'min:1', 'max:65535'];
        $rules['mail_from_address'] = ['nullable', 'email', 'max:200'];
        $data = $request->validate($rules);

        $changed = [];
        foreach (self::EDITABLE as $name) {
            $clear = in_array($name, $data['clear'] ?? [], true);
            if (! $clear && ! array_key_exists($name, $data)) {
                continue;
            }
            $new = $clear ? null : (isset($data[$name]) ? trim((string) $data[$name]) : null);
            if (ServerConfig::FIELDS[$name]['secret'] && ! $clear && ($new === null || $new === '')) {
                continue; // 비밀값 빈칸 = 바꾸지 않음
            }
            if (($new === '' ? null : $new) === ServerConfig::stored($name)) {
                continue;
            }
            ServerConfig::put($name, $new);
            $changed[] = $name;
        }
        if ($changed) {
            Audit::log('server_config.updated', null, null, ['changed' => $changed]);
        }

        return response()->json($this->show()->getData(true) + ['message' => $changed ? '저장했습니다.' : '바뀐 값이 없습니다.']);
    }

    /** 테스트 메일 — 지금 로그인한 관리자 메일로 보낸다 */
    public function testMail(Request $request): JsonResponse
    {
        if (! $this->mailActive()) {
            return response()->json(['message' => '메일 서버(SMTP)가 등록되지 않아 실제로 보내지 않습니다. 먼저 메일 서버를 저장해 주세요.'], 422);
        }
        $to = $request->user()->email;
        try {
            Mail::raw('영단어 스터디 카드 관리자 화면에서 보낸 테스트 메일입니다. 이 메일이 보이면 메일 설정이 정상입니다.', function ($m) use ($to) {
                $m->to($to)->subject('[영단어 스터디 카드] 테스트 메일');
            });
        } catch (\Throwable $e) {
            return response()->json(['message' => '보내지 못했습니다: '.mb_substr($e->getMessage(), 0, 300)], 422);
        }

        return response()->json(['message' => "{$to} 로 테스트 메일을 보냈습니다. 받은편지함(스팸함 포함)을 확인해 주세요."]);
    }

    /** OpenAI 키 확인 — 모델 목록을 불러 본다(비용 없음) */
    public function testAi(): JsonResponse
    {
        $key = ServerConfig::get('openai_api_key');
        if (! $key) {
            return response()->json(['message' => 'OpenAI 키가 등록되지 않았습니다.'], 422);
        }
        try {
            $res = Http::withToken($key)->timeout(15)->get(rtrim((string) ServerConfig::get('openai_base_url'), '/').'/models');
        } catch (ConnectionException $e) {
            return response()->json(['message' => '연결하지 못했습니다: '.mb_substr($e->getMessage(), 0, 200)], 422);
        }
        if ($res->status() === 401) {
            return response()->json(['message' => '키가 올바르지 않습니다(HTTP 401).'], 422);
        }
        if (! $res->successful()) {
            return response()->json(['message' => "확인 실패(HTTP {$res->status()})"], 422);
        }

        return response()->json(['message' => '정상입니다. AI 생성에 이 키를 씁니다.']);
    }

    private function mailActive(): bool
    {
        ServerConfig::applyMail();

        return config('mail.default') === 'smtp';
    }
}
