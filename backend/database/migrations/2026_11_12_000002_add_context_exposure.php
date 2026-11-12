<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 상황별 노출 — 단어에 상황 꼬리표(시간대·날씨·계절·공휴일), 회원 설정에 날씨 지역
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('words', function (Blueprint $table) {
            $table->json('contexts')->nullable()->after('tags');
        });
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->string('region', 20)->nullable()->after('lock_screen_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('words', fn (Blueprint $table) => $table->dropColumn('contexts'));
        Schema::table('user_preferences', fn (Blueprint $table) => $table->dropColumn('region'));
    }
};
