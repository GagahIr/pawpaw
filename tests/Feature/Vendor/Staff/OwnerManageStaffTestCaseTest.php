<?php

namespace Tests\Feature\Vendor\Staff;

use App\Actions\Admin\ManageStaff\CreateManageStaffAction;
use App\Actions\Admin\ManageStaff\DeleteManageStaffAction;
use App\Actions\Admin\ManageStaff\UpdateManageStaffAction;
use App\Enums\StaffPosition;
use App\Enums\SystemMessage;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOperatingHour;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'app.domain' => 'localhost',
    ]);

    $this->vendor = Vendor::factory()->create([
        'name' => 'PawPaw BSD Clinic',
        'slug' => 'pawpaw-bsd',
        'status_verification' => VendorVerificationStatus::Approved->value,
        'status_subscription' => VendorSubscriptionStatus::Active->value,
        'subscription_expired_at' => now()->addMonth(),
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
        'name' => 'Owner Amanda',
        'email' => 'owner@pawpaw-bsd.com',
        'phone_number' => '081299990001',
        'password' => bcrypt('password123'),
        'role_id' => $ownerRole->id,
    ]);

    $this->ownerStaff = VendorStaff::create([
        'vendor_id' => $this->vendor->id,
        'user_id' => $this->owner->id,
        'position' => StaffPosition::Owner,
    ]);

    URL::defaults(['subdomain' => $this->vendor->slug]);
    app('vendor.context')->set($this->vendor);
    $this->actingAs($this->owner, 'vendor');
});

/**
 * TC_STAFF_001
 * Memuat Tampilan Kelola Staff (Empty State)
 */
it('TC_STAFF_001: shows default manage staff view with empty state', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->assertSee('Kelola Staff')
        ->assertSee('+ Tambah Staff Front Office')
        ->assertSee('Belum ada staff Front Office');
});

/**
 * TC_STAFF_002
 * Membuka Form Tambah Staff
 */
it('TC_STAFF_002: opens add staff form when clicking add staff button', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->assertSet('showForm', false)
        ->call('toggleForm')
        ->assertSet('showForm', true)
        ->assertSee('Tutup Form')
        ->assertSee('Nama Lengkap')
        ->assertSee('Email')
        ->assertSee('Nomor Telepon')
        ->assertSee('Password')
        ->assertSee('Simpan')
        ->assertSee('Batal');
});

/**
 * TC_STAFF_003
 * Menutup Form dengan Tombol Tutup Form
 */
it('TC_STAFF_003: closes form and reverts header button when toggled off', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->call('toggleForm')
        ->assertSet('showForm', false)
        ->assertSee('+ Tambah Staff Front Office');
});

/**
 * TC_STAFF_004
 * Membatalkan Pengisian dengan Tombol Batal
 */
it('TC_STAFF_004: cancels form input and resets form data via toggleForm', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->set('formData.name', 'Input Parsial')
        ->set('formData.email', 'partial@test.com')
        ->call('toggleForm')
        ->assertSet('showForm', false)
        ->assertSet('formData.name', '')
        ->assertSet('formData.email', '');
});

/**
 * TC_STAFF_005
 * Toggle Show/Hide Password
 */
it('TC_STAFF_005: password field has viewable attribute for toggling password visibility', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->assertSee('viewable', false);
});

/**
 * TC_STAFF_006
 * Tambah Staff - Data Lengkap & Valid
 */
it('TC_STAFF_006: successfully adds new front office staff with full valid data', function () {
    Role::firstOrCreate(['name' => 'front_office']);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->set('formData.name', 'Budi Santoso')
        ->set('formData.email', 'budi.frontoffice@pawpaw.com')
        ->set('formData.phone_number', '+628123456789')
        ->set('formData.password', 'Password@123')
        ->set('formData.position', 'front_office')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSee('Budi Santoso')
        ->assertSee('budi.frontoffice@pawpaw.com');

    expect(User::where('email', 'budi.frontoffice@pawpaw.com')->exists())->toBeTrue()
        ->and(VendorStaff::where('vendor_id', $this->vendor->id)->where('position', StaffPosition::FrontOffice)->exists())->toBeTrue();
});

/**
 * TC_STAFF_007
 * Validasi Field Wajib Kosong
 */
it('TC_STAFF_007: validates mandatory fields when left empty', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->set('formData.name', '')
        ->set('formData.email', '')
        ->set('formData.phone_number', '')
        ->set('formData.password', '')
        ->call('save')
        ->assertHasErrors([
            'formData.name' => 'required',
            'formData.email' => 'required',
            'formData.phone_number' => 'required',
            'formData.password' => 'required',
        ]);
});

/**
 * TC_STAFF_008
 * Validasi Format Email Tidak Valid
 */
it('TC_STAFF_008: validates invalid email format', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->set('formData.name', 'Budi Santoso')
        ->set('formData.email', 'budisantoso-invalid-email')
        ->set('formData.phone_number', '+628123456789')
        ->set('formData.password', 'Password@123')
        ->call('save')
        ->assertHasErrors(['formData.email' => 'email']);
});

/**
 * TC_STAFF_009
 * Validasi Email Duplikat
 */
it('TC_STAFF_009: validates duplicate email already registered in system', function () {
    $role = Role::firstOrCreate(['name' => 'front_office']);
    User::factory()->create([
        'email' => 'existing.staff@pawpaw.com',
        'role_id' => $role->id,
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->set('formData.name', 'Budi Santoso')
        ->set('formData.email', 'existing.staff@pawpaw.com')
        ->set('formData.phone_number', '+628123456789')
        ->set('formData.password', 'Password@123')
        ->call('save')
        ->assertHasErrors(['formData.email' => 'unique']);
});

/**
 * TC_STAFF_010
 * Validasi Panjang Minimum Password
 */
it('TC_STAFF_010: validates minimum password length of 8 characters', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->set('formData.name', 'Budi Santoso')
        ->set('formData.email', 'budi.frontoffice@pawpaw.com')
        ->set('formData.phone_number', '+628123456789')
        ->set('formData.password', 'Pass1')
        ->call('save')
        ->assertHasErrors(['formData.password' => 'min']);
});

/**
 * TC_STAFF_011
 * Validasi Format Nomor Telepon
 */
it('TC_STAFF_011: validates phone number format', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->set('showForm', true)
        ->set('formData.name', 'Budi Santoso')
        ->set('formData.email', 'budi.frontoffice@pawpaw.com')
        ->set('formData.phone_number', '')
        ->set('formData.password', 'Password@123')
        ->call('save')
        ->assertHasErrors(['formData.phone_number']);
});

/**
 * TC_STAFF_012
 * Verifikasi Data Staff Baru di Tabel
 */
it('TC_STAFF_012: renders newly added staff data in table columns accurately', function () {
    $frontOfficeRole = Role::firstOrCreate(['name' => 'front_office']);
    $staffUser = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi.frontoffice@pawpaw.com',
        'phone_number' => '+628123456789',
        'role_id' => $frontOfficeRole->id,
    ]);

    VendorStaff::create([
        'vendor_id' => $this->vendor->id,
        'user_id' => $staffUser->id,
        'position' => StaffPosition::FrontOffice,
    ]);

    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->assertSee('Budi Santoso')
        ->assertSee('budi.frontoffice@pawpaw.com')
        ->assertSee('+628123456789')
        ->assertSee('FrontOffice');
});
