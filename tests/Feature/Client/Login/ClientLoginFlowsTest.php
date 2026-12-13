<?php

namespace Tests\Feature\Client\Login;

use App\Enums\SystemMessage;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClient;
use App\Notifications\ClientResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class ClientLoginFlowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'services.google.client_id' => 'test-google-client-id',
            'services.google.client_secret' => 'test-google-client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function createUser(string $roleName = 'client', array $attributes = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user = User::factory()->afterMaking(function (User $user): void {
            unset($user->email_verified_at);
        })->create(array_merge([
            'name' => 'Amanda Dealova',
            'username' => 'amanda_'.strtolower(substr(md5(uniqid('', true)), 0, 8)),
            'email' => 'amanda.'.strtolower(substr(md5(uniqid('', true)), 0, 8)).'@gmail.com',
            'phone_number' => '0812'.random_int(10000000, 99999999),
            'password' => 'Passw0rd123',
            'role_id' => $role->id,
        ], $attributes));

        if ($roleName === 'client') {
            UserClient::create(['user_id' => $user->id]);
        }

        return $user;
    }

    public function test_client_login_tc_log_003_google_sso_redirects_and_links_existing_client(): void
    {
        $user = $this->createUser('client', ['email' => 'amanda.sso@gmail.com']);

        $redirect = $this->get(route('client.google.redirect', ['remember' => 1]));
        $redirect->assertRedirect();
        $location = (string) $redirect->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertNotEmpty($query['state'] ?? '');
        $this->assertSame('S256', $query['code_challenge_method'] ?? '');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token-existing']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-existing-001',
                'email' => 'amanda.sso@gmail.com',
                'email_verified' => true,
                'name' => 'Amanda Dealova',
            ]),
        ]);

        $callback = $this->get(route('client.google.callback', [
            'state' => $query['state'],
            'code' => 'valid-oauth-code',
        ]));

        $callback->assertRedirect(route('client.dashboard'));
        $this->assertAuthenticatedAs($user, 'client');
        $this->assertDatabaseHas('user_clients', [
            'user_id' => $user->id,
            'google_id' => 'google-sub-existing-001',
        ]);
        $this->assertDatabaseCount('users', 1);
        $this->get(route('client.dashboard'))->assertOk()->assertSee(SystemMessage::CLIENT_LOGIN_SUCCESS->value);
    }

    public function test_client_login_tc_log_003_google_sso_registers_and_logs_in_new_gmail_client(): void
    {
        Role::firstOrCreate(['name' => 'client']);

        $redirect = $this->get(route('client.google.redirect'));
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token-new']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-new-002',
                'email' => 'baru.sso@gmail.com',
                'email_verified' => true,
                'name' => 'Pelanggan Baru SSO',
            ]),
        ]);

        $callback = $this->get(route('client.google.callback', [
            'state' => $query['state'],
            'code' => 'valid-oauth-code-new',
        ]));

        $callback->assertRedirect(route('client.dashboard'));
        $created = User::where('email', 'baru.sso@gmail.com')->first();
        $this->assertNotNull($created);
        $this->assertAuthenticatedAs($created, 'client');
        $this->assertDatabaseHas('user_clients', [
            'user_id' => $created->id,
            'google_id' => 'google-sub-new-002',
        ]);
    }

    public function test_client_login_tc_log_004_forgot_and_reset_password_updates_hash_and_allows_login(): void
    {
        Notification::fake();
        $user = $this->createUser('client', ['email' => 'amanda@example.com']);
        $owner = $this->createUser('owner', ['email' => 'owner.only@example.com']);
        $oldHash = $user->password;

        DB::table('sessions')->insert([
            'id' => 'old-client-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('old'),
            'last_activity' => now()->timestamp,
        ]);

        Livewire::test('client.auth.forgot-password')
            ->set('email', '  AMANDA@example.com ')
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);

        // Non-client email receives same generic toast without sending notification
        Livewire::test('client.auth.forgot-password')
            ->set('email', $owner->email)
            ->call('sendResetLink')
            ->assertHasNoErrors();

        Notification::assertNotSentTo($owner, ClientResetPassword::class);

        $token = null;
        Notification::assertSentTo($user, ClientResetPassword::class, function (ClientResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);

        Livewire::withQueryParams(['email' => $user->email])
            ->test('client.auth.reset-password', ['token' => $token])
            ->assertSet('email', $user->email)
            ->set('password', 'PassBaru2026')
            ->set('password_confirmation', 'PassBaru2026')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.login'))
            ->assertSessionHas('client_password_reset_success', 'Password berhasil diperbarui. Silakan masuk dengan password baru.');

        $fresh = $user->fresh();
        $this->assertNotSame($oldHash, $fresh->password);
        $this->assertTrue(Hash::check('PassBaru2026', $fresh->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-client-session-id']);

        // Reusing the same token must fail
        Livewire::withQueryParams(['email' => $user->email])
            ->test('client.auth.reset-password', ['token' => $token])
            ->set('password', 'PassLain2026')
            ->set('password_confirmation', 'PassLain2026')
            ->call('resetPassword')
            ->assertHasErrors(['email']);

        // Login with new password succeeds
        Livewire::test('client.auth.login')
            ->set('identifier', $user->email)
            ->set('password', 'PassBaru2026')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.dashboard'));

        $this->assertAuthenticatedAs($fresh, 'client');
    }

    public function test_client_login_tc_log_005_logout_invalidates_session_and_blocks_protected_routes(): void
    {
        $user = $this->createUser('client', ['email' => 'logout.client@example.com']);

        Livewire::test('client.auth.login')
            ->set('identifier', $user->email)
            ->set('password', 'Passw0rd123')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.dashboard'));

        $this->assertAuthenticatedAs($user, 'client');
        $oldSessionId = session()->getId();
        $oldCsrfToken = session()->token();

        $this->post(route('client.logout'))->assertRedirect('/');

        $this->assertGuest('client');
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertNotSame($oldCsrfToken, session()->token());
        $this->get(route('client.dashboard'))->assertRedirect(route('client.login'));
    }

    public function test_client_login_tc_log_011_google_sso_rejects_invalid_state_and_cancelled_oauth(): void
    {
        // 1. Invalid state without session context
        $this->get(route('client.google.callback', ['state' => 'invalid-state', 'code' => 'abc']))
            ->assertRedirect(route('client.login'))
            ->assertSessionHas('client_login_error', 'Sesi login Google tidak valid atau sudah kedaluwarsa. Silakan coba lagi.');
        $this->assertGuest('client');

        // 2. Access denied / cancelled by user
        $redirect = $this->get(route('client.google.redirect'));
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get(route('client.google.callback', ['state' => $query['state'], 'error' => 'access_denied']))
            ->assertRedirect(route('client.login'))
            ->assertSessionHas('client_login_error', 'Login Google dibatalkan atau izin akses tidak diberikan.');
        $this->assertGuest('client');
    }

    public function test_client_login_tc_log_011_google_sso_rejects_non_client_account(): void
    {
        $owner = $this->createUser('owner', ['email' => 'owner.conflict@gmail.com']);
        $redirect = $this->get(route('client.google.redirect'));
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok-owner']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-owner-99',
                'email' => $owner->email,
                'email_verified' => true,
                'name' => 'Owner Conflict',
            ]),
        ]);

        $this->get(route('client.google.callback', ['state' => $query['state'], 'code' => 'code-owner']))
            ->assertRedirect(route('client.login'))
            ->assertSessionHas('client_login_error', 'Akun Google ini sudah terhubung dengan akun yang tidak dapat digunakan sebagai pelanggan.');
        $this->assertGuest('client');
        $this->assertDatabaseMissing('user_clients', ['user_id' => $owner->id]);
    }

    public function test_client_login_tc_log_011_google_sso_rejects_mismatched_google_id(): void
    {
        $linkedClient = $this->createUser('client', ['email' => 'linked.client@gmail.com']);
        $linkedClient->userClient->update(['google_id' => 'original-google-sub']);
        $redirect = $this->get(route('client.google.redirect'));
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok-mismatch']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'different-google-sub',
                'email' => $linkedClient->email,
                'email_verified' => true,
                'name' => 'Linked Client',
            ]),
        ]);

        $this->get(route('client.google.callback', ['state' => $query['state'], 'code' => 'code-mismatch']))
            ->assertRedirect(route('client.login'))
            ->assertSessionHas('client_login_error', 'Akun pelanggan ini sudah terhubung dengan akun Google lain.');
        $this->assertGuest('client');
        $this->assertSame('original-google-sub', $linkedClient->userClient->fresh()->google_id);
    }

    public function test_client_login_tc_log_012_enforces_guest_auth_redirects_and_navigation_links(): void
    {
        // Guest accessing protected client routes is redirected to /client-login
        foreach ([route('client.dashboard'), route('client.clinic'), route('client.my-bookings')] as $protectedUrl) {
            $this->get($protectedUrl)->assertRedirect(route('client.login'));
        }

        // Login page renders navigation links to /client-register and /vendor-register
        $this->get(route('client.login'))
            ->assertOk()
            ->assertSee('Daftar di sini')
            ->assertSee(url('/client-register'), false)
            ->assertSee('Daftar sebagai')
            ->assertSee(url('/vendor-register'), false);

        // Authenticated client accessing /client-login is redirected to /client-dashboard
        $client = $this->createUser('client');
        $this->actingAs($client, 'client')
            ->get(route('client.login'))
            ->assertRedirect(route('client.dashboard'));
    }
}
