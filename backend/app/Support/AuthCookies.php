<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\Cookie;

/**
 * 회원/관리자 로그인 토큰을 URL 쿼리나 localStorage/sessionStorage가 아니라 HttpOnly 쿠키로
 * 전달한다 — XSS로 JS 코드가 실행되더라도 document.cookie/localStorage로 토큰을 훔쳐갈 수
 * 없게 하기 위함. 회원/관리자는 같은 로그인 엔드포인트(AuthController::login)를 공유하지만
 * 브라우저 한 곳에서 서로 다른 계정으로 동시에(공개 화면은 회원 A, /admin은 관리자 B) 로그인해
 * 있을 수 있어 쿠키 이름을 완전히 분리해 서로 덮어쓰지 않게 한다.
 */
class AuthCookies
{
    public const MEMBER = 'member_token';
    public const ADMIN = 'admin_token';

    /**
     * @param int $minutes 0이면 세션 쿠키(브라우저 종료 시 만료) — 기존 sessionStorage와
     * 동일한 관리자 세션 수명을 유지하기 위해 관리자 로그인엔 기본값(0)을 그대로 쓴다.
     * 회원 로그인은 기존 localStorage처럼 로그아웃 전까지 유지되도록 호출부에서 긴 값을 넘긴다.
     */
    public static function issue(string $name, string $token, int $minutes = 0): Cookie
    {
        return cookie(
            name: $name,
            value: $token,
            minutes: $minutes,
            path: '/',
            domain: null,
            secure: (bool) config('auth.cookie_secure'),
            httpOnly: true,
            sameSite: 'lax',
        );
    }

    public static function expire(string $name): Cookie
    {
        return static::issue($name, '')->withExpires(1);
    }
}
