<?php

namespace Tests\Browser\SuperAdmin;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ManageUsersTest extends DuskTestCase
{
    private function openUsers(Browser $browser, array $data): void
    {
        $this->loginAdmin($browser, $data['admin']);
        $browser->visitReady('/super-admin/manage-users')->waitForText($data['client']['name']);
    }

    private function fillAccount(Browser $browser, array $data, string $type = 'client'): string
    {
        $email = 'budi-'.$data['suffix'].'@example.test';
        foreach (['Nama' => 'Budi Client Baru', 'Username' => 'budi_'.$data['suffix'], 'Email' => $email, 'Telepon' => '08123450001', 'Password' => 'Passw0rd123'] as $label => $value) {
            $this->typeLabel($browser, $label, $value);
        }
        if ($type === 'staff') {
            $browser->select($this->fieldSelector($browser, 'Tipe akun'), 'staff');
            $browser->select($this->fieldSelector($browser, 'Vendor'), (string) $data['vendor']['id']);
            $browser->select($this->fieldSelector($browser, 'Role'), (string) $data['staff']['role_id']);
            $browser->select($this->fieldSelector($browser, 'Posisi'), 'front_office');
        }

        return $email;
    }

    public function test_super_admin_users_tc_user_001_list_search_filter_and_staff_details(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openUsers($browser, $data);
            $this->assertRows($browser, $data['admin']['email'], 0);
            $browser->type('input[wire\\:model\\.live\\.debounce\\.700ms="search"]', 'Amanda');
            $this->assertRows($browser, $data['staff']['name'], 0);
            $this->setNativeValue($browser, 'input[wire\\:model\\.live\\.debounce\\.700ms="search"]', '');
            $browser->type('input[wire\\:model="filters.input_text.email"]', $data['staff']['email']);
            $this->assertRows($browser, $data['client']['name'], 0);
            $this->clickRowAction($browser, $data['staff']['name'], 'Detail');
            $browser->waitFor('dialog[open]');
            foreach ([$data['staff']['name'], $data['staff']['email'], $data['staff']['username'], $data['staff']['phone_number'], $data['vendor']['name'], 'front_office', 'Staff vendor'] as $value) {
                $browser->assertSeeIn('dialog[open]', $value);
            }
        });
    }

    public static function accountTypes(): array
    {
        return ['client' => ['client'], 'staff' => ['staff']];
    }

    #[DataProvider('accountTypes')]
    public function test_super_admin_users_tc_user_002_creates_hashed_account_and_relations(string $type): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data, $type): void {
            $this->openUsers($browser, $data);
            $browser->press('Tambah akun')->waitFor('dialog[open]');
            $email = $this->fillAccount($browser, $data, $type);
            $browser->press('Simpan')->waitForText('Akun berhasil dibuat.')->waitUntilMissing('dialog[open]');
            $this->assertRows($browser, $email, 1);
            $stored = $this->fixture('inspect-super-admin-user', $email, 'Passw0rd123');
            $this->assertNotNull($stored);
            $this->assertTrue($stored['passwordMatches']);
            $this->assertSame($type === 'client', $stored['clientRelation']);
            $this->assertCount($type === 'staff' ? 1 : 0, $stored['staff']);
            if ($type === 'staff') {
                $this->assertSame(['vendor_id' => $data['vendor']['id'], 'position' => 'front_office'], $stored['staff'][0]);
            }
        });
    }

    public function test_super_admin_users_tc_user_003_blank_password_preserves_hash_and_new_password_logs_in(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser, Browser $client) use ($data): void {
            $this->openUsers($browser, $data);
            $this->clickRowAction($browser, $data['client']['email'], 'Edit');
            $this->typeLabel($browser, 'Nama', 'Budi Updated');
            $browser->press('Simpan')->waitForText('Akun berhasil diperbarui.')->waitUntilMissing('dialog[open]');
            $stored = $this->fixture('inspect-super-admin-user', $data['client']['email'], $data['client']['password']);
            $this->assertSame('Budi Updated', $stored['name']);
            $this->assertTrue($stored['passwordMatches']);
            $this->clickRowAction($browser, $data['client']['email'], 'Edit');
            $this->typeLabel($browser, 'Password', 'NewPass1234');
            $browser->press('Simpan')->waitUntilMissing('dialog[open]');
            $this->assertTrue($this->fixture('inspect-super-admin-user', $data['client']['email'], 'NewPass1234')['passwordMatches']);
            $this->assertFalse($this->fixture('inspect-super-admin-user', $data['client']['email'], $data['client']['password'])['passwordMatches']);
            $this->loginClient($client, array_replace($data['client'], ['password' => 'NewPass1234']));
        });
    }

    public function test_super_admin_users_tc_user_004_unbooked_account_must_be_soft_deleted(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openUsers($browser, $data);
            $browser->press('Tambah akun')->waitFor('dialog[open]');
            $email = $this->fillAccount($browser, $data);
            $browser->press('Simpan')->waitUntilMissing('dialog[open]');
            $this->clickRowAction($browser, $email, 'Hapus');
            $browser->waitFor('dialog[open]');
            $this->observeRequests($browser);
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Hapus'));
            $status = $this->responseStatus($browser, 'deleteUser');
            $stored = $this->fixture('inspect-super-admin-user', $email);
            $this->assertNotNull($stored, 'Spreadsheet requires soft delete; actual HTTP '.$status.'; deleted row must remain.');
            $this->assertNotNull($stored['deleted_at']);
            $this->assertSame(200, $status);
            $browser->waitUntilMissing('dialog[open]')->waitForText('Akun berhasil dihapus.');
            $this->assertRows($browser, $email, 0);
        });
    }

    public function test_super_admin_users_tc_user_004_booked_client_deletion_keeps_history_and_soft_deletes(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openUsers($browser, $data);
            $this->clickRowAction($browser, $data['client']['email'], 'Hapus');
            $browser->waitFor('dialog[open]');
            $this->observeRequests($browser);
            $browser->with('dialog[open]', fn (Browser $dialog) => $dialog->press('Hapus'));
            $this->assertSame(200, $this->responseStatus($browser, 'deleteUser'));
            $stored = $this->fixture('inspect-super-admin-user', $data['client']['email']);
            $this->assertNotNull($stored);
            $this->assertNotNull($stored['deleted_at']);
        });
    }

    public static function invalidAccounts(): array
    {
        return array_combine($variants = ['empty', 'duplicate-email', 'duplicate-username', 'duplicate-phone', 'short-password', 'staff-without-vendor'], array_map(fn ($variant) => [$variant], $variants));
    }

    #[DataProvider('invalidAccounts')]
    public function test_super_admin_users_tc_user_005_invalid_create_preserves_database(string $variant): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data, $variant): void {
            $this->openUsers($browser, $data);
            $browser->press('Tambah akun')->waitFor('dialog[open]');
            if ($variant !== 'empty') {
                $this->fillAccount($browser, $data);
            }
            foreach (['duplicate-email' => ['Email', 'email'], 'duplicate-username' => ['Username', 'username'], 'duplicate-phone' => ['Telepon', 'phone_number']] as $key => [$label, $field]) {
                if ($variant === $key) {
                    $this->typeLabel($browser, $label, $data['client'][$field]);
                }
            }
            if ($variant === 'short-password') {
                $this->typeLabel($browser, 'Password', '123');
            }
            if ($variant === 'staff-without-vendor') {
                $browser->select($this->fieldSelector($browser, 'Tipe akun'), 'staff');
            }
            $this->assertSame(200, $this->callLivewire($browser, 'super_admin.manage_user.manage-user', 'saveUser')['status']);
            $browser->waitFor('dialog[open] [data-flux-error]:not(.hidden)')->assertVisible('dialog[open] [data-flux-error]:not(.hidden)');
            $this->assertNull($this->fixture('inspect-super-admin-user', 'budi-'.$data['suffix'].'@example.test'));
            $this->assertSame($data['client']['name'], $this->fixture('inspect-super-admin-user', $data['client']['email'])['name']);
        });
    }

    public function test_super_admin_users_tc_user_006_self_delete_returns_403_manual_suspend_remains_partial(): void
    {
        $data = $this->fixture('super-admin');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openUsers($browser, $data);
            $browser->assertDontSee('Suspend');
            $result = $this->callLivewire($browser, 'super_admin.manage_user.manage-user', 'confirmDeleteUser', [$data['admin']['id']]);
            $this->assertSame(403, $result['status']);
            $this->assertNotNull($this->fixture('inspect-super-admin-user', $data['admin']['email']));
        });
    }
}
