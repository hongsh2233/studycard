<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\StudyLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\UserWordState;
use App\Services\StudyService;
use App\Support\Audit;
use App\Support\StudyStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;

/**
 * 회원관리(설계서 14장) — 목록(회원번호·닉네임·이메일·가입일·최근접속·레벨·오늘 목표·누적 학습·정답률·상태),
 * 상세(기본정보·학습정보·설정·최근 30일), 관리 액션(정지·해제·학습 데이터 초기화·비밀번호 재설정 안내·탈퇴·과정 배정).
 * 위험 액션은 화면에서 재확인 + 감사로그.
 */
class MemberController extends Controller
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $page = User::where('role', 'member')->with('preference')
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('nickname', 'like', "%{$v}%")->orWhere('name', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%")->orWhere('id', (int) $v)))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('level'), fn ($q, $v) => $q->where('level', $v))
            ->when($request->query('joined_from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->query('joined_to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($request->query('login_from'), fn ($q, $v) => $q->whereDate('last_login_at', '>=', $v))
            ->when($request->query('login_to'), fn ($q, $v) => $q->whereDate('last_login_at', '<=', $v))
            ->when($request->boolean('inactive7'), fn ($q) => $q->where(fn ($w) => $w->whereNull('last_login_at')->orWhere('last_login_at', '<', now()->subDays(7))))
            ->latest('id')->paginate(30);

        $ids = collect($page->items())->pluck('id');
        $words = UserWordState::whereIn('user_id', $ids)->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        $graded = StudyLog::whereIn('user_id', $ids)->whereNotNull('is_correct')
            ->selectRaw('user_id, count(*) as total, sum(case when is_correct then 1 else 0 end) as correct')->groupBy('user_id')->get()->keyBy('user_id');

        return response()->json($this->paginated($page, fn (User $u) => $u->only(['id', 'nickname', 'email', 'status', 'level', 'provider', 'created_at', 'last_login_at']) + [
            'daily_goal' => $u->preference?->daily_goal,
            'total_words' => (int) ($words[$u->id] ?? 0),
            'accuracy' => ($g = $graded[$u->id] ?? null) && $g->total ? (int) round($g->correct / $g->total * 100) : null,
        ]));
    }

    public function show(User $member, StudyService $study): JsonResponse
    {
        abort_unless($member->role === 'member', 404);
        $since = now()->subDays(29)->startOfDay();
        $pref = $member->preferenceOrDefault();

        return response()->json([
            'member' => $member->only(['id', 'nickname', 'email', 'status', 'suspended_reason', 'provider', 'level', 'course_id', 'course_assigned_by', 'terms_version', 'terms_agreed_at', 'created_at', 'last_login_at', 'withdrawn_at', 'onboarded_at'])
                + ['course' => $member->course?->only(['id', 'title'])],
            'learning' => StudyStats::member($member) + ['daily_goal' => $pref->effective()['daily_goal'], 'streak' => $study->streak($member)],
            'preference' => $pref->effective() + ['purpose' => $pref->purpose],
            'recent' => StudyLog::where('user_id', $member->id)->where('created_at', '>=', $since)
                ->selectRaw('date(created_at) as day, count(*) as events, sum(case when is_correct = ? then 1 else 0 end) as wrong', [false])
                ->groupByRaw('date(created_at)')->orderBy('day')->get(),
            'courses' => Course::where('status', 'published')->orderBy('sort_order')->get(['id', 'title', 'level']),
        ]);
    }

    /** 정지 / 해제 / 탈퇴 처리 — 정지·탈퇴 시 토큰 삭제(학습 접근 차단, Acceptance 13) */
    public function updateStatus(Request $request, User $member): JsonResponse
    {
        abort_unless($member->role === 'member', 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended', 'withdrawn'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $before = $member->only(['status', 'suspended_reason']);
        $member->update([
            'status' => $data['status'],
            'suspended_reason' => $data['status'] === 'suspended' ? ($data['reason'] ?? null) : null,
            'withdrawn_at' => $data['status'] === 'withdrawn' ? now() : null,
        ]);
        if ($data['status'] !== 'active') {
            $member->tokens()->delete();
        }
        Audit::log('member.status', $member, $before, $member->only(['status', 'suspended_reason']));

        return response()->json(['message' => User::STATUSES[$data['status']].'(으)로 바꿨습니다.']);
    }

    /** 학습 데이터 초기화 — 복습 상태·학습 기록·세션 삭제 */
    public function resetStudyData(User $member): JsonResponse
    {
        abort_unless($member->role === 'member', 404);
        $counts = DB::transaction(fn () => [
            'states' => UserWordState::where('user_id', $member->id)->delete(),
            'logs' => StudyLog::where('user_id', $member->id)->delete(),
            'sessions' => StudySession::where('user_id', $member->id)->delete(),
        ]);
        Audit::log('member.study_reset', $member, $counts, null);

        return response()->json(['message' => '학습 데이터를 초기화했습니다.']);
    }

    /** 비밀번호 재설정 안내 — 재설정 링크 메일 발송 */
    public function sendPasswordReset(User $member): JsonResponse
    {
        abort_unless($member->role === 'member', 404);
        abort_if($member->provider !== 'email', 422, '소셜 로그인 회원은 비밀번호가 없습니다.');
        $status = Password::sendResetLink(['email' => $member->email]);
        Audit::log('member.password_reset_sent', $member, null, ['result' => $status]);

        return $status === Password::RESET_LINK_SENT
            ? response()->json(['message' => '비밀번호 재설정 메일을 보냈습니다.'])
            : response()->json(['message' => '메일을 보내지 못했습니다: '.__($status)], 422);
    }

    /** 특정 회원에게 과정 강제 배정(20.3). course_id 비우면 자동 배정으로 되돌림 */
    public function assignCourse(Request $request, User $member, StudyService $study): JsonResponse
    {
        abort_unless($member->role === 'member', 404);
        $data = $request->validate(['course_id' => ['nullable', 'exists:courses,id']]);
        $before = $member->only(['course_id', 'course_assigned_by']);
        if ($data['course_id'] ?? null) {
            $member->update(['course_id' => $data['course_id'], 'course_assigned_by' => 'admin']);
        } else {
            $member->update(['course_assigned_by' => null]);
            $study->assignCourse($member);
        }
        Audit::log('member.course_assigned', $member, $before, $member->only(['course_id', 'course_assigned_by']));

        return response()->json(['message' => $member->course_assigned_by === 'admin' ? '과정을 지정했습니다.' : '레벨 기반 자동 배정으로 되돌렸습니다.']);
    }
}
