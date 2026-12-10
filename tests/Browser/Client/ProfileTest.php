<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ProfileTest extends DuskTestCase
{
    public function test_client_profile_tc_prof_001_profile_and_avatar_persist_and_update_header(): void
    {
        $data = $this->fixture('profile');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $username = 'amanda_'.$data['id'].'_baru';
            $phone = '0812'.str_pad((string) $data['id'], 8, '0', STR_PAD_LEFT);

            $browser->visitReady('/profile')
                ->press('Edit profil')
                ->waitFor('#profile-name')
                ->type('#profile-name', 'Amanda Dealova S.')
                ->type('#profile-username', $username)
                ->type('#profile-phone_number', $phone)
                ->attach('#client-avatar-input', $this->uploadFile())
                ->waitForText('Foto siap. Tekan Simpan perubahan di formulir.')
                ->press('Simpan perubahan')
                ->waitForText('Data berhasil diperbarui.')
                ->assertSeeIn('.profile-identity-copy h2', 'Amanda Dealova S.')
                ->assertVisible('.pawpaw-account-trigger .pawpaw-account-avatar-image img');

            $this->assertMatchesRegularExpression('~/storage/avatars/.+\\.webp$~', $browser->attribute('.pawpaw-account-trigger .pawpaw-account-avatar-image img', 'src'));
            $stored = $this->fixture('inspect', (string) $data['id']);
            $this->assertSame('Amanda Dealova S.', $stored['name']);
            $this->assertSame($username, $stored['username']);
            $this->assertMatchesRegularExpression('~^avatars/.+\\.webp$~', $stored['avatar']);
            $browser->refresh()->waitForText('Amanda Dealova S.')->assertSeeIn('.profile-identity-copy h2', 'Amanda Dealova S.');
        });
    }

    public function test_client_profile_tc_prof_002_new_password_logs_in_and_old_password_is_rejected(): void
    {
        $data = $this->fixture('profile');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/profile')
                ->press('Ubah kata sandi')
                ->waitFor('#profile-currentPassword')
                ->type('#profile-currentPassword', $data['password'])
                ->type('#profile-newPassword', 'PassBaru2026')
                ->type('#profile-newPasswordConfirmation', 'PassBaru2026')
                ->press('Simpan kata sandi')
                ->waitForText('Kata sandi berhasil diperbarui.')
                ->press('Keluar dari akun')
                ->waitForLocation('/')
                ->visitReady('/client-login')
                ->type('#client-login-identifier', $data['email'])
                ->type('#client-login-password', $data['password'])
                ->press('Masuk Sekarang')
                ->waitForText('Email/nomor telepon atau password tidak sesuai dengan akun pelanggan.')
                ->assertPathIs('/client-login');
            $this->loginClient($browser, array_replace($data, ['password' => 'PassBaru2026']));
            $browser->assertPathIs('/client-dashboard');
        });
    }

    public static function invalidProfiles(): array
    {
        return array_combine($values = ['email', 'username', 'phone', 'pdf', 'large-avatar'], array_map(fn ($value) => [$value], $values));
    }

    #[DataProvider('invalidProfiles')]
    public function test_client_profile_tc_prof_003_invalid_changes_preserve_original_profile(string $variant): void
    {
        $data = $this->fixture('profile');
        $original = $this->fixture('inspect', (string) $data['id']);
        $this->browse(function (Browser $browser) use ($data, $original, $variant): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/profile')->press('Edit profil')->waitFor('#profile-name')->type('#profile-name', 'Nama jangan tersimpan');
            if ($variant === 'email') {
                $browser->type('#profile-email', $data['duplicateEmail']);
            } elseif ($variant === 'username') {
                $browser->type('#profile-username', $data['duplicateUsername']);
            } elseif ($variant === 'phone') {
                $browser->type('#profile-phone_number', '08123');
            } else {
                $browser->attach('#client-avatar-input', $this->uploadFile($variant === 'pdf' ? 'pdf' : 'png', $variant === 'large-avatar' ? 3 * 1024 * 1024 : 0));
            }
            $error = match ($variant) {
                'email' => 'Email sudah terdaftar', 'username' => 'Username sudah digunakan', 'phone' => 'Nomor WhatsApp / telepon minimal 10 digit', 'pdf' => 'File harus berupa gambar', default => 'Ukuran gambar maksimal 2 MB'
            };
            if (in_array($variant, ['pdf', 'large-avatar'], true)) {
                $browser->waitForText($error);
            }
            $browser->press('Simpan perubahan')->waitForText($error)->assertSeeIn('.profile-identity-copy h2', 'Amanda Dealova');
            $this->assertSame($original, $this->fixture('inspect', (string) $data['id']));
        });
    }

    public static function invalidPasswords(): array
    {
        return ['wrong-current' => [false], 'mismatched-confirmation' => [true]];
    }

    #[DataProvider('invalidPasswords')]
    public function test_client_profile_tc_prof_004_password_errors_preserve_old_credentials(bool $mismatch): void
    {
        $data = $this->fixture('profile');
        $this->browse(function (Browser $browser) use ($data, $mismatch): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/profile')
                ->press('Ubah kata sandi')
                ->waitFor('#profile-currentPassword')
                ->type('#profile-currentPassword', $mismatch ? $data['password'] : 'Salah999')
                ->type('#profile-newPassword', 'PassBaru2026')
                ->type('#profile-newPasswordConfirmation', $mismatch ? 'Berbeda999' : 'PassBaru2026')
                ->press('Simpan kata sandi')
                ->waitForText($mismatch ? 'Konfirmasi kata sandi tidak cocok dengan kata sandi baru.' : 'Kata sandi saat ini tidak sesuai.')
                ->assertSeeIn('[data-flux-error]:not(.hidden)', $mismatch ? 'Konfirmasi' : 'Kata sandi');
            $browser->press('Keluar dari akun')->waitForLocation('/');
            $this->loginClient($browser, $data);
            $browser->assertPathIs('/client-dashboard');
        });
    }

    public static function warningCounts(): array
    {
        return ['three' => [3], 'four' => [4]];
    }

    #[DataProvider('warningCounts')]
    public function test_client_profile_tc_prof_005_warning_banner_allows_access(int $count): void
    {
        $data = $this->fixture('warning-'.$count);
        $this->browse(function (Browser $browser) use ($data, $count): void {
            $this->loginClient($browser, $data);
            $browser->assertSee('Anda memiliki '.$count.' pemesanan yang tidak hadir. Mencapai 5 akan menangguhkan akun Anda. ('.(5 - $count).' tersisa)')->visitReady('/clinic')->assertPathIs('/clinic');
        });
    }

    public static function blockedCounts(): array
    {
        return ['five' => [5], 'six' => [6]];
    }

    #[DataProvider('blockedCounts')]
    public function test_client_profile_tc_prof_006_suspended_client_cannot_access_operational_routes(int $count): void
    {
        $data = $this->fixture('blocked-'.$count);
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data, '/client-blocked-account');
            foreach (['/client-dashboard', '/clinic', '/clinic/booking/klinik-uji', '/my-bookings', '/history', '/profile'] as $path) {
                $browser->visitReady($path)->waitForLocation('/client-blocked-account')->assertSee('Akun Anda Telah Diblokir')->assertSee('Alasan Pemblokiran:')->assertSee('Hubungi tim support kami untuk mengajukan banding')->assertSee('Email:');
            }
        });
    }
}
