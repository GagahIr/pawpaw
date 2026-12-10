import { test, expect } from '@playwright/test';
import { livewireUpdateURL } from '../support/client';
import { fillOwnerStep, fillVendorStep, inspectRegistration, registrationIdentity } from '../support/priority';

for (const field of ['email', 'phone'] as const) {
  test(`Owner TC_REG_004 — ${field} pemilik sama dengan mitra menahan langkah kedua`, async ({ page }) => {
    const data = registrationIdentity();
    await fillVendorStep(page, data);
    await fillOwnerStep(page, data);
    const input = field === 'email'
      ? page.getByRole('textbox', { name: 'Email', exact: true })
      : page.getByRole('textbox', { name: 'No. WhatsApp/Telepon', exact: true });
    await input.fill(field === 'email' ? data.email : data.phone);
    await expect(page.getByText(field === 'email'
      ? 'Email pemilik tidak boleh sama dengan email mitra.'
      : 'Nomor telepon pemilik tidak boleh sama dengan kontak mitra.', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Selanjutnya', exact: true })).toBeDisabled();
    expect(inspectRegistration(data.email)).toEqual({ users: 0, profiles: 0, vendors: 0 });
    expect(inspectRegistration(data.ownerEmail)).toEqual({ users: 0, profiles: 0, vendors: 0 });

    await input.fill(field === 'email' ? data.ownerEmail : data.ownerPhone);
    await expect(page.getByRole('button', { name: 'Selanjutnya', exact: true })).toBeEnabled();
  });
}

test('Owner TC_REG_007 — belum menyetujui pembayaran tidak dapat melanjutkan', async ({ page }) => {
  const data = registrationIdentity();
  await fillVendorStep(page, data);
  await fillOwnerStep(page, data);
  await page.getByRole('button', { name: 'Selanjutnya', exact: true }).click();
  const agreement = page.getByRole('checkbox', {
    name: 'Saya bersedia membayar biaya langganan sebelum menggunakan layanan mitra.', exact: true,
  });
  await expect(agreement).toBeVisible();
  await expect(agreement).not.toBeChecked();
  // Wait for the Livewire response: remaining on the step immediately after click is insufficient.
  const response = page.waitForResponse(res => res.request().method() === 'POST' && livewireUpdateURL.test(res.url()));
  await page.getByRole('button', { name: 'Selanjutnya', exact: true }).click();
  expect((await response).ok()).toBeTruthy();
  await expect(agreement).toBeVisible();
  await expect(page.getByRole('button', { name: 'Daftar Sekarang', exact: true })).toBeHidden();
  expect(inspectRegistration(data.email)).toEqual({ users: 0, profiles: 0, vendors: 0 });
  expect(inspectRegistration(data.ownerEmail)).toEqual({ users: 0, profiles: 0, vendors: 0 });

  await agreement.click();
  await page.getByRole('button', { name: 'Selanjutnya', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Daftar Sekarang', exact: true })).toBeVisible();
  expect(inspectRegistration(data.email).vendors).toBe(0);
});
