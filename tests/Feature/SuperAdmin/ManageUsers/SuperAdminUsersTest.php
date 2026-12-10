<?php

namespace Tests\Feature\SuperAdmin\ManageUsers;

use App\Livewire\SuperAdmin\Datatables\UsersTable;
use App\Models\User;
use App\Models\UserClient;
use App\Models\VendorStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\CreatesSuperAdminData;
use Tests\TestCase;

class SuperAdminUsersTest extends TestCase
{
    use CreatesSuperAdminData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    private function fixture(): array
    {
        $data = $this->superAdminFixture();
        $this->actingAs($data['admin'], 'web');

        return $data;
    }

    private function validForm(array $data, string $type = 'client'): array
    {
        return ['name' => 'Budi Client Baru', 'username' => 'budi_client_baru', 'email' => 'budi.client@example.test',
            'phone_number' => '08123450001', 'password' => 'Passw0rd123', 'account_type' => $type,
            'role_id' => $type === 'client' ? $data['client']->role_id : $data['staff']->role_id,
            'vendor_id' => $data['vendor']->id, 'position' => 'front_office'];
    }

    public function test_super_admin_users_tc_user_001_list_search_email_filter_and_complete_details(): void
    {
        $data = $this->fixture();
        Livewire::test(UsersTable::class)->assertSee($data['client']->name)->assertSee($data['staff']->name)->assertDontSee($data['admin']->email)
            ->set('search', 'Amanda')->assertSee($data['client']->name)->assertDontSee($data['staff']->name)
            ->set('search', '')->set('filters.input_text.email', $data['staff']->email)->set('filters.input_text_options.email', 'contains')
            ->assertSee($data['staff']->name)->assertDontSee($data['client']->name);
        Livewire::test('super_admin.manage_user.manage-user')->call('viewUser', $data['staff']->id)
            ->assertSet('showDetail', true)->assertSee($data['staff']->name)->assertSee($data['staff']->email)
            ->assertSee($data['staff']->username)->assertSee($data['staff']->phone_number)->assertSee('Staff vendor')
            ->assertSee('front_office')->assertSee($data['vendor']->name);
    }

    public static function accountTypes(): array
    {
        return ['client' => ['client'], 'staff' => ['staff']];
    }

    #[DataProvider('accountTypes')]
    public function test_super_admin_users_tc_user_002_creates_hashed_account_and_correct_exclusive_relation(string $type): void
    {
        $data = $this->fixture();
        Livewire::test('super_admin.manage_user.manage-user')->call('createUser')->set('form', $this->validForm($data, $type))
            ->call('saveUser')->assertHasNoErrors()->assertSet('showEditor', false)
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'])->assertDispatched('pg:eventRefresh-UsersTable');
        $user = User::where('email', 'budi.client@example.test')->sole();
        $this->assertTrue(Hash::check('Passw0rd123', $user->password));
        $this->assertSame($type === 'client', UserClient::where('user_id', $user->id)->exists());
        $this->assertSame($type === 'staff', VendorStaff::where('user_id', $user->id)->where('vendor_id', $data['vendor']->id)->exists());
        Livewire::test(UsersTable::class)->set('search', $user->email)->assertSee($user->name);
    }

    public function test_super_admin_users_tc_user_003_edit_preserves_blank_password_and_rehashes_new_password(): void
    {
        $data = $this->fixture();
        $user = $data['client'];
        $oldHash = $user->password;
        $form = Livewire::test('super_admin.manage_user.manage-user')->call('editUser', $user->id)->set('form.name', 'Budi Updated')
            ->call('saveUser')->assertHasNoErrors()->assertDispatched('pg:eventRefresh-UsersTable');
        $this->assertSame('Budi Updated', $user->fresh()->name);
        $this->assertSame($oldHash, $user->fresh()->password);
        $form->call('editUser', $user->id)->set('form.password', 'NewPass1234')->call('saveUser')->assertHasNoErrors();
        $this->assertNotSame($oldHash, $user->fresh()->password);
        $this->assertTrue(Hash::check('NewPass1234', $user->fresh()->password));
        $this->assertSame(1, UserClient::where('user_id', $user->id)->count());
    }

