<?php

use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\AiJobController;
use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\CourseController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\MemberController;
use App\Http\Controllers\Api\Admin\NoticeController;
use App\Http\Controllers\Api\Admin\PushMessageController;
use App\Http\Controllers\Api\Admin\ReviewController;
use App\Http\Controllers\Api\Admin\SettingController;
use App\Http\Controllers\Api\Admin\StatsController;
use App\Http\Controllers\Api\Admin\StudySetController;
use App\Http\Controllers\Api\Admin\WordController;
use App\Http\Controllers\Api\Admin\WordImportController;
use App\Http\Controllers\Api\App\AuthController as AppAuthController;
use App\Http\Controllers\Api\App\LockScreenController;
use App\Http\Controllers\Api\App\MeController;
use App\Http\Controllers\Api\App\QuizController;
use App\Http\Controllers\Api\App\StatsController as AppStatsController;
use App\Http\Controllers\Api\App\StudyController;
use App\Http\Controllers\Api\App\StudyLogController;
use App\Http\Controllers\Api\Mcp\McpController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// 헬스체크 — 배포 후 확인용(교회와 같이 DB까지 점검)
Route::get('/health', function () {
    try {
        DB::select('select 1');
    } catch (\Throwable) {
        return response()->json(['status' => 'error', 'db' => false], 503);
    }

    return response()->json(['status' => 'ok']);
});

// 관리자(BO) API — 교회(ncpcog)와 같은 구조: admin_token HttpOnly 쿠키 → Bearer → Sanctum, 쿠키 인증 쓰기는 같은 출처만.
// 경로·권한은 설계서(HF-000078) 24장 API · 15장 RBAC — admin.menu:{영역}이 조회는 read, 그 밖은 write 권한을 본다.
Route::prefix('admin')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware('auth.cookie:admin_token')->get('/auth/me', [AuthController::class, 'me']);

    Route::middleware(['auth.cookie:admin_token', 'auth:sanctum', 'same-origin', 'admin', 'throttle:240,1'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/password', [AuthController::class, 'changePassword']);
        Route::get('/dashboard', DashboardController::class);
        Route::get('/context', \App\Http\Controllers\Api\Admin\ContextController::class);

        // 콘텐츠관리 — 단어 · 검수대기 · CSV · AI 생성 · 카테고리 · 학습세트 · 학습과정
        Route::middleware('admin.menu:content')->group(function () {
            Route::get('/words/import/template', [WordImportController::class, 'template']);
            Route::get('/words/imports', [WordImportController::class, 'index']);
            Route::post('/words/import', [WordImportController::class, 'store']);
            Route::get('/words/imports/{import}', [WordImportController::class, 'show']);
            Route::put('/words/imports/{import}/rows', [WordImportController::class, 'updateRows']);
            Route::post('/words/imports/{import}/commit', [WordImportController::class, 'commit']);
            Route::post('/words/imports/{import}/cancel', [WordImportController::class, 'cancel']);

            Route::post('/words/ai-generate', [WordController::class, 'aiGenerate'])->middleware('throttle:30,1');
            Route::get('/words/ai-jobs', [AiJobController::class, 'index']);
            Route::post('/words/ai-generate-batch', [AiJobController::class, 'store']);
            Route::get('/words/ai-jobs/{aiJob}', [AiJobController::class, 'show']);
            Route::post('/words/ai-jobs/{aiJob}/retry', [AiJobController::class, 'retry']);
            Route::post('/words/ai-job-items/{item}/retry', [AiJobController::class, 'retryItem']);

            Route::get('/review', [ReviewController::class, 'index']);
            Route::post('/words/{word}/review', [ReviewController::class, 'approve']);     // 승인 / 수정 후 승인 → 게시
            Route::post('/words/{word}/reject', [ReviewController::class, 'reject']);
            Route::post('/words/{word}/regenerate', [ReviewController::class, 'regenerate'])->middleware('throttle:30,1');

            Route::post('/words/bulk-status', [WordController::class, 'bulkStatus']);
            Route::apiResource('words', WordController::class);

            Route::apiResource('categories', CategoryController::class)->except('show');
            Route::post('/courses/{course}/reorder', [CourseController::class, 'reorder']);
            Route::apiResource('courses', CourseController::class);
            Route::post('/study-sets/{studySet}/reorder', [StudySetController::class, 'reorder']);
            Route::post('/study-sets/{studySet}/words', [StudySetController::class, 'attach']);
            Route::delete('/study-sets/{studySet}/words/{word}', [StudySetController::class, 'detach']);
            Route::apiResource('study-sets', StudySetController::class)->parameters(['study-sets' => 'studySet']);
        });

        Route::middleware('admin.menu:members')->group(function () {
            Route::get('/users', [MemberController::class, 'index']);
            Route::get('/users/{member}', [MemberController::class, 'show']);
            Route::patch('/users/{member}/status', [MemberController::class, 'updateStatus']);
            Route::post('/users/{member}/reset-study-data', [MemberController::class, 'resetStudyData']);
            Route::post('/users/{member}/password-reset', [MemberController::class, 'sendPasswordReset']);
            Route::put('/users/{member}/course', [MemberController::class, 'assignCourse']);
        });

        Route::middleware('admin.menu:notices')->group(function () {
            Route::apiResource('notices', NoticeController::class);
            Route::get('/push', [PushMessageController::class, 'index']);
            Route::post('/push/preview', [PushMessageController::class, 'preview']);
            Route::post('/push', [PushMessageController::class, 'store']);
            Route::post('/push/{push}/cancel', [PushMessageController::class, 'cancel']);
        });

        Route::middleware('admin.menu:settings')->group(function () {
            Route::get('/settings', [SettingController::class, 'show']);
            Route::put('/settings', [SettingController::class, 'update']);
        });

        Route::middleware('admin.menu:stats')->get('/stats', StatsController::class);
        Route::middleware('admin.menu:audit')->get('/audit-logs', AuditLogController::class);

        Route::apiResource('admins', AdminUserController::class)->parameters(['admins' => 'admin']);

        // GPT·제미나이 연결(MCP) 주소 — 최고관리자만
        Route::get('/mcp-key', [\App\Http\Controllers\Api\Admin\McpKeyController::class, 'show']);
        Route::post('/mcp-key', [\App\Http\Controllers\Api\Admin\McpKeyController::class, 'store']);
        Route::delete('/mcp-key', [\App\Http\Controllers\Api\Admin\McpKeyController::class, 'destroy']);

        // 서버 연동 설정(OpenAI 키·메일 계정 등, 암호화 저장) — 최고관리자만(회의 11-24 §1)
        Route::get('/server-config', [\App\Http\Controllers\Api\Admin\ServerConfigController::class, 'show']);
        Route::put('/server-config', [\App\Http\Controllers\Api\Admin\ServerConfigController::class, 'update']);
        Route::post('/server-config/test-mail', [\App\Http\Controllers\Api\Admin\ServerConfigController::class, 'testMail']);
        Route::post('/server-config/test-ai', [\App\Http\Controllers\Api\Admin\ServerConfigController::class, 'testAi']);
    });
});

