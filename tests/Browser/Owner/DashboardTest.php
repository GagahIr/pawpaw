<?php

namespace Tests\Browser\Owner;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class DashboardTest extends DuskTestCase
{
    private function chart(Browser $browser): array
    {
        return $browser->driver->executeScript('return JSON.parse(document.querySelector(\'[x-data="ownerTrendChart"]\').getAttribute("data-payload"));');
    }

    public function test_owner_dashboard_tc_dsbr_001_row_9_metrics_charts_and_pagination(): void
    {
        $data = $this->fixture('owner-management');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $region = '[aria-label="Ringkasan performa bisnis"]';
            $browser->assertSeeIn($region, 'Rp 410.000')->assertSeeIn($region, 'Rp 102.500')->assertSeeIn($region, '12,5%')->assertSee('Layanan terpopuler')->waitFor('[x-data="ownerTrendChart"] .apexcharts-canvas')->assertVisible('[x-data="ownerContributionChart"] .apexcharts-canvas');
            $this->assertSame(410000, array_sum($this->chart($browser)['revenues']));
            $table = 'section[aria-labelledby="recent-transactions-heading"] tbody tr';
            $browser->assertElementsCount($table, 5)->click('button[aria-label="Halaman berikutnya"]')->waitUsing(10, 100, fn () => count($browser->elements($table)) === 3)->assertElementsCount($table, 3);
        });
    }

    public function test_owner_dashboard_tc_dsbr_001_row_10_period_and_granularity_update(): void
    {
        $data = $this->fixture('owner-management');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $browser->waitUntil('Boolean(document.querySelector(\'button[aria-haspopup="dialog"]\')?.parentElement._x_dataStack)')->click('button[aria-haspopup="dialog"]')->press('7 hari terakhir')->waitUntil('new URL(location.href).searchParams.get("periode")==="last_7_days"')->assertSelected('select[wire\\:model\\.live="trendGranularity"]', 'daily');
            $this->applyDashboardRange($browser, 'dashboard', $data['previousStart'], $data['previousEnd']);
            $browser->waitUntil('new URL(location.href).searchParams.get("periode")==="custom"')->assertSeeIn('[aria-label="Ringkasan performa bisnis"]', 'Rp 100.000');
            $query = $browser->driver->executeScript('return Object.fromEntries(new URL(location.href).searchParams);');
            $this->assertSame($data['previousStart'], $query['dari']);
            $this->assertSame($data['previousEnd'], $query['sampai']);
            foreach (['monthly', 'daily'] as $granularity) {
                $browser->select('select[wire\\:model\\.live="trendGranularity"]', $granularity)->waitUsing(10, 100, fn () => $this->chart($browser)['granularity'] === $granularity)->assertSelected('select[wire\\:model\\.live="trendGranularity"]', $granularity);
            }
        });
    }

    public function test_owner_dashboard_tc_dsbr_001_row_10_monthly_chart_stays_inside_custom_dates(): void
    {
        $data = $this->fixture('owner-management');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $this->applyDashboardRange($browser, 'dashboard', $data['monthStart'], $data['day4']);
            $browser->waitUntil('new URL(location.href).searchParams.get("periode")==="custom"')->select('select[wire\\:model\\.live="trendGranularity"]', 'monthly')->waitUsing(10, 100, fn () => $this->chart($browser)['granularity'] === 'monthly');
            $this->assertSame(410000, array_sum($this->chart($browser)['revenues']), 'Monthly chart must respect the selected date range.');
        });
    }

    public function test_owner_dashboard_tc_dsbr_001_row_11_filters_transaction_code_and_reset(): void
    {
        $data = $this->fixture('owner-management');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $browser->type('input[placeholder="Cari nomor / pelanggan..."]', 'Amanda')->select('select[wire\\:model\\.live="paymentFilter"]', 'paid')->select('select[wire\\:model\\.live="bookingStatusFilter"]', 'completed');
            $table = 'section[aria-labelledby="recent-transactions-heading"] tbody tr';
            $browser->waitUsing(10, 100, fn () => count($browser->elements($table)) === 4)->assertElementsCount($table, 4);
            preg_match('/#PP-[A-Z]+-\\d+/', $browser->text($table), $code);
            $this->assertNotEmpty($code);
            $browser->type('input[placeholder="Cari nomor / pelanggan..."]', $code[0])
                ->waitUsing(10, 100, fn () => count($browser->elements($table)) === 1)
                ->assertElementsCount($table, 1)
                ->press('Reset filter')
                ->waitUsing(10, 100, fn () => count($browser->elements($table)) === 5)
                ->assertInputValue('input[placeholder="Cari nomor / pelanggan..."]', '')
                ->assertSelected('select[wire\\:model\\.live="paymentFilter"]', 'all')
                ->assertSelected('select[wire\\:model\\.live="bookingStatusFilter"]', 'all');
        });
    }

    public function test_owner_dashboard_tc_dsbr_001_row_12_downloaded_csv_matches_active_filters(): void
    {
        $data = $this->fixture('owner-management');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $browser->select('select[wire\\:model\\.live="paymentFilter"]', 'paid')->select('select[wire\\:model\\.live="bookingStatusFilter"]', 'completed')->press('Unduh laporan');
            $name = 'laporan-transaksi-'.$data['slug'].'-'.str_replace('-', '', $data['monthStart']).'-'.str_replace('-', '', $data['monthEnd']).'.csv';
            $file = getenv('PAWPAW_REPORT_DIR').'/e2e/downloads/'.$name;
            $browser->waitUsing(15, 100, fn () => is_file($file));
            $csv = file_get_contents($file);
            $this->assertSame('efbbbf', bin2hex(substr($csv, 0, 3)));
            $lines = preg_split('/\\r?\\n/', trim($csv));
            $this->assertCount(5, $lines);
            $this->assertStringContainsString('No. Transaksi', $lines[0]);
            $this->assertStringContainsString('Status Pesanan', $lines[0]);
            foreach (array_slice($lines, 1) as $line) {
                $this->assertStringContainsString('Amanda Dashboard', $line);
                $this->assertStringContainsString('Lunas,Selesai', $line);
            }
        });
    }

    public function test_owner_dashboard_tc_dsbr_001_row_13_empty_period_has_zeroes_and_empty_states(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $browser->assertSeeIn('[aria-label="Ringkasan performa bisnis"]', 'Rp 0')->assertSee('Tidak ada transaksi ditemukan')->assertSee('Belum ada layanan yang diselesaikan pada periode ini.')->assertSee('Belum ada pesanan berstatus selesai pada rentang waktu ini. Grafik akan terisi otomatis saat transaksi selesai.');
        });
    }

    public static function invalidDates(): array
    {
        return ['reversed' => ['reversed'], 'empty-start' => ['empty-start'], 'empty-end' => ['empty-end']];
    }

    #[DataProvider('invalidDates')]
    public function test_owner_dashboard_tc_dsbr_001_row_14_invalid_dates_keep_active_period(string $variant): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data, $variant): void {
            $this->loginOwner($browser, $data);
            $before = $browser->driver->getCurrentURL();
            $this->applyDashboardRange($browser, 'dashboard', $variant === 'empty-start' ? '' : $data['day4'], $variant === 'empty-end' ? '' : $data['monthStart']);
            $browser->waitForText(match ($variant) {
                'reversed' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.', 'empty-start' => 'Tanggal mulai harus diisi.', default => 'Tanggal akhir harus diisi.'
            });
            $this->assertSame($before, $browser->driver->getCurrentURL());
        });
    }
}
