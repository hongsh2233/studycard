<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 푸시(21.2) — 대상: 전체 / 특정 회원 / 특정 레벨 / 오늘 미학습 / 7일 미접속, 예약 가능 */
class PushMessage extends Model
{
    public const TARGETS = ['all' => '전체', 'member' => '특정 회원', 'level' => '특정 레벨', 'not_studied_today' => '오늘 미학습', 'inactive_7d' => '7일 미접속'];

    public const STATUSES = ['scheduled' => '예약', 'sent' => '발송 완료', 'cancelled' => '취소', 'failed' => '실패'];

    protected $fillable = ['title', 'body', 'target', 'target_value', 'scheduled_at', 'status', 'recipient_count', 'error', 'sent_at', 'user_id'];

    protected $casts = ['scheduled_at' => 'datetime', 'sent_at' => 'datetime'];
}
