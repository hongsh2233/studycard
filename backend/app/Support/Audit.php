<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/** 감사로그 한 줄 남기기 — 관리자 화면·GPT(MCP) 변경 모두 여기로 */
class Audit
{
    public static function log(string $action, ?Model $target = null, ?array $before = null, ?array $after = null, ?string $actor = null): void
    {
        $user = auth('sanctum')->user();
        AuditLog::create([
            'user_id' => $user?->id,
            'actor' => $actor ?? ($user?->name ?? 'system'),
            'action' => $action,
            'target_type' => $target ? class_basename($target) : null,
            'target_id' => $target?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
