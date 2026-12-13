<?php

use App\Livewire\Admin\Datatables\ClinicBookingsTable;
use App\Models\BookingClinic;
use App\Models\Vendor;
use Carbon\Carbon;
use Livewire\Livewire;

/*
 * Integration test komponen PowerGrid lewat Livewire::test().
 * Catatan versi: format array filter ($filters) dan nama event toast Flux
 * ('toast-show') bergantung pada versi PowerGrid/Flux yang dipakai.
 */

beforeEach(function () {
    $this->vendor = Vendor::factory()->create();
    actingAsVendorAdmin($this->vendor);
});

// ---------------------------------------------------------------- Tampilan

it('menampilkan nama dan telepon pelanggan serta nama layanan', function () {
    $booking = makeClinicBooking($this->vendor, customer: ['phone_number' => '081234567890']);

    Livewire::test(ClinicBookingsTable::class)
        ->assertSee('Budi Santoso')
        ->assertSee('081234567890')
        ->assertSee('Vaksinasi Rabies');
});

it('memformat kolom jadwal: tanggal dan jam dari time_slot', function (int $slot, string $time) {
    makeClinicBooking($this->vendor, ['booking_date' => '2026-11-05', 'time_slot' => $slot]);

    $date = Carbon::parse('2026-11-05')->translatedFormat('d M Y');

    Livewire::test(ClinicBookingsTable::class)
        ->assertSee($date.' · '.$time);
})->with([
    'tengah malam' => [0, '00:00'],
    'setengah jam' => [570, '09:30'],
    'sore' => [1080, '18:00'],
]);

it('menampilkan label status berbahasa Indonesia', function (string $status, string $label) {
    makeClinicBooking($this->vendor, ['status' => $status]);

    Livewire::test(ClinicBookingsTable::class)->assertSee($label);
})->with([
    ['pending', 'Pending'],
    ['confirmed', 'Dikonfirmasi'],
    ['completed', 'Selesai'],
    ['cancelled', 'Dibatalkan'],
    ['rejected', 'Ditolak'],
]);

it('meng-escape HTML pada nama pelanggan (XSS)', function () {
    makeClinicBooking($this->vendor, [], ['name' => "<script>alert('xss')</script>"]);

    Livewire::test(ClinicBookingsTable::class)
        ->assertDontSeeHtml("<script>alert('xss')</script>")
        ->assertSeeHtml(e("<script>alert('xss')</script>"));
});

it('mengurutkan default berdasarkan booking_date terbaru', function () {
    makeClinicBooking($this->vendor, ['booking_date' => '2026-11-01'], ['name' => 'Alpha Lama']);
    makeClinicBooking($this->vendor, ['booking_date' => '2026-11-20'], ['name' => 'Zulu Baru']);

    Livewire::test(ClinicBookingsTable::class)
        ->assertSeeInOrder(['Zulu Baru', 'Alpha Lama']);
});

// TC_BK_CLC_007: Menampilkan header kolom table
it('menampilkan header kolom pelanggan, layanan, jadwal, status, aksi', function () {
    Livewire::test(ClinicBookingsTable::class)
        ->assertSee('Pelanggan')
        ->assertSee('Layanan')
        ->assertSee('Jadwal')
        ->assertSee('Status')
        ->assertSee('Aksi');
});

// TC_BK_CLC_008: Pagination default 10 items per page
it('pagination default menampilkan 10 items per page', function () {
    for ($i = 1; $i <= 12; $i++) {
        makeClinicBooking($this->vendor, [], ['name' => "Cust $i"]);
    }

    Livewire::test(ClinicBookingsTable::class)
        ->assertSee('Cust 1')
        ->assertSee('Cust 10')
        ->assertDontSee('Cust 11')
        ->assertDontSee('Cust 12');
});

// TC_BK_CLC_009–011: Action buttons — pindah ke E2E (Alpine.js render toHtml)

// ---------------------------------------------------------------- Isolasi vendor

it('hanya menampilkan booking milik vendor yang login', function () {
    $other = Vendor::factory()->create();
    makeClinicBooking($this->vendor, [], ['name' => 'Milik Vendor A']);
    makeClinicBooking($other, [], ['name' => 'Milik Vendor B']);

    Livewire::test(ClinicBookingsTable::class)
        ->assertSee('Milik Vendor A')
        ->assertDontSee('Milik Vendor B');
});

