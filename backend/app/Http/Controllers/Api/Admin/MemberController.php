<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// 앱 회원 목록 — 가입·학습 API는 앱(FE)이 정해지면 붙인다.
class MemberController extends Controller
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $page = User::where('role', 'member')
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%")))
            ->latest('id')->paginate(30);

        return response()->json($this->paginated($page, fn (User $u) => $u->only(['id', 'name', 'email', 'created_at', 'last_login_at'])));
    }
}
