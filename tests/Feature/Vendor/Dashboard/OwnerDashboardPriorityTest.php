<?php

namespace Tests\Feature\Vendor\Dashboard;

use App\Actions\Admin\Dashboard\GetOwnerDashboardAnalyticsAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOwnerManagementData;
use Tests\TestCase;

class OwnerDashboardPriorityTest extends TestCase
{
    use CreatesOwnerManagementData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    }

    private function fixture(bool $bookings = true): array
    {
        $data = $this->createOwnerManagementFixture($bookings);
        app('vendor.context')->set($data['vendor']);
        URL::defaults(['subdomain' => $data['vendor']->slug]);
        $this->actingAs($data['owner'], 'vendor');

        return $data;
    }

    public function test_owner_dashboard_tc_dsbr_001_row_9_aggregates_real_bookings_and_paginates_five_rows(): void
    {
        $data = $this->fixture();
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $range = $action->resolveDateRange();

        $analytics = $action->getOverviewAnalytics($data['vendor']->id, $range);
        $transactions = $action->getRecentTransactions($data['vendor']->id, $range);

        $this->assertSame(410000, $analytics['summary']['total_revenue']['value']);
        $this->assertSame(4, $analytics['summary']['completed_orders']['value']);
        $this->assertSame(102500, $analytics['summary']['average_transaction']['value']);
        $this->assertSame(12.5, $analytics['summary']['cancellation_rate']['value']);
        $this->assertSame(410000, array_sum($analytics['trend']['revenues']));
        $this->assertSame(4, array_sum($analytics['trend']['orders']));
        $this->assertSame(410000, $analytics['contribution']['total_revenue']);
        $this->assertSame('Clinic Prioritas Owner', $analytics['popular_services'][0]['name']);
        $this->assertSame(8, $transactions->total());
        $this->assertCount(5, $transactions->items());
        Livewire::test('vendor.dashboard.dashboard')->assertSee('Rp 410.000')->assertSee('12,5%');
    }

    public function test_owner_dashboard_tc_dsbr_001_row_10_preset_and_custom_range_update_analytics(): void
    {
        $data = $this->fixture();
        $form = Livewire::test('vendor.dashboard.dashboard')->call('selectDatePreset', 'last_7_days')
            ->assertSet('datePreset', 'last_7_days')->assertSet('trendGranularity', 'daily');
        $form->set('draftStartDate', '2026-11-01')->set('draftEndDate', '2026-11-30')
            ->call('applyCustomDateRange')->assertHasNoErrors()->assertSet('datePreset', 'custom')
            ->assertSet('customStartDate', '2026-11-01')->assertSet('customEndDate', '2026-11-30');
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $range = $action->resolveDateRange('custom', '2026-11-01', '2026-11-30');
        $this->assertSame(100000, $action->getOverviewAnalytics($data['vendor']->id, $range, 'daily')['summary']['total_revenue']['value']);
        $form->set('trendGranularity', 'monthly')->assertHasNoErrors();
    }

    public function test_owner_dashboard_tc_dsbr_001_row_10_monthly_trend_stays_inside_selected_custom_range(): void
    {
        $data = $this->fixture();
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $range = $action->resolveDateRange('custom', '2026-12-01', '2026-12-04');

        $analytics = $action->getOverviewAnalytics($data['vendor']->id, $range, 'monthly');

        $this->assertSame(410000, $analytics['summary']['total_revenue']['value']);
        $this->assertSame(410000, array_sum($analytics['trend']['revenues']), 'The selected custom range must also constrain the monthly trend.');
    }

    public function test_owner_dashboard_tc_dsbr_001_row_11_filters_code_customer_payment_status_and_resets(): void
    {
        $data = $this->fixture();
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $range = $action->resolveDateRange();
        $rows = $action->getRecentTransactions($data['vendor']->id, $range, 'Amanda', 'paid', 'completed');
        $this->assertSame(4, $rows->total());
        $code = $rows->items()[0]['transaction_code'];
        $this->assertSame(1, $action->getRecentTransactions($data['vendor']->id, $range, $code)->total());
        $this->assertSame(0, $action->getRecentTransactions($data['vendor']->id, $range, 'XYZTidakAda999')->total());
        Livewire::test('vendor.dashboard.dashboard')->set('search', 'Amanda')->set('paymentFilter', 'paid')
            ->set('bookingStatusFilter', 'completed')->call('resetTransactionFilters')
            ->assertSet('search', '')->assertSet('paymentFilter', 'all')->assertSet('bookingStatusFilter', 'all');
    }

    public function test_owner_dashboard_tc_dsbr_001_row_12_exports_all_filtered_rows_as_utf8_csv(): void
    {
        $data = $this->fixture();
        $form = app('livewire')->new('vendor.dashboard.dashboard');
        $form->search = 'Amanda';
        $form->paymentFilter = 'paid';
        $form->bookingStatusFilter = 'completed';

        $response = $form->exportReport(app(GetOwnerDashboardAnalyticsAction::class));
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-transaksi-'.$data['vendor']->slug.'-20261201-20261231.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(5, $lines);
        $this->assertSame(['No. Transaksi', 'Tanggal', 'Detail Jadwal', 'Kategori', 'Layanan', 'Pelanggan', 'Total Bayar (Rp)', 'Status Pembayaran', 'Status Pesanan'], str_getcsv($lines[0], escape: ''));
        foreach (array_slice($lines, 1) as $line) {
            $row = str_getcsv($line, escape: '');
            $this->assertSame('Amanda Dashboard', $row[5]);
            $this->assertSame(['Lunas', 'Selesai'], array_slice($row, 7));
        }
        Livewire::test('vendor.dashboard.dashboard')->call('exportReport')
            ->assertFileDownloaded('laporan-transaksi-'.$data['vendor']->slug.'-20261201-20261231.csv');
    }

    public function test_owner_dashboard_tc_dsbr_001_row_13_empty_period_returns_zeroes_and_empty_states(): void
    {
        $data = $this->fixture(false);
        $action = app(GetOwnerDashboardAnalyticsAction::class);
        $analytics = $action->getOverviewAnalytics($data['vendor']->id, $action->resolveDateRange());
        $this->assertSame(0, $analytics['summary']['total_revenue']['value']);
        $this->assertSame(0, $analytics['summary']['completed_orders']['value']);
        $this->assertSame(0, $analytics['summary']['average_transaction']['value']);
        $this->assertSame(0.0, $analytics['summary']['cancellation_rate']['value']);
        $this->assertFalse($analytics['trend']['has_data']);
        $this->assertSame([], $analytics['popular_services']);
        Livewire::test('vendor.dashboard.dashboard')->assertSee('Tidak ada transaksi ditemukan')
            ->assertSee('Belum ada layanan yang diselesaikan pada periode ini.')->assertSee('Rp 0');
    }

    public static function invalidDates(): array
    {
        return ['reversed' => ['2026-12-10', '2026-12-01', 'draftEndDate', 'Tanggal akhir tidak boleh sebelum tanggal mulai.'],
            'empty start' => ['', '2026-12-10', 'draftStartDate', 'Tanggal mulai harus diisi.'],
            'empty end' => ['2026-12-01', '', 'draftEndDate', 'Tanggal akhir harus diisi.']];
    }

    #[DataProvider('invalidDates')]
    public function test_owner_dashboard_tc_dsbr_001_row_14_invalid_dates_keep_active_period(string $start, string $end, string $field, string $message): void
    {
        $this->fixture(false);
        Livewire::test('vendor.dashboard.dashboard')->set('draftStartDate', $start)->set('draftEndDate', $end)
            ->call('applyCustomDateRange')->assertHasErrors([$field])->assertSee($message)
            ->assertSet('datePreset', 'this_month')->assertSet('customStartDate', '')->assertSet('customEndDate', '');
    }
}
