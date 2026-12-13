<?php

namespace Tests\Browser\Owner;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class RegistrationTest extends DuskTestCase
{
    /** @param array<string, mixed> $data */
    private function fillStepOne(Browser $browser, array $data, string $address = 'Jl. Ijen 12 Malang'): void
    {
        $fields = [
            'Nama Mitra' => $data['vendorName'] ?? ('Klinik '.$data['suffix']),
            'Kontak Mitra' => $data['contact'] ?? $data['phone'],
            'Email Mitra' => $data['email'],
            'Alamat' => $address,
        ];

        foreach ($fields as $label => $value) {
            $this->typeLabel($browser, $label, $value);
        }

        // Trigger blur on the last textarea so wire:model.blur commits before nextStep
        $browser->click($this->fieldSelector($browser, 'Nama Mitra'));
        $browser->waitUsing(
            10,
            100,
            fn (): bool => $this->livewireGet($browser, 'vendor.register-form', 'address') === $address,
        );
    }

    /** @param array<string, mixed> $data */
    private function fillStepTwo(Browser $browser, array $data): void
    {
        $fields = [
            'Nama Pemilik' => $data['ownerName'] ?? 'Pemilik Prioritas',
            'No. WhatsApp/Telepon' => $data['ownerPhone'],
            'Email' => $data['ownerEmail'],
            'Password' => $data['password'] ?? 'Passw0rd123',
        ];

        foreach ($fields as $label => $value) {
            $this->typeLabel($browser, $label, $value);
        }

        $browser->click($this->fieldSelector($browser, 'Nama Pemilik'));
        $browser->waitUsing(
            10,
            100,
            fn (): bool => $this->livewireGet($browser, 'vendor.register-form', 'password') === ($data['password'] ?? 'Passw0rd123'),
        );
    }

