<?php

namespace Tests\Unit\SuperAdmin\ManageUsers;

use App\Models\User;
use App\Models\UserClient;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Components\IsolatedComponentTestCase;

class UserRulesTest extends IsolatedComponentTestCase
{
    public function test_super_admin_users_tc_user_003_edit_mapping_never_exposes_existing_password(): void
    {
        $user = (new User)->setRawAttributes(['id' => 8, 'name' => 'Amanda', 'email' => 'amanda@example.test', 'phone_number' => '081234567890', 'role_id' => 2, 'password' => 'existing-hash']);
        $user->setRelation('userClient', new UserClient)->setRelation('vendorStaff', collect());
        $form = $this->unmountedComponent('super_admin.manage_user.manage-user');
        $mapped = (new ReflectionMethod($form, 'mapUser'))->invoke($form, $user);
        $this->assertSame('', $mapped['password']);
        $this->assertSame('client', $mapped['account_type']);
        $this->assertSame('amanda@example.test', $mapped['email']);
    }

    public static function selfDeleteMethods(): array
    {
        return ['confirmation' => ['confirmDeleteUser'], 'delete' => ['deleteUser']];
    }

    #[DataProvider('selfDeleteMethods')]
    public function test_super_admin_users_tc_user_006_self_delete_aborts_before_database_access(string $method): void
    {
        $guard = $this->mock(StatefulGuard::class);
        $guard->shouldReceive('id')->andReturn(8);
        Auth::shouldReceive('guard')->with('web')->andReturn($guard);
        $form = $this->unmountedComponent('super_admin.manage_user.manage-user');
        $form->selectedUserId = 8;
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Akun sendiri tidak dapat dihapus.');
        $form->{$method}(...($method === 'confirmDeleteUser' ? [8] : []));
    }
}
