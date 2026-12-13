<?php

namespace Tests\Feature\Client\Profile;

use App\Enums\SystemMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Http\ClientTestCase;

#[Group('fixed-modules')]
class ProfileManagementTest extends ClientTestCase
{
    public function test_tc_prof_001_updates_profile_and_avatar_together(): void
    {
        Storage::fake('public');
        $this->component('client.profile_client.profile-client')->call('startEditing')
            ->set('formData.name', 'Amanda Dealova S.')->set('formData.username', 'amandabaru')
            ->set('formData.phone_number', '081299998888')
            ->set('avatar', UploadedFile::fake()->image('foto.png')->size(500))
            ->call('save')->assertHasNoErrors()->assertSet('isEditing', false)
            ->assertSee('Amanda Dealova S.')
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: ['text' => SystemMessage::DATA_UPDATED_SUCCESS->value]);
        $user = $this->client->refresh();
        $this->assertSame('amandabaru', $user->username);
        $this->assertSame('081299998888', $user->phone_number);
        $this->assertStringEndsWith('.webp', $user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
    }

    public function test_tc_prof_002_changes_password_and_accepts_new_credentials_only(): void
    {
        $oldHash = $this->client->password;
        $this->component('client.profile_client.profile-client')->call('startChangingPassword')
            ->set('currentPassword', 'Passw0rd123')->set('newPassword', 'PassBaru2026')
            ->set('newPasswordConfirmation', 'PassBaru2026')->call('updatePassword')->assertHasNoErrors()
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: ['text' => 'Kata sandi berhasil diperbarui.']);
        $this->assertNotSame($oldHash, $this->client->refresh()->password);
        $this->assertTrue(Hash::check('PassBaru2026', $this->client->password));
        $this->assertFalse(Hash::check('Passw0rd123', $this->client->password));
        $this->assertSame('bcrypt', password_get_info($this->client->password)['algoName']);
        $this->post(route('client.logout'));
        $this->componentLogin('Passw0rd123')->assertHasErrors(['identifier']);
        $this->componentLogin('PassBaru2026')->assertHasNoErrors()->assertRedirect(route('client.dashboard'));
    }

    private function componentLogin(string $password): Testable
    {
        return Livewire::test('client.auth.login')->set('identifier', $this->client->email)
            ->set('password', $password)->call('login');
    }

    public static function invalidProfiles(): array
    {
        return [
            'duplicate email' => ['email', 'lain@example.test', 'Email sudah terdaftar'],
            'duplicate username' => ['username', 'penggunalain', 'Username sudah digunakan'],
            'short phone' => ['phone_number', '08123', 'Nomor WhatsApp / telepon minimal 10 digit'],
            'PDF avatar' => ['pdf', '', 'File harus berupa gambar'],
            'oversized avatar' => ['large-image', '', 'Ukuran gambar maksimal 2 MB'],
        ];
    }

    #[DataProvider('invalidProfiles')]
    public function test_tc_prof_003_invalid_updates_preserve_original_profile(string $field, string $value, string $message): void
    {
        Storage::fake('public');
        $this->createClientUser(['email' => 'lain@example.test', 'username' => 'penggunalain']);
        $original = $this->client->refresh()->getAttributes();
        $page = $this->component('client.profile_client.profile-client')->call('startEditing')
            ->set('formData.name', 'Nama tidak boleh tersimpan');
        if (in_array($field, ['pdf', 'large-image'], true)) {
            $file = $field === 'pdf' ? UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf')
                : UploadedFile::fake()->image('foto.jpg')->size(3072);
            $page->set('avatar', $file)->assertHasErrors(['avatar'])->assertSee($message)
                ->call('save')->assertHasErrors(['avatar']);
        } else {
            $page->set('formData.'.$field, $value)->call('save')->assertHasErrors(['formData.'.$field])->assertSee($message);
        }
        $this->assertSame($original, $this->client->refresh()->getAttributes());
        $this->assertSame([], Storage::disk('public')->allFiles('avatars'));
    }

    public static function invalidPasswords(): array
    {
        return [['Salah999', 'PassBaru2026', 'currentPassword', 'Kata sandi saat ini tidak sesuai.'],
            ['Passw0rd123', 'TidakCocok999', 'newPasswordConfirmation', 'Konfirmasi kata sandi tidak cocok dengan kata sandi baru.']];
    }

    #[DataProvider('invalidPasswords')]
    public function test_tc_prof_004_rejects_wrong_current_password_or_confirmation(string $current, string $confirmation, string $field, string $message): void
    {
        $hash = $this->client->password;
        $this->component('client.profile_client.profile-client')->call('startChangingPassword')->set('currentPassword', $current)
            ->set('newPassword', 'PassBaru2026')->set('newPasswordConfirmation', $confirmation)
            ->call('updatePassword')->assertHasErrors([$field])->assertSee($message);
        $this->assertSame($hash, $this->client->refresh()->password);
    }
}
