import { execFileSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';
export { livewireAction } from './owner-management';

export type WorkflowFixture = {
  vendorId: number; vendorName: string; slug: string; base: string; suffix: string;
  owner: { id: number; email: string; password: string }; frontOffice: { email: string; password: string };
  client: { email: string; password: string }; duplicateVendor: { name: string; email: string; contact: string };
  pendingDate: string; items: Record<'CLI' | 'HTL' | 'GRM', number[]>;
  records: Record<'CLI' | 'HTL' | 'GRM', Record<'pending' | 'confirmed' | 'completed' | 'rejected' | 'cancelled',
    { id: number; clientId: number; email: string; password: string; phone: string }>>;
};
function run<T>(mode: string, arg?: string): T {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', mode, ...(arg ? [arg] : [])], {
    cwd: projectRoot, env: { ...process.env, ...e2eEnv }, encoding: 'utf8',
  }));
}
export function workflowFixture(noStaff = false): WorkflowFixture { return run(noStaff ? 'owner-workflows-no-staff' : 'owner-workflows'); }
export function testImage(): Buffer { return Buffer.from(run<{base64: string}>('test-image').base64, 'base64'); }
export function inspectWorkflow(id: number): {
  vendor: { name: string; slug: string; email: string; address: string; contact: string; description: string; logo: string | null };
  logoExists: boolean; staff: { id: number; userId: number; name: string; email: string; position: string }[];
  records: Record<'CLI' | 'HTL' | 'GRM', { id: number; status: string; user_client_id: number }[]>;
} { return run('inspect-owner-workflows', String(id)); }
export async function loginWorkflow(page: Page, data: WorkflowFixture, frontOffice = false, expectedPath = '/admin') {
  const account = frontOffice ? data.frontOffice : data.owner;
  await page.goto(`${data.base}/login`);
  await page.getByRole('textbox', { name: 'Email, username, atau nomor HP', exact: true }).fill(account.email);
  await page.getByLabel('Password', { exact: true }).fill(account.password);
  const response = page.waitForResponse(r => r.request().method() === 'POST' && /\/update(?:\?|$)/.test(r.url()));
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  expect((await response).ok()).toBeTruthy();
  await expect(page).toHaveURL(`${data.base}${expectedPath}`);
}
export async function forceCall(page: Page, component: string, method: string, params: unknown[] = [], expectsHttpError = false) {
  return page.evaluate(async ({ component, method, params, expectsHttpError }) => {
    (document.activeElement as HTMLElement | null)?.blur();
    const root = [...document.querySelectorAll('[wire\\:id]')].find(el => JSON.parse(el.getAttribute('wire:snapshot')!).memo.name === component)!;
    try {
      await (window as any).Livewire.find(root.getAttribute('wire:id')).call(method, ...params);
    } catch (error) {
      // The caller separately asserts the exact expected 403/404 response.
      if (!expectsHttpError) throw error;
    }
  }, { component, method, params, expectsHttpError });
}
