<?php

namespace Tests\Browser\Owner;

use Facebook\WebDriver\WebDriverBy;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ManageStaffTest extends DuskTestCase
{
    private function openStaff(Browser $browser, array $data, bool $frontOffice = false): void
    {
        $this->loginOwner($browser, $data, $frontOffice);
        $browser->visitReady($data['base'].'/admin/manage-staff');
    }

    private function fillStaff(Browser $browser, array $data): void
    {
        $browser->type('input[placeholder="Masukkan nama lengkap"]', 'Staff Baru PawPaw')->type('input[placeholder="staff@example.com"]', 'fo-'.$data['suffix'].'@example.test')->type('input[placeholder="+628****5678"]', '0814'.str_pad((string) $data['vendorId'], 8, '0', STR_PAD_LEFT))->type('input[placeholder="Minimal 8 karakter"]', 'NewStaffPass123');
    }

    public function test_owner_manage_staff_tc_staff_001_create_edit_login_and_confirmed_delete(): void
    {
        $data = $this->fixture('owner-workflows-no-staff');
        $this->browse(function (Browser $owner, Browser $staffBrowser) use ($data): void {
            $this->openStaff($owner, $data);
            $owner->press('+ Tambah Staff Front Office')->waitFor('input[placeholder="Masukkan nama lengkap"]');
            $this->fillStaff($owner, $data);
            $owner->press('Simpan')->waitForText('Data berhasil ditambahkan.');
            $this->assertRows($owner, 'Staff Baru PawPaw', 1);
            $staff = collect($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['staff'])->firstWhere('name', 'Staff Baru PawPaw');
            $this->assertNotNull($staff);
            $this->assertSame('front_office', $staff['position']);
            $this->row($owner, 'Staff Baru PawPaw')->findElement(WebDriverBy::cssSelector('[wire\\:click^="edit("]'))->click();
            $owner->waitFor('input[placeholder="Masukkan nama lengkap"]')->type('input[placeholder="Masukkan nama lengkap"]', 'Staff Diperbarui PawPaw')->press('Perbarui')->waitForText('Data berhasil diperbarui.');
            $this->assertSame('Staff Diperbarui PawPaw', collect($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['staff'])->firstWhere('id', $staff['id'])['name']);
            $this->loginOwner($staffBrowser, array_replace($data, ['frontOffice' => ['email' => $staff['email'], 'password' => 'NewStaffPass123']]), true);
            $staffBrowser->assertPathIs('/admin');
            $this->row($owner, 'Staff Diperbarui PawPaw')->findElement(WebDriverBy::cssSelector('[wire\\:click^="confirmDelete("]'))->click();
            $owner->waitFor('dialog[open]')->assertSeeIn('dialog[open]', 'Hapus Data?');
            $this->assertNotNull(collect($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['staff'])->firstWhere('id', $staff['id']));
            $owner->press('Ya, Hapus')->waitForText('Data berhasil dihapus.');
            $this->assertRows($owner, 'Staff Diperbarui PawPaw', 0);
            $this->assertNull(collect($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['staff'])->firstWhere('id', $staff['id']));
        });
    }

    public static function invalidStaff(): array
    {
        return ['duplicate-email' => ['duplicate-email'], 'duplicate-phone' => ['duplicate-phone'], 'short-password' => ['short-password']];
    }

    #[DataProvider('invalidStaff')]
    public function test_owner_manage_staff_tc_staff_003_invalid_staff_is_not_created(string $variant): void
    {
        $data = $this->fixture('owner-workflows-no-staff');
        $this->browse(function (Browser $browser) use ($data, $variant): void {
            $this->openStaff($browser, $data);
            $browser->press('+ Tambah Staff Front Office')->waitFor('input[placeholder="Masukkan nama lengkap"]');
            $this->fillStaff($browser, $data);
            [$field, $value] = match ($variant) {
                'duplicate-email' => ['staff@example.com', $data['owner']['email']], 'duplicate-phone' => ['+628****5678', $data['duplicateVendor']['contact']], default => ['Minimal 8 karakter', '123']
            };
            $browser->type('input[placeholder='.json_encode($field).']', $value)->press('Simpan')->waitFor('[data-flux-error]:not(.hidden)')->assertVisible('[data-flux-error]:not(.hidden)');
            $this->assertCount(0, collect($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['staff'])->where('position', 'front_office'));
        });
    }

    public static function forbiddenActions(): array
    {
        return array_combine($methods = ['toggleForm', 'edit', 'confirmDelete', 'delete', 'save'], array_map(fn ($method) => [$method], $methods));
    }

    #[DataProvider('forbiddenActions')]
    public function test_owner_manage_staff_tc_staff_003_front_office_actions_return_403(string $method): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data, $method): void {
            $this->openStaff($browser, $data, true);
            $browser->assertDontSee('+ Tambah Staff Front Office');
            $staff = collect($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['staff'])->firstWhere('position', 'front_office');
            $parameters = in_array($method, ['edit', 'confirmDelete'], true) ? [$staff['id']] : [];
            $this->assertSame(403, $this->callLivewire($browser, 'vendor.manage_staff.manage', $method, $parameters)['status']);
            $this->assertNotNull(collect($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['staff'])->firstWhere('id', $staff['id']));
        });
    }

    public function test_owner_manage_staff_tc_staff_002_personal_profile_avatar_password_and_new_login(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser, Browser $fresh) use ($data): void {
            $this->loginOwner($browser, $data);
            $browser->visitReady($data['base'].'/admin/my-profile')->press('Edit profil')->waitUsing(10, 100, fn () => $browser->element('input[placeholder="Nama lengkap pengelola"]')->isEnabled())->type('input[placeholder="Nama lengkap pengelola"]', 'Owner Profil Diperbarui')->type('input[placeholder="0812 3456 7890"]', '0815'.str_pad((string) $data['vendorId'], 8, '0', STR_PAD_LEFT));
            $this->observeRequests($browser);
            $browser->attach('#owner-avatar-input', $this->uploadFile());
            $this->assertSame(200, $this->responseStatus($browser, '_finishUpload'));
            $browser->waitFor('img[alt="Preview Foto"]');
            $this->pressReady($browser, 'Simpan Perubahan')
                ->waitForText('Data berhasil diperbarui.')
                ->assertInputValue('input[placeholder="Nama lengkap pengelola"]', 'Owner Profil Diperbarui')
                ->press('Ubah kata sandi')
                ->waitFor('input[placeholder="Masukkan kata sandi saat ini"]')
                ->type('input[placeholder="Masukkan kata sandi saat ini"]', $data['owner']['password'])
                ->type('input[placeholder="Minimal 8 karakter"]', 'ChangedOwnerPass123')
                ->type('input[placeholder="Ulangi kata sandi baru"]', 'ChangedOwnerPass123')
                ->press('Simpan Kata Sandi')
                ->waitForText('Kata sandi berhasil diperbarui.');
            $stored = $this->fixture('inspect', (string) $data['owner']['id']);
            $this->assertSame('Owner Profil Diperbarui', $stored['name']);
            $this->assertStringEndsWith('.webp', $stored['avatar']);
            $browser->press('Keluar dari akun')->waitForLocation('/login');
            $this->loginOwner($fresh, array_replace($data, ['owner' => array_replace($data['owner'], ['password' => 'ChangedOwnerPass123'])]));
            $fresh->assertPathIs('/admin');
        });
    }

    public function test_owner_manage_staff_tc_staff_004_invalid_personal_email_avatar_and_password(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->loginOwner($browser, $data);
            $browser->visitReady($data['base'].'/admin/my-profile')->press('Edit profil')->waitUsing(10, 100, fn () => $browser->element('input[placeholder="Nama lengkap pengelola"]')->isEnabled())->type('input[placeholder="owner@klinik.com"]', 'invalid');
            $this->assertSame(200, $this->callLivewire($browser, 'vendor.owner_profile.owner-profile', 'save')['status']);
            $browser->waitForText('Format email tidak valid')
                ->assertSee('Format email tidak valid')
                ->attach('#owner-avatar-input', $this->uploadFile('pdf'))
                ->waitForText('Format gambar harus JPEG, PNG, atau WebP')
                ->assertSee('Format gambar harus JPEG, PNG, atau WebP')
                ->press('Ubah kata sandi')
                ->waitFor('input[placeholder="Masukkan kata sandi saat ini"]')
                ->type('input[placeholder="Masukkan kata sandi saat ini"]', 'wrong-password')
                ->type('input[placeholder="Minimal 8 karakter"]', 'ChangedOwnerPass123')
                ->type('input[placeholder="Ulangi kata sandi baru"]', 'ChangedOwnerPass123')
                ->press('Simpan Kata Sandi')
                ->waitFor('[data-flux-error]:not(.hidden)');
            $this->assertMatchesRegularExpression('/salah|sesuai/i', implode(' ', array_map(fn ($el) => $el->getText(), $browser->elements('[data-flux-error]:not(.hidden)'))));
            $browser->type('input[placeholder="Masukkan kata sandi saat ini"]', $data['owner']['password'])->type('input[placeholder="Ulangi kata sandi baru"]', 'DifferentOwnerPass123')->press('Simpan Kata Sandi')->waitUsing(10, 100, fn () => preg_match('/sama|cocok/i', implode(' ', array_map(fn ($el) => $el->getText(), $browser->elements('[data-flux-error]:not(.hidden)')))) === 1);
            $this->assertSame($data['owner']['email'], $this->fixture('inspect', (string) $data['owner']['id'])['email']);
        });
    }
}
