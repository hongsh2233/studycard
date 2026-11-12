<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 잠금화면 카드 켜짐 여부(앱 설정) — 관리자 회원 상세에서 보이게 서버에도 기록
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->boolean('lock_screen_enabled')->default(false)->after('auto_play_audio');
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', fn (Blueprint $table) => $table->dropColumn('lock_screen_enabled'));
    }
};
