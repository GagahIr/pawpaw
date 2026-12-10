<?php

namespace Tests\Feature\Client\Reservation;

use App\Actions\Client\Booking\BookingAction;
use App\Models\Vendor;
use App\Models\VendorService;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Http\ClientTestCase;

class ReservationTest extends ClientTestCase
{
    private Vendor $vendor;

    private function reservation(string $category): Testable
    {
        $this->vendor = $this->createVendor();
        $this->openEveryDay($this->vendor);
        $service = $this->addService($this->vendor, $category, [[
            'name' => match ($category) {
                'Clinic' => 'Konsultasi & Vaksin',
                'Grooming' => 'Grooming Prioritas',
                default => 'Hotel Prioritas',
            },
            'price' => match ($category) {
                'Clinic' => 150000,
                'Grooming' => 85000,
                default => 100000,
            },
            'duration' => match ($category) {
                'Clinic' => 30,
                'Grooming' => 60,
                default => 1440,
            },
            'capacity' => 1,
        ]]);

        return $this->selectReservation($service);
    }

    private function selectReservation(VendorService $service): Testable
    {
        return Livewire::actingAs($this->client, 'client')
            ->test('client.booking.booking', ['slug' => $this->vendor->slug])
            ->call('selectService', $service->id)
            ->call('selectItem', $service->vendorServiceItems->first()->id);
    }

    public function test_client_tc_resv_001_saves_selected_clinic_appointment_as_pending(): void
    {
        $date = now()->addDay()->toDateString();
        $form = $this->reservation('Clinic')
            ->call('selectDate', $date)
            ->call('selectTime', 600);
        $itemId = (int) $form->get('vendorServiceItemId');

        $form->call('confirmReservation')->assertHasNoErrors();
        $this->assertDatabaseCount('bookings_clinic', 0);

        $form->call('reserve')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.my-bookings'))
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: [
                'text' => 'Reservasi berhasil dibuat. Menunggu konfirmasi vendor.',
            ]);

        $this->assertDatabaseCount('bookings_clinic', 1);
        $this->assertDatabaseHas('bookings_clinic', [
            'user_client_id' => $this->client->userClient->id,
            'vendor_service_item_id' => $itemId,
            'booking_date' => $date.' 00:00:00',
            'time_slot' => 600,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('bookings_grooming', 0);
        $this->assertDatabaseCount('bookings_pet_hotel', 0);
    }

    public function test_client_tc_resv_002_saves_selected_grooming_as_pending(): void
    {
        $date = now()->addDay()->toDateString();
        $form = $this->reservation('Grooming')->call('selectDate', $date)->call('selectTime', 780);
        $itemId = (int) $form->get('vendorServiceItemId');

        $form->call('confirmReservation')->assertHasNoErrors();
        $this->assertDatabaseCount('bookings_grooming', 0);
        $form->call('reserve')->assertHasNoErrors()->assertRedirect(route('client.my-bookings'))
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: [
                'text' => 'Reservasi berhasil dibuat. Menunggu konfirmasi vendor.',
            ]);

        $this->assertDatabaseCount('bookings_grooming', 1);
        $this->assertDatabaseHas('bookings_grooming', [
            'user_client_id' => $this->client->userClient->id, 'vendor_service_item_id' => $itemId,
            'booking_date' => $date.' 00:00:00', 'time_slot' => 780, 'status' => 'pending',
        ]);
        $this->assertDatabaseCount('bookings_clinic', 0);
        $this->assertDatabaseCount('bookings_pet_hotel', 0);
    }

    public function test_client_tc_resv_003_calculates_three_nights_and_saves_hotel(): void
    {
        $start = now()->addDay()->toDateString();
        $end = now()->addDays(4)->toDateString();
        $form = $this->reservation('Pet Hotel')->call('selectDate', $start)->set('endDate', $end);
        $itemId = (int) $form->get('vendorServiceItemId');

        $this->assertSame(3, $form->get('totalNights'));
        $this->assertSame(300000, $form->get('totalPrice'));
        $form->call('confirmReservation')->assertHasNoErrors();
        $this->assertDatabaseCount('bookings_pet_hotel', 0);
        $form->call('reserve')->assertHasNoErrors()->assertRedirect(route('client.my-bookings'));

        $this->assertDatabaseCount('bookings_pet_hotel', 1);
        $this->assertDatabaseHas('bookings_pet_hotel', [
            'user_client_id' => $this->client->userClient->id, 'vendor_service_item_id' => $itemId,
            'start_date' => $start.' 00:00:00', 'end_date' => $end.' 00:00:00', 'status' => 'pending',
        ]);
    }

