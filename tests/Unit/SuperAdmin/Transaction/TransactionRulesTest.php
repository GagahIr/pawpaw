<?php

namespace Tests\Unit\SuperAdmin\Transaction;

use App\Livewire\SuperAdmin\Datatables\TransactionsTable;
use App\Models\VendorPayment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class TransactionRulesTest extends IsolatedComponentTestCase
{
    public static function statusColors(): array
    {
        return [
            'settlement' => ['settlement', 'green'],
            'capture' => ['capture', 'green'],
            'pending' => ['pending', 'yellow'],
            'expire' => ['expire', 'zinc'],
            'cancel' => ['cancel', 'zinc'],
            'deny' => ['deny', 'red'],
            'failure' => ['failure', 'red'],
        ];
    }

    #[DataProvider('statusColors')]
    public function test_super_admin_transaction_tc_transc_003_status_color_and_close_detail_are_database_free(string $status, string $expectedColor): void
    {
        $component = $this->unmountedComponent('super_admin.manage_transaction.manage-transaction');
        $this->assertSame($expectedColor, $component->statusColor($status));

        $payment = (new VendorPayment)->setRawAttributes([
            'id' => 11,
            'midtrans_order_id' => 'VENDOR-UNIT-001',
            'status' => $status,
        ]);
        $component->selectedTransaction = $payment;
        $component->showDetailModal = true;
        $component->closeDetail();

        $this->assertFalse($component->showDetailModal);
        $this->assertNull($component->selectedTransaction);
    }

    public function test_super_admin_transaction_tc_transc_005_table_exposes_only_read_only_view_action(): void
    {
        $payment = (new VendorPayment)->setRawAttributes([
            'id' => 42,
            'midtrans_order_id' => 'VENDOR-PENDING-042',
            'status' => 'pending',
        ]);
        $actions = (new TransactionsTable)->actions($payment);

        $this->assertCount(1, $actions);
        $this->assertSame(['view'], array_map(fn ($button): string => $button->action, $actions));
        $this->assertSame('Detail', $actions[0]->slot);
    }
}
