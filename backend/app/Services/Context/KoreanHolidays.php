<?php

namespace App\Services\Context;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * 한국 공휴일·기념일 — 양력은 날짜로, 음력(설날·추석·부처님오신날)은 ICU 단기(dangi) 달력으로 계산한다(표를 손으로 적지 않음).
 * 설날·추석은 앞뒤 하루까지 연휴. 상황 노출은 휴일 3일 전부터(미리 익히게).
 * intl 확장이 없으면 음력 휴일은 건너뛰고 로그를 남긴다.
 */
final class KoreanHolidays
{
    public const LEAD_DAYS = 3;

    private const SOLAR = [
        '01-01' => 'holiday:newyear', '03-01' => 'holiday:independence', '05-05' => 'holiday:children', '05-08' => 'holiday:parents',
        '06-06' => 'holiday:memorial', '08-15' => 'holiday:liberation', '10-03' => 'holiday:foundation', '10-09' => 'holiday:hangul',
        '12-25' => 'holiday:christmas',
    ];

    /** 쉬는 날이 아닌 기념일(어버이날) — 상황 노출에는 쓰지만 "공휴일"은 아니다 */
    private const NOT_DAY_OFF = ['holiday:parents'];

    private static bool $warned = false;

    /** 그날이 실제로 해당하는 휴일 키들(연휴 포함, 앞당김 없음) */
    public static function on(Carbon $date): array
    {
        $date = $date->copy()->setTimezone('Asia/Seoul');
        $keys = [];
        if (isset(self::SOLAR[$date->format('m-d')])) {
            $keys[] = self::SOLAR[$date->format('m-d')];
        }
        foreach ([-1, 0, 1] as $shift) {   // 설날·추석 연휴: 전날·당일·다음날
            $l = self::lunar($date->copy()->addDays(-$shift));
            if (! $l || $l['leap']) {
                continue;
            }
            if ($l['month'] === 1 && $l['day'] === 1) {
                $keys[] = 'holiday:seollal';
            }
            if ($l['month'] === 8 && $l['day'] === 15) {
                $keys[] = 'holiday:chuseok';
            }
        }
        $l = self::lunar($date);
        if ($l && ! $l['leap'] && $l['month'] === 4 && $l['day'] === 8) {
            $keys[] = 'holiday:buddha';
        }

        return array_values(array_unique($keys));
    }

    /** 상황 노출용 — 오늘 또는 며칠 안에 다가오는 휴일 */
    public static function around(Carbon $date): array
    {
        $keys = [];
        for ($i = 0; $i <= self::LEAD_DAYS; $i++) {
            $keys = array_merge($keys, self::on($date->copy()->addDays($i)));
        }

        return array_values(array_unique($keys));
    }

    /** 오늘이 쉬는 날(공휴일)인가 */
    public static function isDayOff(Carbon $date): bool
    {
        return (bool) array_diff(self::on($date), self::NOT_DAY_OFF);
    }

    /** 양력 → 음력 {month, day, leap} (ICU dangi) */
    public static function lunar(Carbon $date): ?array
    {
        if (! class_exists(\IntlCalendar::class)) {
            if (! self::$warned) {
                Log::warning('intl 확장이 없어 음력 공휴일(설날·추석·부처님오신날)을 계산하지 못합니다.');
                self::$warned = true;
            }

            return null;
        }
        $cal = \IntlCalendar::createInstance('Asia/Seoul', 'ko_KR@calendar=dangi');
        $cal->setTime((float) $date->copy()->setTimezone('Asia/Seoul')->setTime(12, 0)->getTimestamp() * 1000);

        return [
            'month' => $cal->get(\IntlCalendar::FIELD_MONTH) + 1,
            'day' => $cal->get(\IntlCalendar::FIELD_DAY_OF_MONTH),
            'leap' => (bool) $cal->get(\IntlCalendar::FIELD_IS_LEAP_MONTH),
        ];
    }
}
