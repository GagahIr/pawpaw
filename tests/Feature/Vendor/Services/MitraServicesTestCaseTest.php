<?php

use App\Actions\Admin\VendorServiceItem\CreateVendorServiceItem;
use App\Actions\Admin\VendorServiceItem\DeleteVendorServiceItem;
use App\Actions\Admin\VendorServiceItem\UpdateVendorServiceItem;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Livewire\Admin\Datatables\VendorServiceItemsTable;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use App\Models\VendorStaff;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'app.domain' => 'localhost',
    ]);

    $this->vendor = Vendor::factory()->create([
        'name' => 'PawPaw Mitra Clinic',
        'slug' => 'pawpaw-mitra',
        'status_verification' => VendorVerificationStatus::Approved,
        'status_subscription' => VendorSubscriptionStatus::Active,
        'subscription_expired_at' => now()->addDays(30),
    ]);

    $ownerRole = Role::firstOrCreate(['name' => 'owner']);

    $this->ownerUser = User::factory()->create([
        'role_id' => $ownerRole->id,
        'email' => 'owner@pawpawmitra.test',
    ]);

    VendorStaff::create([
        'vendor_id' => $this->vendor->id,
        'user_id' => $this->ownerUser->id,
        'position' => 'owner',
        'is_active' => true,
    ]);

    $this->categories = collect(['Grooming', 'Pet Hotel', 'Clinic'])->map(function ($name) {
        return CategoryService::firstOrCreate(['name' => $name]);
    });

    app('vendor.context')->set($this->vendor);
    URL::defaults(['subdomain' => $this->vendor->slug]);

    $this->actingAs($this->ownerUser, 'vendor');
});

/**
 * TC_OPS_001
 * Tampilan Default Halaman Vendor Services
 * Verifikasi tampilan default daftar layanan dalam kondisi nonaktif
 */
it('TC_OPS_001: shows default vendor services list with toggle off and inactive badge', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.services.services')
        ->assertStatus(200)
        ->assertSee('Mitra Services')
        ->assertSee('Kelola layanan yang tersedia untuk mitra Anda')
        ->assertSee('Grooming')
        ->assertSee('Pet Hotel')
        ->assertSee('Clinic')
        ->assertSee('Nonaktif')
        ->assertSee('Aktifkan untuk kelola');
});

/**
 * TC_OPS_002
 * Mengaktifkan Layanan (Toggle ON)
 * Memverifikasi toggle layanan dapat diaktifkan dan mengubah status menjadi Aktif
 */
it('TC_OPS_002: can toggle service ON to make it active and show manage button', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.services.services')
        ->call('toggleService', $grooming->id)
        ->assertSee('Aktif')
        ->assertSee('Kelola Item Service');

    expect((bool) VendorService::where('category_service_id', $grooming->id)->value('status_service'))
        ->toBeTrue();
});

/**
 * TC_OPS_003
 * Menonaktifkan Layanan (Toggle OFF)
 * Memverifikasi penonaktifan layanan yang sebelumnya aktif
 */
it('TC_OPS_003: can toggle service OFF to revert back to inactive', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.services.services')
        ->assertSee('Aktif')
        ->assertSee('Kelola Item Service')
        ->call('toggleService', $grooming->id)
        ->assertSee('Nonaktif')
        ->assertSee('Aktifkan untuk kelola');

    expect((bool) VendorService::where('category_service_id', $grooming->id)->value('status_service'))
        ->toBeFalse();
});

/**
 * TC_OPS_004
 * Navigasi ke Halaman Kelola Item Service
 * Memverifikasi tombol Kelola Item Service mengarahkan ke halaman item service terkait
 */
it('TC_OPS_004: provides URL navigation to manage service items page', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    $expectedUrl = route('vendor.admin.services.manage', [
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.services.services')
        ->assertSee($expectedUrl);

    $this->get($expectedUrl)
        ->assertStatus(200)
        ->assertSee('Grooming - Item Service')
        ->assertSee('Tambah Item');
});

/**
 * TC_OPS_005
 * Navigasi Breadcrumb Kembali ke Services
 * Memverifikasi link Kembali ke Services mengarahkan kembali ke halaman utama layanan
 */
it('TC_OPS_005: breadcrumb links back to vendor services main page', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    $backUrl = route('vendor.admin.services', ['subdomain' => $this->vendor->slug]);

    Livewire::withQueryParams([
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ])
        ->test('vendor.services.manage-service')
        ->assertSee('Kembali ke Services')
        ->assertSee($backUrl);

    $this->get($backUrl)
        ->assertStatus(200)
        ->assertSee('Mitra Services');
});

