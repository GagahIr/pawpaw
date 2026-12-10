<?php

namespace Tests\Unit\Owner\ProfileMitra;

use App\Enums\StaffPosition;
use App\Models\User;
use App\Models\Vendor;
use App\Policies\VendorPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\Components\IsolatedComponentTestCase;

class ProfileRulesTest extends IsolatedComponentTestCase
{
    public function test_owner_profile_mitra_tc_prof_001_initials_use_actual_component_method(): void
    {
        $form = $this->unmountedComponent('vendor.profile_vendor.profile-vendor');
        $form->vendor = new Vendor(['name' => 'Klinik PawPaw Malang']);
        $this->assertSame('KP', (new ReflectionMethod($form, 'getInitials'))->invoke($form));
    }

    public static function profileInputs(): array
    {
        return ['valid' => [[], true], 'missing name' => [['name' => ''], false],
            'email format' => [['email' => 'invalid'], false], 'missing address' => [['address' => ''], false],
            'missing contact' => [['contact' => ''], false]];
    }

    #[DataProvider('profileInputs')]
    public function test_owner_profile_mitra_tc_prof_004_original_rules_validate_fields_without_database(array $overrides, bool $valid): void
    {
        $form = $this->unmountedComponent('vendor.profile_vendor.profile-vendor');
        $form->vendor = new Vendor;
        $validator = $this->validatorFor($form, ['formData' => array_replace(['name' => 'Klinik PawPaw', 'email' => 'clinic@example.test',
            'address' => 'Jl. Ijen 45', 'contact' => '081234567001', 'description' => ''], $overrides)]);
        $this->assertSame($valid, $validator->passes());
    }

    public static function roles(): array
    {
        return ['owner' => [StaffPosition::Owner, true], 'front office' => [StaffPosition::FrontOffice, false]];
    }

    #[DataProvider('roles')]
    public function test_owner_profile_mitra_tc_prof_005_policy_checks_staff_position(StaffPosition $position, bool $allowed): void
    {
        $user = $this->mock(User::class);
        $user->shouldReceive('staffPosition')->once()->andReturn($position);
        $this->assertSame($allowed, (new VendorPolicy)->update($user));
    }
}
