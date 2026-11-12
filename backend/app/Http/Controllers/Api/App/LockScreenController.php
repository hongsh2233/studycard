<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Word;
use App\Services\Context\Contexts;
use App\Services\Context\ContextService;
use App\Services\StudyService;
use App\Support\WordPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 잠금화면 카드(CLAUDE.md 제품 한 줄: 잠금화면에서 하루 수십 번 노출 → 알아요/몰라요로 복습 주기 조절).
 * 앱은 카드 묶음을 미리 받아 기기에 두고(인터넷 없어도 표시), 응답은 모아 두었다가 한꺼번에 보낸다.
 *
 * 상황별 노출: 지금 상황(날씨·계절·주말/공휴일·다가오는 명절)에 맞는 단어와 시간대 꼬리표 단어를 함께 내려 주고,
 * 앱이 화면을 켤 때마다 기기 시각(시간대)까지 맞춰 context.ratio% 확률로 상황 단어를 고른다.
 */
class LockScreenController extends Controller
{
    public function __construct(private StudyService $study, private ContextService $contexts) {}

    public function cards(Request $request): JsonResponse
    {
        $user = $request->user();
        $limit = min(100, max(5, (int) $request->query('limit', 30)));
        $pref = $user->preferenceOrDefault()->effective();
        $ids = $this->study->lockCards($user, $limit);

        $now = $this->contexts->now($pref['region']);
        $situational = array_values(array_filter($now['keys'], fn ($k) => ! str_starts_with($k, 'time:')));
        $enabled = (bool) Setting::read('context_exposure_enabled');
        if ($enabled) {
            // 시간대는 앱이 고르므로 모든 시간대 꼬리표 단어도 함께
            $active = array_merge($situational, array_keys(Contexts::GROUPS['time']['items']));
            $extra = $this->contexts->matchingWords($active, 20)->map(fn ($r) => $r['word']->id);
            $ids = $ids->concat($extra)->unique()->values();
        }
        $words = Word::published()->whereIn('id', $ids)->get()->keyBy('id');

        return response()->json([
            'cards' => $ids->map(fn ($id) => isset($words[$id]) ? WordPresenter::card($words[$id], $pref) : null)->filter()->values(),
            'preferences' => $pref,
            'context' => [
                'keys' => $situational,
                'labels' => array_map(fn ($k) => Contexts::shortLabel($k), $situational),
                'ratio' => $enabled ? (int) Setting::read('context_exposure_ratio') : 0,
                'weather' => $now['weather'],
            ],
            'fetched_at' => now(),
        ]);
    }

    public function answers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['required', 'array', 'max:500'],
            'answers.*.word_id' => ['required', 'integer'],
            'answers.*.known' => ['required', 'boolean'],
            'answers.*.answered_at' => ['nullable', 'date'],
        ]);
        $valid = Word::published()->whereIn('id', collect($data['answers'])->pluck('word_id'))->pluck('id')->flip();
        $saved = 0;
        foreach (collect($data['answers'])->sortBy('answered_at') as $a) {
            if (! $valid->has($a['word_id'])) {
                continue; // 그사이 숨겨진 단어 등은 건너뜀
            }
            $at = isset($a['answered_at']) ? Carbon::parse($a['answered_at']) : now();
            $this->study->lockAnswer($request->user(), $a['word_id'], (bool) $a['known'], $at->min(now()));
            $saved++;
        }

        return response()->json(['saved' => $saved]);
    }
}
