<?php

namespace Tests\Feature\SuperAdmin\ManageMitra;

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Livewire\SuperAdmin\Datatables\VendorsTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\CreatesSuperAdminData;
use Tests\TestCase;

class SuperAdminManageMitraTest extends TestCase
{
    use CreatesSuperAdminData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        $data = $this->superAdminOperationsFixture();
        $this->actingAs($data['admin'], 'web');

        return $data;
    }

    public function test_super_admin_mitra_tc_mitr_001_list_counts_search_and_verification_subscription_filters(): void
    {
        $data = $this->fixture();

        $this->get(route('super_admin.manage_vendors'))
            ->assertOk()
            ->assertSee('Manage Mitra');

        Livewire::test(VendorsTable::class)
            ->assertSee($data['vendor']->name)
            ->assertSee($data['otherVendor']->name)
            ->assertSee($data['pendingVendor']->name)
            ->assertSee($data['rejectedVendor']->name)
            ->set('search', $data['vendor']->name)
            ->assertSee($data['vendor']->name)
            ->assertSee($data['vendor']->contact)
            ->assertDontSee($data['otherVendor']->name)
            ->set('search', '')
            ->set('filters.select.status_verification', 'approved')
            ->set('filters.select.status_subscription', 'active')
            ->assertSee($data['vendor']->name)
            ->assertDontSee($data['otherVendor']->name)
            ->assertDontSee($data['pendingVendor']->name)
            ->assertDontSee($data['rejectedVendor']->name);

        $this->assertSame(2, $data['vendor']->vendorStaff()->count());
        $this->assertSame(3, $data['vendor']->vendorServices()->count());
    }

    public function test_super_admin_mitra_tc_mitr_002_detail_modal_shows_profile_staff_services_and_seven_day_hours(): void
    {
        $data = $this->fixture();
        $vendor = $data['vendor'];
        $clinicItem = $data['services']['Clinic']->vendorServiceItems->first();

        Livewire::test('super_admin.manage_vendor.manage-vendor')
            ->call('viewVendor', $vendor->id)
            ->assertSet('showDetailModal', true)
            ->assertSee('Informasi vendor')
            ->assertSee($vendor->email)
            ->assertSee($vendor->contact)
            ->assertSee($vendor->address)
            ->assertSee('-7.9778, 112.6349')
            ->assertSee($vendor->description)
            ->assertSee('Staff dan akun pengguna')
            ->assertSee($data['owner']->name)
            ->assertSee($data['frontOffice']->name)
            ->assertSee('Layanan dan item layanan')
            ->assertSee($clinicItem->name)
            ->assertSee('Rp 150.000')
            ->assertSee('60 menit')
            ->assertSee('Kapasitas 3')
            ->assertSee('Jam operasional')
            ->assertSee('Senin')
            ->assertSee('Selasa')
            ->assertSee('Rabu')
            ->assertSee('Kamis')
            ->assertSee('Jumat')
            ->assertSee('Sabtu')
            ->assertSee('Minggu')
            ->assertSee('08:00 - 20:00')
            ->call('closeDetail')
            ->assertSet('showDetailModal', false);
    }

    public function test_super_admin_mitra_tc_mitr_003_edit_across_four_tabs_persists_all_changes_and_preserves_blank_password(): void
    {
        $data = $this->fixture();
        $vendor = $data['vendor'];
        $oldOwnerHash = $data['owner']->password;

        $component = Livewire::test('super_admin.manage_vendor.manage-vendor')
            ->call('editVendor', $vendor->id)
            ->assertSet('showEditModal', true);

        $editData = $component->get('editData');
        $ownerIndex = collect($editData['staff'])->search(fn (array $staff): bool => $staff['user_id'] === $data['owner']->id);
        $clinicIndex = collect($editData['services'])->search(fn (array $service): bool => $service['category_name'] === 'Clinic');
        $this->assertNotFalse($ownerIndex);
        $this->assertNotFalse($clinicIndex);

        $component
            ->set('editData.vendor.description', 'Deskripsi mitra diperbarui oleh Super Admin.')
            ->set('editData.vendor.status_verification', 'approved')
            ->set('editData.vendor.status_subscription', 'active')
            ->set('editTab', 'staff')
            ->set("editData.staff.$ownerIndex.name", 'Owner Updated')
            ->set("editData.staff.$ownerIndex.password", '')
            ->set('editTab', 'services')
            ->set("editData.services.$clinicIndex.status_service", false)
            ->set("editData.services.$clinicIndex.items.0.price", 125000)
            ->set("editData.services.$clinicIndex.items.0.duration", 60)
            ->set("editData.services.$clinicIndex.items.0.capacity", 2)
            ->set('editTab', 'hours')
            ->set('editData.hours.0.open_time', '08:00')
            ->set('editData.hours.0.close_time', '18:00')
            ->set('editData.hours.6.is_closed', true)
            ->call('saveVendor')
            ->assertHasNoErrors()
            ->assertSet('showEditModal', false)
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'])
            ->assertDispatched('pg:eventRefresh-VendorsTable');

        $freshVendor = $vendor->fresh();
        $this->assertSame('Deskripsi mitra diperbarui oleh Super Admin.', $freshVendor->description);
        $this->assertSame(VendorVerificationStatus::Approved, $freshVendor->status_verification);
        $this->assertSame(VendorSubscriptionStatus::Active, $freshVendor->status_subscription);

        $freshOwner = $data['owner']->fresh();
        $this->assertSame('Owner Updated', $freshOwner->name);
        $this->assertSame($oldOwnerHash, $freshOwner->password);
        $this->assertTrue(Hash::check('OwnerPass123', $freshOwner->password));

        $freshClinic = $data['services']['Clinic']->fresh();
        $freshItem = $freshClinic->vendorServiceItems->first();
        $this->assertFalse((bool) $freshClinic->status_service);
        $this->assertSame(125000, (int) $freshItem->price);
        $this->assertSame(60, (int) $freshItem->duration);
        $this->assertSame(2, (int) $freshItem->capacity);

        $monday = $freshVendor->vendorOperatingHours()->where('day_of_week', 0)->first();
        $sunday = $freshVendor->vendorOperatingHours()->where('day_of_week', 6)->first();
        $this->assertStringStartsWith('08:00', (string) $monday->open_time);
        $this->assertStringStartsWith('18:00', (string) $monday->close_time);
        $this->assertTrue((bool) $sunday->is_closed);
    }

    public static function invalidProfileAndStaff(): array
    {
        return [
            'empty vendor name' => ['vendor', 'name', '', 'editData.vendor.name'],
            'empty vendor address' => ['vendor', 'address', '', 'editData.vendor.address'],
            'duplicate vendor name' => ['vendor', 'name', 'otherVendor.name', 'editData.vendor.name'],
            'duplicate vendor email' => ['vendor', 'email', 'otherVendor.email', 'editData.vendor.email'],
            'duplicate vendor contact' => ['vendor', 'contact', 'otherVendor.contact', 'editData.vendor.contact'],
            'short staff password' => ['staff', 'password', '12345', 'editData.staff.0.password'],
            'duplicate staff email against other user' => ['staff', 'email', 'admin.email', 'editData.staff.0.email'],
            'duplicate staff email against other vendor' => ['staff', 'email', 'otherVendor.email', 'editData.staff.0.email'],
        ];
    }

    #[DataProvider('invalidProfileAndStaff')]
    public function test_super_admin_mitra_tc_mitr_004_invalid_profile_or_staff_rejects_and_preserves_database(
        string $section,
        string $field,
        string $source,
        string $errorKey,
    ): void {
        $data = $this->fixture();
        $vendor = $data['vendor'];
        $vendorBefore = $vendor->fresh()->getAttributes();
        $ownerBefore = $data['owner']->fresh()->getAttributes();

        $value = match ($source) {
            'otherVendor.name' => $data['otherVendor']->name,
            'otherVendor.email' => $data['otherVendor']->email,
            'otherVendor.contact' => $data['otherVendor']->contact,
            'admin.email' => $data['admin']->email,
            default => $source,
        };

        $target = $section === 'vendor' ? "editData.vendor.$field" : "editData.staff.0.$field";

        Livewire::test('super_admin.manage_vendor.manage-vendor')
            ->call('editVendor', $vendor->id)
            ->set($target, $value)
            ->call('saveVendor')
            ->assertHasErrors($errorKey)
            ->assertSet('showEditModal', true);

        $this->assertSame($vendorBefore, $vendor->fresh()->getAttributes());
        $this->assertSame($ownerBefore, $data['owner']->fresh()->getAttributes());
    }

    public static function invalidServicesAndHours(): array
    {
        return [
            'empty item name' => ['editData.services.0.items.0.name', ''],
            'negative item price' => ['editData.services.0.items.0.price', -100],
            'zero item duration' => ['editData.services.0.items.0.duration', 0],
            'zero item capacity' => ['editData.services.0.items.0.capacity', 0],
            'invalid open time format' => ['editData.hours.0.open_time', '25:99'],
        ];
    }

    #[DataProvider('invalidServicesAndHours')]
    public function test_super_admin_mitra_tc_mitr_005_invalid_service_or_hour_rejects_and_preserves_database(string $field, mixed $value): void
    {
        $data = $this->fixture();
        $vendor = $data['vendor'];
        $itemBefore = $data['services']['Clinic']->vendorServiceItems->first()->fresh()->getAttributes();
        $mondayBefore = $vendor->vendorOperatingHours()->where('day_of_week', 0)->first()->getAttributes();

        Livewire::test('super_admin.manage_vendor.manage-vendor')
            ->call('editVendor', $vendor->id)
            ->set($field, $value)
            ->call('saveVendor')
            ->assertHasErrors($field)
            ->assertSet('showEditModal', true);

        $this->assertSame($itemBefore, $data['services']['Clinic']->vendorServiceItems->first()->fresh()->getAttributes());
        $this->assertSame($mondayBefore, $vendor->vendorOperatingHours()->where('day_of_week', 0)->first()->getAttributes());
    }

    public function test_super_admin_mitra_tc_mitr_005_missing_vendor_id_returns_404(): void
    {
        $this->fixture();

        Livewire::test('super_admin.manage_vendor.manage-vendor')
            ->call('viewVendor', 999999)
            ->assertNotFound();

        Livewire::test('super_admin.manage_vendor.manage-vendor')
            ->call('editVendor', 999999)
            ->assertNotFound();
    }
}
