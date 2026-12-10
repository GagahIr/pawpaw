import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';
import { livewireUpdateURL } from '../support/client';

type Owner = { id: number; email: string; slug: string; base: string; password: string };

function fixture<T>(mode: string, argument?: string): T {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', mode, ...(argument ? [argument] : [])], {
    cwd: projectRoot, env: { ...process.env, ...e2eEnv }, encoding: 'utf8',
  }));
}

async function login(page: Page, owner: Owner, password = owner.password) {
  await page.goto(`${owner.base}/login`);
  await page.getByRole('textbox', { name: 'Email, username, atau nomor HP', exact: true }).fill(owner.email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  const response = page.waitForResponse(result => result.request().method() === 'POST' && livewireUpdateURL.test(result.url()));
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  expect((await response).ok()).toBeTruthy();
}

test('Owner Login TC_LOG_003 - tautan email, reset, password lama ditolak dan login ulang', async ({ page }) => {
  const owner = fixture<Owner>('owner-login');
  await page.goto(`${owner.base}/login`);
  await page.getByRole('link', { name: 'Lupa password?' }).click();
  await page.getByRole('textbox', { name: 'Email', exact: true }).fill(owner.email);
  const sent = page.waitForResponse(response => response.request().method() === 'POST' && livewireUpdateURL.test(response.url()));
  await page.getByRole('button', { name: 'Kirim Tautan Reset Password' }).click();
  expect((await sent).ok()).toBeTruthy();
  await expect(page.getByText('Jika email terdaftar sebagai pemilik mitra, tautan reset password akan dikirim. Periksa email Anda.', { exact: true })).toBeVisible();
  const links = fixture<string[]>('owner-reset-link', owner.email);
  expect(links).toHaveLength(1);
  expect(links[0]).toContain(`${owner.slug}.localhost:8765/reset-password/`);
  await page.goto(links[0]);
  await page.getByLabel('Password Baru', { exact: true }).fill('NewOwnerPass123');
  await page.getByLabel('Konfirmasi Password', { exact: true }).fill('NewOwnerPass123');
  await page.getByRole('button', { name: 'Simpan Password Baru' }).click();
  await expect(page).toHaveURL(`${owner.base}/login`);
  await expect(page.getByText('Password berhasil diperbarui. Silakan masuk dengan password baru.', { exact: true })).toBeVisible();
  await login(page, owner);
  await expect(page.getByText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.', { exact: true })).toBeVisible();
  await login(page, owner, 'NewOwnerPass123');
  await expect(page).toHaveURL(`${owner.base}/admin`, { timeout: 30_000 });
  await expect(page.getByRole('button', { name: 'Account menu' })).toBeVisible();
});

test('Owner Login TC_LOG_004 - logout menu akun dan akses ulang ditolak', async ({ page }) => {
  const owner = fixture<Owner>('owner-login');
  await login(page, owner);
  await expect(page).toHaveURL(`${owner.base}/admin`, { timeout: 30_000 });
  await page.waitForLoadState('load');
  await page.getByRole('button', { name: 'Account menu' }).click();
  await page.getByRole('menuitem', { name: 'Logout', exact: true }).click();
  await expect(page).toHaveURL(`${owner.base}/login`);
  await page.goto(`${owner.base}/admin`);
  await expect(page).toHaveURL(`${owner.base}/login`);
  await expect(page.getByRole('button', { name: 'Account menu' })).toBeHidden();
});

test('Owner Login TC_LOG_005 - domain kosong dan tidak ditemukan tidak mengalihkan halaman', async ({ page }) => {
  await page.goto('/vendor-domain');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await expect(page.getByText('Nama mitra wajib diisi.', { exact: true })).toBeVisible();
  await expect(page).toHaveURL('http://localhost:8765/vendor-domain');
  await page.getByRole('textbox', { name: 'Nama Mitra', exact: true }).fill('klinik-tidak-ada-999');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await expect(page.getByText('Domain mitra tidak ditemukan', { exact: true })).toBeVisible();
  await expect(page).toHaveURL('http://localhost:8765/vendor-domain');
});

test('Owner Login TC_LOG_007 - lima kegagalan, blokir keenam, hitung mundur dan pulih', async ({ page }) => {
  test.setTimeout(140_000);
  const owner = fixture<Owner>('owner-login');
  await page.goto(`${owner.base}/login`);
  await page.getByRole('textbox', { name: 'Email, username, atau nomor HP', exact: true }).fill(owner.email);
  await page.getByLabel('Password', { exact: true }).fill('WrongPassword123');
  for (let attempt = 1; attempt <= 5; attempt++) {
    const response = page.waitForResponse(result => result.request().method() === 'POST' && livewireUpdateURL.test(result.url()));
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    expect((await response).ok()).toBeTruthy();
    await expect(page.getByText('Email, username, atau nomor HP atau password salah, atau akun tidak terdaftar.', { exact: true })).toBeVisible();
  }
  await page.getByLabel('Password', { exact: true }).fill(owner.password);
  const blocked = page.waitForResponse(result => result.request().method() === 'POST' && livewireUpdateURL.test(result.url()));
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  const blockedResponse = await blocked;
  expect(blockedResponse.ok()).toBeTruthy();
  const payload = await blockedResponse.json();
  const remaining = JSON.parse(payload.components[0].snapshot).data.retryAfter as number;
  expect(remaining).toBeGreaterThan(0);
  const expiresAt = Date.now() + (remaining + 1) * 1000;
  await expect(page).toHaveURL(`${owner.base}/login`);
  // Soft assertions retain UI failures while still exercising recovery after the real server TTL.
  await expect.soft(page.getByText(/Terlalu banyak percobaan\. Coba lagi dalam/)).toBeVisible();
  await expect.soft(page.getByRole('button', { name: 'Masuk', exact: true })).toBeDisabled();
  await expect.poll(() => Date.now(), { timeout: 70_000, intervals: [1000] }).toBeGreaterThanOrEqual(expiresAt);
  await expect(page.getByRole('button', { name: 'Masuk', exact: true })).toBeEnabled();
  const recovered = page.waitForResponse(result => result.request().method() === 'POST' && livewireUpdateURL.test(result.url()));
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  expect((await recovered).ok()).toBeTruthy();
  await expect(page).toHaveURL(`${owner.base}/admin`);
});
