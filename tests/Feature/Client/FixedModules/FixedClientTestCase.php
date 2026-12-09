<?php

namespace Tests\Feature\Client\FixedModules;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\CreatesClientBookingData;
use Tests\TestCase;

abstract class FixedClientTestCase extends TestCase
{
    use CreatesClientBookingData;
    use RefreshDatabase;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32)), 'app.domain' => 'localhost']);
        $this->withoutVite();
        $this->freezeTime();
        $this->client = $this->createClientUser([
            'name' => 'Amanda Dealova', 'username' => 'amandadealova',
            'email' => 'amanda@example.test', 'password' => 'Passw0rd123',
            'phone_number' => '081234567890',
        ]);
    }

    protected function component(string $componentClass, mixed $data = []): Testable
    {
        return Livewire::actingAs($this->client, 'client')->test($componentClass, $data);
    }
}
