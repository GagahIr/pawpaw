<?php

namespace Tests\Unit\Priority;

use App\DTOs\ManageStaffData;
use App\Enums\StaffPosition;
use App\Livewire\Admin\Datatables\ClinicBookingsTable;
use App\Livewire\Admin\Datatables\GroomingBookingsTable;
use App\Livewire\Admin\Datatables\PetHotelBookingsTable;
use App\Models\BookingClinic;
use App\Models\BookingGrooming;
use App\Models\BookingPetHotel;
use App\Models\User;
use App\Models\UserClient;
use App\Models\Vendor;
use App\Policies\VendorPolicy;
use App\Policies\VendorStaffPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

class OwnerWorkflowRulesTest extends IsolatedComponentTestCase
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

    public static function bookingStates(): array
    {
        $cases = [];
        foreach (['CLI' => [ClinicBookingsTable::class, BookingClinic::class], 'HTL' => [PetHotelBookingsTable::class, BookingPetHotel::class], 'GRM' => [GroomingBookingsTable::class, BookingGrooming::class]] as $code => [$table, $model]) {
            foreach (['pending' => ['confirm', 'reject', 'whatsapp'], 'confirmed' => ['complete', 'no_show', 'whatsapp'],
                'completed' => ['whatsapp'], 'rejected' => ['whatsapp'], 'cancelled' => ['whatsapp'], 'no_show' => ['whatsapp']] as $status => $actions) {
                $cases[$code.' '.$status] = [$table, $model, $status, $actions];
            }
        }

        return $cases;
    }

    #[DataProvider('bookingStates')]
    public function test_owner_booking_tc_book_002_003_004_005_actual_actions_follow_status(string $table, string $model, string $status, array $expected): void
    {
        $booking = (new $model)->setDateFormat('Y-m-d H:i:s');
        $booking->fill(['status' => $status, 'booking_date' => now()->subDays(4), 'time_slot' => 600,
            'start_date' => now()->subDays(4), 'end_date' => now()->subDays(2)]);
        $user = new User(['phone_number' => '081234567890']);
        $client = (new UserClient)->setRelation('user', $user);
        $booking->setRelation('userClient', $client);
        $buttons = (new $table)->actions($booking);
        $actual = array_values(array_map(fn ($button): string => $button->action, array_filter($buttons, fn ($button): bool => $button->can)));
        $this->assertSame($expected, $actual);
    }

    public static function phones(): array
    {
        $cases = [];
        foreach ([ClinicBookingsTable::class, PetHotelBookingsTable::class, GroomingBookingsTable::class] as $table) {
            foreach (['081234567890' => 'https://wa.me/6281234567890', '+6281234567890' => 'https://wa.me/6281234567890', '81234567890' => 'https://wa.me/6281234567890', 'abc' => null] as $input => $expected) {
                $cases[$table.' '.$input] = [$table, (string) $input, $expected];
            }
        }

        return $cases;
    }

    #[DataProvider('phones')]
    public function test_owner_booking_tc_book_004_whatsapp_uses_original_normalizer(string $table, string $phone, ?string $expected): void
    {
        $this->assertSame($expected, (new ReflectionMethod($table, 'whatsappUrl'))->invoke(new $table, $phone));
    }
}