// 앱(FE) API — 설계서 24장. 사용자 앱이 정해지면 그대로 부른다. 토큰은 Authorization: Bearer.
Route::prefix('v1')->group(function () {
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/auth/signup', [AppAuthController::class, 'register']);
        Route::post('/auth/login', [AppAuthController::class, 'login']);
        Route::post('/auth/forgot-password', [AppAuthController::class, 'forgotPassword']);
        Route::post('/auth/reset-password', [AppAuthController::class, 'resetPassword']);
    });
    Route::get('/notices', [StudyLogController::class, 'notices']);

    Route::middleware(['auth:sanctum', 'member.active', 'throttle:240,1'])->group(function () {
        Route::post('/auth/logout', [AppAuthController::class, 'logout']);

        Route::get('/me', [MeController::class, 'show']);
        Route::put('/me', [MeController::class, 'update']);
        Route::delete('/me', [MeController::class, 'destroy']);
        Route::get('/me/preferences', [MeController::class, 'preferences']);
        Route::put('/me/preferences', [MeController::class, 'updatePreferences']);
        Route::post('/me/onboarding', [MeController::class, 'onboarding']);

        Route::get('/study/today', [StudyController::class, 'today']);
        Route::post('/study/sessions', [StudyController::class, 'start']);
        Route::get('/study/sessions/{session}/next', [StudyController::class, 'next']);
        Route::post('/study/sessions/{session}/review', [StudyController::class, 'review']);
        Route::post('/study/sessions/{session}/complete', [StudyController::class, 'complete']);
        Route::get('/review/due', [StudyController::class, 'due']);

        Route::post('/quiz/sessions', [QuizController::class, 'start']);
        Route::get('/quiz/sessions/{session}/next', [QuizController::class, 'next']);
        Route::post('/quiz/sessions/{session}/answer', [QuizController::class, 'answer']);
        Route::post('/quiz/sessions/{session}/complete', [QuizController::class, 'complete']);

        Route::get('/stats/today', [AppStatsController::class, 'today']);
        Route::get('/stats/week', [AppStatsController::class, 'week']);
        Route::get('/stats/weak-words', [AppStatsController::class, 'weakWords']);

        Route::post('/study-logs', [StudyLogController::class, 'store']);

        Route::get('/lock/cards', [LockScreenController::class, 'cards']);
        Route::post('/lock/answers', [LockScreenController::class, 'answers']);
    });
});

// GPT 연동 MCP — 키는 주소에(.env MCP_API_KEYS)
Route::post('/mcp/{key}', [McpController::class, 'handle'])->middleware('throttle:120,1');
