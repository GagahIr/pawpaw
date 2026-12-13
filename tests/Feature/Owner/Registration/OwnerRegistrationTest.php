<?php

namespace Tests\Feature\Owner\Registration;

use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\CategoryService;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Fixtures\CreatesClientBookingData;
use Tests\TestCase;

class OwnerRegistrationTest extends TestCase
{
    use CreatesClientBookingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        Role::firstOrCreate(['name' => 'owner']);
        foreach (['Clinic', 'Grooming', 'Pet Hotel'] as $category) {
            CategoryService::firstOrCreate(['name' => $category]);
        }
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

    public function test_owner_tc_reg_001_completes_four_step_registration_and_persists_vendor_owner_and_defaults(): void
    {
        $form = $this->registration([
            'vendor_name' => 'Pawtner Vet Malang',
            'contact' => '081122334455',
            'email_vendor' => 'klinik@pawtner.id',
            'address' => 'Jl. Soekarno Hatta No. 12, Malang',
            'owner_name' => 'Gagah Irlangsa',
            'phone_number' => '081987654321',
            'email' => 'gagah.owner@example.com',
            'password' => 'Passw0rd123',
        ]);

        $form->call('nextStep')->assertHasNoErrors()->assertSet('currentStep', 2)
            ->call('nextStep')->assertHasNoErrors()->assertSet('currentStep', 3)
            ->set('agreePaymentTerms', true)
            ->call('nextStep')->assertHasNoErrors()->assertSet('currentStep', 4)
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('vendor.payment.subscription', ['subdomain' => 'pawtner-vet-malang']))
            ->assertSessionHas('success', 'Pendaftaran berhasil. Tunggu verifikasi Super Admin sebelum melakukan pembayaran.');

        $vendor = Vendor::where('slug', 'pawtner-vet-malang')->first();
        $owner = User::with('role')->where('email', 'gagah.owner@example.com')->first();

        $this->assertNotNull($vendor);
        $this->assertSame(VendorVerificationStatus::Pending, $vendor->status_verification);
        $this->assertSame(VendorSubscriptionStatus::Inactive, $vendor->status_subscription);
        $this->assertNotNull($owner);
        $this->assertSame('owner', $owner->role?->name);
        $this->assertStringStartsWith('$2y$', $owner->password);
        $this->assertTrue(Hash::check('Passw0rd123', $owner->password));
        $this->assertAuthenticatedAs($owner, 'vendor');
        $this->assertDatabaseHas('vendor_staff', [
            'vendor_id' => $vendor->id,
            'user_id' => $owner->id,
            'position' => StaffPosition::Owner->value,
        ]);
        $this->assertSame(3, $vendor->vendorServices()->count());
        $this->assertSame(7, $vendor->vendorOperatingHours()->count());
    }

    public function test_owner_tc_reg_002_editing_address_from_confirmation_step_saves_updated_value(): void
    {
        $form = $this->registration()
            ->call('nextStep')->assertSet('currentStep', 2)
            ->call('nextStep')->assertSet('currentStep', 3)
            ->set('agreePaymentTerms', true)
            ->call('nextStep')->assertSet('currentStep', 4)
            ->set('currentStep', 1)
            ->set('address', 'Jl. Veteran No. 88, Malang')
            ->call('nextStep')->assertSet('currentStep', 2)
            ->call('nextStep')->assertSet('currentStep', 3)
            ->call('nextStep')->assertSet('currentStep', 4)
            ->assertSee('Jl. Veteran No. 88, Malang');

        $form->call('register')->assertHasNoErrors();

        $this->assertDatabaseHas('vendors', [
            'email' => 'mitra@example.test',
            'address' => 'Jl. Veteran No. 88, Malang',
        ]);
    }

    public function test_owner_tc_reg_003_rejects_empty_required_fields_on_step_one_and_step_two(): void
    {
        $form = Livewire::test('vendor.register-form');

        $form->call('nextStep')
            ->assertHasErrors(['vendor_name' => 'required', 'contact' => 'required', 'email_vendor' => 'required', 'address' => 'required'])
            ->assertSet('currentStep', 1);

        $form->set([
            'vendor_name' => 'Klinik Langkah Dua',
            'contact' => '081111222233',
            'email_vendor' => 'step2@example.test',
            'address' => 'Jl. Ijen 12 Malang',
        ])->call('nextStep')->assertHasNoErrors()->assertSet('currentStep', 2);

        $form->call('nextStep')
            ->assertHasErrors(['owner_name' => 'required', 'phone_number' => 'required', 'email' => 'required', 'password' => 'required'])
            ->assertSet('currentStep', 2);

        $this->assertDatabaseCount('vendors', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_owner_tc_reg_005_rejects_duplicate_vendor_name_contact_and_email(): void
    {
        $this->createVendor([
            'name' => 'Klinik Hewan Sehat',
            'slug' => 'klinik-hewan-sehat',
            'contact' => '081122334455',
            'email' => 'klinik@pawtner.id',
        ]);

        $this->registration([
            'vendor_name' => 'Klinik Hewan Sehat',
            'contact' => '081122334455',
            'email_vendor' => 'klinik@pawtner.id',
        ])->call('nextStep')
            ->assertHasErrors([
                'vendor_name' => 'unique',
                'contact' => 'unique',
                'email_vendor' => 'unique',
            ])
            ->assertSet('currentStep', 1);

        $this->assertDatabaseCount('vendors', 1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_owner_tc_reg_006_rejects_invalid_email_short_phone_and_short_password(): void
    {
        $form = $this->registration([
            'email_vendor' => 'bukan-email',
            'contact' => '08123',
        ]);

        $form->call('nextStep')
            ->assertHasErrors(['email_vendor' => 'email', 'contact' => 'min'])
            ->assertSet('currentStep', 1);

        $form->set([
            'email_vendor' => 'valid@vendor.test',
            'contact' => '081122334455',
            'phone_number' => '08123',
            'password' => 'abc12',
        ])->call('nextStep')->assertHasNoErrors()->assertSet('currentStep', 2)
            ->call('nextStep')
            ->assertHasErrors(['phone_number' => 'min', 'password' => 'min'])
            ->assertSet('currentStep', 2);

        $this->assertDatabaseCount('vendors', 0);
        $this->assertDatabaseCount('users', 0);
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
