<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * 앱 회원 인증(설계서 5장) — 가입은 약관 동의 · 이메일 · 비밀번호 · 닉네임(대표님 지시 2026-11-11).
 * 토큰은 Authorization: Bearer. 정지·탈퇴 회원은 로그인 차단(Acceptance 13).
 */
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'nickname' => ['required', 'string', 'min:2', 'max:20'],
            'terms_agreed' => ['accepted'],
            'privacy_agreed' => ['accepted'],
        ], [], ['email' => '이메일', 'password' => '비밀번호', 'nickname' => '닉네임', 'terms_agreed' => '이용약관 동의', 'privacy_agreed' => '개인정보 처리방침 동의']);

        $user = User::create([
            'name' => $data['nickname'], 'nickname' => $data['nickname'], 'email' => strtolower($data['email']),
            'password' => $data['password'], 'role' => 'member', 'status' => 'active', 'provider' => 'email',
            'terms_version' => \App\Support\ServerConfig::get('terms_version'), 'terms_agreed_at' => now(), 'last_login_at' => now(),
        ]);
        $user->preference()->create(['daily_goal' => (int) Setting::read('default_daily_goal')]);

        return response()->json(['user' => self::present($user), 'token' => $user->createToken('app')->plainTextToken], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'remember' => ['nullable', 'boolean']]);
        $user = User::where('email', strtolower($data['email']))->where('role', 'member')->first();
        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => '이메일 또는 비밀번호가 올바르지 않습니다.'], 401);
        }
        if ($user->status !== 'active') {
            return response()->json(['message' => ['suspended' => '이용이 정지된 계정입니다.', 'withdrawn' => '탈퇴한 계정입니다.', 'pending' => '이메일 인증을 마쳐 주세요.'][$user->status] ?? '로그인할 수 없습니다.'], 403);
        }
        $user->forceFill(['last_login_at' => now()])->save();
        // 자동 로그인(5.4): remember면 90일, 아니면 1일짜리 토큰
        $token = $user->createToken('app', ['*'], now()->addDays($request->boolean('remember') ? 90 : 1))->plainTextToken;

        return response()->json(['user' => self::present($user), 'token' => $token]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => '로그아웃했습니다.']);
    }

    /** 비밀번호 찾기(5.4) — 이메일 재설정 링크. 가입 여부는 알려주지 않는다. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', strtolower($data['email']))->where('role', 'member')->where('provider', 'email')->first();
        if ($user && $user->status === 'active') {
            Password::sendResetLink(['email' => $user->email]);
        }

        return response()->json(['message' => '가입된 이메일이면 재설정 링크를 보냈습니다.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'], 'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [], ['password' => '새 비밀번호']);
        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
        });

        return $status === Password::PASSWORD_RESET
            ? response()->json(['message' => '비밀번호를 바꿨습니다. 다시 로그인해 주세요.'])
            : response()->json(['message' => '링크가 만료되었거나 올바르지 않습니다.'], 422);
    }

    public static function present(User $user): array
    {
        return $user->only(['id', 'email', 'nickname', 'provider', 'level', 'course_id', 'created_at']) + ['onboarded' => (bool) $user->onboarded_at];
    }
}
