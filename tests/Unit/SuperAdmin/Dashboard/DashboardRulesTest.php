<?php

namespace Tests\Unit\SuperAdmin\Dashboard;

use App\Actions\SuperAdmin\Dashboard\GetSuperAdminDashboardAnalyticsAction;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class DashboardRulesTest extends IsolatedComponentTestCase
{
    public static function periods(): array
    {
        return ['month' => ['this_month', '2026-12-01', '2026-12-31'], 'last month' => ['last_month', '2026-11-01', '2026-11-30'],
            'seven days' => ['last_7_days', '2026-12-04', '2026-12-10'], 'thirty days' => ['last_30_days', '2026-11-11', '2026-12-10'],
            'twelve months' => ['last_12_months', '2026-01-01', '2026-12-31']];
    }

    #[DataProvider('periods')]
    public function test_super_admin_dashboard_tc_dsbr_002_original_period_resolution_is_database_free(string $preset, string $start, string $end): void
    {
        $result = (new GetSuperAdminDashboardAnalyticsAction)->resolveDateRange($preset, referenceNow: CarbonImmutable::parse('2026-12-10 12:00:00'));
        $this->assertSame($start, $result['start']->toDateString());
        $this->assertSame($end, $result['end']->toDateString());
        $this->assertLessThan($result['start'], $result['prev_end']);
    }

    public function test_super_admin_dashboard_tc_dsbr_004_original_component_rejects_reversed_dates_without_changing_range(): void
    {
        $form = $this->unmountedComponent('super_admin.dashboard.dashboard');
        $form->draftStartDate = '2026-12-15';
        $form->draftEndDate = '2026-12-01';
        try {
            $form->applyCustomDateRange();
            $this->fail('Reversed dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame('Tanggal akhir tidak boleh sebelum tanggal mulai.', $exception->errors()['draftEndDate'][0]);
            $this->assertSame('this_month', $form->datePreset);
        }
    }
}
