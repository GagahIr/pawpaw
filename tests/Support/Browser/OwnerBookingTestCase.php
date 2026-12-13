<?php

namespace Tests\Support\Browser;

use Facebook\WebDriver\WebDriverBy;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

abstract class OwnerBookingTestCase extends DuskTestCase
{
    protected const string CODE = '';

    protected const string PATH = '';

    protected const string COMPONENT = '';

    private function openBookings(Browser $browser, array $data): void
    {
        $this->loginOwner($browser, $data);
        $browser->visitReady($data['base'].'/admin/'.static::PATH)->waitForText('Amanda Pending');
    }

    private function savedStatus(array $data, string $state): string
    {
        $records = $this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['records'][static::CODE];
        $record = collect($records)->firstWhere('id', $data['records'][static::CODE][$state]['id']);
        $this->assertNotNull($record);

        return $record['status'];
    }

    public function test_tc_book_001_list_search_filters_and_date_range(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openBookings($browser, $data);
            $search = $browser->driver->executeScript('const input=[...document.querySelectorAll("input")].find(el=>el.getAttributeNames().some(a=>a.startsWith("wire:model")&&el.getAttribute(a)==="search"));const attr=input.getAttributeNames().find(a=>a.startsWith("wire:model"));return "input["+CSS.escape(attr)+"=search]";');
            $browser->type($search, 'Amanda');
            $this->assertRows($browser, 'Bima Confirmed', 0);
            $this->assertRows($browser, 'Amanda Pending', 1);
            $browser->type($search, 'Prioritas Owner');
            $this->assertRows($browser, 'Bima Confirmed', 1);
            $this->setNativeValue($browser, $search, '');
            $this->assertRows($browser, 'Amanda Pending', 1);
            $this->assertRows($browser, 'Bima Confirmed', 1);
            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.status"]', 'pending');
            $this->assertRows($browser, 'Bima Confirmed', 0);
            if (static::CODE === 'HTL') {
                $this->assertStringContainsString('2 malam', $this->row($browser, 'Amanda Pending')->getText());
            }
            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.status"]', '');
            $this->assertRows($browser, 'Bima Confirmed', 1);
            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.vendor_service_item_id"]', (string) $data['items'][static::CODE][1]);
            $this->assertRows($browser, 'Amanda Pending', 0);
            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.vendor_service_item_id"]', (string) $data['items'][static::CODE][0]);
            $this->assertRows($browser, 'Amanda Pending', 1);
            $field = static::CODE === 'HTL' ? 'start_date' : 'booking_date';
            $browser->click('#input_'.$field)->waitFor('.flatpickr-calendar.open');
            $date = new \DateTimeImmutable($data['pendingDate']);
            $browser->type('.flatpickr-calendar.open .cur-year', $date->format('Y'))->keys('.flatpickr-calendar.open .cur-year', '{TAB}')->select('.flatpickr-calendar.open .flatpickr-monthDropdown-months', (string) ((int) $date->format('m') - 1));
            $dayXpath = WebDriverBy::xpath('//*[contains(@class,"flatpickr-calendar") and contains(@class,"open")]//*[contains(@class,"flatpickr-day") and not(contains(@class,"prevMonthDay")) and not(contains(@class,"nextMonthDay")) and normalize-space(.)='.json_encode($date->format('j')).']');
            $browser->driver->findElement($dayXpath)->click();
            $browser->driver->findElement($dayXpath)->click();
            $browser->click($search);
            $this->assertRows($browser, 'Amanda Pending', 1);
            $this->assertRows($browser, 'Bima Confirmed', 0);
        });
    }

    public function test_tc_book_001_sidebar_badge_counts_only_pending(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openBookings($browser, $data);
            $browser->assertSeeIn('a[href$="/admin/'.static::PATH.'"] [data-flux-navlist-badge]', '1');
        });
    }

    public function test_tc_book_002_accept_complete_client_status_and_pending_badge(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $owner, Browser $client) use ($data): void {
            $this->openBookings($owner, $data);
            $this->clickRowAction($owner, 'Amanda Pending', 'Konfirmasi');
            $owner->waitForText('Status booking berhasil diperbarui.');
            $owner->waitUsing(10, 100, fn () => str_contains($this->row($owner, 'Amanda Pending')->getText(), 'Dikonfirmasi'));
            $this->assertSame('confirmed', $this->savedStatus($data, 'pending'));
            $this->loginClient($client, $data['records'][static::CODE]['pending']);
            $client->visit('/my-bookings')->waitForText('Dikonfirmasi')->assertSee('Dikonfirmasi');
            $this->clickRowAction($owner, 'Amanda Pending', 'Selesai');
            $owner->waitUsing(10, 100, fn () => str_contains($this->row($owner, 'Amanda Pending')->getText(), 'Selesai'));
            $this->assertSame('completed', $this->savedStatus($data, 'pending'));
            $client->refresh()->click('[role="tab"][wire\\:click*="history"]')->waitForText('Selesai')->assertSee('Selesai');
            $owner->refresh()->waitForText('Amanda Pending')->assertMissing('a[href$="/admin/'.static::PATH.'"] [data-flux-navlist-badge]');
        });
    }

    public function test_tc_book_003_reject_pending_updates_client_history(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $owner, Browser $client) use ($data): void {
            $this->openBookings($owner, $data);
            $this->clickRowAction($owner, 'Amanda Pending', 'Tolak');
            $owner->waitUsing(10, 100, fn () => str_contains($this->row($owner, 'Amanda Pending')->getText(), 'Ditolak'));
            $this->assertSame('rejected', $this->savedStatus($data, 'pending'));
            $this->assertCount(0, $this->row($owner, 'Amanda Pending')->findElements(WebDriverBy::xpath('.//button[normalize-space(.)="Konfirmasi"]')));
            $this->loginClient($client, $data['records'][static::CODE]['pending']);
            $client->visit('/my-bookings')->click('[role="tab"][wire\\:click*="history"]')->waitForText('Ditolak klinik')->assertSee('Ditolak klinik');
        });
    }

    public function test_tc_book_004_whatsapp_opens_new_tab_and_no_show_is_persisted(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openBookings($browser, $data);
            // Only the external WhatsApp destination is replaced; PawPaw still builds the URL and handles the click.
            $browser->script('const original=window.open;window.open=(url,...args)=>{if(String(url).startsWith("https://wa.me/")){window.__pawpawWhatsApp=String(url);return original.call(window,"about:blank",...args);}return original.call(window,url,...args);};');
            $initial = $browser->driver->getWindowHandles();
            $button = $this->row($browser, 'Bima Confirmed')->findElement(WebDriverBy::xpath('.//button[starts-with(@aria-label,"Hubungi via") or contains(.,"Hubungi via")]'));
            $button->click();
            $browser->waitUsing(10, 100, fn () => count($browser->driver->getWindowHandles()) === count($initial) + 1);
            $this->assertSame('https://wa.me/62'.substr($data['records'][static::CODE]['confirmed']['phone'], 1), $browser->driver->executeScript('return window.__pawpawWhatsApp;'));
            $popup = array_values(array_diff($browser->driver->getWindowHandles(), $initial))[0];
            $browser->driver->switchTo()->window($popup);
            $this->assertSame('about:blank', $browser->driver->getCurrentURL());
            $browser->driver->close();
            $browser->driver->switchTo()->window($initial[0]);
            $this->clickRowAction($browser, 'Bima Confirmed', 'Tidak Hadir');
            $browser->waitUsing(10, 100, fn () => str_contains($this->row($browser, 'Bima Confirmed')->getText(), 'Tidak Hadir'));
            $this->assertSame('no_show', $this->savedStatus($data, 'confirmed'));
        });
    }

    public function test_tc_book_005_final_states_have_no_actions_and_illegal_transitions_are_rejected(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openBookings($browser, $data);
            foreach (['completed' => 'Citra Completed', 'cancelled' => 'Eka Cancelled'] as $state => $name) {
                $this->assertCount(0, $this->row($browser, $name)->findElements(WebDriverBy::xpath('.//button[normalize-space(.)="Konfirmasi" or normalize-space(.)="Tolak" or normalize-space(.)="Selesai" or normalize-space(.)="Tidak Hadir"]')));
                $this->assertSame(200, $this->callLivewire($browser, 'admin.datatables.'.static::COMPONENT, 'updateBookingStatus', [$data['records'][static::CODE][$state]['id'], 'confirmed'])['status']);
                $this->assertSame($state, $this->savedStatus($data, $state));
            }
        });
    }

    public function test_tc_book_005_other_vendor_booking_returns_404_and_stays_pending(): void
    {
        $data = $this->fixture('owner-workflows');
        $other = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data, $other): void {
            $this->openBookings($browser, $data);
            $this->assertSame(404, $this->callLivewire($browser, 'admin.datatables.'.static::COMPONENT, 'updateBookingStatus', [$other['records'][static::CODE]['pending']['id'], 'confirmed'])['status']);
            $this->assertSame('pending', $this->savedStatus($other, 'pending'));
        });
    }
}
