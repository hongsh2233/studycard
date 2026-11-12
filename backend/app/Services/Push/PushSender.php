<?php

namespace App\Services\Push;

use App\Models\PushMessage;
use Illuminate\Support\Collection;

/** 실제 발송 수단(FCM 등) — 사용자 앱이 정해지면 구현을 붙인다. 지금 기본은 LogPushSender(로그만). */
interface PushSender
{
    /** @param Collection<int, int> $userIds */
    public function send(PushMessage $message, Collection $userIds): void;
}
