<?php

namespace Tests\Unit\SuperAdmin\Verification;

use App\Enums\VendorVerificationStatus;
use App\Livewire\SuperAdmin\Datatables\VendorVerificationsTable;
use App\Models\Vendor;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class VerificationRulesTest extends IsolatedComponentTestCase
{
    public static function verificationMappings(): array
    {
        return [
            'pending' => [VendorVerificationStatus::Pending->value, 0],
            'approved' => [VendorVerificationStatus::Approved->value, 1],
            'rejected' => [VendorVerificationStatus::Rejected->value, 0],
        ];
    }

    #[DataProvider('verificationMappings')]
    public function test_super_admin_verification_tc_verif_001_fields_map_is_verified_without_database(string $status, int $expected): void
    {
        $vendor = (new Vendor)->setRawAttributes([
            'id' => 7,
            'name' => 'Pawtner Vet Malang',
            'status_verification' => $status,
        ]);
        $fields = (new VendorVerificationsTable)->fields()->fields;
        $this->assertSame($expected, $fields['is_verified']($vendor));
    }

    public function test_super_admin_verification_tc_verif_005_table_exposes_toggle_only_without_direct_reject_action(): void
    {
        $columns = (new VendorVerificationsTable)->columns();
        $fields = array_map(fn ($column): string => $column->field, $columns);

        $this->assertContains('is_verified', $fields);
        $this->assertNotContains('action', $fields);
    }
}
