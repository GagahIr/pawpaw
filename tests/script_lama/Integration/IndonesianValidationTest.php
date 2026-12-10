<?php

namespace Tests\script_lama\Integration;

use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndonesianValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32)), 'app.locale' => 'en']);
        app()->setLocale('en');
    }

    private function client(): User
    {
        $role = Role::firstOrCreate(['name' => 'client']);

        return User::factory()->create([
            'role_id' => $role->id, 'name' => 'Amanda Dealova', 'username' => 'amanda',
            'email' => 'amanda@example.test', 'phone_number' => '081234567890', 'password' => 'password-lama',
        ]);
    }

    public static function profileInputs(): array
    {
        return [
            'long email' => ['email', str_repeat('a', 245).'@example.test', 'max', 'Email maksimal 255 karakter'],
            'name type' => ['name', ['invalid'], 'string', 'Nama lengkap harus berupa teks'],
            'username type' => ['username', ['invalid'], 'string', 'Username harus berupa teks'],
        ];
    }

    #[DataProvider('profileInputs')]
    public function test_client_profile_errors_are_indonesian(string $field, mixed $value, string $rule, string $message): void
    {
        $client = $this->client();
        $original = $client->fresh()->getAttributes();

        $component = Livewire::actingAs($client, 'client')->test('client.profile_client.profile-client')
            ->set('formData.'.$field, $value)->call('save');

        $component->assertHasErrors(['formData.'.$field => $rule]);
        $this->assertSame($message, $component->errors()->first('formData.'.$field));
        $this->assertSame($original, $client->fresh()->getAttributes());
    }

    public static function passwordInputs(): array
    {
        return [
            'empty password' => ['', '', 'newPassword', 'required', 'Kata sandi baru harus diisi.'],
            'empty confirmation' => ['password-baru', '', 'newPasswordConfirmation', 'required', 'Konfirmasi kata sandi baru harus diisi.'],
            'long password' => [str_repeat('a', 73), str_repeat('a', 73), 'newPassword', 'max', 'Kata sandi baru maksimal 72 karakter.'],
        ];
    }

    #[DataProvider('passwordInputs')]
    public function test_profile_password_errors_are_indonesian(string $password, string $confirmation, string $field, string $rule, string $message): void
    {
        $client = $this->client();
        $originalPassword = $client->password;

        $component = Livewire::actingAs($client, 'client')->test('client.profile_client.profile-client')
            ->call('startChangingPassword')->set('currentPassword', 'password-lama')
            ->set('newPassword', $password)->set('newPasswordConfirmation', $confirmation)->call('updatePassword');

        $component->assertHasErrors([$field => $rule]);
        $this->assertSame($message, $component->errors()->first($field));
        $this->assertSame($originalPassword, $client->fresh()->password);
    }

    public static function vendorLoginInputs(): array
    {
        return [
            'email required' => ['', '', 'email', 'required', 'Email wajib diisi.'],
            'password required' => ['owner@example.test', '', 'password', 'required', 'Kata sandi wajib diisi.'],
            'email format' => ['not-an-email', 'password-lama', 'email', 'email', 'Format email tidak valid.'],
        ];
    }

    #[DataProvider('vendorLoginInputs')]
    public function test_vendor_login_errors_are_indonesian(string $email, string $password, string $field, string $rule, string $message): void
    {
        $vendor = Vendor::factory()->create();
        app('vendor.context')->set($vendor);
        URL::defaults(['subdomain' => $vendor->slug]);

        $component = Livewire::test('vendor.auth.login')->set('email', $email)->set('password', $password)->call('login');

        $component->assertHasErrors([$field => $rule]);
        $this->assertSame($message, $component->errors()->first($field));
        $this->assertGuest('vendor');
    }

    public static function vendorRegistrationInputs(): array
    {
        return [
            'vendor name required' => [1, 'vendor_name', '', 'required', 'Nama mitra wajib diisi.'],
            'owner name required' => [2, 'owner_name', '', 'required', 'Nama pemilik wajib diisi.'],
            'vendor email format' => [1, 'email_vendor', 'invalid', 'email', 'Format email mitra tidak valid.'],
            'owner email format' => [2, 'email', 'invalid', 'email', 'Format email pemilik tidak valid.'],
            'contact too short' => [1, 'contact', '123', 'min', 'Nomor kontak mitra minimal 10 karakter.'],
            'phone too long' => [2, 'phone_number', str_repeat('1', 21), 'max', 'Nomor telepon pemilik maksimal 20 karakter.'],
            'password too short' => [2, 'password', 'short', 'min', 'Kata sandi minimal 8 karakter.'],
            'description too long' => [1, 'description', str_repeat('a', 1001), 'max', 'Deskripsi maksimal 1000 karakter.'],
        ];
    }

    #[DataProvider('vendorRegistrationInputs')]
    public function test_vendor_registration_step_errors_are_indonesian(int $step, string $field, string $value, string $rule, string $message): void
    {
        $component = Livewire::test('vendor.register-form')->set('currentStep', $step)
            ->set($field, $value)->call('nextStep');

        $component->assertHasErrors([$field => $rule])->assertSet('currentStep', $step);
        $this->assertSame($message, $component->errors()->first($field));
        $this->assertDatabaseCount('vendors', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_vendor_registration_final_submission_uses_indonesian_unique_message(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Klinik PawPaw']);

        $component = Livewire::test('vendor.register-form')->set('vendor_name', $vendor->name)->call('register');

        $component->assertHasErrors(['vendor_name' => 'unique']);
        $this->assertSame('Nama mitra sudah digunakan.', $component->errors()->first('vendor_name'));
        $this->assertDatabaseCount('vendors', 1);
        $this->assertDatabaseCount('users', 0);
    }
}