    public function test_client_tc_resv_004_night_shortcuts_recalculate_before_single_submission(): void
    {
        $form = $this->reservation('Pet Hotel')->call('selectDate', now()->addDays(2)->toDateString())
            ->call('setNights', 2)->assertSet('endDate', now()->addDays(4)->toDateString());
        $this->assertSame(2, $form->get('totalNights'));
        $this->assertSame(200000, $form->get('totalPrice'));
        $form->call('confirmReservation')->assertHasNoErrors();
        $this->assertDatabaseCount('bookings_pet_hotel', 0);

        // The browser test separately checks closing the review with "Ubah data".
        $form->call('setNights', 3)->assertSet('endDate', now()->addDays(5)->toDateString());
        $this->assertSame(3, $form->get('totalNights'));
        $this->assertSame(300000, $form->get('totalPrice'));
        $form->call('confirmReservation')->assertHasNoErrors()->call('reserve')->assertHasNoErrors();
        $this->assertDatabaseCount('bookings_pet_hotel', 1);
    }

    public function test_client_tc_resv_009_rejects_checkout_before_checkin_and_over_thirty_nights(): void
    {
        $form = $this->reservation('Pet Hotel')->call('selectDate', now()->addDays(5)->toDateString())
            ->set('endDate', now()->addDays(3)->toDateString());

        $form->call('confirmReservation')->assertHasErrors(['endDate' => 'after_or_equal']);
        $form->call('reserve')->assertHasErrors(['endDate' => 'after_or_equal'])->assertNoRedirect();
        $this->assertDatabaseCount('bookings_pet_hotel', 0);

        $form->set('endDate', now()->addDays(37)->toDateString())
            ->call('confirmReservation')->assertHasErrors(['endDate'])
            ->assertDispatched('toast-show', dataset: ['variant' => 'danger'], slots: [
                'text' => 'Lama menginap maksimal 30 malam.',
            ]);
        $form->call('reserve')->assertHasErrors(['endDate'])->assertNoRedirect();
        $this->assertDatabaseCount('bookings_pet_hotel', 0);
    }

    public function test_client_tc_resv_005_next_available_date_moves_from_closed_day_to_open_day(): void
    {
        $this->vendor = $this->createVendor();
        $this->openEveryDay($this->vendor);
        $closedDate = now()->addDays(2);
        $expectedNextDate = now()->addDays(3)->toDateString();

        $this->vendor->vendorOperatingHours()
            ->where('day_of_week', $closedDate->dayOfWeekIso - 1)
            ->update(['is_closed' => true, 'open_time' => null, 'close_time' => null]);

        $service = $this->addService($this->vendor, 'Clinic', [[
            'name' => 'Konsultasi Rutin',
            'price' => 150000,
            'duration' => 30,
            'capacity' => 1,
        ]]);

        $form = $this->selectReservation($service)
            ->call('selectDate', $closedDate->toDateString())
            ->assertSee('Vendor tutup pada tanggal ini.');

        $this->assertSame('closed', $form->get('daySlots')['status']);
        $this->assertSame($expectedNextDate, $form->get('nextAvailableDate')['date']);

        $form->call('useNextAvailable')
            ->assertSet('bookingDate', $expectedNextDate);

        $this->assertSame('ok', $form->get('daySlots')['status']);
        $this->assertNotEmpty($form->get('availableMinutes'));
    }

    public function test_client_tc_resv_006_blocks_incomplete_selections_and_direct_empty_submit(): void
    {
        $this->vendor = $this->createVendor();
        $this->openEveryDay($this->vendor);
        $clinic = $this->addService($this->vendor, 'Clinic', [[
            'name' => 'Konsultasi Umum',
            'price' => 120000,
            'duration' => 30,
            'capacity' => 1,
        ]]);
        $hotel = $this->addService($this->vendor, 'Pet Hotel', [[
            'name' => 'Kamar Kucing',
            'price' => 100000,
            'duration' => 1440,
            'capacity' => 1,
        ]]);

        $form = Livewire::actingAs($this->client, 'client')
            ->test('client.booking.booking', ['slug' => $this->vendor->slug]);

        $this->assertFalse($form->get('canSubmit'));
        $this->assertSame('Pilih kategori layanan untuk memulai', $form->get('helperText'));
        $form->call('confirmReservation')->assertHasErrors(['vendorServiceId', 'vendorServiceItemId', 'timeSlot']);
        $form->call('reserve')->assertHasErrors(['vendorServiceId', 'vendorServiceItemId', 'timeSlot']);

        $form->call('selectService', $clinic->id);
        $this->assertFalse($form->get('canSubmit'));
        $this->assertSame('Pilih jenis perawatan', $form->get('helperText'));

        $form->call('selectItem', $clinic->vendorServiceItems->first()->id);
        $this->assertFalse($form->get('canSubmit'));
        $this->assertSame('Pilih jam kunjungan untuk melanjutkan', $form->get('helperText'));
        $form->call('confirmReservation')->assertHasErrors(['timeSlot']);

        $form->call('selectService', $hotel->id)
            ->call('selectItem', $hotel->vendorServiceItems->first()->id);
        $this->assertFalse($form->get('canSubmit'));
        $this->assertSame('Pilih tanggal check-out untuk melanjutkan', $form->get('helperText'));
        $form->call('confirmReservation')->assertHasErrors(['endDate']);

        $this->assertDatabaseCount('bookings_clinic', 0);
        $this->assertDatabaseCount('bookings_pet_hotel', 0);
    }

