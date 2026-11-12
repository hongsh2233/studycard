<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** 공지(21.1) — 제목 · 내용 · 게시기간 · 팝업 여부 · 공개상태(임시저장 / 게시 / 종료) */
class Notice extends Model
{
    public const STATUSES = ['draft' => '임시저장', 'published' => '게시', 'ended' => '종료'];

    protected $fillable = ['title', 'body', 'starts_at', 'ends_at', 'is_popup', 'status'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_popup' => 'boolean'];

    /** 앱에 지금 보여줄 공지 */
    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('status', 'published')
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }
}
