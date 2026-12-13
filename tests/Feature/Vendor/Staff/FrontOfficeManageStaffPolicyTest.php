<?php

namespace Tests\Feature\Vendor\Staff;

use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOperatingHour;
use App\Models\VendorStaff;
use Illuminate\Auth\Access\AuthorizationException;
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

    $this->frontOfficeRole = Role::firstOrCreate(['name' => 'front_office']);
    $this->frontOfficeUser = User::factory()->create([
        'name' => 'Staff Front Office',
        'email' => 'fo@pawpaw-bsd.com',
        'phone_number' => '081299990002',
        'password' => bcrypt('password123'),
        'role_id' => $this->frontOfficeRole->id,
    ]);

    $this->frontOfficeStaff = VendorStaff::create([
        'vendor_id' => $this->vendor->id,
        'user_id' => $this->frontOfficeUser->id,
        'position' => StaffPosition::FrontOffice,
    ]);

    URL::defaults(['subdomain' => $this->vendor->slug]);
    app('vendor.context')->set($this->vendor);
    $this->actingAs($this->frontOfficeUser, 'vendor');
});

it('front office can view staff list but cannot see add button or action column', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->assertSee('Kelola Staff')
        ->assertSee('Staff Front Office')
        ->assertDontSee('+ Tambah Staff Front Office')
        ->assertDontSee('Aksi');
});

it('front office cannot toggle add form and gets forbidden status', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->call('toggleForm')
        ->assertStatus(403);
});

it('front office cannot edit staff and gets forbidden status', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->call('edit', $this->frontOfficeStaff->id)
        ->assertStatus(403);
});

it('front office cannot delete staff and gets forbidden status', function () {
    Livewire::withQueryParams(['subdomain' => $this->vendor->slug])
        ->test('vendor.manage_staff.manage')
        ->call('confirmDelete', $this->frontOfficeStaff->id)
        ->assertStatus(403);
});
