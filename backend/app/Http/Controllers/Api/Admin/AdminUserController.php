<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// 관리자 계정 — 최고관리자만(설계서 12장: 관리자 권한 변경은 SUPER_ADMIN 전용).
class AdminUserController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [function ($request, $next) {
            if (! $request->user()->isSuperAdmin()) {
                return response()->json(['message' => '최고관리자만 사용할 수 있습니다.'], 403);
            }

            return $next($request);
        }];
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => User::whereIn('role', array_keys(User::ADMIN_ROLES))->orderBy('id')->get()->map(fn ($u) => AuthController::present($u))]);
    }

    public function show(User $admin): JsonResponse
    {
        abort_unless(array_key_exists($admin->role, User::ADMIN_ROLES), 404);

        return response()->json(['admin' => AuthController::present($admin)]);
    }

    public function store(Request $request): JsonResponse
    {
        $admin = User::create($this->validated($request, null) + ['status' => 'active']);
        Audit::log('admin.created', $admin, null, ['email' => $admin->email, 'role' => $admin->role]);

        return response()->json(['admin' => AuthController::present($admin), 'message' => '관리자를 추가했습니다.'], 201);
    }

    public function update(Request $request, User $admin): JsonResponse
    {
        abort_unless(array_key_exists($admin->role, User::ADMIN_ROLES), 404);
        $data = $this->validated($request, $admin);
        if ($admin->is($request->user())) {
            $data['role'] = 'superadmin'; // 자기 등급은 못 낮춘다
            $data['status'] = 'active';
        }
        $before = $admin->only(['name', 'email', 'role', 'status']);
        $admin->update($data);
        if ($admin->status !== 'active') {
            $admin->tokens()->delete();
        }
        Audit::log('admin.updated', $admin, $before, $admin->only(['name', 'email', 'role', 'status']));

        return response()->json(['admin' => AuthController::present($admin), 'message' => '저장했습니다.']);
    }

    public function destroy(Request $request, User $admin): JsonResponse
    {
        abort_unless(array_key_exists($admin->role, User::ADMIN_ROLES), 404);
        if ($admin->is($request->user())) {
            return response()->json(['message' => '자기 계정은 지울 수 없습니다.'], 422);
        }
        Audit::log('admin.deleted', $admin, ['email' => $admin->email, 'role' => $admin->role]);
        $admin->tokens()->delete();
        $admin->delete();

        return response()->json(['message' => '관리자를 지웠습니다.']);
    }

    private function validated(Request $request, ?User $admin): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users')->ignore($admin?->id)],
            'password' => [$admin ? 'nullable' : 'required', Password::min(8)],
            'role' => ['required', Rule::in(array_keys(User::ADMIN_ROLES))],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ], [], ['name' => '이름', 'email' => '이메일', 'password' => '비밀번호']);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $data['status'] ??= 'active';

        return $data;
    }
}
