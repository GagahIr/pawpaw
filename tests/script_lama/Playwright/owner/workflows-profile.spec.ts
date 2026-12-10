import { test, expect, type Page } from '@playwright/test';
import { forceCall, inspectWorkflow, loginWorkflow, testImage, workflowFixture, type WorkflowFixture } from '../support/owner-workflows';
import { login } from '../support/client';

async function profile(page: Page, data: WorkflowFixture, fo = false) {
  await loginWorkflow(page, data, fo);
  await page.goto(`${data.base}/admin/profile-vendor`);
}

test('Owner Profile Mitra TC_PROF_001 - simpan informasi, toast, DB dan detail Client', async ({ page, context }) => {
  const data = workflowFixture();
  await profile(page, data);
  const email = `clinic-${data.suffix}@example.test`;
  await page.getByPlaceholder('vendor@example.com').fill(email);
  await page.getByPlaceholder('Jln. Sudirman No. 123, Jakarta Selatan').fill('Jl. Ijen 45 Malang');
  await page.getByPlaceholder('+62812345678', { exact: true }).fill('0813' + String(data.vendorId).padStart(8, '0'));
  await page.getByPlaceholder('Deskripsi singkat tentang mitra Anda').fill('Klinik ramah hewan PawPaw');
  await page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).click();
  await expect(page.getByText('Data berhasil diperbarui.', { exact: true })).toBeVisible();
  expect(inspectWorkflow(data.vendorId).vendor).toMatchObject({ email, address: 'Jl. Ijen 45 Malang', description: 'Klinik ramah hewan PawPaw' });
  const client = await context.newPage();
  await login(client, data.client);
  await client.goto(`/clinic/${data.slug}`);
  await expect(client.getByText('Jl. Ijen 45 Malang', { exact: false }).first()).toBeVisible();
  await expect(client.getByText('Klinik ramah hewan PawPaw', { exact: false }).first()).toBeVisible();
});

test('Owner Profile Mitra TC_PROF_002 - preview PNG, konversi WebP dan logo setelah reload', async ({ page }) => {
  const data = workflowFixture();
  await profile(page, data);
  const upload = page.waitForResponse(r => r.request().method() === 'POST' && (r.request().postData() ?? '').includes('_finishUpload'));
  await page.locator('input[type=file]').setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: testImage() });
  expect((await upload).status()).toBe(200);
  await expect(page.getByAltText('Logo preview')).toBeVisible();
  await expect(page.getByText(/Gambar siap diupload/)).toBeVisible();
  await page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).click();
  await expect(page.getByText('Data berhasil diperbarui.', { exact: true })).toBeVisible();
  const result = inspectWorkflow(data.vendorId);
  expect(result.vendor.logo).toMatch(/\.webp$/);
  expect(result.logoExists).toBeTruthy();
  await expect(page.getByAltText('Mitra Logo')).toHaveAttribute('src', new RegExp(result.vendor.logo!));
  await page.reload();
  await expect(page.locator(`img[src$="${result.vendor.logo}"]`).first()).toBeVisible();
});

test('Owner Profile Mitra TC_PROF_003 - nama baru mengubah slug dan mengarahkan ke subdomain baru', async ({ page }) => {
  const data = workflowFixture();
  await profile(page, data);
  const name = `Klinik Baru ${data.suffix}`;
  const slug = `klinik-baru-${data.suffix}`;
  await page.getByPlaceholder('Contoh: PawPaw Grooming Studio').fill(name);
  await page.getByRole('button', { name: 'Simpan Perubahan', exact: true }).click();
  const newBase = `http://${slug}.localhost:8765`;
  await expect.soft(page, 'Host-only local cookies do not survive the subdomain change').toHaveURL(`${newBase}/admin/profile-vendor`);
  expect(inspectWorkflow(data.vendorId).vendor).toMatchObject({ name, slug });
  if (page.url() === `${newBase}/login`) {
    await loginWorkflow(page, { ...data, base: newBase, slug }, false, '/admin/profile-vendor');
    await page.goto(`${newBase}/admin/profile-vendor`);
  }
  await expect(page.getByPlaceholder('Contoh: PawPaw Grooming Studio')).toHaveValue(name);
  expect((await page.goto(`${data.base}/admin/profile-vendor`))?.status()).toBe(404);
});

for (const variant of ['empty', 'bad-email', 'duplicate-email', 'duplicate-contact'] as const) {
  test(`Owner Profile Mitra TC_PROF_004 - ${variant} ditolak dan DB tetap`, async ({ page }) => {
    const data = workflowFixture();
    const before = inspectWorkflow(data.vendorId).vendor;
    await profile(page, data);
    if (variant === 'empty') await page.getByPlaceholder('Contoh: PawPaw Grooming Studio').fill('');
    if (variant === 'bad-email') await page.getByPlaceholder('vendor@example.com').fill('invalid');
    if (variant === 'duplicate-email') await page.getByPlaceholder('vendor@example.com').fill(data.duplicateVendor.email);
    if (variant === 'duplicate-contact') await page.getByPlaceholder('+62812345678', { exact: true }).fill(data.duplicateVendor.contact);
    // Exercise server validation through the actual browser session despite HTML constraints.
    await forceCall(page, 'vendor.profile_vendor.profile-vendor', 'save');
    await expect(page.locator('[data-flux-error]').filter({ hasText: /\S/ }).first()).toBeVisible();
    expect(inspectWorkflow(data.vendorId).vendor).toEqual(before);
  });
}

for (const variant of ['pdf', 'oversize'] as const) {
  test(`Owner Profile Mitra TC_PROF_005 - logo ${variant} menampilkan validasi tanpa error server`, async ({ page }) => {
    const data = workflowFixture();
    await profile(page, data);
    const failures: number[] = [];
    page.on('response', r => { if (r.request().method() === 'POST' && r.status() >= 500) failures.push(r.status()); });
    const buffer = variant === 'pdf' ? Buffer.from('%PDF-1.4\n%%EOF') : Buffer.concat([testImage(), Buffer.alloc(2100 * 1024)]);
    const upload = page.waitForResponse(r => r.request().method() === 'POST' && (r.request().postData() ?? '').includes('_finishUpload'));
    await page.locator('input[type=file]').setInputFiles({ name: variant === 'pdf' ? 'bad.pdf' : 'large.png', mimeType: variant === 'pdf' ? 'application/pdf' : 'image/png', buffer });
    expect((await upload).status(), 'Invalid files must reach validation without an HTTP 500 preview error').toBe(200);
    if (variant === 'oversize') await expect(page.getByAltText('Logo preview')).toBeVisible();
    await forceCall(page, 'vendor.profile_vendor.profile-vendor', 'save');
    await expect(page.locator('[data-flux-error]').filter({ hasText: /\S/ }).first()).toBeVisible();
    expect(failures).toEqual([]);
    expect(inspectWorkflow(data.vendorId).vendor.logo).toBeNull();
  });
}

test('Owner Profile Mitra TC_PROF_005 - Front Office read only dan save paksa HTTP 403', async ({ page }) => {
  const data = workflowFixture();
  await profile(page, data, true);
  await expect(page.getByPlaceholder('Contoh: PawPaw Grooming Studio')).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Simpan Perubahan', exact: true })).toHaveCount(0);
  const response = page.waitForResponse(r => r.request().method() === 'POST' && /\/update(?:\?|$)/.test(r.url()));
  await forceCall(page, 'vendor.profile_vendor.profile-vendor', 'save', [], true);
  expect((await response).status()).toBe(403);
});
