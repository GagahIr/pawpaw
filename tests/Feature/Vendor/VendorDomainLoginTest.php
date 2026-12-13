<?php

namespace Tests\Feature\Vendor;

use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VendorDomainLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_domain_page_can_be_rendered(): void
    {
        $response = $this->get('/vendor-domain');

        $response->assertStatus(200);
        $response->assertSee('Masuk ke Akun');
        $response->assertSee('Nama Mitra');
        $response->assertSee('Masuk');
    }

    public function test_vendor_login_alias_can_be_rendered(): void
    {
        $response = $this->get('/vendor-login');

        $response->assertStatus(200);
        $response->assertSee('Nama Mitra');
    }

    public function test_validation_fails_when_vendor_name_is_empty(): void
    {
        Livewire::test('vendor.auth.domain')
            ->set('vendor_name', '')
            ->call('submit')
            ->assertHasErrors(['vendor_name']);
    }

    public function test_redirects_to_vendor_subdomain_login_on_submit(): void
    {
        Vendor::factory()->create([
            'name' => 'klinik-gagah',
            'slug' => 'klinik-gagah',
        ]);

        Livewire::test('vendor.auth.domain')
            ->set('vendor_name', 'klinik-gagah')
            ->call('submit')
            ->assertRedirect(route('vendor.login', ['subdomain' => 'klinik-gagah']));
    }

    public function test_converts_spaces_and_uppercase_to_slug(): void
    {
        Vendor::factory()->create([
            'name' => 'Klinik Gagah',
            'slug' => 'klinik-gagah',
        ]);

        Livewire::test('vendor.auth.domain')
            ->set('vendor_name', 'Klinik Gagah')
            ->call('submit')
            ->assertRedirect(route('vendor.login', ['subdomain' => 'klinik-gagah']));
    }

    public function test_matches_existing_vendor_in_database(): void
    {
        Vendor::factory()->create([
            'name' => 'Klinik Hewan Gagah',
            'slug' => 'klinik-gagah',
        ]);

        Livewire::test('vendor.auth.domain')
            ->set('vendor_name', 'Klinik Hewan Gagah')
            ->call('submit')
            ->assertRedirect(route('vendor.login', ['subdomain' => 'klinik-gagah']));
    }
}
