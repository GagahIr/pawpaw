<?php

namespace Tests\Feature\Admin;

use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class GroomingBookingCreatePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_grooming_booking_create_route_uses_the_grooming_path(): void
    {
        $url = route('vendor.admin.booking-grooming.create', ['subdomain' => 'grooming-test']);

        $this->assertStringContainsString('/admin/booking-grooming/create', $url);
        $this->assertStringNotContainsString('/admin/booking-clinic/create', $url);
    }

    public function test_service_selection_is_synced_before_the_form_is_submitted(): void
    {
        $vendor = Vendor::factory()->create();
        app('vendor.context')->set($vendor);
        URL::defaults(['subdomain' => $vendor->slug]);

        Livewire::test('vendor.booking_grooming.create-booking')
            ->assertSeeHtml('wire:model.live="serviceItemId"');
    }
}
