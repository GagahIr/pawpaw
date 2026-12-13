<?php

namespace Tests\Browser\Vendor;

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class OwnerServicesDuskTest extends DuskTestCase
{
    use DatabaseTruncation;
    private Vendor $vendor;
    private User $owner;
    private CategoryService $category;
    private VendorService $vendorService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw Dusk Services',
            'slug' => 'pawpaw-dusk-services',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addDays(30),
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'email' => 'duskservice@pawpaw.test',
            'password' => bcrypt('password123'),
            'role_id' => $ownerRole->id,
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $this->owner->id,
            'position' => 'owner',
            'is_active' => true,
        ]);

        $this->category = CategoryService::firstOrCreate([
            'name' => 'Klinik Hewan Dusk',
        ]);

        $this->vendorService = VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);
    }

    public function test_owner_can_view_services_page(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('vendor.login', ['subdomain' => $this->vendor->slug]))
                ->waitFor('input[wire\\:model="identifier"]')
                ->type('input[wire\\:model="identifier"]', $this->owner->email)
                ->type('input[wire\\:model="password"]', 'password123')
                ->press('Masuk')
                ->visit(route('vendor.admin.services', ['subdomain' => $this->vendor->slug]))
                ->waitForText('Mitra Services')
                ->assertSee('Mitra Services')
                ->assertSee('Klinik Hewan Dusk');
        });
    }

    public function test_owner_can_view_manage_service_items(): void
    {
        VendorServiceItem::create([
            'vendor_service_id' => $this->vendorService->id,
            'name' => 'Konsultasi Dokter Hewan Dusk',
            'price' => 50000,
            'duration' => 30,
            'capacity' => 1,
        ]);

        $this->browse(function (Browser $browser) {
            $browser->visit(route('vendor.login', ['subdomain' => $this->vendor->slug]))
                ->waitFor('input[wire\\:model="identifier"]')
                ->type('input[wire\\:model="identifier"]', $this->owner->email)
                ->type('input[wire\\:model="password"]', 'password123')
                ->press('Masuk')
                ->visit(route('vendor.admin.services.manage', [
                    'subdomain' => $this->vendor->slug,
                    'categoryServiceId' => $this->category->id,
                ]))
                ->waitForText('Konsultasi Dokter Hewan Dusk')
                ->assertSee('Konsultasi Dokter Hewan Dusk')
                ->assertSee('50.000');
        });
    }
}
