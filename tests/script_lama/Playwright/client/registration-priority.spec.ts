import { test, expect } from '@playwright/test';
import { inspectRegistration, registrationIdentity } from '../support/priority';

test('Client TC_REG_004 — nama tiga karakter ditolak tanpa membuat akun', async ({ page }) => {
  const data = registrationIdentity();
  await page.goto('/client-register');
  await page.locator('#client-name').fill('Ana');
  await page.locator('#client-username').fill(`client_${data.suffix}`);
  await page.locator('#client-phone').fill(data.phone);
  await page.locator('#client-email').fill(data.email);
  await page.locator('#client-password').fill('Passw0rd123');
  await page.locator('#client-password-confirmation').fill('Passw0rd123');
  await page.locator('#client-terms').click();
  await page.getByRole('button', { name: 'Daftar Sekarang', exact: true }).click();
  await expect(page.getByText('Nama lengkap minimal 4 karakter.', { exact: true }).first()).toBeVisible();
  await expect(page).toHaveURL(/\/client-register$/);
  expect(inspectRegistration(data.email)).toEqual({ users: 0, profiles: 0, vendors: 0 });
});