/**
 * TC_OPS_006
 * Tampilan Empty State Tabel Item Service
 * Memverifikasi tampilan tabel saat belum ada item service yang dibuat
 */
it('TC_OPS_006: shows empty state when no service items are created', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    Livewire::test(VendorServiceItemsTable::class, ['categoryServiceId' => $grooming->id])
        ->assertStatus(200)
        ->assertSee('Nama layanan')
        ->assertSee('Harga')
        ->assertSee('Durasi')
        ->assertSee('Kapasitas')
        ->assertSee('Aksi')
        ->assertSee('No records found');
});

/**
 * TC_OPS_007
 * Membuka Modal Tambah Item Service Baru
 * Memverifikasi tombol + Tambah Item membuka modal dialog formulir
 */
it('TC_OPS_007: opens modal dialog for adding new service item', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    Livewire::withQueryParams([
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ])
        ->test('vendor.services.manage-service')
        ->assertSet('showForm', false)
        ->call('openForm')
        ->assertSet('showForm', true)
        ->assertSet('editingId', null)
        ->assertSee('Tambah Item Service Baru')
        ->assertSee('Nama Item')
        ->assertSee('Harga (Rp)')
        ->assertSee('Durasi (menit)')
        ->assertSee('Kapasitas (opsional)')
        ->assertSee('Simpan')
        ->assertSee('Batal');
});

/**
 * TC_OPS_008
 * Menutup Modal via Icon X / Tombol Batal
 * Memverifikasi modal dapat ditutup tanpa menyimpan data
 */
it('TC_OPS_008: closes modal without saving data via closeForm', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    Livewire::withQueryParams([
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ])
        ->test('vendor.services.manage-service')
        ->call('openForm')
        ->set('formData.name', 'Temporary Name')
        ->call('closeForm')
        ->assertSet('showForm', false)
        ->assertSet('formData.name', '');

    expect(VendorServiceItem::where('name', 'Temporary Name')->exists())->toBeFalse();
});

/**
 * TC_OPS_009
 * Tambah Item Service - Data Lengkap & Valid
 * Memverifikasi penambahan item service baru dengan semua field mandatory & opsional
 */
it('TC_OPS_009: successfully adds item service with complete and valid data', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    Livewire::withQueryParams([
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ])
        ->test('vendor.services.manage-service')
        ->call('openForm')
        ->set('formData.name', 'Basic Grooming')
        ->set('formData.price', 100000)
        ->set('formData.duration', 60)
        ->set('formData.capacity', 5)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);

    $savedItem = VendorServiceItem::where('name', 'Basic Grooming')->first();
    expect($savedItem)->not->toBeNull()
        ->and((int) $savedItem->price)->toBe(100000)
        ->and((int) $savedItem->duration)->toBe(60)
        ->and((int) $savedItem->capacity)->toBe(5);
});

/**
 * TC_OPS_010
 * Tambah Item Service Tanpa Field Opsional
 * Memverifikasi pembuatan item service saat kapasitas dikosongkan
 */
it('TC_OPS_010: successfully adds item service without optional capacity field', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    Livewire::withQueryParams([
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ])
        ->test('vendor.services.manage-service')
        ->call('openForm')
        ->set('formData.name', 'Express Grooming')
        ->set('formData.price', 75000)
        ->set('formData.duration', 30)
        ->set('formData.capacity', '')
        ->call('save')
        ->assertHasNoErrors();

    $item = VendorServiceItem::where('name', 'Express Grooming')->first();
    expect($item)->not->toBeNull()
        ->and($item->capacity)->toBeNull();

    Livewire::test(VendorServiceItemsTable::class, ['categoryServiceId' => $grooming->id])
        ->assertSee('Express Grooming')
        ->assertSee('-');
});

/**
 * TC_OPS_011
 * Validasi Field Mandatory Kosong
 * Memverifikasi pesan validasi saat field wajib tidak diisi
 */
