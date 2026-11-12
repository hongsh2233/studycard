<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            // 설계서(HF-000078) 12장 RBAC: superadmin(전체) / content_admin(콘텐츠) / member_admin(회원) / viewer(조회) / member(앱 회원)
            $table->string('role', 20)->default('member')->index();
            $table->string('nickname', 40)->nullable();
            // 설계서 5.3 회원 상태: pending(인증 대기) / active / suspended / withdrawn
            $table->string('status', 20)->default('active')->index();
            $table->string('suspended_reason', 255)->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            // 설계서 23장 User.provider — email / google / kakao
            $table->string('provider', 20)->default('email');
            $table->string('provider_id', 120)->nullable();
            // 온보딩 수준(설계서 6장 STEP 2) → CEFR. 과정은 자동 배정 또는 관리자 지정(20.3)
            $table->string('level', 10)->nullable()->index();
            $table->unsignedBigInteger('course_id')->nullable()->index();
            $table->string('course_assigned_by', 10)->nullable(); // auto / admin
            $table->timestamp('onboarded_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('terms_agreed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
