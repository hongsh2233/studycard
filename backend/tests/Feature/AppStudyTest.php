<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\Setting;
use App\Models\StudySet;
use App\Models\User;
use App\Models\UserWordState;
use App\Models\Word;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** 설계서 33장 Acceptance Criteria — 앱 API 쪽 */
class AppStudyTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $cat = Category::create(['name' => '기초']);
        $this->course = Course::create(['title' => '왕초보 생활영어', 'level' => 'A1', 'status' => 'published']);
        $set = StudySet::create(['course_id' => $this->course->id, 'title' => '1주차', 'status' => 'published', 'sequence' => 1]);
        foreach (['hello', 'thanks', 'welcome', 'sorry', 'please', 'yes', 'no', 'good', 'bad', 'water', 'food', 'house'] as $i => $w) {
            $word = Word::create(['word' => $w, 'part_of_speech' => 'noun', 'meaning_ko' => "뜻{$i}", 'definition_en' => "def {$w}", 'example_en' => "I say {$w} today.",
                'example_ko' => "예문{$i}", 'level' => 'A1', 'category_id' => $cat->id, 'status' => 'published', 'pronunciation_us_path' => "audio/{$w}-us.mp3"]);
            $set->words()->attach($word->id, ['sequence' => $i]);
        }
        // 검수대기 단어는 노출 안 됨(Acceptance 11)
        $hidden = Word::create(['word' => 'secret', 'status' => 'review', 'level' => 'A1']);
        $set->words()->attach($hidden->id, ['sequence' => 99]);
    }

    private function signup(): string
    {
        return $this->postJson('/api/v1/auth/signup', ['email' => 'a@example.com', 'password' => 'password1', 'password_confirmation' => 'password1', 'nickname' => '영희', 'terms_agreed' => true, 'privacy_agreed' => true])
            ->assertCreated()->json('token');
    }

    /** Acceptance 1·6·7·8·11 — 가입 → 온보딩 → 첫 학습 완료, 평가 후 다음 복습일, 오답은 복습 큐, 재접속 후 이어하기 */
    public function test_signup_onboarding_first_study(): void
    {
        $this->postJson('/api/v1/auth/signup', ['email' => 'a@example.com', 'password' => 'password1', 'password_confirmation' => 'password1', 'nickname' => '영희'])
            ->assertJsonValidationErrors(['terms_agreed', 'privacy_agreed']);
        $token = $this->signup();
        $this->withToken($token)->postJson('/api/v1/me/onboarding', ['purpose' => 'daily', 'level' => 'beginner', 'daily_goal' => 10, 'definition_mode' => 'ko_en', 'pronunciation_mode' => 'both', 'notification_time' => '20:00'])
            ->assertOk()->assertJsonPath('course.id', $this->course->id)->assertJsonPath('today.state', 'not_started')->assertJsonPath('today.cta', '오늘 학습 시작')
            ->assertJsonPath('today.new_words', 10)->assertJsonPath('today.remaining_minutes', 5);

        $sid = $this->withToken($token)->postJson('/api/v1/study/sessions')->assertCreated()->json('session.id');
        $seen = [];
        for ($i = 0; $i < 3; $i++) {
            $card = $this->withToken($token)->getJson("/api/v1/study/sessions/{$sid}/next")->assertOk()->json('card');
            $this->assertNotSame('secret', $card['front']['word']);
            $this->assertArrayHasKey('meaning_ko', $card['back']);      // 영한+영영
            $this->assertArrayHasKey('definition_en', $card['back']);
            // 기본은 휴대폰 음성 — 파일 주소를 보내지 않는다
            $this->assertNull($card['front']['audio_us']);
            $this->assertSame('device', $card['audio_source']);
            $seen[] = $card['id'];
            $this->withToken($token)->postJson("/api/v1/study/sessions/{$sid}/review", ['word_id' => $card['id'], 'rating' => $i === 0 ? 'again' : 'good'])->assertOk();
        }
        // 평가 후 다음 복습일 저장(6) — GOOD 1일
        $state = UserWordState::where('word_id', $seen[1])->first();
        $this->assertSame('review', $state->status);
        $this->assertEqualsWithDelta(now()->addDay()->timestamp, $state->next_review_at->timestamp, 5);
        // 오답(AGAIN)은 1분 뒤 복습 큐(7)
        $this->assertSame('learning', UserWordState::where('word_id', $seen[0])->value('status'));
        $this->withToken($token)->getJson('/api/v1/review/due')->assertJsonPath('count', 1)->assertJsonPath('words.0.id', $seen[0]);

        // 재접속 후 이어하기(8) — 같은 세션, 다음 카드는 안 한 단어
        $this->withToken($token)->getJson('/api/v1/study/today')->assertJsonPath('state', 'in_progress')->assertJsonPath('cta', '이어하기')->assertJsonPath('done', 3);
        $this->assertSame($sid, $this->withToken($token)->postJson('/api/v1/study/sessions')->json('session.id'));
        $next = $this->withToken($token)->getJson("/api/v1/study/sessions/{$sid}/next")->json('card.id');
        $this->assertNotContains($next, $seen);

        // 나머지 다 하고 완료
        while ($card = $this->withToken($token)->getJson("/api/v1/study/sessions/{$sid}/next")->json('card')) {
            $this->withToken($token)->postJson("/api/v1/study/sessions/{$sid}/review", ['word_id' => $card['id'], 'rating' => 'easy'])->assertOk();
        }
        $this->withToken($token)->postJson("/api/v1/study/sessions/{$sid}/complete")->assertOk()->assertJsonPath('result.learned', 10)->assertJsonPath('result.streak_days', 1);
        $this->withToken($token)->getJson('/api/v1/study/today')->assertJsonPath('state', 'completed')->assertJsonPath('cta', '오늘 학습 완료');

        // 고객이 "녹음 파일 우선"으로 바꾸면 파일 주소가 나간다(없는 단어는 앱이 휴대폰 음성으로)
        Setting::write(['audio_source' => 'file_first']);
        $card = collect($this->withToken($token)->getJson('/api/v1/lock/cards')->json('cards'))->first();
        $this->assertStringContainsString('-us.mp3', $card['front']['audio_us']);
        $this->assertSame('file_first', $card['audio_source']);
    }

    /** Acceptance 2·3·4 — 관리자 기본값 적용, 변경 허용 시 개인 설정 우선, 금지 시 관리자 설정 강제 */
    public function test_definition_and_pronunciation_policy(): void
    {
        Setting::write(['default_definition_mode' => 'en', 'default_pronunciation_mode' => 'uk']);
        $token = $this->signup();
        $this->withToken($token)->getJson('/api/v1/me/preferences')->assertJsonPath('preferences.definition_mode', 'en')->assertJsonPath('preferences.pronunciation_mode', 'uk');

        $this->withToken($token)->putJson('/api/v1/me/preferences', ['definition_mode' => 'ko'])->assertOk()->assertJsonPath('preferences.definition_mode', 'ko');

        Setting::write(['allow_user_definition_mode' => false]);
        $this->withToken($token)->getJson('/api/v1/me/preferences')->assertJsonPath('preferences.definition_mode', 'en')->assertJsonPath('preferences.can_change_definition_mode', false);
        $this->withToken($token)->putJson('/api/v1/me/preferences', ['definition_mode' => 'ko_en'])->assertForbidden();

        // 카드에도 강제 적용 — 영영이면 한국어 뜻 없음
        $this->withToken($token)->postJson('/api/v1/me/onboarding', ['purpose' => 'daily', 'level' => 'beginner'])->assertOk();
        $sid = $this->withToken($token)->postJson('/api/v1/study/sessions')->json('session.id');
        $card = $this->withToken($token)->getJson("/api/v1/study/sessions/{$sid}/next")->json('card');
        $this->assertArrayNotHasKey('meaning_ko', $card['back']);
        $this->assertArrayHasKey('definition_en', $card['back']);
        $this->assertNull($card['front']['audio_us']); // 영국 발음 정책
    }

    /** 10장 퀴즈 3종 — 학습한 단어만, 오답은 RELEARNING, 스펠링은 대소문자·공백 무시 */
    public function test_quiz_three_types(): void
    {
        $token = $this->signup();
        $this->withToken($token)->postJson('/api/v1/quiz/sessions', ['type' => 'choice'])->assertStatus(422); // 학습한 단어 없음
        $this->withToken($token)->postJson('/api/v1/me/onboarding', ['purpose' => 'daily', 'level' => 'beginner'])->assertOk();
        $sid = $this->withToken($token)->postJson('/api/v1/study/sessions')->json('session.id');
        for ($i = 0; $i < 4; $i++) {
            $card = $this->withToken($token)->getJson("/api/v1/study/sessions/{$sid}/next")->json('card');
            $this->withToken($token)->postJson("/api/v1/study/sessions/{$sid}/review", ['word_id' => $card['id'], 'rating' => 'good']);
        }

        $q = $this->withToken($token)->postJson('/api/v1/quiz/sessions', ['type' => 'spelling'])->assertCreated()->json('session.id');
        $question = $this->withToken($token)->getJson("/api/v1/quiz/sessions/{$q}/next")->json('question');
        $word = Word::find($question['word_id']);
        $this->withToken($token)->postJson("/api/v1/quiz/sessions/{$q}/answer", ['word_id' => $word->id, 'answer' => '  '.strtoupper($word->word).' '])->assertJsonPath('correct', true);

        $c = $this->withToken($token)->postJson('/api/v1/quiz/sessions', ['type' => 'choice'])->json('session.id');
        $question = $this->withToken($token)->getJson("/api/v1/quiz/sessions/{$c}/next")->assertJsonCount(4, 'question.options')->json('question');
        $wrong = collect($question['options'])->firstWhere(fn ($o) => $o['id'] !== $question['word_id'])['id'];
        $this->withToken($token)->postJson("/api/v1/quiz/sessions/{$c}/answer", ['word_id' => $question['word_id'], 'answer' => $wrong])->assertJsonPath('correct', false);
        $state = UserWordState::where('word_id', $question['word_id'])->first();
        $this->assertSame('relearning', $state->status);
        $this->assertSame(1, $state->wrong_count);

        $b = $this->withToken($token)->postJson('/api/v1/quiz/sessions', ['type' => 'blank'])->json('session.id');
        $this->assertStringContainsString('______', $this->withToken($token)->getJson("/api/v1/quiz/sessions/{$b}/next")->json('question.prompt'));

        $this->withToken($token)->getJson('/api/v1/stats/today')->assertOk()->assertJsonStructure(['learned', 'reviewed', 'accuracy', 'study_seconds']);
        $this->withToken($token)->getJson('/api/v1/stats/week')->assertOk()->assertJsonCount(7, 'days');
        $this->withToken($token)->getJson('/api/v1/stats/weak-words')->assertOk()->assertJsonPath('words.0.id', $question['word_id']);
    }

    /** 잠금화면 — 카드 묶음(게시 단어만) · 알아요/몰라요 → 복습 일정. 때가 안 된 단어의 "알아요"는 간격을 부풀리지 않음 */
    public function test_lock_screen_cards_and_answers(): void
    {
        $token = $this->signup();
        $this->withToken($token)->postJson('/api/v1/me/onboarding', ['purpose' => 'daily', 'level' => 'beginner'])->assertOk();
        $cards = $this->withToken($token)->getJson('/api/v1/lock/cards?limit=20')->assertOk()->json('cards');
        $this->assertCount(12, $cards);
        $this->assertNotContains('secret', array_column(array_column($cards, 'front'), 'word'));
        [$a, $b] = [$cards[0]['id'], $cards[1]['id']];

        $this->withToken($token)->postJson('/api/v1/lock/answers', ['answers' => [
            ['word_id' => $a, 'known' => true, 'answered_at' => now()->subMinutes(5)->toIso8601String()],
            ['word_id' => $b, 'known' => false],
            ['word_id' => $a, 'known' => true], // 이미 1일 뒤로 잡힌 단어 — 간격 그대로
        ]])->assertOk()->assertJsonPath('saved', 3);
        $sa = UserWordState::where('word_id', $a)->first();
        $this->assertSame('review', $sa->status);
        $this->assertSame(1, $sa->review_count);
        $this->assertSame(2, $sa->correct_count);
        $this->assertSame('learning', UserWordState::where('word_id', $b)->value('status'));

        $this->withToken($token)->putJson('/api/v1/me/preferences', ['lock_screen_enabled' => true])->assertJsonPath('preferences.lock_screen_enabled', true);
        // 복습 탭 세션 · 약점 단어 다시 학습
        $this->withToken($token)->postJson('/api/v1/study/sessions', ['mode' => 'review'])->assertCreated()->assertJsonPath('session.total', 1);
        $this->withToken($token)->postJson('/api/v1/study/sessions', ['mode' => 'words', 'word_ids' => [$a, $b]])->assertCreated()->assertJsonPath('session.total', 2);
    }

    /** Acceptance 13 — 회원 정지 시 로그인·학습 접근 차단 */
    public function test_suspended_member_blocked(): void
    {
        $token = $this->signup();
        User::where('email', 'a@example.com')->update(['status' => 'suspended']);
        $this->withToken($token)->getJson('/api/v1/study/today')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'password1'])->assertForbidden();
    }
}
