<?php

namespace Tests\Unit\Client\Registration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Components\IsolatedComponentTestCase;

#[Group('priority-registration-booking')]
class RegistrationRulesTest extends IsolatedComponentTestCase
{
    public static function nameBoundaries(): array
    {
        return ['three characters' => ['Ana', false], 'four characters' => ['Anas', true]];
    }

    #[DataProvider('nameBoundaries')]
    public function test_client_tc_reg_004_actual_rules_enforce_name_boundary_without_database(string $name, bool $valid): void
    {
        $component = $this->unmountedComponent('client.auth.register');
        $validator = $this->validatorFor($component, [
            'name' => $name, 'username' => 'ana_user1', 'phone_number' => '081234567891',
            'email' => 'ana@example.test', 'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123', 'terms' => true,
        ]);

        $this->assertSame($valid, $validator->passes());
        if (! $valid) {
            $this->assertSame(['name'], $validator->errors()->keys());
            $this->assertSame('Nama lengkap minimal 4 karakter.', $validator->errors()->first('name'));
        }
    }
}
