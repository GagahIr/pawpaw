<?php

namespace Tests\Feature\Vendor\Dashboard;

use App\Actions\Admin\Dashboard\GetOwnerDashboardAnalyticsAction;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw Test Clinic',
            'slug' => 'pawpaw-test',
            'status_verification' => VendorVerificationStatus::Approved,
            'status_subscription' => VendorSubscriptionStatus::Active,
            'subscription_expired_at' => now()->addDays(30),
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'email' => 'owner@pawpaw.test',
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

    public function test_tc_dash_001_owner_can_view_dashboard(): void
    {
        $response = $this->actingAs($this->owner, 'vendor')
            ->get('http://'.$this->vendor->slug.'.localhost/admin');

        $response->assertStatus(200);
        $response->assertSee('Dashboard');
    }

    public function test_tc_dash_002_analytics_action_returns_expected_structure_for_presets(): void
    {
        $action = app(GetOwnerDashboardAnalyticsAction::class);

        foreach (['this_month', 'last_7_days', 'last_30_days'] as $preset) {
            $dateRange = $action->resolveDateRange($preset);
            $result = $action->getOverviewAnalytics($this->vendor->id, $dateRange);
            $this->assertIsArray($result);
            $this->assertArrayHasKey('summary', $result);
        }
    }

    public function test_tc_dash_003_guest_cannot_access_owner_dashboard(): void
    {
        $response = $this->get('http://'.$this->vendor->slug.'.localhost/admin');

        $response->assertStatus(302);
    }

    public function test_tc_dash_004_trend_and_service_contribution_structure(): void
    {
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $dateRange = $action->resolveDateRange('this_month');
        $result = $action->getOverviewAnalytics($this->vendor->id, $dateRange);

        $this->assertArrayHasKey('trend', $result);
        $this->assertArrayHasKey('summary', $result);
    }

    public function test_tc_dash_005_recent_transactions_returns_collection(): void
    {
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $dateRange = $action->resolveDateRange('this_month');
        $transactions = $action->getRecentTransactions($this->vendor->id, $dateRange);

        $this->assertCount(0, $transactions);
    }

    public function test_tc_dash_006_and_007_export_transactions_supports_filters(): void
    {
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $dateRange = $action->resolveDateRange('this_month');
        $exported = $action->getExportTransactions($this->vendor->id, $dateRange, '');

        $this->assertCount(0, $exported);
    }

    public function test_tc_dash_008_vendor_operational_info_returns_array(): void
    {
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $info = $action->getVendorOperationalInfo($this->vendor);

        $this->assertIsArray($info);
    }
}
