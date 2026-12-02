<?php

namespace Tests\Feature;

use App\Models\AiJobItem;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\PushMessage;
use App\Models\Setting;
use App\Models\StudySet;
use App\Models\User;
use App\Models\Word;
use App\Services\Ai\GenerationException;
use App\Services\Ai\WordGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBackofficeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role, array $extra = []): User
    {
        return User::create(['name' => $role, 'email' => $role.uniqid().'@example.com', 'password' => 'password1', 'role' => $role] + $extra + ['status' => 'active']);
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    private function fullWord(array $extra = []): array
    {
        return array_merge([
            'word' => 'abandon', 'part_of_speech' => 'verb', 'meaning_ko' => '버리다 · 포기하다', 'definition_en' => 'to leave something completely',
            'example_en' => 'He had to abandon the car.', 'example_ko' => '그는 차를 버려야 했다.', 'level' => 'A2',
            'category_id' => Category::firstOrCreate(['name' => '생활'])->id,
        ], $extra);
    }

    private function fakeAi(array|\Throwable $result): void
    {
        $this->app->instance(WordGenerator::class, new class($result) implements WordGenerator
        {
            public int $calls = 0;

            public function __construct(private array|\Throwable $result) {}

            public function generate(string $word, ?string $partOfSpeech = null): array
            {
                $this->calls++;
                if ($this->result instanceof \Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        });
    }

    private const AI = ['part_of_speech' => 'verb', 'meaning_ko' => '받아들이다', 'definition_en' => 'to agree to take something', 'example_en' => 'She accepted the gift.',
        'example_ko' => '그녀는 선물을 받았다.', 'level' => 'A1', 'synonyms' => ['take'], 'antonyms' => ['refuse'], 'image_prompt' => 'a woman receiving a gift'];

    public function test_cookie_login_flow_like_church(): void
    {
        $member = $this->user('member');
        $this->postJson('/api/admin/auth/login', ['email' => $member->email, 'password' => 'password1'])->assertForbidden();

        $admin = $this->user('superadmin');
        $this->postJson('/api/admin/auth/login', ['email' => $admin->email, 'password' => 'wrong'])->assertUnauthorized();
        $res = $this->postJson('/api/admin/auth/login', ['email' => $admin->email, 'password' => 'password1'])->assertOk()->assertCookie('admin_token')
            ->assertJsonPath('user.permissions.admins', 'write')->assertJsonPath('user.permissions.publish', true);
        $token = $res->getCookie('admin_token', false)->getValue();

        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->getJson('/api/admin/auth/me')->assertJsonPath('user.email', $admin->email);
        $this->app['auth']->forgetGuards();
        $this->unencryptedCookies = [];
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->withHeaders(['Origin' => 'https://evil.example'])
            ->postJson('/api/admin/categories', ['name' => 'x'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->withHeaders(['Origin' => rtrim(url('/'), '/')])
            ->postJson('/api/admin/categories', ['name' => 'x'])->assertCreated();
    }

    /** 설계서 15장 권한 표 */
    public function test_rbac_table(): void
    {
        $this->as($this->user('content_admin'));
        $this->getJson('/api/admin/words')->assertOk();
        $this->postJson('/api/admin/categories', ['name' => '여행'])->assertCreated();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/settings')->assertOk();
        $this->putJson('/api/admin/settings', Setting::DEFAULTS)->assertForbidden();
        $this->getJson('/api/admin/audit-logs')->assertOk();
        $this->getJson('/api/admin/admins')->assertForbidden();

        $this->as($this->user('member_admin'));
        $this->getJson('/api/admin/users')->assertOk();
        $this->getJson('/api/admin/words')->assertForbidden();

        $this->as($this->user('viewer'));
        $this->getJson('/api/admin/words')->assertOk();
        $this->getJson('/api/admin/users')->assertOk();
        $this->postJson('/api/admin/categories', ['name' => 'c'])->assertForbidden();

        $this->as($this->user('member'))->getJson('/api/admin/dashboard')->assertForbidden();
    }

    /** 18.1 개별 등록 — 임시저장 · 검수요청 · 게시(권한) / 미국·영국 발음 따로 / 감사로그(Acceptance 12) */
    public function test_word_buttons_required_fields_and_audit(): void
    {
        Storage::fake('public');
        $this->as($this->user('superadmin'));

        $id = $this->post('/api/admin/words', ['word' => 'abandon', 'action' => 'draft'], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('word.status', 'draft')->json('word.id');
        // 필수 칸이 비면 검수요청 불가
        $this->put("/api/admin/words/{$id}", ['word' => 'abandon', 'action' => 'review'], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post("/api/admin/words/{$id}", $this->fullWord([
            '_method' => 'PUT', 'action' => 'review',
            'audio_us' => UploadedFile::fake()->create('us.mp3', 10, 'audio/mpeg'),
            'audio_uk' => UploadedFile::fake()->create('uk.mp3', 10, 'audio/mpeg'),
        ]), ['Accept' => 'application/json'])->assertOk()->assertJsonPath('word.status', 'review')
            ->assertJsonPath('word.meaning_ko', '버리다 · 포기하다');
        $word = Word::find($id);
        $this->assertNotNull($word->pronunciation_us_path);
        $this->assertNotNull($word->pronunciation_uk_path);
        $this->assertTrue(AuditLog::where('action', 'word.updated')->where('target_id', $id)->exists());

        // 콘텐츠 관리자 게시 권한은 서비스 설정에 따라
        Setting::write(['content_admin_can_publish' => false]);
        $this->as($this->user('content_admin'));
        $this->postJson('/api/admin/words/bulk-status', ['ids' => [$id], 'status' => 'published'])->assertForbidden();
        Setting::write(['content_admin_can_publish' => true]);
        $this->postJson('/api/admin/words/bulk-status', ['ids' => [$id], 'status' => 'published'])->assertOk();
        $this->assertSame('published', $word->fresh()->status);
        $this->getJson('/api/admin/words?status=published')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.has_us', true);
    }

    /** 19장 검수 — 승인 · 수정 후 승인 · 반려 · 재생성. AI 결과 자동 게시 금지 */
    public function test_ai_single_generation_goes_to_review_then_approve(): void
    {
        $this->fakeAi(self::AI);
        $this->as($this->user('superadmin'));
        $cat = Category::create(['name' => '기초']);

        $id = $this->postJson('/api/admin/words/ai-generate', ['word' => 'accept'])->assertCreated()
            ->assertJsonPath('word.status', 'review')->assertJsonPath('word.ai_draft.meaning_ko', '받아들이다')->json('word.id');
        $this->assertNull(Word::find($id)->meaning_ko); // 원본(왼쪽)은 입력값 그대로
        $this->getJson('/api/admin/review')->assertJsonPath('data.0.word', 'accept');

        // 카테고리 없으면 승인 불가(17장 필수)
        $this->postJson("/api/admin/words/{$id}/review")->assertStatus(422);
        // 수정 후 승인
        $this->postJson("/api/admin/words/{$id}/review", ['values' => array_merge(self::AI, ['category_id' => $cat->id, 'meaning_ko' => '수락하다'])])
            ->assertOk()->assertJsonPath('word.status', 'published')->assertJsonPath('word.meaning_ko', '수락하다');
        $this->assertTrue(AuditLog::where('action', 'word.approved_edited')->exists());

        // 반려 · 재생성
        $id2 = $this->postJson('/api/admin/words/ai-generate', ['word' => 'agree'])->json('word.id');
        $this->postJson("/api/admin/words/{$id2}/reject", ['reason' => '예문이 어색함'])->assertOk();
        $this->assertSame('draft', Word::find($id2)->status);
        $this->postJson("/api/admin/words/{$id2}/regenerate")->assertOk()->assertJsonPath('word.status', 'review');
    }

    /** 18.4 AI 대량 생성 — job queue, 실패 건만 재시도(Acceptance 10) */
    public function test_ai_batch_failures_retry(): void
    {
        $this->as($this->user('superadmin'));
        $this->fakeAi(new GenerationException('AI 응답 시간 초과'));
        Setting::write(['ai_retry_count' => 1]);
        $jobId = $this->postJson('/api/admin/words/ai-generate-batch', ['words' => "apple\nbanana, apple"])->assertCreated()->json('job.id');
        $this->assertSame(2, AiJobItem::where('ai_job_id', $jobId)->count()); // 중복 제거
        $this->assertSame(2, AiJobItem::where('status', 'failed')->count());
        $this->assertSame(2, AiJobItem::first()->attempts); // 1 + 재시도 1
        $this->getJson('/api/admin/dashboard')->assertJsonFragment(['text' => 'AI 생성 실패 2건']);

        $this->fakeAi(self::AI);
        $this->postJson("/api/admin/words/ai-jobs/{$jobId}/retry")->assertOk();
        $this->assertSame(2, AiJobItem::where('status', 'review_required')->count());
        $this->assertSame(0, Word::where('status', 'published')->count());
    }

    /** 18.2 CSV — 템플릿 · 미리보기 · 오류 행 · 오류 행 수정 · 정상 행만 등록(Acceptance 9) */
    public function test_csv_preview_fix_commit(): void
    {
        $this->as($this->user('superadmin'));
        Category::create(['name' => '기초']);
        $this->get('/api/admin/words/import/template')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $set = StudySet::create(['title' => '1주차', 'status' => 'draft']);

        $head = "word,partOfSpeech,meaningKo,definitionEn,exampleEn,exampleKo,level,category\n";
        $rows = "hello,interjection,안녕,used as a greeting,Hello there.,안녕하세요.,A1,기초\n"
            ."thanks,noun,고마움,a word to show you are grateful,Thanks a lot.,정말 고마워.,Z9,기초\n"
            ."door,noun,문,,Open the door.,문을 열어.,A1,없는카테\n"
            ."hello,interjection,안녕,dup,Hi.,안녕.,A1,기초\n";
        for ($i = 0; $i < 996; $i++) {
            $rows .= "word{$i},noun,뜻{$i},def {$i},Example {$i}.,예문 {$i}.,A1,기초\n";
        }
        $import = $this->post('/api/admin/words/import', ['file' => UploadedFile::fake()->createWithContent('w.csv', "\xEF\xBB\xBF".$head.$rows), 'study_set_id' => $set->id], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('import.total_rows', 1000)->assertJsonPath('import.valid_rows', 997)->assertJsonPath('import.invalid_rows', 3)->json('import');
        $this->assertSame(0, Word::count()); // 미리보기 단계에선 아무것도 등록 안 함

        $bad = collect($import['rows'])->firstWhere('data.word', 'thanks');
        $this->assertStringContainsString('잘못된 레벨', implode(',', $bad['errors']));
        $this->putJson("/api/admin/words/imports/{$import['id']}/rows", ['rows' => [['line' => $bad['line'], 'data' => ['level' => 'A1']]]])
            ->assertJsonPath('import.valid_rows', 998);

        $this->postJson("/api/admin/words/imports/{$import['id']}/commit")->assertOk()->assertJsonPath('import.created_count', 998);
        $this->assertSame(998, Word::where('status', 'review')->count());
        $this->assertSame(998, $set->words()->count());

        // 인코딩 오류
        $this->post('/api/admin/words/import', ['file' => UploadedFile::fake()->createWithContent('e.csv', $head.mb_convert_encoding("a,noun,가,d,e.,예.,A1,기초\n", 'EUC-KR', 'UTF-8'))], ['Accept' => 'application/json'])
            ->assertJsonPath('import.status', 'failed');
    }

    public function test_categories_sets_courses_reorder(): void
    {
        Storage::fake('public');
        $this->as($this->user('superadmin'));
        $cat = $this->postJson('/api/admin/categories', ['name' => '생활'])->json('category.id');
        $course = $this->post('/api/admin/courses', ['title' => '왕초보 생활영어', 'level' => 'A1', 'status' => 'published', 'cover' => UploadedFile::fake()->image('c.png')], ['Accept' => 'application/json'])
            ->assertCreated()->json('course');
        $this->assertNotNull($course['cover_url']);
        $setA = $this->postJson('/api/admin/study-sets', ['course_id' => $course['id'], 'title' => '1주차', 'status' => 'published', 'category_id' => $cat])->json('study_set.id');
        $setB = $this->postJson('/api/admin/study-sets', ['course_id' => $course['id'], 'title' => '2주차', 'status' => 'published'])->json('study_set.id');
        $this->postJson("/api/admin/courses/{$course['id']}/reorder", ['ids' => [$setB, $setA]])->assertOk();
        $this->getJson("/api/admin/courses/{$course['id']}")->assertJsonPath('study_sets.0.title', '2주차');

        $w1 = Word::create($this->fullWord(['word' => 'one']));
        $w2 = Word::create($this->fullWord(['word' => 'two']));
        $this->postJson("/api/admin/study-sets/{$setA}/words", ['word_ids' => [$w1->id, $w2->id]])->assertOk();
        $this->postJson("/api/admin/study-sets/{$setA}/reorder", ['ids' => [$w2->id, $w1->id]])->assertOk();
        $this->getJson("/api/admin/study-sets/{$setA}")->assertJsonPath('words.0.word', 'two');
        $this->deleteJson("/api/admin/categories/{$cat}")->assertStatus(422); // 쓰는 단어 있음
    }

    /** 22장 서비스 설정 — SUPER만, 감사로그 */
    public function test_settings(): void
    {
        $this->as($this->user('superadmin'));
        $this->getJson('/api/admin/settings')->assertOk()->assertJsonPath('settings.default_definition_mode', 'ko');
        $payload = array_merge(Setting::DEFAULTS, ['default_definition_mode' => 'en', 'allow_user_definition_mode' => false]);
        $this->putJson('/api/admin/settings', $payload)->assertOk();
        $this->assertSame('en', Setting::read('default_definition_mode'));
        $this->assertTrue(AuditLog::where('action', 'settings.updated')->exists());
    }

    /** 14장 회원관리 — 목록 컬럼, 정지·해제·학습 초기화·재설정 안내·탈퇴·과정 배정 */
    public function test_member_actions(): void
    {
        Notification::fake();
        $member = $this->user('member', ['nickname' => '영희', 'level' => 'A1']);
        $this->as($this->user('member_admin'));
        $this->getJson('/api/admin/users?level=A1')->assertJsonPath('data.0.nickname', '영희')->assertJsonStructure(['data' => [['daily_goal', 'total_words', 'accuracy', 'level']]]);
        $this->getJson("/api/admin/users/{$member->id}")->assertOk()->assertJsonStructure(['member', 'learning' => ['total_words', 'total_reviews', 'accuracy', 'streak'], 'preference', 'recent']);

        $this->postJson("/api/admin/users/{$member->id}/password-reset")->assertOk();
        Notification::assertSentTo($member, \Illuminate\Auth\Notifications\ResetPassword::class);
        $this->postJson("/api/admin/users/{$member->id}/reset-study-data")->assertOk();
        $course = \App\Models\Course::create(['title' => 'c', 'status' => 'published']);
        $this->putJson("/api/admin/users/{$member->id}/course", ['course_id' => $course->id])->assertOk();
        $this->assertSame('admin', $member->fresh()->course_assigned_by);
        $this->patchJson("/api/admin/users/{$member->id}/status", ['status' => 'suspended', 'reason' => '부정 사용'])->assertOk();
        $this->assertTrue(AuditLog::where('action', 'member.status')->exists());
    }

    /** 21장 공지·푸시(예약) */
    public function test_notices_and_push(): void
    {
        $this->user('member', ['level' => 'A1']);
        $this->user('member', ['level' => 'B1']);
        $this->as($this->user('superadmin'));
        $this->postJson('/api/admin/notices', ['title' => '점검 안내', 'body' => '내일 점검', 'status' => 'published', 'is_popup' => true])->assertCreated();
        $this->getJson('/api/v1/notices')->assertJsonPath('data.0.is_popup', true);

        $this->postJson('/api/admin/push', ['title' => '오늘 학습', 'body' => '오늘 학습 3개만 남았어요.', 'target' => 'level', 'target_value' => 'A1'])
            ->assertCreated()->assertJsonPath('push.status', 'sent')->assertJsonPath('push.recipient_count', 1);
        $id = $this->postJson('/api/admin/push', ['title' => '예약', 'body' => 'x', 'target' => 'all', 'scheduled_at' => now()->addHour()->toDateTimeString()])->json('push.id');
        $this->assertSame('scheduled', PushMessage::find($id)->status);
        $this->travel(2)->hours();
        $this->artisan('push:dispatch')->assertSuccessful();
        $this->assertSame(2, PushMessage::find($id)->recipient_count);
    }

    public function test_dashboard_kpis_and_warnings(): void
    {
        $this->as($this->user('superadmin'));
        Word::create($this->fullWord(['status' => 'published']));
        Word::create(['word' => 'late', 'status' => 'review', 'review_requested_at' => now()->subDays(2)]);
        // 기본(휴대폰 음성)에서는 녹음 파일이 없어도 경고하지 않는다
        $this->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonStructure(['kpi' => ['members', 'new_today', 'dau', 'completion_rate', 'review_queue', 'error_content'], 'warnings', 'recent_activity'])
            ->assertJsonMissing(['text' => '발음 파일 누락 1건 (게시 단어 · 미국/영국)'])
            ->assertJsonFragment(['text' => '검수대기 24시간 초과 1건']);
        Setting::write(['audio_source' => 'file_first']);
        $this->getJson('/api/admin/dashboard')->assertJsonFragment(['text' => '발음 파일 누락 1건 (게시 단어 · 미국/영국)']);
        $this->getJson('/api/admin/stats?days=7')->assertOk()->assertJsonStructure(['kpi' => ['dau', 'wau', 'signup_to_first_study', 'daily_completion_rate', 'retention_7d', 'avg_session_seconds'], 'top_words', 'top_examples', 'wrong_words', 'level_churn', 'top_members']);
    }

    public function test_gpt_mcp_creates_review_drafts_only(): void
    {
        config(['studycard.mcp_keys' => ['secret-key']]);
        Category::create(['name' => '생활']);
        $rpc = fn ($method, $params = [], $id = 1) => $this->postJson('/api/mcp/secret-key', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]);

        $this->postJson('/api/mcp/wrong', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertNotFound();
        $rpc('initialize', ['protocolVersion' => '2025-06-18'])->assertJsonPath('result.serverInfo.name', 'studycard');
        $tools = collect($rpc('tools/list')->json('result.tools'))->keyBy('name');
        $this->assertContains('create_word_draft', $tools->keys());
        // ChatGPT가 조회를 쓰기로 오인하지 않게 — 등록만 쓰기, 나머지는 읽기 전용, 삭제 도구 없음
        $this->assertFalse($tools['create_word_draft']['annotations']['readOnlyHint']);
        $this->assertFalse($tools['create_word_draft']['annotations']['destructiveHint']);
        foreach (['search_words', 'get_word', 'list_categories', 'list_review_queue', 'get_stats'] as $n) {
            $this->assertTrue($tools[$n]['annotations']['readOnlyHint'], $n);
        }

        $args = ['word' => 'abandon', 'part_of_speech' => 'verb', 'meaning_ko' => '버리다', 'definition_en' => 'to leave something completely',
            'example_en' => 'He had to abandon the car.', 'example_ko' => '그는 차를 버려야 했다.', 'level' => 'A2', 'category' => '생활'];
        $rpc('tools/call', ['name' => 'create_word_draft', 'arguments' => $args])->assertOk();
        $word = Word::where('word', 'abandon')->first();
        $this->assertSame('review', $word->status);
        $this->assertSame('버리다', $word->ai_draft['meaning_ko']);
        $this->assertSame('GPT(MCP)', AuditLog::latest('id')->value('actor'));
        $rpc('tools/call', ['name' => 'create_word_draft', 'arguments' => $args])->assertJsonPath('error.code', -32602);
        $this->assertStringContainsString('생활', $rpc('tools/call', ['name' => 'list_categories'])->json('result.content.0.text'));
        $rpc('tools/call', ['name' => 'get_stats', 'arguments' => ['days' => 7]])->assertOk();
    }

    public function test_admin_accounts_roles(): void
    {
        $super = $this->user('superadmin');
        $this->as($super);
        $this->postJson('/api/admin/admins', ['name' => '검수자', 'email' => 'r@example.com', 'password' => 'password1', 'role' => 'content_admin'])->assertCreated();
        $this->assertTrue(User::where('email', 'r@example.com')->first()->canAdmin('content', 'write'));
        $this->putJson("/api/admin/admins/{$super->id}", ['name' => 's', 'email' => $super->email, 'role' => 'viewer'])->assertOk();
        $this->assertSame('superadmin', $super->fresh()->role);
        $this->deleteJson("/api/admin/admins/{$super->id}")->assertStatus(422);
    }

    public function test_mcp_key_managed_in_admin_screen(): void
    {
        config(['studycard.mcp_keys' => []]);
        $rpc = fn (string $key) => $this->postJson("/api/mcp/{$key}", ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

        // 최고관리자만
        $this->as($this->user('content_admin'))->getJson('/api/admin/mcp-key')->assertForbidden();

        $this->as($this->user('superadmin'));
        $this->getJson('/api/admin/mcp-key')->assertOk()->assertJson(['key' => null]);
        $key = $this->postJson('/api/admin/mcp-key')->assertOk()->json('key');
        $this->assertSame(40, strlen($key));
        $this->getJson('/api/admin/mcp-key')->assertJson(['key' => $key]);
        // 서비스 설정 값 목록에는 키가 나가지 않는다
        $this->assertArrayNotHasKey('mcp_key', $this->getJson('/api/admin/settings')->json('settings'));

        $this->assertCount(6, $rpc($key)->assertOk()->json('result.tools'));

        // 새 주소 → 예전 주소는 못 씀
        $new = $this->postJson('/api/admin/mcp-key')->json('key');
        $rpc($key)->assertNotFound();
        $rpc($new)->assertOk();

        // 끊기
        $this->deleteJson('/api/admin/mcp-key')->assertOk();
        $rpc($new)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'mcp.key_rotated']);
        // 연결 키도 암호화 저장
        $this->assertStringNotContainsString($new, (string) \Illuminate\Support\Facades\DB::table('settings')->value('value'));

        // 예전(암호화 전) 운영 DB의 'mcp_key' 행 → 이전 마이그레이션 후에도 같은 주소로 연결됨
        \Illuminate\Support\Facades\DB::table('settings')->insert(['key' => 'mcp_key', 'value' => json_encode('legacy-plain-key'), 'created_at' => now(), 'updated_at' => now()]);
        (require database_path('migrations/2026_11_24_000001_encrypt_mcp_key.php'))->up();
        Cache::flush();
        $this->assertDatabaseMissing('settings', ['key' => 'mcp_key']);
        $rpc('legacy-plain-key')->assertOk();
    }

    public function test_server_config_encrypted_in_admin_screen(): void
    {
        config(['services.openai.key' => null, 'mail.default' => 'log']);
        $this->as($this->user('content_admin'))->getJson('/api/admin/server-config')->assertForbidden();

        $super = $this->user('superadmin');
        $this->as($super);
        $this->getJson('/api/admin/server-config')->assertOk()->assertJsonPath('items.openai_api_key.value', null)->assertJsonPath('mail_active', false);
        $this->postJson('/api/admin/server-config/test-mail')->assertStatus(422);

        $secret = 'sk-test-1234567890abcdWXYZ';
        $this->putJson('/api/admin/server-config', [
            'openai_api_key' => $secret, 'mail_host' => 'smtp.example.com', 'mail_port' => '465',
            'mail_username' => 'noreply@example.com', 'mail_password' => 'mail-pass-9999', 'mail_from_address' => 'noreply@example.com',
            'reset_password_url' => 'https://example.com/reset', 'terms_version' => '2026-12-01',
        ])->assertOk()->assertJsonPath('items.openai_api_key.value', '••••WXYZ')->assertJsonPath('mail_active', true);

        // DB에는 암호문만, 감사로그에는 항목 이름만
        $raw = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'like', 'server.%')->pluck('value')->implode(' ');
        $this->assertStringNotContainsString($secret, $raw);
        $this->assertStringNotContainsString('mail-pass-9999', $raw);
        $this->assertStringNotContainsString('smtp.example.com', $raw);
        $log = AuditLog::where('action', 'server_config.updated')->first();
        $this->assertContains('openai_api_key', $log->after['changed']);
        $this->assertStringNotContainsString($secret, json_encode($log->after));
        // 응답에도 원래 키가 나가지 않는다
        $this->assertStringNotContainsString($secret, $this->getJson('/api/admin/server-config')->getContent());
        $this->assertTrue($this->getJson('/api/admin/settings')->json('ai_key_configured'));

        // 실제 사용처: AI 키 · 메일(465 → smtps) · 재설정 링크 · 약관 버전
        $this->assertSame($secret, \App\Support\ServerConfig::get('openai_api_key'));
        \App\Support\ServerConfig::applyMail();
        $this->assertSame(['smtp', 'smtp.example.com', 465, 'smtps'], [config('mail.default'), config('mail.mailers.smtp.host'), config('mail.mailers.smtp.port'), config('mail.mailers.smtp.scheme')]);
        $this->assertStringStartsWith('https://example.com/reset?token=', (new \Illuminate\Auth\Notifications\ResetPassword('tok'))->toMail($super)->actionUrl);
        $this->postJson('/api/v1/auth/signup', ['nickname' => '새회원', 'email' => 'new@example.com', 'password' => 'password1', 'password_confirmation' => 'password1', 'terms_agreed' => true, 'privacy_agreed' => true])->assertCreated();
        $this->assertSame('2026-12-01', User::where('email', 'new@example.com')->value('terms_version'));

        // 비밀값 빈칸 = 그대로, clear = 지움(→ .env 값으로 돌아감)
        $this->putJson('/api/admin/server-config', ['openai_api_key' => ''])->assertJsonPath('message', '바뀐 값이 없습니다.');
        $this->assertSame($secret, \App\Support\ServerConfig::get('openai_api_key'));
        config(['services.openai.key' => 'env-key']);
        $this->putJson('/api/admin/server-config', ['clear' => ['openai_api_key']])->assertOk()->assertJsonPath('items.openai_api_key.env', true);
        $this->assertSame('env-key', \App\Support\ServerConfig::get('openai_api_key'));

        // 잘못된 값
        $this->putJson('/api/admin/server-config', ['mail_port' => 'abc', 'reset_password_url' => 'not-url'])->assertStatus(422);
    }
}
