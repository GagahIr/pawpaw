<?php

namespace Tests\Feature\Vendor\Services;

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorService;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerServicesHttpTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;
    private User $ownerUser;
    private CategoryService $category;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.domain' => 'localhost',
        ]);

        $this->vendor = Vendor::factory()->create([
            'name' => 'Kow Kow Clinic',
            'slug' => 'kow-kow',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addDays(30),
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);

        $this->ownerUser = User::factory()->create([
            'role_id' => $ownerRole->id,
            'email' => 'owner@kowkow.com',
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $this->ownerUser->id,
            'position' => 'owner',
            'is_active' => true,
        ]);

        $this->category = CategoryService::firstOrCreate([
            'name' => 'Klinik Hewan',
        ]);

        VendorService::create([
            'vendor_id' => $this->vendor->id,
            'category_service_id' => $this->category->id,
            'status_service' => true,
        ]);
    }

    public function test_guest_cannot_access_services_page(): void
    {
        $response = $this->get('http://kow-kow.localhost/admin/services');

        $response->assertRedirect(route('vendor.login', ['subdomain' => 'kow-kow']));
    }

    public function test_authenticated_owner_can_access_services_page(): void
    {
        $response = $this->actingAs($this->ownerUser, 'vendor')
            ->get('http://kow-kow.localhost/admin/services');

        $response->assertStatus(200);
        $response->assertSee('Mitra Services');
        $response->assertSee('Klinik Hewan');
    }

    public function test_authenticated_owner_can_access_manage_service_page(): void
    {
        $response = $this->actingAs($this->ownerUser, 'vendor')
            ->get("http://kow-kow.localhost/admin/services/{$this->category->id}/manage");

        $response->assertStatus(200);
        $response->assertSee('Klinik Hewan');
    }

    public function test_manage_service_returns_404_for_invalid_category(): void
    {
        $response = $this->actingAs($this->ownerUser, 'vendor')
            ->get('http://kow-kow.localhost/admin/services/999999/manage');

        $response->assertStatus(404);
    }
}
