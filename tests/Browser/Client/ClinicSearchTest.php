<?php

namespace Tests\Browser\Client;

use Facebook\WebDriver\WebDriverBy;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ClinicSearchTest extends DuskTestCase
{
    public function test_client_search_tc_search_001_cards_and_clinic_details(): void
    {
        $data = $this->fixture('search');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/clinic')->type('#clinic-search', $data['keyword'])->waitForText('Menampilkan 3 dari 3 klinik')->assertElementsCount('.clinic-card', 3);
            $browser->assertSee($data['names']['Clinic'])->assertSee('Jl. Ijen '.$data['keyword'])->assertSee('Klinik / Medis')->assertSee('Lihat Klinik');
            $browser->driver->findElement(WebDriverBy::xpath('//a[contains(@class,"clinic-card") and contains(.,'.json_encode($data['names']['Clinic']).')]'))->click();
            $browser->waitForText($data['names']['Clinic'])->assertPathBeginsWith('/clinic/');
        });
    }

    public static function searchFields(): array
    {
        return ['name' => ['name'], 'address' => ['address']];
    }

    #[DataProvider('searchFields')]
    public function test_client_search_tc_search_002_search_matches_name_or_address(string $field): void
    {
        $data = $this->fixture('search');
        $this->browse(function (Browser $browser) use ($data, $field): void {
            $this->loginClient($browser, $data);
            $keyword = $field === 'name' ? $data['names']['Clinic'] : 'Ijen '.$data['keyword'];
            $browser->visitReady('/clinic')->type('#clinic-search', $keyword)->waitForTextIn('.clinic-search-summary', $keyword)->assertSeeIn('.clinic-search-summary', 'Hasil pencarian untuk')->assertElementsCount('.clinic-card', $field === 'name' ? 1 : 3)->assertSee($data['names']['Clinic']);
        });
    }

    public function test_client_search_tc_search_003_category_filters_and_reset(): void
    {
        $data = $this->fixture('search');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/clinic')->type('#clinic-search', $data['keyword'])->waitForText('Menampilkan 3 dari 3 klinik');
            foreach (['Grooming', 'Pet Hotel'] as $category) {
                $browser->press($category)->waitUsing(10, 100, fn () => count($browser->elements('.clinic-card')) === 1)->assertSeeIn('.clinic-card', $data['names'][$category]);
                $browser->press('Semua')->waitUsing(10, 100, fn () => count($browser->elements('.clinic-card')) === 3)->assertElementsCount('.clinic-card', 3);
            }
        });
    }

    public function test_client_search_tc_search_004_missing_keyword_has_no_cards(): void
    {
        $data = $this->fixture('search');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/clinic')->type('#clinic-search', 'KlinikAntariksaXYZ999')->waitForText('Klinik belum ditemukan')->assertElementsCount('.clinic-card', 0);
        });
    }

    public function test_client_search_tc_search_005_ineligible_clinics_are_hidden(): void
    {
        $data = $this->fixture('search');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/clinic');
            foreach ($data['hidden'] as $name) {
                $browser->type('#clinic-search', $name)->waitForTextIn('.clinic-search-summary', $name)->assertSeeIn('.clinic-search-summary', 'Hasil pencarian untuk')->waitForText('Klinik belum ditemukan')->assertElementsCount('.clinic-card', 0);
            }
        });
    }

    public function test_client_search_tc_search_005_expired_status_is_hidden(): void
    {
        $data = $this->fixture('search', 'expired-status');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $name = end($data['hidden']);
            $browser->visitReady('/clinic')->type('#clinic-search', $name)
                ->waitForTextIn('.clinic-search-summary', $name)->assertSeeIn('.clinic-search-summary', 'Hasil pencarian untuk')->waitForText('Klinik belum ditemukan')
                ->assertElementsCount('.clinic-card', 0);
        });
    }
}
