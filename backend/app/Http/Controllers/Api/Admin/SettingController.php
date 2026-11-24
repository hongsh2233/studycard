<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Setting;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 서비스 설정(설계서 22장) — 학습 정책 · 뜻 표시 정책 · 발음 정책 · AI 생성 정책 (+ 복습 간격, 게시 권한 정책, CSV 중복 처리).
 * 조회는 관리자 모두, 변경은 SUPER_ADMIN만(17장) — 모두 감사로그.
 */
class SettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'settings' => Setting::values(),
            'defaults' => Setting::DEFAULTS,
            'courses' => Course::orderBy('sort_order')->get(['id', 'title', 'level', 'status']),
            'ai_key_configured' => (bool) \App\Support\ServerConfig::get('openai_api_key'),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'default_daily_goal' => ['required', Rule::in([10, 20, 30])],
            'review_first' => ['required', 'boolean'],
            'max_new_words_per_day' => ['required', 'integer', 'min:0', 'max:200'],
            'default_course_id' => ['nullable', 'exists:courses,id'],
            'default_definition_mode' => ['required', Rule::in(Setting::ENUMS['default_definition_mode'])],
            'allow_user_definition_mode' => ['required', 'boolean'],
            'default_pronunciation_mode' => ['required', Rule::in(Setting::ENUMS['default_pronunciation_mode'])],
            'allow_user_pronunciation_mode' => ['required', 'boolean'],
            'interval_again_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'interval_hard_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
            'interval_good_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
            'interval_easy_minutes' => ['required', 'integer', 'min:1', 'max:86400'],
            'mastered_after_days' => ['required', 'integer', 'min:1', 'max:365'],
            'content_admin_can_publish' => ['required', 'boolean'],
            'ai_model' => ['required', 'string', 'max:60'],
            'ai_timeout_seconds' => ['required', 'integer', 'min:5', 'max:600'],
            'ai_retry_count' => ['required', 'integer', 'min:0', 'max:5'],
            'ai_banned_words' => ['nullable', 'array', 'max:200'],
            'ai_banned_words.*' => ['string', 'max:60'],
            'csv_duplicate_policy' => ['required', Rule::in(Setting::ENUMS['csv_duplicate_policy'])],
            'audio_source' => ['required', Rule::in(Setting::ENUMS['audio_source'])],
            'context_exposure_enabled' => ['required', 'boolean'],
            'context_exposure_ratio' => ['required', 'integer', 'min:0', 'max:100'],
            'context_weather_enabled' => ['required', 'boolean'],
            'default_region' => ['required', Rule::in(array_keys(\App\Services\Context\WeatherService::REGIONS))],
        ]);
        $data['context_exposure_ratio'] = (int) $data['context_exposure_ratio'];
        foreach (['default_daily_goal', 'max_new_words_per_day', 'interval_again_minutes', 'interval_hard_minutes', 'interval_good_minutes', 'interval_easy_minutes', 'mastered_after_days', 'ai_timeout_seconds', 'ai_retry_count'] as $k) {
            $data[$k] = (int) $data[$k];
        }
        foreach (['review_first', 'allow_user_definition_mode', 'allow_user_pronunciation_mode', 'content_admin_can_publish', 'context_exposure_enabled', 'context_weather_enabled'] as $k) {
            $data[$k] = (bool) $data[$k];
        }
        $data['default_course_id'] = isset($data['default_course_id']) ? (int) $data['default_course_id'] : null;
        $data['ai_banned_words'] = array_values(array_filter(array_map('trim', $data['ai_banned_words'] ?? [])));
        $before = Setting::values();
        Setting::write($data);
        $after = Setting::values();
        $changed = array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            Audit::log('settings.updated', null, array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)));
        }

        return response()->json(['settings' => $after, 'message' => $changed ? '서비스 설정을 저장했습니다.' : '바뀐 값이 없습니다.']);
    }
}
