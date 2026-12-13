<?php

namespace Tests\Browser\Client;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class BookingHistoryTest extends DuskTestCase
{
    private function cardAction(Browser $browser, string $name, string $action): void
    {
        $card = $browser->driver->findElement(WebDriverBy::xpath('//*[contains(concat(" ",normalize-space(@class)," ")," reservation-card ") and contains(.,'.json_encode($name).')]'));
        $card->findElement(WebDriverBy::xpath('.//button[@aria-label='.json_encode($action).' or normalize-space(.)='.json_encode($action).']'))->click();
    }

    public function test_client_history_tc_history_001_active_pending_and_confirmed_cards(): void
    {
        $data = $this->fixture('history');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/my-bookings')->waitFor('.reservation-card')->assertElementsCount('.reservation-card', 5)->assertSee('Konsultasi Pending')->assertSee('Menunggu konfirmasi')->assertSee('Konsultasi Confirmed')->assertSee('Dikonfirmasi')->assertSee($data['vendor'])->assertSee('150.000')->assertSee('10:00');
        });
    }

    public static function historyPages(): array
    {
        return ['operational-my-bookings' => ['/my-bookings', true], 'supplemental-history-route' => ['/history', false]];
    }

    #[DataProvider('historyPages')]
    public function test_client_history_tc_history_002_history_includes_expired(string $path, bool $switchTab): void
    {
        $data = $this->fixture('history');
        $this->browse(function (Browser $browser) use ($data, $path, $switchTab): void {
            $this->loginClient($browser, $data);
            $browser->visitReady($path);
            if ($switchTab) {
                $browser->click('[role="tab"][wire\\:click*="history"]');
            }
            foreach (['Riwayat completed', 'Riwayat cancelled', 'Riwayat rejected', 'Riwayat Kedaluwarsa'] as $name) {
                $browser->waitForText($name)->assertSee($name);
            }
            $browser->assertSee('Kedaluwarsa')->assertDontSee('Konsultasi Pending');
        });
    }

    public function test_client_history_tc_history_003_detail_modal_shows_booking_and_closes(): void
    {
        $data = $this->fixture('history');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/my-bookings')->waitFor('.reservation-card');
            $this->cardAction($browser, 'Konsultasi Pending', 'Detail reservasi');
            $browser->waitFor('dialog[open]');
            foreach ([$data['vendor'], 'Konsultasi Pending', 'Clinic', '150.000', '10:00', 'akan segera memeriksa dan mengonfirmasi reservasi Anda.'] as $text) {
                $browser->assertSeeIn('dialog[open]', $text);
            }
            $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::ESCAPE);
            $browser->waitUntilMissing('dialog[open]')->assertMissing('dialog[open]');
        });
    }

    public function test_client_history_tc_history_004_combined_filters_and_ordering(): void
    {
        $data = $this->fixture('history');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/my-bookings')->type('input[type="search"]', $data['vendor'])->press('Menunggu')->click('summary');
            $browser->select($this->fieldSelector($browser, 'Jenis layanan'), 'grooming');
            $this->selectBookingDate($browser, 'dateFrom', 'Jadwal dari', $data['from']);
            $this->selectBookingDate($browser, 'dateTo', 'Jadwal sampai', $data['to']);
            $browser->select($this->fieldSelector($browser, 'Urutkan'), 'soonest')->waitForText('4 aktif')->assertElementsCount('.reservation-card', 2)->assertSee('Mandi Bulu');
            $earliest = $browser->text('.reservation-card-schedule');
            $browser->select($this->fieldSelector($browser, 'Urutkan'), 'latest');
            $browser->waitUsing(10, 100, fn () => $browser->text('.reservation-card:last-child .reservation-card-schedule') === $earliest)->assertSeeIn('.reservation-card:last-child', 'Mandi Bulu');
        });
    }

    public function test_client_history_tc_history_005_cancel_pending_persists_in_database_and_history(): void
    {
        $data = $this->fixture('history');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/my-bookings')->waitFor('.reservation-card');
            $this->cardAction($browser, 'Konsultasi Pending', 'Batalkan');
            $browser->waitForText('Batalkan reservasi?')->press('Ya, batalkan')->waitForText('Reservasi dibatalkan.')->assertDontSee('Konsultasi Pending');
            $this->assertSame('cancelled', DB::table('bookings_clinic')->where('id', $data['pendingId'])->value('status'));
            $browser->click('[role="tab"][wire\\:click*="history"]')->waitForText('Konsultasi Pending')->assertSee('Dibatalkan')->refresh()->waitFor('.reservation-card')->click('[role="tab"][wire\\:click*="history"]')->waitForText('Konsultasi Pending')->assertSee('Dibatalkan');
        });
    }

    public function test_client_history_tc_history_006_confirmed_booking_has_no_cancel_action(): void
    {
        $data = $this->fixture('history');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginClient($browser, $data);
            $browser->visitReady('/my-bookings')->waitForText('Konsultasi Confirmed');
            $buttons = $browser->driver->findElements(WebDriverBy::xpath('//*[contains(concat(" ",@class," ")," reservation-card ") and contains(.,"Konsultasi Confirmed")]//button[normalize-space(.)="Batalkan"]'));
            $this->assertCount(0, $buttons);
        });
    }
}
