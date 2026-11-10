<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// docs/03-data-model.md — 영·일·중 공용 구조. 영어 전용 칸을 만들지 않는다.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->string('language', 8)->index();          // ISO 639-1: en, ja, zh
            $table->string('text', 120);                     // 표기 (apple / 林檎 / 苹果)
            $table->string('reading', 160)->nullable();      // 발음기호·후리가나·병음
            $table->string('part_of_speech', 40)->nullable();
            $table->string('level', 40)->nullable()->index(); // 언어별 등급 체계 그대로 (초3, JLPT N5, HSK 1)
            $table->boolean('is_active')->default(true);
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
            $table->string('topic', 40)->nullable();          // 관심사(2차)
            $table->string('source', 20)->default('self');    // self / ai_draft
            $table->string('review_status', 20)->default('draft')->index(); // draft / reviewed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mnemonics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('text', 255);                      // 한국어 소리 연상 한 줄 — 언어마다 새로 쓴다
            $table->string('image_path')->nullable();
            $table->timestamps();
        });

        Schema::create('term_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('license', 120)->nullable();       // 자체 제작 / 생성 도구·허용 범위
            $table->timestamps();
        });

        Schema::create('audios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('example_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->string('voice', 60)->nullable();
            $table->string('path');                           // 미리 만들어 저장(호출마다 TTS 금지)
            $table->timestamps();
        });

        Schema::create('decks', function (Blueprint $table) {
            $table->id();
            $table->string('language', 8)->index();
            $table->string('name', 120);
            $table->string('kind', 20)->default('grade');     // grade(학년) / exam(시험) / user(사용자)
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('deck_term', function (Blueprint $table) {
            $table->foreignId('deck_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('order')->default(0);
            $table->primary(['deck_id', 'term_id']);
        });

        // 학습 기록(앱 사용자별) — 간격 반복은 규칙(SM-2 계열)으로
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->date('due_on')->index();
            $table->unsignedInteger('interval_days')->default(0);
            $table->decimal('ease', 4, 2)->default(2.5);
            $table->unsignedInteger('streak')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'term_id']);
        });

        Schema::create('answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);                     // lockscreen / quiz / card
            $table->string('result', 20);                     // known / unknown / correct / wrong
            $table->timestamp('answered_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['answers', 'reviews', 'deck_term', 'decks', 'audios', 'term_images', 'mnemonics', 'examples', 'senses', 'terms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