it('pencarian tidak membocorkan booking vendor lain', function () {
    $other = Vendor::factory()->create();
    makeClinicBooking($this->vendor, [], ['name' => 'Budi Vendor A']);
    makeClinicBooking($other, [], ['name' => 'Budi Vendor B']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('search', 'Budi')
        ->assertSee('Budi Vendor A')
        ->assertDontSee('Budi Vendor B');
});

// ---------------------------------------------------------------- Pencarian

it('mencari berdasarkan nama pelanggan, nama layanan, dan status', function (string $keyword) {
    makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Budi Target'], ['name' => 'Rabies Target']);
    makeClinicBooking($this->vendor, ['status' => 'confirmed'], ['name' => 'Siti Lain'], ['name' => 'Grooming Lain']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('search', $keyword)
        ->assertSee('Budi Target')
        ->assertDontSee('Siti Lain');
})->with([
    'nama pelanggan' => ['Budi'],
    'nama layanan' => ['Rabies'],
    'status (nilai DB)' => ['pending'],
    'huruf campur' => ['bUD'],
]);

it('menampilkan hasil kosong dan tidak error saat keyword tidak ditemukan', function () {
    makeClinicBooking($this->vendor);

    Livewire::test(ClinicBookingsTable::class)
        ->set('search', 'zzzxxx')
        ->assertDontSee('Budi Santoso')
        ->assertOk();
});

it('tidak error pada karakter khusus di pencarian', function (string $keyword) {
    makeClinicBooking($this->vendor);

    Livewire::test(ClinicBookingsTable::class)
        ->set('search', $keyword)
        ->assertOk();
})->with(['%', '_', "'", '"', '\\']);

// ---------------------------------------------------------------- Filter

it('filter pelanggan memakai contains', function () {
    makeClinicBooking($this->vendor, [], ['name' => 'Budi Santoso']);
    makeClinicBooking($this->vendor, [], ['name' => 'Siti Aminah']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', [
            'input_text' => ['customer' => 'Sant'],
            'input_text_options' => ['customer' => 'contains'],
        ])
        ->assertSee('Budi Santoso')
        ->assertDontSee('Siti Aminah');
});

it('filter pelanggan yang hanya berisi spasi diabaikan', function () {
    makeClinicBooking($this->vendor, [], ['name' => 'Budi Santoso']);
    makeClinicBooking($this->vendor, [], ['name' => 'Siti Aminah']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', [
            'input_text' => ['customer' => '   '],
            'input_text_options' => ['customer' => 'contains'],
        ])
        ->assertSee('Budi Santoso')
        ->assertSee('Siti Aminah');
});

it('filter pelanggan meng-escape wildcard LIKE', function () {
    makeClinicBooking($this->vendor, [], ['name' => 'Budi Santoso']);
    makeClinicBooking($this->vendor, [], ['name' => 'Diskon 100% Pet']);

    // "%" tidak boleh menjadi wildcard yang cocok dengan semua nama.
    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', [
            'input_text' => ['customer' => '%'],
            'input_text_options' => ['customer' => 'contains'],
        ])
        ->assertSee('Diskon 100% Pet')
        ->assertDontSee('Budi Santoso');
});

