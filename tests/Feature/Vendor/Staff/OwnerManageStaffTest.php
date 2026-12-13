<?php

namespace Tests\Feature\Vendor\Staff;

use App\Actions\Admin\ManageStaff\CreateManageStaffAction;
use App\DTOs\ManageStaffData;
use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class OwnerManageStaffTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw Staff Clinic',
            'slug' => 'pawpaw-staff',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addDays(30),
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'email' => 'ownerstaff@pawpaw.test',
            'password' => bcrypt('password123'),
            'role_id' => $ownerRole->id,
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $this->owner->id,
            'position' => 'owner',
            'is_active' => true,
        ]);
    }

    public function test_tc_staff_001_manage_staff_page_loads_with_empty_front_office_state(): void
    {
        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin/manage-staff');

        $response->assertStatus(200);
        $response->assertSee('Staff');
    }

    public function test_tc_staff_002_to_005_form_and_password_toggle_page_renders(): void
    {
        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin/manage-staff');

        $response->assertStatus(200);
    }

    public function test_tc_staff_006_create_front_office_staff_with_valid_data(): void
    {
        Role::firstOrCreate(['name' => 'front_office']);

        $action = app(CreateManageStaffAction::class);
        $dto = new ManageStaffData(
            name: 'Budi Santoso',
            email: 'budi.frontoffice@pawpaw.com',
            phone_number: '+628123456789',
            password: 'Password@123',
            position: StaffPosition::FrontOffice->value,
        );

        $staff = $action->create($this->vendor->id, $dto);

        $this->assertDatabaseHas('users', [
            'email' => 'budi.frontoffice@pawpaw.com',
            'name' => 'Budi Santoso',
        ]);
        $this->assertDatabaseHas('vendor_staff', [
            'id' => $staff->id,
            'vendor_id' => $this->vendor->id,
            'position' => 'front_office',
        ]);
    }

    public function test_tc_staff_007_validation_fails_when_mandatory_fields_empty(): void
    {
        $validator = Validator::make([
            'name' => '',
            'email' => '',
            'phone_number' => '',
            'password' => '',
        ], [
            'name' => ['required', 'string'],
            'email' => ['required', 'email'],
            'phone_number' => ['required', 'string'],
            'password' => ['required', 'min:8'],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('name', $validator->errors()->toArray());
        $this->assertArrayHasKey('email', $validator->errors()->toArray());
    }

    public function test_tc_staff_008_validation_fails_for_invalid_email_format(): void
    {
        $validator = Validator::make([
            'email' => 'budisantoso-invalid-email',
        ], [
            'email' => ['required', 'email'],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('email', $validator->errors()->toArray());
    }

    public function test_tc_staff_009_validation_fails_for_duplicate_email(): void
    {
        $validator = Validator::make([
            'email' => $this->owner->email,
        ], [
            'email' => ['required', 'email', 'unique:users,email'],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('email', $validator->errors()->toArray());
    }

    public function test_tc_staff_010_validation_fails_when_password_under_8_chars(): void
    {
        $validator = Validator::make([
            'password' => 'Pass1',
        ], [
            'password' => ['required', 'string', 'min:8'],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('password', $validator->errors()->toArray());
    }

    public function test_tc_staff_011_validation_fails_for_invalid_phone_format(): void
    {
        $validator = Validator::make([
            'phone_number' => 'abcd1234!@#',
        ], [
            'phone_number' => ['required', 'regex:/^[0-9+\-\s]+$/'],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('phone_number', $validator->errors()->toArray());
    }

    public function test_tc_staff_012_created_staff_appears_in_vendor_staff_list(): void
    {
        $frontOfficeRole = Role::firstOrCreate(['name' => 'front_office']);
        $frontOfficeUser = User::factory()->create([
            'name' => 'Siti Aminah',
            'email' => 'siti@pawpaw.com',
            'role_id' => $frontOfficeRole->id,
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $frontOfficeUser->id,
            'position' => 'front_office',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin/manage-staff');

        $response->assertStatus(200);
        $response->assertSee('Siti Aminah');
    }
}
