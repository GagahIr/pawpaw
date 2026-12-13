<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class LoginPageTest extends DuskTestCase
{
    private function fillLogin(Browser $browser, string $identifier, string $password): void
    {
        $browser->clear('#client-login-identifier');
        if ($identifier !== '') {
            $browser->type('#client-login-identifier', $identifier);
        }
        $browser->clear('#client-login-password');
        if ($password !== '') {
            $browser->type('#client-login-password', $password);
        } else {
            // Trigger blur on identifier when password is empty
            $browser->click('#client-login-password');
        }
        $browser->waitUsing(10, 100, fn (): bool => $this->livewireGet($browser, 'client.auth.login', 'identifier') === $identifier);
    }

    private function toggleRemember(Browser $browser, bool $desired): void
    {
        $current = (bool) $this->livewireGet($browser, 'client.auth.login', 'remember');
        if ($current !== $desired) {
            $browser->waitFor('#client-login-remember')->click('#client-login-remember');
            $browser->waitUsing(10, 100, fn (): bool => (bool) $this->livewireGet($browser, 'client.auth.login', 'remember') === $desired);
        }
    }

    private function logoutFromHeader(Browser $browser): void
    {
        $browser->waitFor('.pawpaw-account-trigger');
        $browser->waitUsing(15, 100, function () use ($browser): bool {
            return (bool) $browser->driver->executeScript(
                'const el = document.querySelector(".pawpaw-account-trigger"); if (!el) return false; const r = el.getBoundingClientRect(); if (r.width === 0 || r.height === 0) return false; const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); return Boolean(hit && el.contains(hit));'
            );
        }, 'Account menu trigger remained obscured by toast.');
        $browser->click('.pawpaw-account-trigger')
            ->waitFor('.pawpaw-account-logout')
            ->click('.pawpaw-account-logout')
            ->waitUntil('window.location.pathname === "/"', 20);
    }

    public function test_client_login_tc_log_001_email_with_case_and_spaces_logs_in_to_dashboard(): void
    {
        $data = $this->fixture('client-login');
        $client = $data['client'];

        $this->browse(function (Browser $browser) use ($client): void {
            $browser->visitReady('/client-login')
                ->waitForText('Masuk Akun Pelanggan')
                ->assertPathIs('/client-login');

            $this->fillLogin($browser, '  '.strtoupper($client['email']).'  ', $client['password']);
            $this->toggleRemember($browser, false);
            $browser->press('Masuk Sekarang')
                ->waitForLocation('/client-dashboard')
                ->waitForText('Login akun pelanggan berhasil. Selamat datang kembali di PawPaw!')
                ->assertPathIs('/client-dashboard');

            $state = $this->fixture('inspect-client-login', $client['email'], $client['password']);
            $this->assertSame(1, $state['users']);
            $this->assertSame(1, $state['profiles']);
            $this->assertTrue($state['passwordMatches']);
        });
    }

    public function test_client_login_tc_log_002_formatted_phone_and_remember_me_prefills_then_clears_cookie(): void
    {
        $data = $this->fixture('client-login');
        $client = $data['client'];

        $this->browse(function (Browser $browser) use ($client): void {
            $browser->visitReady('/client-login')->waitForText('Masuk Sekarang');
            $this->fillLogin($browser, $client['formattedPhone'], $client['password']);
            $this->toggleRemember($browser, true);
            $browser->press('Masuk Sekarang')->waitForLocation('/client-dashboard');

            $this->logoutFromHeader($browser);

            // Reopen login page: normalized phone is prefilled, password stays blank, remember is checked
            $browser->visitReady('/client-login')
                ->waitFor('#client-login-identifier')
                ->assertInputValue('#client-login-identifier', $client['phone'])
                ->assertInputValue('#client-login-password', '');
            $this->assertTrue((bool) $this->livewireGet($browser, 'client.auth.login', 'remember'));

            // Login again without Remember Me and verify identifier cookie is cleared
            $this->toggleRemember($browser, false);
            $browser->type('#client-login-password', $client['password'])
                ->press('Masuk Sekarang')
                ->waitForLocation('/client-dashboard');

            $this->logoutFromHeader($browser);

            $browser->visitReady('/client-login')
                ->waitFor('#client-login-identifier')
                ->assertInputValue('#client-login-identifier', '');
            $this->assertFalse((bool) $this->livewireGet($browser, 'client.auth.login', 'remember'));
        });
    }

    public function test_client_login_tc_log_003_google_sso_button_triggers_oauth_redirect_contract(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/client-login')
                ->waitForText('Masuk dengan Google')
                ->press('Masuk dengan Google');

            $browser->waitUsing(20, 100, function () use ($browser): bool {
                $url = $browser->driver->getCurrentURL();

                return str_contains($url, 'accounts.google.com')
                    || str_contains((string) $browser->driver->executeScript('return document.body?.innerText || "";'), 'Login Google belum dikonfigurasi.');
            }, 'Google SSO button did not initiate OAuth redirect or unconfigured guard.');

            $url = $browser->driver->getCurrentURL();
            if (str_contains($url, 'accounts.google.com')) {
                $this->assertStringContainsString('accounts.google.com', $url);
            } else {
                $browser->assertSee('Login Google belum dikonfigurasi.');
            }
        });
    }

    public function test_client_login_tc_log_004_forgot_and_reset_password_end_to_end(): void
    {
        $data = $this->fixture('client-login');
        $client = $data['client'];
        $newPassword = 'PassBaru2026';

        $this->browse(function (Browser $browser) use ($client, $newPassword): void {
            $browser->visitReady('/client-login')
                ->clickLink('Lupa Password?')
                ->waitForLocation('/client-forgot-password')
                ->waitForText('Lupa Password?')
                ->type('input[name="email"]', $client['email'])
                ->press('Kirim Tautan Reset Password')
                ->waitForText('Jika email terdaftar sebagai pelanggan, tautan reset password akan dikirim. Periksa email Anda.');

            $resetUrl = null;
            $browser->waitUsing(15, 200, function () use ($client, &$resetUrl): bool {
                $links = $this->fixture('client-reset-link', $client['email']);
                if (is_array($links) && $links !== []) {
                    $resetUrl = end($links);

                    return true;
                }

                return false;
            }, 'Client reset password link was not captured.');

            $parts = parse_url((string) $resetUrl);
            $relativeUrl = ($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '');

            $browser->visitReady($relativeUrl)
                ->waitForText('Atur Password Baru')
                ->assertInputValue('input[name="email"]', $client['email'])
                ->type('input[name="password"]', $newPassword)
                ->type('input[name="password_confirmation"]', $newPassword)
                ->press('Simpan Password Baru')
                ->waitForLocation('/client-login')
                ->waitForText('Password berhasil diperbarui. Silakan masuk dengan password baru.');

            $state = $this->fixture('inspect-client-login', $client['email'], $newPassword);
            $this->assertTrue($state['passwordMatches']);

            $this->fillLogin($browser, $client['email'], $newPassword);
            $browser->press('Masuk Sekarang')->waitForLocation('/client-dashboard');
        });
    }

    public function test_client_login_tc_log_005_logout_ends_session_and_redirects_protected_route(): void
    {
        $data = $this->fixture('client-login');
        $client = $data['client'];

        $this->browse(function (Browser $browser) use ($client): void {
            $this->loginClient($browser, $client);
            $browser->assertPathIs('/client-dashboard');

            $this->logoutFromHeader($browser);
            $browser->assertPathIs('/');

            $browser->visitReady('/client-dashboard')
                ->waitForLocation('/client-login')
                ->assertPathIs('/client-login');
        });
    }

    public function test_client_login_tc_log_006_blank_fields_show_validation_errors(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/client-login')
                ->waitForText('Masuk Sekarang')
                ->press('Masuk Sekarang')
                ->waitForText('Email atau nomor telepon wajib diisi.')
                ->assertSee('Password wajib diisi.')
                ->assertPathIs('/client-login');

            $this->fillLogin($browser, 'amanda@example.com', '');
            $browser->press('Masuk Sekarang')
                ->waitForText('Password wajib diisi.')
                ->assertPathIs('/client-login');
        });
    }

    public function test_client_login_tc_log_007_invalid_email_phone_and_short_password_are_rejected(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/client-login')->waitForText('Masuk Sekarang');

            $this->fillLogin($browser, 'amanda@', 'Passw0rd123');
            $browser->press('Masuk Sekarang')
                ->waitForText('Format email tidak valid.')
                ->assertPathIs('/client-login');

            $this->fillLogin($browser, '08123', 'Passw0rd123');
            $browser->press('Masuk Sekarang')
                ->waitForText('Email atau nomor telepon minimal 10 karakter.')
                ->assertPathIs('/client-login');

            $this->fillLogin($browser, '08abc4567890', 'Passw0rd123');
            $browser->press('Masuk Sekarang')
                ->waitForText('Nomor telepon harus berisi minimal 10 angka, dengan tanda + hanya di awal jika diperlukan.')
                ->assertPathIs('/client-login');

            $this->fillLogin($browser, 'amanda@example.com', 'short');
            $browser->press('Masuk Sekarang')
                ->waitForText('Password minimal 8 karakter.')
                ->assertPathIs('/client-login');
        });
    }

    public function test_client_login_tc_log_008_wrong_password_and_unknown_identifiers_show_uniform_error(): void
    {
        $data = $this->fixture('client-login');
        $client = $data['client'];

        $this->browse(function (Browser $browser) use ($client, $data): void {
            $browser->visitReady('/client-login')->waitForText('Masuk Sekarang');

            foreach ([
                [$client['email'], 'WrongPass123'],
                ['unknown-'.$data['suffix'].'@example.test', 'Passw0rd123'],
                ['089999999999', 'Passw0rd123'],
            ] as [$identifier, $password]) {
                $this->fillLogin($browser, $identifier, $password);
                $browser->press('Masuk Sekarang')
                    ->waitUsing(10, 100, fn (): bool => $browser->inputValue('#client-login-password') === '')
                    ->waitForText('Email/nomor telepon atau password tidak sesuai dengan akun pelanggan.')
                    ->assertPathIs('/client-login');
            }
        });
    }

    public function test_client_login_tc_log_009_five_failed_attempts_trigger_rate_limiting_on_sixth_attempt(): void
    {
        $data = $this->fixture('client-login');
        $client = $data['client'];

        $this->browse(function (Browser $browser) use ($client): void {
            $browser->visitReady('/client-login')->waitForText('Masuk Sekarang');

            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $this->fillLogin($browser, $client['email'], 'WrongPass00'.$attempt);
                $browser->press('Masuk Sekarang')
                    ->waitUsing(10, 100, fn (): bool => $browser->inputValue('#client-login-password') === '')
                    ->waitForText('Email/nomor telepon atau password tidak sesuai dengan akun pelanggan.')
                    ->assertPathIs('/client-login');
            }

            // 6th attempt even with valid password must be throttled
            $this->fillLogin($browser, $client['email'], $client['password']);
            $browser->press('Masuk Sekarang')
                ->waitForText('Terlalu banyak percobaan login. Coba lagi dalam')
                ->assertPathIs('/client-login');
        });
    }

    public function test_client_login_tc_log_010_owner_and_soft_deleted_client_cannot_login(): void
    {
        $data = $this->fixture('client-login');

        $this->browse(function (Browser $browser) use ($data): void {
            $browser->visitReady('/client-login')->waitForText('Masuk Sekarang');

            foreach ([$data['owner'], $data['deletedClient']] as $account) {
                $this->fillLogin($browser, $account['email'], $account['password']);
                $browser->press('Masuk Sekarang')
                    ->waitUsing(10, 100, fn (): bool => $browser->inputValue('#client-login-password') === '')
                    ->waitForText('Email/nomor telepon atau password tidak sesuai dengan akun pelanggan.')
                    ->assertPathIs('/client-login');
            }
        });
    }

    public function test_client_login_tc_log_011_google_callback_with_invalid_state_rejects_safely(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/auth/google/callback?state=invalid-state&code=fake-code')
                ->waitForLocation('/client-login')
                ->waitForText('Sesi login Google tidak valid atau sudah kedaluwarsa. Silakan coba lagi.')
                ->assertPathIs('/client-login');

            $browser->visitReady('/auth/google/callback?error=access_denied')
                ->waitForLocation('/client-login')
                ->waitForText('Sesi login Google tidak valid atau sudah kedaluwarsa. Silakan coba lagi.')
                ->assertPathIs('/client-login');
        });
    }

    public function test_client_login_tc_log_012_enforces_guest_auth_redirects_and_navigation_links(): void
    {
        $data = $this->fixture('client-login');
        $client = $data['client'];

        $this->browse(function (Browser $browser) use ($client): void {
            // Guest accessing protected client routes is redirected to /client-login
            foreach (['/client-dashboard', '/clinic', '/my-bookings'] as $protectedPath) {
                $browser->visitReady($protectedPath)
                    ->waitForLocation('/client-login')
                    ->assertPathIs('/client-login');
            }

            // Navigation links on /client-login
            $browser->visitReady('/client-login')
                ->waitFor('.clinic-wrap a[href$="/client-register"]')
                ->assertSeeIn('.clinic-wrap a[href$="/client-register"]', 'Daftar di sini')
                ->click('.clinic-wrap a[href$="/client-register"]')
                ->waitForLocation('/client-register')
                ->assertPathIs('/client-register');

            $browser->visitReady('/client-login')
                ->waitFor('.clinic-wrap a[href$="/vendor-register"]')
                ->assertSeeIn('.clinic-wrap a[href$="/vendor-register"]', 'Daftar sebagai')
                ->click('.clinic-wrap a[href$="/vendor-register"]')
                ->waitForLocation('/vendor-register')
                ->assertPathIs('/vendor-register');

            // Authenticated client visiting /client-login is redirected to /client-dashboard
            $this->loginClient($browser, $client);
            $browser->visitReady('/client-login')
                ->waitForLocation('/client-dashboard')
                ->assertPathIs('/client-dashboard');
        });
    }
}
