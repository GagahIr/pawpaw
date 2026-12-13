<?php

namespace App\Actions\Admin\Booking;

use App\Models\BookingPetHotel;
use App\Models\CategoryService;
use App\Models\User;
use App\Models\VendorServiceItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePetHotelBookingAction
{
    /**
     * @throws ValidationException
     */
    public function execute(int $vendorId, int $userId, int $serviceItemId, string $startDate, string $endDate): BookingPetHotel
    {
        return DB::transaction(function () use ($vendorId, $userId, $serviceItemId, $startDate, $endDate): BookingPetHotel {
            $user = User::query()->whereKey($userId)->whereHas('userClient')->first();

            $item = VendorServiceItem::query()
                ->whereKey($serviceItemId)
                ->whereHas('vendorService', fn ($query) => $query
                    ->where('vendor_id', $vendorId)
                    ->where('status_service', true)
                    ->whereHas('categoryService', fn ($query) => $query->where('name', CategoryService::PET_HOTEL)))
                ->lockForUpdate()
                ->first();

            if (! $user || ! $item) {
                throw ValidationException::withMessages(['serviceItemId' => 'Pelanggan atau layanan tidak valid.']);
            }

            $start = Carbon::parse($startDate)->startOfDay();
            $end = Carbon::parse($endDate)->startOfDay();

            if ($start->isPast()) {
                throw ValidationException::withMessages(['startDate' => 'Tanggal check-in sudah lewat.']);
            }

            if ($end->lt($start)) {
                throw ValidationException::withMessages(['endDate' => 'Tanggal check-out harus sama atau setelah tanggal check-in.']);
            }

            $booked = BookingPetHotel::query()
                ->where('vendor_service_item_id', $item->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->where('start_date', '<=', $end)
                ->where('end_date', '>=', $start)
                ->count();

            if ($item->capacity !== null && $booked >= $item->capacity) {
                throw ValidationException::withMessages(['endDate' => 'Kapasitas pet hotel penuh pada rentang tanggal tersebut.']);
            }

            return BookingPetHotel::create([
                'user_client_id' => $user->userClient->id,
                'vendor_service_item_id' => $item->id,
                'start_date' => $start,
                'end_date' => $end,
                'status' => 'confirmed',
            ]);
        });
    }
}
