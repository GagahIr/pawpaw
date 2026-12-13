import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { expect, type Page, type Route } from '@playwright/test';
import { postgresE2EEnv, projectRoot } from '../../../Support/Browser/environment.mjs';
import { livewireUpdateURL } from './client';

export type RaceUser = { id: number; email: string; password: string; userClientId: number };
export type RaceFixture = RaceUser & {
  second: RaceUser; slug: string;
  items: Record<'Clinic' | 'Grooming' | 'Pet Hotel', { id: number; name: string }>;
  day5: string; day10: string; day11: string; day12: string; day13: string;
};
type Event = { id: string; event: 'start' | 'locked' | 'end'; pid: number; time: number };
export type RaceInspection = {
  records: Record<'clinic' | 'grooming' | 'hotel', {
    user_client_id: number; vendor_service_item_id: number; status: string;
    booking_date?: string; time_slot?: number; start_date?: string; end_date?: string;
  }[]>;
  requests: Event[];
};

function runFixture(arguments_: string[]) {
  return JSON.parse(execFileSync('php', ['tests/Support/Browser/fixture.php', ...arguments_], {
    cwd: projectRoot, env: { ...process.env, ...postgresE2EEnv }, encoding: 'utf8', timeout: 30_000,
  }));
}

export function raceFixture(): RaceFixture { return runFixture(['race']); }
export function inspectRace(itemId: number, token: string): RaceInspection {
  return runFixture(['inspect-race', String(itemId), token]);
}

export async function submitTogether(pages: [Page, Page], itemId: number, tc: '012' | '013') {
  const token = `tc-resv-${tc}-${randomUUID()}`;
  let ready = 0;
  let release!: () => void;
  let bothReady!: () => void;
  const barrier = new Promise<void>(resolve => { release = resolve; });
  const prepared = new Promise<void>(resolve => { bothReady = resolve; });
  const handlers: ((route: Route) => Promise<void>)[] = [];
  for (const [index, page] of pages.entries()) {
    const handler = async (route: Route) => {
      const request = route.request();
      const payload = request.postDataJSON() as { components?: { calls?: { method: string }[] }[] } | null;
      if (!payload?.components?.some(component => component.calls?.some(call => call.method === 'reserve'))) {
        await route.continue();
        return;
      }
      if (++ready === 2) bothReady();
      await barrier;
      await route.continue({ headers: { ...request.headers(), 'x-pawpaw-race': `${token}-${index === 0 ? 'a' : 'b'}` } });
    };
    handlers.push(handler);
    await page.route(livewireUpdateURL, handler);
  }
  let clicks: Promise<unknown> | undefined;
  let timer: ReturnType<typeof setTimeout> | undefined;
  try {
    clicks = Promise.all(pages.map(page => page.getByRole('button', { name: 'Kirim permintaan reservasi', exact: true }).click()));
    // Click completion precedes the asynchronous AJAX request. Only a rejected click aborts early.
    const clickFailure = clicks.then(() => new Promise<never>(() => undefined));
    const deadline = new Promise<never>((_, reject) => {
      timer = setTimeout(() => reject(new Error('Both reserve requests must reach the start barrier')), 20_000);
    });
    await Promise.race([prepared, clickFailure, deadline]);
    clearTimeout(timer);
    release();
    await clicks;
    await expect.poll(() => inspectRace(itemId, token).requests.filter(event => event.event === 'end').length).toBe(2);
    const result = inspectRace(itemId, token);
    const startA = result.requests.find(event => event.id === `${token}-a` && event.event === 'start')!;
    const startB = result.requests.find(event => event.id === `${token}-b` && event.event === 'start')!;
    const endA = result.requests.find(event => event.id === `${token}-a` && event.event === 'end')!;
    const endB = result.requests.find(event => event.id === `${token}-b` && event.event === 'end')!;
    expect(startA).toBeDefined();
    expect(startB).toBeDefined();
    expect(startA.pid).not.toBe(startB.pid);
    expect(Math.max(startA.time, startB.time)).toBeLessThan(Math.min(endA.time, endB.time));
    expect(result.requests.filter(event => event.event === 'locked')).toHaveLength(2);
    return result;
  } finally {
    clearTimeout(timer);
    release();
    if (clicks) await clicks.catch(() => undefined);
    await Promise.all(pages.map((page, index) => page.unroute(livewireUpdateURL, handlers[index])));
  }
}
