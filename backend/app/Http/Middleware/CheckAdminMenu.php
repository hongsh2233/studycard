<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** 사이트관리자(role=admin) 메뉴 단위 접근 제어 — 교회(ncpcog)와 같음. 최고관리자는 항상 통과. */
class CheckAdminMenu
{
    public function handle(Request $request, Closure $next, string $menu): Response
    {
        if (! $request->user()->canAccessMenu($menu)) {
            return response()->json(['message' => '이 메뉴에 대한 권한이 없습니다.'], 403);
        }

        return $next($request);
    }
}
