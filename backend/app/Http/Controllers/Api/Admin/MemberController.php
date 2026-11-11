<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\StudyLog;
use App\Models\User;
use App\Models\UserWordState;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// 회원관리(설계서 11장) — 목록·상세(학습 정보·최근 30일 활동)·정지/해제·탈퇴 처리.
class MemberController extends Controller
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $page = User::where('role', 'member')
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('nickname', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%")->orWhere('id', (int) $v)))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->boolean('inactive7'), fn ($q) => $q->where(fn ($w) => $w->whereNull('last_login_at')->orWhere('last_login_at', '<', now()->subDays(7))))
            ->withCount('studyLogs')
            ->latest('id')->paginate(30);

        return response()->json($this->paginated($page, fn (User $u) => $u->only(['id', 'nickname', 'email', 'status', 'created_at', 'last_login_at']) + ['activity' => $u->study_logs_count]));
    }

    public function show(User $member): JsonResponse
    {
        abort_unless($member->role === 'member', 404);
        $since = now()->subDays(30)->startOfDay();
        $logs = StudyLog::where('user_id', $member->id);

        return response()->json([
            'member' => $member->only(['id', 'nickname', 'email', 'status', 'suspended_reason', 'terms_version', 'terms_agreed_at', 'created_at', 'last_login_at']),
            'learning' => [
                'total_events' => (clone $logs)->count(),
                'terms_viewed' => (clone $logs)->where('event', 'term_viewed')->distinct('term_id')->count('term_id'),
                'words_tracked' => UserWordState::where('user_id', $member->id)->count(),
                'mastered' => UserWordState::where('user_id', $member->id)->where('state', 'mastered')->count(),
                'quiz_correct' => (clone $logs)->where('event', 'quiz_answered')->where('result', 'correct')->count(),
                'quiz_total' => (clone $logs)->where('event', 'quiz_answered')->count(),
            ],
            'recent' => (clone $logs)->where('created_at', '>=', $since)
                ->selectRaw('date(created_at) as day, count(*) as events')->groupByRaw('date(created_at)')->orderBy('day')->get(),
        ]);
    }

    /** 정지 / 해제 / 탈퇴 처리 */
    public function updateStatus(Request $request, User $member): JsonResponse
    {
        abort_unless($member->role === 'member', 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(User::STATUSES))],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $before = $member->only(['status', 'suspended_reason']);
        $member->update(['status' => $data['status'], 'suspended_reason' => $data['status'] === 'suspended' ? ($data['reason'] ?? null) : null]);
        if ($data['status'] !== 'active') {
            $member->tokens()->delete();
        }
        Audit::log('member.status', $member, $before, $member->only(['status', 'suspended_reason']));

        return response()->json(['message' => User::STATUSES[$data['status']].'(으)로 바꿨습니다.']);
    }
}
