<?php

namespace Tests\Feature\Vendor\Bookings;

use App\Actions\Admin\Booking\UpdateClinicBookingStatusAction;
use App\Actions\Admin\Booking\UpdateGroomingBookingStatusAction;
use App\Actions\Admin\Booking\UpdatePetHotelBookingStatusAction;
use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Livewire\Admin\Datatables\ClinicBookingsTable;
use App\Livewire\Admin\Datatables\GroomingBookingsTable;
use App\Livewire\Admin\Datatables\PetHotelBookingsTable;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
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

    $clientRole = Role::firstOrCreate(['name' => 'client']);
    $this->clientUser = User::factory()->create([
        'name' => 'Client Amanda',
        'email' => 'client@example.com',
        'phone_number' => '081299990002',
        'role_id' => $clientRole->id,
    ]);
    $this->client = UserClient::create([
        'user_id' => $this->clientUser->id,
        'count_fake_booking' => 0,
    ]);

    $this->categoryGrooming = CategoryService::firstOrCreate(
        ['slug' => 'grooming'],
        ['name' => 'Grooming', 'description' => 'Grooming service']
    );
    $this->vendorServiceGrooming = VendorService::create([
        'vendor_id' => $this->vendor->id,
        'category_service_id' => $this->categoryGrooming->id,
        'status' => true,
    ]);
    $this->groomingItem = VendorServiceItem::create([
        'vendor_service_id' => $this->vendorServiceGrooming->id,
        'name' => 'Basic Grooming Kucing',
        'price' => 100000,
        'duration' => 60,
    ]);

    URL::defaults(['subdomain' => $this->vendor->slug]);
    app('vendor.context')->set($this->vendor);
    $this->actingAs($this->owner, 'vendor');
});

it('confirmed grooming booking only shows Selesai action and does NOT show Batalkan action', function () {
    $booking = BookingGrooming::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->groomingItem->id,
        'booking_date' => '2026-11-15 16:00:00',
        'time_slot' => 960,
        'status' => 'confirmed',
    ]);

    $table = new GroomingBookingsTable();
    $activeActions = collect($table->actions($booking))->filter(fn ($a) => $a->can)->pluck('slot')->all();

    expect($activeActions)->toContain('Selesai')
        ->and($activeActions)->not->toContain('Batalkan');
});

it('pending grooming booking shows Konfirmasi and Tolak actions without Batalkan', function () {
    $booking = BookingGrooming::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->groomingItem->id,
        'booking_date' => '2026-11-15 16:00:00',
        'time_slot' => 960,
        'status' => 'pending',
    ]);

    $table = new GroomingBookingsTable();
    $activeActions = collect($table->actions($booking))->filter(fn ($a) => $a->can)->pluck('slot')->all();

    expect($activeActions)->toContain('Konfirmasi')
        ->and($activeActions)->toContain('Tolak')
        ->and($activeActions)->not->toContain('Batalkan')
        ->and($activeActions)->not->toContain('Selesai');
});

it('clinic and pet hotel confirmed bookings also do not have Batalkan action', function () {
    $clinicBooking = new BookingClinic(['status' => 'confirmed']);
    $petHotelBooking = new BookingPetHotel(['status' => 'confirmed']);

    $clinicTable = new ClinicBookingsTable();
    $petHotelTable = new PetHotelBookingsTable();

    $clinicActions = collect($clinicTable->actions($clinicBooking))->filter(fn ($a) => $a->can)->pluck('slot')->all();
    $petHotelActions = collect($petHotelTable->actions($petHotelBooking))->filter(fn ($a) => $a->can)->pluck('slot')->all();

    expect($clinicActions)->toContain('Selesai')
        ->and($clinicActions)->not->toContain('Batalkan')
        ->and($petHotelActions)->toContain('Selesai')
        ->and($petHotelActions)->not->toContain('Batalkan');
});

it('vendor cannot transition confirmed grooming booking to cancelled via Action', function () {
    $booking = BookingGrooming::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->groomingItem->id,
        'booking_date' => '2026-11-15 16:00:00',
        'time_slot' => 960,
        'status' => 'confirmed',
    ]);

    $this->expectException(ValidationException::class);

    app(UpdateGroomingBookingStatusAction::class)
        ->execute($booking->id, $this->vendor->id, 'cancelled');
});

it('vendor can transition confirmed grooming booking to completed via Action', function () {
    $booking = BookingGrooming::create([
        'user_client_id' => $this->client->id,
        'vendor_service_item_id' => $this->groomingItem->id,
        'booking_date' => '2026-11-15 16:00:00',
        'time_slot' => 960,
        'status' => 'confirmed',
    ]);

    $updated = app(UpdateGroomingBookingStatusAction::class)
        ->execute($booking->id, $this->vendor->id, 'completed');

    expect($updated->status)->toBe('completed');
});
