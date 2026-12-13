<?php

namespace Tests\Feature\Shared;

use App\Models\CategoryService;
use App\Models\Vendor;
use App\Models\VendorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_landing_page_introduces_services_without_search_or_clinic_cards(): void
    {
        $this->createVendorWithService('Klinik Tidak Ditampilkan');

        $response = $this->withoutVite()->get(route('landing_page'));
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($document);

        $response->assertOk()->assertDontSee('Klinik Tidak Ditampilkan')->assertDontSee('Lihat mitra')->assertDontSee('Pencarian dari halaman ini');
        $this->assertCount(0, $xpath->query('//form[@role="search"] | //input[@type="search"] | //section[@id="clinics"]'));
        $this->assertCount(1, $xpath->query('//h1'));
        $this->assertCount(8, $xpath->query('//details[@name="landing-faq"]/summary'));
        $this->assertCount(1, $xpath->query('//header//a[@href="'.route('client.login').'"]'));
        $this->assertCount(1, $xpath->query('//header//a[@href="'.route('vendor.register').'"]'));
    }

    public function test_landing_service_information_escapes_category_names(): void
    {
        CategoryService::create(['name' => '<script>alert(1)</script>']);

        $response = $this->withoutVite()->get(route('landing_page'));

        $response->assertOk()->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_guest_search_preserves_the_destination_for_login(): void
    {
        $destination = route('client.clinic', ['q' => 'Malang']);

        $response = $this->get($destination);

        $response->assertRedirect(route('client.login'))->assertSessionHas('url.intended', $destination);
    }

    public function test_shared_footer_resolves_category_filters_without_page_data(): void
    {
        $grooming = CategoryService::create(['name' => 'Grooming']);
        $clinic = CategoryService::create(['name' => 'Clinic']);
        $hotel = CategoryService::create(['name' => 'Pet Hotel']);

        $html = view('components.client.components.clinic-footer')->render();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($document);
        $links = $xpath->query('//nav[@aria-label="Layanan PawPaw"]/a');

        $this->assertCount(3, $links);
        foreach ([$clinic, $grooming, $hotel] as $index => $category) {
            $this->assertSame(route('client.clinic', ['layanan' => $category->id]), $links->item($index)->getAttribute('href'));
        }
        $this->assertStringContainsString(route('landing_page').'#faq', $html);
        $this->assertStringContainsString(route('vendor.domain'), $html);
    }

    public function test_shared_footer_handles_an_empty_service_catalog(): void
    {
        $html = view('components.client.components.clinic-footer')->render();

        $this->assertStringContainsString('Lihat semua layanan', $html);
        $this->assertStringNotContainsString('layanan=', $html);
    }

    private function createVendorWithService(string $name, array $attributes = [], bool $activeService = true): Vendor
    {
        $category = CategoryService::firstOrCreate(['name' => 'Clinic']);
        $vendor = Vendor::factory()->create(array_replace([
            'name' => $name,
            'status_verification' => 'approved',
            'status_subscription' => 'active',
            'subscription_expired_at' => now()->addDays(30),
        ], $attributes));
        VendorService::factory()->create([
            'vendor_id' => $vendor->id,
            'category_service_id' => $category->id,
            'status_service' => $activeService,
        ]);

        return $vendor;
    }
}
