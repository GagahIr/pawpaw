<?php

namespace Tests\Browser\Owner;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class RegistrationTest extends DuskTestCase
{
    private function enterVendorAndOwner(Browser $browser, array $data): void
    {
        $browser->visitReady('/vendor-register');
        foreach (['Nama Mitra' => 'Klinik '.$data['suffix'], 'Kontak Mitra' => $data['phone'], 'Email Mitra' => $data['email'], 'Alamat' => 'Jl. Ijen 12 Malang'] as $label => $value) {
            $this->typeLabel($browser, $label, $value);
        }
        $browser->press('Selanjutnya');
        foreach (['Nama Pemilik' => 'Pemilik Prioritas', 'No. WhatsApp/Telepon' => $data['ownerPhone'], 'Email' => $data['ownerEmail'], 'Password' => 'Passw0rd123'] as $label => $value) {
            $this->typeLabel($browser, $label, $value);
        }
        $browser->click($this->fieldSelector($browser, 'Nama Pemilik'));
    }

    public static function conflictingContacts(): array
    {
        return ['email' => ['email'], 'phone' => ['phone']];
    }

    #[DataProvider('conflictingContacts')]
    public function test_owner_registration_tc_reg_004_ui_blocks_owner_contact_equal_to_vendor(string $field): void
    {
        $data = $this->fixture('registration-identity');
        $this->browse(function (Browser $browser) use ($data, $field): void {
            $this->enterVendorAndOwner($browser, $data);
            $label = $field === 'email' ? 'Email' : 'No. WhatsApp/Telepon';
            $this->typeLabel($browser, $label, $data[$field === 'email' ? 'email' : 'phone']);
            $browser->waitForText($field === 'email' ? 'Email pemilik tidak boleh sama dengan email mitra.' : 'Nomor telepon pemilik tidak boleh sama dengan kontak mitra.')->assertDisabled('button[wire\\:click="nextStep"]');
            foreach (['email', 'ownerEmail'] as $key) {
                $this->assertSame(['users' => 0, 'profiles' => 0, 'vendors' => 0], $this->fixture('inspect-registration', $data[$key]));
            }
            $this->typeLabel($browser, $label, $data[$field === 'email' ? 'ownerEmail' : 'ownerPhone']);
            $browser->click($this->fieldSelector($browser, 'Nama Pemilik'));
            $browser->waitUntil('!document.querySelector("button["+CSS.escape("wire:click")+"=nextStep]").disabled')->assertEnabled('button[wire\\:click="nextStep"]');
        });
    }

    public function test_owner_registration_tc_reg_007_subscription_consent_is_required_before_summary(): void
    {
        $data = $this->fixture('registration-identity');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->enterVendorAndOwner($browser, $data);
            $browser->press('Selanjutnya')->waitFor('[role="checkbox"]')->assertAttribute('[role="checkbox"]', 'aria-checked', 'false');
            $this->observeRequests($browser);
            $browser->press('Selanjutnya');
            $this->assertSame(200, $this->responseStatus($browser, 'nextStep'));
            $browser->assertSee('Saya bersedia membayar biaya langganan sebelum menggunakan layanan mitra.')->assertDontSee('Daftar Sekarang');
            $this->assertSame(['users' => 0, 'profiles' => 0, 'vendors' => 0], $this->fixture('inspect-registration', $data['email']));
            $this->assertSame(['users' => 0, 'profiles' => 0, 'vendors' => 0], $this->fixture('inspect-registration', $data['ownerEmail']));
            $browser->click('[role="checkbox"]')->press('Selanjutnya')->waitForText('Daftar Sekarang')->assertSee('Daftar Sekarang');
            $this->assertSame(0, $this->fixture('inspect-registration', $data['email'])['vendors']);
        });
    }
}
