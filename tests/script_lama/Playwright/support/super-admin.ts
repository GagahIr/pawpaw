import { execFileSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';
export { livewireAction } from './owner-management';

type Account = { id: number; name: string; email: string; password: string; username: string; phone_number: string; role_id: number };
export type AdminFixture = { admin: Account; client: Account; staff: Account; vendor: { id: number; name: string };
  pending: { id: number; name: string }; suffix: string; monthStart: string; monthEnd: string; day3: string; authFailed: string };
function fixture<T>(mode: string, ...args: string[]): T {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', mode, ...args], {
    cwd: projectRoot, env: { ...process.env, ...e2eEnv }, encoding: 'utf8', windowsHide: true,
  }));
}
export function adminFixture(): AdminFixture { return fixture('super-admin'); }
export function roleAccount(role: string): Account { return fixture('super-admin-account', role); }
export function inspectAccount(email: string, password = 'Passw0rd123'): {
  id: number; name: string; deleted_at: string | null; clientRelation: boolean; staff: {vendor_id:number;position:string}[]; passwordMatches: boolean;
} | null { return fixture('inspect-super-admin-user', email, password); }
export async function loginAdmin(page: Page, account: Pick<Account, 'email' | 'password'>, remember = false) {
  await page.goto('/super-admin/login');
  await page.getByRole('textbox', { name: 'Email', exact: true }).fill(account.email);
  await page.getByRole('textbox', { name: 'Password', exact: true }).fill(account.password);
  if (remember) await page.getByRole('checkbox', { name: 'Ingat saya', exact: true }).check();
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await expect(page).toHaveURL(/\/super-admin\/dashboard$/);
}
export async function callAdmin(page: Page, component: string, method: string, params: unknown[] = [], expectedHttpError = false) {
  await page.evaluate(async ({ component, method, params, expectedHttpError }) => {
    (document.activeElement as HTMLElement | null)?.blur();
    const root = [...document.querySelectorAll('[wire\\:id]')].find(el => JSON.parse(el.getAttribute('wire:snapshot')!).memo.name === component);
    if (!root) throw new Error(`Livewire component not found: ${component}`);
    try { await (window as any).Livewire.find(root.getAttribute('wire:id')).call(method, ...params); }
    catch (error) { if (!expectedHttpError) throw error; }
  }, { component, method, params, expectedHttpError });
}
export async function customAdminRange(page: Page, start: string, end: string) {
  if (!(await page.locator('#super-admin-start-date').isVisible())) await page.locator('button[aria-haspopup="dialog"]').click();
  await expect(page.locator('button[aria-haspopup="dialog"]')).toHaveAttribute('aria-expanded', 'true');
  await page.locator('#super-admin-start-date').fill(start);
  await page.locator('#super-admin-end-date').fill(end);
  await page.getByRole('button', { name: 'Terapkan Tanggal', exact: true }).click();
}
