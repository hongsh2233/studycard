<?php

namespace App\Services\Push;

use App\Models\PushMessage;
use App\Models\StudyLog;
use App\Models\User;
use Illuminate\Support\Collection;

/** 대상 계산 + 예약 시간이 된 푸시 발송(스케줄러 1분마다 push:dispatch) */
class PushDispatcher
{
    public function __construct(private PushSender $sender) {}

    public function recipients(string $target, ?string $value): Collection
    {
        $members = User::where('role', 'member')->where('status', 'active');

        return match ($target) {
            'all' => $members->pluck('id'),
            'member' => $members->whereIn('id', array_filter(array_map('intval', explode(',', (string) $value))))->pluck('id'),
            'level' => $members->where('level', $value)->pluck('id'),
            'not_studied_today' => $members->whereNotIn('id', StudyLog::where('created_at', '>=', today())->whereIn('type', ['learn', 'review', 'quiz'])->distinct()->pluck('user_id'))->pluck('id'),
            'inactive_7d' => $members->where(fn ($w) => $w->whereNull('last_login_at')->orWhere('last_login_at', '<', now()->subDays(7)))->pluck('id'),
            default => collect(),
        };
    }

    public function dispatchDue(): int
    {
        $sent = 0;
        foreach (PushMessage::where('status', 'scheduled')->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()))->get() as $message) {
            $this->send($message);
            $sent++;
        }

        return $sent;
    }

    public function send(PushMessage $message): void
    {
        try {
            $ids = $this->recipients($message->target, $message->target_value);
            $this->sender->send($message, $ids);
            $message->update(['status' => 'sent', 'recipient_count' => $ids->count(), 'sent_at' => now(), 'error' => null]);
        } catch (\Throwable $e) {
            report($e);
            $message->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
        }
    }
}
