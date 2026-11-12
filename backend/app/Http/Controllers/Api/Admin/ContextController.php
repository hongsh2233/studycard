<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Word;
use App\Services\Context\Contexts;
use App\Services\Context\ContextService;
use App\Services\Context\KoreanHolidays;
use App\Services\Context\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** 상황별 노출 — 꼬리표 목록(단어 편집용) + 지금 상황 미리보기(서비스 설정·대시보드) */
class ContextController extends Controller
{
    public function __invoke(Request $request, ContextService $contexts): JsonResponse
    {
        $region = $request->query('region');
        $at = $request->filled('date') ? Carbon::parse($request->query('date'), 'Asia/Seoul')->setTime(12, 0) : now();
        // 날짜를 골라 미리보면 그날 날씨는 알 수 없으므로 날씨는 빼고 본다
        $now = $contexts->now(is_string($region) ? $region : null, $at, ! $request->filled('date'));
        $tagged = Word::published()->whereNotNull('contexts')->get(['id', 'contexts']);

        return response()->json([
            'groups' => Contexts::GROUPS,
            'regions' => collect(WeatherService::REGIONS)->map(fn ($r) => $r[0]),
            'now' => $now,
            'matching' => $contexts->matchingWords($now['keys'], 10)->map(fn ($r) => [
                'id' => $r['word']->id, 'word' => $r['word']->word, 'matched' => array_map(fn ($k) => Contexts::shortLabel($k), $r['matched']),
            ])->values(),
            // 꼬리표별 게시 단어 수 — 상황 단어가 비어 있는 꼬리표를 채우도록
            'counts' => collect(array_keys(Contexts::all()))->mapWithKeys(fn ($k) => [$k => $tagged->filter(fn ($w) => in_array($k, $w->contexts ?? [], true))->count()]),
            // 올해·내년 음력 명절 날짜(계산 확인용)
            'lunar_holidays' => $this->lunarDates((int) $at->year),
        ]);
    }

    private function lunarDates(int $year): array
    {
        $out = [];
        for ($d = Carbon::create($year, 1, 1, 12, 0, 0, 'Asia/Seoul'); $d->year <= $year + 1; $d->addDay()) {
            $l = KoreanHolidays::lunar($d);
            if (! $l) {
                return [];
            }
            if (! $l['leap'] && in_array([$l['month'], $l['day']], [[1, 1], [4, 8], [8, 15]], true)) {
                $out[] = ['date' => $d->toDateString(), 'name' => ['1-1' => '설날', '4-8' => '부처님오신날', '8-15' => '추석']["{$l['month']}-{$l['day']}"]];
            }
        }

        return $out;
    }
}
