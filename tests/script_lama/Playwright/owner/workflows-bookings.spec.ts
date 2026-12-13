import { test, expect, type Page } from '@playwright/test';
import { login } from '../support/client';
import { forceCall, inspectWorkflow, livewireAction, loginWorkflow, workflowFixture, type WorkflowFixture } from '../support/owner-workflows';

const categories = [
  { code: 'CLI', name: 'Booking Klinik', path: 'booking-clinic', table: 'clinic-bookings-table' },
  { code: 'HTL', name: 'Booking Pet Hotel', path: 'booking-pet-hotel', table: 'pet-hotel-bookings-table' },
  { code: 'GRM', name: 'Booking Grooming', path: 'booking-grooming', table: 'grooming-bookings-table' },
] as const;
async function bookings(page: Page, data: WorkflowFixture, path: string) {
  await loginWorkflow(page, data);
  await page.goto(`${data.base}/admin/${path}`);
  await expect(page.getByRole('row').filter({ hasText: 'Amanda Pending' })).toBeVisible();
}

for (const category of categories) {
  const { code, name, path, table } = category;
  test(`Owner ${name} TC_BOOK_${code}_001 - daftar, pencarian pelanggan dan layanan, filter status`, async ({ page }) => {
    const data = workflowFixture();
    await bookings(page, data, path);
    const search = page.locator('input[wire\\:model\\.live\\.debounce\\.700ms="search"], input[wire\\:model\\.live\\.debounce\\.600ms="search"], input[wire\\:model\\.live\\.debounce\\.500ms="search"], input[wire\\:model\\.live\\.debounce\\.300ms="search"]');
    // PowerGrid exposes its search field in the rendered header.
    const input = (await search.count()) ? search.first() : page.getByPlaceholder(/Search|Cari|Pencarian/i).first();
    await input.fill('Amanda');
    await expect(page.getByRole('row').filter({ hasText: 'Amanda Pending' })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'Bima Confirmed' })).toHaveCount(0);
    await input.fill('Prioritas Owner');
    await expect(page.getByRole('row').filter({ hasText: 'Bima Confirmed' })).toBeVisible();
    await input.fill('');
    const status = page.locator('select[wire\\:model="filters.select.status"]');
    await expect(status).toBeVisible();
    await status.selectOption('pending');
    await expect(page.getByRole('row').filter({ hasText: 'Bima Confirmed' })).toHaveCount(0);
    if (code === 'HTL') await expect(page.getByRole('row').filter({ hasText: 'Amanda Pending' })).toContainText('2 malam');
    await status.selectOption('');
    await expect(page.getByRole('row').filter({ hasText: 'Bima Confirmed' })).toBeVisible();
    const service = page.locator('select[wire\\:model="filters.select.vendor_service_item_id"]');
    await service.selectOption(String(data.items[code][1]));
    await expect(page.getByRole('row').filter({ hasText: 'Amanda Pending' })).toHaveCount(0);
    await service.selectOption(String(data.items[code][0]));
    await expect(page.getByRole('row').filter({ hasText: 'Amanda Pending' })).toBeVisible();
    await page.locator(`#input_${code === 'HTL' ? 'start_date' : 'booking_date'}`).click();
    const calendar = page.locator('.flatpickr-calendar.open');
    const date = new Date(`${data.pendingDate}T12:00:00`);
    await calendar.locator('.cur-year').fill(String(date.getFullYear()));
    await calendar.locator('.cur-year').press('Tab');
    await calendar.locator('.flatpickr-monthDropdown-months').selectOption(String(date.getMonth()));
    const day = calendar.locator('.flatpickr-day:not(.prevMonthDay):not(.nextMonthDay)').filter({ hasText: new RegExp(`^${date.getDate()}$`) });
    await day.click();
    await day.click();
    // PowerGrid submits a range on calendar close, including when time inputs are enabled.
    await livewireAction(page, () => input.click());
    await expect(page.getByRole('row').filter({ hasText: 'Amanda Pending' })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'Bima Confirmed' })).toHaveCount(0);
  });

  test(`Owner ${name} TC_BOOK_${code}_001 - badge sidebar hanya pending`, async ({ page }) => {
    const data = workflowFixture();
    await bookings(page, data, path);
    const link = page.locator(`a[href$="/admin/${path}"]`).first();
    await expect(link).toContainText('1');
  });

  test(`Owner ${name} TC_BOOK_${code}_002 - konfirmasi, selesai, toast, status Client dan badge berkurang`, async ({ page, browser }) => {
    const data = workflowFixture();
    await bookings(page, data, path);
    const row = page.getByRole('row').filter({ hasText: 'Amanda Pending' });
    await livewireAction(page, () => row.getByRole('button', { name: 'Konfirmasi', exact: true }).click());
    await expect(page.getByText('Status booking berhasil diperbarui.', { exact: true })).toBeVisible();
    await expect(row).toContainText('Dikonfirmasi');
    expect(inspectWorkflow(data.vendorId).records[code].find(r => r.id === data.records[code].pending.id)?.status).toBe('confirmed');
    await expect.soft(page.locator(`a[href$="/admin/${path}"]`).first().locator('[data-flux-navlist-badge]'), 'Badge pending must disappear when its last pending booking is confirmed').toHaveCount(0);
    const clientContext = await browser.newContext({ baseURL: 'http://localhost:8765' });
    const client = await clientContext.newPage();
    await login(client, data.records[code].pending);
    await client.goto('/my-bookings');
    await expect(client.getByText('Dikonfirmasi', { exact: true }).first()).toBeVisible();
    await livewireAction(page, () => row.getByRole('button', { name: 'Selesai', exact: true }).click());
    await expect(row.getByRole('button', { name: 'Selesai', exact: true })).toHaveCount(0);
    await expect(row).toContainText('Selesai');
    await client.reload();
    await client.getByRole('tab', { name: /Riwayat/ }).click();
    await expect(client.getByText('Selesai', { exact: true }).first()).toBeVisible();
    await clientContext.close();
    await page.reload();
    await expect(page.locator(`a[href$="/admin/${path}"]`).first().locator('[data-flux-navlist-badge]')).toHaveCount(0);
  });

  test(`Owner ${name} TC_BOOK_${code}_003 - tolak pending dan status Ditolak klinik pada Client`, async ({ page, browser }) => {
    const data = workflowFixture();
    await bookings(page, data, path);
    const row = page.getByRole('row').filter({ hasText: 'Amanda Pending' });
    await livewireAction(page, () => row.getByRole('button', { name: 'Tolak', exact: true }).click());
    await expect(row).toContainText('Ditolak');
    await expect(row.getByRole('button', { name: 'Konfirmasi', exact: true })).toHaveCount(0);
    expect(inspectWorkflow(data.vendorId).records[code].find(r => r.id === data.records[code].pending.id)?.status).toBe('rejected');
    const clientContext = await browser.newContext({ baseURL: 'http://localhost:8765' });
    const client = await clientContext.newPage();
    await login(client, data.records[code].pending);
    await client.goto('/my-bookings');
    await client.getByRole('tab', { name: /Riwayat/ }).click();
    await expect(client.getByText('Ditolak klinik', { exact: true }).first()).toBeVisible();
    await clientContext.close();
  });

  test(`Owner ${name} TC_BOOK_${code}_004 - WhatsApp tab baru dan tandai Tidak Hadir`, async ({ page, context }) => {
    const data = workflowFixture();
    await bookings(page, data, path);
    const row = page.getByRole('row').filter({ hasText: 'Bima Confirmed' });
    // Only the external WhatsApp destination is intercepted; application requests stay real.
    await context.route('https://wa.me/**', route => route.fulfill({ contentType: 'text/html', body: 'WhatsApp test destination' }));
    const popupPromise = context.waitForEvent('page');
    await row.getByRole('button', { name: /^Hubungi via/ }).click();
    const popup = await popupPromise;
    await expect(popup).toHaveURL('https://wa.me/62' + data.records[code].confirmed.phone.slice(1));
    await popup.close();
    await livewireAction(page, () => row.getByRole('button', { name: 'Tidak Hadir', exact: true }).click());
    await expect(row.getByRole('button', { name: 'Tidak Hadir', exact: true })).toHaveCount(0);
    await expect(row).toContainText('Tidak Hadir');
    expect(inspectWorkflow(data.vendorId).records[code].find(r => r.id === data.records[code].confirmed.id)?.status).toBe('no_show');
  });

  test(`Owner ${name} TC_BOOK_${code}_005 - status final tanpa tombol dan transisi ilegal ditolak`, async ({ page }) => {
    const data = workflowFixture();
    await bookings(page, data, path);
    const final = page.getByRole('row').filter({ hasText: 'Citra Completed' });
    await expect(final.getByRole('button', { name: /^(Konfirmasi|Tolak|Selesai|Tidak Hadir)$/ })).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: 'Eka Cancelled' }).getByRole('button', { name: /^(Konfirmasi|Tolak|Selesai|Tidak Hadir)$/ })).toHaveCount(0);
    await forceCall(page, `admin.datatables.${table}`, 'updateBookingStatus', [data.records[code].completed.id, 'confirmed']);
    await expect(page.getByText(/tidak.*valid|tidak.*diizinkan|tidak.*dapat/i).last()).toBeVisible();
    expect(inspectWorkflow(data.vendorId).records[code].find(r => r.id === data.records[code].completed.id)?.status).toBe('completed');
    await forceCall(page, `admin.datatables.${table}`, 'updateBookingStatus', [data.records[code].cancelled.id, 'confirmed']);
    expect(inspectWorkflow(data.vendorId).records[code].find(r => r.id === data.records[code].cancelled.id)?.status).toBe('cancelled');
  });

  test(`Owner ${name} TC_BOOK_${code}_005 - booking klinik lain tidak dapat diubah HTTP 404`, async ({ page }) => {
    const data = workflowFixture();
    const other = workflowFixture();
    await bookings(page, data, path);
    const response = page.waitForResponse(r => r.request().method() === 'POST' && /\/update(?:\?|$)/.test(r.url()));
    await forceCall(page, `admin.datatables.${table}`, 'updateBookingStatus', [other.records[code].pending.id, 'confirmed'], true);
    expect((await response).status()).toBe(404);
    expect(inspectWorkflow(other.vendorId).records[code].find(r => r.id === other.records[code].pending.id)?.status).toBe('pending');
  });
}
