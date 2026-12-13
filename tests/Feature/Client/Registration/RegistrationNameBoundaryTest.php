<?php

namespace Tests\Feature\Client\Registration;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class RegistrationNameBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        Role::firstOrCreate(['name' => 'client']);
    }

    private function registration(string $name): Testable
    {
        return Livewire::test('client.auth.register')->set([
            'name' => $name, 'username' => 'client_boundary',
            'phone_number' => '081234567890', 'email' => 'boundary@example.test',
            'password' => 'Passw0rd123', 'password_confirmation' => 'Passw0rd123', 'terms' => true,
        ]);
    }

    public function test_client_tc_reg_004_rejects_three_character_name_without_creating_account(): void
    {
        $this->registration('Ana')->call('register')
            ->assertHasErrors(['name' => 'min'])
            ->assertSee('Nama lengkap minimal 4 karakter.')
            ->assertNoRedirect();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_clients', 0);
        $this->assertGuest();
    }

    public function test_client_tc_reg_004_accepts_four_character_boundary(): void
    {
        $this->registration('Anas')->call('register')->assertHasNoErrors()
            ->assertRedirect(route('client.dashboard'));

        $this->assertDatabaseHas('users', ['name' => 'Anas', 'email' => 'boundary@example.test']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_clients', 1);
        $this->assertAuthenticated();
    }
}
