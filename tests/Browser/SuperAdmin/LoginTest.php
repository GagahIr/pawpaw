<?php

namespace Tests\Browser\SuperAdmin;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class LoginTest extends DuskTestCase
{
    public function test_super_admin_login_tc_log_001_remember_cookie_restores_session(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginAdmin($browser, $data['admin'], true);
            $remember = array_values(array_filter($browser->driver->manage()->getCookies(), fn ($cookie) => str_starts_with($cookie['name'], 'remember_web_')));
            $this->assertCount(1, $remember);
            $this->assertGreaterThan(time(), $remember[0]['expiry']);
            $browser->driver->manage()->deleteAllCookies();
            $browser->driver->manage()->addCookie($remember[0]);
            $browser->visitReady('/super-admin/dashboard')->waitForLocation('/super-admin/dashboard')->assertSee('Total pendapatan');
        });
    }

    public function test_super_admin_login_tc_log_002_logout_rotates_csrf_and_protects_dashboard(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginAdmin($browser, $data['admin']);
            $csrf = $browser->attribute('form[action$="/super-admin/logout"] input[name="_token"]', 'value');
            $browser->waitUntil('document.querySelector(\'button[aria-label="Account menu"]\')?.hasAttribute("aria-haspopup")');
            $browser->click('button[aria-label="Account menu"]')->waitFor('[role="menuitem"]')->press('Logout')->waitForLocation('/super-admin/login');
            $newCsrf = $browser->attribute('script[data-csrf]', 'data-csrf');
            $this->assertNotEmpty($newCsrf);
            $this->assertNotSame($csrf, $newCsrf);
            $browser->visitReady('/super-admin/dashboard')->waitForLocation('/super-admin/login');
        });
    }

    public static function invalidInputs(): array
    {
        return ['empty' => ['', ''], 'email-format' => ['invalid-email', 'SuperPass123']];
    }

    #[DataProvider('invalidInputs')]
    public function test_super_admin_login_tc_log_003_server_validation_rejects_input(string $email, string $password): void
    {
        $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($email, $password): void {
            $browser->visitReady('/super-admin/login');
            $this->typeLabel($browser, 'Email', $email);
            $this->typeLabel($browser, 'Password', $password);
            $this->assertSame(200, $this->callLivewire($browser, 'super_admin.auth.login', 'login')['status']);
            $browser->waitFor('[data-flux-error]')->assertPathIs('/super-admin/login')->visitReady('/super-admin/dashboard')->waitForLocation('/super-admin/login');
        });
    }

    public function test_super_admin_login_tc_log_004_fifth_message_lockout_and_real_ttl(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $browser->visitReady('/super-admin/login');
            $this->typeLabel($browser, 'Email', $data['admin']['email']);
            $this->typeLabel($browser, 'Password', 'WrongPassword123');
            $fifthMessage = '';
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $this->assertSame(200, $this->callLivewire($browser, 'super_admin.auth.login', 'login')['status']);
                $browser->waitFor('[data-flux-error]');
                $message = $browser->text('[data-flux-error]');
                if ($attempt < 5) {
                    $this->assertSame($data['authFailed'], $message);
                } else {
                    $fifthMessage = $message;
                }
            }
            $browser->waitForText('Terlalu banyak percobaan login.')->assertDisabled('button[type="submit"]');
            $this->typeLabel($browser, 'Password', $data['admin']['password']);
            $this->callLivewire($browser, 'super_admin.auth.login', 'login');
            $browser->assertPathIs('/super-admin/login')->waitUntil('!document.querySelector(\'button[type="submit"]\').disabled', 65);
            $browser->press('Masuk')->waitForLocation('/super-admin/dashboard');
            $this->assertSame($data['authFailed'], $fifthMessage, 'Spreadsheet requires auth.failed on attempt five; actual: '.$fifthMessage);
        });
    }

    public static function deniedRoles(): array
    {
        return ['client' => ['client'], 'owner' => ['owner'], 'front-office' => ['front_office'], 'deleted-admin' => ['deleted-admin']];
    }

    #[DataProvider('deniedRoles')]
    public function test_super_admin_login_tc_log_005_wrong_role_or_deleted_account_is_denied(string $role): void
    {
        $this->fixture('super-admin');
        $account = $this->fixture('super-admin-account', $role);
        $this->browse(function (Browser $browser) use ($account): void {
            $browser->visitReady('/super-admin/login');
            $this->typeLabel($browser, 'Email', $account['email']);
            $this->typeLabel($browser, 'Password', $account['password']);
            $browser->press('Masuk')->waitForText('Anda tidak memiliki akses Super Admin.')->assertSee('Anda tidak memiliki akses Super Admin.')->visitReady('/super-admin/dashboard')->waitForLocation('/super-admin/login')->assertPathIs('/super-admin/login');
        });
    }

    public static function protectedRoutes(): array
    {
        return array_combine($paths = ['dashboard', 'manage-users', 'manage-transactions', 'manage-vendors', 'verification-vendors'], array_map(fn ($path) => [$path], $paths));
    }

    #[DataProvider('protectedRoutes')]
    public function test_super_admin_login_tc_log_006_guest_routes_redirect_to_login(string $path): void
    {
        $this->browse(fn (Browser $browser) => $browser->visitReady('/super-admin/'.$path)->waitForLocation('/super-admin/login')->assertPathIs('/super-admin/login'));
    }

    public function test_super_admin_login_tc_log_006_client_guard_does_not_grant_web_access(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data['client']);
            $browser->visitReady('/super-admin/dashboard')->waitForLocation('/super-admin/login')->assertPathIs('/super-admin/login');
        });
    }
}
