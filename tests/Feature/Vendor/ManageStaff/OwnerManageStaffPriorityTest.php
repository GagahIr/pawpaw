<?php

namespace Tests\Feature\Vendor\ManageStaff;

use App\Models\User;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOwnerManagementData;
use Tests\TestCase;

class OwnerManageStaffPriorityTest extends TestCase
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

    public function test_owner_manage_staff_tc_staff_001_create_edit_delete_sync_user_and_staff(): void
    {
        $data = $this->fixture();
        $form = Livewire::test('vendor.manage_staff.manage')->call('toggleForm')->set('formData', [
            'name' => 'Staff FO Satu', 'email' => 'fo1@klinik.id', 'phone_number' => '081234000111',
            'password' => 'PasswordFO123', 'position' => 'front_office',
        ])->call('save')->assertHasNoErrors()->assertSet('showForm', false)
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $user = User::where('email', 'fo1@klinik.id')->sole();
        $staff = VendorStaff::where('user_id', $user->id)->sole();
        $this->assertTrue(Hash::check('PasswordFO123', $user->password));
        $this->assertSame('front_office', $user->role->name);
        $this->assertSame($data['vendor']->id, $staff->vendor_id);
        $oldHash = $user->password;
        $form->call('edit', $staff->id)->set('formData.name', 'Staff FO Updated')->call('save')->assertHasNoErrors()
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $this->assertSame('Staff FO Updated', $user->fresh()->name);
        $this->assertSame($oldHash, $user->fresh()->password);
        $form->call('confirmDelete', $staff->id)->assertSet('deletingStaffId', $staff->id);
        $this->assertModelExists($staff);
        $form->call('delete')->assertSet('deletingStaffId', null)->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $this->assertModelMissing($staff);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public static function invalidStaff(): array
    {
        return ['empty' => ['', '', '', '', 'front_office', ['formData.name', 'formData.email', 'formData.phone_number', 'formData.password']],
            'duplicate email' => ['Staff', 'duplicate', '081234000111', 'PasswordFO123', 'front_office', ['formData.email']],
            'duplicate phone' => ['Staff', 'fo@example.test', 'duplicate', 'PasswordFO123', 'front_office', ['formData.phone_number']],
            'short password' => ['Staff', 'fo@example.test', '081234000111', '123', 'front_office', ['formData.password']],
            'elevated role' => ['Staff', 'fo@example.test', '081234000111', 'PasswordFO123', 'owner', ['formData.position']]];
    }

    #[DataProvider('invalidStaff')]
    public function test_owner_manage_staff_tc_staff_003_invalid_data_does_not_create_user(string $name, string $email, string $phone, string $password, string $position, array $errors): void
    {
        $data = $this->fixture();
        $before = User::count();
        Livewire::test('vendor.manage_staff.manage')->set('formData', [
            'name' => $name, 'email' => $email === 'duplicate' ? $data['owner']->email : $email,
            'phone_number' => $phone === 'duplicate' ? $data['owner']->phone_number : $phone,
            'password' => $password, 'position' => $position,
        ])->call('save')->assertHasErrors($errors);
        $this->assertSame($before, User::count());
    }

    public static function forbiddenMethods(): array
    {
        return ['create form' => ['toggleForm'], 'save' => ['save'], 'edit' => ['edit'], 'confirm delete' => ['confirmDelete'], 'delete' => ['delete']];
    }

    #[DataProvider('forbiddenMethods')]
    public function test_owner_manage_staff_tc_staff_003_front_office_cannot_force_actions(string $method): void
    {
        $data = $this->fixture();
        $staff = VendorStaff::where('user_id', $data['frontOffice']->id)->sole();
        $form = Livewire::actingAs($data['frontOffice'], 'vendor')->test('vendor.manage_staff.manage');
        $args = in_array($method, ['edit', 'confirmDelete'], true) ? [$staff->id] : [];
        $form->call($method, ...$args)->assertForbidden();
        $this->assertModelExists($staff);
    }
}
