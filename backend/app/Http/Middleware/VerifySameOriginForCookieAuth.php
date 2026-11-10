<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * InjectBearerTokenFromCookie가 HttpOnly 쿠키 값을 Authorization 헤더로 승격시키면서,
 * "브라우저가 Bearer 토큰을 요청에 자동으로 실어 보내지 않는다"는 Sanctum 토큰 인증 본연의
 * CSRF 방어 전제가 깨진다 — 쿠키는 크로스사이트 요청에도 브라우저가 자동으로 첨부하기
 * 때문이다. 쿠키로 인증된(= InjectBearerTokenFromCookie가 auth_cookie_source 속성을 남긴)
 * 상태변경 요청(POST/PUT/PATCH/DELETE)에 한해, Origin(없으면 Referer)이 이 서버 자신과
 * 정확히 같은 스킴+호스트+포트일 때만 통과시킨다. 명시적으로 Authorization 헤더를 들고 온
 * API 클라이언트(속성 없음)와 안전한 조회 요청(GET/HEAD/OPTIONS)은 검사 대상이 아니다.
 */
class VerifySameOriginForCookieAuth
{
    private const UNSAFE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(Request $request, Closure $next): Response
    {
        if (!in_array($request->method(), self::UNSAFE_METHODS, true)) {
            return $next($request);
        }

        if (!$request->attributes->has('auth_cookie_source')) {
            return $next($request);
        }

        $origin = $request->headers->get('Origin') ?: $this->originFromReferer($request);

        abort_if(
            $origin === null || $origin !== $request->getSchemeAndHttpHost(),
            403,
            '허용되지 않은 출처의 요청입니다.',
        );

        return $next($request);
    }

    private function originFromReferer(Request $request): ?string
    {
        $referer = $request->headers->get('Referer');
        if (!$referer) {
            return null;
        }

        $parts = parse_url($referer);
        if (!isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $origin = "{$parts['scheme']}://{$parts['host']}";

        return isset($parts['port']) ? "{$origin}:{$parts['port']}" : $origin;
    }
}
