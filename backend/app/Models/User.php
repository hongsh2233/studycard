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

#[Fillable(['name', 'email', 'password', 'role', 'allowed_menus', 'last_login_at'])]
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
            'allowed_menus' => 'array',
            'last_login_at' => 'datetime',
        ];
    }

    /** 관리자 메뉴 — 교회 관리자와 같은 방식(최고관리자는 전체, 사이트관리자는 allowed_menus만) */
    public const MENUS = [
        'terms' => '단어 관리',
        'examples' => '예문 검수',
        'decks' => '단어장 관리',
        'members' => '회원 관리',
    ];

    public const ROLES = ['superadmin' => '최고관리자', 'admin' => '관리자', 'member' => '회원'];

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'superadmin'], true);
    }

    public function canAccessMenu(string $menu): bool
    {
        return $this->isSuperAdmin() || in_array($menu, $this->allowed_menus ?? [], true);
    }
}
