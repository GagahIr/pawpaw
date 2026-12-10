<?php

namespace Tests\Browser\Client;

use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class BookingConcurrencyTest extends DuskTestCase
{
    public static function appointmentCategories(): array
    {
        return ['clinic' => ['Clinic'], 'grooming' => ['Grooming']];
    }

    #[DataProvider('appointmentCategories')]
    public function test_client_reservation_tc_resv_012_independent_browsers_compete_for_last_slot(string $category): void
    {
        $this->race($category, '012');
    }

    public function test_client_reservation_tc_resv_013_overlapping_hotel_requests_compete_for_last_capacity(): void
    {
        $this->race('Pet Hotel', '013');
    }

    private function prepare(Browser $browser, array $data, string $category, int $index): void
    {
        $this->loginClient($browser, $index === 0 ? $data : $data['second']);
        $browser->visitReady('/clinic/booking/'.$data['slug'])->press($category === 'Clinic' ? 'Klinik / Medis' : $category)->waitFor('[role="radio"]')->click('[role="radio"][wire\\:click="selectItem('.$data['items'][$category]['id'].')"]');
        if ($category === 'Pet Hotel') {
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal check-in', $data[$index === 0 ? 'day10' : 'day11']);
            $this->selectBookingDate($browser, 'endDate', 'Tanggal check-out', $data[$index === 0 ? 'day12' : 'day13']);
        } else {
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal kunjungan', $data['day5']);
            $browser->click('button[aria-label="Pilih jam 11:00"]');
        }
        $this->pressReady($browser, 'Tinjau reservasi')->waitFor('dialog[open]')->assertSeeIn('dialog[open]', 'Periksa reservasi');
    }

    private function installBarrier(Browser $browser, string $tag): void
    {
        $browser->driver->executeScript(<<<'JS'
const original = window.fetch;
window.__pawpawReserveReady = false;
window.fetch = async (url, init = {}) => {
 let payload; try { payload=JSON.parse(init.body||'{}'); } catch { return original(url,init); }
 if (!payload.components?.some(c=>c.calls?.some(call=>call.method==='reserve'))) return original(url,init);
 window.__pawpawReserveReady = true;
 await new Promise(resolve => {window.__pawpawReleaseReserve=resolve;});
 const headers = new Headers(init.headers); headers.set('x-pawpaw-race', arguments[0]);
 return original(url,{...init,headers});
};
JS, [$tag]);
    }

    private function race(string $category, string $tc): void
    {
        $data = $this->fixture('race');
        $token = 'tc-resv-'.$tc.'-'.Str::uuid();
        $itemId = $data['items'][$category]['id'];
        $this->browse(function (Browser $first, Browser $second) use ($data, $category, $token, $itemId): void {
            $this->prepare($first, $data, $category, 0);
            $this->prepare($second, $data, $category, 1);
            foreach ([$first, $second] as $index => $browser) {
                $this->installBarrier($browser, $token.($index === 0 ? '-a' : '-b'));
                $this->pressReady($browser, 'Kirim permintaan reservasi')->waitUntil('window.__pawpawReserveReady === true');
            }
            $releaseAt = (int) (microtime(true) * 1000) + 1000;
            foreach ([$first, $second] as $browser) {
                $browser->driver->executeScript('setTimeout(()=>window.__pawpawReleaseReserve(),Math.max(0,arguments[0]-Date.now()));', [$releaseAt]);
            }
            $inspection = null;
            $first->waitUsing(20, 100, function () use ($itemId, $token, &$inspection): bool {
                $inspection = $this->fixture('inspect-race', (string) $itemId, $token);

                return count(array_filter($inspection['requests'], fn ($event) => $event['event'] === 'end')) === 2;
            });
            $events = collect($inspection['requests']);
            $startA = $events->first(fn ($event) => $event['id'] === $token.'-a' && $event['event'] === 'start');
            $startB = $events->first(fn ($event) => $event['id'] === $token.'-b' && $event['event'] === 'start');
            $endA = $events->first(fn ($event) => $event['id'] === $token.'-a' && $event['event'] === 'end');
            $endB = $events->first(fn ($event) => $event['id'] === $token.'-b' && $event['event'] === 'end');
            $this->assertNotSame($startA['pid'], $startB['pid']);
            $this->assertLessThan(min($endA['time'], $endB['time']), max($startA['time'], $startB['time']), 'The real server requests must overlap.');
            $this->assertCount(2, $events->where('event', 'locked'));
            $first->waitUsing(30, 100, fn (): bool => parse_url($first->driver->getCurrentURL(), PHP_URL_PATH) === '/my-bookings'
                || parse_url($second->driver->getCurrentURL(), PHP_URL_PATH) === '/my-bookings');
            $winner = parse_url($first->driver->getCurrentURL(), PHP_URL_PATH) === '/my-bookings' ? 0 : 1;
            $browsers = [$first, $second];
            $browsers[$winner]->assertPathIs('/my-bookings');
            $browsers[1 - $winner]->waitForText($category === 'Pet Hotel' ? 'Kapasitas pet hotel penuh pada rentang tanggal tersebut.' : 'Slot sudah penuh.')->assertPathIs('/clinic/booking/'.$data['slug']);
            $rows = $inspection['records'][$category === 'Pet Hotel' ? 'hotel' : ($category === 'Clinic' ? 'clinic' : 'grooming')];
            $this->assertCount(1, $rows);
            $this->assertSame($itemId, $rows[0]['vendor_service_item_id']);
            $this->assertSame('pending', $rows[0]['status']);
            $this->assertSame($winner === 0 ? $data['userClientId'] : $data['second']['userClientId'], $rows[0]['user_client_id']);
            if ($category === 'Pet Hotel') {
                $this->assertSame($data[$winner === 0 ? 'day10' : 'day11'], substr($rows[0]['start_date'], 0, 10));
                $this->assertSame($data[$winner === 0 ? 'day12' : 'day13'], substr($rows[0]['end_date'], 0, 10));
            } else {
                $this->assertSame($data['day5'], substr($rows[0]['booking_date'], 0, 10));
                $this->assertSame(660, $rows[0]['time_slot']);
            }
        });
    }
}
