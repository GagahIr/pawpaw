<?php

namespace Tests\Feature\Vendor\ProfileVendor;

use App\Actions\Admin\ProfileVendor\ProfileVendorAction;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOwnerManagementData;
use Tests\TestCase;

class OwnerVendorProfilePriorityTest extends TestCase
{
    use CreatesOwnerManagementData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    private function fixture(): array
    {
        $data = $this->createOwnerManagementFixture(false);
        app('vendor.context')->set($data['vendor']);
        URL::defaults(['subdomain' => $data['vendor']->slug]);
        $this->actingAs($data['owner'], 'vendor');

        return $data;
    }

    public function test_owner_profile_mitra_tc_prof_001_updates_info_and_client_profile(): void
    {
        $data = $this->fixture();
        Livewire::test('vendor.profile_vendor.profile-vendor')->set('formData.email', 'info@pawtner-malang.id')
            ->set('formData.address', 'Jl. Ijen No. 45, Malang')->set('formData.contact', '081234567001')
            ->set('formData.description', 'Klinik hewan terpercaya di Kota Malang.')->call('save')->assertHasNoErrors()
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $this->assertDatabaseHas('vendors', ['id' => $data['vendor']->id, 'email' => 'info@pawtner-malang.id',
            'address' => 'Jl. Ijen No. 45, Malang', 'contact' => '081234567001', 'description' => 'Klinik hewan terpercaya di Kota Malang.']);
        Livewire::actingAs($data['client'], 'client')->test('client.vendor_detail.vendor-detail', ['slug' => $data['vendor']->slug])
            ->assertSee('Jl. Ijen No. 45, Malang')->assertSee('081234567001')->assertSee('Klinik hewan terpercaya di Kota Malang.');
    }

    public static function imageFormats(): array
    {
        return ['jpeg' => ['jpg'], 'png' => ['png'], 'webp' => ['webp']];
    }

    #[DataProvider('imageFormats')]
    public function test_owner_profile_mitra_tc_prof_002_converts_valid_logo_and_removes_old_file(string $extension): void
    {
        $data = $this->fixture();
        Storage::fake('public');
        Storage::disk('public')->put('vendors/old.webp', 'old image');
        $data['vendor']->update(['logo' => 'vendors/old.webp']);
        Livewire::test('vendor.profile_vendor.profile-vendor')->set('logo', UploadedFile::fake()->image('logo.'.$extension, 24, 24))
            ->call('save')->assertHasNoErrors()->assertSet('logo', null)
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $path = $data['vendor']->fresh()->logo;
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        Storage::disk('public')->assertMissing('vendors/old.webp');
        $this->assertSame('image/webp', Storage::disk('public')->mimeType($path));
    }

    public function test_owner_profile_mitra_tc_prof_003_rename_updates_slug_redirect_and_old_domain_returns_404(): void
    {
        $data = $this->fixture();
        $oldSlug = $data['vendor']->slug;
        Livewire::test('vendor.profile_vendor.profile-vendor')->set('formData.name', 'Klinik Gagah Malang')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('vendor.admin.profile.profile-vendor', ['subdomain' => 'klinik-gagah-malang']));
        $this->assertDatabaseHas('vendors', ['id' => $data['vendor']->id, 'name' => 'Klinik Gagah Malang', 'slug' => 'klinik-gagah-malang']);
        $this->get('http://'.$oldSlug.'.'.config('app.domain').'/admin/profile-vendor')->assertNotFound();
        $this->get('http://klinik-gagah-malang.'.config('app.domain').'/login')->assertRedirect('http://klinik-gagah-malang.'.config('app.domain').'/admin');
    }

    public function test_owner_profile_mitra_tc_prof_003_slug_collision_gets_unique_suffix(): void
    {
        $data = $this->fixture();
        Vendor::factory()->create(['name' => 'Different Name', 'slug' => 'klinik-gagah-malang']);
        $vendor = app(ProfileVendorAction::class)->execute($data['vendor']->id, ['name' => ' Klinik Gagah Malang ']);
        $this->assertSame('Klinik Gagah Malang', $vendor->name);
        $this->assertSame('klinik-gagah-malang-1', $vendor->slug);
    }

    public static function invalidProfiles(): array
    {
        return ['empty name' => ['name', ''], 'empty email' => ['email', ''], 'bad email' => ['email', 'salah-format'],
            'empty address' => ['address', ''], 'empty contact' => ['contact', ''],
            'duplicate name' => ['name', 'duplicate'], 'duplicate vendor email' => ['email', 'duplicate'],
            'duplicate vendor contact' => ['contact', 'duplicate'], 'duplicate user email' => ['email', 'user'],
            'duplicate user phone' => ['contact', 'user']];
    }

    #[DataProvider('invalidProfiles')]
    public function test_owner_profile_mitra_tc_prof_004_invalid_profile_preserves_previous_data(string $field, string $value): void
    {
        $data = $this->fixture();
        $other = Vendor::factory()->create();
        if ($value === 'duplicate') {
            $value = $other->{$field};
        } elseif ($value === 'user') {
            $value = $data['frontOffice']->{$field === 'contact' ? 'phone_number' : 'email'};
        }
        $before = $data['vendor']->fresh()->getAttributes();
        Livewire::test('vendor.profile_vendor.profile-vendor')->set('formData.'.$field, $value)->call('save')->assertHasErrors(['formData.'.$field]);
        $this->assertSame($before, $data['vendor']->fresh()->getAttributes());
    }

    public static function invalidLogos(): array
    {
        return ['not image' => ['pdf', 'image'], 'oversized' => ['large', 'max']];
    }

    #[DataProvider('invalidLogos')]
    public function test_owner_profile_mitra_tc_prof_005_invalid_logo_is_rejected(string $type, string $rule): void
    {
        $data = $this->fixture();
        Storage::fake('public');
        $file = $type === 'pdf' ? UploadedFile::fake()->create('document.pdf', 20, 'application/pdf') : UploadedFile::fake()->image('large.jpg')->size(3072);
        Livewire::test('vendor.profile_vendor.profile-vendor')->set('logo', $file)->call('save')->assertHasErrors(['logo' => $rule]);
        $this->assertNull($data['vendor']->fresh()->logo);
        $this->assertSame([], Storage::disk('public')->allFiles('vendors'));
    }

    public function test_owner_profile_mitra_tc_prof_005_front_office_fields_are_disabled_and_save_forbidden(): void
    {
        $data = $this->fixture();
        $form = Livewire::actingAs($data['frontOffice'], 'vendor')->test('vendor.profile_vendor.profile-vendor');
        $this->assertMatchesRegularExpression('/<fieldset\b[^>]*\bdisabled\b/', $form->html());
        $form->set('formData.address', 'Forbidden address')->call('save')->assertForbidden();
        $this->assertNotSame('Forbidden address', $data['vendor']->fresh()->address);
    }
}
