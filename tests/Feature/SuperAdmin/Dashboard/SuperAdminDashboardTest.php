<?php

namespace Tests\Feature\SuperAdmin\Dashboard;

use App\Actions\SuperAdmin\Dashboard\GetSuperAdminDashboardAnalyticsAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\CreatesSuperAdminData;
use Tests\TestCase;

class SuperAdminDashboardTest extends TestCase
{
    use CreatesSuperAdminData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
    }

    private function fixture(): array
    {
        $data = $this->superAdminFixture();
        $this->actingAs($data['admin'], 'web');

        return $data;
    }

    public function test_super_admin_dashboard_tc_dsbr_001_metrics_and_chart_match_known_postgres_records(): void
    {
        $this->fixture();
        $action = app(GetSuperAdminDashboardAnalyticsAction::class);
        $data = $action->getOverview($action->resolveDateRange());
        $this->assertSame(['revenue' => 400000, 'active_vendors' => 1, 'pending_verification' => 1, 'bookings' => 3], $data['metrics']);
        $this->assertSame(400000, array_sum($data['revenue']['revenues']));
        $this->assertSame(100000, $data['revenue']['previous_total']);
        $this->assertSame(300.0, $data['revenue']['change_percent']);
        $this->get(route('super_admin.dashboard'))->assertOk()->assertSee('Rp 400.000')->assertSee('Tren pendapatan');
    }

    public function test_super_admin_dashboard_tc_dsbr_002_presets_custom_dates_and_url_state_filter_actual_records(): void
    {
        $this->fixture();
        $form = Livewire::test('super_admin.dashboard.dashboard')->call('selectDatePreset', 'last_month')->assertSet('datePreset', 'last_month')->assertSee('Rp 100.000');
        $form->call('selectDatePreset', 'last_12_months')->assertSee('Rp 500.000');
        $form->set('draftStartDate', '2026-12-03')->set('draftEndDate', '2026-12-03')->call('applyCustomDateRange')
            ->assertHasNoErrors()->assertSet('datePreset', 'custom')->assertSee('Rp 250.000');
        $this->get(route('super_admin.dashboard', ['periode' => 'custom', 'dari' => '2026-12-03', 'sampai' => '2026-12-03']))
            ->assertOk()->assertSee('Rp 250.000');
        $action = app(GetSuperAdminDashboardAnalyticsAction::class);
        $custom = $action->getOverview($action->resolveDateRange('custom', '2026-12-03', '2026-12-03'));
        $this->assertSame(3, $custom['metrics']['bookings']);
        $this->assertSame(250000, array_sum($custom['revenue']['revenues']));
    }

    public function test_super_admin_dashboard_tc_dsbr_003_pending_card_links_to_real_verification_queue(): void
    {
        $data = $this->fixture();
        $this->get(route('super_admin.dashboard'))->assertOk()->assertSee('href="'.route('super_admin.verification_vendors').'"', false);
        $this->get(route('super_admin.verification_vendors'))->assertOk()->assertSee($data['pending']->name);
    }

    public static function invalidDates(): array
    {
        return ['reversed' => ['2026-12-15', '2026-12-01', 'draftEndDate', 'Tanggal akhir tidak boleh sebelum tanggal mulai.'],
            'empty start' => ['', '2026-12-10', 'draftStartDate', 'Tanggal mulai harus diisi.'],
            'empty end' => ['2026-12-01', '', 'draftEndDate', 'Tanggal akhir harus diisi.']];
    }

    #[DataProvider('invalidDates')]
    public function test_super_admin_dashboard_tc_dsbr_004_invalid_date_preserves_active_range(string $start, string $end, string $field, string $message): void
    {
        $this->fixture();
        Livewire::test('super_admin.dashboard.dashboard')->set('draftStartDate', $start)->set('draftEndDate', $end)
            ->call('applyCustomDateRange')->assertHasErrors($field)->assertSee($message)->assertSet('datePreset', 'this_month')
            ->assertSet('customStartDate', '')->assertSet('customEndDate', '')->assertSee('Rp 400.000');
    }

    public function test_super_admin_dashboard_tc_dsbr_005_empty_period_has_zero_metrics_and_no_comparator(): void
    {
        $this->fixture();
        $action = app(GetSuperAdminDashboardAnalyticsAction::class);
        $data = $action->getOverview($action->resolveDateRange('custom', '2030-01-01', '2030-01-31'));
        $this->assertSame(0, $data['metrics']['revenue']);
        $this->assertSame(0, $data['metrics']['bookings']);
        $this->assertSame(0, array_sum($data['revenue']['revenues']));
        $this->assertNull($data['revenue']['change_percent']);
        Livewire::test('super_admin.dashboard.dashboard')->set('draftStartDate', '2030-01-01')->set('draftEndDate', '2030-01-31')
            ->call('applyCustomDateRange')->assertHasNoErrors()->assertSee('Rp 0')->assertSee('Belum ada pembanding');
    }
}
