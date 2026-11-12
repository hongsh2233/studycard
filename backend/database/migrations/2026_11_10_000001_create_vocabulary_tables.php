<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 설계서(HF-000078) 23장 데이터 모델 그대로 — 영어 단어 서비스.
// 과정(Course) → 학습세트(StudySet) → 단어(Word). 단어 상태 DRAFT → REVIEW → PUBLISHED(→ HIDDEN, FAILED).
return new class extends Migration
{
    public function up(): void
    {
        // 서비스 설정(22장) — 운영자가 코드 수정 없이 학습 정책을 바꾼다. 값은 JSON.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        // Category { id, name, parentId?, sortOrder }
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Word — 17장 단어 콘텐츠 스키마
        Schema::create('words', function (Blueprint $table) {
            $table->id();
            $table->string('word', 120);
            $table->string('part_of_speech', 40)->nullable();
            $table->string('meaning_ko', 255)->nullable();      // 한국어 뜻 (영한)
            $table->text('definition_en')->nullable();          // 쉬운 영영 정의 (영영)
            $table->text('example_en')->nullable();             // 영문 예문
            $table->text('example_ko')->nullable();             // 예문 해석
            $table->string('level', 4)->nullable()->index();    // CEFR A1~C2
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pronunciation_text', 120)->nullable(); // 발음기호 /əˈbæn.dən/
            $table->string('pronunciation_us_path')->nullable();   // 미국 발음 음성(미리 만들어 저장)
            $table->string('pronunciation_uk_path')->nullable();   // 영국 발음 음성
            $table->string('image_path')->nullable();
            $table->string('image_license', 120)->nullable();
            $table->json('synonyms')->nullable();
            $table->json('antonyms')->nullable();
            $table->json('tags')->nullable();
            $table->string('image_prompt', 500)->nullable();      // AI 생성 항목(18.3)
            $table->string('status', 20)->default('draft')->index(); // draft / review / published / hidden / failed
            $table->string('source', 20)->default('manual');      // manual / csv / ai / mcp
            $table->json('ai_draft')->nullable();                 // 검수 화면 오른쪽(AI 생성값)
            $table->string('review_note', 500)->nullable();       // 반려 사유
            $table->timestamp('review_requested_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['word', 'part_of_speech']);
        });

        // Course { id, title, description, level, status } + 커버 이미지(20.2)
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('level', 4)->nullable()->index();     // 대상 레벨
            $table->string('cover_path')->nullable();
            $table->string('status', 20)->default('draft');      // draft / published / hidden
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // StudySet { id, courseId, title, sequence, status } + 설명·난이도·카테고리(20.1)
        Schema::create('study_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('level', 4)->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('sequence')->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
        });

        // StudySetWord { studySetId, wordId, sequence }
        Schema::create('study_set_words', function (Blueprint $table) {
            $table->foreignId('study_set_id')->constrained()->cascadeOnDelete();
            $table->foreignId('word_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence')->default(0);
            $table->primary(['study_set_id', 'word_id']);
        });

        // UserPreference
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('daily_goal')->default(10);
            $table->string('definition_mode', 6)->nullable();     // ko / en / ko_en (null이면 관리자 기본값)
            $table->string('pronunciation_mode', 4)->nullable();  // us / uk / both
            $table->string('font_size', 6)->default('normal');    // normal / large / xlarge
            $table->string('notification_time', 5)->nullable();   // 20:00
            $table->boolean('reduce_motion')->default(false);
            $table->boolean('auto_play_audio')->default(true);
            $table->string('purpose', 20)->nullable();            // 온보딩 학습 목적(6장 STEP 1)
            $table->timestamps();
        });

        // UserWordState — 개인 복습 상태(9장). 간격은 ReviewScheduler가 계산.
        Schema::create('user_word_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('word_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('new');         // new / learning / review / relearning / mastered
            $table->float('stability')->nullable();
            $table->float('difficulty')->nullable();
            $table->timestamp('last_reviewed_at')->nullable();
            $table->timestamp('next_review_at')->nullable()->index();
            $table->unsignedInteger('review_count')->default(0);
            $table->unsignedInteger('correct_count')->default(0);
            $table->unsignedInteger('wrong_count')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'word_id']);
        });

        // StudySession — 세션 집계
        Schema::create('study_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('study');         // study / quiz
            $table->string('quiz_type', 12)->nullable();          // choice / spelling / blank
            $table->date('session_date')->index();
            $table->json('queue')->nullable();                    // 이 세션에서 낼 단어 id 순서
            $table->unsignedInteger('new_count')->default(0);
            $table->unsignedInteger('review_count')->default(0);
            $table->unsignedInteger('correct_count')->default(0);
            $table->unsignedInteger('wrong_count')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'session_date']);
        });

        // StudyLog — 학습 이벤트(통계의 근거). type: learn / review / quiz / view / example_view
        Schema::create('study_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('word_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('study_sessions')->nullOnDelete();
            $table->string('type', 14)->index();
            $table->string('rating', 6)->nullable();               // again / hard / good / easy
            $table->boolean('is_correct')->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['user_id', 'created_at']);
        });

        // CSV/Excel 일괄 등록(18.2) — 업로드 → 검사 → 미리보기 → 정상 행만 등록 / 전체 취소
        Schema::create('word_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename', 200);
            $table->string('duplicate_policy', 10)->default('skip'); // skip / update / error
            $table->foreignId('study_set_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->json('rows');                                  // [{line, data, errors, duplicate}]
            $table->string('status', 12)->default('previewed');   // previewed / committed / cancelled / failed
            $table->string('error', 255)->nullable();              // 파일 단위 오류(인코딩 등)
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
        });

        // AI 대량 생성(18.4) — job queue. 항목 상태 QUEUED | GENERATING | REVIEW_REQUIRED | COMPLETED | FAILED
        Schema::create('ai_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('study_set_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('total')->default(0);
            $table->timestamps();
        });
        Schema::create('ai_job_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_job_id')->constrained()->cascadeOnDelete();
            $table->string('input', 120);
            $table->foreignId('word_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('queued')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        // 공지(21.1)
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('body');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_popup')->default(false);
            $table->string('status', 12)->default('draft');        // draft / published / ended
            $table->timestamps();
        });

        // 푸시(21.2) — 대상: all / member / level / not_studied_today / inactive_7d, 예약 가능
        Schema::create('push_messages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('body', 500);
            $table->string('target', 20);
            $table->string('target_value', 120)->nullable();       // 회원번호(쉼표) 또는 레벨
            $table->timestamp('scheduled_at')->nullable();
            $table->string('status', 12)->default('scheduled');    // scheduled / sent / cancelled / failed
            $table->unsignedInteger('recipient_count')->default(0);
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // 감사로그 — AdminAuditLog { adminId, action, targetType, targetId, beforeData?, afterData? }
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor', 60);                           // 이름 또는 'GPT(MCP)'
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
        foreach (['audit_logs', 'push_messages', 'notices', 'ai_job_items', 'ai_jobs', 'word_imports', 'study_logs', 'study_sessions',
            'user_word_states', 'user_preferences', 'study_set_words', 'study_sets', 'courses', 'words', 'categories', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
