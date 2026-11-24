<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * 서버 연동 설정(회의 11-24 §1) — 키·메일 계정 등을 .env 대신 관리자 화면에서 등록한다.
 * settings 표의 'server.{이름}' 행에 APP_KEY로 암호화해 저장. 화면 값이 없으면 .env(config) 값을 쓴다.
 * APP_KEY가 바뀌면 복호화되지 않으므로 그 값은 '없음'으로 취급(화면에서 다시 입력).
 */
class ServerConfig
{
    private const PREFIX = 'server.';

    private const CACHE_KEY = 'server_config';

    /** 이름 => [화면 묶음, 비밀값 여부, 대신 쓸 config 키, 최대 길이] */
    public const FIELDS = [
        'openai_api_key' => ['group' => 'ai', 'secret' => true, 'config' => 'services.openai.key', 'max' => 300],
        'openai_base_url' => ['group' => 'ai', 'secret' => false, 'config' => 'services.openai.base_url', 'max' => 300, 'url' => true],
        'mail_host' => ['group' => 'mail', 'secret' => false, 'config' => null, 'max' => 200],
        'mail_port' => ['group' => 'mail', 'secret' => false, 'config' => null, 'max' => 5],
        'mail_username' => ['group' => 'mail', 'secret' => false, 'config' => null, 'max' => 200],
        'mail_password' => ['group' => 'mail', 'secret' => true, 'config' => null, 'max' => 300],
        'mail_from_address' => ['group' => 'mail', 'secret' => false, 'config' => 'mail.from.address', 'max' => 200],
        'mail_from_name' => ['group' => 'mail', 'secret' => false, 'config' => 'mail.from.name', 'max' => 100],
        'reset_password_url' => ['group' => 'app', 'secret' => false, 'config' => 'studycard.reset_password_url', 'max' => 300, 'url' => true],
        'terms_version' => ['group' => 'app', 'secret' => false, 'config' => 'studycard.terms_version', 'max' => 20],
        'mcp_key' => ['group' => 'mcp', 'secret' => true, 'config' => null, 'max' => 100],
    ];

    /** 관리자 화면에 저장된 값(복호화) — 없으면 null */
    public static function stored(string $name): ?string
    {
        $raw = self::rawAll()[$name] ?? null;
        if (! is_string($raw) || $raw === '') {
            return null;
        }
        try {
            $value = Crypt::decryptString($raw);
        } catch (DecryptException) {
            return null;
        }

        return $value === '' ? null : $value;
    }

    /** 실제로 쓸 값 — 관리자 화면 값 우선, 없으면 .env(config) */
    public static function get(string $name): ?string
    {
        $stored = self::stored($name);
        if ($stored !== null) {
            return $stored;
        }
        $key = self::FIELDS[$name]['config'] ?? null;
        $fallback = $key ? config($key) : null;

        return is_scalar($fallback) && (string) $fallback !== '' ? (string) $fallback : null;
    }

    /** 값 저장 — null이나 빈 문자열이면 지움 */
    public static function put(string $name, ?string $value): void
    {
        $value = $value === null ? '' : trim($value);
        if ($value === '') {
            Setting::query()->whereKey(self::PREFIX.$name)->delete();
        } else {
            Setting::updateOrCreate(['key' => self::PREFIX.$name], ['value' => Crypt::encryptString($value)]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    /** 화면 표시용 — 비밀값은 끝 4자리만 */
    public static function masked(string $name): ?string
    {
        $value = self::stored($name);
        if ($value === null) {
            return null;
        }
        if (! self::FIELDS[$name]['secret']) {
            return $value;
        }

        return mb_strlen($value) <= 8 ? '••••' : '••••'.mb_substr($value, -4);
    }

    /** .env(config)에만 값이 있는지 — 화면에 '서버 .env 값 사용 중' 안내용 */
    public static function hasEnvFallback(string $name): bool
    {
        if ($name === 'mail_host') {
            return config('mail.default') === 'smtp';
        }
        $key = self::FIELDS[$name]['config'] ?? null;

        return $key !== null && (string) config($key) !== '';
    }

    /** 메일 — 관리자 화면에 SMTP 서버가 있으면 SMTP로 보낸다(없으면 .env 설정 그대로, 기본은 로그 기록만). */
    public static function applyMail(): void
    {
        $host = self::stored('mail_host');
        if ($host !== null) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.url' => null,
                'mail.mailers.smtp.host' => $host,
                'mail.mailers.smtp.port' => $port = (int) (self::stored('mail_port') ?? 587),
                'mail.mailers.smtp.username' => self::stored('mail_username'),
                'mail.mailers.smtp.password' => self::stored('mail_password'),
                // 465는 처음부터 암호화(SSL), 그 밖(587 등)은 STARTTLS 자동
                'mail.mailers.smtp.scheme' => $port === 465 ? 'smtps' : 'smtp',
            ]);
        }
        foreach (['mail_from_address' => 'mail.from.address', 'mail_from_name' => 'mail.from.name'] as $name => $key) {
            if (($v = self::stored($name)) !== null) {
                config([$key => $v]);
            }
        }
    }

    /** 암호문 묶음(캐시) — DB 표가 아직 없을 때(첫 migrate 전)는 빈 값 */
    private static function rawAll(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()
                ->where('key', 'like', self::PREFIX.'%')->get(['key', 'value'])
                ->mapWithKeys(fn ($row) => [substr($row->key, strlen(self::PREFIX)) => $row->value])->all());
        } catch (\Throwable) {
            return [];
        }
    }
}
