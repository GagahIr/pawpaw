<?php

namespace Tests\Browser\SuperAdmin;

use Facebook\WebDriver\WebDriverBy;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class ManageTransactionsTest extends DuskTestCase
{
    private function openTransactions(Browser $browser, array $data): void
    {
        $this->loginAdmin($browser, $data['admin']);
        $browser->visitReady('/super-admin/manage-transactions')
            ->waitForText($data['payments']['settlement']['midtrans_order_id']);
    }

    public function test_super_admin_transaction_tc_transc_001_summary_cards_and_table_order(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openTransactions($browser, $data);
            $cards = $browser->driver->executeScript('return [...document.querySelectorAll("[data-flux-card]")].slice(0, 4).map(el => el.innerText.replace(/\s+/g, " ").trim());');
            $this->assertSame([
                'Total transaksi 4',
                'Menunggu pembayaran 1',
                'Berhasil 2',
                'Gagal / kedaluwarsa 1',
            ], $cards);
            $firstOrder = $browser->driver->executeScript('return [...document.querySelectorAll("tbody tr")].map(r => r.innerText).find(t => t.includes("VENDOR-"));');
            $this->assertStringContainsString($data['payments']['settlement']['midtrans_order_id'], (string) $firstOrder);
        });
    }

    public function test_super_admin_transaction_tc_transc_002_search_and_status_filter(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openTransactions($browser, $data);
            $search = 'input[wire\\:model\\.live\\.debounce\\.700ms="search"]';
            $browser->type($search, $data['payments']['pending']['midtrans_order_id']);
            $this->assertRows($browser, $data['payments']['pending']['midtrans_order_id'], 1);
            $this->assertRows($browser, $data['payments']['settlement']['midtrans_order_id'], 0);

            $this->setNativeValue($browser, $search, '');
            $this->assertRows($browser, $data['payments']['settlement']['midtrans_order_id'], 1);

            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.status"]', 'settlement');
            $this->assertRows($browser, $data['payments']['settlement']['midtrans_order_id'], 1);
            $this->assertRows($browser, $data['payments']['pending']['midtrans_order_id'], 0);
            $this->assertRows($browser, $data['payments']['expire']['midtrans_order_id'], 0);
        });
    }

    public function test_super_admin_transaction_tc_transc_003_detail_modal_shows_gateway_json_and_closes(): void
    {
        $data = $this->fixture('super-admin-operations');
        $payment = $data['payments']['settlement'];
        $this->browse(function (Browser $browser) use ($data, $payment): void {
            $this->openTransactions($browser, $data);
            $this->clickRowAction($browser, $payment['midtrans_order_id'], 'Detail');
            $browser->waitFor('dialog[open]');
            foreach ([
                'Detail transaksi',
                $payment['midtrans_order_id'],
                'Settlement',
                $payment['vendor_name'],
                $payment['vendor_email'],
                'IDR 199.000',
                $payment['midtrans_transaction_id'],
                'Data gateway',
                'qris',
                'gopay',
            ] as $expected) {
                $browser->assertSeeIn('dialog[open]', $expected);
            }
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Tutup'))
                ->waitUntilMissing('dialog[open]')
                ->assertMissing('dialog[open]');
        });
    }

    public function test_super_admin_transaction_tc_transc_004_empty_search_and_missing_id_return_404(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openTransactions($browser, $data);
            $browser->type('input[wire\\:model\\.live\\.debounce\\.700ms="search"]', 'ORDER-TIDAK-ADA-999');
            $this->assertRows($browser, $data['payments']['settlement']['midtrans_order_id'], 0);
            $this->assertRows($browser, $data['payments']['pending']['midtrans_order_id'], 0);

            $result = $this->callLivewire($browser, 'super_admin.manage_transaction.manage-transaction', 'viewTransaction', [999999]);
            $this->assertSame(404, $result['status']);
        });
    }

    public function test_super_admin_transaction_tc_transc_005_table_and_detail_modal_are_read_only(): void
    {
        $data = $this->fixture('super-admin-operations');
        $pending = $data['payments']['pending'];
        $this->browse(function (Browser $browser) use ($data, $pending): void {
            $this->openTransactions($browser, $data);
            $buttons = $this->row($browser, $pending['midtrans_order_id'])
                ->findElements(WebDriverBy::xpath('.//button'));
            $labels = array_values(array_filter(array_map(fn ($button): string => trim($button->getText()), $buttons)));
            $this->assertSame(['Detail'], $labels);

            $this->clickRowAction($browser, $pending['midtrans_order_id'], 'Detail');
            $browser->waitFor('dialog[open]')
                ->assertSeeIn('dialog[open]', 'Tutup')
                ->assertDontSeeIn('dialog[open]', 'Ubah Status')
                ->assertDontSeeIn('dialog[open]', 'Hapus');
        });
    }
}
