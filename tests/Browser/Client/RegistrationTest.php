<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class RegistrationTest extends DuskTestCase
{
    /** @param array<string, mixed> $fields */
    private function fillRegistrationForm(Browser $browser, array $fields, bool $acceptTerms = true): void
    {
        $inputs = [
            '#client-name' => ['name', (string) ($fields['name'] ?? '')],
            '#client-username' => ['username', (string) ($fields['username'] ?? '')],
            '#client-phone' => ['phone_number', (string) ($fields['phone'] ?? '')],
            '#client-email' => ['email', (string) ($fields['email'] ?? '')],
        ];

        foreach ($inputs as $selector => [$property, $value]) {
            $browser->clear($selector);
            if ($value !== '') {
                $browser->type($selector, $value);
            }
        }

        $password = (string) ($fields['password'] ?? '');
        $confirmation = (string) ($fields['password_confirmation'] ?? $password);

        $browser->clear('#client-password');
        if ($password !== '') {
            $browser->type('#client-password', $password);
        } else {
            $browser->click('#client-password');
        }

        $browser->clear('#client-password-confirmation');
        if ($confirmation !== '') {
            $browser->type('#client-password-confirmation', $confirmation);
        }

        $browser->waitUsing(
            10,
            100,
            fn (): bool => $this->livewireGet($browser, 'client.auth.register', 'email') === (string) ($fields['email'] ?? '')
                && $this->livewireGet($browser, 'client.auth.register', 'username') === (string) ($fields['username'] ?? ''),
        );

        $this->setTerms($browser, $acceptTerms);
    }

    private function setTerms(Browser $browser, bool $desired): void
    {
        $current = (bool) $this->livewireGet($browser, 'client.auth.register', 'terms');
        if ($current !== $desired) {
            $browser->waitFor('#client-terms')->click('#client-terms');
            $browser->waitUsing(10, 100, fn (): bool => (bool) $this->livewireGet($browser, 'client.auth.register', 'terms') === $desired);
        }
    }

    public function test_client_registration_tc_reg_001_valid_data_creates_account_and_redirects_to_dashboard(): void
    {
        $data = $this->fixture('client-registration');
        $fresh = $data['fresh'];

        $this->browse(function (Browser $browser) use ($fresh): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Akun Pelanggan');
            $this->fillRegistrationForm($browser, $fresh, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForLocation('/client-dashboard')
                ->waitForText('Pendaftaran akun pelanggan berhasil. Selamat datang di PawPaw!')
                ->assertPathIs('/client-dashboard');

            $state = $this->fixture('inspect-client-registration', $fresh['email']);
            $this->assertSame(1, $state['users']);
            $this->assertSame(1, $state['profiles']);
            $this->assertSame('client', $state['role']);
            $this->assertTrue($state['bcrypt']);
        });
    }

    public function test_client_registration_tc_reg_002_google_sso_initiates_oauth_after_accepting_terms(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/client-register')->waitForText('Daftar dengan Google');
            $this->setTerms($browser, true);
            $browser->press('Daftar dengan Google');

            $browser->waitUsing(20, 100, function () use ($browser): bool {
                $url = $browser->driver->getCurrentURL();

                return str_contains($url, 'accounts.google.com')
                    || str_contains((string) $browser->driver->executeScript('return document.body?.innerText || "";'), 'Login Google belum dikonfigurasi.');
            }, 'Google SSO registration did not redirect to OAuth or show unconfigured guard.');

            $url = $browser->driver->getCurrentURL();
            if (str_contains($url, 'accounts.google.com')) {
                $this->assertStringContainsString('accounts.google.com', $url);
            } else {
                $browser->assertSee('Login Google belum dikonfigurasi.');
            }
        });
    }

    public function test_client_registration_tc_reg_003_empty_form_is_rejected_without_creating_account(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/client-register')
                ->waitForText('Daftar Sekarang')
                ->press('Daftar Sekarang')
                ->assertPathIs('/client-register');

            $this->callLivewire($browser, 'client.auth.register', 'register');

            $browser->waitForText('Nama lengkap wajib diisi.')
                ->assertSee('Username wajib diisi.')
                ->assertSee('Email wajib diisi.')
                ->assertPathIs('/client-register');
        });
    }

    public function test_client_registration_tc_reg_004_three_character_name_does_not_create_account(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], ['name' => 'Ana']);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForText('Nama lengkap minimal 4 karakter.')
                ->assertPathIs('/client-register');

            $this->assertSame(
                ['users' => 0, 'profiles' => 0, 'vendors' => 0],
                $this->fixture('inspect-registration', $fields['email']),
            );
        });
    }

    public function test_client_registration_tc_reg_005_invalid_username_format_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], ['username' => 'amanda @01']);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForText('Username hanya boleh berisi huruf, angka, tanda hubung (-), dan garis bawah (_).')
                ->assertPathIs('/client-register');

            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_006_duplicate_username_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], ['username' => $data['existing']['username']]);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForText('Username sudah digunakan.')
                ->assertPathIs('/client-register');

            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_007_invalid_phone_format_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], ['phone' => '08123456abc']);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForText('Nomor telepon harus berisi minimal 10 angka, dengan tanda + hanya di awal jika diperlukan.')
                ->assertPathIs('/client-register');

            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_008_duplicate_phone_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], ['phone' => $data['existing']['phone']]);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForText('Nomor telepon sudah digunakan.')
                ->assertPathIs('/client-register');

            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_009_invalid_email_format_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], ['email' => 'amanda.example.com']);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')->assertPathIs('/client-register');
            $this->callLivewire($browser, 'client.auth.register', 'register');

            $browser->waitForText('Format email tidak valid.')
                ->assertPathIs('/client-register');
            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_010_duplicate_email_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], ['email' => $data['existing']['email']]);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForText('Email sudah digunakan.')
                ->assertPathIs('/client-register');

            $this->assertSame(1, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_011_short_password_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], [
            'password' => 'Pass12',
            'password_confirmation' => 'Pass12',
        ]);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')->assertPathIs('/client-register');
            $this->callLivewire($browser, 'client.auth.register', 'register');

            $browser->waitForText('Password minimal 8 karakter.')
                ->assertPathIs('/client-register');
            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_012_mismatched_password_confirmation_is_rejected(): void
    {
        $data = $this->fixture('client-registration');
        $fields = array_replace($data['fresh'], [
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd999',
        ]);

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: true);

            $browser->press('Daftar Sekarang')
                ->waitForText('Konfirmasi password harus sama dengan password.')
                ->assertPathIs('/client-register');

            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_013_manual_registration_requires_terms_agreement(): void
    {
        $data = $this->fixture('client-registration');
        $fields = $data['fresh'];

        $this->browse(function (Browser $browser) use ($fields): void {
            $browser->visitReady('/client-register')->waitForText('Daftar Sekarang');
            $this->fillRegistrationForm($browser, $fields, acceptTerms: false);

            $browser->press('Daftar Sekarang')
                ->waitForText('Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.')
                ->assertPathIs('/client-register');

            $this->assertSame(0, $this->fixture('inspect-registration', $fields['email'])['users']);
        });
    }

    public function test_client_registration_tc_reg_014_google_registration_requires_terms_agreement(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/client-register')->waitForText('Daftar dengan Google');
            $this->setTerms($browser, false);

            $browser->press('Daftar dengan Google')
                ->waitForText('Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.')
                ->assertPathIs('/client-register');
        });
    }
}
