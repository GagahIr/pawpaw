import { test, expect } from '@playwright/test';
import { fixture, login } from '../support/client';

test('TC_SEARCH_001 — daftar klinik, informasi kartu, dan tautan detail', async ({ page }) => {
  const data = fixture('search');
  await login(page, data);
  await page.goto('/clinic');
  await page.getByLabel('Cari nama atau lokasi klinik', { exact: true }).fill(data.keyword);
  const cards = page.locator('.clinic-card');
  await expect(cards).toHaveCount(3);
  const card = cards.filter({ hasText: data.names.Clinic });
  await expect(card).toContainText(`Jl. Ijen ${data.keyword}`);
  await expect(card).toContainText('Klinik / Medis');
  await expect(card).toContainText('Lihat Klinik');
  await expect(page.locator('.clinic-result-count')).toHaveText('Menampilkan 3 dari 3 klinik');
  await card.click();
  await expect(page).toHaveURL(/\/clinic\/[^/]+$/);
  await expect(page.getByText(data.names.Clinic, { exact: true }).first()).toBeVisible();
});

for (const kind of ['name', 'address']) {
  test(`TC_SEARCH_002 — pencarian berdasarkan ${kind}`, async ({ page }) => {
    const data = fixture('search');
    await login(page, data);
    await page.goto('/clinic');
    const keyword = kind === 'name' ? data.names.Clinic : `Ijen ${data.keyword}`;
    await page.getByLabel('Cari nama atau lokasi klinik', { exact: true }).fill(keyword);
    await expect(page.locator('.clinic-search-summary')).toHaveText(`Hasil pencarian untuk “${keyword}”`);
    await expect(page.locator('.clinic-card')).toHaveCount(kind === 'name' ? 1 : 3);
    await expect(page.locator('.clinic-card').filter({ hasText: data.names.Clinic })).toBeVisible();
  });
}

test('TC_SEARCH_003 — filter Grooming, Pet Hotel, dan Semua', async ({ page }) => {
  const data = fixture('search');
  await login(page, data);
  await page.goto('/clinic');
  await page.getByLabel('Cari nama atau lokasi klinik', { exact: true }).fill(data.keyword);
  await expect(page.locator('.clinic-card')).toHaveCount(3);
  for (const category of ['Grooming', 'Pet Hotel']) {
    await page.getByRole('button', { name: category, exact: true }).click();
    await expect(page.locator('.clinic-card')).toHaveCount(1);
    await expect(page.locator('.clinic-card')).toContainText(data.names[category]);
    await page.getByRole('button', { name: 'Semua', exact: true }).click();
    await expect(page.locator('.clinic-card')).toHaveCount(3);
  }
});

test('TC_SEARCH_004 — kata kunci tidak ditemukan', async ({ page }) => {
  const data = fixture('search');
  await login(page, data);
  await page.goto('/clinic');
  await page.getByLabel('Cari nama atau lokasi klinik', { exact: true }).fill('KlinikAntariksaXYZ999');
  await expect(page.getByRole('heading', { name: 'Klinik belum ditemukan', exact: true })).toBeVisible();
  await expect(page.locator('.clinic-card')).toHaveCount(0);
});

test('TC_SEARCH_005 — seluruh status klinik yang tidak memenuhi syarat disembunyikan', async ({ page }) => {
  const data = fixture('search');
  await login(page, data);
  await page.goto('/clinic');
  for (const name of data.hidden) {
    await page.getByLabel('Cari nama atau lokasi klinik', { exact: true }).fill(name);
    await expect(page.locator('.clinic-search-summary')).toContainText(name);
    await expect(page.getByRole('heading', { name: 'Klinik belum ditemukan', exact: true })).toBeVisible();
    await expect(page.locator('.clinic-card')).toHaveCount(0);
  }
});
