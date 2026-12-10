<?php

namespace Tests\Feature\Shared;

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Vendor;
use App\Services\VendorService;
use Database\Seeders\CategoryServicesSeeder;
use Database\Seeders\VendorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_adds_fifteen_visible_active_clinics_without_changing_existing_vendors(): void
    {
        $existingVendor = Vendor::factory()->create();

        $this->seed([CategoryServicesSeeder::class, VendorSeeder::class]);

        $this->assertDatabaseCount('vendors', 26);
        $this->assertSame(VendorVerificationStatus::Pending, $existingVendor->refresh()->status_verification);
        $this->assertSame(VendorSubscriptionStatus::Inactive, $existingVendor->status_subscription);

        $vendorService = app(VendorService::class);
        $filters = ['verified' => true, 'active_subscription' => true];
        $visibleVendors = $vendorService->getVendors($filters);

        $this->assertSame(15, $visibleVendors->total());
        $photoUrls = array_column(config('clinic-demo-photos'), 'image_url');
        $this->assertCount(15, array_unique($photoUrls));
        $this->assertSame(15, Vendor::query()->whereIn('logo', $photoUrls)->distinct()->count('logo'));

        foreach ($visibleVendors as $vendor) {
            $this->assertContains($vendor->logo, array_column(config('clinic-demo-photos'), 'image_url'));
            $detail = $vendorService->getVendorDetail($vendor->slug);

            $this->assertNotNull($detail);
            $this->assertCount(2, $detail->vendorServices);
            $this->assertCount(2, $detail->vendorServices->pluck('category_service_id')->unique());
            $this->assertCount(5, $detail->vendorOperatingHours);
            $this->assertCount(1, $detail->vendorStaff);

            foreach ($detail->vendorServices as $service) {
                $this->assertCount(3, $service->vendorServiceItems);
            }
        }

        $this->travel(31)->days();

        $this->assertSame(0, $vendorService->getVendors($filters)->total());
    }
}
