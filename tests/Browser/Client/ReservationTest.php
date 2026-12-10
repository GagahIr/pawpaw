<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ReservationTest extends DuskTestCase
{
    /** @param array<string, mixed> $data */
    private function openReservation(Browser $browser, array $data, string $category, bool $login = true): void
    {
        if ($login) {
            $this->loginClient($browser, $data);
        }

        $buttonLabel = $category === 'Clinic' ? 'Klinik / Medis' : $category;
        $itemKey = match ($category) {
            'Clinic' => 'clinicItemId',
            'Grooming' => 'groomingItemId',
            default => 'hotelItemId',
        };

        $browser->visitReady('/clinic/booking/'.$data['slug']);
        if ($this->livewireGet($browser, 'client.booking.booking', 'vendorServiceId') === '') {
            $browser->press($buttonLabel);
        } else {
            // Ensure intended category is selected when multiple categories exist
            $buttons = $browser->elements('.booking-categories button');
            if (count($buttons) > 1) {
                $browser->press($buttonLabel);
            }
        }

        $selector = '[role="radio"][wire\\:click="selectItem('.$data[$itemKey].')"]';
        $browser->waitFor($selector)->click($selector);
    }

    private function review(Browser $browser): void
    {
        $this->pressReady($browser, 'Tinjau reservasi')
            ->waitFor('dialog[open]')
            ->assertSeeIn('dialog[open]', 'Periksa reservasi');
    }

    public function test_client_reservation_tc_resv_001_clinic_appointment_review_and_persisted_pending_booking(): void
    {
        $data = $this->fixture('booking');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Clinic');
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal kunjungan', $data['tomorrow']);
            $browser->waitFor('button[aria-label="Pilih jam 10:00"]')
                ->click('button[aria-label="Pilih jam 10:00"]');

            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', $data['clinicName'])
                ->assertSeeIn('dialog[open]', '150.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['clinic']);

            $this->pressReady($browser, 'Kirim permintaan reservasi')
                ->waitForLocation('/my-bookings')
                ->waitForText($data['clinicName'])
                ->assertSee('Menunggu konfirmasi');

            $records = $this->fixture('inspect-bookings', (string) $data['id'])['clinic'];
            $this->assertCount(1, $records);
            $this->assertSame($data['clinicItemId'], $records[0]['vendor_service_item_id']);
            $this->assertSame(600, $records[0]['time_slot']);
            $this->assertSame('pending', $records[0]['status']);
            $this->assertSame($data['tomorrow'], substr($records[0]['booking_date'], 0, 10));
        });
    }

    public function test_client_reservation_tc_resv_002_grooming_review_and_persisted_pending_booking(): void
    {
        $data = $this->fixture('booking');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Grooming');
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal kunjungan', $data['tomorrow']);
            $browser->click('button[aria-label="Pilih jam 13:00"]');
            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', $data['groomingName'])
                ->assertSeeIn('dialog[open]', '85.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['grooming']);

            $this->pressReady($browser, 'Kirim permintaan reservasi')
                ->waitForLocation('/my-bookings')
                ->assertSee($data['groomingName']);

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
            $browser->assertSeeIn('dialog[open]', '3 malam')
                ->assertSeeIn('dialog[open]', '300.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);

            $this->pressReady($browser, 'Kirim permintaan reservasi')
                ->waitForLocation('/my-bookings')
                ->assertSee($data['hotelName']);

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
            $browser->press('2 malam')
                ->waitUsing(10, 100, fn () => $browser->value('#booking-endDate') === $data['day4'])
                ->assertInputValue('#booking-endDate', $data['day4']);
            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', '2 malam')
                ->assertSeeIn('dialog[open]', '200.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);

            $browser->press('Ubah data')
                ->waitUntilMissing('dialog[open]')
                ->press('3 malam')
                ->waitUsing(10, 100, fn () => $browser->value('#booking-endDate') === $data['day5'])
                ->assertInputValue('#booking-endDate', $data['day5']);
            $this->review($browser);
            $browser->assertSeeIn('dialog[open]', '3 malam')
                ->assertSeeIn('dialog[open]', '300.000');
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);

            $this->pressReady($browser, 'Kirim permintaan reservasi')
                ->waitForLocation('/my-bookings');

            $records = $this->fixture('inspect-bookings', (string) $data['id'])['hotel'];
            $this->assertCount(1, $records);
            $this->assertSame($data['day2'], substr($records[0]['start_date'], 0, 10));
            $this->assertSame($data['day5'], substr($records[0]['end_date'], 0, 10));
        });
    }

    public function test_client_reservation_tc_resv_005_next_available_button_switches_from_closed_day_to_open_slots(): void
    {
        $data = $this->fixture('booking-closed-today');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Clinic');
            $browser->waitForText('Vendor tutup pada tanggal ini.')
                ->waitFor('button[wire\\:click="useNextAvailable"]')
                ->click('button[wire\\:click="useNextAvailable"]')
                ->waitUsing(10, 100, fn (): bool => $this->livewireGet($browser, 'client.booking.booking', 'bookingDate') === $data['tomorrow'])
                ->waitFor('button[aria-label="Pilih jam 10:00"]');

            $this->assertSame($data['tomorrow'], $this->livewireGet($browser, 'client.booking.booking', 'bookingDate'));
        });
    }

    public function test_client_reservation_tc_resv_006_disables_review_until_required_steps_completed(): void
    {
        $data = $this->fixture('booking');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/clinic/booking/'.$data['slug'])
                ->waitForText('Pilih kategori layanan untuk memulai');

            $this->assertTrue((bool) $browser->driver->executeScript('return document.querySelector(".booking-summary button[type=submit]")?.disabled === true;'));

            // Direct submit while empty must be rejected by server validation
            $this->callLivewire($browser, 'client.booking.booking', 'confirmReservation');
            $browser->assertMissing('dialog[open]');

            // Step 1 chosen, step 2 missing
            $browser->press('Klinik / Medis')
                ->waitForText('Pilih jenis perawatan');
            $this->assertTrue((bool) $browser->driver->executeScript('return document.querySelector(".booking-summary button[type=submit]")?.disabled === true;'));

            // Step 2 chosen, time slot missing
            $clinicItem = '[role="radio"][wire\\:click="selectItem('.$data['clinicItemId'].')"]';
            $browser->waitFor($clinicItem)->click($clinicItem)
                ->waitForText('Pilih jam kunjungan untuk melanjutkan');
            $this->assertTrue((bool) $browser->driver->executeScript('return document.querySelector(".booking-summary button[type=submit]")?.disabled === true;'));

            // Pet Hotel without check-out date
            $browser->press('Pet Hotel');
            $hotelItem = '[role="radio"][wire\\:click="selectItem('.$data['hotelItemId'].')"]';
            $browser->waitFor($hotelItem)->click($hotelItem)
                ->waitForText('Pilih tanggal check-out untuk melanjutkan');
            $this->assertTrue((bool) $browser->driver->executeScript('return document.querySelector(".booking-summary button[type=submit]")?.disabled === true;'));

            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['clinic']);
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);
        });
    }

    public function test_client_reservation_tc_resv_007_closed_day_is_disabled_and_server_rejects_forced_submit(): void
    {
        $data = $this->fixture('booking-closed-today');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Clinic');
            $browser->waitForText('Vendor tutup pada tanggal ini.');

            $closedStripDisabled = (bool) $browser->driver->executeScript(
                'return [...document.querySelectorAll("button[disabled]")].some(el => el.textContent.includes("Tutup"));'
            );
            $this->assertTrue($closedStripDisabled, 'Closed day button in date strip must be disabled and labelled Tutup.');

            $this->livewireSetLocal($browser, 'client.booking.booking', 'timeSlot', '600');
            $this->assertSame(200, $this->callLivewire($browser, 'client.booking.booking', 'reserve')['status']);
            $browser->waitForText('Jam yang dipilih sudah tidak tersedia. Silakan pilih jam lain.')
                ->assertPathIs('/clinic/booking/'.$data['slug']);

            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['clinic']);
        });
    }

    /** @return array<string, array{string, string}> */
    public static function outOfRangeBookingDates(): array
    {
        return [
            'clinic yesterday' => ['Clinic', 'yesterday'],
            'clinic over 30 days' => ['Clinic', 'day31'],
            'pet hotel over 90 days' => ['Pet Hotel', 'day91'],
        ];
    }

    #[DataProvider('outOfRangeBookingDates')]
    public function test_client_reservation_tc_resv_008_out_of_range_booking_dates_are_rejected(string $category, string $dateKey): void
    {
        $data = $this->fixture('booking');

        $this->browse(function (Browser $browser) use ($data, $category, $dateKey): void {
            $this->openReservation($browser, $data, $category);
            $this->livewireSetLocal($browser, 'client.booking.booking', 'bookingDate', $data[$dateKey]);
            if ($category === 'Pet Hotel') {
                $this->livewireSetLocal($browser, 'client.booking.booking', 'endDate', $data[$dateKey]);
            } else {
                $this->livewireSetLocal($browser, 'client.booking.booking', 'timeSlot', '600');
            }

            $this->assertSame(200, $this->callLivewire($browser, 'client.booking.booking', 'confirmReservation')['status']);
            $browser->assertMissing('dialog[open]')
                ->assertPathIs('/clinic/booking/'.$data['slug']);

            $bucket = $category === 'Pet Hotel' ? 'hotel' : 'clinic';
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])[$bucket]);
        });
    }

    /** @return array<string, array{string}> */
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
            $browser->waitFor($error)
                ->assertMissing('dialog[open]')
                ->assertPathIs('/clinic/booking/'.$data['slug']);
            $this->assertNotEmpty(trim($browser->text($error)));
            if ($dateKey === 'day37') {
                $browser->assertSee('Lama menginap maksimal 30 malam.');
            }
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);
        });
    }

    public function test_client_reservation_tc_resv_010_past_slot_is_marked_lewat_and_tampered_slots_rejected(): void
    {
        $data = $this->fixture('booking-past-slot');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->openReservation($browser, $data, 'Clinic');
            $browser->waitFor('button[aria-label="Pilih jam 00:00, sudah lewat"]')
                ->assertAttribute('button[aria-label="Pilih jam 00:00, sudah lewat"]', 'disabled', 'true')
                ->assertSeeIn('button[aria-label="Pilih jam 00:00, sudah lewat"]', 'Lewat');

            // Past slot today (00:00 -> 0 minutes) rejected by server
            $this->livewireSetLocal($browser, 'client.booking.booking', 'timeSlot', '0');
            $this->assertSame(200, $this->callLivewire($browser, 'client.booking.booking', 'reserve')['status']);
            $browser->waitForText('Jam yang dipilih sudah tidak tersedia. Silakan pilih jam lain.')
                ->assertPathIs('/clinic/booking/'.$data['slug']);

            // Slot outside operating hours (23:55 -> 1435 minutes) rejected by server
            $this->livewireSetLocal($browser, 'client.booking.booking', 'timeSlot', '1435');
            $this->assertSame(200, $this->callLivewire($browser, 'client.booking.booking', 'reserve')['status']);
            $browser->waitForText('Jam yang dipilih sudah tidak tersedia. Silakan pilih jam lain.')
                ->assertPathIs('/clinic/booking/'.$data['slug']);

            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['clinic']);
        });
    }

    public function test_client_reservation_tc_resv_011_full_capacity_clinic_and_hotel_are_rejected(): void
    {
        $data = $this->fixture('booking-full');

        $this->browse(function (Browser $browser) use ($data): void {
            // Case A: Clinic full capacity on H+2 at 10:00 (600 minutes)
            $this->openReservation($browser, $data, 'Clinic');
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal kunjungan', $data['day2']);
            $browser->waitFor('button[aria-label="Pilih jam 10:00"]')
                ->click('button[aria-label="Pilih jam 10:00"]');
            $this->review($browser);
            $this->pressReady($browser, 'Kirim permintaan reservasi')
                ->waitForText('Slot sudah penuh.')
                ->assertPathIs('/clinic/booking/'.$data['slug']);

            // Case B: Pet Hotel overlapping H+3..H+4 against existing H+2..H+5
            $this->openReservation($browser, $data, 'Pet Hotel', login: false);
            $this->selectBookingDate($browser, 'bookingDate', 'Tanggal check-in', $data['day3']);
            $this->selectBookingDate($browser, 'endDate', 'Tanggal check-out', $data['day4']);
            $this->review($browser);
            $this->pressReady($browser, 'Kirim permintaan reservasi')
                ->waitForText('Kapasitas pet hotel penuh pada rentang tanggal tersebut.')
                ->assertPathIs('/clinic/booking/'.$data['slug']);

            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['clinic']);
            $this->assertCount(0, $this->fixture('inspect-bookings', (string) $data['id'])['hotel']);
        });
    }

    public function test_client_reservation_tc_resv_014_guest_and_suspended_client_are_blocked(): void
    {
        $data = $this->fixture('booking-access');

        $this->browse(function (Browser $browser) use ($data): void {
            // Case A: Guest redirected to /client-login
            $browser->visitReady('/clinic/booking/'.$data['activeSlug'])
                ->waitForLocation('/client-login')
                ->assertPathIs('/client-login');

            // Case B: Suspended client redirected to /client-blocked-account
            $this->loginClient($browser, $data['suspended'], '/client-blocked-account');
            $browser->visitReady('/clinic/booking/'.$data['activeSlug'])
                ->waitForLocation('/client-blocked-account')
                ->waitForText('Akun Anda Telah Diblokir')
                ->assertPathIs('/client-blocked-account');
        });
    }

    public function test_client_reservation_tc_resv_015_invalid_pending_or_inactive_clinic_slug_returns_404(): void
    {
        $data = $this->fixture('booking-access');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);

            foreach (['slug-tidak-ada', $data['pendingSlug'], $data['inactiveSlug']] as $slug) {
                $status = (int) $browser->driver->executeAsyncScript(
                    'const done = arguments[arguments.length - 1]; fetch(arguments[0], {credentials: "same-origin"}).then(r => done(r.status)).catch(() => done(0));',
                    ['/clinic/booking/'.$slug],
                );
                $this->assertSame(404, $status, 'Expected HTTP 404 for /clinic/booking/'.$slug);
            }
        });
    }
}
