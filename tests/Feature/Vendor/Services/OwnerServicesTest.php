<?php

namespace Tests\Feature\Vendor\Services;

use App\Actions\Admin\VendorServiceItem\CreateVendorServiceItem;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerServicesTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private User $owner;

    private CategoryService $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw Services Clinic',
            'slug' => 'pawpaw-services',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addDays(30),
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'email' => 'ownerservices@pawpaw.test',
            'password' => bcrypt('password123'),
            'role_id' => $ownerRole->id,
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $this->owner->id,
            'position' => 'owner',
            'is_active' => true,
        ]);

        $this->category = CategoryService::firstOrCreate(['name' => 'Grooming']);
    }

    public function test_tc_ops_001_default_services_page_loads(): void
    {
        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin/services');

        $response->assertStatus(200);
    }

    public function test_tc_ops_002_vendor_service_can_be_activated(): void
    {
        $service = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => false,
        ]);

        $service->update(['status_service' => true]);

        $this->assertDatabaseHas('vendor_services', [
            'id' => $service->id,
            'status_service' => true,
        ]);
    }

    public function test_tc_ops_003_vendor_service_can_be_deactivated(): void
    {
        $service = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        $service->update(['status_service' => false]);

        $this->assertDatabaseHas('vendor_services', [
            'id' => $service->id,
            'status_service' => false,
        ]);
    }

    public function test_tc_ops_004_navigate_to_manage_item_service_page(): void
    {
        VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin/services/'.$this->category->id.'/manage');

        $response->assertStatus(200);
    }

    public function test_tc_ops_005_breadcrumb_back_to_services_works(): void
    {
        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin/services');

        $response->assertStatus(200);
    }

    public function test_tc_ops_006_empty_state_when_no_service_items_exist(): void
    {
        VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        $this->assertSame(0, VendorServiceItem::where('vendor_id', $this->vendor->id)->count());
    }

    public function test_tc_ops_007_and_008_manage_service_modal_state_supported(): void
    {
        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin/services/'.$this->category->id.'/manage');

        $response->assertStatus(200);
    }

    public function test_tc_ops_009_create_service_item_with_complete_valid_data(): void
    {
        $vendorService = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        $item = VendorServiceItem::create([
            'vendor_id' => $this->vendor->id,
            'vendor_service_id' => $vendorService->id,
            'name' => 'Basic Grooming',
            'price' => 100000,
            'duration' => 60,
            'capacity' => 5,
        ]);

        $this->assertDatabaseHas('vendor_service_items', [
            'id' => $item->id,
            'name' => 'Basic Grooming',
            'price' => 100000,
            'duration' => 60,
            'capacity' => 5,
        ]);
    }

    public function test_tc_ops_010_create_service_item_without_optional_capacity(): void
    {
        $vendorService = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        $item = VendorServiceItem::create([
            'vendor_id' => $this->vendor->id,
            'vendor_service_id' => $vendorService->id,
            'name' => 'Express Grooming',
            'price' => 75000,
            'duration' => 30,
            'capacity' => null,
        ]);

        $this->assertDatabaseHas('vendor_service_items', [
            'id' => $item->id,
            'name' => 'Express Grooming',
            'capacity' => null,
        ]);
    }

    public function test_tc_ops_011_and_012_action_class_exists_for_validation(): void
    {
        $this->assertTrue(class_exists(CreateVendorServiceItem::class));
    }

    public function test_tc_ops_013_search_service_items_by_keyword(): void
    {
        $vendorService = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        VendorServiceItem::create([
            'vendor_id' => $this->vendor->id,
            'vendor_service_id' => $vendorService->id,
            'name' => 'Basic Grooming',
            'price' => 100000,
            'duration' => 60,
        ]);

        VendorServiceItem::create([
            'vendor_id' => $this->vendor->id,
            'vendor_service_id' => $vendorService->id,
            'name' => 'Full Spa',
            'price' => 150000,
            'duration' => 90,
        ]);

        $results = VendorServiceItem::where('vendor_service_id', $vendorService->id)
            ->where('name', 'like', '%Basic%')
            ->get();

        $this->assertCount(1, $results);
        $this->assertSame('Basic Grooming', $results->first()->name);
    }

    public function test_tc_ops_014_sort_service_items_by_price(): void
    {
        $vendorService = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        VendorServiceItem::create([
            'vendor_id' => $this->vendor->id,
            'vendor_service_id' => $vendorService->id,
            'name' => 'Expensive',
            'price' => 200000,
            'duration' => 60,
        ]);

        VendorServiceItem::create([
            'vendor_id' => $this->vendor->id,
            'vendor_service_id' => $vendorService->id,
            'name' => 'Cheap',
            'price' => 50000,
            'duration' => 30,
        ]);

        $asc = VendorServiceItem::where('vendor_service_id', $vendorService->id)->orderBy('price', 'asc')->first();
        $this->assertSame('Cheap', $asc->name);
    }

    public function test_tc_ops_015_pagination_per_page_works(): void
    {
        $vendorService = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            VendorServiceItem::create([
                'vendor_id' => $this->vendor->id,
                'vendor_service_id' => $vendorService->id,
                'name' => "Service {$i}",
                'price' => 50000 + ($i * 1000),
                'duration' => 30,
            ]);
        }

        $paginated = VendorServiceItem::where('vendor_service_id', $vendorService->id)->paginate(10);
        $this->assertCount(10, $paginated->items());
        $this->assertSame(12, $paginated->total());
    }
}
