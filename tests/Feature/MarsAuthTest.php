<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

class MarsAuthTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PASSWORD = 'Mars-feature-test-only!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
    }

    public function test_guests_can_see_the_login_view_but_cannot_open_the_dashboard(): void
    {
        $this->get(route('login'))->assertOk()->assertViewIs('auth.login');
        $this->get(route('dashboard'))->assertRedirectToRoute('login');
    }

    public function test_authenticated_users_are_redirected_from_root_and_can_open_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/')->assertRedirectToRoute('dashboard');
        $this->get(route('login'))->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard'))->assertOk()->assertViewIs('dashboard');
    }

    public function test_login_validates_email_and_password(): void
    {
        $this->from(route('login'))->post(route('login.store'), ['email' => 'not-an-email'])
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_valid_login_rotates_the_session_and_redirects_to_the_intended_page(): void
    {
        $user = User::factory()->create(['password' => self::TEST_PASSWORD]);
        $this->withSession(['url.intended' => route('dashboard', ['from' => 'protected'])]);
        $originalSessionId = session()->getId();

        $this->post(route('login.store'), [
            'email' => strtoupper($user->email),
            'password' => self::TEST_PASSWORD,
        ])->assertRedirect(route('dashboard', ['from' => 'protected']));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($originalSessionId, session()->getId());
    }

    public function test_incorrect_credentials_do_not_log_in_or_flash_the_password(): void
    {
        $user = User::factory()->create(['password' => self::TEST_PASSWORD]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertRedirectToRoute('login')
            ->assertSessionHasErrors('email')
            ->assertSessionHasInput('email', $user->email)
            ->assertSessionMissing('_old_input.password');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed', 'subject_type' => 'session']);
        $failedLog = DB::table('audit_logs')->where('action', 'auth.login_failed')->first();
        $this->assertStringNotContainsString('incorrect-password', $failedLog->metadata);
    }

    public function test_login_is_throttled_after_five_failures_for_a_minute(): void
    {
        $user = User::factory()->create(['password' => self::TEST_PASSWORD]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))->post(route('login.store'), [
                'email' => $attempt % 2 === 0 ? $user->email : strtoupper($user->email),
                'password' => 'incorrect-password',
            ])->assertSessionHasErrors('email');
        }

        $credentials = ['email' => $user->email, 'password' => self::TEST_PASSWORD];

        $this->post(route('login.store'), $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();

        $this->post(route('login.store'), $credentials)->assertRedirectToRoute('dashboard');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'subject_id' => (string) $user->id]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_invalidates_the_session_and_rotates_the_csrf_token(): void
    {
        $user = User::factory()->create(['password' => self::TEST_PASSWORD]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::TEST_PASSWORD])
            ->assertRedirectToRoute('dashboard');
        $this->withSession(['private' => 'data']);
        $originalSessionId = session()->getId();
        $originalToken = session()->token();

        $this->post(route('logout'))->assertRedirectToRoute('login')->assertSessionMissing('private');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'subject_id' => (string) $user->id]);

        $this->assertGuest();
        $this->assertNotSame($originalSessionId, session()->getId());
        $this->assertNotEmpty(session()->token());
        $this->assertNotSame($originalToken, session()->token());

        Auth::forgetGuards();
        $this->get(route('dashboard'))->assertRedirectToRoute('login');
    }

    public function test_registration_and_get_logout_are_not_exposed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
        $this->get('/logout')->assertMethodNotAllowed();
    }

    public function test_provisioning_creates_a_user_with_a_hashed_explicit_password(): void
    {
        $this->artisan('mars:user:create')
            ->expectsQuestion('Name', 'Example User')
            ->expectsQuestion('Email', 'Example@EXAMPLE.test')
            ->expectsQuestion('Password (at least 12 characters)', self::TEST_PASSWORD)
            ->expectsQuestion('Confirm password', self::TEST_PASSWORD)
            ->assertSuccessful();

        $user = User::query()->where('email', 'example@example.test')->sole();

        $this->assertSame('Example User', $user->name);
        $this->assertNotSame(self::TEST_PASSWORD, $user->password);
        $this->assertTrue(Hash::check(self::TEST_PASSWORD, $user->password));
    }

    public function test_provisioning_refuses_non_interactive_invocation(): void
    {
        $this->artisan('mars:user:create', ['--no-interaction' => true])
            ->assertExitCode(Command::INVALID);

        $this->assertDatabaseCount('users', 0);
    }
}
