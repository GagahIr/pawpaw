<?php

namespace Tests\Unit\Client\Registration;

use Flux\Flux;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Components\IsolatedComponentTestCase;

#[Group('priority-registration-booking')]
class RegistrationRulesTest extends IsolatedComponentTestCase
{
    /** @return array<string, mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Amanda Dealova',
            'username' => 'amanda_user1',
            'phone_number' => '081234567891',
            'email' => 'amanda@example.test',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123',
            'terms' => true,
        ], $overrides);
    }

    /** @return array<string, array{string, bool}> */
    public static function nameBoundaries(): array
    {
        return [
            'three characters' => ['Ana', false],
            'four characters' => ['Anas', true],
        ];
    }

    public function test_client_tc_reg_003_blank_fields_fail_validation_without_database(): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, [
            'name' => '',
            'username' => '',
            'phone_number' => '',
            'email' => '',
            'password' => '',
            'password_confirmation' => '',
            'terms' => false,
        ]);

        $this->assertTrue($validator->fails());
        $this->assertSame('Nama lengkap wajib diisi.', $validator->errors()->first('name'));
        $this->assertSame('Username wajib diisi.', $validator->errors()->first('username'));
        $this->assertSame('Nomor telepon wajib diisi.', $validator->errors()->first('phone_number'));
        $this->assertSame('Email wajib diisi.', $validator->errors()->first('email'));
        $this->assertSame('Password wajib diisi.', $validator->errors()->first('password'));
        $this->assertSame('Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.', $validator->errors()->first('terms'));
    }

    #[DataProvider('nameBoundaries')]
    public function test_client_tc_reg_004_actual_rules_enforce_name_boundary_without_database(string $name, bool $valid): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, $this->validPayload(['name' => $name]));

        $this->assertSame($valid, $validator->passes());
        if (! $valid) {
            $this->assertSame(['name'], $validator->errors()->keys());
            $this->assertSame('Nama lengkap minimal 4 karakter.', $validator->errors()->first('name'));
        }
    }

    public function test_client_tc_reg_005_invalid_username_format_is_rejected_without_database(): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, $this->validPayload(['username' => 'amanda @01']));

        $this->assertTrue($validator->fails());
        $this->assertSame(
            'Username hanya boleh berisi huruf, angka, tanda hubung (-), dan garis bawah (_).',
            $validator->errors()->first('username'),
        );
    }

    /** @return array<string, array{string}> */
    public static function invalidPhones(): array
    {
        return [
            'contains letters' => ['08123abc'],
            'too short' => ['0812345'],
            'long with letters' => ['08123456abc'],
        ];
    }

    #[DataProvider('invalidPhones')]
    public function test_client_tc_reg_007_invalid_phone_format_is_rejected_without_database(string $phone): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, $this->validPayload(['phone_number' => $phone]));

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('phone_number', $validator->errors()->toArray());
    }

    public function test_client_tc_reg_009_invalid_email_format_is_rejected_without_database(): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, $this->validPayload(['email' => 'amanda.example.com']));

        $this->assertTrue($validator->fails());
        $this->assertSame('Format email tidak valid.', $validator->errors()->first('email'));
    }

    public function test_client_tc_reg_011_short_password_is_rejected_without_database(): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, $this->validPayload([
            'password' => 'Pass12',
            'password_confirmation' => 'Pass12',
        ]));

        $this->assertTrue($validator->fails());
        $this->assertSame('Password minimal 8 karakter.', $validator->errors()->first('password'));
    }

    public function test_client_tc_reg_012_mismatched_password_confirmation_is_rejected_without_database(): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, $this->validPayload([
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd999',
        ]));

        $this->assertTrue($validator->fails());
        $this->assertSame('Konfirmasi password harus sama dengan password.', $validator->errors()->first('password'));
    }

    public function test_client_tc_reg_013_unchecked_terms_is_rejected_without_database(): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, $this->validPayload(['terms' => false]));

        $this->assertTrue($validator->fails());
        $this->assertSame(
            'Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.',
            $validator->errors()->first('terms'),
        );
    }

    public function test_client_tc_reg_014_google_registration_requires_accepted_terms_before_redirect(): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $component->terms = false;

        Flux::shouldReceive('toast')->once()->withArgs(
            fn (string $text, mixed $heading = null, int $duration = 5000, ?string $variant = null): bool => $text === 'Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.' && $variant === 'danger'
        );

        try {
            $component->registerWithGoogle();
            $this->fail('Google registration without accepted terms must fail validation.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Anda harus menyetujui Syarat & Ketentuan serta Kebijakan Privasi.',
                $exception->errors()['terms'][0],
            );
        }
    }
}
