<?php

namespace App\Services\Context;

/**
 * 상황 꼬리표 목록 — 관리자가 단어에 붙이고, 지금 상황(시간대·날씨·계절·요일·공휴일)과 맞으면 더 자주 보여 준다.
 * 키는 "종류:값" 모양. 앱·관리자 화면은 이 목록(라벨 포함)을 서버에서 받아 쓴다.
 */
final class Contexts
{
    public const GROUPS = [
        'time' => ['label' => '시간대', 'items' => [
            'time:morning' => '아침(5~11시)', 'time:afternoon' => '낮(11~17시)', 'time:evening' => '저녁(17~21시)', 'time:night' => '밤(21~5시)',
        ]],
        'weather' => ['label' => '날씨', 'items' => [
            'weather:clear' => '맑음', 'weather:cloudy' => '흐림', 'weather:rain' => '비', 'weather:snow' => '눈',
            'weather:hot' => '더위(28℃ 이상)', 'weather:cold' => '추위(3℃ 이하)',
        ]],
        'season' => ['label' => '계절', 'items' => [
            'season:spring' => '봄(3~5월)', 'season:summer' => '여름(6~8월)', 'season:autumn' => '가을(9~11월)', 'season:winter' => '겨울(12~2월)',
        ]],
        'day' => ['label' => '요일·휴일', 'items' => [
            'day:weekend' => '주말', 'day:holiday' => '공휴일(아무 휴일)',
        ]],
        'holiday' => ['label' => '명절·기념일', 'items' => [
            'holiday:newyear' => '신정(1/1)', 'holiday:seollal' => '설날(음 1/1)', 'holiday:independence' => '삼일절(3/1)',
            'holiday:children' => '어린이날(5/5)', 'holiday:parents' => '어버이날(5/8)', 'holiday:buddha' => '부처님오신날(음 4/8)',
            'holiday:memorial' => '현충일(6/6)', 'holiday:liberation' => '광복절(8/15)', 'holiday:chuseok' => '추석(음 8/15)',
            'holiday:foundation' => '개천절(10/3)', 'holiday:hangul' => '한글날(10/9)', 'holiday:christmas' => '크리스마스(12/25)',
        ]],
    ];

    /** @return array<string, string> 키 => 라벨 */
    public static function all(): array
    {
        return array_merge(...array_map(fn ($g) => $g['items'], array_values(self::GROUPS)));
    }

    public static function label(string $key): string
    {
        return self::all()[$key] ?? $key;
    }

    /** 라벨에서 괄호 설명을 뺀 짧은 이름(앱 화면용) */
    public static function shortLabel(string $key): string
    {
        return trim(preg_replace('/\(.*\)$/u', '', self::label($key)));
    }
}