    public function test_client_tc_resv_007_rejects_booking_on_closed_operating_day(): void
    {
        $this->vendor = $this->createVendor();
        $this->openEveryDay($this->vendor);
        $closedDate = now()->addDays(2);

        $this->vendor->vendorOperatingHours()
            ->where('day_of_week', $closedDate->dayOfWeekIso - 1)
            ->update(['is_closed' => true, 'open_time' => null, 'close_time' => null]);

        $service = $this->addService($this->vendor, 'Clinic', [[
            'name' => 'Pemeriksaan Medis',
            'price' => 150000,
            'duration' => 30,
            'capacity' => 1,
        ]]);
        $item = $service->vendorServiceItems->first();

        $form = $this->selectReservation($service)
            ->call('selectDate', $closedDate->toDateString())
            ->assertSee('Vendor tutup pada tanggal ini.')
            ->set('timeSlot', '600')
            ->call('reserve')
            ->assertHasErrors(['timeSlot'])
            ->assertNoRedirect();

        try {
            app(BookingAction::class)->execute(
                $this->client,
                $this->vendor->slug,
                $service->id,
                $item->id,
                $closedDate->toDateString(),
                600,
            );
            $this->fail('BookingAction must reject booking on a closed day.');
        } catch (ValidationException $exception) {
            $this->assertSame('Vendor tutup pada tanggal tersebut.', $exception->errors()['booking_date'][0]);
        }

        $this->assertDatabaseCount('bookings_clinic', 0);
    }

    public function test_client_tc_resv_008_rejects_past_dates_and_dates_beyond_advance_limit(): void
    {
        $clinicForm = $this->reservation('Clinic')
            ->set('bookingDate', now()->subDay()->toDateString())
            ->set('timeSlot', '600');
        $clinicForm->call('confirmReservation')->assertHasErrors(['bookingDate']);
        $clinicForm->call('reserve')->assertHasErrors(['bookingDate'])->assertNoRedirect();

        $clinicForm->set('bookingDate', now()->addDays(31)->toDateString())
            ->set('timeSlot', '600')
            ->call('confirmReservation')
            ->assertHasErrors(['bookingDate']);

        $hotelForm = $this->reservation('Pet Hotel')
            ->set('bookingDate', now()->addDays(91)->toDateString())
            ->set('endDate', now()->addDays(92)->toDateString());
        $hotelForm->call('confirmReservation')->assertHasErrors(['bookingDate']);
        $hotelForm->call('reserve')->assertHasErrors(['bookingDate'])->assertNoRedirect();

        $this->assertDatabaseCount('bookings_clinic', 0);
        $this->assertDatabaseCount('bookings_pet_hotel', 0);
    }

    public function test_client_tc_resv_010_rejects_past_slots_today_and_slots_outside_operating_hours(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(13, 0));

        $this->vendor = $this->createVendor();
        $this->openEveryDay($this->vendor, open: '09:00', close: '17:00');
        $service = $this->addService($this->vendor, 'Clinic', [[
            'name' => 'Konsultasi Siang',
            'price' => 150000,
            'duration' => 60,
            'capacity' => 1,
        ]]);
        $item = $service->vendorServiceItems->first();
        $today = now()->toDateString();

        $form = $this->selectReservation($service)->call('selectDate', $today);
        $slot600 = collect($form->get('daySlots')['slots'])->firstWhere('minutes', 600);
        $this->assertNotNull($slot600);
        $this->assertTrue($slot600['disabled']);
        $this->assertSame('past', $slot600['reason']);

