<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Example;
use App\Models\StudySet;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBackofficeTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $extra = []): User
    {
        return User::create(['name' => $role, 'email' => $role.uniqid().'@example.com', 'password' => 'password1', 'role' => $role] + $extra + ['status' => 'active']);
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    public function test_cookie_login_flow_like_church(): void
    {
        $member = $this->user('member');
        $this->postJson('/api/admin/auth/login', ['email' => $member->email, 'password' => 'password1'])->assertForbidden();

        $admin = $this->user('superadmin');
        $this->postJson('/api/admin/auth/login', ['email' => $admin->email, 'password' => 'wrong'])->assertUnauthorized();
        $res = $this->postJson('/api/admin/auth/login', ['email' => $admin->email, 'password' => 'password1'])->assertOk()->assertCookie('admin_token')
            ->assertJsonPath('user.permissions.admins', 'write');
        $token = $res->getCookie('admin_token', false)->getValue();

        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->getJson('/api/admin/auth/me')->assertJsonPath('user.email', $admin->email);
        $this->app['auth']->forgetGuards();
        $this->unencryptedCookies = [];
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->withHeaders(['Origin' => 'https://evil.example'])
            ->postJson('/api/admin/courses', ['language' => 'en', 'name' => 'x', 'status' => 'draft'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->withHeaders(['Origin' => rtrim(url('/'), '/')])
            ->postJson('/api/admin/courses', ['language' => 'en', 'name' => 'x', 'status' => 'draft'])->assertCreated();

        // 정지된 관리자는 로그인 불가
        $suspended = $this->user('content_admin', ['status' => 'suspended']);
        $this->postJson('/api/admin/auth/login', ['email' => $suspended->email, 'password' => 'password1'])->assertForbidden();
    }

    public function test_rbac_like_design_deck(): void
    {
        // 콘텐츠 관리자: 콘텐츠 O, 회원 X
        $this->as($this->user('content_admin'));
        $this->getJson('/api/admin/terms')->assertOk();
        $this->postJson('/api/admin/courses', ['language' => 'en', 'name' => 'c', 'status' => 'draft'])->assertCreated();
        $this->getJson('/api/admin/members')->assertForbidden();
        $this->getJson('/api/admin/stats')->assertOk();
        $this->getJson('/api/admin/admins')->assertForbidden();

        // 회원 관리자: 회원 O, 콘텐츠 X
        $this->as($this->user('member_admin'));
        $this->getJson('/api/admin/members')->assertOk();
        $this->getJson('/api/admin/terms')->assertForbidden();

        // 조회 전용: 보기만
        $this->as($this->user('viewer'));
        $this->getJson('/api/admin/terms')->assertOk();
        $this->getJson('/api/admin/members')->assertOk();
        $this->postJson('/api/admin/courses', ['language' => 'en', 'name' => 'c', 'status' => 'draft'])->assertForbidden();

        $this->as($this->user('member'))->getJson('/api/admin/dashboard')->assertForbidden();
    }

    public function test_term_with_design_fields_status_and_audit(): void
    {
        Storage::fake('public');
        $this->as($this->user('superadmin'));

        $res = $this->post('/api/admin/terms', [
            'language' => 'en', 'text' => 'abandon', 'reading' => '/əˈbæn.dən/', 'part_of_speech' => 'verb', 'level' => 'A2', 'category' => '생활',
            'definition' => 'to leave something completely', 'status' => 'draft',
            'meanings' => ['버리다', '', '포기하다'],
            'examples' => [['text' => 'He had to abandon the car.', 'translation' => '그는 차를 버려야 했다.']],
            'audio' => UploadedFile::fake()->create('a.mp3', 10, 'audio/mpeg'), 'audio_accent' => 'uk',
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('term.meanings', ['버리다', '포기하다'])
            ->assertJsonPath('term.definition', 'to leave something completely')
            ->assertJsonPath('term.status', 'draft')
            ->assertJsonPath('term.audios.0.accent', 'uk');
        $id = $res->json('term.id');

        $this->postJson('/api/admin/terms/bulk-status', ['ids' => [$id], 'status' => 'published'])->assertOk();
        $this->getJson('/api/admin/terms?status=published')->assertJsonPath('meta.total', 1)->assertJsonPath('status_counts.published', 1);
        $this->assertTrue(AuditLog::where('action', 'term.bulk_status')->exists());
        $this->getJson('/api/admin/audit-logs')->assertOk()->assertJsonPath('data.0.action', 'term.bulk_status');
    }

    public function test_course_set_and_csv_import(): void
    {
        $this->as($this->user('superadmin'));
        $course = $this->postJson('/api/admin/courses', ['language' => 'en', 'name' => '왕초보 생활영어', 'status' => 'published'])->json('course.id');
        $setId = $this->postJson('/api/admin/study-sets', ['course_id' => $course, 'language' => 'en', 'name' => '1주차 · 기본 인사', 'status' => 'draft'])->json('study_set.id');

        $csv = "\xEF\xBB\xBFlanguage,text,reading,part_of_speech,level,category,meanings,definition,example,example_translation\n"
            ."en,hello,,interjection,A1,기초,안녕,used as a greeting,Hello there.,안녕하세요.\n"
            ."en,thanks,,noun,A1,기초,고마움;감사,,,\n"
            ."xx,bad,,,,,뜻,,,\n";
        $this->post('/api/admin/terms/import', ['file' => UploadedFile::fake()->createWithContent('w.csv', $csv), 'study_set_id' => $setId], ['Accept' => 'application/json'])
            ->assertJsonPath('result.created', 2)->assertJsonPath('result.skipped', 1);
        $this->assertSame('review', Term::where('text', 'hello')->value('status'));
        $this->assertSame('used as a greeting', Term::where('text', 'hello')->value('definition'));
        $this->assertSame(2, StudySet::find($setId)->terms()->count());
        $this->getJson("/api/admin/courses/{$course}")->assertJsonPath('study_sets.0.terms_count', 2);

        $thanks = Term::where('text', 'thanks')->first();
        $this->deleteJson("/api/admin/study-sets/{$setId}/terms/{$thanks->id}")->assertOk();
        $this->getJson("/api/admin/study-sets/{$setId}?q=than")->assertJsonCount(1, 'terms')->assertJsonPath('candidates.0.text', 'thanks');
    }

    public function test_example_review(): void
    {
        $admin = $this->user('content_admin');
        $this->as($admin);
        $term = Term::create(['language' => 'en', 'text' => 'run']);
        $ex = Example::create(['term_id' => $term->id, 'text' => 'I run.', 'source' => 'ai_draft']);
        $this->postJson("/api/admin/examples/{$ex->id}/approve")->assertOk();
        $this->assertSame($admin->id, $ex->fresh()->reviewed_by);
    }

    public function test_member_signup_only_terms_email_password_nickname_and_admin_suspend(): void
    {
        $this->postJson('/api/v1/auth/register', ['email' => 'a@example.com', 'password' => 'password1', 'nickname' => '영희'])
            ->assertJsonValidationErrors('terms_agreed');
        $token = $this->postJson('/api/v1/auth/register', ['email' => 'a@example.com', 'password' => 'password1', 'nickname' => '영희', 'terms_agreed' => true])
            ->assertCreated()->assertJsonPath('user.nickname', '영희')->json('token');
        $member = User::where('email', 'a@example.com')->first();
        $this->assertSame('member', $member->role);
        $this->assertNotNull($member->terms_version);

        // 학습 기록 → 통계
        $term = Term::create(['language' => 'en', 'text' => 'abandon', 'status' => 'published']);
        $ex = Example::create(['term_id' => $term->id, 'text' => 'He had to abandon the car.']);
        $this->withToken($token)->postJson('/api/v1/study-logs', ['events' => [
            ['event' => 'term_viewed', 'term_id' => $term->id],
            ['event' => 'term_viewed', 'term_id' => $term->id],
            ['event' => 'example_viewed', 'example_id' => $ex->id],
        ]])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->as($this->user('member_admin'));
        $this->getJson('/api/admin/members')->assertJsonPath('data.0.nickname', '영희')->assertJsonPath('data.0.activity', 3);
        $this->getJson("/api/admin/members/{$member->id}")->assertJsonPath('learning.terms_viewed', 1);
        $this->putJson("/api/admin/members/{$member->id}/status", ['status' => 'suspended', 'reason' => '부정 사용'])->assertOk();
        $this->assertSame(0, $member->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'password1'])->assertForbidden();

        $stats = $this->getJson('/api/admin/stats?days=7')->assertOk();
        $stats->assertJsonPath('top_terms.0.text', 'abandon')->assertJsonPath('top_terms.0.views', 2)
            ->assertJsonPath('top_examples.0.term', 'abandon')
            ->assertJsonPath('top_members.0.nickname', '영희');
    }

    public function test_gpt_mcp_creates_review_drafts_only(): void
    {
        config(['studycard.mcp_keys' => ['secret-key']]);
        $rpc = fn ($method, $params = [], $id = 1) => $this->postJson('/api/mcp/secret-key', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]);

        $this->postJson('/api/mcp/wrong', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertNotFound();
        $rpc('initialize', ['protocolVersion' => '2025-06-18'])->assertJsonPath('result.serverInfo.name', 'studycard');
        $this->postJson('/api/mcp/secret-key', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->assertContains('create_term_draft', collect($rpc('tools/list')->json('result.tools'))->pluck('name'));

        $res = $rpc('tools/call', ['name' => 'create_term_draft', 'arguments' => [
            'text' => 'abandon', 'part_of_speech' => 'verb', 'level' => 'A2', 'meanings' => ['버리다'],
            'definition' => 'to leave something completely', 'examples' => [['text' => 'He had to abandon the car.', 'translation' => '그는 차를 버려야 했다.']],
        ]])->assertOk();
        $this->assertStringContainsString('"status": "review"', $res->json('result.content.0.text'));
        $term = Term::where('text', 'abandon')->first();
        $this->assertSame('review', $term->status);
        $this->assertSame('ai_draft', $term->examples()->first()->source);
        $this->assertSame('GPT(MCP)', AuditLog::latest('id')->value('actor'));

        $rpc('tools/call', ['name' => 'create_term_draft', 'arguments' => ['text' => 'abandon', 'part_of_speech' => 'verb', 'meanings' => ['x']]])
            ->assertJsonPath('error.code', -32602);
        $this->assertStringContainsString('abandon', $rpc('tools/call', ['name' => 'search_terms', 'arguments' => ['q' => '버리']])->json('result.content.0.text'));
        $this->assertStringContainsString('abandon', $rpc('tools/call', ['name' => 'list_review_queue'])->json('result.content.0.text'));
        $rpc('tools/call', ['name' => 'get_stats', 'arguments' => ['days' => 7]])->assertOk();
        $rpc('nope')->assertJsonPath('error.code', -32601);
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
        $this->getJson('/api/admin/dashboard')->assertOk()->assertJsonStructure(['members', 'new_today', 'dau', 'review_queue', 'warnings', 'recent_activity']);
    }
}
