<?php

namespace Tests\Browser\SuperAdmin;

use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ManageMitraTest extends DuskTestCase
{
    private function openMitra(Browser $browser, array $data): void
    {
        $this->loginAdmin($browser, $data['admin']);
        $browser->visitReady('/super-admin/manage-vendors')
            ->waitForText($data['vendor']['name']);
    }

    private function waitForVendorProperty(Browser $browser, string $property, mixed $expected): void
    {
        $browser->waitUsing(10, 100, fn (): bool => $browser->driver->executeScript(
            'const root=[...document.querySelectorAll("["+CSS.escape("wire:id")+"]")].find(el=>JSON.parse(el.getAttribute("wire:snapshot")).memo.name==="super_admin.manage_vendor.manage-vendor");return String(window.Livewire.find(root.getAttribute("wire:id")).get(arguments[0]) ?? "") === String(arguments[1]);',
            [$property, $expected],
        ));
    }

    public function test_super_admin_mitra_tc_mitr_001_list_counts_search_and_filters(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openMitra($browser, $data);
            $rowText = $this->row($browser, $data['vendor']['name'])->getText();
            $this->assertStringContainsString($data['vendor']['contact'], $rowText);
            $this->assertStringContainsString('2', $rowText);
            $this->assertStringContainsString('3', $rowText);

            $search = 'input[wire\\:model\\.live\\.debounce\\.700ms="search"]';
            $browser->type($search, $data['vendor']['name']);
            $this->assertRows($browser, $data['vendor']['name'], 1);
            $this->assertRows($browser, $data['otherVendor']['name'], 0);

            $this->setNativeValue($browser, $search, '');
            $this->assertRows($browser, $data['otherVendor']['name'], 1);

            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.status_verification"]', 'approved');
            $this->setNativeValue($browser, 'select[wire\\:model="filters.select.status_subscription"]', 'active');
            $this->assertRows($browser, $data['vendor']['name'], 1);
            $this->assertRows($browser, $data['otherVendor']['name'], 0);
            $this->assertRows($browser, $data['pendingVendor']['name'], 0);
            $this->assertRows($browser, $data['rejectedVendor']['name'], 0);
        });
    }

    public function test_super_admin_mitra_tc_mitr_002_detail_modal_shows_complete_vendor_configuration(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openMitra($browser, $data);
            $this->clickRowAction($browser, $data['vendor']['name'], 'Detail');
            $browser->waitFor('dialog[open]');
            foreach ([
                'Informasi vendor',
                $data['vendor']['email'],
                $data['vendor']['contact'],
                $data['vendor']['address'],
                '-7.9778, 112.6349',
                $data['vendor']['description'],
                'Staff dan akun pengguna',
                $data['owner']['name'],
                $data['frontOffice']['name'],
                'Layanan dan item layanan',
                $data['primaryService']['itemName'],
                'Rp 150.000',
                'Jam operasional',
                'Senin',
                'Minggu',
                '08:00 - 20:00',
            ] as $expected) {
                $browser->assertSeeIn('dialog[open]', $expected);
            }
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Tutup'))
                ->waitUntilMissing('dialog[open]')
                ->assertMissing('dialog[open]');
        });
    }

    public function test_super_admin_mitra_tc_mitr_003_edit_four_tabs_persists_to_database(): void
    {
        $data = $this->fixture('super-admin-operations');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openMitra($browser, $data);
            $this->clickRowAction($browser, $data['vendor']['name'], 'Edit');
            $browser->waitFor('dialog[open]')->assertSeeIn('dialog[open]', 'Edit mitra');

            // Tab 1: Profil
            $desc = 'Deskripsi baru dari Dusk Super Admin';
            $browser->type('dialog[open] textarea[wire\\:model\\.blur="editData.vendor.description"]', $desc)
                ->click('dialog[open] [data-flux-heading]');
            $this->waitForVendorProperty($browser, 'editData.vendor.description', $desc);

            // Tab 2: Staff & akun (biarkan password kosong)
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Staff & akun'))
                ->waitFor('dialog[open] input[wire\\:model\\.blur="editData.staff.0.name"]')
                ->type('dialog[open] input[wire\\:model\\.blur="editData.staff.0.name"]', 'Owner Updated')
                ->click('dialog[open] [data-flux-heading]');
            $this->waitForVendorProperty($browser, 'editData.staff.0.name', 'Owner Updated');

            // Tab 3: Layanan
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Layanan'))
                ->waitFor('dialog[open] input[wire\\:model\\.blur="editData.services.0.items.0.price"]')
                ->type('dialog[open] input[wire\\:model\\.blur="editData.services.0.items.0.price"]', '125000')
                ->type('dialog[open] input[wire\\:model\\.blur="editData.services.0.items.0.duration"]', '60')
                ->type('dialog[open] input[wire\\:model\\.blur="editData.services.0.items.0.capacity"]', '2')
                ->click('dialog[open] [data-flux-heading]');
            $this->waitForVendorProperty($browser, 'editData.services.0.items.0.capacity', '2');

            // Tab 4: Jam operasional
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Jam operasional'))
                ->waitFor('dialog[open] input[wire\\:model="editData.hours.0.open_time"]');
            $this->setNativeValue($browser, 'dialog[open] input[wire\\:model="editData.hours.0.open_time"]', '08:00');
            $this->setNativeValue($browser, 'dialog[open] input[wire\\:model="editData.hours.0.close_time"]', '18:00');

            $this->pressReady($browser, 'Simpan perubahan')
                ->waitForText('Data berhasil diperbarui.')
                ->waitUntilMissing('dialog[open]');

            $stored = $this->fixture('inspect-super-admin-vendor', (string) $data['vendor']['id'], 'OwnerPass123');
            $this->assertSame($desc, $stored['vendor']['description']);
            $ownerRow = collect($stored['staff'])->firstWhere('name', 'Owner Updated');
            $this->assertNotNull($ownerRow);
            $this->assertTrue($ownerRow['passwordMatchesOriginal']);
            $updatedItem = collect($stored['services'])->flatMap(fn (array $service): array => $service['items'])->firstWhere('price', 125000);
            $this->assertNotNull($updatedItem);
            $this->assertSame(60, $updatedItem['duration']);
            $this->assertSame(2, $updatedItem['capacity']);
            $monday = collect($stored['hours'])->firstWhere('day_of_week', 0);
            $this->assertStringStartsWith('08:00', (string) $monday['open_time']);
            $this->assertStringStartsWith('18:00', (string) $monday['close_time']);
        });
    }

    public static function invalidProfileStaffVariants(): array
    {
        return [
            'empty-name' => ['empty-name'],
            'duplicate-email' => ['duplicate-email'],
            'short-staff-password' => ['short-staff-password'],
        ];
    }

    #[DataProvider('invalidProfileStaffVariants')]
    public function test_super_admin_mitra_tc_mitr_004_invalid_profile_and_staff_preserve_database(string $variant): void
    {
        $data = $this->fixture('super-admin-operations');
        $before = $this->fixture('inspect-super-admin-vendor', (string) $data['vendor']['id'], 'OwnerPass123');
        $this->browse(function (Browser $browser) use ($data, $before, $variant): void {
            $this->openMitra($browser, $data);
            $this->clickRowAction($browser, $data['vendor']['name'], 'Edit');
            $browser->waitFor('dialog[open]');

            if ($variant === 'empty-name') {
                $selector = 'dialog[open] input[wire\\:model\\.blur="editData.vendor.name"]';
                $browser->click($selector)
                    ->keys($selector, [WebDriverKeys::CONTROL, 'a'], WebDriverKeys::BACKSPACE)
                    ->click('dialog[open] [data-flux-heading]');
                $this->waitForVendorProperty($browser, 'editData.vendor.name', '');
            } elseif ($variant === 'duplicate-email') {
                $browser->type('dialog[open] input[wire\\:model\\.blur="editData.vendor.email"]', $data['otherVendor']['email'])
                    ->click('dialog[open] [data-flux-heading]');
                $this->waitForVendorProperty($browser, 'editData.vendor.email', $data['otherVendor']['email']);
            } else {
                $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Staff & akun'))
                    ->waitFor('dialog[open] input[wire\\:model\\.blur="editData.staff.0.password"]')
                    ->type('dialog[open] input[wire\\:model\\.blur="editData.staff.0.password"]', '12345')
                    ->click('dialog[open] [data-flux-heading]');
                $this->waitForVendorProperty($browser, 'editData.staff.0.password', '12345');
            }

            $this->assertSame(200, $this->callLivewire($browser, 'super_admin.manage_vendor.manage-vendor', 'saveVendor')['status']);
            $browser->waitFor('dialog[open] [data-flux-error]:not(.hidden)')
                ->assertVisible('dialog[open] [data-flux-error]:not(.hidden)')
                ->assertVisible('dialog[open]');

            $this->assertSame($before, $this->fixture('inspect-super-admin-vendor', (string) $data['vendor']['id'], 'OwnerPass123'));
        });
    }

    public function test_super_admin_mitra_tc_mitr_005_invalid_service_hour_and_missing_id_404(): void
    {
        $data = $this->fixture('super-admin-operations');
        $before = $this->fixture('inspect-super-admin-vendor', (string) $data['vendor']['id'], 'OwnerPass123');
        $this->browse(function (Browser $browser) use ($data, $before): void {
            $this->openMitra($browser, $data);
            $this->clickRowAction($browser, $data['vendor']['name'], 'Edit');
            $browser->waitFor('dialog[open]');

            // Empty service item name rejected with visible error
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Layanan'))
                ->waitFor('dialog[open] input[wire\\:model\\.blur="editData.services.0.items.0.name"]');
            $nameSelector = 'dialog[open] input[wire\\:model\\.blur="editData.services.0.items.0.name"]';
            $browser->click($nameSelector)
                ->keys($nameSelector, [WebDriverKeys::CONTROL, 'a'], WebDriverKeys::BACKSPACE)
                ->click('dialog[open] [data-flux-heading]');
            $this->waitForVendorProperty($browser, 'editData.services.0.items.0.name', '');
            $this->assertSame(200, $this->callLivewire($browser, 'super_admin.manage_vendor.manage-vendor', 'saveVendor')['status']);
            $browser->waitFor('dialog[open] [data-flux-error]:not(.hidden)')->assertVisible('dialog[open]');

            // Tampered negative price & invalid H:i time sent through real Livewire session are rejected
            $browser->driver->executeScript('const root=[...document.querySelectorAll("["+CSS.escape("wire:id")+"]")].find(el=>JSON.parse(el.getAttribute("wire:snapshot")).memo.name==="super_admin.manage_vendor.manage-vendor");const lw=window.Livewire.find(root.getAttribute("wire:id"));lw.$set("editData.services.0.items.0.name","Valid Item",false);lw.$set("editData.services.0.items.0.price",-100,false);lw.$set("editData.hours.0.open_time","25:99",false);');
            $this->assertSame(200, $this->callLivewire($browser, 'super_admin.manage_vendor.manage-vendor', 'saveVendor')['status']);
            $errors = $browser->driver->executeScript('const root=[...document.querySelectorAll("["+CSS.escape("wire:id")+"]")].find(el=>JSON.parse(el.getAttribute("wire:snapshot")).memo.name==="super_admin.manage_vendor.manage-vendor");return Object.keys(JSON.parse(root.getAttribute("wire:snapshot")).memo.errors || {});');
            $this->assertContains('editData.services.0.items.0.price', $errors);
            $this->assertContains('editData.hours.0.open_time', $errors);
            $browser->assertVisible('dialog[open]');
            $this->assertSame($before, $this->fixture('inspect-super-admin-vendor', (string) $data['vendor']['id'], 'OwnerPass123'));

            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Batal'))
                ->waitUntilMissing('dialog[open]');

            $this->assertSame(404, $this->callLivewire($browser, 'super_admin.manage_vendor.manage-vendor', 'viewVendor', [999999])['status']);
            $this->assertSame(404, $this->callLivewire($browser, 'super_admin.manage_vendor.manage-vendor', 'editVendor', [999999])['status']);
        });
    }
}
