<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 설계서(HF-000078) 13~15·18장 + docs/03-data-model.md — 영·일·중 공용 구조(영어 전용 칸 없음).
// 과정(Course) → 학습세트(StudySet) → 단어(Term). 단어는 DRAFT → REVIEW → PUBLISHED(→ HIDDEN) 상태로 운영.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->string('language', 8)->index();          // ISO 639-1: en, ja, zh
            $table->string('text', 120);                     // 표기
            $table->string('reading', 160)->nullable();      // 발음기호·후리가나·병음
            $table->string('part_of_speech', 40)->nullable();
            $table->string('level', 40)->nullable()->index(); // CEFR(A1~C2) — 다른 언어는 JLPT·HSK 등 그 언어 체계
            $table->string('category', 40)->nullable()->index();
            $table->text('definition')->nullable();          // 같은 언어 정의(영영)
            $table->string('status', 20)->default('draft')->index(); // draft / review / published / hidden / failed
            $table->string('source', 20)->default('self');   // self / csv / ai / mcp
            $table->timestamps();
            $table->unique(['language', 'text', 'part_of_speech']);
        });

        Schema::create('senses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('meaning_lang', 8)->default('ko');
            $table->string('meaning', 255);
            $table->unsignedSmallInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('examples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->text('translation')->nullable();
            $table->string('topic', 40)->nullable();
            $table->string('source', 20)->default('self');    // self / ai_draft
            $table->string('review_status', 20)->default('draft')->index(); // draft / reviewed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mnemonics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('text', 255);
            $table->string('image_path')->nullable();
            $table->timestamps();
        });

        Schema::create('term_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('license', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('audios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('example_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->string('accent', 8)->nullable();          // us / uk (영어 발음 구분)
            $table->string('voice', 60)->nullable();
            $table->string('path');                           // 미리 만들어 저장(호출마다 TTS 금지)
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('language', 8)->index();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('target_level', 40)->nullable();
            $table->string('status', 20)->default('draft'); // draft / published / hidden
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('study_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('language', 8)->index();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft'); // draft / published / hidden
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('study_set_term', function (Blueprint $table) {
            $table->foreignId('study_set_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('order')->default(0);
            $table->primary(['study_set_id', 'term_id']);
        });

        // 개인 복습 상태(UserWordState) — 간격은 ReviewScheduler(규칙)로 계산
        Schema::create('user_word_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('state', 20)->default('new');     // new / learning / review / relearning / mastered
            $table->timestamp('next_review_at')->nullable()->index();
            $table->unsignedInteger('interval_minutes')->default(0);
            $table->decimal('ease', 4, 2)->default(2.5);
            $table->unsignedInteger('streak')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'term_id']);
        });

        // 학습 이벤트(StudyLog) — 통계(많이 본 단어·예문, 활동 많은 회원)의 근거
        Schema::create('study_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('example_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event', 30)->index();             // term_viewed / example_viewed / word_rated / quiz_answered
            $table->string('result', 20)->nullable();         // again / hard / good / easy / correct / wrong
            $table->timestamp('created_at')->index();
            $table->index(['user_id', 'created_at']);
        });

        // 감사로그 — 누가·언제·무엇을·이전값→변경값(설계서 15·17장)
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor', 60);                      // 이름 또는 'mcp'
            $table->string('action', 60)->index();
            $table->string('target_type', 40)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'study_logs', 'user_word_states', 'study_set_term', 'study_sets', 'courses', 'audios', 'term_images', 'mnemonics', 'examples', 'senses', 'terms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
