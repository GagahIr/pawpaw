import { execFileSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';
import { fixture, type Fixture } from './client';

function runFixture(mode: string, argument?: string) {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', mode, ...(argument ? [argument] : [])], {
    cwd: projectRoot, env: { ...process.env, ...e2eEnv }, encoding: 'utf8',
  }));
}

export type RegistrationIdentity = {
  suffix: string; email: string; ownerEmail: string; phone: string; ownerPhone: string;
};

export type BookingFixture = Fixture & {
  slug: string; groomingName: string; hotelName: string; groomingItemId: number; hotelItemId: number;
  tomorrow: string; day2: string; day3: string; day4: string; day5: string; day37: string;
};

export type BookingRecord = {
  vendor_service_item_id: number; status: string; booking_date?: string; time_slot?: number;
  start_date?: string; end_date?: string;
};

export function registrationIdentity(): RegistrationIdentity {
  return runFixture('registration-identity');
}

export function inspectRegistration(email: string): { users: number; profiles: number; vendors: number } {
  return runFixture('inspect-registration', email);
}

export function bookingFixture(): BookingFixture {
  return fixture('booking') as BookingFixture;
}

export function inspectBookings(id: number): { grooming: BookingRecord[]; hotel: BookingRecord[] } {
  return runFixture('inspect-bookings', String(id));
}

export async function fillVendorStep(page: Page, data: RegistrationIdentity) {
  await page.goto('/vendor-register');
  await page.getByRole('textbox', { name: 'Nama Mitra', exact: true }).fill(`Klinik ${data.suffix}`);
  await page.getByRole('textbox', { name: 'Kontak Mitra', exact: true }).fill(data.phone);
  await page.getByRole('textbox', { name: 'Email Mitra', exact: true }).fill(data.email);
  await page.getByRole('textbox', { name: 'Alamat', exact: true }).fill('Jl. Ijen 12 Malang');
  await page.getByRole('button', { name: 'Selanjutnya', exact: true }).click();
  await expect(page.getByRole('textbox', { name: 'Nama Pemilik', exact: true })).toBeVisible();
}

export async function fillOwnerStep(page: Page, data: RegistrationIdentity) {
  await page.getByRole('textbox', { name: 'Nama Pemilik', exact: true }).fill('Pemilik Prioritas');
  await page.getByRole('textbox', { name: 'No. WhatsApp/Telepon', exact: true }).fill(data.ownerPhone);
  await page.getByRole('textbox', { name: 'Email', exact: true }).fill(data.ownerEmail);
  await page.getByLabel('Password', { exact: true }).fill('Passw0rd123');
  // Commit the final wire:model.blur value before triggering a subsequent action.
  await page.getByRole('textbox', { name: 'Nama Pemilik', exact: true }).focus();
}
