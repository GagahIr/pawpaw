import { test, expect } from '@playwright/test';
import { adminFixture, customAdminRange, loginAdmin, type AdminFixture } from '../support/super-admin';

test.beforeEach(async ({ context }) => { await context.route('https://fluxui.dev/img/demo/user.png', route => route.abort()); });
function metric(page: import('@playwright/test').Page, label: string) {
  return page.getByRole('region', { name: 'Metrik utama' }).locator('article, a').filter({ has: page.getByText(label, { exact: true }) });
}
async function openDashboard(page: import('@playwright/test').Page): Promise<AdminFixture> {
  const data = adminFixture();
  await loginAdmin(page, data.admin);
  await expect.poll(() => page.locator('button[aria-haspopup="dialog"]').evaluate(el => Boolean((el.parentElement as any)._x_dataStack))).toBe(true);
  return data;
}
async function chartTotal(page: import('@playwright/test').Page) {
  return page.locator('[x-data="superAdminRevenueChart"]').evaluate(el => {
    const payload = JSON.parse(el.getAttribute('data-payload')!);
    return { total: payload.current_total, values: payload.revenues, previous: payload.previous_total };
  });
}

test('Super Admin Dashboard TC_DSBR_001 - empat metrik dan grafik sesuai data PostgreSQL', async ({ page }) => {
  await openDashboard(page);
  await expect(metric(page, 'Total pendapatan')).toContainText('Rp 400.000');
  await expect(metric(page, 'Mitra aktif')).toContainText('1');
  await expect(metric(page, 'Menunggu verifikasi')).toContainText('1');
  await expect(metric(page, 'Total booking')).toContainText('3');
  await expect(page.locator('[x-data="superAdminRevenueChart"] .apexcharts-svg')).toBeVisible();
  const chart = await chartTotal(page);
  expect(chart.total).toBe(400000); expect(chart.previous).toBe(100000);
  expect(chart.values.reduce((a: number, b: number) => a + b, 0)).toBe(400000);
});

test('Super Admin Dashboard TC_DSBR_002 - preset, tanggal kustom, grafik dan query URL tersinkron', async ({ page }) => {
  const data = await openDashboard(page);
  await page.locator('button[aria-haspopup="dialog"]').click();
  await page.getByRole('button', { name: '12 bulan terakhir', exact: true }).click();
  await expect(page).toHaveURL(/periode=last_12_months/);
  await expect(metric(page, 'Total pendapatan')).toContainText('Rp 500.000');
  await customAdminRange(page, data.day3, data.day3);
  await expect.poll(() => {
    const query = new URL(page.url()).searchParams;
    return { periode: query.get('periode'), dari: query.get('dari'), sampai: query.get('sampai') };
  }).toEqual({ periode: 'custom', dari: data.day3, sampai: data.day3 });
  await expect(metric(page, 'Total pendapatan')).toContainText('Rp 250.000');
  expect((await chartTotal(page)).total).toBe(250000);
  await page.reload();
  await expect(metric(page, 'Total pendapatan')).toContainText('Rp 250.000');
  await expect(metric(page, 'Total booking')).toContainText('3');
});

test('Super Admin Dashboard TC_DSBR_003 - kartu pending membuka antrean Verification Mitra', async ({ page }) => {
  const data = await openDashboard(page);
  await metric(page, 'Menunggu verifikasi').click();
  await expect(page).toHaveURL(/\/super-admin\/verification-vendors$/);
  await expect(page.getByText(data.pending.name, { exact: true }).first()).toBeVisible();
});

for (const variant of ['reversed', 'empty-start', 'empty-end']) {
  test(`Super Admin Dashboard TC_DSBR_004 - ${variant} ditolak dan periode tetap`, async ({ page }) => {
    const data = await openDashboard(page);
    await customAdminRange(page, variant === 'empty-start' ? '' : data.monthEnd, variant === 'empty-end' ? '' : data.monthStart);
    await expect(page.getByText(variant === 'reversed' ? 'Tanggal akhir tidak boleh sebelum tanggal mulai.' : variant === 'empty-start' ? 'Tanggal mulai harus diisi.' : 'Tanggal akhir harus diisi.', { exact: true })).toBeVisible();
    await expect(metric(page, 'Total pendapatan')).toContainText('Rp 400.000');
    expect(new URL(page.url()).searchParams.get('periode')).toBeNull();
  });
}

test('Super Admin Dashboard TC_DSBR_005 - periode kosong menampilkan nol dan tanpa pembanding', async ({ page }) => {
  await openDashboard(page);
  await customAdminRange(page, '2030-01-01', '2030-01-31');
  await expect(metric(page, 'Total pendapatan')).toContainText('Rp 0');
  await expect(metric(page, 'Total booking')).toContainText('0');
  await expect(page.getByText('Belum ada pembanding', { exact: true })).toBeVisible();
  expect((await chartTotal(page)).values.every((value: number) => value === 0)).toBeTruthy();
});
