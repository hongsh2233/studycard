<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\Example;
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


    private function user(string $role, array $menus = []): User
    {
        return User::create(['name' => $role, 'email' => $role.uniqid().'@example.com', 'password' => 'password1', 'role' => $role, 'allowed_menus' => $menus]);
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
        $res = $this->postJson('/api/admin/auth/login', ['email' => $admin->email, 'password' => 'wrong'])->assertUnauthorized();
        $res = $this->postJson('/api/admin/auth/login', ['email' => $admin->email, 'password' => 'password1'])->assertOk()->assertCookie('admin_token');
        $token = $res->getCookie('admin_token', false)->getValue();

        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->getJson('/api/admin/auth/me')->assertJsonPath('user.email', $admin->email);
        $this->app['auth']->forgetGuards();
        $this->unencryptedCookies = [];
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();

        // 쿠키 인증으로 쓰기 요청은 같은 출처만
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->withHeaders(['Origin' => 'https://evil.example'])
            ->postJson('/api/admin/decks', ['language' => 'en', 'name' => 'x', 'kind' => 'grade'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie('admin_token', $token)->withHeaders(['Origin' => rtrim(url('/'), '/')])
            ->postJson('/api/admin/decks', ['language' => 'en', 'name' => 'x', 'kind' => 'grade'])->assertCreated();
    }

    public function test_menu_permissions_like_church_admin(): void
    {
        $this->as($this->user('admin', ['decks']));
        $this->getJson('/api/admin/terms')->assertForbidden();
        $this->getJson('/api/admin/decks')->assertOk();
        $this->getJson('/api/admin/admins')->assertForbidden();
        $this->as($this->user('superadmin'))->getJson('/api/admin/admins')->assertOk();
        $this->as($this->user('member'))->getJson('/api/admin/dashboard')->assertForbidden();
    }

    public function test_term_create_with_meanings_examples_and_media(): void
    {
        Storage::fake('public');
        $this->as($this->user('superadmin'));

        $res = $this->post('/api/admin/terms', [
            'language' => 'en', 'text' => 'apple', 'reading' => '/ˈæp.əl/', 'part_of_speech' => 'noun', 'level' => '초3', 'is_active' => '1',
            'meanings' => ['사과', '', '사과나무'],
            'examples' => [['text' => 'I eat an apple.', 'translation' => '나는 사과를 먹는다.'], ['text' => '', 'translation' => '']],
            'mnemonic' => '애플 — 사과',
            'image' => UploadedFile::fake()->image('apple.png'), 'image_license' => '자체 제작',
            'audio' => UploadedFile::fake()->create('apple.mp3', 10, 'audio/mpeg'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('term.meanings', ['사과', '사과나무'])
            ->assertJsonPath('term.examples.0.review_status', 'draft')
            ->assertJsonCount(1, 'term.images')->assertJsonCount(1, 'term.audios');
        $id = $res->json('term.id');
        $exampleId = $res->json('term.examples.0.id');

        // 문장을 고치면 다시 검수 전으로
        Example::find($exampleId)->update(['review_status' => 'reviewed']);
        $this->putJson("/api/admin/terms/{$id}", ['language' => 'en', 'text' => 'apple', 'part_of_speech' => 'noun', 'meanings' => ['사과'],
            'examples' => [['id' => $exampleId, 'text' => 'I like apples.']]])->assertOk();
        $this->assertSame('draft', Example::find($exampleId)->review_status);

        $this->postJson('/api/admin/terms', ['language' => 'en', 'text' => 'apple', 'part_of_speech' => 'noun', 'meanings' => ['x']])
            ->assertJsonValidationErrors('text');
        $this->getJson('/api/admin/terms?q=사과')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.text', 'apple');
        $this->deleteJson("/api/admin/terms/{$id}")->assertOk();
        $this->assertSame(0, Term::count());
    }

    public function test_example_review(): void
    {
        $admin = $this->user('admin', ['examples']);
        $this->as($admin);
        $term = Term::create(['language' => 'en', 'text' => 'run']);
        $ex = Example::create(['term_id' => $term->id, 'text' => 'I run.', 'source' => 'ai_draft']);

        $this->getJson('/api/admin/examples')->assertJsonPath('data.0.term.text', 'run');
        $this->postJson("/api/admin/examples/{$ex->id}/approve")->assertOk();
        $this->assertSame('reviewed', $ex->fresh()->review_status);
        $this->assertSame($admin->id, $ex->fresh()->reviewed_by);
    }

    public function test_csv_import_and_deck(): void
    {
        $this->as($this->user('superadmin'));
        $deck = Deck::create(['language' => 'en', 'name' => '초3 필수', 'kind' => 'grade']);
        $csv = "\xEF\xBB\xBFlanguage,text,reading,part_of_speech,level,meanings,example,example_translation\n"
            ."en,apple,/ˈæp.əl/,noun,초3,사과,I eat an apple.,나는 사과를 먹는다.\n"
            ."en,run,,verb,초3,달리다;운영하다,,\n"
            ."xx,bad,,,,뜻,,\n";

        $this->post('/api/admin/terms/import', ['file' => UploadedFile::fake()->createWithContent('w.csv', $csv), 'deck_id' => $deck->id], ['Accept' => 'application/json'])
            ->assertJsonPath('result.created', 2)->assertJsonPath('result.skipped', 1);
        $this->assertSame(['달리다', '운영하다'], Term::where('text', 'run')->first()->senses->pluck('meaning')->all());
        $this->assertSame(2, $deck->terms()->count());

        $this->post('/api/admin/terms/import', ['file' => UploadedFile::fake()->createWithContent('w.csv', $csv)], ['Accept' => 'application/json'])
            ->assertJsonPath('result.updated', 2)->assertJsonPath('result.created', 0);

        $run = Term::where('text', 'run')->first();
        $this->getJson("/api/admin/decks/{$deck->id}?q=a")->assertJsonCount(2, 'terms');
        $this->deleteJson("/api/admin/decks/{$deck->id}/terms/{$run->id}")->assertOk();
        $this->getJson("/api/admin/decks/{$deck->id}?q=ru")->assertJsonCount(1, 'terms')->assertJsonPath('candidates.0.text', 'run');
        $this->postJson("/api/admin/decks/{$deck->id}/terms", ['term_id' => $run->id])->assertOk();
        $this->assertSame(2, $deck->terms()->count());
    }

    public function test_admin_accounts_and_password(): void
    {
        $super = $this->user('superadmin');
        $this->as($super);
        $this->postJson('/api/admin/admins', ['name' => '검수자', 'email' => 'r@example.com', 'password' => 'password1', 'role' => 'admin', 'allowed_menus' => ['examples']])
            ->assertCreated();
        $r = User::where('email', 'r@example.com')->first();
        $this->assertTrue($r->canAccessMenu('examples'));
        $this->assertFalse($r->canAccessMenu('terms'));

        $this->putJson("/api/admin/admins/{$super->id}", ['name' => 's', 'email' => $super->email, 'role' => 'admin'])->assertOk();
        $this->assertSame('superadmin', $super->fresh()->role);
        $this->deleteJson("/api/admin/admins/{$super->id}")->assertStatus(422);

        $this->putJson('/api/admin/auth/password', ['current_password' => 'password1', 'password' => 'newpass12', 'password_confirmation' => 'newpass12'])->assertOk();
        $this->getJson('/api/admin/dashboard')->assertOk()->assertJsonPath('decks', 0);
    }
}
