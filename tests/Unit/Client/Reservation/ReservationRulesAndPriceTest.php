<?php

namespace Tests\Unit\Client\Reservation;

use App\Models\VendorServiceItem;
use Livewire\Component;
use Livewire\EventBus;
use Livewire\Features\SupportComputed\SupportLegacyComputedPropertySyntax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Tests\Support\Components\IsolatedComponentTestCase;

#[Group('priority-registration-booking')]
class ReservationRulesAndPriceTest extends IsolatedComponentTestCase
{
    private function booking(bool $hotel = true, int $price = 100000): Component
    {
        $component = $this->unmountedComponent('client.booking.booking');
        $item = new VendorServiceItem(['price' => $price, 'duration' => 60, 'capacity' => 1]);
        $off = app(EventBus::class)->before('__get', function (Component $target, string $property) use ($component, $item, $hotel): void {
            if ($target !== $component) {
                return;
            }
            $attribute = SupportLegacyComputedPropertySyntax::findComputedAttribute($target, $property);
            if ($attribute === null) {
                return;
            }
            // Stub only database-backed dependencies; evaluate all pricing/date logic afresh.
            $dependencies = ['selectedItem' => $item, 'isPetHotel' => $hotel, 'availableMinutes' => [660, 780]];
            (new ReflectionProperty($attribute, 'requestCachedValue'))->setValue($attribute, $dependencies[$property] ?? null);
        });
        $this->beforeApplicationDestroyed($off);
        $component->vendorServiceId = '1';
        $component->vendorServiceItemId = '1';
        $component->bookingDate = now()->addDay()->toDateString();

        return $component;
    }

    public function test_client_tc_resv_001_clinic_cost_is_per_visit_without_database(): void
    {
        $component = $this->booking(hotel: false, price: 150000);
        $component->timeSlot = '660';

        $this->assertSame(150000, $component->totalPrice());
        $this->assertTrue($component->canSubmit());
    }

    public function test_client_tc_resv_002_grooming_cost_is_per_visit_without_database(): void
    {
        $component = $this->booking(hotel: false, price: 85000);
        $component->timeSlot = '780';

        $this->assertSame(85000, $component->totalPrice());
        $this->assertTrue($component->canSubmit());
        $component->timeSlot = '';
        $this->assertFalse($component->canSubmit());
    }

    public function test_client_tc_resv_003_three_nights_cost_three_hundred_thousand(): void
    {
        $component = $this->booking();
        $component->endDate = now()->addDays(4)->toDateString();

        $this->assertSame(3, $component->totalNights());
        $this->assertSame(300000, $component->totalPrice());
        $this->assertTrue($component->canSubmit());
    }

    public function test_client_tc_resv_004_shortcuts_update_checkout_and_price_using_actual_methods(): void
    {
        $component = $this->booking();
        $component->bookingDate = now()->addDays(2)->toDateString();
        $component->setNights(2);
        $this->assertSame(now()->addDays(4)->toDateString(), $component->endDate);
        $this->assertSame(2, $component->totalNights());
        $this->assertSame(200000, $component->totalPrice());

        $component->setNights(3);
        $this->assertSame(now()->addDays(5)->toDateString(), $component->endDate);
        $this->assertSame(3, $component->totalNights());
        $this->assertSame(300000, $component->totalPrice());
    }

    public function test_client_tc_resv_006_helper_text_and_rules_guard_incomplete_selection(): void
    {
        $component = $this->booking(hotel: false, price: 150000);

        $component->vendorServiceId = '';
        $component->vendorServiceItemId = '';
        $component->timeSlot = '';
        $this->assertFalse($component->canSubmit());
        $this->assertSame('Pilih kategori layanan untuk memulai', $component->helperText());

        $component->vendorServiceId = '1';
        $this->assertFalse($component->canSubmit());
        $this->assertSame('Pilih jenis perawatan', $component->helperText());

        $component->vendorServiceItemId = '1';
        $this->assertFalse($component->canSubmit());
        $this->assertSame('Pilih jam kunjungan untuk melanjutkan', $component->helperText());

        $hotel = $this->booking(hotel: true, price: 100000);
        $hotel->endDate = '';
        $this->assertFalse($hotel->canSubmit());
        $this->assertSame('Pilih tanggal check-out untuk melanjutkan', $hotel->helperText());

        $validator = $this->validatorFor($component, [
            'vendorServiceId' => '',
            'vendorServiceItemId' => '',
            'bookingDate' => $component->bookingDate,
            'endDate' => '',
            'timeSlot' => '',
        ], $this->componentRules($component, 'reservationRules', [false]));

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('vendorServiceId', $validator->errors()->toArray());
        $this->assertArrayHasKey('vendorServiceItemId', $validator->errors()->toArray());
        $this->assertArrayHasKey('timeSlot', $validator->errors()->toArray());
    }

