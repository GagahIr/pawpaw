<?php

namespace Tests\Feature\SuperAdmin\Login;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\CreatesSuperAdminData;
use Tests\TestCase;

class SuperAdminLoginTest extends TestCase
{
    use CreatesSuperAdminData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    public function test_super_admin_login_tc_log_001_valid_login_rotates_session_clears_limiter_and_sets_remember_cookie(): void
    {
        $user = $this->superAdminUser();
        $key = 'super-admin-login:'.strtolower($user->email).'|127.0.0.1';
        RateLimiter::hit($key, 60);
        session()->start();
        $before = session()->getId();
        Livewire::test('super_admin.auth.login')->set('email', $user->email)->set('password', 'SuperPass123')->set('remember', true)
            ->call('login')->assertHasNoErrors()->assertRedirect(route('super_admin.dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotSame($before, session()->getId());
        $this->assertSame(0, RateLimiter::attempts($key));
        $this->assertNotEmpty($user->fresh()->remember_token);
        $cookie = collect(app('cookie')->getQueuedCookies())->first(fn ($cookie) => $cookie->getName() === Auth::guard('web')->getRecallerName());
        $this->assertNotNull($cookie);
        $this->assertGreaterThan(time(), $cookie->getExpiresTime());
    }

    public function test_super_admin_login_tc_log_002_logout_invalidates_session_token_and_protected_access(): void
    {
        $user = $this->superAdminUser();
        $this->actingAs($user, 'web')->withSession(['private-marker' => 'admin-data', '_token' => 'old-csrf']);
        $this->post(route('super_admin.logout'))->assertRedirect(route('super_admin.login'));
        $this->assertGuest('web');
        $this->assertNull(session('private-marker'));
        $this->assertNotSame('old-csrf', session()->token());
        $this->get(route('super_admin.dashboard'))->assertRedirect(route('super_admin.login'));
    }

    public static function invalidInputs(): array
    {
        return ['empty' => ['', '', ['email', 'password']], 'email format' => ['invalid-email', 'SuperPass123', ['email']]];
    }

    #[DataProvider('invalidInputs')]
    public function test_super_admin_login_tc_log_003_invalid_input_has_no_session_or_rate_hit(string $email, string $password, array $fields): void
    {
        Livewire::test('super_admin.auth.login')->set('email', $email)->set('password', $password)->call('login')->assertHasErrors($fields);
        $this->assertGuest('web');
        $this->assertSame(0, RateLimiter::attempts('super-admin-login:'.$email.'|127.0.0.1'));
    }

    public function test_super_admin_login_tc_log_004_attempts_one_to_five_report_auth_failed_as_spreadsheet_requires(): void
    {
        $user = $this->superAdminUser();
        $form = Livewire::test('super_admin.auth.login')->set('email', $user->email)->set('password', 'WrongPassword123');
        $messages = [];
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $form->call('login')->assertHasErrors('email');
            $messages[] = $form->errors()->first('email');
        }
        $this->assertGuest('web');
        $this->assertSame(array_fill(0, 5, trans('auth.failed')), $messages, 'TC requires auth.failed for attempts 1–5; source throttles on the fifth.');
    }

    public function test_super_admin_login_tc_log_004_sixth_attempt_is_blocked_and_login_recovers_after_ttl(): void
    {
        $user = $this->superAdminUser();
        $form = Livewire::test('super_admin.auth.login')->set('email', $user->email)->set('password', 'WrongPassword123');
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $form->call('login');
        }
        $form->set('password', 'SuperPass123')->call('login')->assertHasErrors('email');
        $this->assertGuest('web');
        $this->assertGreaterThan(0, $form->get('retryAfter'));
        $this->travel(61)->seconds();
        $form->call('login')->assertHasNoErrors()->assertRedirect(route('super_admin.dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public static function deniedRoles(): array
    {
        return ['client' => ['client', false], 'owner' => ['owner', false], 'front office' => ['front_office', false], 'deleted admin' => ['super_admin', true]];
    }

    #[DataProvider('deniedRoles')]
    public function test_super_admin_login_tc_log_005_other_roles_and_deleted_admin_are_logged_out(string $role, bool $deleted): void
    {
        $user = $this->superAdminUser($role, $deleted ? ['deleted_at' => now()] : []);
        Livewire::test('super_admin.auth.login')->set('email', $user->email)->set('password', 'SuperPass123')->call('login')
            ->assertHasErrors('email')->assertSee('Anda tidak memiliki akses Super Admin.');
        $this->assertGuest('web');
        $this->get(route('super_admin.dashboard'))->assertRedirect(route('super_admin.login'));
    }

    public static function protectedRoutes(): array
    {
        return array_combine(['dashboard', 'manage-users', 'manage-transactions', 'manage-vendors', 'verification-vendors'],
            array_map(fn ($path) => [$path], ['dashboard', 'manage-users', 'manage-transactions', 'manage-vendors', 'verification-vendors']));
    }

    #[DataProvider('protectedRoutes')]
    public function test_super_admin_login_tc_log_006_guest_redirects_to_admin_login(string $path): void
    {
        $this->get('http://localhost/super-admin/'.$path)->assertRedirect(route('super_admin.login'));
    }

    #[DataProvider('deniedRoles')]
    public function test_super_admin_login_tc_log_006_web_sessions_with_wrong_role_or_deleted_account_receive_403(string $role, bool $deleted): void
    {
        $user = $this->superAdminUser($role, $deleted ? ['deleted_at' => now()] : []);
        foreach (array_keys(self::protectedRoutes()) as $path) {
            $this->actingAs($user, 'web')->get('http://localhost/super-admin/'.$path)->assertForbidden();
        }
    }

    public function test_super_admin_login_tc_log_006_client_guard_does_not_grant_web_guard_access(): void
    {
        $client = $this->createClientUser();
        $this->actingAs($client, 'client')->get(route('super_admin.dashboard'))->assertRedirect(route('super_admin.login'));
        $this->assertGuest('web');
    }
}
