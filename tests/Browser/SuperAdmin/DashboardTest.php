<?php

namespace Tests\Browser\SuperAdmin;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class DashboardTest extends DuskTestCase
{
    private function openDashboard(Browser $browser, array $data): void
    {
        $this->loginAdmin($browser, $data['admin']);
        $browser->waitUntil('Boolean(document.querySelector(\'button[aria-haspopup="dialog"]\')?.parentElement._x_dataStack)');
    }

    private function assertMetric(Browser $browser, string $label, string $expected): void
    {
        $actual = $browser->driver->executeScript('return [...document.querySelectorAll(\'[aria-label="Metrik utama"] article, [aria-label="Metrik utama"] a\')].find(el => el.textContent.includes(arguments[0]))?.textContent;', [$label]);
        $this->assertIsString($actual);
        $this->assertStringContainsString($expected, $actual, $label);
    }

    private function chart(Browser $browser): array
    {
        return $browser->driver->executeScript('return JSON.parse(document.querySelector(\'[x-data="superAdminRevenueChart"]\').getAttribute("data-payload"));');
    }

    private function customRange(Browser $browser, string $start, string $end): void
    {
        $browser->click('button[aria-haspopup="dialog"]')->waitUntil('document.querySelector(\'button[aria-haspopup="dialog"]\').getAttribute("aria-expanded") === "true"');
        $browser->driver->executeScript('for(const [id,value] of [["super-admin-start-date",arguments[0]],["super-admin-end-date",arguments[1]]]) {const input=document.getElementById(id);input.value=value;input.dispatchEvent(new Event("input",{bubbles:true}));input.dispatchEvent(new Event("change",{bubbles:true}));}', [$start, $end]);
        $browser->press('Terapkan Tanggal');
    }

    public function test_super_admin_dashboard_tc_dsbr_001_metrics_and_chart_match_postgres(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openDashboard($browser, $data);
            foreach (['Total pendapatan' => 'Rp 400.000', 'Mitra aktif' => '1', 'Menunggu verifikasi' => '1', 'Total booking' => '3'] as $label => $value) {
                $this->assertMetric($browser, $label, $value);
            }
            $browser->waitFor('[x-data="superAdminRevenueChart"] .apexcharts-svg');
            $chart = $this->chart($browser);
            $this->assertSame(400000, $chart['current_total']);
            $this->assertSame(100000, $chart['previous_total']);
            $this->assertSame(400000, array_sum($chart['revenues']));
        });
    }

    public function test_super_admin_dashboard_tc_dsbr_002_period_custom_dates_and_url_survive_reload(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openDashboard($browser, $data);
            $browser->click('button[aria-haspopup="dialog"]')->press('12 bulan terakhir')->waitUntil('new URL(location.href).searchParams.get("periode")==="last_12_months"');
            $this->assertMetric($browser, 'Total pendapatan', 'Rp 500.000');
            $this->customRange($browser, $data['day3'], $data['day3']);
            $browser->waitUntil('new URL(location.href).searchParams.get("periode")==="custom"');
            $query = $browser->driver->executeScript('return Object.fromEntries(new URL(location.href).searchParams);');
            foreach (['periode' => 'custom', 'dari' => $data['day3'], 'sampai' => $data['day3']] as $key => $expected) {
                $this->assertSame($expected, $query[$key]);
            }
            $this->assertMetric($browser, 'Total pendapatan', 'Rp 250.000');
            $this->assertSame(250000, $this->chart($browser)['current_total']);
            $browser->refresh()->waitForText('Rp 250.000');
            $this->assertMetric($browser, 'Total booking', '3');
        });
    }

    public function test_super_admin_dashboard_tc_dsbr_003_pending_card_opens_verification_queue(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openDashboard($browser, $data);
            $browser->click('a[href$="/super-admin/verification-vendors"]')->waitForLocation('/super-admin/verification-vendors')->waitForText($data['pending']['name'])->assertSee($data['pending']['name']);
        });
    }

    public static function invalidDates(): array
    {
        return ['reversed' => ['reversed'], 'empty-start' => ['empty-start'], 'empty-end' => ['empty-end']];
    }

    #[DataProvider('invalidDates')]
    public function test_super_admin_dashboard_tc_dsbr_004_invalid_dates_preserve_period(string $variant): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data, $variant): void {
            $this->openDashboard($browser, $data);
            $this->customRange($browser, $variant === 'empty-start' ? '' : $data['monthEnd'], $variant === 'empty-end' ? '' : $data['monthStart']);
            $browser->waitForText(match ($variant) {
                'reversed' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.', 'empty-start' => 'Tanggal mulai harus diisi.', default => 'Tanggal akhir harus diisi.'
            });
            $this->assertMetric($browser, 'Total pendapatan', 'Rp 400.000');
            $this->assertNull($browser->driver->executeScript('return new URL(location.href).searchParams.get("periode");'));
        });
    }

    public function test_super_admin_dashboard_tc_dsbr_005_empty_period_has_zero_metrics(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openDashboard($browser, $data);
            $this->customRange($browser, '2030-01-01', '2030-01-31');
            $browser->waitForText('Belum ada pembanding');
            $this->assertMetric($browser, 'Total pendapatan', 'Rp 0');
            $this->assertMetric($browser, 'Total booking', '0');
            $this->assertSame(0, array_sum($this->chart($browser)['revenues']));
        });
    }
}
