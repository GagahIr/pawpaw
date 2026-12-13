<?php

namespace Tests\Unit\Owner\Services;

use App\Actions\Admin\VendorServiceItem\CreateVendorServiceItem;
use App\Actions\Admin\VendorServiceItem\UpdateVendorServiceItem;
use App\Enums\StaffPosition;
use App\Models\User;
use App\Policies\VendorServicePolicy;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class ServicesRulesTest extends IsolatedComponentTestCase
{
    public function test_owner_services_tc_serv_001_owner_policy_allows_category_update(): void
    {
        $user = $this->mock(User::class);
        $user->shouldReceive('staffPosition')->once()->andReturn(StaffPosition::Owner);

        $this->assertTrue((new VendorServicePolicy)->update($user));
    }

    public function test_owner_services_tc_serv_005_front_office_policy_rejects_category_update(): void
    {
        $user = $this->mock(User::class);
        $user->shouldReceive('staffPosition')->once()->andReturn(StaffPosition::FrontOffice);

        $this->assertFalse((new VendorServicePolicy)->update($user));
    }

    public function test_owner_services_tc_serv_002_new_form_drops_previous_edit_state(): void
    {
        $component = $this->unmountedComponent('vendor.services.manage-service');
        $component->editingId = 99;
        $component->formData = ['name' => 'Old item', 'price' => 120000, 'duration' => 60];

        $component->openForm();

        $this->assertTrue($component->showForm);
        $this->assertNull($component->editingId);
        $this->assertSame(['name' => '', 'price' => '', 'duration' => ''], $component->formData);
    }

    public function test_owner_services_tc_serv_003_closing_editor_clears_state(): void
    {
        $component = $this->unmountedComponent('vendor.services.manage-service');
        $component->showForm = true;
        $component->editingId = 12;

        $component->closeForm();

        $this->assertFalse($component->showForm);
        $this->assertNull($component->editingId);
    }

    public static function invalidItems(): array
    {
        return [
            'missing fields' => [['name' => '', 'price' => '', 'duration' => ''], ['formData.name', 'formData.price', 'formData.duration']],
            'zero price and duration' => [['name' => 'Tes Item', 'price' => 0, 'duration' => 0], ['formData.price', 'formData.duration']],
            'negative price' => [['name' => 'Tes Item', 'price' => -5000, 'duration' => 60], ['formData.price']],
            'non numeric price' => [['name' => 'Tes Item', 'price' => 'abc', 'duration' => 60], ['formData.price']],
        ];
    }

    #[DataProvider('invalidItems')]
    public function test_owner_services_tc_serv_004_invalid_input_never_reaches_write_actions(array $data, array $fields): void
    {
        $component = $this->unmountedComponent('vendor.services.manage-service');
        $component->formData = $data;
        $create = $this->mock(CreateVendorServiceItem::class);
        $update = $this->mock(UpdateVendorServiceItem::class);
        $create->shouldNotReceive('execute');
        $update->shouldNotReceive('execute');

        try {
            $component->save($create, $update);
            $this->fail('Invalid item must be rejected before persistence.');
        } catch (ValidationException $exception) {
            $this->assertSame($fields, array_keys($exception->errors()));
        }
    }
}
