<?php

namespace Tests\Unit\Owner\Booking;

use App\Livewire\Admin\Datatables\ClinicBookingsTable;
use App\Livewire\Admin\Datatables\GroomingBookingsTable;
use App\Livewire\Admin\Datatables\PetHotelBookingsTable;
use App\Models\BookingClinic;
use App\Models\BookingGrooming;
use App\Models\BookingPetHotel;
use App\Models\User;
use App\Models\UserClient;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\Components\IsolatedComponentTestCase;

class BookingRulesTest extends IsolatedComponentTestCase
{
    public static function bookingStates(): array
    {
        $cases = [];
        foreach (['CLI' => [ClinicBookingsTable::class, BookingClinic::class], 'HTL' => [PetHotelBookingsTable::class, BookingPetHotel::class], 'GRM' => [GroomingBookingsTable::class, BookingGrooming::class]] as $code => [$table, $model]) {
            foreach (['pending' => ['confirm', 'reject', 'whatsapp'], 'confirmed' => ['complete', 'no_show', 'whatsapp'],
                'completed' => ['whatsapp'], 'rejected' => ['whatsapp'], 'cancelled' => ['whatsapp'], 'no_show' => ['whatsapp']] as $status => $actions) {
                $cases[$code.' '.$status] = [$table, $model, $status, $actions];
            }
        }

        return $cases;
    }

    #[DataProvider('bookingStates')]
    public function test_owner_booking_tc_book_002_003_004_005_actual_actions_follow_status(string $table, string $model, string $status, array $expected): void
    {
        $booking = (new $model)->setDateFormat('Y-m-d H:i:s');
        $booking->fill(['status' => $status, 'booking_date' => now()->subDays(4), 'time_slot' => 600,
            'start_date' => now()->subDays(4), 'end_date' => now()->subDays(2)]);
        $user = new User(['phone_number' => '081234567890']);
        $client = (new UserClient)->setRelation('user', $user);
        $booking->setRelation('userClient', $client);
        $buttons = (new $table)->actions($booking);
        $actual = array_values(array_map(fn ($button): string => $button->action, array_filter($buttons, fn ($button): bool => $button->can)));
        $this->assertSame($expected, $actual);
    }

    public static function phones(): array
    {
        $cases = [];
        foreach ([ClinicBookingsTable::class, PetHotelBookingsTable::class, GroomingBookingsTable::class] as $table) {
            foreach (['081234567890' => 'https://wa.me/6281234567890', '+6281234567890' => 'https://wa.me/6281234567890', '81234567890' => 'https://wa.me/6281234567890', 'abc' => null] as $input => $expected) {
                $cases[$table.' '.$input] = [$table, (string) $input, $expected];
            }
        }

        return $cases;
    }

    #[DataProvider('phones')]
    public function test_owner_booking_tc_book_004_whatsapp_uses_original_normalizer(string $table, string $phone, ?string $expected): void
    {
        $this->assertSame($expected, (new ReflectionMethod($table, 'whatsappUrl'))->invoke(new $table, $phone));
    }
}
