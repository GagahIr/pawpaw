import { test, expect, type Page } from '@playwright/test';
import { login, selectBookingDate } from '../support/client';
import { raceFixture, submitTogether, type RaceFixture } from '../support/concurrency';

async function prepare(page: Page, data: RaceFixture, category: 'Clinic' | 'Grooming' | 'Pet Hotel', index: number) {
  await login(page, index === 0 ? data : data.second);
  await page.goto(`/clinic/booking/${data.slug}`);
  await page.getByRole('button', { name: category === 'Clinic' ? 'Klinik / Medis' : category, exact: true }).click();
  await page.getByRole('radio', { name: new RegExp(data.items[category].name) }).click();
  if (category === 'Pet Hotel') {
    await selectBookingDate(page, 'bookingDate', 'Tanggal check-in', index === 0 ? data.day10 : data.day11);
    await selectBookingDate(page, 'endDate', 'Tanggal check-out', index === 0 ? data.day12 : data.day13);
  } else {
    await selectBookingDate(page, 'bookingDate', 'Tanggal kunjungan', data.day5);
    await page.getByRole('button', { name: 'Pilih jam 11:00', exact: true }).click();
  }
  await page.getByRole('button', { name: 'Tinjau reservasi', exact: true }).click();
  await expect(page.getByRole('dialog').filter({ hasText: 'Periksa reservasi' })).toBeVisible();
}

for (const category of ['Clinic', 'Grooming', 'Pet Hotel'] as const) {
  const tc = category === 'Pet Hotel' ? '013' : '012';
  test(`Client TC_RESV_${tc} — dua sesi browser berebut kapasitas terakhir ${category} di PostgreSQL`, async ({ browser, baseURL }) => {
    const data = raceFixture();
    const contextA = await browser.newContext({ baseURL });
    const contextB = await browser.newContext({ baseURL });
    try {
      const pages: [Page, Page] = [await contextA.newPage(), await contextB.newPage()];
      // Independent login contexts; fixtures are committed before either request starts.
      await prepare(pages[0], data, category, 0);
      await prepare(pages[1], data, category, 1);
      const result = await submitTogether(pages, data.items[category].id, tc);
      await expect.poll(() => pages.filter(page => new URL(page.url()).pathname === '/my-bookings').length).toBe(1);
      const winner = pages.findIndex(page => new URL(page.url()).pathname === '/my-bookings');
      const loser = pages[1 - winner];
      await expect(loser.getByText(category === 'Pet Hotel'
        ? 'Kapasitas pet hotel penuh pada rentang tanggal tersebut.' : 'Slot sudah penuh.', { exact: true }).first()).toBeVisible();
      await expect(loser).toHaveURL(new RegExp(`/clinic/booking/${data.slug}$`));
      const rows = result.records[category === 'Pet Hotel' ? 'hotel' : category === 'Clinic' ? 'clinic' : 'grooming'];
      expect(rows).toHaveLength(1);
      expect(rows[0]).toMatchObject({ vendor_service_item_id: data.items[category].id, status: 'pending',
        user_client_id: winner === 0 ? data.userClientId : data.second.userClientId });
      if (category === 'Pet Hotel') {
        expect(rows[0].start_date?.slice(0, 10)).toBe(winner === 0 ? data.day10 : data.day11);
        expect(rows[0].end_date?.slice(0, 10)).toBe(winner === 0 ? data.day12 : data.day13);
      } else {
        expect(rows[0].booking_date?.slice(0, 10)).toBe(data.day5);
        expect(rows[0].time_slot).toBe(660);
      }
    } finally {
      await Promise.all([contextA.close(), contextB.close()]);
    }
  });
}
