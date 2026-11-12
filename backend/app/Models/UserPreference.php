<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** UserPreference { dailyGoal, definitionMode, pronunciationMode, fontSize, notificationTime, reduceMotion, autoPlayAudio } */
class UserPreference extends Model
{
    public const DEFINITION_MODES = ['ko' => '영한', 'en' => '영영', 'ko_en' => '영한+영영'];

    public const PRONUNCIATION_MODES = ['us' => '미국식', 'uk' => '영국식', 'both' => '둘 다'];

    public const FONT_SIZES = ['normal' => '보통', 'large' => '크게', 'xlarge' => '아주 크게'];

    public const DAILY_GOALS = [10, 20, 30];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'daily_goal', 'definition_mode', 'pronunciation_mode', 'font_size', 'notification_time', 'reduce_motion', 'auto_play_audio', 'lock_screen_enabled', 'region', 'purpose'];

    protected $casts = ['reduce_motion' => 'boolean', 'auto_play_audio' => 'boolean', 'lock_screen_enabled' => 'boolean', 'daily_goal' => 'integer'];

    /**
     * 실제로 적용되는 뜻 표시/발음 — 관리자가 사용자 변경을 막았으면 관리자 기본값 강제(Acceptance 2~4).
     */
    public function effective(): array
    {
        $allowDef = (bool) Setting::read('allow_user_definition_mode');
        $allowPron = (bool) Setting::read('allow_user_pronunciation_mode');

        return [
            'daily_goal' => $this->daily_goal ?: (int) Setting::read('default_daily_goal'),
            'definition_mode' => $allowDef && $this->definition_mode ? $this->definition_mode : Setting::read('default_definition_mode'),
            'pronunciation_mode' => $allowPron && $this->pronunciation_mode ? $this->pronunciation_mode : Setting::read('default_pronunciation_mode'),
            'font_size' => $this->font_size ?? 'normal',
            'notification_time' => $this->notification_time,
            'reduce_motion' => (bool) $this->reduce_motion,
            'auto_play_audio' => (bool) ($this->auto_play_audio ?? true),
            'lock_screen_enabled' => (bool) $this->lock_screen_enabled,
            'region' => $this->region ?: Setting::read('default_region'),
            // 발음 음성 방식은 고객(운영)이 서비스 설정에서 정한다 — 회원이 바꾸지 않음
            'audio_source' => Setting::read('audio_source'),
            'can_change_definition_mode' => $allowDef,
            'can_change_pronunciation_mode' => $allowPron,
        ];
    }
}
