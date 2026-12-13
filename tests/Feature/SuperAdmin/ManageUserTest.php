<?php

namespace Tests\Feature\SuperAdmin;

use App\Actions\SuperAdmin\Users\SaveManagedUserAction;
use App\Enums\StaffPosition;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManageUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_action_can_create_a_client_account(): void
    {
        $role = Role::create(['name' => 'client']);

        $user = app(SaveManagedUserAction::class)->execute(null, [
            'name' => 'Client Test', 'username' => 'client-test', 'email' => 'client@example.com',
            'phone_number' => '081234567890', 'password' => 'password123', 'account_type' => 'client',
            'role_id' => $role->id, 'vendor_id' => null, 'position' => null,
        ]);

        $this->assertInstanceOf(User::class, $user);
        $this->assertDatabaseHas('user_clients', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('vendor_staff', ['user_id' => $user->id]);
    }

    public function test_super_admin_action_can_create_and_reassign_a_vendor_staff_account(): void
    {
        $role = Role::create(['name' => 'front_office']);
        $vendor = Vendor::factory()->create();

        $user = app(SaveManagedUserAction::class)->execute(null, [
            'name' => 'Staff Test', 'username' => 'staff-test', 'email' => 'staff@example.com',
            'phone_number' => '081234567891', 'password' => 'password123', 'account_type' => 'staff',
            'role_id' => $role->id, 'vendor_id' => $vendor->id, 'position' => StaffPosition::FrontOffice->value,
        ]);

        $this->assertDatabaseHas('vendor_staff', ['user_id' => $user->id, 'vendor_id' => $vendor->id]);
        $this->assertDatabaseMissing('user_clients', ['user_id' => $user->id]);

        app(SaveManagedUserAction::class)->execute($user, [
            'name' => 'Staff Reassigned', 'username' => 'staff-test', 'email' => 'staff@example.com',
            'phone_number' => '081234567891', 'password' => '', 'account_type' => 'client',
            'role_id' => $role->id, 'vendor_id' => null, 'position' => null,
        ]);

        $this->assertDatabaseHas('user_clients', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('vendor_staff', ['user_id' => $user->id]);
    }
}
