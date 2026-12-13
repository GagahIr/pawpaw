import { test, expect } from '@playwright/test';
import { clientBooking, inspectManagement, livewireAction, managementFixture, ownerLogin } from '../support/owner-management';
import { selectBookingDate } from '../support/client';

function timeSelector(day: number, field: 'open_time' | 'close_time') {
  return `input[wire\\:model="operatingHours.${day}.${field}"]`;
}

test('Owner Operations TC_OPS_001 - simpan jam, reload dan slot Client berubah', async ({ page, context }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data);
  await page.goto(`${data.base}/admin/operations`);
  await page.locator(timeSelector(0, 'open_time')).fill('08:00');
  await page.locator(timeSelector(0, 'close_time')).fill('20:00');
  await livewireAction(page, () => page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).click());
  await expect(page.getByText('Data berhasil diperbarui.', { exact: true })).toBeVisible();
  expect(inspectManagement(data.vendorId).hours[0].open_time).toMatch(/^08:00/);
  await page.reload();
  await expect(page.locator(timeSelector(0, 'close_time'))).toHaveValue('20:00:00');
  const client = await context.newPage();
  await clientBooking(client, data, 'Clinic');
  await client.getByRole('radio', { name: /Clinic Prioritas Owner/ }).click();
  await selectBookingDate(client, 'bookingDate', 'Tanggal kunjungan', data.monday);
  await expect(client.getByRole('button', { name: 'Pilih jam 08:00', exact: true })).toBeVisible();
  await expect(client.getByRole('button', { name: 'Pilih jam 19:00', exact: true })).toBeVisible();
  await client.goto(`/clinic/${data.slug}`);
  await expect(client.locator('.clinic-hours > div').filter({ hasText: 'Senin' })).toContainText('08:00 – 20:00');
});

test('Owner Operations TC_OPS_002 - Minggu tutup, waktu null dan tampilan Client', async ({ page, context }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data);
  await page.goto(`${data.base}/admin/operations`);
  await livewireAction(page, () => page.locator('[wire\\:model\\.live="operatingHours.6.is_closed"]').click());
  await expect(page.locator(timeSelector(6, 'open_time'))).toHaveCount(0);
  await livewireAction(page, () => page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).click());
  expect(inspectManagement(data.vendorId).hours[6]).toMatchObject({ is_closed: true, open_time: null, close_time: null });
  const client = await context.newPage();
  await clientBooking(client, data, 'Clinic');
  await client.getByRole('radio', { name: /Clinic Prioritas Owner/ }).click();
  const closedDay = client.getByRole('group', { name: 'Tanggal kunjungan', exact: true })
    .getByRole('button').filter({ hasText: 'Tutup' });
  await expect(closedDay.first()).toBeDisabled();
  await expect(closedDay.first()).toContainText('Tutup');
  await client.goto(`/clinic/${data.slug}`);
  await expect(client.locator('.clinic-hours > div').filter({ hasText: 'Minggu' })).toContainText('Tutup');
});

test('Owner Operations TC_OPS_003 - kedua salin cepat, toast dan persistensi', async ({ page }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data);
  await page.goto(`${data.base}/admin/operations`);
  await page.locator(timeSelector(0, 'close_time')).fill('18:00');
  await livewireAction(page, () => page.getByRole('button', { name: 'Terapkan Senin ke Selasa-Jumat', exact: true }).click());
  await expect(page.getByText('Jam operasional Senin berhasil diterapkan ke Selasa-Jumat', { exact: true })).toBeVisible();
  for (const day of [1, 2, 3, 4]) await expect(page.locator(timeSelector(day, 'close_time'))).toHaveValue('18:00');
  await livewireAction(page, () => page.getByRole('button', { name: 'Salin waktu ini ke semua hari', exact: true }).first().click());
  await expect(page.getByText('Jam operasional berhasil disalin ke semua hari', { exact: true })).toBeVisible();
  await livewireAction(page, () => page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).click());
  expect(inspectManagement(data.vendorId).hours.every(hour => hour.close_time?.startsWith('18:00'))).toBe(true);
});

for (const [variant, open, close] of [['reversed', '19:00', '09:00'], ['equal', '09:00', '09:00'],
  ['empty-open', '', '17:00'], ['empty-close', '09:00', '']] as const) {
  test(`Owner Operations TC_OPS_004 - ${variant} ditolak tanpa merusak DB`, async ({ page }) => {
    const data = managementFixture(true);
    await ownerLogin(page, data);
    await page.goto(`${data.base}/admin/operations`);
    await page.locator(timeSelector(0, 'open_time')).fill(open);
    await page.locator(timeSelector(0, 'close_time')).fill(close);
    const response = await livewireAction(page, () => page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).click());
    const payload = await response.json();
    const snapshot = JSON.parse(payload.components[0].snapshot);
    expect(Object.keys(snapshot.memo.errors).length).toBeGreaterThan(0);
    expect(inspectManagement(data.vendorId).hours[0]).toMatchObject({ open_time: '09:00:00', close_time: '17:00:00' });
  });
}

test('Owner Operations TC_OPS_005 - navigasi tanpa simpan membuang perubahan sementara', async ({ page }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data);
  await page.goto(`${data.base}/admin/operations`);
  await page.locator(timeSelector(0, 'open_time')).fill('07:00');
  await livewireAction(page, () => page.getByRole('button', { name: 'Terapkan Senin ke Selasa-Jumat', exact: true }).click());
  await page.getByRole('link', { name: 'Dashboard', exact: true }).click();
  await page.getByRole('link', { name: 'Mitra Operations', exact: true }).click();
  await expect(page.locator(timeSelector(0, 'open_time'))).toHaveValue('09:00:00');
  expect(inspectManagement(data.vendorId).hours.every(hour => hour.open_time?.startsWith('09:00'))).toBe(true);
});