        $form->set('timeSlot', '600')->call('reserve')->assertHasErrors(['timeSlot']);
        $form->set('timeSlot', '1200')->call('reserve')->assertHasErrors(['timeSlot']);

        try {
            app(BookingAction::class)->execute($this->client, $this->vendor->slug, $service->id, $item->id, $today, 600);
            $this->fail('BookingAction must reject past slot on today.');
        } catch (ValidationException $exception) {
            $this->assertSame('Slot waktu sudah lewat.', $exception->errors()['time_slot'][0]);
        }

        try {
            app(BookingAction::class)->execute($this->client, $this->vendor->slug, $service->id, $item->id, $today, 1200);
            $this->fail('BookingAction must reject slot outside operating hours.');
        } catch (ValidationException $exception) {
            $this->assertSame('Slot berada di luar jam operasional vendor.', $exception->errors()['time_slot'][0]);
        }

        $this->assertDatabaseCount('bookings_clinic', 0);
    }

    public function test_client_tc_resv_011_rejects_clinic_and_pet_hotel_when_capacity_is_full(): void
    {
        $this->vendor = $this->createVendor();
        $this->openEveryDay($this->vendor);

        $clinicService = $this->addService($this->vendor, 'Clinic', [[
            'name' => 'Vaksin Kapasitas Satu',
            'price' => 150000,
            'duration' => 60,
            'capacity' => 1,
        ]]);
        $hotelService = $this->addService($this->vendor, 'Pet Hotel', [[
            'name' => 'Suite Kapasitas Satu',
            'price' => 100000,
            'duration' => 1440,
            'capacity' => 1,
        ]]);

        $firstClient = $this->createClientUser();
        $date = now()->addDays(2);
        $this->createAppointment($firstClient, $clinicService->vendorServiceItems->first(), $date, timeSlot: 600, status: 'pending');
        $this->createPetHotelBooking($firstClient, $hotelService->vendorServiceItems->first(), now()->addDays(2), now()->addDays(5), status: 'confirmed');

        // Client 2 tries the full clinic slot
        $this->selectReservation($clinicService)
            ->call('selectDate', $date->toDateString())
            ->call('selectTime', 600)
            ->call('reserve')
            ->assertHasErrors(['time_slot'])
            ->assertDispatched('toast-show', dataset: ['variant' => 'danger'], slots: [
                'text' => 'Slot sudah penuh.',
            ])
            ->assertNoRedirect();

        // Client 2 tries overlapping pet hotel range H+3..H+4
        $this->selectReservation($hotelService)
            ->call('selectDate', now()->addDays(3)->toDateString())
            ->set('endDate', now()->addDays(4)->toDateString())
            ->call('reserve')
            ->assertHasErrors(['end_date'])
            ->assertDispatched('toast-show', dataset: ['variant' => 'danger'], slots: [
                'text' => 'Kapasitas pet hotel penuh pada rentang tanggal tersebut.',
            ])
            ->assertNoRedirect();

        $this->assertDatabaseCount('bookings_clinic', 1);
        $this->assertDatabaseCount('bookings_pet_hotel', 1);
    }

    public function test_client_tc_resv_014_blocks_guest_and_suspended_client_from_booking_page(): void
    {
        $vendor = $this->createVendor();
        $this->openEveryDay($vendor);
        $this->addService($vendor, 'Clinic');

        // Case A: Guest redirected to /client-login
        $this->get(route('client.clinic.booking', $vendor->slug))
            ->assertRedirect(route('client.login'));

        // Case B: Suspended client (count_fake_booking = 5) redirected to /client-blocked-account
        $this->client->userClient->update(['count_fake_booking' => 5]);
        $this->actingAs($this->client, 'client')
            ->get(route('client.clinic.booking', $vendor->slug))
            ->assertRedirect(route('client.blocked-account'));

        $this->actingAs($this->client, 'client')
            ->get(route('client.blocked-account'))
            ->assertOk()
            ->assertSee('Akun Anda Telah Diblokir');
    }

    public function test_client_tc_resv_015_returns_404_for_missing_pending_or_inactive_clinic_slug(): void
    {
        $pendingVendor = $this->createVendor(['status_verification' => 'pending']);
        $inactiveVendor = $this->createVendor(['status_subscription' => 'inactive']);
        $expiredVendor = $this->createVendor(['subscription_expired_at' => now()->subDay()]);

        foreach (['slug-tidak-ada', $pendingVendor->slug, $inactiveVendor->slug, $expiredVendor->slug] as $slug) {
            $this->actingAs($this->client, 'client')
                ->get(route('client.clinic.booking', $slug))
                ->assertNotFound();
        }
    }
}
