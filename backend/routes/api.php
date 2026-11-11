<?php

use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\ExampleController;
use App\Http\Controllers\Api\Admin\MemberController;
use App\Http\Controllers\Api\Admin\TermController;
use App\Http\Controllers\Api\Admin\TermImportController;
use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\CourseController;
use App\Http\Controllers\Api\Admin\StatsController;
use App\Http\Controllers\Api\Admin\StudySetController;
use App\Http\Controllers\Api\App\AuthController as AppAuthController;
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
// 권한은 설계서(HF-000078) 12장 RBAC — admin.menu:{영역}이 조회는 read, 수정은 write 권한을 본다.
Route::prefix('admin')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware('auth.cookie:admin_token')->get('/auth/me', [AuthController::class, 'me']);

    Route::middleware(['auth.cookie:admin_token', 'auth:sanctum', 'same-origin', 'admin', 'throttle:240,1'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/password', [AuthController::class, 'changePassword']);
        Route::get('/dashboard', DashboardController::class);

        Route::middleware('admin.menu:content')->group(function () {
            Route::post('/terms/import', TermImportController::class);
            Route::post('/terms/bulk-status', [TermController::class, 'bulkStatus']);
            Route::apiResource('terms', TermController::class);
            Route::get('/examples', [ExampleController::class, 'index']);
            Route::post('/examples/{example}/approve', [ExampleController::class, 'approve']);
            Route::apiResource('courses', CourseController::class);
            Route::apiResource('study-sets', StudySetController::class)->parameters(['study-sets' => 'studySet']);
            Route::post('/study-sets/{studySet}/terms', [StudySetController::class, 'attach']);
            Route::delete('/study-sets/{studySet}/terms/{term}', [StudySetController::class, 'detach']);
        });

        Route::middleware('admin.menu:members')->group(function () {
            Route::get('/members', [MemberController::class, 'index']);
            Route::get('/members/{member}', [MemberController::class, 'show']);
            Route::put('/members/{member}/status', [MemberController::class, 'updateStatus']);
        });

        Route::middleware('admin.menu:stats')->get('/stats', StatsController::class);
        Route::middleware('admin.menu:audit')->get('/audit-logs', AuditLogController::class);

        Route::apiResource('admins', AdminUserController::class)->parameters(['admins' => 'admin']);
    });
});

// 앱(FE) API — 앱이 정해지면 그대로 쓴다. 토큰은 Authorization: Bearer.
Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AppAuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AppAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::get('/auth/me', [AppAuthController::class, 'me']);
        Route::post('/auth/logout', [AppAuthController::class, 'logout']);
        Route::post('/study-logs', [StudyLogController::class, 'store']);
    });
});

// GPT 연동 MCP — 키는 주소에(.env MCP_API_KEYS)
Route::post('/mcp/{key}', [McpController::class, 'handle'])->middleware('throttle:120,1');
