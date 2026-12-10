import { test, expect, type Page, type Locator } from '@playwright/test';
import { adminFixture, callAdmin, inspectAccount, loginAdmin, type AdminFixture } from '../support/super-admin';
import { login as clientLogin } from '../support/client';

test.beforeEach(async ({ context }) => { await context.route('https://fluxui.dev/img/demo/user.png', route => route.abort()); });
async function users(page: Page) { const data = adminFixture(); await loginAdmin(page, data.admin); await page.goto('/super-admin/manage-users'); return data; }
function editor(page: Page) { return page.getByRole('dialog').filter({ hasText: 'Field bertanda wajib diisi.' }); }
async function fillAccount(dialog: Locator, data: AdminFixture, type = 'client') {
  await dialog.getByRole('textbox', { name: 'Nama', exact: true }).fill('Budi Client Baru');
  await dialog.getByRole('textbox', { name: 'Username', exact: true }).fill(`budi_${data.suffix}`);
  await dialog.getByRole('textbox', { name: 'Email', exact: true }).fill(`budi-${data.suffix}@example.test`);
  await dialog.getByRole('textbox', { name: 'Telepon', exact: true }).fill('08123450001');
  await dialog.getByRole('textbox', { name: 'Password', exact: true }).fill('Passw0rd123');
  if (type === 'staff') {
    await dialog.getByRole('combobox', { name: 'Tipe akun', exact: true }).selectOption('staff');
    await dialog.getByRole('combobox', { name: 'Vendor', exact: true }).selectOption(String(data.vendor.id));
    await dialog.getByRole('combobox', { name: 'Role', exact: true }).selectOption(String(data.staff.role_id));
    await dialog.getByRole('combobox', { name: 'Posisi', exact: true }).selectOption('front_office');
  }
}

test('Super Admin Manage Users TC_USER_001 - daftar, pencarian, filter email dan detail staff akurat', async ({ page }) => {
  const data = await users(page);
  await expect(page.getByRole('row').filter({ hasText: data.admin.email })).toHaveCount(0);
  await expect(page.getByRole('row').filter({ hasText: data.client.name })).toBeVisible();
  const search = page.locator('input[wire\\:model\\.live\\.debounce\\.700ms="search"]');
  await search.fill('Amanda');
  await expect(page.getByRole('row').filter({ hasText: data.staff.name })).toHaveCount(0);
  await search.fill('');
  const email = page.locator('input[wire\\:model="filters.input_text.email"]');
  await email.fill(data.staff.email);
  await expect(page.getByRole('row').filter({ hasText: data.client.name })).toHaveCount(0);
  const row = page.getByRole('row').filter({ hasText: data.staff.name });
  await row.getByRole('button', { name: 'Detail', exact: true }).click();
  const detail = page.getByRole('dialog').filter({ hasText: data.staff.email });
  for (const value of [data.staff.name, data.staff.email, data.staff.username, data.staff.phone_number, data.vendor.name, 'front_office', 'Staff vendor']) {
    await expect(detail.getByText(value, { exact: true }).first()).toBeVisible();
  }
});

for (const type of ['client', 'staff']) {
  test(`Super Admin Manage Users TC_USER_002 - tambah ${type}, toast, tabel, hash dan relasi`, async ({ page }) => {
    const data = await users(page);
    await page.getByRole('button', { name: 'Tambah akun', exact: true }).click();
    await fillAccount(editor(page), data, type);
    await editor(page).getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.getByText('Akun berhasil dibuat.', { exact: true })).toBeVisible();
    await expect(editor(page)).toBeHidden();
    await expect(page.getByRole('row').filter({ hasText: `budi-${data.suffix}@example.test` })).toBeVisible();
    const stored = inspectAccount(`budi-${data.suffix}@example.test`)!;
    expect(stored.passwordMatches).toBeTruthy();
    expect(stored.clientRelation).toBe(type === 'client');
    expect(stored.staff).toHaveLength(type === 'staff' ? 1 : 0);
    if (type === 'staff') expect(stored.staff[0]).toEqual({ vendor_id: data.vendor.id, position: 'front_office' });
  });
}

test('Super Admin Manage Users TC_USER_003 - edit tanpa password, password baru dan login ulang Client', async ({ page, browser }) => {
  const data = await users(page);
  let row = page.getByRole('row').filter({ hasText: data.client.email });
  await row.getByRole('button', { name: 'Edit', exact: true }).click();
  await editor(page).getByRole('textbox', { name: 'Nama', exact: true }).fill('Budi Updated');
  await editor(page).getByRole('button', { name: 'Simpan', exact: true }).click();
  await expect(page.getByText('Akun berhasil diperbarui.', { exact: true })).toBeVisible();
  expect(inspectAccount(data.client.email, data.client.password)).toMatchObject({ name: 'Budi Updated', passwordMatches: true });
  row = page.getByRole('row').filter({ hasText: data.client.email });
  await row.getByRole('button', { name: 'Edit', exact: true }).click();
  await editor(page).getByRole('textbox', { name: 'Password', exact: true }).fill('NewPass1234');
  await editor(page).getByRole('button', { name: 'Simpan', exact: true }).click();
  await expect(editor(page)).toBeHidden();
  expect(inspectAccount(data.client.email, 'NewPass1234')?.passwordMatches).toBeTruthy();
  expect(inspectAccount(data.client.email, data.client.password)?.passwordMatches).toBeFalsy();
  const clientContext = await browser.newContext({ baseURL: 'http://localhost:8765' });
  try { await clientLogin(await clientContext.newPage(), { ...data.client, password: 'NewPass1234' }); }
  finally { await clientContext.close(); }
});

