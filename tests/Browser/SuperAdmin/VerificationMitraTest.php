<?php

namespace Tests\Browser\SuperAdmin;

use Facebook\WebDriver\WebDriverBy;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class VerificationMitraTest extends DuskTestCase
{
    private function openVerification(Browser $browser, array $data): void
    {
        $this->loginAdmin($browser, $data['admin']);
        $browser->visitReady('/super-admin/verification-vendors')
            ->waitForText($data['pendingVendor']['name']);
    }

    private function toggleRowVerification(Browser $browser, string $vendorName): void
    {
        $row = $this->row($browser, $vendorName);
        $toggle = $row->findElement(WebDriverBy::cssSelector('button[role="switch"], input[type="checkbox"]'));
        $toggle->click();
    }

    private function approveViaToggleAndModal(Browser $browser, string $vendorName): void
    {
        $this->toggleRowVerification($browser, $vendorName);
        $browser->waitFor('dialog[open]')
            ->assertSeeIn('dialog[open]', 'Verifikasi Mitra?')
            ->assertSeeIn('dialog[open]', $vendorName)
            ->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Ya, Verifikasi'))
            ->waitForText('Data berhasil diperbarui.')
            ->waitUntilMissing('dialog[open]');
    }

    public function test_super_admin_verification_tc_verif_001_queue_lists_only_pending_with_search_and_filter(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openVerification($browser, $data);
            $this->assertRows($browser, $data['pendingVendor']['name'], 1);
            $this->assertRows($browser, $data['pendingSuspendedVendor']['name'], 1);
            $this->assertRows($browser, $data['vendor']['name'], 0);
            $this->assertRows($browser, $data['rejectedVendor']['name'], 0);

            $search = 'input[wire\\:model\\.live\\.debounce\\.700ms="search"]';
            $browser->type($search, 'Pawtner');
            $this->assertRows($browser, $data['pendingVendor']['name'], 1);
            $this->assertRows($browser, $data['pendingSuspendedVendor']['name'], 0);

            $this->setNativeValue($browser, $search, '');
            $this->assertRows($browser, $data['pendingSuspendedVendor']['name'], 1);

            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.status_subscription"]', 'suspended');
            $this->assertRows($browser, $data['pendingSuspendedVendor']['name'], 1);
            $this->assertRows($browser, $data['pendingVendor']['name'], 0);
        });
    }

    public function test_super_admin_verification_tc_verif_002_toggle_approves_vendor_and_removes_from_queue(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openVerification($browser, $data);
            $this->approveViaToggleAndModal($browser, $data['pendingVendor']['name']);
            $this->assertRows($browser, $data['pendingVendor']['name'], 0);

            $stored = $this->fixture('inspect-super-admin-vendor', (string) $data['pendingVendor']['id']);
            $this->assertSame('approved', $stored['vendor']['status_verification']);
        });
    }

    public function test_super_admin_verification_tc_verif_003_approved_vendor_unlocks_owner_subscription_payment(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $adminBrowser, Browser $ownerBrowser) use ($data): void {
            $this->loginOwner(
                $ownerBrowser,
                ['base' => $data['pendingVendor']['base'], 'owner' => $data['pendingOwner']],
                false,
                '/payment/subscription',
            );
            $ownerBrowser->waitForText('Menunggu verifikasi')->assertSee('Bayar Sekarang');
            $beforeDisabled = (bool) $ownerBrowser->driver->executeScript('const btn=[...document.querySelectorAll("button")].find(b=>b.textContent.includes("Bayar Sekarang"));return Boolean(btn?.disabled);');

            $this->openVerification($adminBrowser, $data);
            $this->approveViaToggleAndModal($adminBrowser, $data['pendingVendor']['name']);
            $this->assertRows($adminBrowser, $data['pendingVendor']['name'], 0);

            $ownerBrowser->visitReady($data['pendingVendor']['base'].'/payment/subscription')
                ->waitForText('Bayar Sekarang')
                ->assertDontSee('Menunggu verifikasi');
            $afterDisabled = (bool) $ownerBrowser->driver->executeScript('const btn=[...document.querySelectorAll("button")].find(b=>b.textContent.includes("Bayar Sekarang"));return Boolean(btn?.disabled);');
            $this->assertFalse($afterDisabled, 'Tombol Bayar Sekarang harus aktif setelah mitra disetujui.');
            $this->assertTrue($beforeDisabled, 'Tombol Bayar Sekarang harus disabled saat status verifikasi mitra masih pending.');
        });
    }

    public function test_super_admin_verification_tc_verif_004_cancel_confirmation_modal_and_empty_search(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openVerification($browser, $data);
            $this->toggleRowVerification($browser, $data['pendingVendor']['name']);
            $browser->waitFor('dialog[open]')
                ->assertSeeIn('dialog[open]', 'Verifikasi Mitra?')
                ->assertSeeIn('dialog[open]', $data['pendingVendor']['name'])
                ->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Batal'))
                ->waitUntilMissing('dialog[open]');

            $stored = $this->fixture('inspect-super-admin-vendor', (string) $data['pendingVendor']['id']);
            $this->assertSame('pending', $stored['vendor']['status_verification']);

            $browser->type('input[wire\\:model\\.live\\.debounce\\.700ms="search"]', 'MitraTidakAda999');
            $this->assertRows($browser, $data['pendingVendor']['name'], 0);
            $this->assertRows($browser, $data['pendingSuspendedVendor']['name'], 0);
        });
    }

    public function test_super_admin_verification_tc_verif_005_missing_id_is_safe_and_rejection_is_performed_in_manage_mitra(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openVerification($browser, $data);
            $browser->assertDontSee('Tolak');
            $result = $this->callLivewire(
                $browser,
                'super-admin.datatables.vendor-verifications-table',
                'onUpdatedToggleable',
                ['999999', 'status_verification', '1'],
            );
            $this->assertSame(200, $result['status']);
            $this->assertSame('pending', $this->fixture('inspect-super-admin-vendor', (string) $data['pendingVendor']['id'])['vendor']['status_verification']);

            $browser->visitReady('/super-admin/manage-vendors')->waitForText($data['pendingVendor']['name']);
            $this->clickRowAction($browser, $data['pendingVendor']['name'], 'Edit');
            $browser->waitFor('dialog[open]')
                ->select('dialog[open] select[wire\\:model="editData.vendor.status_verification"]', 'rejected');
            $this->pressReady($browser, 'Simpan perubahan')
                ->waitForText('Data berhasil diperbarui.')
                ->waitUntilMissing('dialog[open]');

            $this->assertSame('rejected', $this->fixture('inspect-super-admin-vendor', (string) $data['pendingVendor']['id'])['vendor']['status_verification']);
            $browser->visitReady('/super-admin/verification-vendors')->waitForText($data['pendingSuspendedVendor']['name']);
            $this->assertRows($browser, $data['pendingVendor']['name'], 0);
        });
    }
}
