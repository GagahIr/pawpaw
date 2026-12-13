<?php

namespace Tests\Unit\Owner\Dashboard;

use App\Actions\Admin\Dashboard\GetOwnerDashboardAnalyticsAction;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\Components\IsolatedComponentTestCase;

class DashboardRulesTest extends IsolatedComponentTestCase
{
    public function test_owner_dashboard_tc_dsbr_001_row_9_formats_revenue_using_application_logic(): void
    {
        $this->assertSame('Rp 410.000', (new GetOwnerDashboardAnalyticsAction)->formatRupiah(410000));
    }

    public static function presets(): array
    {
        return [
            'month' => ['this_month', '2026-12-01', '2026-12-31', '2026-11-01', '2026-11-30'],
            'previous month' => ['last_month', '2026-11-01', '2026-11-30', '2026-10-01', '2026-10-31'],
            'seven days' => ['last_7_days', '2026-12-09', '2026-12-15', '2026-12-02', '2026-12-08'],
            'thirty days' => ['last_30_days', '2026-11-16', '2026-12-15', '2026-10-17', '2026-11-15'],
            'year' => ['this_year', '2026-01-01', '2026-12-31', '2025-01-01', '2025-12-31'],
        ];
    }

    #[DataProvider('presets')]
    public function test_owner_dashboard_tc_dsbr_001_row_10_resolves_period_and_comparison(string $preset, string $start, string $end, string $previousStart, string $previousEnd): void
    {
        $range = (new GetOwnerDashboardAnalyticsAction)->resolveDateRange($preset, referenceNow: CarbonImmutable::parse('2026-12-15 12:00:00'));

        $this->assertSame([$start, $end, $previousStart, $previousEnd], array_map(fn (string $key): string => $range[$key]->toDateString(), ['start', 'end', 'prev_start', 'prev_end']));
    }

    public function test_owner_dashboard_tc_dsbr_001_row_11_parses_human_transaction_code(): void
    {
        $parsed = (new ReflectionMethod(GetOwnerDashboardAnalyticsAction::class, 'parseTransactionCodeSearch'))
            ->invoke(new GetOwnerDashboardAnalyticsAction, ' #PP-GRM-0012 ');

        $this->assertSame(['prefix' => 'GRM', 'id' => 12], $parsed);
    }

    public function test_owner_dashboard_tc_dsbr_001_row_12_formats_export_transaction_from_original_transformer(): void
    {
        $row = (object) ['booking_id' => 12, 'type_prefix' => 'GRM', 'service_type' => 'grooming',
            'status' => 'completed', 'price' => 120000, 'transaction_date' => '2026-12-03',
            'end_date' => null, 'time_slot' => 600, 'service_item_name' => 'Full Grooming', 'customer_name' => 'Amanda'];

        $result = (new ReflectionMethod(GetOwnerDashboardAnalyticsAction::class, 'transformTransactionRow'))->invoke(new GetOwnerDashboardAnalyticsAction, $row);

        $this->assertSame('#PP-GRM-0012', $result['transaction_code']);
        $this->assertSame('10:00 WIB', $result['schedule_detail']);
        $this->assertSame(120000, $result['amount']);
        $this->assertSame('Lunas', $result['payment_label']);
        $this->assertSame('Selesai', $result['booking_status_label']);
    }

    public function test_owner_dashboard_tc_dsbr_001_row_13_zero_comparison_does_not_divide_by_zero(): void
    {
        $result = (new ReflectionMethod(GetOwnerDashboardAnalyticsAction::class, 'calculatePercentageDelta'))
            ->invoke(new GetOwnerDashboardAnalyticsAction, 0, 0, false, 'vs bulan lalu', true);

        $this->assertFalse($result['has_previous']);
        $this->assertSame('Belum ada data pembanding', $result['label']);
    }

    public static function invalidDates(): array
    {
        return ['reversed' => ['2026-12-10', '2026-12-01', 'draftEndDate'],
            'empty start' => ['', '2026-12-10', 'draftStartDate'],
            'empty end' => ['2026-12-01', '', 'draftEndDate']];
    }

    #[DataProvider('invalidDates')]
    public function test_owner_dashboard_tc_dsbr_001_row_14_rejects_invalid_date_without_changing_active_range(string $start, string $end, string $field): void
    {
        $component = $this->unmountedComponent('vendor.dashboard.dashboard');
        $component->draftStartDate = $start;
        $component->draftEndDate = $end;

        try {
            $component->applyCustomDateRange();
            $this->fail('Invalid custom dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
            $this->assertSame('this_month', $component->datePreset);
            $this->assertSame('', $component->customStartDate);
        }
    }
}
