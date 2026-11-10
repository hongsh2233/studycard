<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * auth:sanctum이 기대하는 "Authorization: Bearer <token>" 헤더를, 프론트가 더 이상 JS로
 * 들고 있지 않는 HttpOnly 쿠키에서 대신 채워 넣는다. 라우트 그룹마다 파라미터로 쿠키
 * 이름을 다르게(콤마로 여러 개 지정 가능, member_token/admin_token) 지정해 같은 브라우저에서
 * 회원/관리자 세션이 서로 안 섞이게 한다 — auth:sanctum보다 반드시 먼저 실행되어야 한다.
 * 여러 쿠키 이름이 주어지면 앞에서부터 먼저 존재하는 것을 쓰고, 어떤 쿠키가 실제 인증에
 * 쓰였는지를 request attribute(auth_cookie_source)에 남겨 컨트롤러(로그아웃 등)가
 * 그 쿠키만 지울 수 있게 한다.
 */
class InjectBearerTokenFromCookie
{
    public function handle(Request $request, Closure $next, string ...$cookieNames): Response
    {
        if (!$request->headers->has('Authorization')) {
            foreach ($cookieNames as $cookieName) {
                $token = $request->cookie($cookieName);
                if ($token) {
                    $request->headers->set('Authorization', 'Bearer ' . $token);
                    $request->attributes->set('auth_cookie_source', $cookieName);
                    break;
                }
            }
        }

        return $next($request);
    }
}
