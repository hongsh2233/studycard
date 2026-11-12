<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * 서비스 설정(설계서 22장) — 운영자가 코드 수정 없이 학습 정책을 바꾼다.
 * 저장된 값이 없으면 DEFAULTS를 쓴다. 변경은 최고관리자만, 모두 감사로그(17장).
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'json'];

    public const DEFAULTS = [
        // 22.1 학습 정책
        'default_daily_goal' => 10,
        'review_first' => true,
        'max_new_words_per_day' => 20,
        'default_course_id' => null,
        // 22.2 뜻 표시 정책
        'default_definition_mode' => 'ko',          // ko / en / ko_en
        'allow_user_definition_mode' => true,
        // 22.3 발음 정책
        'default_pronunciation_mode' => 'us',       // us / uk / both
        'allow_user_pronunciation_mode' => true,
        // 9.3 ReviewScheduler 기본 간격(분) — 화면/API에 하드코딩하지 않는다
        'interval_again_minutes' => 1,
        'interval_hard_minutes' => 360,
        'interval_good_minutes' => 1440,
        'interval_easy_minutes' => 4320,
        'mastered_after_days' => 21,                // 다음 복습 간격이 이만큼 넘으면 MASTERED
        // 15장 RBAC "콘텐츠 게시 O(정책에 따라)"
        'content_admin_can_publish' => true,
        // 22.4 AI 생성 정책 (자동 게시는 설정과 상관없이 항상 금지)
        'ai_model' => 'gpt-4o-mini',
        'ai_timeout_seconds' => 60,
        'ai_retry_count' => 2,
        'ai_banned_words' => [],
        // 발음 음성 방식 — device: 휴대폰 내장 음성(무료, 기본) / file_first: 녹음 파일 있으면 파일, 없으면 휴대폰 / file_only: 녹음 파일만
        'audio_source' => 'device',
        // 상황별 노출(시간대·날씨·계절·공휴일) — 잠금화면에서 상황 단어를 보여 줄 비율(%)
        'context_exposure_enabled' => true,
        'context_exposure_ratio' => 30,
        'context_weather_enabled' => true,
        'default_region' => 'seoul',
        // 25장 CSV 중복 처리 기본값
        'csv_duplicate_policy' => 'skip',           // skip / update / error
    ];

    public const ENUMS = [
        'default_definition_mode' => ['ko', 'en', 'ko_en'],
        'default_pronunciation_mode' => ['us', 'uk', 'both'],
        'csv_duplicate_policy' => ['skip', 'update', 'error'],
        'audio_source' => ['device', 'file_first', 'file_only'],
    ];

    public static function values(): array
    {
        return Cache::rememberForever('settings', fn () => array_merge(
            self::DEFAULTS,
            self::query()->pluck('value', 'key')->only(array_keys(self::DEFAULTS))->all(),
        ));
    }

    public static function read(string $key): mixed
    {
        return self::values()[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public static function write(array $values): void
    {
        foreach ($values as $key => $value) {
            self::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('settings');
    }
}
