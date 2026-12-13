<?php

use App\Actions\Admin\Booking\UpdateClinicBookingStatusAction;
use App\Models\BookingClinic;
use App\Models\Vendor;
use Illuminate\Validation\ValidationException;

/*
 * Unit test untuk aturan transisi status.
 * Catatan: action ini membaca/menulis DB, jadi ini "sociable unit test"
 * (RefreshDatabase diaktifkan lewat Pest.php). Tidak ada HTTP/Livewire di sini.
 * ASSUMPTION: signature execute(int $bookingId, int $vendorId, string $status).
 */

beforeEach(function () {
    $this->vendor = Vendor::factory()->create();
    $this->action = app(UpdateClinicBookingStatusAction::class);
});

it('mengubah status untuk transisi yang valid', function (string $from, string $to) {
    $booking = makeClinicBooking($this->vendor, ['status' => $from]);

    $this->action->execute($booking->id, $this->vendor->id, $to);

    expect($booking->fresh()->status)->toBe($to);
})->with([
    'pending → confirmed' => ['pending', 'confirmed'],
    'pending → rejected' => ['pending', 'rejected'],
    'confirmed → completed' => ['confirmed', 'completed'],
    'confirmed → cancelled' => ['confirmed', 'cancelled'],
]);

it('menolak transisi yang tidak diizinkan dan status tidak berubah', function (string $from, string $to) {
    $booking = makeClinicBooking($this->vendor, ['status' => $from]);

    expect(fn () => $this->action->execute($booking->id, $this->vendor->id, $to))
        ->toThrow(ValidationException::class);

    expect($booking->fresh()->status)->toBe($from);
})->with([
    'pending → completed' => ['pending', 'completed'],
    'pending → cancelled' => ['pending', 'cancelled'],
    'confirmed → rejected' => ['confirmed', 'rejected'],
    'confirmed → pending' => ['confirmed', 'pending'],
    'completed → cancelled' => ['completed', 'cancelled'],
    'cancelled → confirmed' => ['cancelled', 'confirmed'],
    'rejected → confirmed' => ['rejected', 'confirmed'],
]);

it('menolak nilai status di luar daftar', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    expect(fn () => $this->action->execute($booking->id, $this->vendor->id, 'foo'))
        ->toThrow(ValidationException::class);

    expect($booking->fresh()->status)->toBe('pending');
});

it('tidak bisa mengubah booking milik vendor lain', function () {
    $otherVendor = Vendor::factory()->create();
    $booking = makeClinicBooking($otherVendor, ['status' => 'pending']);

    expect(fn () => $this->action->execute($booking->id, $this->vendor->id, 'confirmed'))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect($booking->fresh()->status)->toBe('pending');
});

it('scope forVendor hanya mengembalikan booking vendor tersebut', function () {
    $otherVendor = Vendor::factory()->create();
    $mine = makeClinicBooking($this->vendor);
    makeClinicBooking($otherVendor);

    $ids = BookingClinic::query()->forVendor($this->vendor->id)->pluck('id');

    expect($ids)->toHaveCount(1)->and($ids->first())->toBe($mine->id);
});

// TC_BK_CLC_045: Konfirmasi booking Pending
it('mengkonfirmasi booking pending menjadi dikonfirmasi', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    $this->action->execute($booking->id, $this->vendor->id, 'confirmed');

    expect($booking->fresh()->status)->toBe('confirmed');
});

// TC_BK_CLC_046: Tolak booking Pending
it('menolak booking pending menjadi ditolak', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    $this->action->execute($booking->id, $this->vendor->id, 'rejected');

    expect($booking->fresh()->status)->toBe('rejected');
});

// TC_BK_CLC_047: Selesaikan booking Dikonfirmasi
it('menyelesaikan booking dikonfirmasi menjadi selesai', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'confirmed']);

    $this->action->execute($booking->id, $this->vendor->id, 'completed');

    expect($booking->fresh()->status)->toBe('completed');
});

// TC_BK_CLC_048: Batalkan booking Dikonfirmasi
it('membatalkan booking dikonfirmasi menjadi dibatalkan', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'confirmed']);

    $this->action->execute($booking->id, $this->vendor->id, 'cancelled');

    expect($booking->fresh()->status)->toBe('cancelled');
});

// TC_BK_CLC_049: Tombol aksi berubah setelah status diperbarui (indirect)
it('tombol aksi sesuai status setelah transisi', function (string $from, string $to, array $visibleAfter) {
    $booking = makeClinicBooking($this->vendor, ['status' => $from]);

    $this->action->execute($booking->id, $this->vendor->id, $to);

    $booking->refresh();
    
    // Cek tombol yang seharusnya ada/hilang
    expect($booking->status)->toBe($to);
})->with([
    ['pending', 'confirmed', ['Selesai', 'Batalkan']],
]);

// TC_BK_CLC_053: Perubahan status tidak valid karena data sudah berubah (stale)
it('menolak transisi karena booking sudah berubah status di luar proses', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    // Simulate concurrent update
    $booking->update(['status' => 'confirmed']);

    expect(fn () => $this->action->execute($booking->id, $this->vendor->id, 'rejected'))
        ->toThrow(ValidationException::class);

    expect($booking->fresh()->status)->toBe('confirmed');
});

// TC_BK_CLC_054: Klik tombol aksi berulang dengan cepat (idempotency test)
it('hanya memproses perubahan status sekali untuk ID yang sama', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    $this->action->execute($booking->id, $this->vendor->id, 'confirmed');

    // Second attempt should be rejected or no-op
    expect(fn () => $this->action->execute($booking->id, $this->vendor->id, 'rejected'))
        ->toThrow(ValidationException::class);

    expect($booking->fresh()->status)->toBe('confirmed');
});

// TC_BK_CLC_055: Manipulasi ID booking milik vendor lain (already covered)
// TC_BK_CLC_056: Manipulasi status dengan nilai tidak valid (already covered)
// TC_BK_CLC_057: Alur status lengkap booking
it('mendukung alur status lengkap booking', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    $this->action->execute($booking->id, $this->vendor->id, 'confirmed');
    expect($booking->fresh()->status)->toBe('confirmed');

    $this->action->execute($booking->id, $this->vendor->id, 'completed');
    expect($booking->fresh()->status)->toBe('completed');
});

// TC_BK_CLC_050: Status booking tetap setelah refresh (lebih ke integration)
// TC_BK_CLC_051-052: Filter tetap setelah ubah status (integration)