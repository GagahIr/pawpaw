<?php

namespace Tests\Feature\Admin;

use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class ClinicBookingCreatePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_clinic_booking_create_route_uses_the_clinic_path(): void
    {
        $url = route('vendor.admin.booking-clinic.create', ['subdomain' => 'clinic-test']);

        $this->assertStringContainsString('/admin/booking-clinic/create', $url);
    }

    public function test_clinic_booking_form_synchronizes_the_selected_service(): void
    {
        $vendor = Vendor::factory()->create();
        app('vendor.context')->set($vendor);
        URL::defaults(['subdomain' => $vendor->slug]);

        Livewire::test('vendor.booking_clinic.create-booking')
            ->assertSee('Tambah Booking Klinik')
            ->assertSeeHtml('wire:model.live="serviceItemId"');
    }
}
