<?php

namespace App\Actions\Admin\Booking;

use App\Models\BookingClinic;
use App\Models\CategoryService;
use App\Models\User;
use App\Models\VendorServiceItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateClinicBookingAction
{
    /**
     * @throws ValidationException
     */
    public function execute(int $vendorId, int $userId, int $serviceItemId, string $date, int $timeSlot): BookingClinic
    {
        return DB::transaction(function () use ($vendorId, $userId, $serviceItemId, $date, $timeSlot): BookingClinic {
            $user = User::query()->whereKey($userId)->whereHas('userClient')->first();

            $item = VendorServiceItem::query()
                ->with('vendorService.vendor')
                ->whereKey($serviceItemId)
                ->whereHas('vendorService', fn ($query) => $query
                    ->where('vendor_id', $vendorId)
                    ->where('status_service', true)
                    ->whereHas('categoryService', fn ($query) => $query->where('name', CategoryService::CLINIC)))
                ->lockForUpdate()
                ->first();

            if (! $user || ! $item) {
                throw ValidationException::withMessages(['serviceItemId' => 'Pelanggan atau layanan tidak valid.']);
            }

            $start = Carbon::parse($date)->setTime(intdiv($timeSlot, 60), $timeSlot % 60);
            $end = $start->copy()->addMinutes($item->duration);

            if ($start->isPast()) {
                throw ValidationException::withMessages(['date' => 'Jadwal sudah lewat.']);
            }

            $hours = $item->vendorService->vendor
                ->vendorOperatingHours()
                ->where('day_of_week', $start->dayOfWeekIso - 1)
                ->first();

            if (! $hours || $hours->is_closed) {
                throw ValidationException::withMessages(['timeSlot' => 'Jadwal berada di luar jam operasional.']);
            }

            $open = $start->copy()->setTimeFromTimeString($hours->open_time);
            $close = $start->copy()->setTimeFromTimeString($hours->close_time);

            if ($start->lt($open) || $end->gt($close)) {
                throw ValidationException::withMessages(['timeSlot' => 'Jadwal berada di luar jam operasional.']);
            }

            $booked = BookingClinic::query()
                ->where('vendor_service_item_id', $item->id)
                ->whereDate('booking_date', $start)
                ->where('time_slot', $timeSlot)
                ->whereIn('status', ['pending', 'confirmed'])
                ->count();

            if ($item->capacity !== null && $booked >= $item->capacity) {
                throw ValidationException::withMessages(['timeSlot' => 'Slot sudah penuh.']);
            }

            return BookingClinic::create([
                'user_client_id' => $user->userClient->id,
                'vendor_service_item_id' => $item->id,
                'booking_date' => $start->copy()->startOfDay(),
                'time_slot' => $timeSlot,
                'status' => 'confirmed',
            ]);
        });
    }
}
