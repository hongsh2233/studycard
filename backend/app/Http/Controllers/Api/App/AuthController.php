<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

// 앱 회원 인증 — 가입은 약관 동의 · 이메일 · 비밀번호 · 닉네임만 받는다(대표님 지시 2026-11-11).
// 앱(FE)이 정해지면 그대로 부른다. 토큰은 Authorization: Bearer 로 쓴다.
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'nickname' => ['required', 'string', 'min:2', 'max:20'],
            'terms_agreed' => ['accepted'],
        ], [], ['email' => '이메일', 'password' => '비밀번호', 'nickname' => '닉네임', 'terms_agreed' => '약관 동의']);

        $user = User::create([
            'name' => $data['nickname'],
            'nickname' => $data['nickname'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'role' => 'member',
            'status' => 'active',
            'terms_version' => config('studycard.terms_version'),
            'terms_agreed_at' => now(),
            'last_login_at' => now(),
        ]);

        return response()->json(['user' => $this->present($user), 'token' => $user->createToken('app')->plainTextToken], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', strtolower($data['email']))->where('role', 'member')->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => '이메일 또는 비밀번호가 올바르지 않습니다.'], 401);
        }
        if ($user->status !== 'active') {
            return response()->json(['message' => $user->status === 'suspended' ? '이용이 정지된 계정입니다.' : '탈퇴한 계정입니다.'], 403);
        }
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json(['user' => $this->present($user), 'token' => $user->createToken('app')->plainTextToken]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->present($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => '로그아웃했습니다.']);
    }

    private function present(User $user): array
    {
        return $user->only(['id', 'email', 'nickname', 'created_at']);
    }
}