it('filter status hanya menampilkan status yang dipilih', function () {
    makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Cust Pending']);
    makeClinicBooking($this->vendor, ['status' => 'completed'], ['name' => 'Cust Selesai']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', ['select' => ['status' => 'pending']])
        ->assertSee('Cust Pending')
        ->assertDontSee('Cust Selesai');
});

it('filter layanan hanya menampilkan layanan yang dipilih', function () {
    $a = makeClinicBooking($this->vendor, [], ['name' => 'Cust A'], ['name' => 'Layanan A']);
    makeClinicBooking($this->vendor, [], ['name' => 'Cust B'], ['name' => 'Layanan B']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', ['select' => ['vendor_service_item_id' => $a->vendor_service_item_id]])
        ->assertSee('Cust A')
        ->assertDontSee('Cust B');
});

// ---------------------------------------------------------------- Sorting

it('mengurutkan kolom jadwal ascending', function () {
    makeClinicBooking($this->vendor, ['booking_date' => '2026-11-20'], ['name' => 'Zulu Baru']);
    makeClinicBooking($this->vendor, ['booking_date' => '2026-11-01'], ['name' => 'Alpha Lama']);

    Livewire::test(ClinicBookingsTable::class)
        ->call('sortBy', 'booking_date') // PowerGrid: toggle arah sorting
        ->assertSeeInOrder(['Alpha Lama', 'Zulu Baru']);
});

// ---------------------------------------------------------------- Tombol aksi

it('menampilkan tombol aksi sesuai status', function (string $status, array $visible, array $hidden) {
    $booking = makeClinicBooking($this->vendor, ['status' => $status]);

    $component = new ClinicBookingsTable;
    $actions = collect($component->actions($booking));

    $allowedSlots = $actions->filter(function ($btn) {
        $reflection = new ReflectionProperty($btn, 'can');
        return $reflection->getValue($btn) ?? true;
    })->pluck('slot')->all();

    foreach ($visible as $label) {
        expect($allowedSlots)->toContain($label);
    }
    foreach ($hidden as $label) {
        expect($allowedSlots)->not->toContain($label);
    }
})->with([
    // Catatan: "Selesai" juga label badge status completed, jadi tidak di-assert hidden.
    'pending' => ['pending', ['Konfirmasi', 'Tolak'], ['Batalkan']],
    'confirmed' => ['confirmed', ['Selesai', 'Batalkan'], ['Konfirmasi', 'Tolak']],
    'completed' => ['completed', [], ['Konfirmasi', 'Tolak', 'Batalkan']],
    'cancelled' => ['cancelled', [], ['Konfirmasi', 'Tolak', 'Batalkan']],
    'rejected' => ['rejected', [], ['Konfirmasi', 'Batalkan']],
]);

// ---------------------------------------------------------------- Ubah status

it('mengubah status booking dan menampilkan toast sukses', function (string $from, string $to) {
    $booking = makeClinicBooking($this->vendor, ['status' => $from]);

    Livewire::test(ClinicBookingsTable::class)
        ->dispatch('updateBookingStatus', rowId: $booking->id, status: $to)
        ->assertDispatched('toast-show'); // ASSUMPTION: nama event toast Flux

    expect($booking->fresh()->status)->toBe($to);
})->with([
    ['pending', 'confirmed'],
    ['pending', 'rejected'],
    ['confirmed', 'completed'],
    ['confirmed', 'cancelled'],
]);

it('menolak perubahan tidak valid: status tetap dan toast error tampil', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    Livewire::test(ClinicBookingsTable::class)
        ->dispatch('updateBookingStatus', rowId: $booking->id, status: 'completed')
        ->assertDispatched('toast-show');

    expect($booking->fresh()->status)->toBe('pending');
});

it('menolak status di luar daftar', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    Livewire::test(ClinicBookingsTable::class)
        ->dispatch('updateBookingStatus', rowId: $booking->id, status: 'foo');

    expect($booking->fresh()->status)->toBe('pending');
});

it('tidak bisa mengubah booking milik vendor lain lewat manipulasi rowId', function () {
    $other = Vendor::factory()->create();
    $foreign = makeClinicBooking($other, ['status' => 'pending']);

    // Bisa melempar exception atau ditangani; yang pasti data tidak berubah.
    try {
        Livewire::test(ClinicBookingsTable::class)
            ->dispatch('updateBookingStatus', rowId: $foreign->id, status: 'confirmed');
    } catch (Throwable) {
        // diterima: ditolak dengan exception
    }

    expect(BookingClinic::withoutGlobalScopes()->find($foreign->id)->status)->toBe('pending');
});

// ---------------------------------------------------------------- Filter date

// TC_BK_CLC_028: Filter jadwal — pindah ke E2E (flatpickr butuh Alpine.js event)

// TC_BK_CLC_030: Kombinasi filter pelanggan + status
it('filter kombinasi pelanggan dan status', function () {
    makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Budi Pending']);
    makeClinicBooking($this->vendor, ['status' => 'confirmed'], ['name' => 'Budi Confirmed']);
    makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Siti Pending']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', [
            'input_text' => ['customer' => 'Budi'],
            'input_text_options' => ['customer' => 'contains'],
            'select' => ['status' => 'pending'],
        ])
        ->assertSee('Budi Pending')
        ->assertDontSee('Budi Confirmed')
        ->assertDontSee('Siti Pending');
});

// TC_BK_CLC_031: Kombinasi filter layanan + tanggal — pindah ke E2E

