import { test, expect } from '@playwright/test';
import { clientBooking, inspectManagement, livewireAction, managementFixture, ownerLogin, type ManagementFixture } from '../support/owner-management';

async function manage(page: import('@playwright/test').Page, data: ManagementFixture) {
  await ownerLogin(page, data);
  await page.goto(`${data.base}/admin/services/${data.services.Grooming.categoryId}/manage`);
}

async function fillItem(page: import('@playwright/test').Page, name: string, price: string, duration: string) {
  await page.getByPlaceholder('Contoh: Basic Grooming').fill(name);
  await page.getByPlaceholder('100000', { exact: true }).fill(price);
  await page.getByPlaceholder('60', { exact: true }).fill(duration);
  await page.getByPlaceholder('Contoh: Basic Grooming').focus();
}

test('Owner Services TC_SERV_001 - kategori aktif/nonaktif dan visibilitas Client', async ({ page, context }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data);
  await page.goto(`${data.base}/admin/services`);
  const card = page.locator('[data-flux-card]').filter({ has: page.getByRole('heading', { name: 'Grooming', exact: true }) });
  await livewireAction(page, () => card.getByRole('switch').click());
  await expect(card.getByText('Nonaktif', { exact: true })).toBeVisible();
  await expect(card.getByRole('button', { name: 'Aktifkan untuk kelola', exact: true })).toBeDisabled();
  const client = await context.newPage();
  await clientBooking(client, data);
  await expect(client.getByRole('button', { name: 'Grooming', exact: true })).toHaveCount(0);
  await livewireAction(page, () => card.getByRole('switch').click());
  await expect(card.getByText('Aktif', { exact: true })).toBeVisible();
  await expect(card.getByRole('link', { name: 'Kelola Item Service', exact: true })).toBeVisible();
  await client.reload();
  await expect(client.getByRole('button', { name: 'Grooming', exact: true })).toBeVisible();
});

test('Owner Services TC_SERV_002 - tambah item, toast, DB, profil dan booking Client', async ({ page, context }) => {
  const data = managementFixture(true);
  await manage(page, data);
  await livewireAction(page, () => page.getByRole('button', { name: 'Tambah Item', exact: true }).click());
  await fillItem(page, 'Full Grooming Kucing', '120000', '60');
  await page.getByRole('button', { name: 'Simpan', exact: true }).click();
  await expect(page.getByText('Data berhasil ditambahkan.', { exact: true })).toBeVisible();
  await expect(page.getByRole('dialog').filter({ hasText: 'Tambah Item Service Baru' })).toBeHidden();
  await expect(page.getByRole('row').filter({ hasText: 'Full Grooming Kucing' })).toBeVisible();
  expect(inspectManagement(data.vendorId).items.filter(item => item.name === 'Full Grooming Kucing')).toHaveLength(1);
  const client = await context.newPage();
  await clientBooking(client, data, 'Grooming');
  await expect(client.getByRole('radio', { name: /Full Grooming Kucing/ })).toBeVisible();
  await client.goto(`/clinic/${data.slug}`);
  await expect(client.getByText('Full Grooming Kucing', { exact: true })).toBeVisible();
});

test('Owner Services TC_SERV_003 - edit item dan hapus melalui modal konfirmasi', async ({ page }) => {
  const data = managementFixture(true);
  await manage(page, data);
  const row = page.getByRole('row').filter({ hasText: 'Grooming Prioritas Owner' });
  await row.getByRole('button', { name: 'Edit', exact: true }).click();
  await expect(page.getByRole('dialog').getByText('Edit Item Service', { exact: true })).toBeVisible();
  await fillItem(page, 'Full Grooming VIP', '150000', '90');
  await page.getByRole('button', { name: 'Simpan', exact: true }).click();
  await expect(page.getByText('Data berhasil diperbarui.', { exact: true })).toBeVisible();
  const updated = page.getByRole('row').filter({ hasText: 'Full Grooming VIP' });
  await expect(updated).toContainText('150.000');
  await expect(updated).toContainText('90 menit');
  expect(inspectManagement(data.vendorId).items.find(item => item.id === data.services.Grooming.itemId)).toMatchObject({ name: 'Full Grooming VIP', price: 150000, duration: 90 });
  await updated.locator('[wire\\:click*="openDeleteConfirm"]').click();
  await expect(page.getByRole('dialog').getByText('Hapus Item Service?', { exact: true })).toBeVisible();
  expect(inspectManagement(data.vendorId).items.find(item => item.id === data.services.Grooming.itemId)?.deleted_at).toBeNull();
  await page.getByRole('button', { name: 'Ya, Hapus', exact: true }).click();
  await expect(page.getByText('Data berhasil dihapus.', { exact: true })).toBeVisible();
  await expect(updated).toHaveCount(0);
  expect(inspectManagement(data.vendorId).items.find(item => item.id === data.services.Grooming.itemId)?.deleted_at).not.toBeNull();
});

for (const variant of ['empty', 'zero'] as const) {
  test(`Owner Services TC_SERV_004 - input ${variant} ditolak oleh validasi server`, async ({ page }) => {
    const data = managementFixture(true);
    await manage(page, data);
    await livewireAction(page, () => page.getByRole('button', { name: 'Tambah Item', exact: true }).click());
    if (variant === 'zero') await fillItem(page, 'Tes Item', '0', '0');
    // Submit to the real Livewire endpoint through the browser despite native HTML input constraints.
    await page.locator('form[wire\\:submit="save"]').evaluate(async (form) => {
      const root = form.closest('[wire\\:id]')!;
      await (window as any).Livewire.find(root.getAttribute('wire:id')).call('save');
    });
    await expect(page.getByText(variant === 'empty' ? 'Nama item harus diisi' : 'Harga minimal 1', { exact: true })).toBeVisible();
    await expect(page.getByText(variant === 'empty' ? 'Durasi harus diisi' : 'Durasi minimal 1 menit', { exact: true })).toBeVisible();
    expect(inspectManagement(data.vendorId).items).toHaveLength(3);
  });
}

test('Owner Services TC_SERV_005 - kategori tidak valid menghasilkan HTTP 404', async ({ page }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data);
  const response = await page.goto(`${data.base}/admin/services/999999/manage`);
  expect(response?.status()).toBe(404);
});

test('Owner Services TC_SERV_005 - Front Office tidak melihat switch dan aksi paksa ditolak', async ({ page }) => {
  const data = managementFixture(true);
  await ownerLogin(page, data, true);
  await page.goto(`${data.base}/admin/services`);
  await expect(page.getByRole('switch')).toHaveCount(0);
  const denied = page.waitForResponse(result => result.request().method() === 'POST' && result.url().includes('/update'));
  await page.locator('[wire\\:id]').first().evaluate((root, categoryId) => {
    void (window as any).Livewire.find(root.getAttribute('wire:id')).call('toggleService', categoryId);
  }, data.services.Grooming.categoryId);
  expect((await denied).status()).toBe(403);
  expect(Boolean(inspectManagement(data.vendorId).services.find(service => service.id === data.services.Grooming.id)?.status_service)).toBe(true);
});
