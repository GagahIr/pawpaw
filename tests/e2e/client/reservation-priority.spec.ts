import { test, expect, type Page } from '@playwright/test';
import { login, selectBookingDate } from '../support/client';
import { bookingFixture, inspectBookings, type BookingFixture } from '../support/priority';

async function openReservation(page: Page, data: BookingFixture, category: 'Grooming' | 'Pet Hotel') {
  await login(page, data);
  await page.goto(`/clinic/booking/${data.slug}`);
  await page.getByRole('button', { name: category, exact: true }).click();
  await page.getByRole('radio', { name: new RegExp(category === 'Grooming' ? data.groomingName : data.hotelName) }).click();
}

async function review(page: Page) {
  await page.getByRole('button', { name: 'Tinjau reservasi', exact: true }).click();
  const modal = page.getByRole('dialog').filter({ has: page.getByRole('heading', { name: 'Periksa reservasi', exact: true }) });
  await expect(modal).toBeVisible();
  return modal;
}

test('Client TC_RESV_002 — grooming ditinjau lalu tersimpan pending', async ({ page }) => {
  const data = bookingFixture();
  await openReservation(page, data, 'Grooming');
  await selectBookingDate(page, 'bookingDate', 'Tanggal kunjungan', data.tomorrow);
  await page.getByRole('button', { name: 'Pilih jam 13:00', exact: true }).click();
  const modal = await review(page);
  await expect(modal).toContainText(data.groomingName);
  await expect(modal).toContainText('85.000');
  expect(inspectBookings(data.id).grooming).toHaveLength(0);
  await modal.getByRole('button', { name: 'Kirim permintaan reservasi', exact: true }).click();
  await expect(page).toHaveURL(/\/my-bookings$/);
  const records = inspectBookings(data.id).grooming;
  expect(records).toHaveLength(1);
  expect(records[0]).toMatchObject({ vendor_service_item_id: data.groomingItemId, time_slot: 780, status: 'pending' });
  expect(records[0].booking_date?.slice(0, 10)).toBe(data.tomorrow);
  await expect(page.getByText(data.groomingName, { exact: true })).toBeVisible();
});

test('Client TC_RESV_003 — hotel tiga malam menghitung total dan menyimpan rentang tanggal', async ({ page }) => {
  const data = bookingFixture();
  await openReservation(page, data, 'Pet Hotel');
  await selectBookingDate(page, 'bookingDate', 'Tanggal check-in', data.tomorrow);
  await selectBookingDate(page, 'endDate', 'Tanggal check-out', data.day4);
  const modal = await review(page);
  await expect(modal).toContainText('3 malam');
  await expect(modal).toContainText('300.000');
  expect(inspectBookings(data.id).hotel).toHaveLength(0);
  await modal.getByRole('button', { name: 'Kirim permintaan reservasi', exact: true }).click();
  await expect(page).toHaveURL(/\/my-bookings$/);
  const records = inspectBookings(data.id).hotel;
  expect(records).toHaveLength(1);
  expect(records[0]).toMatchObject({ vendor_service_item_id: data.hotelItemId, status: 'pending' });
  expect(records[0].start_date?.slice(0, 10)).toBe(data.tomorrow);
  expect(records[0].end_date?.slice(0, 10)).toBe(data.day4);
  await expect(page.getByText(data.hotelName, { exact: true })).toBeVisible();
});

test('Client TC_RESV_004 — ubah data dua menjadi tiga malam sebelum satu kali submit', async ({ page }) => {
  const data = bookingFixture();
  await openReservation(page, data, 'Pet Hotel');
  await selectBookingDate(page, 'bookingDate', 'Tanggal check-in', data.day2);
  await page.getByRole('button', { name: /2 malam Rehat sejenak/ }).click();
  await expect(page.locator('#booking-endDate')).toHaveValue(data.day4);
  let modal = await review(page);
  await expect(modal).toContainText('2 malam');
  await expect(modal).toContainText('200.000');
  expect(inspectBookings(data.id).hotel).toHaveLength(0);
  await modal.getByRole('button', { name: 'Ubah data', exact: true }).click();
  await expect(modal).toBeHidden();
  await page.getByRole('button', { name: /3 malam Lebih santai/ }).click();
  await expect(page.locator('#booking-endDate')).toHaveValue(data.day5);
  modal = await review(page);
  await expect(modal).toContainText('3 malam');
  await expect(modal).toContainText('300.000');
  expect(inspectBookings(data.id).hotel).toHaveLength(0);
  await modal.getByRole('button', { name: 'Kirim permintaan reservasi', exact: true }).click();
  await expect(page).toHaveURL(/\/my-bookings$/);
  const records = inspectBookings(data.id).hotel;
  expect(records).toHaveLength(1);
  expect(records[0].start_date?.slice(0, 10)).toBe(data.day2);
  expect(records[0].end_date?.slice(0, 10)).toBe(data.day5);
});
