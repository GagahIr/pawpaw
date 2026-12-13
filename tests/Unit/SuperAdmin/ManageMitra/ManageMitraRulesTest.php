<?php

namespace Tests\Unit\SuperAdmin\ManageMitra;

use App\Enums\DayOfWeek;
use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\CategoryService;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOperatingHour;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use App\Models\VendorStaff;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\Components\IsolatedComponentTestCase;

class ManageMitraRulesTest extends IsolatedComponentTestCase
{
    /** @return array<string, mixed> */
    private function validPayload(): array
    {
        return [
            'editData' => [
                'vendor' => [
                    'name' => 'Klinik PawPaw Malang',
                    'email' => 'klinik@example.test',
                    'contact' => '081234567890',
                    'address' => 'Jl. Ijen No. 10',
                    'description' => 'Klinik hewan',
                    'latitude' => '-7.97',
                    'longitude' => '112.63',
                    'status_verification' => 'approved',
                    'status_subscription' => 'active',
                ],
                'staff' => [[
                    'id' => 1,
                    'user_id' => 5,
                    'position' => 'owner',
                    'name' => 'Owner Klinik',
                    'email' => 'owner@example.test',
                    'phone_number' => '081234567891',
                    'password' => '',
                ]],
                'services' => [[
                    'id' => 2,
                    'category_name' => 'Clinic',
                    'status_service' => true,
                    'items' => [[
                        'id' => 3,
                        'name' => 'Konsultasi Umum',
                        'price' => 125000,
                        'duration' => 60,
                        'capacity' => 2,
                    ]],
                ]],
                'hours' => [[
                    'day_of_week' => 0,
                    'day_name' => 'Senin',
                    'open_time' => '08:00',
                    'close_time' => '18:00',
                    'is_closed' => false,
                ]],
            ],
        ];
    }

    public function test_super_admin_mitra_tc_mitr_003_edit_mapping_hydrates_four_tabs_without_exposing_password(): void
    {
        $vendor = (new Vendor)->setRawAttributes([
            'id' => 9,
            'name' => 'Klinik Unit',
            'email' => 'unit@example.test',
            'contact' => '081234567890',
            'address' => 'Jl. Unit 1',
            'description' => 'Deskripsi unit',
            'latitude' => '-7.9',
            'longitude' => '112.6',
            'status_verification' => VendorVerificationStatus::Approved->value,
            'status_subscription' => VendorSubscriptionStatus::Active->value,
        ]);
        $user = (new User)->setRawAttributes([
            'id' => 21,
            'name' => 'Owner Unit',
            'email' => 'owner-unit@example.test',
            'phone_number' => '081299990000',
            'password' => 'hashed-secret-never-exposed',
        ]);
        $staff = (new VendorStaff)->setRawAttributes(['id' => 31, 'user_id' => 21, 'position' => StaffPosition::Owner->value]);
        $staff->setRelation('user', $user);

        $category = (new CategoryService)->setRawAttributes(['id' => 1, 'name' => 'Clinic']);
        $item = (new VendorServiceItem)->setRawAttributes(['id' => 41, 'name' => 'Vaksin', 'price' => 150000, 'duration' => 45, 'capacity' => 2]);
        $service = (new VendorService)->setRawAttributes(['id' => 51, 'status_service' => true]);
        $service->setRelation('categoryService', $category)->setRelation('vendorServiceItems', collect([$item]));

        $monday = (new VendorOperatingHour)->setRawAttributes(['day_of_week' => DayOfWeek::Monday->value, 'open_time' => '08:30:00', 'close_time' => '19:00:00', 'is_closed' => false]);
        $vendor->setRelation('vendorStaff', collect([$staff]))
            ->setRelation('vendorServices', collect([$service]))
            ->setRelation('vendorOperatingHours', collect([$monday]));

        $component = $this->unmountedComponent('super_admin.manage_vendor.manage-vendor');
        $mapped = (new ReflectionMethod($component, 'mapVendorForEdit'))->invoke($component, $vendor);

        $this->assertSame('Klinik Unit', $mapped['vendor']['name']);
        $this->assertSame('approved', $mapped['vendor']['status_verification']);
        $this->assertSame('', $mapped['staff'][0]['password']);
        $this->assertSame('Owner Unit', $mapped['staff'][0]['name']);
        $this->assertSame('Clinic', $mapped['services'][0]['category_name']);
        $this->assertSame(150000, $mapped['services'][0]['items'][0]['price']);
        $this->assertCount(7, $mapped['hours']);
        $this->assertSame('08:30', $mapped['hours'][0]['open_time']);
        $this->assertSame('19:00', $mapped['hours'][0]['close_time']);
        $this->assertSame('09:00', $mapped['hours'][1]['open_time']);
    }

    public static function invalidProfileAndStaffCases(): array
    {
        return [
            'empty vendor name' => ['editData.vendor.name', ''],
            'empty vendor address' => ['editData.vendor.address', ''],
            'invalid vendor email' => ['editData.vendor.email', 'not-an-email'],
            'invalid verification status' => ['editData.vendor.status_verification', 'unknown'],
            'short staff password' => ['editData.staff.0.password', '12345'],
            'invalid staff email' => ['editData.staff.0.email', 'bad-staff-email'],
        ];
    }

    #[DataProvider('invalidProfileAndStaffCases')]
    public function test_super_admin_mitra_tc_mitr_004_profile_and_staff_rules_reject_invalid_inputs_without_database(string $key, mixed $value): void
    {
        $component = $this->unmountedComponent('super_admin.manage_vendor.manage-vendor');
        $payload = $this->validPayload();
        data_set($payload, $key, $value);
        $component->selectedVendorId = 9;
        $component->editData = $payload['editData'];

        $validator = $this->validatorFor($component, $payload, $this->componentRules($component, 'rules'));

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey($key, $validator->errors()->toArray());
    }

    public static function invalidServiceAndHourCases(): array
    {
        return [
            'empty item name' => ['editData.services.0.items.0.name', ''],
            'negative price' => ['editData.services.0.items.0.price', -100],
            'zero duration' => ['editData.services.0.items.0.duration', 0],
            'zero capacity' => ['editData.services.0.items.0.capacity', 0],
            'invalid open time' => ['editData.hours.0.open_time', '25:99'],
            'invalid close time' => ['editData.hours.0.close_time', '99:00'],
        ];
    }

    #[DataProvider('invalidServiceAndHourCases')]
    public function test_super_admin_mitra_tc_mitr_005_service_and_hour_rules_reject_invalid_inputs_without_database(string $key, mixed $value): void
    {
        $component = $this->unmountedComponent('super_admin.manage_vendor.manage-vendor');
        $payload = $this->validPayload();
        data_set($payload, $key, $value);
        $component->selectedVendorId = 9;
        $component->editData = $payload['editData'];

        $validator = $this->validatorFor($component, $payload, $this->componentRules($component, 'rules'));

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey($key, $validator->errors()->toArray());
    }
}