it('TC_OPS_011: displays validation errors when mandatory fields are empty', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    Livewire::withQueryParams([
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ])
        ->test('vendor.services.manage-service')
        ->call('openForm')
        ->set('formData.name', '')
        ->set('formData.price', '')
        ->set('formData.duration', '')
        ->call('save')
        ->assertHasErrors([
            'formData.name' => 'required',
            'formData.price' => 'required',
            'formData.duration' => 'required',
        ]);
});

/**
 * TC_OPS_012
 * Validasi Input Numerik (Harga & Durasi)
 * Memverifikasi field Harga dan Durasi menolak nilai non-numerik atau non-positif
 */
it('TC_OPS_012: validates numeric and positive constraints for price and duration', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    Livewire::withQueryParams([
        'subdomain' => $this->vendor->slug,
        'categoryServiceId' => $grooming->id,
    ])
        ->test('vendor.services.manage-service')
        ->call('openForm')
        ->set('formData.name', 'Invalid Price Service')
        ->set('formData.price', -50000)
        ->set('formData.duration', 0)
        ->call('save')
        ->assertHasErrors([
            'formData.price' => 'min',
            'formData.duration' => 'min',
        ]);
});

/**
 * TC_OPS_013
 * Fitur Pencarian Item Service (Search Bar)
 * Memverifikasi fungsi pencarian pada daftar item service berdasarkan kata kunci
 */
it('TC_OPS_013: filters service items by search keyword', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    $vendorService = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    VendorServiceItem::create([
        'vendor_service_id' => $vendorService->id,
        'name' => 'Basic Grooming Kucing',
        'price' => 80000,
        'duration' => 45,
    ]);

    VendorServiceItem::create([
        'vendor_service_id' => $vendorService->id,
        'name' => 'Spa Deluxe Anjing',
        'price' => 150000,
        'duration' => 90,
    ]);

    Livewire::test(VendorServiceItemsTable::class, ['categoryServiceId' => $grooming->id])
        ->set('search', 'Basic')
        ->assertSee('Basic Grooming Kucing')
        ->assertDontSee('Spa Deluxe Anjing');
});

/**
 * TC_OPS_014
 * Fitur Sorting Kolom Tabel
 * Memverifikasi fungsi sorting pada header kolom
 */
it('TC_OPS_014: sorts service items table by name and price ascending and descending', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    $vendorService = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    VendorServiceItem::create([
        'vendor_service_id' => $vendorService->id,
        'name' => 'Alpha Grooming',
        'price' => 120000,
        'duration' => 60,
    ]);

    VendorServiceItem::create([
        'vendor_service_id' => $vendorService->id,
        'name' => 'Zeta Grooming',
        'price' => 50000,
        'duration' => 30,
    ]);

    Livewire::test(VendorServiceItemsTable::class, ['categoryServiceId' => $grooming->id])
        ->call('sortBy', 'name', 'asc')
        ->assertSeeInOrder(['Alpha Grooming', 'Zeta Grooming'])
        ->call('sortBy', 'name', 'desc')
        ->assertSeeInOrder(['Zeta Grooming', 'Alpha Grooming'])
        ->call('sortBy', 'price', 'asc')
        ->assertSeeInOrder(['Zeta Grooming', 'Alpha Grooming']);
});

/**
 * TC_OPS_015
 * Pengaturan Pagination Per Halaman
 * Memverifikasi dropdown jumlah data per halaman
 */
it('TC_OPS_015: paginates service items correctly based on perPage setting', function () {
    $grooming = $this->categories->firstWhere('name', 'Grooming');

    $vendorService = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $grooming->id,
        'status_service' => true,
    ]);

    for ($i = 1; $i <= 15; $i++) {
        VendorServiceItem::create([
            'vendor_service_id' => $vendorService->id,
            'name' => sprintf('Service Item %02d', $i),
            'price' => 50000 + ($i * 1000),
            'duration' => 30,
        ]);
    }

    Livewire::test(VendorServiceItemsTable::class, ['categoryServiceId' => $grooming->id])
        ->set('setUp.footer.perPage', 10)
        ->assertSee('Service Item 01')
        ->assertSee('Service Item 10')
        ->assertDontSee('Service Item 11')
        ->set('setUp.footer.perPage', 25)
        ->assertSee('Service Item 15');
});