    public function test_super_admin_users_tc_user_004_delete_must_soft_delete_as_spreadsheet_requires(): void
    {
        $data = $this->fixture();
        $user = $data['client'];
        Livewire::test('super_admin.manage_user.manage-user')->call('confirmDeleteUser', $user->id)->assertSet('showDeleteConfirmation', true)
            ->call('deleteUser')->assertSet('showDeleteConfirmation', false)->assertDispatched('pg:eventRefresh-UsersTable')
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        Livewire::test(UsersTable::class)->assertDontSee($user->email);
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_super_admin_users_tc_user_004_unbooked_account_is_retained_with_deleted_at(): void
    {
        $this->fixture();
        $user = $this->createClientUser();
        Livewire::test('super_admin.manage_user.manage-user')->call('confirmDeleteUser', $user->id)->call('deleteUser')
            ->assertSet('showDeleteConfirmation', false)->assertDispatched('pg:eventRefresh-UsersTable');
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public static function invalidAccounts(): array
    {
        return ['missing name' => ['name', '', 'form.name'], 'missing email' => ['email', '', 'form.email'],
            'missing phone' => ['phone_number', '', 'form.phone_number'], 'missing password' => ['password', '', 'form.password'],
            'email format' => ['email', 'invalid', 'form.email'], 'duplicate email' => ['email', 'duplicate', 'form.email'],
            'duplicate username' => ['username', 'duplicate', 'form.username'], 'duplicate phone' => ['phone_number', 'duplicate', 'form.phone_number'],
            'short password' => ['password', '123', 'form.password'], 'staff missing vendor' => ['vendor_id', '', 'form.vendor_id']];
    }

    #[DataProvider('invalidAccounts')]
    public function test_super_admin_users_tc_user_005_invalid_create_preserves_database(string $field, string $value, string $error): void
    {
        $data = $this->fixture();
        $before = User::count();
        $payload = $this->validForm($data, $field === 'vendor_id' ? 'staff' : 'client');
        $payload[$field] = $value === 'duplicate' ? $data['client']->{$field} : $value;
        Livewire::test('super_admin.manage_user.manage-user')->call('createUser')->set('form', $payload)->call('saveUser')->assertHasErrors($error);
        $this->assertSame($before, User::count());
        $this->assertDatabaseMissing('users', ['name' => 'Budi Client Baru']);
    }

    public function test_super_admin_users_tc_user_005_invalid_edit_preserves_account_and_password(): void
    {
        $data = $this->fixture();
        $before = $data['client']->fresh()->getAttributes();
        Livewire::test('super_admin.manage_user.manage-user')->call('editUser', $data['client']->id)->set('form.email', $data['staff']->email)
            ->set('form.password', '123')->call('saveUser')->assertHasErrors(['form.email', 'form.password']);
        $this->assertSame($before, $data['client']->fresh()->getAttributes());
    }

    public static function selfDeleteActions(): array
    {
        return ['confirmation' => ['confirmDeleteUser'], 'forced delete' => ['deleteUser']];
    }

    #[DataProvider('selfDeleteActions')]
    public function test_super_admin_users_tc_user_006_self_delete_returns_403_and_preserves_admin(string $method): void
    {
        $data = $this->fixture();
        $form = Livewire::test('super_admin.manage_user.manage-user')->set('selectedUserId', $data['admin']->id);
        $form->call($method, ...($method === 'confirmDeleteUser' ? [$data['admin']->id] : []))->assertForbidden();
        $this->assertModelExists($data['admin']);
        $this->assertAuthenticatedAs($data['admin'], 'web');
    }

    public function test_super_admin_users_tc_user_006_manual_suspend_gap_and_automatic_threshold_are_distinguished(): void
    {
        $data = $this->fixture();
        $actions = (new UsersTable)->actions($data['client']);
        $this->assertSame(['view', 'edit', 'delete'], array_map(fn ($button) => $button->action, $actions));
        $data['client']->userClient->update(['count_fake_booking' => 5]);
        $this->actingAs($data['client'], 'client')->get(route('client.dashboard'))->assertRedirect(route('client.blocked-account'));
    }
}
