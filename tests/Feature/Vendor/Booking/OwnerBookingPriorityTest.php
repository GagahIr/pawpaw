<?php

namespace Tests\Feature\Vendor\Booking;

use App\Actions\Admin\Booking\GetVendorPendingBookingCountsAction;
use App\Actions\Admin\Booking\UpdateClinicBookingStatusAction;
use App\Actions\Admin\Booking\UpdateGroomingBookingStatusAction;
use App\Actions\Admin\Booking\UpdatePetHotelBookingStatusAction;
use App\Actions\Client\Booking\BookingAction;
use App\Livewire\Admin\Datatables\ClinicBookingsTable;
use App\Livewire\Admin\Datatables\GroomingBookingsTable;
use App\Livewire\Admin\Datatables\PetHotelBookingsTable;
use App\Models\BookingClinic;
use App\Models\BookingGrooming;
use App\Models\BookingPetHotel;
use App\Supports\VendorContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOwnerWorkflowData;
use Tests\TestCase;

class OwnerBookingPriorityTest extends TestCase
{
    use CreatesOwnerWorkflowData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        $this->freezeTime();
    }

    public static function categories(): array
    {
        return [
            'CLI' => ['CLI', 'Clinic', ClinicBookingsTable::class, BookingClinic::class, UpdateClinicBookingStatusAction::class, 'clinic'],
            'HTL' => ['HTL', 'Pet Hotel', PetHotelBookingsTable::class, BookingPetHotel::class, UpdatePetHotelBookingStatusAction::class, 'pet_hotel'],
            'GRM' => ['GRM', 'Grooming', GroomingBookingsTable::class, BookingGrooming::class, UpdateGroomingBookingStatusAction::class, 'grooming'],
        ];
    }

    private function fixture(): array
    {
        $data = $this->createOwnerWorkflowFixture();
        app('vendor.context')->set($data['vendor']);
        URL::defaults(['subdomain' => $data['vendor']->slug]);
        $this->actingAs($data['owner'], 'vendor');

        return $data;
    }

    #[DataProvider('categories')]
    public function test_owner_booking_tc_book_001_list_search_and_status_service_filters(string $code, string $category, string $table, string $model, string $action, string $key): void
    {
        $data = $this->fixture();
        $form = Livewire::test($table)->assertSee('Amanda Pending')->assertSee('Bima Confirmed')
            ->assertSee($category.' Prioritas Owner');
        if ($code === 'HTL') {
            $form->assertSee('2 malam');
        }
        $form->set('search', 'Amanda')->assertSee('Amanda Pending')->assertDontSee('Bima Confirmed');
        $form->set('search', '')->set('filters.select.status', 'pending')->assertSee('Amanda Pending')->assertDontSee('Bima Confirmed');
        $form->set('filters.select.vendor_service_item_id', $data['services'][$category]->vendorServiceItems->first()->id)->assertSee('Amanda Pending');
        $form->set('filters.select.vendor_service_item_id', $data['services'][$category]->vendorServiceItems()->orderByDesc('id')->first()->id)
            ->assertDontSee('Amanda Pending');
        $form->set('filters.select.vendor_service_item_id', $data['services'][$category]->vendorServiceItems->first()->id);
        $form->set('filters.select.status', '');
        $dateField = $code === 'HTL' ? 'start_date' : 'booking_date';
        $form->set('filters.date.'.$dateField, [
            'start' => now()->addDays(3)->startOfDay()->toDateTimeString(),
            'end' => now()->addDays(3)->endOfDay()->toDateTimeString(),
        ])->assertSee('Amanda Pending')->assertDontSee('Bima Confirmed');
        $form->set('filters.date', [])->set('search', 'no-such-customer')->assertDontSee('Amanda Pending');
    }

    #[DataProvider('categories')]
    public function test_owner_booking_tc_book_001_sidebar_badge_counts_only_pending(string $code, string $category, string $table, string $model, string $action, string $key): void
    {
        $data = $this->fixture();
        $this->assertSame(1, app(GetVendorPendingBookingCountsAction::class)->execute($data['vendor']->id)[$key], 'Spreadsheet calls this a pending badge; confirmed bookings must not inflate it.');
    }

    #[DataProvider('categories')]
    public function test_owner_booking_tc_book_002_confirm_complete_updates_db_client_and_pending_count(string $code, string $category, string $table, string $model, string $action, string $key): void
    {
        $data = $this->fixture();
        $booking = $data['records'][$code]['pending'];
        $form = Livewire::test($table)->call('updateBookingStatus', $booking->id, 'confirmed')
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $countAfterConfirmation = app(GetVendorPendingBookingCountsAction::class)->execute($data['vendor']->id)[$key];
        $form->call('updateBookingStatus', $booking->id, 'completed')->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $this->assertSame('completed', $booking->fresh()->status);
        $client = $booking->userClient->user;
        Livewire::actingAs($client, 'client')->test('client.my_bookings.my-bookings')->set('tab', 'history')->assertSee('Selesai');
        $this->assertSame(0, $countAfterConfirmation, 'No pending bookings remain after confirmation.');
    }

    #[DataProvider('categories')]
    public function test_owner_booking_tc_book_003_reject_pending_and_capacity_becomes_available(string $code, string $category, string $table, string $model, string $action, string $key): void
    {
        $data = $this->fixture();
        $booking = $data['records'][$code]['pending'];
        $item = $data['services'][$category]->vendorServiceItems->first();
        $item->update(['capacity' => 1]);
        try {
            app(BookingAction::class)->execute($data['client'], $data['vendor']->slug,
                $data['services'][$category]->id, $item->id, now()->addDays(3)->toDateString(), 600,
                $code === 'HTL' ? now()->addDays(5)->toDateString() : null);
            $this->fail('The last occupied capacity must be unavailable before rejection.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
        Livewire::test($table)->call('updateBookingStatus', $booking->id, 'rejected')->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $this->assertSame('rejected', $booking->fresh()->status);
        $this->actingAs($data['client'], 'client');
        app()->instance('vendor.context', new VendorContext);
        $newBooking = app(BookingAction::class)->execute($data['client'], $data['vendor']->slug,
            $data['services'][$category]->id, $item->id, now()->addDays(3)->toDateString(), 600,
            $code === 'HTL' ? now()->addDays(5)->toDateString() : null);
        $this->assertSame('pending', $newBooking->status);
        $this->assertNotSame($booking->id, $newBooking->id);
    }

    #[DataProvider('categories')]
    public function test_owner_booking_tc_book_004_no_show_increments_client_warning_once(string $code, string $category, string $table, string $model, string $action, string $key): void
    {
        $data = $this->fixture();
        $booking = $data['records'][$code]['confirmed'];
        $client = $booking->userClient;
        $before = (int) $client->count_fake_booking;
        Livewire::test($table)->call('updateBookingStatus', $booking->id, 'no_show')->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $this->assertSame('no_show', $booking->fresh()->status);
        $this->assertSame($before + 1, (int) $client->fresh()->count_fake_booking);
        Livewire::test($table)->call('updateBookingStatus', $booking->id, 'no_show')->assertDispatched('toast-show', dataset: ['variant' => 'danger']);
        $this->assertSame($before + 1, (int) $client->fresh()->count_fake_booking);
    }

    #[DataProvider('categories')]
    public function test_owner_booking_tc_book_005_illegal_transitions_preserve_status(string $code, string $category, string $table, string $model, string $action, string $key): void
    {
        $data = $this->fixture();
        foreach ([['pending', 'completed'], ['completed', 'rejected'], ['rejected', 'confirmed'], ['cancelled', 'confirmed'], ['pending', 'unknown']] as [$from, $to]) {
            $booking = $data['records'][$code][$from];
            try {
                app($action)->execute($booking->id, $data['vendor']->id, $to);
                $this->fail('Illegal transition must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('status', $exception->errors());
                $this->assertSame($from, $booking->fresh()->status);
            }
        }
        Livewire::test($table)->call('updateBookingStatus', $data['records'][$code]['pending']->id, 'completed')
            ->assertDispatched('toast-show', dataset: ['variant' => 'danger']);
    }

    #[DataProvider('categories')]
    public function test_owner_booking_tc_book_005_foreign_booking_is_not_visible_or_mutable(string $code, string $category, string $table, string $model, string $action, string $key): void
    {
        $data = $this->fixture();
        $foreign = $data['records'][$code]['pending'];
        app()->instance('vendor.context', new VendorContext);
        $other = $this->createOwnerManagementFixture(false);
        app('vendor.context')->set($other['vendor']);
        $this->actingAs($other['owner'], 'vendor');
        Livewire::test($table)->assertDontSee('Amanda Pending');
        $this->expectException(ModelNotFoundException::class);
        app($action)->execute($foreign->id, $other['vendor']->id, 'confirmed');
    }
}
