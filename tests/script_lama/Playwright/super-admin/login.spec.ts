import { test, expect } from '@playwright/test';
import { adminFixture, callAdmin, loginAdmin, roleAccount } from '../support/super-admin';
import { login as clientLogin } from '../support/client';

test.beforeEach(async ({ context }) => { await context.route('https://fluxui.dev/img/demo/user.png', route => route.abort()); });

test('Super Admin Login TC_LOG_001 - login valid dan sesi baru dipulihkan hanya dari cookie remember', async ({ page, context, browser }) => {
  const data = adminFixture();
  await loginAdmin(page, data.admin, true);
  const remember = (await context.cookies()).filter(cookie => cookie.name.startsWith('remember_web_'));
  expect(remember).toHaveLength(1);
  expect(remember[0].expires).toBeGreaterThan(Date.now() / 1000);
  const restored = await browser.newContext({ baseURL: 'http://localhost:8765', storageState: { cookies: remember, origins: [] } });
  try {
    await restored.route('https://fluxui.dev/img/demo/user.png', route => route.abort());
    const fresh = await restored.newPage();
    await fresh.goto('/super-admin/dashboard');
    await expect(fresh).toHaveURL(/\/super-admin\/dashboard$/);
    await expect(fresh.getByText('Total pendapatan', { exact: true })).toBeVisible();
  } finally { await restored.close(); }
});

test('Super Admin Login TC_LOG_002 - logout dari menu, CSRF berubah dan akses ulang ditolak', async ({ page }) => {
  const data = adminFixture();
  await loginAdmin(page, data.admin);
  const csrf = await page.locator('form[action$="/super-admin/logout"] input[name="_token"]').inputValue();
  await expect(page.getByRole('button', { name: 'Account menu', exact: true })).toHaveAttribute('aria-haspopup', /^(menu|true)$/);
  await page.getByRole('button', { name: 'Account menu', exact: true }).click();
  await page.getByRole('menuitem', { name: 'Logout', exact: true }).click();
  await expect(page).toHaveURL(/\/super-admin\/login$/);
  const newCsrf = await page.locator('script[data-csrf]').getAttribute('data-csrf');
  expect(newCsrf).not.toBeNull();
  expect(newCsrf).not.toBe(csrf);
  await page.goto('/super-admin/dashboard');
  await expect(page).toHaveURL(/\/super-admin\/login$/);
});

for (const variant of ['empty', 'email-format']) {
  test(`Super Admin Login TC_LOG_003 - ${variant} menampilkan validasi server`, async ({ page }) => {
    adminFixture();
    await page.goto('/super-admin/login');
    if (variant === 'email-format') {
      await page.getByRole('textbox', { name: 'Email', exact: true }).fill('invalid-email');
      await page.getByRole('textbox', { name: 'Password', exact: true }).fill('SuperPass123');
    }
    await callAdmin(page, 'super_admin.auth.login', 'login');
    await expect(page.locator('[data-flux-error]').filter({ hasText: /\S/ }).first()).toBeVisible();
    await expect(page).toHaveURL(/\/super-admin\/login$/);
    await page.goto('/super-admin/dashboard');
    await expect(page).toHaveURL(/\/super-admin\/login$/);
  });
}

test('Super Admin Login TC_LOG_004 - lima pesan gagal, banner, percobaan keenam ditolak dan pulih setelah TTL nyata', async ({ page }) => {
  const data = adminFixture();
  await page.goto('/super-admin/login');
  await page.getByRole('textbox', { name: 'Email', exact: true }).fill(data.admin.email);
  await page.getByRole('textbox', { name: 'Password', exact: true }).fill('WrongPassword123');
  for (let attempt = 1; attempt <= 5; attempt++) {
    await callAdmin(page, 'super_admin.auth.login', 'login');
    if (attempt < 5) await expect(page.locator('[data-flux-error]').filter({ hasText: data.authFailed }).first()).toBeVisible();
    else await expect.soft(page.locator('[data-flux-error]').filter({ hasText: data.authFailed }).first(), 'Spreadsheet requires auth.failed on attempt five').toBeVisible();
  }
  await expect(page.getByText(/Terlalu banyak percobaan login\./).first()).toBeVisible();
  await expect(page.getByRole('button', { name: 'Masuk', exact: true })).toBeDisabled();
  await page.getByRole('textbox', { name: 'Password', exact: true }).fill(data.admin.password);
  await callAdmin(page, 'super_admin.auth.login', 'login');
  await expect(page).toHaveURL(/\/super-admin\/login$/);
  await expect(page.getByRole('button', { name: 'Masuk', exact: true })).toBeEnabled({ timeout: 65_000 });
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await expect(page).toHaveURL(/\/super-admin\/dashboard$/);
});

for (const role of ['client', 'owner', 'front_office', 'deleted-admin']) {
  test(`Super Admin Login TC_LOG_005 - akun ${role} ditolak tanpa sesi admin`, async ({ page }) => {
    adminFixture();
    const account = roleAccount(role);
    await page.goto('/super-admin/login');
    await page.getByRole('textbox', { name: 'Email', exact: true }).fill(account.email);
    await page.getByRole('textbox', { name: 'Password', exact: true }).fill(account.password);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page.getByText('Anda tidak memiliki akses Super Admin.', { exact: true })).toBeVisible();
    await page.goto('/super-admin/dashboard');
    await expect(page).toHaveURL(/\/super-admin\/login$/);
  });
}

for (const path of ['dashboard', 'manage-users', 'manage-transactions', 'manage-vendors', 'verification-vendors']) {
  test(`Super Admin Login TC_LOG_006 - Guest ${path} diarahkan ke login`, async ({ page }) => {
    await page.goto(`/super-admin/${path}`);
    await expect(page).toHaveURL(/\/super-admin\/login$/);
  });
}

test('Super Admin Login TC_LOG_006 - sesi Client tidak memberikan akses guard web', async ({ page }) => {
  const data = adminFixture();
  await clientLogin(page, data.client);
  await page.goto('/super-admin/dashboard');
  await expect(page).toHaveURL(/\/super-admin\/login$/);
});
