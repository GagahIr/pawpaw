<?php

namespace Tests\Feature\Client\Search;

use App\Models\CategoryService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Http\ClientTestCase;

#[Group('fixed-modules')]
class ClinicSearchTest extends ClientTestCase
{
    public function test_tc_search_001_lists_eligible_clinic_cards_and_count(): void
    {
        $vendor = $this->createVendor(['name' => 'Klinik Sehat', 'address' => 'Jl. Ijen Malang']);
        $this->addService($vendor);
        $this->actingAs($this->client, 'client')->get(route('client.clinic'))
            ->assertOk()->assertSee('Klinik Sehat')->assertSee('Jl. Ijen Malang')
            ->assertSee('Klinik / Medis')->assertSee('Menampilkan 1 dari 1 klinik')
            ->assertSee('Lihat Klinik')->assertSee(route('client.vendor.detail', $vendor->slug), false);
    }

    public static function keywords(): array
    {
        return ['name' => ['Sehat'], 'address' => ['Ijen']];
    }

    #[DataProvider('keywords')]
    public function test_tc_search_002_searches_name_and_address(string $keyword): void
    {
        $this->addService($this->createVendor(['name' => 'Klinik Sehat', 'address' => 'Jl. Ijen Malang']));
        $this->addService($this->createVendor(['name' => 'Klinik Lain', 'address' => 'Jl. Mawar Batu']));
        $this->component('client.list_clinic.list-clinic2')->set('search', $keyword)
            ->assertSee('Klinik Sehat')->assertDontSee('Klinik Lain')
            ->assertSee('Hasil pencarian untuk “'.$keyword.'”');
    }

    public function test_tc_search_003_filters_categories_and_restores_all(): void
    {
        foreach (['Grooming', 'Pet Hotel', 'Clinic'] as $category) {
            $this->addService($this->createVendor(['name' => 'Mitra '.$category]), $category);
        }
        $page = $this->component('client.list_clinic.list-clinic2');
        foreach (['Grooming', 'Pet Hotel'] as $category) {
            $id = CategoryService::where('name', $category)->value('id');
            $page->call('selectCategory', $id)->assertSee('Mitra '.$category)->assertDontSee('Mitra Clinic')
                ->call('selectCategory', null)->assertSee('Mitra Clinic')
                ->assertSee('Mitra Grooming')->assertSee('Mitra Pet Hotel');
        }
    }

    public function test_tc_search_004_renders_empty_state_for_unknown_keyword(): void
    {
        $this->addService($this->createVendor(['name' => 'Klinik Sehat']));
        $this->component('client.list_clinic.list-clinic2')->set('search', 'KlinikAntariksaXYZ999')
            ->assertSee('Klinik belum ditemukan')->assertDontSee('Klinik Sehat');
    }

    public static function ineligibleClinics(): array
    {
        return [
            'pending' => [['status_verification' => 'pending']],
            'rejected' => [['status_verification' => 'rejected']],
            'inactive' => [['status_subscription' => 'inactive']],
            'suspended' => [['status_subscription' => 'suspended']],
            'expired status' => [['status_subscription' => 'expired']],
            'expired date' => [['subscription_expired_at' => '2000-01-01']],
        ];
    }

    #[DataProvider('ineligibleClinics')]
    public function test_tc_search_005_excludes_each_ineligible_clinic(array $attributes): void
    {
        $vendor = $this->createVendor(array_replace(['name' => 'Klinik Pending Test'], $attributes));
        $this->addService($vendor);
        $this->component('client.list_clinic.list-clinic2')->set('search', 'Klinik Pending Test')
            ->assertSee('Klinik belum ditemukan')->assertDontSee('class="clinic-card"', false);
    }
}
