<?php

namespace App\Providers;

use App\Services\Ai\OpenAiWordGenerator;
use App\Services\Ai\WordGenerator;
use App\Services\Push\LogPushSender;
use App\Services\Push\PushSender;
use App\Services\Review\DefaultReviewScheduler;
use App\Services\Review\ReviewScheduler;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // 설계서 9.3 — 복습 간격은 ReviewScheduler 인터페이스로 캡슐화(구현 교체는 여기서만)
        $this->app->bind(ReviewScheduler::class, DefaultReviewScheduler::class);
        $this->app->bind(WordGenerator::class, OpenAiWordGenerator::class);
        $this->app->bind(PushSender::class, LogPushSender::class);
    }

    public function boot(): void
    {
        // 비밀번호 재설정 링크(5.4) — 앱 화면 주소로. 앱이 정해지면 APP_RESET_PASSWORD_URL만 바꾼다.
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim((string) config('studycard.reset_password_url'), '?&')
            .(str_contains((string) config('studycard.reset_password_url'), '?') ? '&' : '?').http_build_query(['token' => $token, 'email' => $user->email]));
    }
}
