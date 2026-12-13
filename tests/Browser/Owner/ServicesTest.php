<?php

namespace Tests\Browser\Owner;

use Facebook\WebDriver\WebDriverBy;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ServicesTest extends DuskTestCase
{
    private function manage(Browser $browser, array $data): void
    {
        $this->loginOwner($browser, $data);
        $browser->visitReady($data['base'].'/admin/services/'.$data['services']['Grooming']['categoryId'].'/manage')->waitForText('Tambah Item');
    }

    private function fillItem(Browser $browser, string $name, string $price, string $duration): void
    {
        $browser->type('input[placeholder="Contoh: Basic Grooming"]', $name)->type('input[placeholder="100000"]', $price)->type('input[placeholder="60"]', $duration)->click('input[placeholder="Contoh: Basic Grooming"]');
    }

    private function toggleGrooming(Browser $browser): void
    {
        $browser->driver->findElement(WebDriverBy::xpath('//*[@data-flux-card][.//*[normalize-space(.)="Grooming"]]//*[@role="switch"]'))->click();
    }

    public function test_owner_services_tc_serv_001_toggle_category_changes_client_booking_choices(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $owner, Browser $client) use ($data): void {
            $this->loginOwner($owner, $data);
            $owner->visitReady($data['base'].'/admin/services')->waitFor('[role="switch"]');
            $this->toggleGrooming($owner);
            $owner->waitForText('Nonaktif')->assertSee('Nonaktif');
            $this->openClientBooking($client, $data);
            $client->assertMissing('button[wire\\:click="selectService('.$data['services']['Grooming']['id'].')"]');
            $services = $this->fixture('inspect-owner-management', (string) $data['vendorId'])['services'];
            $this->assertFalse((bool) collect($services)->firstWhere('id', $data['services']['Grooming']['id'])['status_service']);
            $this->toggleGrooming($owner);
            $owner->waitUntilMissing('[data-flux-card] button[disabled]');
            $client->refresh()->waitFor('button[wire\\:click="selectService('.$data['services']['Grooming']['id'].')"]')->assertVisible('button[wire\\:click="selectService('.$data['services']['Grooming']['id'].')"]');
            $this->assertTrue((bool) collect($this->fixture('inspect-owner-management', (string) $data['vendorId'])['services'])->firstWhere('id', $data['services']['Grooming']['id'])['status_service']);
        });
    }

    public function test_owner_services_tc_serv_002_create_item_updates_database_and_client_views(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $owner, Browser $client) use ($data): void {
            $this->manage($owner, $data);
            $owner->press('Tambah Item')->waitFor('dialog[open]');
            $this->fillItem($owner, 'Full Grooming Kucing', '120000', '60');
            $owner->press('Simpan')->waitForText('Data berhasil ditambahkan.')->waitUntilMissing('dialog[open]');
            $this->assertRows($owner, 'Full Grooming Kucing', 1);
            $items = collect($this->fixture('inspect-owner-management', (string) $data['vendorId'])['items'])->where('name', 'Full Grooming Kucing')->values();
            $this->assertCount(1, $items);
            $this->assertSame(120000, $items[0]['price']);
            $this->assertSame(60, $items[0]['duration']);
            $this->openClientBooking($client, $data, 'Grooming');
            $client->waitForText('Full Grooming Kucing')->assertSee('Full Grooming Kucing')->visitReady('/clinic/'.$data['slug'])->scrollIntoView('.clinic-service-card-peach')->waitForText('Full Grooming Kucing')->assertSee('Full Grooming Kucing');
        });
    }

    public function test_owner_services_tc_serv_003_edit_and_confirmed_soft_delete(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->manage($browser, $data);
            $this->clickRowAction($browser, 'Grooming Prioritas Owner', 'Edit');
            $browser->waitFor('dialog[open]')->assertSeeIn('dialog[open]', 'Edit Item Service');
            $this->fillItem($browser, 'Full Grooming VIP', '150000', '90');
            $browser->press('Simpan')->waitForText('Data berhasil diperbarui.')->waitUntilMissing('dialog[open]');
            $this->assertRows($browser, 'Full Grooming VIP', 1);
            $item = collect($this->fixture('inspect-owner-management', (string) $data['vendorId'])['items'])->firstWhere('id', $data['services']['Grooming']['itemId']);
            $this->assertSame('Full Grooming VIP', $item['name']);
            $this->assertSame(150000, $item['price']);
            $this->assertSame(90, $item['duration']);
            $this->assertNull($item['deleted_at']);
            $browser->click('[wire\\:click*="openDeleteConfirm"]')->waitFor('dialog[open]')->assertSeeIn('dialog[open]', 'Hapus Item Service?')->press('Ya, Hapus')->waitForText('Data berhasil dihapus.');
            $this->assertRows($browser, 'Full Grooming VIP', 0);
            $item = collect($this->fixture('inspect-owner-management', (string) $data['vendorId'])['items'])->firstWhere('id', $data['services']['Grooming']['itemId']);
            $this->assertNotNull($item);
            $this->assertNotNull($item['deleted_at']);
        });
    }

    public static function invalidItems(): array
    {
        return ['empty' => [false], 'zero' => [true]];
    }

    #[DataProvider('invalidItems')]
    public function test_owner_services_tc_serv_004_invalid_item_is_not_persisted(bool $zero): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data, $zero): void {
            $this->manage($browser, $data);
            $browser->press('Tambah Item')->waitFor('dialog[open]');
            if ($zero) {
                $this->fillItem($browser, 'Tes Item', '0', '0');
            }
            $this->assertSame(200, $this->callLivewire($browser, 'vendor.services.manage-service', 'save')['status']);
            $browser->waitForText($zero ? 'Harga minimal 1' : 'Nama item harus diisi')->assertSee($zero ? 'Durasi minimal 1 menit' : 'Durasi harus diisi');
            $this->assertCount(3, $this->fixture('inspect-owner-management', (string) $data['vendorId'])['items']);
        });
    }

    public function test_owner_services_tc_serv_005_unknown_category_returns_404(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $browser->visitReady($data['base'].'/admin/services/999999/manage')->assertPathIs('/admin/services/999999/manage');
            $this->assertSame(404, $browser->driver->executeScript('return performance.getEntriesByType("navigation")[0].responseStatus;'));
        });
    }

    public function test_owner_services_tc_serv_005_front_office_cannot_toggle_category(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data, true);
            $browser->visitReady($data['base'].'/admin/services')->assertMissing('[role="switch"]');
            $this->assertSame(403, $this->callLivewire($browser, 'vendor.services.services', 'toggleService', [$data['services']['Grooming']['categoryId']])['status']);
            $this->assertTrue((bool) collect($this->fixture('inspect-owner-management', (string) $data['vendorId'])['services'])->firstWhere('id', $data['services']['Grooming']['id'])['status_service']);
        });
    }
}
