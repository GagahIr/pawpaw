import { test, expect, type Page } from '@playwright/test';
import { forceCall, inspectWorkflow, livewireAction, loginWorkflow, testImage, workflowFixture } from '../support/owner-workflows';

async function fillStaff(page: Page, suffix: string) {
  await page.getByPlaceholder('Masukkan nama lengkap').fill('Staff Baru PawPaw');
  await page.getByPlaceholder('staff@example.com').fill(`fo-${suffix}@example.test`);
  await page.getByPlaceholder('+628****5678').fill('0814' + String(Date.now()).slice(-8));
  await page.getByPlaceholder('Minimal 8 karakter').fill('NewStaffPass123');
}

test('Owner Manage Staff TC_STAFF_001 - tambah, edit, hapus, toast dan login staff', async ({ page, browser }) => {
  const data = workflowFixture(true);
  await loginWorkflow(page, data);
  await page.goto(`${data.base}/admin/manage-staff`);
  await livewireAction(page, () => page.getByRole('button', { name: '+ Tambah Staff Front Office', exact: true }).click());
  await fillStaff(page, data.suffix);
  await page.getByRole('button', { name: 'Simpan', exact: true }).click();
  await expect(page.getByText('Data berhasil ditambahkan.', { exact: true })).toBeVisible();
  let row = page.getByRole('row').filter({ hasText: 'Staff Baru PawPaw' });
  await expect(row).toBeVisible();
  const staff = inspectWorkflow(data.vendorId).staff.find(s => s.name === 'Staff Baru PawPaw')!;
  expect(staff.position).toBe('front_office');
  await livewireAction(page, () => row.locator('[wire\\:click^="edit("]').click());
  await page.getByPlaceholder('Masukkan nama lengkap').fill('Staff Diperbarui PawPaw');
  await page.getByRole('button', { name: 'Perbarui', exact: true }).click();
  await expect(page.getByText('Data berhasil diperbarui.', { exact: true })).toBeVisible();
  expect(inspectWorkflow(data.vendorId).staff.find(s => s.id === staff.id)?.name).toBe('Staff Diperbarui PawPaw');
  const staffContext = await browser.newContext();
  const staffPage = await staffContext.newPage();
  await loginWorkflow(staffPage, { ...data, frontOffice: { email: staff.email, password: 'NewStaffPass123' } }, true);
  await staffContext.close();
  row = page.getByRole('row').filter({ hasText: 'Staff Diperbarui PawPaw' });
  await row.locator('[wire\\:click^="confirmDelete("]').click();
  await expect(page.getByRole('dialog').getByText('Hapus Data?', { exact: true })).toBeVisible();
  expect(inspectWorkflow(data.vendorId).staff.some(s => s.id === staff.id)).toBeTruthy();
  await page.getByRole('button', { name: 'Ya, Hapus', exact: true }).click();
  await expect(page.getByText('Data berhasil dihapus.', { exact: true })).toBeVisible();
  await expect(row).toHaveCount(0);
  expect(inspectWorkflow(data.vendorId).staff.some(s => s.id === staff.id)).toBeFalsy();
});

for (const variant of ['duplicate-email', 'duplicate-phone', 'short-password'] as const) {
  test(`Owner Manage Staff TC_STAFF_003 - ${variant} ditolak`, async ({ page }) => {
    const data = workflowFixture(true);
    await loginWorkflow(page, data);
    await page.goto(`${data.base}/admin/manage-staff`);
    await livewireAction(page, () => page.getByRole('button', { name: '+ Tambah Staff Front Office', exact: true }).click());
    await fillStaff(page, data.suffix);
    if (variant === 'duplicate-email') await page.getByPlaceholder('staff@example.com').fill(data.owner.email);
    if (variant === 'duplicate-phone') await page.getByPlaceholder('+628****5678').fill(data.duplicateVendor.contact);
    if (variant === 'short-password') await page.getByPlaceholder('Minimal 8 karakter').fill('123');
    await page.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.locator('[data-flux-error]').filter({ hasText: /\S/ }).first()).toBeVisible();
    expect(inspectWorkflow(data.vendorId).staff.filter(s => s.position === 'front_office')).toHaveLength(0);
  });
}

