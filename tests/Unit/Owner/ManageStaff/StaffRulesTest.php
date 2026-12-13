<?php

namespace Tests\Unit\Owner\ManageStaff;

use App\DTOs\ManageStaffData;
use App\Enums\StaffPosition;
use App\Models\User;
use App\Policies\VendorStaffPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class StaffRulesTest extends IsolatedComponentTestCase
{
    public static function roles(): array
    {
        return ['owner' => [StaffPosition::Owner, true], 'front office' => [StaffPosition::FrontOffice, false]];
    }

    public function test_owner_manage_staff_tc_staff_001_dto_supports_blank_password_when_editing(): void
    {
        $data = ManageStaffData::fromArray(['name' => 'Staff FO', 'email' => 'fo@example.test', 'phone_number' => '081234567002', 'position' => 'front_office']);
        $this->assertSame('', $data->password);
        $this->assertSame('front_office', $data->position);
        $this->assertSame('fo@example.test', $data->email);
    }

    public static function personalProfileInputs(): array
    {
        return ['valid' => [[], true], 'short name' => [['name' => 'Ca'], false],
            'invalid email' => [['email' => 'invalid'], false], 'short username' => [['username' => 'abc'], false],
            'invalid phone' => [['phone_number' => 'abc'], false]];
    }

    #[DataProvider('personalProfileInputs')]
    public function test_owner_manage_staff_tc_staff_002_004_actual_personal_profile_rules(array $overrides, bool $valid): void
    {
        $form = $this->unmountedComponent('vendor.owner_profile.owner-profile');
        $form->user = new User;
        $validator = $this->validatorFor($form, ['formData' => array_replace([
            'name' => 'Owner PawPaw', 'username' => 'owner_pawpaw', 'email' => 'owner@example.test',
            'phone_number' => '081234567890',
        ], $overrides)]);
        $this->assertSame($valid, $validator->passes());
    }

    public static function staffInputs(): array
    {
        return ['short password' => [['password' => '123'], 'formData.password'],
            'bad email' => [['email' => 'invalid'], 'formData.email'],
            'elevated role' => [['position' => 'owner'], 'formData.position']];
    }

    #[DataProvider('staffInputs')]
    public function test_owner_manage_staff_tc_staff_003_actual_rules_reject_invalid_inputs(array $overrides, string $field): void
    {
        $form = $this->unmountedComponent('vendor.manage_staff.manage');
        $validator = $this->validatorFor($form, ['formData' => array_replace(['name' => 'Staff FO', 'email' => 'fo@example.test',
            'phone_number' => '081234567002', 'password' => 'PasswordFO123', 'position' => 'front_office'], $overrides)]);
        $this->assertFalse($validator->passes());
        $this->assertSame([$field], $validator->errors()->keys());
    }

    #[DataProvider('roles')]
    public function test_owner_manage_staff_tc_staff_003_policy_matrix_for_create_update_delete(StaffPosition $position, bool $allowed): void
    {
        $user = $this->mock(User::class);
        $user->shouldReceive('staffPosition')->times(3)->andReturn($position);
        $policy = new VendorStaffPolicy;
        $this->assertSame($allowed, $policy->create($user));
        $this->assertSame($allowed, $policy->update($user));
        $this->assertSame($allowed, $policy->delete($user));
    }
}
