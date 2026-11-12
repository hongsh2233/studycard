<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'nickname', 'email', 'password', 'role', 'status', 'suspended_reason', 'withdrawn_at', 'provider', 'provider_id', 'level', 'course_id', 'course_assigned_by', 'onboarded_at', 'terms_version', 'terms_agreed_at', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'terms_agreed_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'onboarded_at' => 'datetime',
        ];
    }

    /** 설계서(HF-000078) 15장 — SUPER_ADMIN | CONTENT_ADMIN | MEMBER_ADMIN | VIEWER */
    public const ADMIN_ROLES = [
        'superadmin' => '최고관리자',
        'content_admin' => '콘텐츠 관리자',
        'member_admin' => '회원 관리자',
        'viewer' => '조회 전용',
    ];

    public const ROLES = self::ADMIN_ROLES + ['member' => '회원'];

    /** 설계서 5.3 — PENDING_VERIFICATION | ACTIVE | SUSPENDED | WITHDRAWN */
    public const STATUSES = ['pending' => '인증 대기', 'active' => '정상', 'suspended' => '정지', 'withdrawn' => '탈퇴'];

    public const PROVIDERS = ['email' => '이메일', 'google' => 'Google', 'kakao' => 'Kakao'];

    /**
     * 영역별 권한 — read: 조회, write: 수정.
     * 영역: content(단어·카테고리·세트·과정·CSV·AI) / members / notices(공지·푸시) / stats / audit / admins / settings
     * 설계서 15장 표: 회원 수정 SUPER·MEMBER / 콘텐츠 작성 SUPER·CONTENT / 서비스 설정·관리자 권한 SUPER만 / 감사로그 모두 조회.
     * 콘텐츠 게시는 CONTENT "O(정책에 따라)" — 서비스 설정 content_admin_can_publish.
     */
    private const PERMISSIONS = [
        'content_admin' => ['content' => 'write', 'members' => null, 'notices' => 'read', 'stats' => 'read', 'audit' => 'read', 'settings' => 'read'],
        'member_admin' => ['content' => null, 'members' => 'write', 'notices' => 'write', 'stats' => 'read', 'audit' => 'read', 'settings' => 'read'],
        'viewer' => ['content' => 'read', 'members' => 'read', 'notices' => 'read', 'stats' => 'read', 'audit' => 'read', 'settings' => 'read'],
    ];

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isAdmin(): bool
    {
        return array_key_exists($this->role, self::ADMIN_ROLES) && $this->status === 'active';
    }

    public function canAdmin(string $area, string $mode = 'read'): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        $level = self::PERMISSIONS[$this->role][$area] ?? null;

        return $level === 'write' || ($mode === 'read' && $level === 'read');
    }

    /** 콘텐츠 게시 권한(15장) — SUPER 항상, CONTENT는 서비스 설정에 따라 */
    public function canPublish(): bool
    {
        return $this->isSuperAdmin() || ($this->role === 'content_admin' && (bool) Setting::read('content_admin_can_publish'));
    }

    /** 관리자 화면에 내려줄 권한 표 */
    public function permissionMap(): array
    {
        $areas = ['content', 'members', 'notices', 'stats', 'audit', 'admins', 'settings'];

        return collect($areas)->mapWithKeys(fn ($a) => [$a => $this->canAdmin($a, 'write') ? 'write' : ($this->canAdmin($a, 'read') ? 'read' : null)])->all()
            + ['publish' => $this->canPublish()];
    }

    public function studyLogs(): HasMany
    {
        return $this->hasMany(StudyLog::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function wordStates(): HasMany
    {
        return $this->hasMany(UserWordState::class);
    }

    public function preference(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** 설정이 없으면 관리자 기본값으로 만든다 */
    public function preferenceOrDefault(): UserPreference
    {
        // 한 요청 안에서 여러 번 불려도 한 번만 만들고, 관계 캐시도 채운다(중복 생성 → 고유키 오류 방지)
        if (! $this->preference) {
            $this->setRelation('preference', $this->preference()->firstOrCreate([], ['daily_goal' => (int) Setting::read('default_daily_goal')]));
        }

        return $this->preference;
    }
}
