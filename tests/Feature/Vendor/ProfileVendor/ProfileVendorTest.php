<?php

namespace Tests\Feature\Vendor\ProfileVendor;

use App\Actions\Admin\ProfileVendor\ProfileVendorAction;
use App\Enums\StaffPosition;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileVendorTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.domain' => 'localhost',
        ]);

        $this->vendor = Vendor::factory()->create([
            'name' => 'Kow Kow',
            'slug' => 'kow-kow',
            'email' => 'contact@kowkow.test',
            'contact' => '081234567890',
            'address' => 'Jl. Hewan Sehat No. 10',
        ]);

        app('vendor.context')->set($this->vendor);
        URL::defaults(['subdomain' => $this->vendor->slug]);

        $role = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'role_id' => $role->id,
            'email' => 'owner@kowkow.test',
            'phone_number' => '081234567899',
        ]);

        VendorStaff::create([
            'user_id' => $this->owner->id,
            'vendor_id' => $this->vendor->id,
            'position' => StaffPosition::Owner,
        ]);
    }

    public function test_vendor_slug_updates_automatically_when_name_changes(): void
    {
        $action = new ProfileVendorAction;

        $updated = $action->execute($this->vendor->id, [
            'name' => 'Kow Kow Pet Clinic',
        ]);

        $this->assertSame('Kow Kow Pet Clinic', $updated->name);
        $this->assertSame('kow-kow-pet-clinic', $updated->slug);
    }

    public function test_vendor_slug_is_guaranteed_unique_when_duplicate_slug_exists(): void
    {
        Vendor::factory()->create([
            'name' => 'Kow-Kow Care',
            'slug' => 'kow-kow-care',
        ]);

        $action = new ProfileVendorAction;

        $updated = $action->execute($this->vendor->id, [
            'name' => 'Kow Kow Care',
        ]);

        $this->assertSame('Kow Kow Care', $updated->name);
        $this->assertSame('kow-kow-care-1', $updated->slug);
    }

    public function test_vendor_slug_does_not_change_if_name_is_not_modified(): void
    {
        $action = new ProfileVendorAction;

        $updated = $action->execute($this->vendor->id, [
            'name' => 'Kow Kow',
            'description' => 'Deskripsi baru mitra yang diubah tanpa ubah nama',
        ]);

        $this->assertSame('Kow Kow', $updated->name);
        $this->assertSame('kow-kow', $updated->slug);
        $this->assertSame('Deskripsi baru mitra yang diubah tanpa ubah nama', $updated->description);
    }

    public function test_livewire_component_updates_vendor_and_redirects_to_new_subdomain(): void
    {
        Livewire::actingAs($this->owner, 'vendor')
            ->test('vendor.profile_vendor.profile-vendor')
            ->assertSet('formData.name', 'Kow Kow')
            ->set('formData.name', 'Kow Kow Sejahtera')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('vendor.admin.profile.profile-vendor', ['subdomain' => 'kow-kow-sejahtera']));

        $this->assertSame('kow-kow-sejahtera', $this->vendor->refresh()->slug);
    }

    public function test_livewire_component_does_not_redirect_away_if_name_is_unchanged(): void
    {
        Livewire::actingAs($this->owner, 'vendor')
            ->test('vendor.profile_vendor.profile-vendor')
            ->set('formData.description', 'Hanya update deskripsi')
            ->call('save')
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $this->assertSame('kow-kow', $this->vendor->refresh()->slug);
    }

    public function test_validation_fails_when_vendor_name_is_already_taken_by_another_vendor(): void
    {
        Vendor::factory()->create([
            'name' => 'Klinik Lain',
            'slug' => 'klinik-lain',
        ]);

        Livewire::actingAs($this->owner, 'vendor')
            ->test('vendor.profile_vendor.profile-vendor')
            ->set('formData.name', 'Klinik Lain')
            ->call('save')
            ->assertHasErrors(['formData.name' => 'unique']);
    }
}
