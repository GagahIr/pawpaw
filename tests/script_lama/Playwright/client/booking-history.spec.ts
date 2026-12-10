import { test, expect } from '@playwright/test';
import { fixture, login, selectBookingDate } from '../support/client';

test('TC_HISTORY_001 — daftar aktif pending dan confirmed', async ({ page }) => {
  const data = fixture('history');
  await login(page, data);
  await page.goto('/my-bookings');
  await expect(page.getByRole('tab', { name: 'Aktif', exact: true })).toHaveAttribute('aria-selected', 'true');
  const cards = page.locator('.reservation-card');
  await expect(cards).toHaveCount(5);
  await expect(cards.filter({ hasText: 'Konsultasi Pending' })).toContainText('Menunggu konfirmasi');
  await expect(cards.filter({ hasText: 'Konsultasi Confirmed' })).toContainText('Dikonfirmasi');
  await expect(cards.filter({ hasText: 'Konsultasi Pending' })).toContainText(data.vendor);
  await expect(cards.filter({ hasText: 'Konsultasi Pending' })).toContainText('150.000');
  await expect(cards.filter({ hasText: 'Konsultasi Pending' })).toContainText('10:00');
});

for (const target of ['tab', 'page']) {
  test(`TC_HISTORY_002 — riwayat seluruh status pada ${target}`, async ({ page }) => {
    const data = fixture('history');
    await login(page, data);
    await page.goto(target === 'tab' ? '/my-bookings' : '/history');
    if (target === 'tab') { await page.getByRole('tab', { name: 'Riwayat', exact: true }).click(); }
    for (const name of ['Riwayat completed', 'Riwayat cancelled', 'Riwayat rejected', 'Riwayat Kedaluwarsa']) {
      await expect(page.getByRole('heading', { name, exact: true })).toBeVisible();
    }
    await expect(page.getByText('Kedaluwarsa', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Konsultasi Pending', exact: true })).toHaveCount(0);
  });
}

test('TC_HISTORY_003 — modal detail dapat dibuka dan ditutup', async ({ page }) => {
  const data = fixture('history');
  await login(page, data);
  await page.goto('/my-bookings');
  await page.locator('.reservation-card').filter({ hasText: 'Konsultasi Pending' })
    .getByRole('button', { name: 'Detail reservasi', exact: true }).click();
  const dialog = page.locator('dialog[open]').filter({ hasText: 'Riwayat & Status Reservasi' });
  await expect(dialog).toContainText(data.vendor);
  await expect(dialog).toContainText('Konsultasi Pending');
  await expect(dialog).toContainText('Clinic');
  await expect(dialog).toContainText('150.000');
  await expect(dialog).toContainText('10:00');
  await expect(dialog).toContainText('akan segera memeriksa dan mengonfirmasi reservasi Anda.');
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);
});

test('TC_HISTORY_004 — gabungan filter dan badge jumlah filter lanjutan', async ({ page }) => {
  const data = fixture('history');
  await login(page, data);
  await page.goto('/my-bookings');
  await page.getByRole('searchbox', { name: 'Cari reservasi berdasarkan klinik atau layanan' }).fill(data.vendor);
  await page.getByRole('button', { name: 'Menunggu', exact: true }).click();
  await page.locator('summary').filter({ hasText: 'Filter lainnya' }).click();
  await page.getByLabel('Jenis layanan', { exact: true }).selectOption('grooming');
  await selectBookingDate(page, 'dateFrom', 'Jadwal dari', data.from);
  await selectBookingDate(page, 'dateTo', 'Jadwal sampai', data.to);
  await page.getByLabel('Urutkan', { exact: true }).selectOption('soonest');
  await expect(page.locator('summary')).toContainText('4 aktif');
  await expect(page.locator('.reservation-card')).toHaveCount(2);
  for (const card of await page.locator('.reservation-card').all()) { await expect(card).toContainText('Mandi Bulu'); }
  const earliest = await page.locator('.reservation-card-schedule').first().innerText();
  await page.getByLabel('Urutkan', { exact: true }).selectOption('latest');
  await expect(page.locator('.reservation-card-schedule').last()).toHaveText(earliest);
});

test('TC_HISTORY_005 — batalkan pending lalu temukan di riwayat', async ({ page }) => {
  const data = fixture('history');
  await login(page, data);
  await page.goto('/my-bookings');
  await page.locator('.reservation-card').filter({ hasText: 'Konsultasi Pending' })
    .getByRole('button', { name: 'Batalkan', exact: true }).click();
  await expect(page.getByText('Batalkan reservasi?', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Ya, batalkan', exact: true }).click();
  await expect(page.getByText('Reservasi dibatalkan.', { exact: true })).toBeVisible();
  await expect(page.locator('.reservation-card').filter({ hasText: 'Konsultasi Pending' })).toHaveCount(0);
  await page.getByRole('tab', { name: 'Riwayat', exact: true }).click();
  await expect(page.locator('.reservation-card').filter({ hasText: 'Konsultasi Pending' })).toContainText('Dibatalkan');
  await page.reload();
  await page.getByRole('tab', { name: 'Riwayat', exact: true }).click();
  await expect(page.locator('.reservation-card').filter({ hasText: 'Konsultasi Pending' })).toContainText('Dibatalkan');
});

test('TC_HISTORY_006 — confirmed tidak menyediakan tombol pembatalan', async ({ page }) => {
  const data = fixture('history');
  await login(page, data);
  await page.goto('/my-bookings');
  const card = page.locator('.reservation-card').filter({ hasText: 'Konsultasi Confirmed' });
  await expect(card).toBeVisible();
  await expect(card.getByRole('button', { name: 'Batalkan', exact: true })).toHaveCount(0);
});
