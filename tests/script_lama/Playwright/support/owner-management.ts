import { execFileSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';
import { livewireUpdateURL, login as clientLogin } from './client';

export type ManagementFixture = {
  vendorId: number; slug: string; base: string;
  owner: { email: string; password: string }; frontOffice: { email: string; password: string };
  client: { email: string; password: string };
  services: Record<'Clinic' | 'Grooming' | 'Pet Hotel', { id: number; categoryId: number; itemId: number }>;
  monthStart: string; monthEnd: string; day4: string; previousStart: string; previousEnd: string;
  monday: string; sunday: string;
};

function fixture<T>(mode: string, argument?: string): T {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', mode, ...(argument ? [argument] : [])], {
    cwd: projectRoot, env: { ...process.env, ...e2eEnv }, encoding: 'utf8',
  }));
}

export function managementFixture(empty = false): ManagementFixture {
  return fixture(empty ? 'owner-management-empty' : 'owner-management');
}

export function inspectManagement(id: number): {
  hours: { day_of_week: number; open_time: string | null; close_time: string | null; is_closed: boolean }[];
  services: { id: number; status_service: boolean | number }[];
  items: { id: number; name: string; price: number; duration: number; deleted_at: string | null }[];
} { return fixture('inspect-owner-management', String(id)); }

export async function ownerLogin(page: Page, data: ManagementFixture, frontOffice = false) {
  const account = frontOffice ? data.frontOffice : data.owner;
  await page.goto(`${data.base}/login`);
  await page.getByRole('textbox', { name: 'Email, username, atau nomor HP', exact: true }).fill(account.email);
  await page.getByLabel('Password', { exact: true }).fill(account.password);
  await livewireAction(page, () => page.getByRole('button', { name: 'Masuk', exact: true }).click());
  await expect(page).toHaveURL(`${data.base}/admin`);
}

export async function livewireAction(page: Page, action: () => Promise<unknown>) {
  const response = page.waitForResponse(result => result.request().method() === 'POST' && livewireUpdateURL.test(result.url()));
  await action();
  const result = await response;
  expect(result.ok()).toBeTruthy();
  return result;
}

export async function clientBooking(page: Page, data: ManagementFixture, category?: 'Clinic' | 'Grooming') {
  await clientLogin(page, data.client);
  await page.goto(`/clinic/booking/${data.slug}`);
  if (category) {
    await page.getByRole('button', { name: category === 'Clinic' ? 'Klinik / Medis' : category, exact: true }).click();
  }
}

export async function customRange(page: Page, start: string, end: string) {
  const startInput = page.locator('#dashboard-start-date');
  if (!(await startInput.isVisible())) await page.locator('button[aria-haspopup="dialog"]').click();
  await startInput.fill(start);
  await page.locator('#dashboard-end-date').fill(end);
  await livewireAction(page, () => page.getByRole('button', { name: 'Terapkan Tanggal', exact: true }).click());
}
