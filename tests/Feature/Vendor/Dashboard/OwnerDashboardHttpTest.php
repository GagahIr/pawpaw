<?php

namespace Tests\Feature\Vendor\Dashboard;

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerDashboardHttpTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;
    private User $ownerUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.domain' => 'localhost',
        ]);

        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw Care Clinic',
            'slug' => 'pawpaw-care',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addDays(30),
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);

        $this->ownerUser = User::factory()->create([
            'role_id' => $ownerRole->id,
            'email' => 'owner@pawpawcare.com',
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $this->ownerUser->id,
            'position' => 'owner',
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('http://pawpaw-care.localhost/admin');

        $response->assertRedirect(route('vendor.login', ['subdomain' => 'pawpaw-care']));
    }

    public function test_vendor_with_inactive_subscription_is_redirected_to_subscription_payment(): void
    {
        $this->vendor->update([
            'status_subscription' => VendorSubscriptionStatus::Inactive,
            'subscription_expired_at' => null,
        ]);

        $response = $this->actingAs($this->ownerUser, 'vendor')
            ->get('http://pawpaw-care.localhost/admin');

        $response->assertRedirect(route('vendor.payment.subscription', ['subdomain' => 'pawpaw-care']));
    }

    public function test_authenticated_owner_can_access_dashboard_with_active_subscription(): void
    {
        $response = $this->actingAs($this->ownerUser, 'vendor')
            ->get('http://pawpaw-care.localhost/admin');

        $response->assertStatus(200);
        $response->assertSee('Dashboard Owner');
    }

    public function test_staff_from_other_vendor_cannot_access_dashboard(): void
    {
        $otherVendor = Vendor::factory()->create([
            'name' => 'Other Clinic',
            'slug' => 'other-clinic',
            'status_verification' => VendorVerificationStatus::Approved->value,
            'status_subscription' => 'active',
        ]);

        $response = $this->actingAs($this->ownerUser, 'vendor')
            ->get('http://other-clinic.localhost/admin');

        $response->assertStatus(403);
    }
}
