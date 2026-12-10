<?php

namespace Tests\Browser\Owner;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class LoginTest extends DuskTestCase
{
    private function enterCredentials(Browser $browser, array $owner, string $password): void
    {
        $browser->visitReady($owner['base'].'/login');
        $this->typeLabel($browser, 'Email, username, atau nomor HP', $owner['email']);
        $this->typeLabel($browser, 'Password', $password);
        $browser->press('Masuk');
    }

    public function test_owner_login_tc_log_003_email_link_reset_old_password_rejected_and_new_login(): void
    {
        $owner = $this->fixture('owner-login');
        $this->browse(function (Browser $browser) use ($owner): void {
            $browser->visitReady($owner['base'].'/login')->clickLink('Lupa password?');
            $this->typeLabel($browser, 'Email', $owner['email']);
            $browser->press('Kirim Tautan Reset Password')->waitForText('Jika email terdaftar sebagai pemilik mitra, tautan reset password akan dikirim. Periksa email Anda.');
            $links = $this->fixture('owner-reset-link', $owner['email']);
            $this->assertCount(1, $links);
            $this->assertStringContainsString($owner['slug'].'.localhost:8765/reset-password/', $links[0]);
            $browser->visitReady($links[0]);
            $this->typeLabel($browser, 'Password Baru', 'NewOwnerPass123');
            $this->typeLabel($browser, 'Konfirmasi Password', 'NewOwnerPass123');
            $browser->press('Simpan Password Baru')->waitForLocation('/login')->waitForText('Password berhasil diperbarui. Silakan masuk dengan password baru.')->assertSee('Password berhasil diperbarui. Silakan masuk dengan password baru.');
            $this->enterCredentials($browser, $owner, $owner['password']);
            $browser->waitForText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.')->assertPathIs('/login');
            $this->enterCredentials($browser, $owner, 'NewOwnerPass123');
            $browser->waitForLocation('/admin')->assertVisible('button[aria-label="Account menu"]');
        });
    }

    public function test_owner_login_tc_log_004_logout_and_protected_route_redirect(): void
    {
        $owner = $this->fixture('owner-login');
        $this->browse(function (Browser $browser) use ($owner): void {
            $this->loginOwner($browser, $owner);
            $browser->waitUntil('document.querySelector(\'button[aria-label="Account menu"]\')?.hasAttribute("aria-haspopup")')->click('button[aria-label="Account menu"]')->waitFor('[role="menuitem"]')->press('Logout')->waitForLocation('/login')->visitReady($owner['base'].'/admin')->waitForLocation('/login')->assertPathIs('/login')->assertMissing('button[aria-label="Account menu"]');
        });
    }

    public function test_owner_login_tc_log_005_empty_and_unknown_domain_are_rejected(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/vendor-domain')->press('Masuk')->waitForText('Nama mitra wajib diisi.')->assertPathIs('/vendor-domain');
            $this->typeLabel($browser, 'Nama Mitra', 'klinik-tidak-ada-999');
            $browser->press('Masuk')->waitForText('Domain mitra tidak ditemukan')->assertPathIs('/vendor-domain');
        });
    }

    public function test_owner_login_tc_log_007_five_failures_server_lockout_countdown_and_recovery(): void
    {
        $owner = $this->fixture('owner-login');
        $this->browse(function (Browser $browser) use ($owner): void {
            $browser->visitReady($owner['base'].'/login');
            $this->typeLabel($browser, 'Email, username, atau nomor HP', $owner['email']);
            $this->typeLabel($browser, 'Password', 'WrongPassword123');
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $this->observeRequests($browser);
                $browser->press('Masuk');
                $this->assertSame(200, $this->responseStatus($browser, 'login'));
                $browser->waitForText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.')->assertSee('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.');
            }
            $this->typeLabel($browser, 'Password', $owner['password']);
            $this->observeRequests($browser);
            $browser->press('Masuk');
            $this->assertSame(200, $this->responseStatus($browser, 'login'));
            $remaining = $this->livewireGet($browser, 'vendor.auth.login', 'retryAfter');
            $this->assertGreaterThan(0, $remaining);
            $banner = str_contains((string) $browser->driver->executeScript('return document.body.innerText;'), 'Terlalu banyak percobaan. Coba lagi dalam');
            $disabled = $browser->driver->executeScript('return document.querySelector(\'button[type="submit"]\').disabled;');
            $browser->assertPathIs('/login');
            $deadline = microtime(true) + $remaining + 1;
            $browser->waitUsing(70, 500, fn () => microtime(true) >= $deadline);
            $browser->press('Masuk')->waitForLocation('/admin')->assertPathIs('/admin');
            $this->assertTrue($banner, 'Countdown banner must be visible during lockout.');
            $this->assertTrue($disabled, 'Login button must be disabled during lockout.');
        });
    }
}
