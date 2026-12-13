<?php

namespace Tests\Feature\Client\Registration;

use App\Enums\SystemMessage;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClient;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\CreatesClientBookingData;
use Tests\TestCase;

class ClientRegistrationTest extends TestCase
{
    use CreatesClientBookingData;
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
        Role::firstOrCreate(['name' => 'client']);
    }

    /** @return array<string, mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Amanda Dealova',
            'username' => 'amandadealova',
            'phone_number' => '081234567890',
            'email' => 'amanda@example.com',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123',
            'terms' => true,
        ], $overrides);
    }

    private function registrationForm(array $overrides = []): Testable
    {
        return Livewire::test('client.auth.register')->set($this->validPayload($overrides));
    }

    private function createExistingClient(array $attributes = []): User
    {
        $role = Role::firstOrCreate(['name' => 'client']);
        $user = User::factory()->afterMaking(function (User $user): void {
            unset($user->email_verified_at);
        })->create(array_merge([
            'name' => 'Existing Client',
            'username' => 'amandadealova',
            'phone_number' => '081234567890',
            'email' => 'amanda@example.com',
            'password' => 'Passw0rd123',
            'role_id' => $role->id,
        ], $attributes));

        UserClient::create(['user_id' => $user->id]);

        return $user;
    }

    private function createExistingVendor(array $attributes = []): Vendor
    {
        return $this->createVendor(array_merge([
            'name' => 'Klinik Hewan Existing',
            'slug' => 'klinik-hewan-existing',
            'email' => 'amanda@example.com',
            'contact' => '081234567890',
        ], $attributes));
    }

    public function test_client_tc_reg_001_registers_valid_client_with_bcrypt_hash_and_redirects_to_dashboard(): void
    {
        $this->registrationForm()->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.dashboard'));

        $user = User::with('role', 'userClient')->where('email', 'amanda@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('client', $user->role?->name);
        $this->assertNotNull($user->userClient);
        $this->assertStringStartsWith('$2y$', $user->password);
        $this->assertTrue(Hash::check('Passw0rd123', $user->password));
        $this->assertAuthenticatedAs($user, 'client');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_clients', 1);

        $this->get(route('client.dashboard'))
            ->assertOk()
            ->assertSee(SystemMessage::CLIENT_REGISTER_SUCCESS->value);
    }

    public function test_client_tc_reg_002_registers_new_client_via_google_sso_after_accepting_terms(): void
    {
        Livewire::test('client.auth.register')
            ->set('terms', true)
            ->call('registerWithGoogle')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.google.redirect', ['intent' => 'register']));

        $redirect = $this->withSession(['google_registration_terms' => true])
            ->get(route('client.google.redirect', ['intent' => 'register']));
        $redirect->assertRedirect();
        $location = (string) $redirect->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-reg-token']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-reg-sub-001',
                'email' => 'amanda.sso@gmail.com',
                'email_verified' => true,
                'name' => 'Amanda SSO',
            ]),
        ]);

        $this->get(route('client.google.callback', [
            'state' => $query['state'],
            'code' => 'valid-google-code',
        ]))->assertRedirect(route('client.dashboard'));

        $created = User::where('email', 'amanda.sso@gmail.com')->first();
        $this->assertNotNull($created);
        $this->assertAuthenticatedAs($created, 'client');
        $this->assertDatabaseHas('user_clients', [
            'user_id' => $created->id,
            'google_id' => 'google-reg-sub-001',
        ]);
        $this->get(route('client.dashboard'))
            ->assertOk()
            ->assertSee(SystemMessage::CLIENT_REGISTER_SUCCESS->value);
    }

    public function test_client_tc_reg_003_rejects_empty_registration_form(): void
    {
        Livewire::test('client.auth.register')
            ->call('register')
            ->assertHasErrors([
                'name' => 'required',
                'username' => 'required',
                'phone_number' => 'required',
                'email' => 'required',
                'password' => 'required',
                'terms' => 'accepted',
            ])
            ->assertSee('Nama lengkap wajib diisi.')
            ->assertDispatched('toast-show', dataset: ['variant' => 'danger'])
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_clients', 0);
        $this->assertGuest('client');
    }

    public function test_client_tc_reg_005_rejects_invalid_username_format(): void
    {
        $this->registrationForm([
            'username' => 'amanda @01',
            'phone_number' => '081234567892',
            'email' => 'amanda2@example.com',
        ])->call('register')
            ->assertHasErrors(['username'])
            ->assertSee('Username hanya boleh berisi huruf, angka, tanda hubung (-), dan garis bawah (_).')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_client_tc_reg_006_rejects_duplicate_username(): void
    {
        $existing = $this->createExistingClient();

        $this->registrationForm([
            'username' => 'amandadealova',
            'phone_number' => '081234567893',
            'email' => 'baru1@example.com',
        ])->call('register')
            ->assertHasErrors(['username' => 'unique'])
            ->assertSee('Username sudah digunakan.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame('Existing Client', $existing->fresh()->name);
    }

    /** @return array<string, array{string}> */
    public static function invalidPhoneFormats(): array
    {
        return [
            'alphanumeric short' => ['08123abc'],
            'alphanumeric long' => ['08123456abc'],
            'digits shorter than ten' => ['081234567'],
        ];
    }

    #[DataProvider('invalidPhoneFormats')]
    public function test_client_tc_reg_007_rejects_invalid_phone_format(string $phone): void
    {
        $this->registrationForm([
            'username' => 'uservalid01',
            'phone_number' => $phone,
            'email' => 'valid01@example.com',
        ])->call('register')
            ->assertHasErrors(['phone_number'])
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
    }

    /** @return array<string, array{string}> */
    public static function duplicatePhoneSources(): array
    {
        return [
            'existing user phone' => ['users'],
            'existing vendor contact' => ['vendors'],
        ];
    }

    #[DataProvider('duplicatePhoneSources')]
    public function test_client_tc_reg_008_rejects_duplicate_phone_number(string $source): void
    {
        if ($source === 'users') {
            $this->createExistingClient();
            $expectedUserCount = 1;
        } else {
            $this->createExistingVendor();
            $expectedUserCount = 0;
        }

        $this->registrationForm([
            'username' => 'uservalid02',
            'phone_number' => '081234567890',
            'email' => 'valid02@example.com',
        ])->call('register')
            ->assertHasErrors(['phone_number' => 'unique'])
            ->assertSee('Nomor telepon sudah digunakan.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', $expectedUserCount);
    }

    public function test_client_tc_reg_009_rejects_invalid_email_format(): void
    {
        $this->registrationForm([
            'username' => 'uservalid03',
            'phone_number' => '081234567894',
            'email' => 'amanda.example.com',
        ])->call('register')
            ->assertHasErrors(['email' => 'email'])
            ->assertSee('Format email tidak valid.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
    }

    /** @return array<string, array{string}> */
    public static function duplicateEmailSources(): array
    {
        return [
            'existing user email' => ['users'],
            'existing vendor email' => ['vendors'],
        ];
    }

    #[DataProvider('duplicateEmailSources')]
    public function test_client_tc_reg_010_rejects_duplicate_email(string $source): void
    {
        if ($source === 'users') {
            $this->createExistingClient();
            $expectedUserCount = 1;
        } else {
            $this->createExistingVendor();
            $expectedUserCount = 0;
        }

        $this->registrationForm([
            'username' => 'uservalid04',
            'phone_number' => '081234567895',
            'email' => 'amanda@example.com',
        ])->call('register')
            ->assertHasErrors(['email' => 'unique'])
            ->assertSee('Email sudah digunakan.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', $expectedUserCount);
    }

    public function test_client_tc_reg_011_rejects_password_shorter_than_eight_characters(): void
    {
        $this->registrationForm([
            'username' => 'uservalid05',
            'phone_number' => '081234567896',
            'email' => 'valid05@example.com',
            'password' => 'Pass12',
            'password_confirmation' => 'Pass12',
        ])->call('register')
            ->assertHasErrors(['password' => 'min'])
            ->assertSee('Password minimal 8 karakter.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_client_tc_reg_012_rejects_mismatched_password_confirmation(): void
    {
        $this->registrationForm([
            'username' => 'uservalid06',
            'phone_number' => '081234567897',
            'email' => 'valid06@example.com',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd999',
        ])->call('register')
            ->assertHasErrors(['password' => 'confirmed'])
            ->assertSee('Konfirmasi password harus sama dengan password.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_client_tc_reg_013_rejects_manual_registration_without_terms_agreement(): void
    {
        $this->registrationForm(['terms' => false])
            ->call('register')
            ->assertHasErrors(['terms' => 'accepted'])
            ->assertSee('Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_client_tc_reg_014_blocks_google_sso_registration_without_terms_agreement(): void
    {
        Livewire::test('client.auth.register')
            ->set('terms', false)
            ->call('registerWithGoogle')
            ->assertHasErrors(['terms' => 'accepted'])
            ->assertDispatched(
                'toast-show',
                dataset: ['variant' => 'danger'],
                slots: ['text' => 'Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.'],
            )
            ->assertNoRedirect();

        // Direct route call without prior terms session must also be rejected
        $this->get(route('client.google.redirect', ['intent' => 'register']))
            ->assertRedirect(route('client.register'))
            ->assertSessionHas(
                'client_register_error',
                'Setujui Syarat & Ketentuan serta Kebijakan Privasi sebelum mendaftar dengan Google.',
            );

        $this->assertDatabaseCount('users', 0);
    }
}