for (const method of ['toggleForm', 'edit', 'confirmDelete', 'delete', 'save']) {
  test(`Owner Manage Staff TC_STAFF_003 - Front Office ${method} paksa HTTP 403`, async ({ page }) => {
    const data = workflowFixture();
    await loginWorkflow(page, data, true);
    await page.goto(`${data.base}/admin/manage-staff`);
    await expect(page.getByRole('button', { name: '+ Tambah Staff Front Office', exact: true })).toHaveCount(0);
    const staff = inspectWorkflow(data.vendorId).staff.find(s => s.position === 'front_office')!;
    const response = page.waitForResponse(r => r.request().method() === 'POST' && /\/update(?:\?|$)/.test(r.url()));
    await forceCall(page, 'vendor.manage_staff.manage', method, ['edit', 'confirmDelete'].includes(method) ? [staff.id] : [], true);
    expect((await response).status()).toBe(403);
    expect(inspectWorkflow(data.vendorId).staff.some(s => s.id === staff.id)).toBeTruthy();
  });
}

test('Owner Manage Staff TC_STAFF_002 - profil pribadi, avatar, ganti password dan login ulang', async ({ page, browser }) => {
  const data = workflowFixture();
  await loginWorkflow(page, data);
  await page.goto(`${data.base}/admin/my-profile`);
  await livewireAction(page, () => page.getByRole('button', { name: 'Edit profil', exact: true }).click());
  await page.getByPlaceholder('Nama lengkap pengelola').fill('Owner Profil Diperbarui');
  await page.getByPlaceholder('0812 3456 7890').fill('0815' + String(data.vendorId).padStart(8, '0'));
  const upload = page.waitForResponse(r => r.request().method() === 'POST' && (r.request().postData() ?? '').includes('_finishUpload'));
  await page.locator('#owner-avatar-input').setInputFiles({ name: 'avatar.png', mimeType: 'image/png', buffer: testImage() });
  expect((await upload).status()).toBe(200);
  await expect(page.getByAltText('Preview Foto')).toBeVisible();
  await page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).filter({ visible: true }).click();
  await expect(page.getByText('Data berhasil diperbarui.', { exact: true })).toBeVisible();
  await expect(page.getByPlaceholder('Nama lengkap pengelola')).toHaveValue('Owner Profil Diperbarui');
  await livewireAction(page, () => page.getByRole('button', { name: 'Ubah kata sandi', exact: true }).click());
  await page.getByPlaceholder('Masukkan kata sandi saat ini').fill(data.owner.password);
  await page.getByPlaceholder('Minimal 8 karakter').fill('ChangedOwnerPass123');
  await page.getByPlaceholder('Ulangi kata sandi baru').fill('ChangedOwnerPass123');
  await page.getByRole('button', { name: 'Simpan Kata Sandi', exact: true }).click();
  await expect(page.getByText('Kata sandi berhasil diperbarui.', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Keluar dari akun', exact: true }).click();
  await expect(page).toHaveURL(`${data.base}/login`);
  const next = await browser.newContext();
  await loginWorkflow(await next.newPage(), { ...data, owner: { ...data.owner, password: 'ChangedOwnerPass123' } });
  await next.close();
});

test('Owner Manage Staff TC_STAFF_004 - email invalid, avatar PDF, password lama salah dan konfirmasi berbeda', async ({ page }) => {
  const data = workflowFixture();
  await loginWorkflow(page, data);
  await page.goto(`${data.base}/admin/my-profile`);
  await livewireAction(page, () => page.getByRole('button', { name: 'Edit profil', exact: true }).click());
  await page.getByPlaceholder('owner@klinik.com').fill('invalid');
  await forceCall(page, 'vendor.owner_profile.owner-profile', 'save');
  await expect(page.getByText('Format email tidak valid', { exact: true })).toBeVisible();
  await page.locator('#owner-avatar-input').setInputFiles({ name: 'avatar.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF') });
  await expect(page.getByText('Format gambar harus JPEG, PNG, atau WebP', { exact: true }).filter({ visible: true })).toBeVisible();
  await livewireAction(page, () => page.getByRole('button', { name: 'Ubah kata sandi', exact: true }).click());
  await page.getByPlaceholder('Masukkan kata sandi saat ini').fill('wrong-password');
  await page.getByPlaceholder('Minimal 8 karakter').fill('ChangedOwnerPass123');
  await page.getByPlaceholder('Ulangi kata sandi baru').fill('ChangedOwnerPass123');
  await page.getByRole('button', { name: 'Simpan Kata Sandi', exact: true }).click();
  await expect(page.locator('[data-flux-error]').filter({ hasText: /salah|sesuai/i }).first()).toBeVisible();
  await page.getByPlaceholder('Masukkan kata sandi saat ini').fill(data.owner.password);
  await page.getByPlaceholder('Ulangi kata sandi baru').fill('DifferentOwnerPass123');
  await page.getByRole('button', { name: 'Simpan Kata Sandi', exact: true }).click();
  await expect(page.locator('[data-flux-error]').filter({ hasText: /sama|cocok/i }).first()).toBeVisible();
});
