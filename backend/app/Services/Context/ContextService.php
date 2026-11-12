<?php

namespace App\Services\Context;

use App\Models\Setting;
use App\Models\Word;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 지금 상황 — 시간대 · 계절 · 주말/공휴일 · 다가오는 명절 · 지역 날씨 → 상황 키 목록.
 * 상황 키가 붙은 게시 단어를 잠금화면·오늘학습 홈에서 더 자주 보여 준다(규칙 기반, AI 아님).
 */
final class ContextService
{
    public function __construct(private WeatherService $weather) {}

    public static function timeKey(Carbon $at): string
    {
        $h = (int) $at->copy()->setTimezone('Asia/Seoul')->format('G');

        return match (true) {
            $h >= 5 && $h < 11 => 'time:morning',
            $h >= 11 && $h < 17 => 'time:afternoon',
            $h >= 17 && $h < 21 => 'time:evening',
            default => 'time:night',
        };
    }

    public static function seasonKey(Carbon $at): string
    {
        return match ((int) $at->copy()->setTimezone('Asia/Seoul')->format('n')) {
            3, 4, 5 => 'season:spring', 6, 7, 8 => 'season:summer', 9, 10, 11 => 'season:autumn', default => 'season:winter',
        };
    }

    /**
     * @return array{keys:list<string>, time:string, season:string, holidays:list<string>, weather:?array, labels:list<string>}
     *   keys에는 시간대가 포함된다. 앱은 시간대를 기기 시각으로 다시 계산한다.
     */
    public function now(?string $region = null, ?Carbon $at = null, bool $withWeather = true): array
    {
        $at = ($at ?? now())->copy()->setTimezone('Asia/Seoul');
        $holidays = KoreanHolidays::around($at);
        $keys = [self::timeKey($at), self::seasonKey($at)];
        if ($at->isWeekend()) {
            $keys[] = 'day:weekend';
        }
        if (KoreanHolidays::isDayOff($at)) {
            $keys[] = 'day:holiday';
        }
        $keys = array_merge($keys, $holidays);
        $weather = $withWeather && Setting::read('context_weather_enabled') ? $this->weather->current($region ?: (string) Setting::read('default_region')) : null;
        if ($weather) {
            $keys = array_merge($keys, $weather['keys']);
        }
        $keys = array_values(array_unique($keys));

        return [
            'keys' => $keys,
            'time' => self::timeKey($at),
            'season' => self::seasonKey($at),
            'holidays' => $holidays,
            'weather' => $weather ? $weather + ['region_name' => WeatherService::REGIONS[$weather['region']][0]] : null,
            'labels' => array_map(fn ($k) => Contexts::shortLabel($k), $keys),
        ];
    }

    /**
     * 상황 키가 붙은 게시 단어 중 지금 맞는 것. 맞는 키가 많을수록, 명절·날씨처럼 드문 상황일수록 앞.
     * @return Collection<int, array{word:Word, matched:list<string>}>
     */
    public function matchingWords(array $activeKeys, int $limit = 20, bool $ignoreTime = false): Collection
    {
        $weight = fn (string $k) => match (strtok($k, ':')) { 'holiday' => 5, 'weather' => 4, 'day' => 3, 'season' => 2, default => 1 };
        $active = $ignoreTime ? array_values(array_filter($activeKeys, fn ($k) => ! str_starts_with($k, 'time:'))) : $activeKeys;

        return Word::published()->whereNotNull('contexts')->get()
            ->map(function (Word $w) use ($active, $weight) {
                $matched = array_values(array_intersect($w->contexts ?? [], $active));

                return ['word' => $w, 'matched' => $matched, 'score' => array_sum(array_map($weight, $matched))];
            })
            ->filter(fn ($r) => $r['matched'])
            ->sortByDesc('score')->take($limit)->values()
            ->map(fn ($r) => ['word' => $r['word'], 'matched' => $r['matched']]);
    }
}
