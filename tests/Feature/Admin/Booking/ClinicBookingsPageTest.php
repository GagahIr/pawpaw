<?php

use App\Livewire\Admin\Datatables\ClinicBookingsTable;
use App\Models\Vendor;

/*
 * Integration (Laravel HTTP): route, middleware, dan halaman Livewire.
 * ASSUMPTION: nama route 'admin.booking-clinic.index'. Ganti sesuai routes/web.php.
 */

const CLINIC_ROUTE = 'vendor.admin.booking-clinic';

it('mengarahkan guest ke halaman login', function () {
    $vendor = Vendor::factory()->create();
    $this->get(route(CLINIC_ROUTE, ['subdomain' => $vendor->slug]))
        ->assertRedirect(route('vendor.login', ['subdomain' => $vendor->slug]));
});

it('menampilkan halaman Booking Clinic untuk admin vendor', function () {
    actingAsVendorAdmin(Vendor::factory()->create());

    $this->get(route(CLINIC_ROUTE))
        ->assertOk()
        ->assertSee('Booking Clinic')
        ->assertSee('Kelola booking klinik dari pelanggan.')
        ->assertSeeLivewire(ClinicBookingsTable::class);
});

it('menampilkan halaman tanpa error saat vendor belum punya booking', function () {
    actingAsVendorAdmin(Vendor::factory()->create());

    $this->get(route(CLINIC_ROUTE))->assertOk();
});