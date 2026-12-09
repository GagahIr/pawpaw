<?php

namespace Tests\Feature\Vendor\Registration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class OwnerPriorityRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    private function registration(array $overrides = []): Testable
    {
        return Livewire::test('vendor.register-form')->set(array_replace([
            'vendor_name' => 'Klinik Prioritas', 'address' => 'Jl. Ijen 12 Malang',
            'contact' => '081111222233', 'email_vendor' => 'mitra@example.test',
            'owner_name' => 'Pemilik Prioritas', 'phone_number' => '082222333344',
            'email' => 'owner@example.test', 'password' => 'Passw0rd123',
        ], $overrides));
    }

    public function test_owner_tc_reg_004_server_rejects_email_equal_to_unsaved_vendor_email(): void
    {
        $this->registration(['email' => 'mitra@example.test'])
            ->call('nextStep')->assertSet('currentStep', 2)
            ->call('nextStep')->assertHasErrors(['email'])->assertSet('currentStep', 2);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('vendors', 0);
    }

    public function test_owner_tc_reg_004_server_rejects_phone_equal_to_unsaved_vendor_contact(): void
    {
        $this->registration(['phone_number' => '081111222233'])
            ->call('nextStep')->assertSet('currentStep', 2)
            ->call('nextStep')->assertHasErrors(['phone_number'])->assertSet('currentStep', 2);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('vendors', 0);
    }

    public function test_owner_tc_reg_007_unaccepted_payment_terms_keep_registration_at_payment_step(): void
    {
        $form = $this->registration()->call('nextStep')->assertSet('currentStep', 2)
            ->call('nextStep')->assertSet('currentStep', 3);

        $form->call('nextStep')->assertHasErrors(['agreePaymentTerms' => 'accepted'])
            ->assertSet('currentStep', 3)->assertNoRedirect();
        // A direct final request must also enforce the unchecked agreement.
        $form->call('register')->assertHasErrors(['agreePaymentTerms' => 'accepted'])->assertNoRedirect();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('vendors', 0);

        $form->set('agreePaymentTerms', true)->call('nextStep')
            ->assertHasNoErrors()->assertSet('currentStep', 4);
        $this->assertDatabaseCount('vendors', 0);
    }
}
