<?php

use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\BookingClinic;
use App\Models\BookingGrooming;
use App\Models\BookingPetHotel;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClient;
use App\Models\Vendor;
use App\Models\VendorOperatingHour;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use App\Models\VendorStaff;
use Carbon\Carbon;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 25, 10, 0, 0));

    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'app.domain' => 'localhost',
    ]);

    $this->vendor = Vendor::factory()->create([
        'name' => 'PawPaw BSD Clinic',
        'slug' => 'pawpaw-bsd',
        'status_verification' => VendorVerificationStatus::Approved,
        'status_subscription' => VendorSubscriptionStatus::Active,
        'subscription_expired_at' => now()->addDays(30),
    ]);

    VendorOperatingHour::factory()->create([
        'vendor_id' => $this->vendor->id,
        'day_of_week' => now()->dayOfWeekIso - 1,
        'open_time' => '08:00:00',
        'close_time' => '20:00:00',
        'is_closed' => false,
    ]);

    $ownerRole = Role::firstOrCreate(['name' => 'owner']);
    $this->owner = User::factory()->create([
        'name' => 'Dr. Amanda',
        'email' => 'amanda@pawpawbsd.test',
        'role_id' => $ownerRole->id,
    ]);

    VendorStaff::create([
        'user_id' => $this->owner->id,
        'vendor_id' => $this->vendor->id,
        'position' => StaffPosition::Owner,
        'is_active' => true,
    ]);

    app('vendor.context')->set($this->vendor);
    URL::defaults(['subdomain' => $this->vendor->slug]);

    // Setup Category & Services
    $clinicCat = CategoryService::firstOrCreate(['name' => 'Klinik']);
    $groomingCat = CategoryService::firstOrCreate(['name' => 'Grooming']);
    $hotelCat = CategoryService::firstOrCreate(['name' => 'Pet Hotel']);

    $vsClinic = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $clinicCat->id,
        'status_service' => true,
    ]);
    $vsGrooming = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $groomingCat->id,
        'status_service' => true,
    ]);
    $vsHotel = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $hotelCat->id,
        'status_service' => true,
    ]);

    $this->clinicItem = VendorServiceItem::create([
        'vendor_service_id' => $vsClinic->id,
        'name' => 'Vaksin Rabies & Checkup',
        'price' => 250000,
        'duration' => 30,
    ]);
    $this->groomingItem = VendorServiceItem::create([
        'vendor_service_id' => $vsGrooming->id,
        'name' => 'Full Grooming Kucing',
        'price' => 150000,
        'duration' => 60,
    ]);
    $this->hotelItem = VendorServiceItem::create([
        'vendor_service_id' => $vsHotel->id,
        'name' => 'Deluxe Cat Room Hotel',
        'price' => 200000,
        'duration' => 1440,
    ]);

    $clientRole = Role::firstOrCreate(['name' => 'client']);
    $clientUser = User::factory()->create([
        'name' => 'Budi Santoso',
        'role_id' => $clientRole->id,
    ]);
    $this->client = UserClient::create(['user_id' => $clientUser->id]);

    $this->actingAs($this->owner, 'vendor');
});

/**
 * TC_DSH_001
 * Tampilan Default Header & Status Buka/Tutup Mitra
 */
it('TC_DSH_001: shows dashboard header with vendor name, operational status, and default period', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertStatus(200)
        ->assertSee('Dashboard Owner')
        ->assertSee('PawPaw BSD Clinic')
        ->assertSee('08:00')
        ->assertSee('20:00')
        ->assertSet('datePreset', 'this_month');
});

/**
 * TC_DSH_002
 * Preset Periode Waktu & Granularitas Tren
 */
it('TC_DSH_002: updates date preset and automatically changes trend granularity', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->call('selectDatePreset', 'last_7_days')
        ->assertSet('datePreset', 'last_7_days')
        ->assertSet('trendGranularity', 'daily')
        ->call('selectDatePreset', 'this_year')
        ->assertSet('datePreset', 'this_year')
        ->assertSet('trendGranularity', 'monthly');
});

/**
 * TC_DSH_003
 * Filter Custom Date Range (Rentang Tanggal Manual)
 */
it('TC_DSH_003: applies custom date range filter', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->set('draftStartDate', '2026-09-01')
        ->set('draftEndDate', '2026-09-20')
        ->call('applyCustomDateRange')
        ->assertSet('datePreset', 'custom')
        ->assertSet('customStartDate', '2026-09-01')
        ->assertSet('customEndDate', '2026-09-20');
});

/**
 * TC_DSH_004
 * Validasi Custom Date Range (Tanggal Akhir < Tanggal Mulai)
 */
it('TC_DSH_004: validates custom date range ensuring end date is after or equal to start date', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->set('draftStartDate', '2026-09-25')
        ->set('draftEndDate', '2026-09-20')
        ->call('applyCustomDateRange')
        ->assertHasErrors(['draftEndDate' => 'after_or_equal']);
});

