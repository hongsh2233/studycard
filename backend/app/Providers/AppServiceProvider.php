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
        // 비밀번호 재설정 링크(5.4) — 앱 화면 주소로. 관리자 「서버 연동 설정」 값 우선(없으면 .env APP_RESET_PASSWORD_URL).
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(function ($user, string $token) {
            $url = (string) \App\Support\ServerConfig::get('reset_password_url');

            return rtrim($url, '?&').(str_contains($url, '?') ? '&' : '?').http_build_query(['token' => $token, 'email' => $user->email]);
        });

        // 메일 계정도 관리자 화면 값 우선(회의 11-24 §1) — 메일을 보내기 직전에 적용
        $this->app->beforeResolving('mail.manager', fn () => \App\Support\ServerConfig::applyMail());
    }
}
