import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { customRange, livewireAction, managementFixture, ownerLogin } from '../support/owner-management';

const trend = '[x-data="ownerTrendChart"]';

test('Owner Dashboard TC_DSBR_001 baris 9 - metrik, grafik, layanan populer dan pagination', async ({ page }) => {
  const data = managementFixture();
  await ownerLogin(page, data);
  const cards = page.getByRole('region', { name: 'Ringkasan performa bisnis' });
  await expect(cards).toContainText('Rp 410.000');
  await expect(cards).toContainText('Rp 102.500');
  await expect(cards).toContainText('12,5%');
  await expect(page.getByRole('heading', { name: 'Layanan terpopuler', exact: true })).toBeVisible();
  await expect(page.locator(`${trend} .apexcharts-canvas`)).toBeVisible();
  await expect(page.locator('[x-data="ownerContributionChart"] .apexcharts-canvas')).toBeVisible();
  const payload = JSON.parse((await page.locator(trend).getAttribute('data-payload'))!);
  expect(payload.revenues.reduce((sum: number, value: number) => sum + value, 0)).toBe(410000);
  const table = page.getByRole('region', { name: 'Transaksi terkini', exact: true });
  await expect(table.locator('tbody tr')).toHaveCount(5);
  await livewireAction(page, () => page.getByRole('button', { name: 'Halaman berikutnya', exact: true }).click());
  await expect(table.locator('tbody tr')).toHaveCount(3);
});

test('Owner Dashboard TC_DSBR_001 baris 10 - preset, tanggal kustom dan granularitas', async ({ page }) => {
  const data = managementFixture();
  await ownerLogin(page, data);
  await page.locator('button[aria-haspopup="dialog"]').click();
  await livewireAction(page, () => page.getByRole('button', { name: '7 hari terakhir', exact: true }).click());
  await expect(page).toHaveURL(/periode=last_7_days/);
  await expect(page.locator('select[wire\\:model\\.live="trendGranularity"]')).toHaveValue('daily');
  await customRange(page, data.previousStart, data.previousEnd);
  await expect(page).toHaveURL(/periode=custom/);
  await expect(page).toHaveURL(new RegExp(`dari=${data.previousStart}`));
  await expect(page).toHaveURL(new RegExp(`sampai=${data.previousEnd}`));
  await expect(page.getByRole('region', { name: 'Ringkasan performa bisnis' })).toContainText('Rp 100.000');
  const select = page.locator('select[wire\\:model\\.live="trendGranularity"]');
  for (const value of ['monthly', 'daily']) {
    await livewireAction(page, () => select.selectOption(value));
    await expect.poll(async () => JSON.parse((await page.locator(trend).getAttribute('data-payload'))!).granularity).toBe(value);
  }
});

test('Owner Dashboard TC_DSBR_001 baris 10 - grafik bulanan tetap sesuai tanggal kustom', async ({ page }) => {
  const data = managementFixture();
  await ownerLogin(page, data);
  await customRange(page, data.monthStart, data.day4);
  await livewireAction(page, () => page.locator('select[wire\\:model\\.live="trendGranularity"]').selectOption('monthly'));
  await expect.poll(async () => {
    const payload = JSON.parse((await page.locator(trend).getAttribute('data-payload'))!);
    return payload.revenues.reduce((sum: number, value: number) => sum + value, 0);
  }).toBe(410000);
});

test('Owner Dashboard TC_DSBR_001 baris 11 - pencarian, filter dan reset transaksi', async ({ page }) => {
  const data = managementFixture();
  await ownerLogin(page, data);
  await livewireAction(page, () => page.getByPlaceholder('Cari nomor / pelanggan...').fill('Amanda'));
  await livewireAction(page, () => page.locator('select[wire\\:model\\.live="paymentFilter"]').selectOption('paid'));
  await livewireAction(page, () => page.locator('select[wire\\:model\\.live="bookingStatusFilter"]').selectOption('completed'));
  const table = page.getByRole('region', { name: 'Transaksi terkini', exact: true });
  await expect(table.locator('tbody tr')).toHaveCount(4);
  const code = (await table.locator('tbody tr').first().innerText()).match(/#PP-[A-Z]+-\d+/)![0];
  await livewireAction(page, () => page.getByPlaceholder('Cari nomor / pelanggan...').fill(code));
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await livewireAction(page, () => page.getByRole('button', { name: 'Reset filter', exact: true }).click());
  await expect(page.getByPlaceholder('Cari nomor / pelanggan...')).toHaveValue('');
  await expect(page.locator('select[wire\\:model\\.live="paymentFilter"]')).toHaveValue('all');
  await expect(page.locator('select[wire\\:model\\.live="bookingStatusFilter"]')).toHaveValue('all');
  await expect(table.locator('tbody tr')).toHaveCount(5);
});

test('Owner Dashboard TC_DSBR_001 baris 12 - unduh CSV mengikuti filter aktif', async ({ page }) => {
  const data = managementFixture();
  await ownerLogin(page, data);
  await livewireAction(page, () => page.locator('select[wire\\:model\\.live="paymentFilter"]').selectOption('paid'));
  await livewireAction(page, () => page.locator('select[wire\\:model\\.live="bookingStatusFilter"]').selectOption('completed'));
  const downloadEvent = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Unduh laporan', exact: true }).click();
  const download = await downloadEvent;
  expect(download.suggestedFilename()).toBe(`laporan-transaksi-${data.slug}-${data.monthStart.replaceAll('-', '')}-${data.monthEnd.replaceAll('-', '')}.csv`);
  const csv = readFileSync((await download.path())!);
  expect(csv.subarray(0, 3).toString('hex')).toBe('efbbbf');
  const lines = csv.toString('utf8').trim().split(/\r?\n/);
  expect(lines).toHaveLength(5);
  expect(lines[0]).toContain('No. Transaksi');
  expect(lines[0]).toContain('Status Pesanan');
  for (const line of lines.slice(1)) {
    expect(line).toContain('Amanda Dashboard');
    expect(line).toContain('Lunas,Selesai');
  }
});

test('Owner Dashboard TC_DSBR_001 baris 13 - tanpa data menampilkan nol dan empty state', async ({ page }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data);
  await expect(page.getByRole('region', { name: 'Ringkasan performa bisnis' })).toContainText('Rp 0');
  await expect(page.getByText('Tidak ada transaksi ditemukan', { exact: true })).toBeVisible();
  await expect(page.getByText('Belum ada layanan yang diselesaikan pada periode ini.', { exact: true })).toBeVisible();
  await expect(page.getByText('Belum ada pesanan berstatus selesai pada rentang waktu ini. Grafik akan terisi otomatis saat transaksi selesai.', { exact: true })).toBeVisible();
});

for (const variant of ['reversed', 'empty-start', 'empty-end'] as const) {
  test(`Owner Dashboard TC_DSBR_001 baris 14 - tanggal ${variant} ditolak`, async ({ page }) => {
    const data = managementFixture(true);
    await ownerLogin(page, data);
    const before = page.url();
    await customRange(page, variant === 'empty-start' ? '' : data.day4, variant === 'empty-end' ? '' : data.monthStart);
    const message = variant === 'reversed' ? 'Tanggal akhir tidak boleh sebelum tanggal mulai.'
      : variant === 'empty-start' ? 'Tanggal mulai harus diisi.' : 'Tanggal akhir harus diisi.';
    await expect(page.getByText(message, { exact: true })).toBeVisible();
    await expect(page).toHaveURL(before);
  });
}
