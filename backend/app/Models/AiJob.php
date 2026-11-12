<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** AI 대량 생성 작업(18.4) — 단어 목록 하나 = 작업 하나, 단어마다 항목 */
class AiJob extends Model
{
    protected $fillable = ['user_id', 'study_set_id', 'total'];

    public function items(): HasMany
    {
        return $this->hasMany(AiJobItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