// TC_BK_CLC_032: Hapus filter menampilkan semua data kembali
it('menghapus filter menampilkan semua data kembali', function () {
    makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Budi Pending']);
    makeClinicBooking($this->vendor, ['status' => 'confirmed'], ['name' => 'Siti Confirmed']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', ['select' => ['status' => 'pending']])
        ->assertSee('Budi Pending')
        ->assertDontSee('Siti Confirmed')
        ->set('filters', [])
        ->assertSee('Budi Pending')
        ->assertSee('Siti Confirmed');
});

// ---------------------------------------------------------------- Sorting & Pagination

// TC_BK_CLC_034: Sort descending kolom jadwal
it('mengurutkan kolom jadwal descending (default)', function () {
    makeClinicBooking($this->vendor, ['booking_date' => '2026-11-01'], ['name' => 'Alpha Lama']);
    makeClinicBooking($this->vendor, ['booking_date' => '2026-11-20'], ['name' => 'Zulu Baru']);

    Livewire::test(ClinicBookingsTable::class)
        ->assertSeeInOrder(['Zulu Baru', 'Alpha Lama']);
});

// TC_BK_CLC_035: Sort kolom status
it('mengurutkan kolom status', function () {
    makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Pending Cust']);
    makeClinicBooking($this->vendor, ['status' => 'cancelled'], ['name' => 'Cancelled Cust']);

    Livewire::test(ClinicBookingsTable::class)
        ->call('sortBy', 'status')
        ->assertSeeInOrder(['Cancelled Cust', 'Pending Cust']);
});

// TC_BK_CLC_036: Ubah jumlah data per halaman
it('mengubah jumlah data per halaman', function () {
    for ($i = 1; $i <= 15; $i++) {
        makeClinicBooking($this->vendor, ['booking_date' => '2026-11-05'], ['name' => "Cust $i"]);
    }

    Livewire::test(ClinicBookingsTable::class)
        ->set('setUp.footer.perPage', 5)
        ->call('sortBy', 'customer') // Sort by customer name
        ->assertSee('Cust 1')
        ->assertDontSee('Cust 6');
});

// TC_BK_CLC_037: Navigasi ke halaman berikutnya
it('navigasi pagination ke halaman berikutnya', function () {
    for ($i = 1; $i <= 15; $i++) {
        makeClinicBooking($this->vendor, ['booking_date' => '2026-11-05'], ['name' => "Cust $i"]);
    }

    Livewire::test(ClinicBookingsTable::class)
        ->set('setUp.footer.perPage', 5)
        ->call('sortBy', 'customer')
        ->call('gotoPage', 2)
        ->assertSee('Cust 6')
        ->assertSee('Cust 7')
        ->assertSee('Cust 8')
        ->assertSee('Cust 9')
        ->assertSee('Cust 10');
});

// TC_BK_CLC_038: Navigasi ke halaman sebelumnya
it('navigasi pagination ke halaman sebelumnya', function () {
    for ($i = 1; $i <= 15; $i++) {
        makeClinicBooking($this->vendor, ['booking_date' => '2026-11-05'], ['name' => "Cust $i"]);
    }

    Livewire::test(ClinicBookingsTable::class)
        ->set('setUp.footer.perPage', 5)
        ->call('sortBy', 'customer')
        ->call('gotoPage', 2)
        ->call('gotoPage', 1)
        ->assertSee('Cust 1')
        ->assertSee('Cust 2')
        ->assertSee('Cust 3')
        ->assertSee('Cust 4')
        ->assertSee('Cust 5');
});

// TC_BK_CLC_039: Total record count
it('menampilkan jumlah total record yang benar', function () {
    for ($i = 1; $i <= 7; $i++) {
        makeClinicBooking($this->vendor);
    }

    Livewire::test(ClinicBookingsTable::class)
        ->assertSee('7'); // PowerGrid showRecordCount
});

// ---------------------------------------------------------------- State persistence

// TC_BK_CLC_050: Status booking tetap setelah refresh halaman (Livewire state)
it('status booking tetap setelah reload komponen', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending']);

    Livewire::test(ClinicBookingsTable::class)
        ->dispatch('updateBookingStatus', rowId: $booking->id, status: 'confirmed')
        ->call('$refresh')
        ->assertSee('Dikonfirmasi');
});

// TC_BK_CLC_051: Filter tetap aktif setelah ubah status
it('filter tetap aktif setelah ubah status booking', function () {
    $pending = makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Pending Cust']);
    makeClinicBooking($this->vendor, ['status' => 'confirmed'], ['name' => 'Confirmed Cust']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('filters', ['select' => ['status' => 'pending']])
        ->assertSee('Pending Cust')
        ->dispatch('updateBookingStatus', rowId: $pending->id, status: 'confirmed')
        ->assertDontSee('Pending Cust'); // Filter pending masih aktif, booking sudah confirmed
});

// TC_BK_CLC_052: Pencarian tetap aktif setelah ubah status
it('pencarian tetap aktif setelah ubah status booking', function () {
    $booking = makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Budi Target']);
    makeClinicBooking($this->vendor, ['status' => 'pending'], ['name' => 'Siti Lain']);

    Livewire::test(ClinicBookingsTable::class)
        ->set('search', 'Budi')
        ->assertSee('Budi Target')
        ->assertDontSee('Siti Lain')
        ->dispatch('updateBookingStatus', rowId: $booking->id, status: 'confirmed')
        ->assertSee('Budi Target')
        ->assertDontSee('Siti Lain'); // Search masih aktif
});