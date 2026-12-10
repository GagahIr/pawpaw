<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ReservationTest extends DuskTestCase
{
    private function openReservation(Browser $browser, array $data, string $category): void
    {
        $this->loginClient($browser, $data);
        $browser->visitReady('/clinic/booking/'.$data['slug'])->press($category)->waitFor('[role="radio"]');
        $selector = '[role="radio"][wire\\:click="selectItem('.$data[$category === 'Grooming' ? 'groomingItemId' : 'hotelItemId'].')"]';
        $browser->waitFor($selector)->click($selector);
    }

    private function review(Browser $browser): void
    {
        $this->pressReady($browser, 'Tinjau reservasi')->waitFor('dialog[open]')->assertSeeIn('dialog[open]', 'Periksa reservasi');
    }

    public function test_client_reservation_tc_resv_002_grooming_review_and_persisted_pending_booking(): void
    {
        $data = $this->fixture('booking');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Grooming');
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal kunjungan', $data['tomorrow']);
            $browser->click('button[aria-label="Pilih jam 13:00"]');
            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', $data['groomingName'])->assertSeeIn('dialog[open]', '85.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['grooming']);
            $this->pressReady($browser, 'Kirim permintaan reservasi')->waitForLocation('/my-bookings')->assertSee($data['groomingName']);
            $records = $this->fixture('inspect-bookings', (string) $data['id'])['grooming'];
            $this->assertCount(1, $records);
            $this->assertSame($data['groomingItemId'], $records[0]['vendor_service_item_id']);
            $this->assertSame(780, $records[0]['time_slot']);
            $this->assertSame('pending', $records[0]['status']);
            $this->assertSame($data['tomorrow'], substr($records[0]['booking_date'], 0, 10));
        });
    }

    public function test_client_reservation_tc_resv_003_three_night_hotel_cost_and_dates(): void
    {
        $data = $this->fixture('booking');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Pet Hotel');
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal check-in', $data['tomorrow']);
            $this->selectBookingDate($browser, 'endDate', 'Tanggal check-out', $data['day4']);
            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', '3 malam')->assertSeeIn('dialog[open]', '300.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);
            $this->pressReady($browser, 'Kirim permintaan reservasi')->waitForLocation('/my-bookings')->assertSee($data['hotelName']);
            $records = $this->fixture('inspect-bookings', (string) $data['id'])['hotel'];
            $this->assertCount(1, $records);
            $this->assertSame($data['hotelItemId'], $records[0]['vendor_service_item_id']);
            $this->assertSame('pending', $records[0]['status']);
            $this->assertSame($data['tomorrow'], substr($records[0]['start_date'], 0, 10));
            $this->assertSame($data['day4'], substr($records[0]['end_date'], 0, 10));
        });
    }

    public function test_client_reservation_tc_resv_004_shortcut_edit_review_and_single_submission(): void
    {
        $data = $this->fixture('booking');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Pet Hotel');
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal check-in', $data['day2']);
            $browser->press('2 malam')->waitUsing(10, 100, fn () => $browser->value('#booking-endDate') === $data['day4'])->assertInputValue('#booking-endDate', $data['day4']);
            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', '2 malam')->assertSeeIn('dialog[open]', '200.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);
            $browser->press('Ubah data')->waitUntilMissing('dialog[open]')->press('3 malam')->waitUsing(10, 100, fn () => $browser->value('#booking-endDate') === $data['day5'])->assertInputValue('#booking-endDate', $data['day5']);
            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', '3 malam')->assertSeeIn('dialog[open]', '300.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);
            $this->pressReady($browser, 'Kirim permintaan reservasi')->waitForLocation('/my-bookings');
            $records = $this->fixture('inspect-bookings', (string) $data['id'])['hotel'];
            $this->assertCount(1, $records);
            $this->assertSame($data['day2'], substr($records[0]['start_date'], 0, 10));
            $this->assertSame($data['day5'], substr($records[0]['end_date'], 0, 10));
        });
    }

    public static function invalidCheckout(): array
    {
        return ['before-checkin' => ['day3'], 'over-thirty-nights' => ['day37']];
    }

    #[DataProvider('invalidCheckout')]
    public function test_client_reservation_tc_resv_009_tampered_checkout_is_rejected(string $dateKey): void
    {
        $data = $this->fixture('booking');
        $this->browse(function (Browser $browser) use ($data, $dateKey): void {
            $this->openReservation($browser, $data, 'Pet Hotel');
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal check-in', $data['day5']);
            $this->livewireSetLocal($browser, 'client.booking.booking', 'endDate', $data[$dateKey]);
            $this->assertSame(200, $this->callLivewire($browser, 'client.booking.booking', 'confirmReservation')['status']);
            $error = '[data-booking-date-picker][data-model="endDate"] + [data-flux-error]:not(.hidden)';
            $browser->waitFor($error)->assertMissing('dialog[open]')->assertPathIs('/clinic/booking/'.$data['slug']);
            $this->assertNotEmpty(trim($browser->text($error)));
            if ($dateKey === 'day37') {
                $browser->assertSee('Lama menginap maksimal 30 malam.');
            }
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);
        });
    }
}
