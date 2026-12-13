<?php

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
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
        'name' => 'Kow Services Clinic',
        'slug' => 'kow-services',
        'status_verification' => VendorVerificationStatus::Approved,
        'status_subscription' => VendorSubscriptionStatus::Active,
        'subscription_expired_at' => now()->addDays(30),
    ]);

    $ownerRole = Role::firstOrCreate(['name' => 'owner']);

    $this->ownerUser = User::factory()->create([
        'role_id' => $ownerRole->id,
        'email' => 'service-owner@kow.com',
    ]);

    VendorStaff::create([
        'vendor_id' => $this->vendor->id,
        'user_id' => $this->ownerUser->id,
        'position' => 'owner',
        'is_active' => true,
    ]);

    $this->category = CategoryService::firstOrCreate(['name' => 'Grooming Anabul']);

    app('vendor.context')->set($this->vendor);
    URL::defaults(['subdomain' => $this->vendor->slug]);

    $this->vendorService = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $this->category->id,
        'status_service' => true,
    ]);

    $this->actingAs($this->ownerUser, 'vendor');
});

it('renders vendor services overview and shows category status', function () {
    Livewire::withQueryParams(['subdomain' => 'kow-services'])
        ->test('vendor.services.services')
        ->assertStatus(200)
        ->assertSee('Mitra Services')
        ->assertSee('Grooming Anabul');
});

it('can toggle vendor service active status in overview', function () {
    Livewire::withQueryParams(['subdomain' => 'kow-services'])
        ->test('vendor.services.services')
        ->call('toggleService', $this->category->id);

    expect(VendorService::where('category_service_id', $this->category->id)->value('status_service'))
        ->toBeFalsy();
});

it('renders manage service items page and lists items', function () {
    $item = VendorServiceItem::create([
        'vendor_service_id' => $this->vendorService->id,
        'name' => 'Mandi Jamur & Kutu',
        'price' => 75000,
        'duration' => 45,
        'capacity' => 2,
    ]);

    Livewire::withQueryParams([
        'subdomain' => 'kow-services',
        'categoryServiceId' => $this->category->id,
    ])
        ->test('vendor.services.manage-service')
        ->assertStatus(200)
        ->assertSee('Mandi Jamur & Kutu')
        ->assertSee('75.000');
});

it('can create a new service item via manage-service form', function () {
    Livewire::withQueryParams([
        'subdomain' => 'kow-services',
        'categoryServiceId' => $this->category->id,
    ])
        ->test('vendor.services.manage-service')
        ->set('formData.name', 'Grooming Kutu Lengkap')
        ->set('formData.price', 90000)
        ->set('formData.duration', 60)
        ->set('formData.capacity', 3)
        ->call('save')
        ->assertHasNoErrors();

    expect(VendorServiceItem::where('name', 'Grooming Kutu Lengkap')->exists())->toBeTrue();
});

it('validates service item input fields on manage-service', function () {
    Livewire::withQueryParams([
        'subdomain' => 'kow-services',
        'categoryServiceId' => $this->category->id,
    ])
        ->test('vendor.services.manage-service')
        ->set('formData.name', '')
        ->set('formData.price', -10)
        ->set('formData.duration', 0)
        ->call('save')
        ->assertHasErrors([
            'formData.name' => 'required',
            'formData.price' => 'min',
            'formData.duration' => 'min',
        ]);
});

it('can delete a service item via manage-service', function () {
    $item = VendorServiceItem::create([
        'vendor_service_id' => $this->vendorService->id,
        'name' => 'Potong Kuku Saja',
        'price' => 25000,
        'duration' => 15,
        'capacity' => 1,
    ]);

    Livewire::withQueryParams([
        'subdomain' => 'kow-services',
        'categoryServiceId' => $this->category->id,
    ])
        ->test('vendor.services.manage-service')
        ->call('openDeleteConfirm', $item->id)
        ->call('confirmDelete')
        ->assertHasNoErrors();

    expect(VendorServiceItem::where('id', $item->id)->exists())->toBeFalse();
});
