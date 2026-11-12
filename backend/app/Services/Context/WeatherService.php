<?php

namespace App\Services\Context;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 지역별 현재 날씨 — Open-Meteo(무료·키 없음). 휴대폰 위치 권한 없이 회원이 고른 시·도 대표 좌표로 묻는다.
 * 30분 캐시. 실패하면 null(날씨 상황만 빠지고 나머지는 그대로).
 */
final class WeatherService
{
    /** 시·도 → [이름, 위도, 경도] (도청·대표 도시 기준) */
    public const REGIONS = [
        'seoul' => ['서울', 37.57, 126.98], 'busan' => ['부산', 35.18, 129.08], 'daegu' => ['대구', 35.87, 128.60],
        'incheon' => ['인천', 37.46, 126.71], 'gwangju' => ['광주', 35.16, 126.85], 'daejeon' => ['대전', 36.35, 127.38],
        'ulsan' => ['울산', 35.54, 129.31], 'sejong' => ['세종', 36.48, 127.29], 'gyeonggi' => ['경기(수원)', 37.26, 127.03],
        'gangwon' => ['강원(춘천)', 37.88, 127.73], 'chungbuk' => ['충북(청주)', 36.64, 127.49], 'chungnam' => ['충남(홍성)', 36.60, 126.66],
        'jeonbuk' => ['전북(전주)', 35.82, 127.15], 'jeonnam' => ['전남(무안)', 34.99, 126.47], 'gyeongbuk' => ['경북(안동)', 36.57, 128.73],
        'gyeongnam' => ['경남(창원)', 35.23, 128.68], 'jeju' => ['제주', 33.50, 126.53],
    ];

    /** @return array{region:string, temperature:float, code:int, keys:list<string>}|null */
    public function current(string $region): ?array
    {
        $region = array_key_exists($region, self::REGIONS) ? $region : 'seoul';
        $cached = Cache::get("weather:{$region}");
        if ($cached !== null) {
            return $cached ?: null;   // false = 최근 실패(10분 동안 다시 안 물음)
        }
        [, $lat, $lon] = self::REGIONS[$region];
        try {
            $res = Http::timeout(5)->get('https://api.open-meteo.com/v1/forecast', [
                'latitude' => $lat, 'longitude' => $lon, 'current' => 'temperature_2m,weather_code', 'timezone' => 'Asia/Seoul',
            ]);
            $temp = $res->json('current.temperature_2m');
            $code = $res->json('current.weather_code');
            if (! $res->successful() || ! is_numeric($temp) || ! is_numeric($code)) {
                throw new \RuntimeException('날씨 응답 형식 오류');
            }
        } catch (\Throwable $e) {
            report($e);
            Cache::put("weather:{$region}", false, now()->addMinutes(10));

            return null;
        }
        $data = ['region' => $region, 'temperature' => (float) $temp, 'code' => (int) $code, 'keys' => self::keysFor((int) $code, (float) $temp)];
        Cache::put("weather:{$region}", $data, now()->addMinutes(30));

        return $data;
    }

    /** WMO 날씨 코드 + 기온 → 상황 키 */
    public static function keysFor(int $code, float $temp): array
    {
        $keys = [match (true) {
            in_array($code, [0, 1], true) => 'weather:clear',
            in_array($code, [71, 73, 75, 77, 85, 86], true) => 'weather:snow',
            ($code >= 51 && $code <= 67) || ($code >= 80 && $code <= 82) || $code >= 95 => 'weather:rain',
            default => 'weather:cloudy',
        }];
        if ($temp >= 28) {
            $keys[] = 'weather:hot';
        }
        if ($temp <= 3) {
            $keys[] = 'weather:cold';
        }

        return $keys;
    }
}
