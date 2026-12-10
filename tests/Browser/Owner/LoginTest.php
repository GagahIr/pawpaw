<?php

namespace Tests\Browser\Owner;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class LoginTest extends DuskTestCase
{
    /** @param array<string, mixed> $owner */
    private function enterCredentials(Browser $browser, array $owner, string $password): void
    {
        $browser->visitReady($owner['base'].'/login');
        $this->typeLabel($browser, 'Email, username, atau nomor HP', $owner['email']);
        $this->typeLabel($browser, 'Password', $password);
        $browser->press('Masuk');
    }

    private function logoutOwnerFromHeader(Browser $browser): void
    {
        $browser->waitUntil('document.querySelector(\'button[aria-label="Account menu"]\')?.hasAttribute("aria-haspopup")')
            ->click('button[aria-label="Account menu"]')
            ->waitFor('[role="menuitem"]')
            ->press('Logout')
            ->waitForLocation('/login');
    }

    public function test_owner_login_tc_log_001_domain_lookup_redirects_and_email_login_reaches_dashboard(): void
    {
        $data = $this->fixture('owner-login-scenarios');
        $vendor = $data['vendorA'];
        $owner = $data['ownerA'];

        $this->browse(function (Browser $browser) use ($vendor, $owner): void {
            $browser->visitReady('/vendor-domain')->waitForText('Masuk melalui domain klinik Anda');
            $this->typeLabel($browser, 'Nama Mitra', $vendor['name']);

            $browser->waitUsing(
                10,
                100,
                fn (): bool => $this->livewireGet($browser, 'vendor.auth.domain', 'vendor_name') === $vendor['name'],
            )->waitForText($vendor['slug'].'.localhost:8765/login')
                ->press('Masuk')
                ->waitUsing(20, 100, fn (): bool => str_contains($browser->driver->getCurrentURL(), $vendor['slug'].'.localhost:8765/login'));

            $this->typeLabel($browser, 'Email, username, atau nomor HP', $owner['email']);
            $this->typeLabel($browser, 'Password', $owner['password']);
            $browser->press('Masuk')
                ->waitForLocation('/admin')
                ->assertPathIs('/admin')
                ->assertVisible('button[aria-label="Account menu"]');
        });
    }

    public function test_owner_login_tc_log_002_phone_country_code_username_and_remember_me(): void
    {
        $data = $this->fixture('owner-login-scenarios');
        $vendor = $data['vendorA'];
        $owner = $data['ownerA'];

        $this->browse(function (Browser $browser) use ($vendor, $owner): void {
            $browser->visitReady($vendor['base'].'/login');
            $this->typeLabel($browser, 'Email, username, atau nomor HP', $owner['plusPhone']);
            $this->typeLabel($browser, 'Password', $owner['password']);
            $browser->waitFor('[role="checkbox"]')->click('[role="checkbox"]');
            $browser->waitUsing(10, 100, fn (): bool => (bool) $this->livewireGet($browser, 'vendor.auth.login', 'remember') === true);

            $browser->press('Masuk')
                ->waitForLocation('/admin')
                ->assertPathIs('/admin');

            $this->logoutOwnerFromHeader($browser);

            // Reopen login page: saved identifier is prefilled and remember is checked
            $browser->visitReady($vendor['base'].'/login');
            $identifierSelector = $this->fieldSelector($browser, 'Email, username, atau nomor HP');
            $browser->assertInputValue($identifierSelector, $owner['plusPhone']);
            $this->assertTrue((bool) $this->livewireGet($browser, 'vendor.auth.login', 'remember'));

            // Also verify login using username without remember clears cookie
            $this->typeLabel($browser, 'Email, username, atau nomor HP', $owner['username']);
            $this->typeLabel($browser, 'Password', $owner['password']);
            $browser->click('[role="checkbox"]');
            $browser->waitUsing(10, 100, fn (): bool => (bool) $this->livewireGet($browser, 'vendor.auth.login', 'remember') === false);
            $browser->press('Masuk')->waitForLocation('/admin');

            $this->logoutOwnerFromHeader($browser);
            $browser->visitReady($vendor['base'].'/login');
            $browser->assertInputValue($this->fieldSelector($browser, 'Email, username, atau nomor HP'), '');
        });
    }

