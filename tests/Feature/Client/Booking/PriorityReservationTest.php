<?php

namespace Tests\Feature\Client\Booking;

use App\Models\Vendor;
use App\Models\VendorService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Client\FixedModules\FixedClientTestCase;

class PriorityReservationTest extends FixedClientTestCase
{
    private Vendor $vendor;

    private function reservation(string $category): Testable
    {
        $this->vendor = $this->createVendor();
        $this->openEveryDay($this->vendor);
        $service = $this->addService($this->vendor, $category, [[
            'name' => $category === 'Grooming' ? 'Grooming Prioritas' : 'Hotel Prioritas',
            'price' => $category === 'Grooming' ? 85000 : 100000,
            'duration' => $category === 'Grooming' ? 60 : 1440, 'capacity' => 1,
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
}
