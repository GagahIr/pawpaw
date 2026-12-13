<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\DayOfWeek;
use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOperatingHour;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ManageVendorTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_vendor_details_with_related_data(): void
    {
        $vendor = $this->vendor();
        $component = $this->manageVendorComponent();

        $component->call('viewVendor', $vendor->id)
            ->assertSet('showDetailModal', true)
            ->assertSet('selectedVendorId', $vendor->id)
            ->assertSee('Basic Grooming')
            ->assertSee('Owner Vendor');
    }

    public function test_super_admin_can_open_tabbed_vendor_editor_and_update_related_data(): void
    {
        $vendor = $this->vendor();
        $component = $this->manageVendorComponent();

        $component->call('editVendor', $vendor->id)
            ->assertSet('showEditModal', true)
            ->assertSet('editTab', 'profile')
            ->assertSet('editData.vendor.name', 'PawPaw Clinic')
            ->assertSet('editData.hours.0.open_time', '10:00');

        $component->set('editTab', 'services')
            ->set('editData.vendor.name', 'PawPaw Clinic Updated')
            ->set('editData.staff.0.name', 'Owner Updated')
            ->set('editData.services.0.status_service', true)
            ->set('editData.services.0.items.0.price', 175000)
            ->set('editData.hours.0.is_closed', true)
            ->call('saveVendor')
            ->assertSet('showEditModal', false);

        $this->assertDatabaseHas('vendors', ['id' => $vendor->id, 'name' => 'PawPaw Clinic Updated']);
        $this->assertDatabaseHas('users', ['email' => 'owner@example.com', 'name' => 'Owner Updated']);
        $this->assertDatabaseHas('vendor_services', ['id' => $vendor->vendorServices->first()->id, 'status_service' => true]);
        $this->assertDatabaseHas('vendor_service_items', ['id' => $vendor->vendorServices->first()->vendorServiceItems->first()->id, 'price' => 175000]);
        $this->assertDatabaseHas('vendor_operating_hours', ['vendor_id' => $vendor->id, 'day_of_week' => 0, 'is_closed' => true]);
    }

    private function manageVendorComponent()
    {
        return Livewire::actingAs($this->superAdmin(), 'web')
            ->test('super_admin.manage_vendor.manage-vendor');
    }

    private function superAdmin(): User
    {
        $role = Role::create(['name' => 'super_admin']);

        return User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'superadmin@example.com',
            'phone_number' => '080000000001',
            'role_id' => $role->id,
        ]);
    }

    private function vendor(): Vendor
    {
        $ownerRole = Role::create(['name' => 'owner']);
        $vendor = Vendor::factory()->create([
            'name' => 'PawPaw Clinic',
            'slug' => 'pawpaw-clinic',
            'email' => 'vendor@example.com',
            'contact' => '081111111111',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
        ]);
        $owner = User::factory()->create([
            'name' => 'Owner Vendor',
            'email' => 'owner@example.com',
            'phone_number' => '082222222222',
            'role_id' => $ownerRole->id,
        ]);
        VendorStaff::create([
            'vendor_id' => $vendor->id,
            'user_id' => $owner->id,
            'position' => StaffPosition::Owner,
        ]);
        $category = CategoryService::create(['name' => 'Grooming']);
        $service = VendorService::create([
            'vendor_id' => $vendor->id,
            'category_service_id' => $category->id,
            'status_service' => false,
        ]);
        VendorServiceItem::create([
            'vendor_service_id' => $service->id,
            'name' => 'Basic Grooming',
            'price' => 150000,
            'duration' => 60,
            'capacity' => 1,
        ]);
        VendorOperatingHour::create([
            'vendor_id' => $vendor->id,
            'day_of_week' => DayOfWeek::Monday,
            'open_time' => '10:00:00',
            'close_time' => '17:00:00',
            'is_closed' => false,
        ]);

        return $vendor->fresh(['vendorServices.vendorServiceItems']);
    }
}
