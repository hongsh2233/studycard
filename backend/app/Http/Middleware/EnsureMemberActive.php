<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** 회원 정지·탈퇴 시 학습 접근 차단(Acceptance 13) — 토큰이 남아 있어도 막는다 */
class EnsureMemberActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->role !== 'member') {
            return response()->json(['message' => '회원 계정으로 로그인해 주세요.'], 403);
        }
        if ($user->status !== 'active') {
            $user->currentAccessToken()?->delete();

            return response()->json(['message' => $user->status === 'suspended' ? '이용이 정지된 계정입니다.' : '사용할 수 없는 계정입니다.'], 403);
        }

        return $next($request);
    }
}