test('Super Admin Manage Users TC_USER_004 - hapus akun tanpa booking harus soft delete', async ({ page }) => {
  const data = await users(page);
  await page.getByRole('button', { name: 'Tambah akun', exact: true }).click();
  await fillAccount(editor(page), data);
  await editor(page).getByRole('button', { name: 'Simpan', exact: true }).click();
  await expect(editor(page)).toBeHidden();
  const email = `budi-${data.suffix}@example.test`;
  const row = page.getByRole('row').filter({ hasText: email });
  await row.getByRole('button', { name: 'Hapus', exact: true }).click();
  const confirmation = page.getByRole('dialog').filter({ hasText: 'Hapus akun?' });
  await expect(confirmation).toBeVisible();
  expect(inspectAccount(email)).not.toBeNull();
  const deletion = page.waitForResponse(r => r.request().method() === 'POST' && (r.request().postData() ?? '').includes('deleteUser'));
  await confirmation.getByRole('button', { name: 'Hapus', exact: true }).click();
  expect.soft((await deletion).status()).toBe(200);
  await expect.soft(confirmation).toBeHidden();
  await expect.soft(page.getByText('Akun berhasil dihapus.', { exact: true })).toBeVisible();
  await expect.soft(row).toHaveCount(0);
  const stored = inspectAccount(email);
  expect.soft(stored, 'Spreadsheet requires the deleted row to remain with deleted_at').not.toBeNull();
  if (stored) expect.soft(stored.deleted_at).not.toBeNull();
});

test('Super Admin Manage Users TC_USER_004 - hapus Client yang memiliki booking tidak menghasilkan HTTP 500', async ({ page }) => {
  const data = await users(page);
  const row = page.getByRole('row').filter({ hasText: data.client.email });
  await row.getByRole('button', { name: 'Hapus', exact: true }).click();
  const response = page.waitForResponse(r => r.request().method() === 'POST' && (r.request().postData() ?? '').includes('deleteUser'));
  await page.getByRole('dialog').filter({ hasText: 'Hapus akun?' }).getByRole('button', { name: 'Hapus', exact: true }).click();
  expect((await response).status()).toBe(200);
  const stored = inspectAccount(data.client.email);
  expect(stored, 'Soft delete must retain the account row').not.toBeNull();
  expect(stored!.deleted_at).not.toBeNull();
});

for (const variant of ['empty', 'duplicate-email', 'duplicate-username', 'duplicate-phone', 'short-password', 'staff-without-vendor']) {
  test(`Super Admin Manage Users TC_USER_005 - ${variant} ditolak tanpa membuat akun`, async ({ page }) => {
    const data = await users(page);
    await page.getByRole('button', { name: 'Tambah akun', exact: true }).click();
    const dialog = editor(page);
    if (variant !== 'empty') await fillAccount(dialog, data);
    if (variant === 'duplicate-email') await dialog.getByRole('textbox', { name: 'Email', exact: true }).fill(data.client.email);
    if (variant === 'duplicate-username') await dialog.getByRole('textbox', { name: 'Username', exact: true }).fill(data.client.username);
    if (variant === 'duplicate-phone') await dialog.getByRole('textbox', { name: 'Telepon', exact: true }).fill(data.client.phone_number);
    if (variant === 'short-password') await dialog.getByRole('textbox', { name: 'Password', exact: true }).fill('123');
    if (variant === 'staff-without-vendor') await dialog.getByRole('combobox', { name: 'Tipe akun', exact: true }).selectOption('staff');
    await callAdmin(page, 'super_admin.manage_user.manage-user', 'saveUser');
    await expect(dialog.locator('[data-flux-error]').filter({ hasText: /\S/ }).first()).toBeVisible();
    expect(inspectAccount(`budi-${data.suffix}@example.test`)).toBeNull();
    expect(inspectAccount(data.client.email)?.name).toBe(data.client.name);
  });
}

test('Super Admin Manage Users TC_USER_006 - permintaan hapus diri 403 dan aksi suspend manual belum tersedia', async ({ page }) => {
  const data = await users(page);
  await expect(page.getByRole('button', { name: /suspend/i })).toHaveCount(0);
  const response = page.waitForResponse(r => r.request().method() === 'POST' && (r.request().postData() ?? '').includes('confirmDeleteUser'));
  await callAdmin(page, 'super_admin.manage_user.manage-user', 'confirmDeleteUser', [data.admin.id], true);
  expect((await response).status()).toBe(403);
  expect(inspectAccount(data.admin.email)).not.toBeNull();
});
