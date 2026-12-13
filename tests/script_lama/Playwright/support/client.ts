import { execFileSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';

export const livewireUpdateURL = /\/livewire(?:-[^/]+)?\/update(?:\?.*)?$/;

export type Fixture = {
  id: number; email: string; password: string; names: Record<string, string>;
  hidden: string[]; keyword: string; vendor: string; pendingId: number;
  from: string; to: string; duplicateEmail: string; duplicateUsername: string;
};

export function fixture(scenario: string): Fixture {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', scenario], {
    cwd: projectRoot, env: { ...process.env, ...e2eEnv }, encoding: 'utf8',
  }));
}

export function inspectUser(id: number) {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', 'inspect', String(id)], {
    cwd: projectRoot, env: { ...process.env, ...e2eEnv }, encoding: 'utf8',
  }));
}

export async function login(page: Page, data: Pick<Fixture, 'email' | 'password'>, blocked = false) {
  await page.goto('/client-login');
  await page.locator('#client-login-identifier').fill(data.email);
  await page.locator('#client-login-password').fill(data.password);
  await page.getByRole('button', { name: 'Masuk Sekarang', exact: true }).click();
  await expect(page).toHaveURL(new RegExp(blocked ? '/client-blocked-account$' : '/client-dashboard$'));
}

export async function selectBookingDate(page: Page, model: string, label: string, isoDate: string) {
  const date = new Date(`${isoDate}T12:00:00`);
  await page.locator(`#booking-${model}-display`).click();
  const calendar = page.getByRole('dialog', { name: label, exact: true });
  await calendar.getByLabel('Pilih tahun', { exact: true }).selectOption(String(date.getFullYear()));
  await calendar.locator('.flatpickr-monthDropdown-months').selectOption(String(date.getMonth()));
  await calendar.locator('.flatpickr-day:not(.prevMonthDay):not(.nextMonthDay)')
    .filter({ hasText: new RegExp(`^${date.getDate()}$`) }).click();
  await expect(page.locator(`#booking-${model}`)).toHaveValue(isoDate);
  await expect(page.locator(`[data-booking-date-picker][data-model="${model}"]`)).toHaveAttribute('data-value', isoDate);
}
