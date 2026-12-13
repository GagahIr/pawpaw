<?php

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'app.domain' => 'localhost',
    ]);

    $this->vendor = Vendor::factory()->create([
        'name' => 'PawPaw Pest Clinic',
        'slug' => 'pawpaw-pest',
        'status_verification' => VendorVerificationStatus::Approved,
        'status_subscription' => VendorSubscriptionStatus::Active,
        'subscription_expired_at' => now()->addDays(30),
    ]);

    $ownerRole = Role::firstOrCreate(['name' => 'owner']);

    $this->ownerUser = User::factory()->create([
        'role_id' => $ownerRole->id,
        'email' => 'pest-owner@pawpaw.com',
    ]);

    VendorStaff::create([
        'vendor_id' => $this->vendor->id,
        'user_id' => $this->ownerUser->id,
        'position' => 'owner',
        'is_active' => true,
    ]);

    $this->actingAs($this->ownerUser, 'vendor');
});

it('renders the owner dashboard component successfully', function () {
    Livewire::withQueryParams(['subdomain' => 'pawpaw-pest'])
        ->test('vendor.dashboard.dashboard')
        ->assertStatus(200)
        ->assertSee('Dashboard Owner');
});

it('can update date preset on dashboard and change trend granularity', function () {
    Livewire::withQueryParams(['subdomain' => 'pawpaw-pest'])
        ->test('vendor.dashboard.dashboard')
        ->assertSet('datePreset', 'this_month')
        ->call('selectDatePreset', 'last_7_days')
        ->assertSet('datePreset', 'last_7_days')
        ->assertSet('trendGranularity', 'daily');
});

it('validates custom date range correctly', function () {
    Livewire::withQueryParams(['subdomain' => 'pawpaw-pest'])
        ->test('vendor.dashboard.dashboard')
        ->set('draftStartDate', '2026-11-20')
        ->set('draftEndDate', '2026-11-10')
        ->call('applyCustomDateRange')
        ->assertHasErrors(['draftEndDate' => 'after_or_equal']);
});
