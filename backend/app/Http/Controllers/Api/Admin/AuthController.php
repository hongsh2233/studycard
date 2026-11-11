<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AuthCookies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

// 관리자 로그인 — 교회와 같이 토큰을 HttpOnly 쿠키(admin_token)로 준다.
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // 세션을 쓰지 않고 자격 증명만 확인(토큰 쿠키 방식이라 세션 로그인 불필요)
        $user = User::where('email', $credentials['email'])->first();
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json(['message' => '이메일 또는 비밀번호가 올바르지 않습니다.'], 401);
        }

        if (! $user->isAdmin()) {
            return response()->json(['message' => $user->status !== 'active' && array_key_exists($user->role, User::ADMIN_ROLES) ? '사용이 정지된 관리자 계정입니다.' : '관리자 계정이 아닙니다.'], 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('admin')->plainTextToken;

        return response()->json(['user' => $this->present($user)])
            ->withCookie(AuthCookies::issue(AuthCookies::ADMIN, $token));
    }

    /** 옵셔널 인증 — 로그인 안 했으면 user: null (교회 /auth/me와 같음) */
    public function me(Request $request): JsonResponse
    {
        $user = Auth::guard('sanctum')->user();

        return response()->json(['user' => $user?->isAdmin() ? $this->present($user) : null]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => '로그아웃했습니다.'])
            ->withCookie(AuthCookies::expire(AuthCookies::ADMIN));
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], ['current_password' => '지금 비밀번호', 'password' => '새 비밀번호']);

        $request->user()->update(['password' => $data['password']]);

        return response()->json(['message' => '비밀번호를 바꿨습니다.']);
    }

    public static function present(User $user): array
    {
        return $user->only(['id', 'name', 'nickname', 'email', 'role', 'status', 'last_login_at', 'created_at']) + ['permissions' => $user->permissionMap()];
    }
}
