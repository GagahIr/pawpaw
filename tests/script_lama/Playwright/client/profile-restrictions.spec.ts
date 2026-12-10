import { test, expect } from '@playwright/test';
import { fixture, inspectUser, login } from '../support/client';

const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jD4kAAAAASUVORK5CYII=', 'base64');

test('TC_PROF_001 — update profil dan avatar tampil di navbar tanpa reload', async ({ page }) => {
  const data = fixture('profile');
  await login(page, data);
  await page.goto('/profile');
  await page.getByRole('button', { name: 'Edit profil', exact: true }).click();
  await page.locator('#profile-name').fill('Amanda Dealova S.');
  const username = `amanda_${data.id}_baru`;
  await page.locator('#profile-username').fill(username);
  await page.locator('#profile-phone_number').fill(`0812${String(data.id).padStart(8, '0')}`);
  await page.locator('#client-avatar-input').setInputFiles({ name: 'foto.png', mimeType: 'image/png', buffer: png });
  await expect(page.getByText('Foto siap. Tekan Simpan perubahan di formulir.', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
  await expect(page.getByText('Data berhasil diperbarui.', { exact: true })).toBeVisible();
  await expect(page.locator('.profile-identity-copy h2')).toHaveText('Amanda Dealova S.');
  const headerAvatar = page.locator('.pawpaw-account-trigger .pawpaw-account-avatar-image img').first();
  await expect(headerAvatar).toBeVisible();
  await expect(headerAvatar).toHaveAttribute('src', /\/storage\/avatars\/.+\.webp$/);
  const saved = inspectUser(data.id);
  expect(saved.name).toBe('Amanda Dealova S.');
  expect(saved.username).toBe(username);
  expect(saved.avatar).toMatch(/^avatars\/.+\.webp$/);
  await page.reload();
  await expect(page.locator('.profile-identity-copy h2')).toHaveText('Amanda Dealova S.');
});

test('TC_PROF_002 — password baru berhasil dipakai login, password lama ditolak', async ({ page }) => {
  const data = fixture('profile');
  await login(page, data);
  await page.goto('/profile');
  await page.getByRole('button', { name: 'Ubah kata sandi', exact: true }).click();
  await page.locator('#profile-currentPassword').fill(data.password);
  await page.locator('#profile-newPassword').fill('PassBaru2026');
  await page.locator('#profile-newPasswordConfirmation').fill('PassBaru2026');
  await page.getByRole('button', { name: 'Simpan kata sandi', exact: true }).click();
  await expect(page.getByText('Kata sandi berhasil diperbarui.', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Keluar dari akun', exact: true }).click();
  await page.goto('/client-login');
  await page.locator('#client-login-identifier').fill(data.email);
  await page.locator('#client-login-password').fill(data.password);
  await page.getByRole('button', { name: 'Masuk Sekarang', exact: true }).click();
  await expect(page.getByText('Email/nomor telepon atau password tidak sesuai dengan akun pelanggan.', { exact: true }).first()).toBeVisible();
  await expect(page).toHaveURL(/\/client-login$/);
  await login(page, { ...data, password: 'PassBaru2026' });
});

for (const kind of ['email', 'username', 'phone', 'pdf', 'large-avatar']) {
  test(`TC_PROF_003 — validasi ${kind} mempertahankan profil lama`, async ({ page }) => {
    const data = fixture('profile');
    const original = inspectUser(data.id);
    await login(page, data);
    await page.goto('/profile');
    await page.getByRole('button', { name: 'Edit profil', exact: true }).click();
    await page.locator('#profile-name').fill('Nama jangan tersimpan');
    let error: string;
    if (kind === 'email') {
      await page.locator('#profile-email').fill(data.duplicateEmail);
      error = 'Email sudah terdaftar';
    } else if (kind === 'username') {
      await page.locator('#profile-username').fill(data.duplicateUsername);
      error = 'Username sudah digunakan';
    } else if (kind === 'phone') {
      await page.locator('#profile-phone_number').fill('08123');
      error = 'Nomor WhatsApp / telepon minimal 10 digit';
    } else {
      const buffer = kind === 'pdf' ? Buffer.from('%PDF-1.4\nTest') : Buffer.concat([png, Buffer.alloc(3 * 1024 * 1024)]);
      await page.locator('#client-avatar-input').setInputFiles({
        name: kind === 'pdf' ? 'dokumen.pdf' : 'besar.png',
        mimeType: kind === 'pdf' ? 'application/pdf' : 'image/png', buffer,
      });
      error = kind === 'pdf' ? 'File harus berupa gambar' : 'Ukuran gambar maksimal 2 MB';
      await expect(page.getByText(error, { exact: true })).toBeVisible();
    }
    await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    await expect(page.getByText(error, { exact: true })).toBeVisible();
    expect(inspectUser(data.id)).toEqual(original);
    await expect(page.locator('.profile-identity-copy h2')).toHaveText('Amanda Dealova');
  });
}

for (const mismatch of [false, true]) {
  test(`TC_PROF_004 — ${mismatch ? 'konfirmasi tidak cocok' : 'password lama salah'}`, async ({ page }) => {
    const data = fixture('profile');
    await login(page, data);
    await page.goto('/profile');
    await page.getByRole('button', { name: 'Ubah kata sandi', exact: true }).click();
    await page.locator('#profile-currentPassword').fill(mismatch ? data.password : 'Salah999');
    await page.locator('#profile-newPassword').fill('PassBaru2026');
    await page.locator('#profile-newPasswordConfirmation').fill(mismatch ? 'Berbeda999' : 'PassBaru2026');
    await page.getByRole('button', { name: 'Simpan kata sandi', exact: true }).click();
    await expect(page.getByText(mismatch ? 'Konfirmasi kata sandi tidak cocok dengan kata sandi baru.' : 'Kata sandi saat ini tidak sesuai.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Keluar dari akun', exact: true }).click();
    await login(page, data);
  });
}

for (const count of [3, 4]) {
  test(`TC_PROF_005 — banner fake booking ${count}`, async ({ page }) => {
    const data = fixture(`warning-${count}`);
    await login(page, data);
    await expect(page.getByText(`Anda memiliki ${count} pemesanan yang tidak hadir. Mencapai 5 akan menangguhkan akun Anda. (${5 - count} tersisa)`, { exact: true })).toBeVisible();
    await page.goto('/clinic');
    await expect(page).toHaveURL(/\/clinic$/);
  });
}

for (const count of [5, 6]) {
  test(`TC_PROF_006 — fake booking ${count} memblokir semua rute operasional`, async ({ page }) => {
    const data = fixture(`blocked-${count}`);
    await login(page, data, true);
    for (const path of ['/client-dashboard', '/clinic', '/clinic/booking/klinik-uji', '/my-bookings', '/history', '/profile']) {
      await page.goto(path);
      await expect(page).toHaveURL(/\/client-blocked-account$/);
      await expect(page.getByText('Akun Anda Telah Diblokir', { exact: true })).toBeVisible();
      await expect(page.getByText('Alasan Pemblokiran:', { exact: true })).toBeVisible();
      await expect(page.getByText('Hubungi tim support kami untuk mengajukan banding', { exact: true })).toBeVisible();
      await expect(page.getByText('Email:', { exact: false }).first()).toBeVisible();
    }
  });
}
