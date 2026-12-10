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
