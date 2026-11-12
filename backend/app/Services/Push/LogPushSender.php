<?php

namespace App\Services\Push;

use App\Models\PushMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/** 발송 수단이 아직 없어 로그에만 남긴다 — 관리자 화면에 "로그 발송"으로 표시된다. */
class LogPushSender implements PushSender
{
    public function send(PushMessage $message, Collection $userIds): void
    {
        Log::info('push(log)', ['id' => $message->id, 'title' => $message->title, 'recipients' => $userIds->count()]);
    }
}
