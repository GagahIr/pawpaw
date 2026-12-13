<?php

namespace Tests\Feature\Vendor\Staff;

use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOperatingHour;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class OwnerManageStaffHttpTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private User $owner;

    private VendorStaff $ownerStaff;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.domain' => 'localhost',
        ]);

        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw BSD Clinic',
            'slug' => 'pawpaw-bsd',
            'status_verification' => VendorVerificationStatus::Approved->value,
            'status_subscription' => VendorSubscriptionStatus::Active->value,
            'subscription_expired_at' => now()->addMonth(),
        ]);

        VendorOperatingHour::factory()->create([
            'vendor_id' => $this->vendor->id,
            'day_of_week' => now()->dayOfWeekIso - 1,
            'open_time' => '08:00:00',
            'close_time' => '20:00:00',
            'is_closed' => false,
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'name' => 'Owner Amanda',
            'email' => 'owner@pawpaw-bsd.com',
            'phone_number' => '081299990001',
            'password' => bcrypt('password123'),
            'role_id' => $ownerRole->id,
        ]);

        $this->ownerStaff = VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $this->owner->id,
            'position' => StaffPosition::Owner,
        ]);

        URL::defaults(['subdomain' => $this->vendor->slug]);
    }

    public function test_guest_is_redirected_to_vendor_login_when_accessing_manage_staff(): void
    {
        $url = 'http://'.$this->vendor->slug.'.localhost/admin/manage-staff';

        $this->get($url)
            ->assertRedirect('http://'.$this->vendor->slug.'.localhost/login');
    }

    public function test_authenticated_owner_can_access_manage_staff_page(): void
    {
        $url = 'http://'.$this->vendor->slug.'.localhost/admin/manage-staff';

        $this->actingAs($this->owner, 'vendor')
            ->withoutVite()
            ->get($url)
            ->assertOk()
            ->assertSee('Kelola Staff')
            ->assertSee('Kelola staff mitra Anda');
    }

    public function test_manage_staff_page_displays_empty_state_when_no_staff_registered(): void
    {
        $url = 'http://'.$this->vendor->slug.'.localhost/admin/manage-staff';

        $this->actingAs($this->owner, 'vendor')
            ->withoutVite()
            ->get($url)
            ->assertOk()
            ->assertSee('Kelola Staff')
            ->assertSee('Belum ada staff Front Office');
    }

    public function test_manage_staff_renders_registered_staff_list(): void
    {
        $frontOfficeRole = Role::firstOrCreate(['name' => 'front_office']);
        $staffUser = User::factory()->create([
            'name' => 'Budi Santoso',
            'email' => 'budi.frontoffice@pawpaw.com',
            'phone_number' => '081234567890',
            'role_id' => $frontOfficeRole->id,
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $staffUser->id,
            'position' => StaffPosition::FrontOffice,
        ]);

        $url = 'http://'.$this->vendor->slug.'.localhost/admin/manage-staff';

        $this->actingAs($this->owner, 'vendor')
            ->withoutVite()
            ->get($url)
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('budi.frontoffice@pawpaw.com');
    }
}
