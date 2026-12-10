<?php

namespace Tests\Unit\SuperAdmin\Login;

use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Components\IsolatedComponentTestCase;

class LoginRulesTest extends IsolatedComponentTestCase
{
    public static function loginInputs(): array
    {
        return ['empty' => ['', '', ['email', 'password']], 'email format' => ['invalid', 'Password123', ['email']]];
    }

    #[DataProvider('loginInputs')]
    public function test_super_admin_login_tc_log_003_validation_never_calls_authentication(string $email, string $password, array $fields): void
    {
        $form = $this->unmountedComponent('super_admin.auth.login');
        $form->email = $email;
        $form->password = $password;
        Auth::shouldReceive('guard')->never();
        try {
            $form->login();
            $this->fail('Invalid input must be rejected before authentication.');
        } catch (ValidationException $exception) {
            $this->assertSame($fields, array_keys($exception->errors()));
        }
    }

    public function test_super_admin_login_tc_log_004_limiter_blocks_without_auth_attempt_and_reports_retry(): void
    {
        $form = $this->unmountedComponent('super_admin.auth.login');
        $form->email = 'admin@example.test';
        $form->password = 'Password123';
        RateLimiter::shouldReceive('tooManyAttempts')->once()->with('super-admin-login:admin@example.test|127.0.0.1', 5)->andReturn(true);
        RateLimiter::shouldReceive('availableIn')->once()->andReturn(42);
        Auth::shouldReceive('guard')->never();
        try {
            $form->login();
            $this->fail('A throttled request must not authenticate.');
        } catch (ValidationException $exception) {
            $this->assertSame(42, $form->retryAfter);
            $this->assertArrayHasKey('email', $exception->errors());
        }
    }

    public static function deniedRoles(): array
    {
        return ['client' => ['client', false], 'owner' => ['owner', false], 'front office' => ['front_office', false], 'deleted admin' => ['super_admin', true]];
    }

    #[DataProvider('deniedRoles')]
    public function test_super_admin_login_tc_log_005_original_login_logs_out_disallowed_account(string $role, bool $deleted): void
    {
        $user = (new User)->setRawAttributes(['id' => 7, 'deleted_at' => $deleted ? '2026-12-01 00:00:00' : null]);
        $user->setRelation('role', new Role(['name' => $role]));
        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('attempt')->once()->andReturn(true);
        $guard->shouldReceive('user')->once()->andReturn($user);
        $guard->shouldReceive('logout')->once();
        Auth::shouldReceive('guard')->with('web')->andReturn($guard);
        RateLimiter::shouldReceive('tooManyAttempts')->once()->andReturn(false);
        $form = $this->unmountedComponent('super_admin.auth.login');
        $form->email = 'admin@example.test';
        $form->password = 'Password123';
        try {
            $form->login();
            $this->fail('Wrong roles must be logged out.');
        } catch (ValidationException $exception) {
            $this->assertSame('Anda tidak memiliki akses Super Admin.', $exception->errors()['email'][0]);
        }
    }

    #[DataProvider('deniedRoles')]
    public function test_super_admin_login_tc_log_006_original_middleware_denies_in_memory_roles(string $role, bool $deleted): void
    {
        $user = (new User)->setRawAttributes(['deleted_at' => $deleted ? '2026-12-01 00:00:00' : null]);
        $user->setRelation('role', new Role(['name' => $role]));
        $request = Request::create('/super-admin/dashboard');
        $request->setUserResolver(fn () => $user);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Akses ditolak.');
        (new EnsureSuperAdmin)->handle($request, fn () => new Response('must not run'));
    }
}
