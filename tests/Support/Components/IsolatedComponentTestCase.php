<?php

namespace Tests\Support\Components;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Factory;
use Illuminate\Validation\PresenceVerifierInterface;
use Illuminate\Validation\Validator;
use Livewire\Component;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Boot the component compiler, but never mount/render a component or connect to a database.
 * The presence verifier is a collaborator stub; application validation rules remain unchanged.
 */
abstract class IsolatedComponentTestCase extends TestCase
{
    private ?ConnectionResolverInterface $previousResolver = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->previousResolver = Model::getConnectionResolver();
        $resolver = $this->createMock(ConnectionResolverInterface::class);
        $resolver->expects($this->never())->method('connection');
        Model::setConnectionResolver($resolver);
    }

    protected function tearDown(): void
    {
        if ($this->previousResolver !== null) {
            Model::setConnectionResolver($this->previousResolver);
        }
        parent::tearDown();
    }

    protected function unmountedComponent(string $name): Component
    {
        return app('livewire')->new($name);
    }

    /** @return array<string, mixed> */
    protected function componentRules(Component $component, string $method = 'getRules', array $arguments = []): array
    {
        // Booking keeps its rules private, so read that existing rule set without copying it.
        return (new ReflectionMethod($component, $method))->invokeArgs($component, $arguments);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $rules
     */
    protected function validatorFor(Component $component, array $data, ?array $rules = null): Validator
    {
        $presence = $this->createMock(PresenceVerifierInterface::class);
        $presence->method('getCount')->willReturn(0);
        $presence->method('getMultiCount')->willReturn(0);
        $factory = new Factory(app('translator'), app());
        $factory->setPresenceVerifier($presence);

        return $factory->make(
            $data,
            $rules ?? $this->componentRules($component),
            (new ReflectionMethod($component, 'getMessages'))->invoke($component),
            (new ReflectionMethod($component, 'getValidationAttributes'))->invoke($component),
        );
    }
}
