<?php

namespace Tests\Feature\SuperAdmin\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_login_and_access_dashboard(): void
    {
        $user = $this->user('super_admin');

        Livewire::test('super_admin.auth.login')
            ->set('email', $user->email)
            ->set('password', 'password123')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('super_admin.dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
        $this->get(route('super_admin.dashboard'))->assertOk();
    }

    public function test_non_super_admin_cannot_login_through_super_admin_form(): void
    {
        $user = $this->user('client');

        Livewire::test('super_admin.auth.login')
            ->set('email', $user->email)
            ->set('password', 'password123')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest('web');
    }

    public function test_super_admin_routes_use_web_guard(): void
    {
        $user = $this->user('super_admin');
        Auth::guard('web')->login($user);

        $this->get(route('super_admin.login'))->assertRedirect(route('super_admin.dashboard'));

        $this->post(route('super_admin.logout'))->assertRedirect(route('super_admin.login'));
        $this->assertGuest('web');
    }

    public function test_client_cannot_access_super_admin_dashboard(): void
    {
        $user = $this->user('client');
        Auth::guard('client')->login($user);

        $this->get(route('super_admin.dashboard'))->assertRedirect(route('super_admin.login'));
    }

    private function user(string $roleName): User
    {
        $role = Role::create(['name' => $roleName]);

        return User::factory()->create([
            'email' => $roleName.'@example.com',
            'phone_number' => '08'.str_pad((string) $role->id, 10, '0'),
            'password' => 'password123',
            'role_id' => $role->id,
        ]);
    }
}