    public function test_owner_login_tc_log_003_email_link_reset_old_password_rejected_and_new_login(): void
    {
        $owner = $this->fixture('owner-login');

        $this->browse(function (Browser $browser) use ($owner): void {
            $browser->visitReady($owner['base'].'/login')->clickLink('Lupa password?');
            $this->typeLabel($browser, 'Email', $owner['email']);
            $browser->press('Kirim Tautan Reset Password')
                ->waitForText('Jika email terdaftar sebagai pemilik mitra, tautan reset password akan dikirim. Periksa email Anda.');

            $links = $this->fixture('owner-reset-link', $owner['email']);
            $this->assertCount(1, $links);
            $this->assertStringContainsString($owner['slug'].'.localhost:8765/reset-password/', $links[0]);

            $browser->visitReady($links[0]);
            $this->typeLabel($browser, 'Password Baru', 'NewOwnerPass123');
            $this->typeLabel($browser, 'Konfirmasi Password', 'NewOwnerPass123');
            $browser->press('Simpan Password Baru')
                ->waitForLocation('/login')
                ->waitForText('Password berhasil diperbarui. Silakan masuk dengan password baru.')
                ->assertSee('Password berhasil diperbarui. Silakan masuk dengan password baru.');

            $this->enterCredentials($browser, $owner, $owner['password']);
            $browser->waitForText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.')
                ->assertPathIs('/login');

            $this->enterCredentials($browser, $owner, 'NewOwnerPass123');
            $browser->waitForLocation('/admin')
                ->assertVisible('button[aria-label="Account menu"]');
        });
    }

    public function test_owner_login_tc_log_004_logout_and_protected_route_redirect(): void
    {
        $owner = $this->fixture('owner-login');

        $this->browse(function (Browser $browser) use ($owner): void {
            $this->loginOwner($browser, $owner);
            $this->logoutOwnerFromHeader($browser);

            $browser->visitReady($owner['base'].'/admin')
                ->waitForLocation('/login')
                ->assertPathIs('/login')
                ->assertMissing('button[aria-label="Account menu"]');
        });
    }

    public function test_owner_login_tc_log_005_empty_and_unknown_domain_are_rejected(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/vendor-domain')
                ->press('Masuk')
                ->waitForText('Nama mitra wajib diisi.')
                ->assertPathIs('/vendor-domain');

            $this->typeLabel($browser, 'Nama Mitra', 'klinik-tidak-ada-999');
            $browser->press('Masuk')
                ->waitForText('Domain mitra tidak ditemukan')
                ->assertPathIs('/vendor-domain');
        });
    }

    public function test_owner_login_tc_log_006_blank_fields_and_wrong_password_are_rejected(): void
    {
        $data = $this->fixture('owner-login-scenarios');
        $vendor = $data['vendorA'];
        $owner = $data['ownerA'];

        $this->browse(function (Browser $browser) use ($vendor, $owner): void {
            $browser->visitReady($vendor['base'].'/login')
                ->press('Masuk')
                ->waitForText('Email, username, atau nomor HP wajib diisi.')
                ->assertSee('Password wajib diisi.')
                ->assertPathIs('/login');

            $this->typeLabel($browser, 'Email, username, atau nomor HP', $owner['email']);
            $this->typeLabel($browser, 'Password', 'SalahPassword123');
            $browser->press('Masuk')
                ->waitForText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.')
                ->assertPathIs('/login');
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
                $browser->waitForText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.')
                    ->assertSee('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.');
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

    public function test_owner_login_tc_log_008_rejects_other_vendor_owner_and_client_account_on_subdomain(): void
    {
        $data = $this->fixture('owner-login-scenarios');
        $vendorA = $data['vendorA'];

        $this->browse(function (Browser $browser) use ($vendorA, $data): void {
            foreach ([$data['ownerB'], $data['client']] as $unauthorized) {
                $browser->visitReady($vendorA['base'].'/login');
                $this->typeLabel($browser, 'Email, username, atau nomor HP', $unauthorized['email']);
                $this->typeLabel($browser, 'Password', $unauthorized['password']);
                $browser->press('Masuk')
                    ->waitForText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.')
                    ->assertPathIs('/login');
            }
        });
    }

    public function test_owner_login_tc_log_009_enforces_guest_cross_role_and_unpaid_vendor_guards(): void
    {
        $data = $this->fixture('owner-login-scenarios');
        $vendorA = $data['vendorA'];
        $ownerA = $data['ownerA'];

        $this->browse(function (Browser $browser) use ($vendorA, $ownerA, $data): void {
            // 1. Guest accessing /{subdomain}/admin redirected to /login
            $browser->visitReady($vendorA['base'].'/admin')
                ->waitForLocation('/login')
                ->assertPathIs('/login');

            // 2. Logged-in Owner visiting /super-admin/dashboard redirected to /super-admin/login
            $this->loginOwner($browser, ['base' => $vendorA['base'], 'owner' => $ownerA]);
            $browser->visitReady('http://localhost:8765/super-admin/dashboard')
                ->waitForLocation('/super-admin/login')
                ->assertPathIs('/super-admin/login');

            // 3. Pending vendor Owner accessing /admin redirected to /payment/subscription
            $this->loginOwner($browser, $data['pending'], destination: '/payment/subscription');
            $browser->assertPathIs('/payment/subscription');

            // 4. Approved but inactive subscription vendor Owner accessing /admin redirected to /payment/subscription
            $this->loginOwner($browser, $data['inactive'], destination: '/payment/subscription');
            $browser->assertPathIs('/payment/subscription');
        });
    }
}
