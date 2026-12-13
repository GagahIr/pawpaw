<?php

namespace Tests\Unit\Owner\Registration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Components\IsolatedComponentTestCase;

#[Group('priority-registration-booking')]
class RegistrationRulesTest extends IsolatedComponentTestCase
{
    private function data(array $overrides = []): array
    {
        return array_replace([
            'vendor_name' => 'Klinik Prioritas', 'address' => 'Jl. Ijen 12 Malang',
            'contact' => '081111222233', 'email_vendor' => 'mitra@example.test', 'description' => '',
            'owner_name' => 'Pemilik Prioritas', 'phone_number' => '082222333344',
            'email' => 'owner@example.test', 'password' => 'Passw0rd123', 'agreePaymentTerms' => true,
        ], $overrides);
    }

    public function test_owner_tc_reg_003_blank_step_one_and_two_fields_fail_validation_without_database(): void
    {
        $validator = $this->validatorFor($this->unmountedComponent('vendor.register-form'), [
            'vendor_name' => '',
            'address' => '',
            'contact' => '',
            'email_vendor' => '',
            'description' => '',
            'owner_name' => '',
            'phone_number' => '',
            'email' => '',
            'password' => '',
            'agreePaymentTerms' => true,
        ]);

        $this->assertTrue($validator->fails());
        foreach (['vendor_name', 'address', 'contact', 'email_vendor', 'owner_name', 'phone_number', 'email', 'password'] as $field) {
            $this->assertTrue($validator->errors()->has($field), 'Expected required error for '.$field);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function invalidFormats(): array
    {
        return [
            'invalid vendor email' => ['email_vendor', 'bukan-email'],
            'short vendor contact' => ['contact', '08123'],
            'short owner phone' => ['phone_number', '08123'],
            'short owner password' => ['password', 'abc12'],
        ];
    }

    #[DataProvider('invalidFormats')]
    public function test_owner_tc_reg_006_invalid_format_and_length_rules_reject_without_database(string $field, string $value): void
    {
        $validator = $this->validatorFor($this->unmountedComponent('vendor.register-form'), $this->data([$field => $value]));

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has($field));
    }

    public static function conflictingContacts(): array
    {
        return ['email' => ['email', 'mitra@example.test'], 'phone' => ['phone_number', '081111222233']];
    }

    #[DataProvider('conflictingContacts')]
    public function test_owner_tc_reg_004_actual_rules_reject_conflicting_unsaved_contacts(string $field, string $value): void
    {
        $validator = $this->validatorFor($this->unmountedComponent('vendor.register-form'), $this->data([$field => $value]));

        // Keep the rejection contract even if the current server rules only protect uniqueness.
        $this->assertFalse($validator->passes(), 'Owner and vendor contacts must differ before either account exists.');
        $this->assertTrue($validator->errors()->has($field));
    }

    public static function agreements(): array
    {
        return ['unchecked' => [false, false], 'checked' => [true, true]];
    }

    #[DataProvider('agreements')]
    public function test_owner_tc_reg_007_actual_rules_require_payment_agreement(bool $agreement, bool $valid): void
    {
        $validator = $this->validatorFor($this->unmountedComponent('vendor.register-form'), $this->data(['agreePaymentTerms' => $agreement]));

        $this->assertSame($valid, $validator->passes());
        $this->assertSame(! $valid, $validator->errors()->has('agreePaymentTerms'));
    }
}
