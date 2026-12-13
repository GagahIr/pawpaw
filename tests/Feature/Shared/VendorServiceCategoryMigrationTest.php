<?php

namespace Tests\Feature\Shared;

use App\Models\BookingPetHotel;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClient;
use App\Models\Vendor;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use Database\Seeders\CategoryServicesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorServiceCategoryMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_merges_duplicate_services_without_losing_items_or_bookings(): void
    {
        $migration = require database_path('migrations/2026_11_17_064618_enforce_unique_active_vendor_service_categories.php');
        $migration->down();
        $this->seed(CategoryServicesSeeder::class);
        $vendor = Vendor::factory()->create();
        $category = CategoryService::where('name', 'Pet Hotel')->firstOrFail();
        $services = VendorService::factory(2)->create([
            'vendor_id' => $vendor->id,
            'category_service_id' => $category->id,
            'status_service' => true,
        ]);
        $items = $services->flatMap(fn (VendorService $service) => VendorServiceItem::factory(3)->create(['vendor_service_id' => $service->id]));
        $deletedItem = VendorServiceItem::factory()->create(['vendor_service_id' => $services->last()->id]);
        $deletedItem->delete();
        $user = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'client'])->id]);
        $client = UserClient::create(['user_id' => $user->id]);
        $booking = BookingPetHotel::create([
            'user_client_id' => $client->id,
            'vendor_service_item_id' => $items->last()->id,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
        ]);

        $migration->up();

        $this->assertSame(1, $vendor->vendorServices()->count());
        $this->assertSame($items->pluck('id')->all(), $services->first()->vendorServiceItems()->orderBy('id')->pluck('id')->all());
        $this->assertSoftDeleted('vendor_services', ['id' => $services->last()->id]);
        $this->assertSoftDeleted('vendor_service_items', ['id' => $deletedItem->id, 'vendor_service_id' => $services->first()->id]);
        $this->assertSame($items->last()->id, $booking->refresh()->vendor_service_item_id);
        $this->assertSame($services->first()->id, $booking->vendorServiceItem->vendor_service_id);
        $this->assertSame(7, VendorServiceItem::withTrashed()->count());
    }

    public function test_database_rejects_duplicate_categories_for_the_same_vendor(): void
    {
        $this->seed(CategoryServicesSeeder::class);
        $vendor = Vendor::factory()->create();
        $attributes = ['vendor_id' => $vendor->id, 'category_service_id' => CategoryService::first()->id];
        VendorService::factory()->create($attributes);

        $this->expectException(QueryException::class);
        VendorService::factory()->create($attributes);
    }

    public function test_category_can_be_reused_by_other_vendors_and_after_soft_deletion(): void
    {
        $this->seed(CategoryServicesSeeder::class);
        $vendor = Vendor::factory()->create();
        $category = CategoryService::firstOrFail();
        $service = VendorService::factory()->create(['vendor_id' => $vendor->id, 'category_service_id' => $category->id]);
        $service->delete();

        VendorService::factory()->create(['vendor_id' => $vendor->id, 'category_service_id' => $category->id]);
        VendorService::factory()->create(['vendor_id' => Vendor::factory()->create()->id, 'category_service_id' => $category->id]);

        $this->assertSame(2, VendorService::count());
        $this->assertSame(3, VendorService::withTrashed()->count());
    }
}
