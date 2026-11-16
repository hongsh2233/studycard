<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Str;

/**
 * GPT·제미나이 연결(MCP) 키 — 최고관리자가 관리자 화면에서 직접 만들고 바꾼다(서버 .env 수정 없이).
 * 키는 settings 테이블 'mcp_key' 행에 저장(서비스 설정 화면 값 목록에는 나가지 않음).
 * 감사로그에는 키 값을 남기지 않는다.
 */
class McpKeyController extends Controller implements HasMiddleware
{
    public const SETTING_KEY = 'mcp_key';

    public static function middleware(): array
    {
        return [function ($request, $next) {
            if (! $request->user()->isSuperAdmin()) {
                return response()->json(['message' => '최고관리자만 사용할 수 있습니다.'], 403);
            }

            return $next($request);
        }];
    }

    public static function storedKey(): ?string
    {
        $value = Setting::query()->whereKey(self::SETTING_KEY)->value('value');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function show(): JsonResponse
    {
        return response()->json(['key' => self::storedKey()]);
    }

    /** 새 키 발급(기존 키는 즉시 못 쓰게 됨 — GPT·제미나이에 새 주소를 다시 넣어야 함) */
    public function store(): JsonResponse
    {
        $had = self::storedKey() !== null;
        $key = Str::random(40);
        Setting::updateOrCreate(['key' => self::SETTING_KEY], ['value' => $key]);
        Audit::log($had ? 'mcp.key_rotated' : 'mcp.key_created');

        return response()->json(['key' => $key, 'message' => $had ? '새 연결 주소를 만들었습니다. 예전 주소는 이제 쓸 수 없습니다.' : '연결 주소를 만들었습니다.']);
    }

    /** 연결 끊기 */
    public function destroy(Request $request): JsonResponse
    {
        Setting::query()->whereKey(self::SETTING_KEY)->delete();
        Audit::log('mcp.key_deleted');

        return response()->json(['key' => null, 'message' => '연결을 끊었습니다. GPT·제미나이에서 더 이상 접근할 수 없습니다.']);
    }
}