/**
 * TC_DSH_005
 * Kalkulasi Kartu Total Pendapatan
 */
it('TC_DSH_005: calculates total revenue from paid bookings in the selected period', function () {
    // 2 Completed Paid Bookings in current month: 250,000 + 150,000 = 400,000
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-10 10:00:00',
        'time_slot' => 600,
        'status' => 'completed',
    ]);

    BookingGrooming::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->groomingItem->id,
        'booking_date' => '2026-09-12 11:00:00',
        'time_slot' => 660,
        'status' => 'completed',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Total pendapatan')
        ->assertSee('Rp 400.000');
});

/**
 * TC_DSH_006
 * Kalkulasi Kartu Pesanan Selesai
 */
it('TC_DSH_006: counts completed orders across clinic, grooming, and pet hotel', function () {
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-15 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    BookingPetHotel::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->hotelItem->id,
        'start_date' => '2026-09-16 00:00:00',
        'end_date' => '2026-09-18 00:00:00',
        'status' => 'completed',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Pesanan selesai')
        ->assertSee('2 pesanan');
});

/**
 * TC_DSH_007
 * Kalkulasi Kartu Rata-rata Transaksi
 */
it('TC_DSH_007: calculates average transaction value (Total Revenue / Completed Orders)', function () {
    // 2 Completed orders: 250k + 150k = 400k -> Avg: 200k
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-15 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    BookingGrooming::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->groomingItem->id,
        'booking_date' => '2026-09-16 10:00:00',
        'time_slot' => 600,
        'status' => 'completed',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Rata-rata transaksi')
        ->assertSee('Rp 200.000');
});

/**
 * TC_DSH_008
 * Kalkulasi Kartu Tingkat Pembatalan
 */
it('TC_DSH_008: calculates cancellation rate percentage from total bookings', function () {
    // 1 Completed, 1 Cancelled -> 1/2 = 50%
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-15 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-16 10:00:00',
        'time_slot' => 600,
        'status' => 'cancelled',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Tingkat pembatalan')
        ->assertSee('50%');
});

/**
 * TC_DSH_009
 * Tren Pendapatan & Pesanan Chart Data
 */
it('TC_DSH_009: renders revenue and order trends section with granularity option', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Tren pendapatan &amp; pesanan', false)
        ->assertSee('Harian')
        ->assertSee('Mingguan')
        ->assertSee('Bulanan');
});

/**
 * TC_DSH_010
 * Kontribusi Pendapatan per Kategori Layanan
 */
it('TC_DSH_010: displays service contribution breakdown per category', function () {
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-15 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Kontribusi layanan')
        ->assertSee('Klinik');
});

/**
 * TC_DSH_011
 * Top 5 Layanan Terpopuler
 */
it('TC_DSH_011: lists most popular services by completed order frequency', function () {
    BookingGrooming::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->groomingItem->id,
        'booking_date' => '2026-09-10 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Layanan terpopuler')
        ->assertSee('Full Grooming Kucing')
        ->assertSee('1 pesanan');
});

/**
 * TC_DSH_012
 * Tampilan Tabel Transaksi Terkini & State Kosong
 */
it('TC_DSH_012: renders recent transactions table headers or empty state correctly', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->assertSee('Transaksi terkini')
        ->assertSee('Tidak ada transaksi ditemukan')
        ->assertSee('Belum ada data reservasi yang cocok dengan periode atau filter pencarian Anda');
});

/**
 * TC_DSH_013
 * Pencarian Transaksi pada Tabel Terkini
 */
it('TC_DSH_013: filters recent transactions by search query', function () {
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-18 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->set('search', 'Budi Santoso')
        ->assertSee('Budi Santoso')
        ->assertSee('#PP-CLN-0001')
        ->set('search', 'NON_EXISTENT_NAME')
        ->assertDontSee('#PP-CLN-0001')
        ->assertSee('Tidak ada transaksi ditemukan');
});

/**
 * TC_DSH_014
 * Filter Status Pembayaran & Status Pesanan
 */
it('TC_DSH_014: filters transactions by payment status and booking status', function () {
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-18 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-18 10:00:00',
        'time_slot' => 600,
        'status' => 'confirmed',
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard')
        ->set('bookingStatusFilter', 'completed')
        ->assertSee('Selesai')
        ->set('bookingStatusFilter', 'processing')
        ->assertSee('Diproses');
});

/**
 * TC_DSH_015
 * Ekspor Laporan Transaksi ke CSV
 */
it('TC_DSH_015: exports transaction report as streamed CSV download', function () {
    BookingClinic::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->clinicItem->id,
        'booking_date' => '2026-09-18 09:00:00',
        'time_slot' => 540,
        'status' => 'completed',
    ]);

    $component = Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.dashboard.dashboard');

    $response = $component->call('exportReport');

    expect($response->effects['download'])->not->toBeNull()
        ->and($response->effects['download']['name'])->toContain('laporan-transaksi-pawpaw-bsd');
});
