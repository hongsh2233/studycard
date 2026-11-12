<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\UserPreference;
use App\Services\StudyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** 사용자(24장) — GET/PUT /me · GET/PUT /me/preferences · POST /me/onboarding · DELETE /me */
class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => AuthController::present($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['nickname' => ['required', 'string', 'min:2', 'max:20']], [], ['nickname' => '닉네임']);
        $request->user()->update(['nickname' => $data['nickname'], 'name' => $data['nickname']]);

        return response()->json(['user' => AuthController::present($request->user()), 'message' => '저장했습니다.']);
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['preferences' => $request->user()->preferenceOrDefault()->effective()]);
    }

    /** 관리자가 사용자 변경을 막은 항목(allowUser…=false)은 바꿀 수 없다(12.2 · Acceptance 4) */
    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $this->validatePreferences($request);
        $pref = $request->user()->preferenceOrDefault();
        $effective = $pref->effective();
        foreach (['definition_mode' => 'can_change_definition_mode', 'pronunciation_mode' => 'can_change_pronunciation_mode'] as $field => $flag) {
            if (array_key_exists($field, $data) && $data[$field] !== $effective[$field] && ! $effective[$flag]) {
                return response()->json(['message' => ($field === 'definition_mode' ? '뜻 표시' : '발음').' 방식은 관리자 설정으로 정해져 있어 바꿀 수 없습니다.'], 403);
            }
        }
        $pref->update($data);

        return response()->json(['preferences' => $pref->fresh()->effective(), 'message' => '설정을 저장했습니다.']);
    }

    /** 최초 온보딩(6장) — 목적 · 수준 · 하루 목표 · 뜻 표시 · 발음 · 알림 → 레벨 기반 과정 자동 배정 → 바로 오늘학습 */
    public function onboarding(Request $request, StudyService $study): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in(['travel', 'daily', 'hobby', 'exam', 'brain', 'etc'])],
            'level' => ['required', Rule::in(array_keys(StudyService::LEVEL_MAP))],
        ] + $this->preferenceRules());
        $user = $request->user();
        $pref = $user->preferenceOrDefault();
        $effective = $pref->effective();
        $prefData = array_intersect_key($data, array_flip(['daily_goal', 'definition_mode', 'pronunciation_mode', 'notification_time', 'font_size', 'reduce_motion', 'auto_play_audio', 'lock_screen_enabled', 'region']));
        if (! $effective['can_change_definition_mode']) {
            unset($prefData['definition_mode']);
        }
        if (! $effective['can_change_pronunciation_mode']) {
            unset($prefData['pronunciation_mode']);
        }
        $pref->update($prefData + ['purpose' => $data['purpose']]);
        $user->update(['level' => StudyService::LEVEL_MAP[$data['level']], 'onboarded_at' => now()]);
        $course = $study->assignCourse($user);

        return response()->json([
            'user' => AuthController::present($user->fresh()),
            'preferences' => $pref->fresh()->effective(),
            'course' => $course?->only(['id', 'title', 'level']),
            'today' => $study->today($user->fresh()),
        ]);
    }

    /** 회원 탈퇴(12.5) — 정지와 분리된 WITHDRAWN 상태, 토큰 삭제 */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
        $user->tokens()->delete();

        return response()->json(['message' => '탈퇴 처리했습니다.']);
    }

    private function validatePreferences(Request $request): array
    {
        return $request->validate($this->preferenceRules());
    }

    private function preferenceRules(): array
    {
        return [
            'daily_goal' => ['sometimes', Rule::in(UserPreference::DAILY_GOALS)],
            'definition_mode' => ['sometimes', Rule::in(array_keys(UserPreference::DEFINITION_MODES))],
            'pronunciation_mode' => ['sometimes', Rule::in(array_keys(UserPreference::PRONUNCIATION_MODES))],
            'font_size' => ['sometimes', Rule::in(array_keys(UserPreference::FONT_SIZES))],
            'notification_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'reduce_motion' => ['sometimes', 'boolean'],
            'auto_play_audio' => ['sometimes', 'boolean'],
            'lock_screen_enabled' => ['sometimes', 'boolean'],
            'region' => ['sometimes', 'nullable', Rule::in(array_keys(\App\Services\Context\WeatherService::REGIONS))],
        ];
    }
}
