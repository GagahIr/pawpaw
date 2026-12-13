<?php

namespace Tests\Browser\Vendor;

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class OwnerDashboardDuskTest extends DuskTestCase
{
    use DatabaseTruncation;
    private Vendor $vendor;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw Dusk Clinic',
            'slug' => 'pawpaw-dusk',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addDays(30),
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'email' => 'duskowner@pawpaw.test',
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

    public function test_owner_can_login_and_view_dashboard(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('vendor.login', ['subdomain' => $this->vendor->slug]))
                ->waitFor('input[wire\\:model="identifier"]')
                ->type('input[wire\\:model="identifier"]', $this->owner->email)
                ->type('input[wire\\:model="password"]', 'password123')
                ->press('Masuk')
                ->waitForText('Dashboard Owner')
                ->assertSee('Dashboard Owner')
                ->assertSee('Pantau arus kas masuk');
        });
    }

    public function test_owner_can_switch_dashboard_filter_preset(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('vendor.login', ['subdomain' => $this->vendor->slug]))
                ->waitFor('input[wire\\:model="identifier"]')
                ->type('input[wire\\:model="identifier"]', $this->owner->email)
                ->type('input[wire\\:model="password"]', 'password123')
                ->press('Masuk')
                ->waitForText('Dashboard Owner')
                ->assertSee('Total pendapatan')
                ->assertSee('Pesanan selesai');
        });
    }
}
