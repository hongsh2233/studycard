<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\Setting;
use App\Models\StudySet;
use App\Models\User;
use App\Models\Word;
use App\Services\Context\ContextService;
use App\Services\Context\KoreanHolidays;
use App\Services\Context\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** 상황별 노출 — 시간대 · 날씨 · 계절 · 주말/공휴일 · 명절 */
class ContextExposureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function word(string $w, array $contexts = [], string $status = 'published'): Word
    {
        $cat = Category::firstOrCreate(['name' => '생활']);

        return Word::create(['word' => $w, 'part_of_speech' => 'noun', 'meaning_ko' => "뜻 {$w}", 'definition_en' => "def {$w}", 'example_en' => "I see the {$w}.",
            'example_ko' => '예문', 'level' => 'A1', 'category_id' => $cat->id, 'status' => $status, 'contexts' => $contexts ?: null]);
    }

    public function test_korean_holidays_solar_and_lunar(): void
    {
        $d = fn ($s) => Carbon::parse("{$s} 12:00", 'Asia/Seoul');
        $this->assertSame(['holiday:children'], KoreanHolidays::on($d('2026-05-05')));
        $this->assertSame(['holiday:christmas'], KoreanHolidays::on($d('2026-12-25')));
        $this->assertTrue(KoreanHolidays::isDayOff($d('2026-03-01')));
        $this->assertFalse(KoreanHolidays::isDayOff($d('2026-05-08'))); // 어버이날은 쉬는 날 아님
        $this->assertContains('holiday:christmas', KoreanHolidays::around($d('2026-12-23'))); // 3일 전부터

        if (! class_exists(\IntlCalendar::class)) {
            $this->markTestIncomplete('intl 없음 — 음력 확인 건너뜀(Dockerfile에 intl 추가됨)');
        }
        // 2026년 설날 2/17(연휴 2/16~18) · 추석 9/25(연휴 9/24~26) · 부처님오신날 5/24
        foreach (['2026-02-16', '2026-02-17', '2026-02-18'] as $day) {
            $this->assertContains('holiday:seollal', KoreanHolidays::on($d($day)), $day);
        }
        $this->assertNotContains('holiday:seollal', KoreanHolidays::on($d('2026-02-19')));
        foreach (['2026-09-24', '2026-09-25', '2026-09-26'] as $day) {
            $this->assertContains('holiday:chuseok', KoreanHolidays::on($d($day)), $day);
        }
        $this->assertContains('holiday:buddha', KoreanHolidays::on($d('2026-05-24')));
        $this->assertTrue(KoreanHolidays::isDayOff($d('2026-09-24')));
    }

    public function test_weather_mapping_and_failure_is_graceful(): void
    {
        $this->assertSame(['weather:rain'], WeatherService::keysFor(61, 15));
        $this->assertSame(['weather:snow', 'weather:cold'], WeatherService::keysFor(73, -2));
        $this->assertSame(['weather:clear', 'weather:hot'], WeatherService::keysFor(0, 31));
        $this->assertSame(['weather:cloudy'], WeatherService::keysFor(3, 18));

        Http::fake(['api.open-meteo.com/*' => Http::response('oops', 500)]);
        $this->assertNull(app(WeatherService::class)->current('busan'));
        $now = app(ContextService::class)->now('busan', Carbon::parse('2026-07-04 08:00', 'Asia/Seoul'));
        $this->assertSame(['time:morning', 'season:summer', 'day:weekend'], $now['keys']); // 날씨만 빠짐
    }

    public function test_lock_cards_and_today_include_context_words(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 12.5, 'weather_code' => 63]])]);
        $course = Course::create(['title' => 'c', 'level' => 'A1', 'status' => 'published']);
        $set = StudySet::create(['course_id' => $course->id, 'title' => 's', 'status' => 'published']);
        $set->words()->attach($this->word('plain')->id, ['sequence' => 1]);
        $umbrella = $this->word('umbrella', ['weather:rain']);           // 과정 밖 단어지만 비 오는 날 노출
        $this->word('sleep', ['time:night']);
        $this->word('hidden', ['weather:rain'], 'review');               // 검수대기는 절대 노출 안 됨

        $user = User::create(['name' => 'm', 'email' => 'm@example.com', 'password' => 'password1', 'role' => 'member', 'status' => 'active', 'course_id' => $course->id, 'level' => 'A1']);
        Sanctum::actingAs($user);
        $this->putJson('/api/v1/me/preferences', ['region' => 'busan'])->assertJsonPath('preferences.region', 'busan');

        $res = $this->getJson('/api/v1/lock/cards')->assertOk();
        $words = collect($res->json('cards'))->pluck('front.word');
        $this->assertTrue($words->contains('umbrella'));
        $this->assertTrue($words->contains('sleep'));        // 시간대는 앱이 고르므로 함께 내려감
        $this->assertFalse($words->contains('hidden'));
        $this->assertContains('weather:rain', $res->json('context.keys'));
        $this->assertSame(30, $res->json('context.ratio'));
        $this->assertSame(['weather:rain'], collect($res->json('cards'))->firstWhere('id', $umbrella->id)['contexts']);

        $today = $this->getJson('/api/v1/study/today')->assertOk();
        $this->assertSame('umbrella', $today->json('context_words.0.word'));
        $this->assertSame('비', $today->json('context_words.0.reason'));

        Setting::write(['context_exposure_enabled' => false]);
        $this->assertSame(0, $this->getJson('/api/v1/lock/cards')->json('context.ratio'));
        $this->assertNull($this->getJson('/api/v1/study/today')->json('context_words'));
    }

    public function test_admin_tags_words_and_previews_context(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 30, 'weather_code' => 0]])]);
        Sanctum::actingAs(User::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'password1', 'role' => 'superadmin', 'status' => 'active']));
        $w = $this->word('water');
        $this->putJson("/api/admin/words/{$w->id}", ['word' => 'water', 'part_of_speech' => 'noun', 'contexts' => ['weather:hot', 'season:summer']])
            ->assertOk()->assertJsonPath('word.contexts', ['weather:hot', 'season:summer']);
        $this->putJson("/api/admin/words/{$w->id}", ['word' => 'water', 'part_of_speech' => 'noun', 'contexts' => ['nope']])->assertStatus(422);

        $this->getJson('/api/admin/context?region=seoul')->assertOk()->assertJsonPath('now.weather.region_name', '서울');
        $this->getJson('/api/admin/context?region=seoul&date=2026-07-15')->assertOk()
            ->assertJsonPath('now.weather', null)        // 날짜 미리보기는 날씨 제외
            ->assertJsonPath('matching.0.word', 'water')
            ->assertJsonPath('counts.weather:hot', 1)
            ->assertJsonStructure(['groups' => ['time', 'weather', 'season', 'day', 'holiday'], 'regions', 'lunar_holidays']);
    }
}
