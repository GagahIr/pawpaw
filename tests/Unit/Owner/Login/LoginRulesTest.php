<?php

namespace Tests\Unit\Owner\Login;

use App\Actions\Vendor\ResetVendorPasswordAction;
use App\Enums\SystemMessage;
use Flux\Flux;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportValidation\BaseValidate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class LoginRulesTest extends IsolatedComponentTestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function invalidPasswords(): array
    {
        return [
            'short password' => ['short', 'short', 'min'],
            'mismatched confirmation' => ['NewOwnerPass123', 'DifferentPass123', 'confirmed'],
        ];
    }

    #[DataProvider('invalidPasswords')]
    public function test_owner_login_tc_log_003_invalid_password_never_reaches_reset_action(string $password, string $confirmation, string $rule): void
    {
        $component = $this->unmountedComponent('vendor.auth.reset-password');
        $component->email = 'owner@example.test';
        $component->token = 'test-token';
        $component->password = $password;
        $component->password_confirmation = $confirmation;
        $action = $this->mock(ResetVendorPasswordAction::class);
        $action->shouldNotReceive('execute');
        Flux::shouldReceive('toast')->once()->withArgs(fn (string $text, mixed $heading = null, int $duration = 5000, ?string $variant = null): bool => $text !== '' && $variant === 'danger');

        try {
            $component->resetPassword($action);
            $this->fail('Invalid input must be rejected before the action executes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(ucfirst($rule), $exception->validator->failed()['password']);
            $this->assertSame('', $component->password);
            $this->assertSame('', $component->password_confirmation);
        }
    }

    public function test_owner_login_tc_log_005_empty_domain_is_rejected_before_any_query(): void
    {
        $component = $this->unmountedComponent('vendor.auth.domain');
        $component->getAttributes()->each(function ($attribute): void {
            if ($attribute instanceof BaseValidate) {
                $attribute->boot();
            }
        });

        try {
            $component->submit();
            $this->fail('Empty domain must not redirect.');
        } catch (ValidationException $exception) {
            $this->assertSame('Nama mitra wajib diisi.', $exception->errors()['vendor_name'][0]);
        }
    }

    public function test_owner_login_tc_log_004_actual_logout_handler_invalidates_session_and_rotates_csrf_token(): void
    {
        URL::defaults(['subdomain' => 'owner-unit']);
        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('logout')->once();
        Auth::shouldReceive('guard')->once()->with('vendor')->andReturn($guard);
        $session = $this->mock(Session::class);
        $session->shouldReceive('invalidate')->once()->andReturn(true);
        $session->shouldReceive('regenerateToken')->once();
        $request = Request::create('/logout', 'POST');
        $request->setLaravelSession($session);
        $handler = app('router')->getRoutes()->getByName('vendor.admin.logout')->getAction('uses');

        $response = $handler($request);

        $this->assertSame(route('vendor.login', ['subdomain' => 'owner-unit']), $response->getTargetUrl());
    }

    public function test_owner_login_tc_log_007_blocked_attempt_never_checks_credentials(): void
    {
        $component = $this->unmountedComponent('vendor.auth.login');
        $component->identifier = 'owner@example.test';
        $component->password = 'CorrectPassword123';
        RateLimiter::shouldReceive('tooManyAttempts')->once()->withArgs(fn (string $key, int $limit): bool => str_starts_with($key, 'owner@example.test|') && $limit === 5)->andReturn(true);
        RateLimiter::shouldReceive('availableIn')->once()->andReturn(42);
        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldNotReceive('attempt');
        Event::fake([Lockout::class]);
        Auth::shouldReceive('hasResolvedGuards')->andReturn(false);
        Auth::shouldReceive('guard')->with('vendor')->andReturn($guard);

        $component->login();

        $this->assertSame(42, $component->retryAfter);
        Event::assertDispatched(Lockout::class);
    }

    public function test_owner_login_tc_log_007_failed_credentials_increment_limiter_once(): void
    {
        $component = $this->unmountedComponent('vendor.auth.login');
        $component->identifier = 'owner@example.test';
        $component->password = 'WrongPassword123';
        RateLimiter::shouldReceive('tooManyAttempts')->once()->andReturn(false);
        RateLimiter::shouldReceive('hit')->once()->andReturn(1);
        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('attempt')->once()->withArgs(fn (array $credentials, bool $remember): bool => $credentials['password'] === 'WrongPassword123' && ! $remember)->andReturn(false);
        Auth::shouldReceive('guard')->once()->with('vendor')->andReturn($guard);

        try {
            $component->login();
            $this->fail('Wrong credentials must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(SystemMessage::INVALID_CREDENTIALS->value, $exception->errors()['identifier'][0]);
        }
    }
}
