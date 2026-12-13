<?php

namespace Tests\Feature\SuperAdmin\Transaction;

use App\Livewire\SuperAdmin\Datatables\TransactionsTable;
use App\Models\VendorPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\Fixtures\CreatesSuperAdminData;
use Tests\TestCase;

class SuperAdminTransactionTest extends TestCase
{
    use CreatesSuperAdminData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        $data = $this->superAdminOperationsFixture();
        $this->actingAs($data['admin'], 'web');

        return $data;
    }

    public function test_super_admin_transaction_tc_transc_001_summary_cards_table_columns_and_default_desc_order(): void
    {
        $data = $this->fixture();

        $this->get(route('super_admin.manage_transactions'))
            ->assertOk()
            ->assertSeeInOrder(['Total transaksi', '4', 'Menunggu pembayaran', '1', 'Berhasil', '2', 'Gagal / kedaluwarsa', '1']);

        $this->assertSame(4, VendorPayment::query()->count());
        $this->assertSame(1, VendorPayment::query()->where('status', 'pending')->count());
        $this->assertSame(2, VendorPayment::query()->whereIn('status', ['settlement', 'capture'])->count());
        $this->assertSame(1, VendorPayment::query()->whereIn('status', ['expire', 'cancel', 'deny', 'failure'])->count());

        Livewire::test(TransactionsTable::class)
            ->assertSeeInOrder([
                $data['payments']['settlement']->midtrans_order_id,
                $data['payments']['pending']->midtrans_order_id,
                $data['payments']['capture']->midtrans_order_id,
                $data['payments']['expire']->midtrans_order_id,
            ])
            ->assertSee($data['vendor']->name)
            ->assertSee('IDR 199.000');
    }

    public function test_super_admin_transaction_tc_transc_002_search_order_vendor_and_status_filter(): void
    {
        $data = $this->fixture();

        Livewire::test(TransactionsTable::class)
            ->set('search', $data['payments']['pending']->midtrans_order_id)
            ->assertSee($data['payments']['pending']->midtrans_order_id)
            ->assertDontSee($data['payments']['settlement']->midtrans_order_id)
            ->set('search', $data['vendor']->email)
            ->assertSee($data['payments']['settlement']->midtrans_order_id)
            ->assertDontSee($data['payments']['pending']->midtrans_order_id)
            ->set('search', '')
            ->set('filters.select.status', 'settlement')
            ->assertSee($data['payments']['settlement']->midtrans_order_id)
            ->assertDontSee($data['payments']['pending']->midtrans_order_id)
            ->assertDontSee($data['payments']['expire']->midtrans_order_id)
            ->set('filters.select.status', 'pending')
            ->assertSee($data['payments']['pending']->midtrans_order_id)
            ->assertDontSee($data['payments']['settlement']->midtrans_order_id);
    }

    public function test_super_admin_transaction_tc_transc_003_detail_modal_displays_gateway_payload_and_closes(): void
    {
        $data = $this->fixture();
        $payment = $data['payments']['settlement'];

        Livewire::test('super_admin.manage_transaction.manage-transaction')
            ->call('viewTransaction', $payment->id)
            ->assertSet('showDetailModal', true)
            ->assertSee('Detail transaksi')
            ->assertSee($payment->midtrans_order_id)
            ->assertSee('Settlement')
            ->assertSee($data['vendor']->name)
            ->assertSee($data['vendor']->email)
            ->assertSee('IDR 199.000')
            ->assertSee($payment->midtrans_transaction_id)
            ->assertSee('Data gateway')
            ->assertSee('qris')
            ->assertSee('gopay')
            ->call('closeDetail')
            ->assertSet('showDetailModal', false)
            ->assertSet('selectedTransaction', null);
    }

    public function test_super_admin_transaction_tc_transc_004_empty_search_and_missing_id_return_404(): void
    {
        $data = $this->fixture();

        Livewire::test(TransactionsTable::class)
            ->set('search', 'ORDER-TIDAK-ADA-999')
            ->assertDontSee($data['payments']['settlement']->midtrans_order_id)
            ->assertDontSee($data['payments']['pending']->midtrans_order_id);

        Livewire::test('super_admin.manage_transaction.manage-transaction')
            ->call('viewTransaction', 999999)
            ->assertNotFound();
    }

    public function test_super_admin_transaction_tc_transc_005_transactions_are_read_only_and_preserve_pending_status(): void
    {
        $data = $this->fixture();
        $pending = $data['payments']['pending'];

        $actions = (new TransactionsTable)->actions($pending);
        $this->assertSame(['view'], array_map(fn ($button): string => $button->action, $actions));

        Livewire::test('super_admin.manage_transaction.manage-transaction')
            ->call('viewTransaction', $pending->id)
            ->assertSee('Detail transaksi')
            ->assertSee('Tutup')
            ->assertDontSee('Ubah Status')
            ->assertDontSee('Hapus');

        $this->assertSame('pending', $pending->fresh()->status);

        $this->actingAs($data['owner'], 'web')
            ->get(route('super_admin.manage_transactions'))
            ->assertForbidden();
    }
}
