<?php

use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\DeckController;
use App\Http\Controllers\Api\Admin\ExampleController;
use App\Http\Controllers\Api\Admin\MemberController;
use App\Http\Controllers\Api\Admin\TermController;
use App\Http\Controllers\Api\Admin\TermImportController;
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
// 앱(FE) 사용자 API는 FE가 정해지면 /api/v1 아래에 붙인다.
Route::prefix('admin')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware('auth.cookie:admin_token')->get('/auth/me', [AuthController::class, 'me']);

    Route::middleware(['auth.cookie:admin_token', 'auth:sanctum', 'same-origin', 'admin', 'throttle:240,1'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/password', [AuthController::class, 'changePassword']);
        Route::get('/dashboard', DashboardController::class);

        Route::middleware('admin.menu:terms')->group(function () {
            Route::post('/terms/import', TermImportController::class);
            Route::apiResource('terms', TermController::class);
        });

        Route::middleware('admin.menu:examples')->group(function () {
            Route::get('/examples', [ExampleController::class, 'index']);
            Route::post('/examples/{example}/approve', [ExampleController::class, 'approve']);
        });

        Route::middleware('admin.menu:decks')->group(function () {
            Route::apiResource('decks', DeckController::class);
            Route::post('/decks/{deck}/terms', [DeckController::class, 'attach']);
            Route::delete('/decks/{deck}/terms/{term}', [DeckController::class, 'detach']);
        });

        Route::middleware('admin.menu:members')->get('/members', [MemberController::class, 'index']);

        Route::apiResource('admins', AdminUserController::class)->parameters(['admins' => 'admin']);
    });
});
