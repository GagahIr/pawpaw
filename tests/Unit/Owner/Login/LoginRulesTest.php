<?php

namespace Tests\Unit\Owner\Login;

use App\Actions\Vendor\ResetVendorPasswordAction;
use App\Enums\SystemMessage;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Http\Middleware\EnsureVendorPaidSubscription;
use App\Models\Vendor;
use Flux\Flux;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportValidation\BaseValidate;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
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

    public function test_owner_login_tc_log_002_phone_number_variants_normalize_local_and_country_formats(): void
    {
        $component = $this->unmountedComponent('vendor.auth.login');
        $variants = (new ReflectionMethod($component, 'phoneNumberVariants'))->invoke($component, '+62 819-8765-4321');

        $this->assertContains('081987654321', $variants);
        $this->assertContains('6281987654321', $variants);
        $this->assertContains('+6281987654321', $variants);
    }

    public function test_owner_login_tc_log_006_blank_fields_fail_validation_without_database(): void
    {
        $component = $this->unmountedComponent('vendor.auth.login');
        $validator = $this->validatorFor($component, ['identifier' => '', 'password' => '']);

        $this->assertTrue($validator->fails());
        $this->assertSame('Email, username, atau nomor HP wajib diisi.', $validator->errors()->first('identifier'));
        $this->assertSame('Password wajib diisi.', $validator->errors()->first('password'));
    }

    public function test_owner_login_tc_log_009_paid_subscription_middleware_blocks_pending_and_inactive_vendors(): void
    {
        URL::defaults(['subdomain' => 'mitra-guard']);
        $middleware = new EnsureVendorPaidSubscription;

        $makeVendor = static function (array $attributes): Vendor {
            $vendor = new Vendor;
            $vendor->setDateFormat('Y-m-d H:i:s');
            $vendor->forceFill($attributes + ['slug' => 'mitra-guard']);

            return $vendor;
        };

        foreach ([
            ['status_verification' => VendorVerificationStatus::Pending, 'status_subscription' => VendorSubscriptionStatus::Inactive, 'subscription_expired_at' => null],
            ['status_verification' => VendorVerificationStatus::Approved, 'status_subscription' => VendorSubscriptionStatus::Inactive, 'subscription_expired_at' => null],
            ['status_verification' => VendorVerificationStatus::Approved, 'status_subscription' => VendorSubscriptionStatus::Active, 'subscription_expired_at' => now()->subDay()],
        ] as $attributes) {
            app('vendor.context')->set($makeVendor($attributes));

            $response = $middleware->handle(Request::create('/admin', 'GET'), fn (): Response => new Response('ok', 200));

            $this->assertInstanceOf(RedirectResponse::class, $response);
            $this->assertSame(route('vendor.payment.subscription', ['subdomain' => 'mitra-guard']), $response->getTargetUrl());
        }

        app('vendor.context')->set($makeVendor([
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addMonth(),
        ]));

        $allowed = $middleware->handle(Request::create('/admin', 'GET'), fn (): Response => new Response('ok', 200));
        $this->assertSame(200, $allowed->getStatusCode());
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