    /** @return array<string, array{bool, int, bool}> */
    public static function bookingDateBoundaries(): array
    {
        return [
            'clinic yesterday rejected' => [false, -1, false],
            'clinic 30 days accepted' => [false, 30, true],
            'clinic 31 days rejected' => [false, 31, false],
            'pet hotel 90 days accepted' => [true, 90, true],
            'pet hotel 91 days rejected' => [true, 91, false],
        ];
    }

    #[DataProvider('bookingDateBoundaries')]
    public function test_client_tc_resv_008_actual_rules_enforce_booking_date_range(bool $hotel, int $dayOffset, bool $valid): void
    {
        $component = $this->booking(hotel: $hotel);
        $bookingDate = now()->addDays($dayOffset)->toDateString();
        $component->bookingDate = $bookingDate;
        $endDate = $hotel ? now()->addDays($dayOffset + 1)->toDateString() : '';

        $validator = $this->validatorFor($component, [
            'vendorServiceId' => '1',
            'vendorServiceItemId' => '1',
            'bookingDate' => $bookingDate,
            'endDate' => $endDate,
            'timeSlot' => $hotel ? '' : '660',
        ], $this->componentRules($component, 'reservationRules', [$hotel]));

        $this->assertSame($valid, $validator->passes());
        if (! $valid) {
            $this->assertArrayHasKey('bookingDate', $validator->errors()->toArray());
        }
    }

    public static function checkoutRanges(): array
    {
        return ['before checkin' => [3, false], 'thirty-two nights' => [37, false], 'thirty-night boundary' => [35, true]];
    }

    #[DataProvider('checkoutRanges')]
    public function test_client_tc_resv_009_actual_rules_enforce_checkout_range(int $checkoutOffset, bool $valid): void
    {
        $component = $this->booking();
        $component->bookingDate = now()->addDays(5)->toDateString();
        $component->endDate = now()->addDays($checkoutOffset)->toDateString();
        $validator = $this->validatorFor($component, [
            'vendorServiceId' => '1', 'vendorServiceItemId' => '1', 'bookingDate' => $component->bookingDate,
            'endDate' => $component->endDate, 'timeSlot' => '',
        ], $this->componentRules($component, 'reservationRules', [true]));

        $this->assertSame($valid, $validator->passes());
        if (! $valid) {
            $this->assertSame(['endDate'], $validator->errors()->keys());
            if ($checkoutOffset === 37) {
                $this->assertSame('Lama menginap maksimal 30 malam.', $validator->errors()->first('endDate'));
            }
        }
    }

    public function test_client_tc_resv_012_last_slot_request_passes_input_rules_independently_of_capacity(): void
    {
        $component = $this->booking(hotel: false);
        $component->bookingDate = now()->addDays(5)->toDateString();
        $validator = $this->validatorFor($component, [
            'vendorServiceId' => '1', 'vendorServiceItemId' => '1', 'bookingDate' => $component->bookingDate,
            'endDate' => '', 'timeSlot' => '660',
        ], $this->componentRules($component, 'reservationRules', [false]));

        $this->assertTrue($validator->passes(), (string) $validator->errors());
    }

    public function test_client_tc_resv_013_overlapping_requests_are_individually_valid_inputs(): void
    {
        foreach ([[10, 12], [11, 13]] as [$start, $end]) {
            $component = $this->booking();
            $component->bookingDate = now()->addDays($start)->toDateString();
            $component->endDate = now()->addDays($end)->toDateString();
            $validator = $this->validatorFor($component, [
                'vendorServiceId' => '1', 'vendorServiceItemId' => '1', 'bookingDate' => $component->bookingDate,
                'endDate' => $component->endDate, 'timeSlot' => '',
            ], $this->componentRules($component, 'reservationRules', [true]));

            $this->assertTrue($validator->passes(), (string) $validator->errors());
            $this->assertSame(2, $component->totalNights());
        }
    }
}
