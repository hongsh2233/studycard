<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** CSV 일괄 등록 한 건 — 미리보기 상태로 저장했다가 "정상 행만 등록" 또는 "전체 취소"(18.2) */
class WordImport extends Model
{
    protected $fillable = ['user_id', 'filename', 'duplicate_policy', 'study_set_id', 'total_rows', 'valid_rows', 'invalid_rows', 'rows', 'status', 'error', 'created_count', 'updated_count', 'committed_at'];

    protected $casts = ['rows' => 'array', 'committed_at' => 'datetime'];
}
