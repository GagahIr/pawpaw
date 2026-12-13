<?php

use App\Models\BookingClinic;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClient;
use App\Models\Vendor;
use App\Models\VendorService;
use App\Models\VendorServiceItem;

/*
 * ASSUMPTION: semua model di atas punya factory, dan relasinya:
 *   BookingClinic -> userClient -> user
 *   BookingClinic -> vendorServiceItem -> vendorService (vendor_id)
 * Sesuaikan nama kolom/factory bila berbeda.
 */

/**
 * Membuat booking clinic lengkap beserta relasinya untuk vendor tertentu.
 */
function makeClinicBooking(Vendor $vendor, array $attributes = [], array $customer = [], array $item = []): BookingClinic
{
    $user = makeUserWithRole(array_merge([
        'name' => 'Budi Santoso',
        'phone_number' => fake()->unique()->numerify('08##########'),
    ], $customer));

    $userClient = UserClient::factory()->create(['user_id' => $user->id]);

    $service = VendorService::factory()->create(['vendor_id' => $vendor->id]);

    $serviceItem = VendorServiceItem::factory()->create(array_merge([
        'vendor_service_id' => $service->id,
        'name' => 'Vaksinasi Rabies',
    ], $item));

    return BookingClinic::factory()->create(array_merge([
        'user_client_id' => $userClient->id,
        'vendor_service_item_id' => $serviceItem->id,
        'status' => 'pending',
        'booking_date' => '2026-11-05',
        'time_slot' => 540, // 09:00
    ], $attributes));
}

/**
 * Menggantikan binding 'vendor.context' agar datasource() dan action
 * bekerja untuk vendor yang diinginkan.
 * ASSUMPTION: hanya method id() yang dipakai komponen/action.
 */
function bindVendorContext(Vendor $vendor): void
{
    app('vendor.context')->set($vendor);
}

/**
 * Login sebagai admin milik vendor dan set vendor context.
 * ASSUMPTION: factory User punya state admin() dan relasi ke vendor
 * disimpan lewat kolom vendor_id. Sesuaikan dengan sistem auth Anda.
 */
function actingAsVendorAdmin(Vendor $vendor): User
{
    $vendor->update([
        'status_verification' => \App\Enums\VendorVerificationStatus::Approved,
        'status_subscription' => \App\Enums\VendorSubscriptionStatus::Active,
        'subscription_expired_at' => now()->addMonth(),
    ]);

    $role = Role::firstOrCreate(['name' => 'owner']);

    $admin = User::factory()->create([
        'role_id' => $role->id,
    ]);

    \App\Models\VendorStaff::firstOrCreate([
        'user_id' => $admin->id,
        'vendor_id' => $vendor->id,
    ], [
        'position' => \App\Enums\StaffPosition::Owner,
    ]);

    \Illuminate\Support\Facades\URL::defaults(['subdomain' => $vendor->slug]);

    test()->actingAs($admin, 'vendor');
    bindVendorContext($vendor);

    return $admin;
}

function makeUserWithRole(array $attributes = []): User
{
    $role = Role::firstOrCreate(['name' => 'client']);

    return User::factory()->create(array_merge(['role_id' => $role->id], $attributes));
}