    /** @param array<string, mixed> $data */
    private function enterVendorAndOwner(Browser $browser, array $data): void
    {
        $browser->visitReady('/vendor-register');
        $this->fillStepOne($browser, $data);
        $browser->press('Selanjutnya')
            ->waitUsing(10, 100, fn (): bool => (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep') === 2);
        $this->fillStepTwo($browser, $data);
    }

    /** @param array<string, mixed> $data */
    private function reachConfirmationStep(Browser $browser, array $data): void
    {
        $this->enterVendorAndOwner($browser, $data);
        $browser->press('Selanjutnya')
            ->waitUsing(10, 100, fn (): bool => (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep') === 3)
            ->waitFor('[role="checkbox"]')
            ->click('[role="checkbox"]')
            ->press('Selanjutnya')
            ->waitUsing(10, 100, fn (): bool => (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep') === 4)
            ->waitForText('Konfirmasi Data');
    }

    public function test_owner_registration_tc_reg_001_completes_four_steps_and_persists_vendor_owner(): void
    {
        $data = $this->fixture('owner-registration');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->reachConfirmationStep($browser, $data);
            $browser->assertSee($data['vendorName'])
                ->assertSee($data['ownerEmail'])
                ->press('Daftar Sekarang');

            $browser->waitUsing(20, 100, fn (): bool => str_contains($browser->driver->getCurrentURL(), $data['slug'].'.localhost:8765'));
            $this->assertStringContainsString($data['slug'].'.localhost:8765', $browser->driver->getCurrentURL());

            $state = $this->fixture('inspect-owner-registration', $data['email'], $data['ownerEmail']);
            $this->assertTrue($state['vendorExists']);
            $this->assertSame($data['slug'], $state['slug']);
            $this->assertSame('pending', $state['statusVerification']);
            $this->assertSame('inactive', $state['statusSubscription']);
            $this->assertGreaterThanOrEqual(3, $state['servicesCount']);
            $this->assertSame(7, $state['hoursCount']);
            $this->assertTrue($state['ownerExists']);
            $this->assertSame('owner', $state['ownerRole']);
            $this->assertTrue($state['bcrypt']);
            $this->assertTrue($state['staffOwnerExists']);
        });
    }

    public function test_owner_registration_tc_reg_002_edit_link_from_confirmation_updates_and_saves_address(): void
    {
        $data = $this->fixture('owner-registration');
        $updatedAddress = 'Jl. Veteran No. 88, Malang';

        $this->browse(function (Browser $browser) use ($data, $updatedAddress): void {
            $this->reachConfirmationStep($browser, $data);

            // Click the first "Ubah" link (Informasi Mitra -> returns to step 1)
            $browser->clickLink('Ubah')
                ->waitUsing(10, 100, fn (): bool => (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep') === 1);

            $this->typeLabel($browser, 'Alamat', $updatedAddress);
            $browser->click($this->fieldSelector($browser, 'Nama Mitra'))
                ->waitUsing(10, 100, fn (): bool => $this->livewireGet($browser, 'vendor.register-form', 'address') === $updatedAddress);

            foreach ([2, 3, 4] as $expectedStep) {
                $browser->press('Selanjutnya')
                    ->waitUsing(10, 100, fn (): bool => (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep') === $expectedStep);
            }

            $browser->waitForText($updatedAddress)
                ->assertSee($updatedAddress)
                ->press('Daftar Sekarang')
                ->waitUsing(20, 100, fn (): bool => str_contains($browser->driver->getCurrentURL(), $data['slug'].'.localhost:8765'));

            $state = $this->fixture('inspect-owner-registration', $data['email'], $data['ownerEmail']);
            $this->assertTrue($state['vendorExists']);
            $this->assertSame($updatedAddress, $state['address']);
        });
    }

    public function test_owner_registration_tc_reg_003_rejects_empty_required_fields_on_step_one_and_two(): void
    {
        $data = $this->fixture('owner-registration');

        $this->browse(function (Browser $browser) use ($data): void {
            $browser->visitReady('/vendor-register')->waitForText('Informasi Mitra');

            $this->observeRequests($browser);
            $browser->press('Selanjutnya');
            $this->assertSame(200, $this->responseStatus($browser, 'nextStep'));
            $this->assertSame(1, (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep'));
            $browser->waitFor('[data-flux-error]:not(.hidden)');

            // Complete step 1 validly, then submit empty step 2
            $this->fillStepOne($browser, $data);
            $browser->press('Selanjutnya')
                ->waitUsing(10, 100, fn (): bool => (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep') === 2);

            $this->observeRequests($browser);
            $browser->press('Selanjutnya');
            $this->assertSame(200, $this->responseStatus($browser, 'nextStep'));
            $this->assertSame(2, (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep'));
            $browser->waitFor('[data-flux-error]:not(.hidden)');

            $state = $this->fixture('inspect-owner-registration', $data['email'], $data['ownerEmail']);
            $this->assertFalse($state['vendorExists']);
            $this->assertFalse($state['ownerExists']);
        });
    }

    /** @return array<string, array{string}> */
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
            $browser->waitForText(
                $field === 'email'
                    ? 'Email pemilik tidak boleh sama dengan email mitra.'
                    : 'Nomor telepon pemilik tidak boleh sama dengan kontak mitra.',
            )->assertDisabled('button[wire\\:click="nextStep"]');

            foreach (['email', 'ownerEmail'] as $key) {
                $this->assertSame(
                    ['users' => 0, 'profiles' => 0, 'vendors' => 0],
                    $this->fixture('inspect-registration', $data[$key]),
                );
            }

            $this->typeLabel($browser, $label, $data[$field === 'email' ? 'ownerEmail' : 'ownerPhone']);
            $browser->click($this->fieldSelector($browser, 'Nama Pemilik'));
            $browser->waitUntil('!document.querySelector("button["+CSS.escape("wire:click")+"=nextStep]").disabled')
                ->assertEnabled('button[wire\\:click="nextStep"]');
        });
    }

    public function test_owner_registration_tc_reg_005_rejects_duplicate_vendor_name_contact_and_email(): void
    {
        $data = $this->fixture('owner-registration');
        $duplicate = array_replace($data, [
            'vendorName' => $data['existing']['name'],
            'contact' => $data['existing']['contact'],
            'email' => $data['existing']['email'],
        ]);

        $this->browse(function (Browser $browser) use ($duplicate): void {
            $browser->visitReady('/vendor-register')->waitForText('Informasi Mitra');
            $this->fillStepOne($browser, $duplicate);

            $this->observeRequests($browser);
            $browser->press('Selanjutnya');
            $this->assertSame(200, $this->responseStatus($browser, 'nextStep'));
            $this->assertSame(1, (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep'));
            $browser->waitFor('[data-flux-error]:not(.hidden)');
            $this->assertGreaterThanOrEqual(3, count($browser->elements('[data-flux-error]:not(.hidden)')));
        });
    }

    public function test_owner_registration_tc_reg_006_rejects_invalid_email_short_phone_and_short_password(): void
    {
        $data = $this->fixture('owner-registration');

        $this->browse(function (Browser $browser) use ($data): void {
            $browser->visitReady('/vendor-register')->waitForText('Informasi Mitra');
            $this->fillStepOne($browser, array_replace($data, [
                'email' => 'bukan-email',
                'contact' => '08123',
            ]));

            $this->observeRequests($browser);
            $browser->press('Selanjutnya');
            $this->assertSame(200, $this->responseStatus($browser, 'nextStep'));
            $this->assertSame(1, (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep'));
            $browser->waitFor('[data-flux-error]:not(.hidden)');

            // Fix step 1, move to step 2, submit short phone and short password
            $this->fillStepOne($browser, $data);
            $browser->press('Selanjutnya')
                ->waitUsing(10, 100, fn (): bool => (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep') === 2);

            $this->fillStepTwo($browser, array_replace($data, [
                'ownerPhone' => '08123',
                'password' => 'abc12',
            ]));

            $this->observeRequests($browser);
            $browser->press('Selanjutnya');
            $this->assertSame(200, $this->responseStatus($browser, 'nextStep'));
            $this->assertSame(2, (int) $this->livewireGet($browser, 'vendor.register-form', 'currentStep'));
            $browser->waitFor('[data-flux-error]:not(.hidden)');

            $state = $this->fixture('inspect-owner-registration', $data['email'], $data['ownerEmail']);
            $this->assertFalse($state['vendorExists']);
            $this->assertFalse($state['ownerExists']);
        });
    }

    public function test_owner_registration_tc_reg_007_subscription_consent_is_required_before_summary(): void
    {
        $data = $this->fixture('registration-identity');

        $this->browse(function (Browser $browser) use ($data): void {
            $this->enterVendorAndOwner($browser, $data);
            $browser->press('Selanjutnya')
                ->waitFor('[role="checkbox"]')
                ->assertAttribute('[role="checkbox"]', 'aria-checked', 'false');

            $this->observeRequests($browser);
            $browser->press('Selanjutnya');
            $this->assertSame(200, $this->responseStatus($browser, 'nextStep'));
            $browser->assertSee('Saya bersedia membayar biaya langganan sebelum menggunakan layanan mitra.')
                ->assertDontSee('Daftar Sekarang');

            $this->assertSame(['users' => 0, 'profiles' => 0, 'vendors' => 0], $this->fixture('inspect-registration', $data['email']));
            $this->assertSame(['users' => 0, 'profiles' => 0, 'vendors' => 0], $this->fixture('inspect-registration', $data['ownerEmail']));

            $browser->click('[role="checkbox"]')
                ->press('Selanjutnya')
                ->waitForText('Daftar Sekarang')
                ->assertSee('Daftar Sekarang');
            $this->assertSame(0, $this->fixture('inspect-registration', $data['email'])['vendors']);
        });
    }
}
