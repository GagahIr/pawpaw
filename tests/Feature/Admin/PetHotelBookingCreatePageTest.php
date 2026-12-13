<?php

namespace Tests\Feature\Admin;

use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class PetHotelBookingCreatePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pet_hotel_booking_create_route_uses_the_pet_hotel_path(): void
    {
        $url = route('vendor.admin.booking-pet-hotel.create', ['subdomain' => 'pet-hotel-test']);

        $this->assertStringContainsString('/admin/booking-pet-hotel/create', $url);
    }

    public function test_pet_hotel_booking_form_synchronizes_the_selected_service(): void
    {
        $vendor = Vendor::factory()->create();
        app('vendor.context')->set($vendor);
        URL::defaults(['subdomain' => $vendor->slug]);

        Livewire::test('vendor.booking_pet_hotel.create-booking')
            ->assertSee('Tambah Booking Pet Hotel')
            ->assertSeeHtml('wire:model.live="serviceItemId"');
    }
}
