<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'nickname', 'email', 'password', 'role', 'status', 'suspended_reason', 'terms_version', 'terms_agreed_at', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'terms_agreed_at' => 'datetime',
        ];
    }

    /** 설계서(HF-000078) 12장 RBAC — 관리자 한 종류로 운영하지 않는다 */
    public const ADMIN_ROLES = [
        'superadmin' => '최고관리자',
        'content_admin' => '콘텐츠 관리자',
        'member_admin' => '회원 관리자',
        'viewer' => '조회 전용',
    ];

    public const ROLES = self::ADMIN_ROLES + ['member' => '회원'];

    public const STATUSES = ['active' => '정상', 'suspended' => '정지', 'withdrawn' => '탈퇴'];

    /**
     * 영역별 권한 — read: 조회, write: 수정. viewer는 모든 영역 조회만(관리자 계정·설정 제외).
     * 영역: content(단어·예문·과정·세트·가져오기) / members / stats / audit / admins / settings
     */
    private const PERMISSIONS = [
        'content_admin' => ['content' => 'write', 'members' => null, 'stats' => 'read', 'audit' => 'read'],
        'member_admin' => ['content' => null, 'members' => 'write', 'stats' => 'read', 'audit' => 'read'],
        'viewer' => ['content' => 'read', 'members' => 'read', 'stats' => 'read', 'audit' => 'read'],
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

    /** 관리자 화면에 내려줄 권한 표 */
    public function permissionMap(): array
    {
        $areas = ['content', 'members', 'stats', 'audit', 'admins', 'settings'];

        return collect($areas)->mapWithKeys(fn ($a) => [$a => $this->canAdmin($a, 'write') ? 'write' : ($this->canAdmin($a, 'read') ? 'read' : null)])->all();
    }

    public function studyLogs(): HasMany
    {
        return $this->hasMany(StudyLog::class);
    }
}
