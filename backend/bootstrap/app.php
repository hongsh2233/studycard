<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\CheckAdminMenu;
use App\Http\Middleware\EnsureMemberActive;
use App\Http\Middleware\InjectBearerTokenFromCookie;
use App\Http\Middleware\VerifySameOriginForCookieAuth;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

// 교회(ncpcog) backend/bootstrap/app.php와 같은 인증 구조 — 나중에 ExaCore로 합치기 쉽게.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // 교회와 같음 — 로컬 dev의 Next.js rewrite 프록시·운영 리버스 프록시만 신뢰해 X-Forwarded-Host/Proto를
        // 반영한다. 이게 없으면 동일출처 검증(VerifySameOriginForCookieAuth)이 로컬에서 항상 실패한다.
        $middleware->trustProxies(at: ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);

        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'admin.menu' => CheckAdminMenu::class,
            'auth.cookie' => InjectBearerTokenFromCookie::class,
            'same-origin' => VerifySameOriginForCookieAuth::class,
            'member.active' => EnsureMemberActive::class,
        ]);

        // auth.cookie → same-origin → auth:sanctum 순서 보장(교회와 같은 이유 — 자세한 설명은 ncpcog 참고)
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: InjectBearerTokenFromCookie::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: VerifySameOriginForCookieAuth::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
