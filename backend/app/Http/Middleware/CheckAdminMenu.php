<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 영역 단위 권한(설계서 12장 RBAC) — 교회 admin.menu와 같은 자리에서 동작한다.
 * 조회(GET/HEAD)는 read, 그 밖(추가·수정·삭제)은 write 권한이 필요하다. 조회 전용(viewer)은 write가 없다.
 */
class CheckAdminMenu
{
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $mode = $request->isMethodSafe() ? 'read' : 'write';
        if (! $request->user()->canAdmin($area, $mode)) {
            return response()->json(['message' => $mode === 'write' ? '이 작업을 할 권한이 없습니다.' : '이 메뉴에 대한 권한이 없습니다.'], 403);
        }

        return $next($request);
    }
}
