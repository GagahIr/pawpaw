<?php

namespace Tests\Unit\Client\Login;

use App\Actions\Client\LoginClientAction;
use App\Actions\Client\ResetClientPasswordAction;
use App\Actions\Client\SendClientPasswordResetLinkAction;
use App\DTOs\GoogleOAuthContextData;
use App\DTOs\LoginClientData;
use App\Services\GoogleOAuthService;
use Flux\Flux;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class LoginRulesTest extends IsolatedComponentTestCase
{
    public function test_client_login_tc_log_001_normalizes_email_identifier_before_action(): void
    {
        $component = $this->unmountedComponent('client.auth.login');
        $component->identifier = '  AMANDA@Example.COM  ';
        $component->password = 'Passw0rd123';
        $component->remember = false;

        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('check')->once()->andReturn(false);
        Auth::shouldReceive('guard')->once()->with('client')->andReturn($guard);

        $action = $this->mock(LoginClientAction::class);
        $action->shouldReceive('execute')->once()->withArgs(function (LoginClientData $data): bool {
            return $data->identifier === 'amanda@example.com'
                && $data->password === 'Passw0rd123'
                && $data->remember === false;
        });

        $response = $component->login($action);

        $this->assertNotNull($response);
        $this->assertSame(route('client.dashboard'), $response->getTargetUrl());
        $this->assertSame('', $component->password);
    }

    public function test_client_login_tc_log_002_normalizes_formatted_phone_and_forwards_remember_flag(): void
    {
        $component = $this->unmountedComponent('client.auth.login');
        $component->identifier = ' (0812) 3456-7890 ';
        $component->password = 'Passw0rd123';
        $component->remember = true;

        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('check')->once()->andReturn(false);
        Auth::shouldReceive('guard')->once()->with('client')->andReturn($guard);

        $action = $this->mock(LoginClientAction::class);
        $action->shouldReceive('execute')->once()->withArgs(function (LoginClientData $data): bool {
            return $data->identifier === '081234567890'
                && $data->password === 'Passw0rd123'
                && $data->remember === true;
        });

        $response = $component->login($action);

        $this->assertNotNull($response);
        $this->assertSame(route('client.dashboard'), $response->getTargetUrl());
        $this->assertSame('081234567890', $component->identifier);
    }

    public function test_client_login_tc_log_003_google_oauth_service_builds_pkce_url_and_parses_profile(): void
    {
        config([
            'services.google.client_id' => 'client-id-test',
            'services.google.client_secret' => 'client-secret-test',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        $service = new GoogleOAuthService;
        $this->assertTrue($service->configured());

        $context = $service->createContext(registration: false, remember: true);
        $restored = GoogleOAuthContextData::fromSession($context->toArray());
        $this->assertNotNull($restored);
        $this->assertSame($context->state, $restored->state);
        $this->assertTrue($restored->remember);
        $this->assertFalse($restored->registration);
        $this->assertNull(GoogleOAuthContextData::fromSession(['state' => 'only-state']));

        $url = $service->authorizationUrl($context);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $context->verifier, true)), '+/', '-_'), '=');
        $this->assertSame('client-id-test', $query['client_id']);
        $this->assertSame($context->state, $query['state']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame($expectedChallenge, $query['code_challenge']);

        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access-token']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-001',
                'email' => 'Amanda.SSO@Gmail.com',
                'email_verified' => true,
                'name' => 'Amanda SSO',
            ]),
        ]);

        $clientData = $service->clientData('auth-code-123', $context);

        $this->assertSame('google-sub-001', $clientData->googleId);
        $this->assertSame('amanda.sso@gmail.com', $clientData->email);
        $this->assertTrue($clientData->emailVerified);
        $this->assertTrue($clientData->remember);
    }

    /** @return array<string, array{string, string, string}> */
    public static function invalidResetPasswords(): array
    {
        return [
            'short password' => ['short', 'short', 'min'],
            'mismatched confirmation' => ['PassBaru2026', 'BedaBanget2026', 'confirmed'],
            'multibyte over 72 bytes' => [str_repeat('é', 37), str_repeat('é', 37), 'password'],
        ];
    }

    public function test_client_login_tc_log_004_forgot_password_rejects_invalid_email_before_action(): void
    {
        $component = $this->unmountedComponent('client.auth.forgot-password');
        $component->email = 'bukan-email';

        $action = $this->mock(SendClientPasswordResetLinkAction::class);
        $action->shouldNotReceive('execute');
        Flux::shouldReceive('toast')->once()->withArgs(
            fn (string $text, mixed $heading = null, int $duration = 5000, ?string $variant = null): bool => $text === 'Format email tidak valid.' && $variant === 'danger'
        );

        try {
            $component->sendResetLink($action);
            $this->fail('Invalid email must be rejected before sending reset link.');
        } catch (ValidationException $exception) {
            $this->assertSame('Format email tidak valid.', $exception->errors()['email'][0]);
        }
    }

    #[DataProvider('invalidResetPasswords')]
    public function test_client_login_tc_log_004_reset_password_rejects_invalid_password_before_action(string $password, string $confirmation, string $expectedKey): void
    {
        $component = $this->unmountedComponent('client.auth.reset-password');
        $component->email = 'amanda@example.com';
        $component->token = 'valid-token';
        $component->password = $password;
        $component->password_confirmation = $confirmation;

        $action = $this->mock(ResetClientPasswordAction::class);
        $action->shouldNotReceive('execute');
        Flux::shouldReceive('toast')->once()->withArgs(
            fn (string $text, mixed $heading = null, int $duration = 5000, ?string $variant = null): bool => $text !== '' && $variant === 'danger'
        );

        try {
            $component->resetPassword($action);
            $this->fail('Invalid reset password input must be rejected before action.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
            if ($expectedKey !== 'password') {
                $this->assertArrayHasKey(ucfirst($expectedKey), $exception->validator->failed()['password']);
            }
            $this->assertSame('', $component->password);
            $this->assertSame('', $component->password_confirmation);
        }
    }

    public function test_client_login_tc_log_005_actual_logout_handler_invalidates_session_and_rotates_csrf_token(): void
    {
        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('logout')->once();
        Auth::shouldReceive('guard')->once()->with('client')->andReturn($guard);

        $session = $this->mock(Session::class);
        $session->shouldReceive('invalidate')->once()->andReturn(true);
        $session->shouldReceive('regenerateToken')->once();

        $request = Request::create('/logout', 'POST');
        $request->setLaravelSession($session);
        $handler = app('router')->getRoutes()->getByName('client.logout')->getAction('uses');

        $response = $handler($request);

        $this->assertSame(url('/'), $response->getTargetUrl());
    }

    /** @return array<string, array{string, string, list<string>}> */
    public static function blankLoginInputs(): array
    {
        return [
            'both empty' => ['', '', ['identifier', 'password']],
            'identifier empty' => ['', 'Passw0rd123', ['identifier']],
            'password empty' => ['amanda@example.com', '', ['password']],
        ];
    }

    #[DataProvider('blankLoginInputs')]
    public function test_client_login_tc_log_006_blank_fields_never_reach_login_action(string $identifier, string $password, array $expectedErrorFields): void
    {
        $component = $this->unmountedComponent('client.auth.login');
        $component->identifier = $identifier;
        $component->password = $password;

        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('check')->once()->andReturn(false);
        Auth::shouldReceive('guard')->once()->with('client')->andReturn($guard);

        $action = $this->mock(LoginClientAction::class);
        $action->shouldNotReceive('execute');
        Flux::shouldReceive('toast')->once()->withArgs(
            fn (string $text, mixed $heading = null, int $duration = 5000, ?string $variant = null): bool => $text !== '' && $variant === 'danger'
        );

        try {
            $component->login($action);
            $this->fail('Blank fields must be rejected before calling LoginClientAction.');
        } catch (ValidationException $exception) {
            foreach ($expectedErrorFields as $field) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
            $this->assertSame('', $component->password);
        }
    }

    /** @return array<string, array{string, string, string}> */
    public static function invalidFormatInputs(): array
    {
        return [
            'invalid email' => ['amanda@', 'Passw0rd123', 'identifier'],
            'short phone' => ['08123', 'Passw0rd123', 'identifier'],
            'alphanumeric phone' => ['08abc4567890', 'Passw0rd123', 'identifier'],
            'short password' => ['amanda@example.com', 'short', 'password'],
            'multibyte password over 72 bytes' => ['amanda@example.com', str_repeat('é', 37), 'password'],
        ];
    }

    #[DataProvider('invalidFormatInputs')]
    public function test_client_login_tc_log_007_invalid_formats_never_reach_login_action(string $identifier, string $password, string $expectedField): void
    {
        $component = $this->unmountedComponent('client.auth.login');
        $component->identifier = $identifier;
        $component->password = $password;

        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('check')->once()->andReturn(false);
        Auth::shouldReceive('guard')->once()->with('client')->andReturn($guard);

        $action = $this->mock(LoginClientAction::class);
        $action->shouldNotReceive('execute');
        Flux::shouldReceive('toast')->once()->withArgs(
            fn (string $text, mixed $heading = null, int $duration = 5000, ?string $variant = null): bool => $text !== '' && $variant === 'danger'
        );

        try {
            $component->login($action);
            $this->fail('Invalid format must be rejected before calling LoginClientAction.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($expectedField, $exception->errors());
            $this->assertSame('', $component->password);
        }
    }

    public function test_client_login_tc_log_009_throttled_attempt_never_checks_credentials(): void
    {
        $expectedKey = 'client-login:'.hash('sha256', 'amanda@example.com|127.0.0.1');
        RateLimiter::shouldReceive('tooManyAttempts')->once()->with($expectedKey, 5)->andReturn(true);
        RateLimiter::shouldReceive('availableIn')->once()->with($expectedKey)->andReturn(45);
        Auth::shouldReceive('guard')->never();

        try {
            (new LoginClientAction)->execute(new LoginClientData('amanda@example.com', 'Passw0rd123', false));
            $this->fail('Throttled attempt must be rejected before checking guard credentials.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Terlalu banyak percobaan login. Coba lagi dalam 45 detik.',
                $exception->errors()['identifier'][0],
            );
        }
    }
}
