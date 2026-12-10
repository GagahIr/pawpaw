<?php

namespace Tests\Feature\Client\History;

use App\Models\BookingClinic;
use App\Models\VendorServiceItem;
use Livewire\Features\SupportTesting\Testable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Http\ClientTestCase;

#[Group('fixed-modules')]
class BookingHistoryTest extends ClientTestCase
{
    private VendorServiceItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $vendor = $this->createVendor(['name' => 'Klinik Sehat Hewan']);
        $this->item = $this->addService($vendor, items: [
            ['name' => 'Konsultasi', 'price' => 150000, 'duration' => 60, 'capacity' => 1],
        ])->vendorServiceItems->first();
    }

    private function bookings(): Testable
    {
        return $this->component('client.my_bookings.my-bookings');
    }

    public function test_tc_history_001_lists_only_own_active_bookings_with_card_information(): void
    {
        $this->createAppointment($this->client, $this->item, now()->addDays(2));
        $this->createAppointment($this->client, $this->item, now()->addDays(3), status: 'confirmed');
        $other = $this->createClientUser();
        $this->createAppointment($other, $this->item, now()->addDays(4));
        $page = $this->bookings()->assertSet('tab', 'active')->assertSee('Menunggu konfirmasi')
            ->assertSee('Dikonfirmasi')->assertSee('Klinik Sehat Hewan')->assertSee('Konsultasi')
            ->assertSee('Clinic')->assertSee('150.000')->assertSee('10:00');
        $this->assertCount(2, $page->get('result')['items']);
    }

    public static function historyStatuses(): array
    {
        return [
            'completed' => ['completed', 'Selesai'],
            'cancelled' => ['cancelled', 'Dibatalkan'],
            'rejected' => ['rejected', 'Ditolak'],
            'expired pending' => ['pending', 'Kedaluwarsa'],
        ];
    }

    #[DataProvider('historyStatuses')]
    public function test_tc_history_002_history_tab_contains_each_final_status(string $status, string $label): void
    {
        $this->createAppointment($this->client, $this->item, now()->subDays(2), status: $status);
        $this->bookings()->set('tab', 'history')->assertSee('Konsultasi')->assertSee($label)->assertSee('150.000');
    }

    #[DataProvider('historyStatuses')]
    public function test_tc_history_002_history_page_contains_each_final_status(string $status, string $label): void
    {
        $this->createAppointment($this->client, $this->item, now()->subDays(2), status: $status);
        $this->actingAs($this->client, 'client')->get(route('client.history'))
            ->assertOk()->assertSee('Konsultasi')->assertSee($label)->assertSee('150.000');
    }

    public function test_tc_history_003_detail_contains_booking_schedule_price_and_status_message(): void
    {
        $booking = $this->createAppointment($this->client, $this->item, now()->addDays(2));
        $page = $this->bookings()->call('showDetail', 'clinic', $booking->id)
            ->assertSet('selectedBooking.id', $booking->id)
            ->assertSee('Konsultasi')->assertSee('Klinik Sehat Hewan')->assertSee('Clinic')
            ->assertSee('150.000')->assertSee('10:00')
            ->assertSee('akan segera memeriksa dan mengonfirmasi reservasi Anda.');
        $this->assertNotEmpty($page->get('selectedBooking')['date_label']);
    }

    public function test_tc_history_003_cannot_open_another_clients_booking(): void
    {
        $other = $this->createClientUser();
        $booking = $this->createAppointment($other, $this->item, now()->addDays(2));
        $this->bookings()->call('showDetail', 'clinic', $booking->id)->assertSet('selectedBooking', null);
    }

    public function test_tc_history_004_combines_search_status_service_dates_sort_and_filter_count(): void
    {
        $service = $this->addService($this->createVendor(['name' => 'Salon Sehat']), 'Grooming', [
            ['name' => 'Mandi Bulu', 'price' => 90000, 'duration' => 60, 'capacity' => 1],
        ]);
        $item = $service->vendorServiceItems->first();
        $first = $this->createAppointment($this->client, $item, now()->addDays(2), type: 'grooming');
        $second = $this->createAppointment($this->client, $item, now()->addDays(3), type: 'grooming');
        $this->createAppointment($this->client, $item, now()->addDays(4), type: 'grooming');
        $this->createAppointment($this->client, $item, now()->addDays(2), status: 'confirmed', type: 'grooming');
        $this->createAppointment($this->client, $this->item, now()->addDays(2));

        $page = $this->bookings()->set('search', 'Salon Sehat')->set('status', 'pending')
            ->set('type', 'grooming')->set('dateFrom', now()->addDays(2)->toDateString())
            ->set('dateTo', now()->addDays(3)->toDateString())->set('sort', 'soonest')
            ->assertSee('4 aktif')->assertDontSee('Klinik Sehat Hewan');
        $this->assertSame([$first->id, $second->id], $page->get('result')['items']->pluck('id')->all());
        $page->set('sort', 'latest');
        $this->assertSame([$second->id, $first->id], $page->get('result')['items']->pluck('id')->all());
        $page->set('search', 'Mandi Bulu');
        $this->assertCount(2, $page->get('result')['items']);
    }

    public function test_tc_history_005_cancels_pending_with_success_toast_and_persists_history(): void
    {
        $booking = $this->createAppointment($this->client, $this->item, now()->addDays(2));
        $this->bookings()->call('askCancel', 'clinic', $booking->id)->call('cancel')
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: ['text' => 'Reservasi dibatalkan.'])
            ->assertDontSee('Konsultasi')->set('tab', 'history')->assertSee('Konsultasi')->assertSee('Dibatalkan');
        $this->assertSame('cancelled', $booking->fresh()->status);
    }

    public static function forbiddenCancellations(): array
    {
        return [['confirmed', false], ['completed', false], ['pending', true]];
    }

    #[DataProvider('forbiddenCancellations')]
    public function test_tc_history_006_rejects_non_pending_or_foreign_booking(string $status, bool $foreign): void
    {
        $owner = $foreign ? $this->createClientUser() : $this->client;
        $booking = $this->createAppointment($owner, $this->item, now()->addDays(2), status: $status);
        $this->bookings()->call('askCancel', 'clinic', $booking->id)->call('cancel')
            ->assertDispatched('toast-show', dataset: ['variant' => 'danger'], slots: ['text' => 'Reservasi ini tidak bisa dibatalkan lagi.']);
        $this->assertSame($status, BookingClinic::findOrFail($booking->id)->status);
    }

    public function test_tc_history_006_confirmed_card_has_no_cancel_action(): void
    {
        $this->createAppointment($this->client, $this->item, now()->addDays(2), status: 'confirmed');
        $this->bookings()->assertDontSee('wire:click="askCancel(', false);
    }
}
