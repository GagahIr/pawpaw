<?php

namespace Tests\Feature\Vendor\Services;

use App\Models\VendorServiceItem;
use App\Supports\VendorContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOwnerManagementData;
use Tests\TestCase;

class OwnerServicesPriorityTest extends TestCase
{
    use CreatesOwnerManagementData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        $this->freezeTime();
    }

    private function fixture(): array
    {
        $data = $this->createOwnerManagementFixture(false);
        app('vendor.context')->set($data['vendor']);
        URL::defaults(['subdomain' => $data['vendor']->slug]);
        $this->actingAs($data['owner'], 'vendor');

        return $data;
    }

    public function test_owner_services_tc_serv_001_toggle_persists_and_hides_category_from_client(): void
    {
        $data = $this->fixture();
        $service = $data['services']['Grooming'];
        $form = Livewire::test('vendor.services.services')->call('toggleService', $service->category_service_id)->assertHasNoErrors();
        $this->assertDatabaseHas('vendor_services', ['id' => $service->id, 'status_service' => false]);
        $this->actingAs($data['client'], 'client');
        app()->instance('vendor.context', new VendorContext);
        Livewire::test('client.booking.booking', ['slug' => $data['vendor']->slug])
            ->assertDontSeeHtml('wire:click="selectService('.$service->id.')"');
        $this->actingAs($data['owner'], 'vendor');
        app('vendor.context')->set($data['vendor']);
        $form->call('toggleService', $service->category_service_id)->assertHasNoErrors();
        $this->assertDatabaseHas('vendor_services', ['id' => $service->id, 'status_service' => true]);
    }

    public function test_owner_services_tc_serv_002_create_item_persists_and_appears_for_client(): void
    {
        $data = $this->fixture();
        $service = $data['services']['Grooming'];
        Livewire::test('vendor.services.manage-service', ['categoryServiceId' => $service->category_service_id])
            ->call('openForm')->set('formData', ['name' => 'Full Grooming Kucing', 'price' => 120000, 'duration' => 60])
            ->call('save')->assertHasNoErrors()->assertSet('showForm', false)
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: ['text' => 'Data berhasil ditambahkan.']);
        $this->assertDatabaseHas('vendor_service_items', ['vendor_service_id' => $service->id,
            'name' => 'Full Grooming Kucing', 'price' => 120000, 'duration' => 60]);
        $this->actingAs($data['client'], 'client');
        app()->instance('vendor.context', new VendorContext);
        Livewire::test('client.booking.booking', ['slug' => $data['vendor']->slug])
            ->call('selectService', $service->id)->assertSee('Full Grooming Kucing');
    }

    public function test_owner_services_tc_serv_003_edit_and_confirmed_delete_update_only_selected_items(): void
    {
        $data = $this->fixture();
        $service = $data['services']['Grooming'];
        $item = $service->vendorServiceItems->first();
        $delete = VendorServiceItem::create(['vendor_service_id' => $service->id, 'name' => 'Delete Me', 'price' => 100000, 'duration' => 60]);
        $form = Livewire::test('vendor.services.manage-service', ['categoryServiceId' => $service->category_service_id]);
        $form->call('openForm', $item->id)->set('formData', ['name' => 'Full Grooming VIP', 'price' => 150000, 'duration' => 90])
            ->call('save')->assertHasNoErrors()->assertSet('showForm', false)
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: ['text' => 'Data berhasil diperbarui.']);
        $this->assertDatabaseHas('vendor_service_items', ['id' => $item->id, 'name' => 'Full Grooming VIP', 'price' => 150000, 'duration' => 90]);
        $form->call('openDeleteConfirm', $delete->id)->assertSet('confirmDeleteId', $delete->id);
        $this->assertNotSoftDeleted($delete);
        $form->call('confirmDelete')->assertHasNoErrors()->assertSet('confirmDeleteId', null)
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: ['text' => 'Data berhasil dihapus.']);
        $this->assertSoftDeleted($delete);
        $this->assertNotSoftDeleted($item);
    }

    public static function invalidItems(): array
    {
        return ['empty create' => [false, ['', '', ''], ['formData.name', 'formData.price', 'formData.duration']],
            'zero create' => [false, ['Tes Item', 0, 0], ['formData.price', 'formData.duration']],
            'negative edit' => [true, ['Tes Item', -5000, 60], ['formData.price']],
            'non numeric edit' => [true, ['Tes Item', 'abc', 60], ['formData.price']]];
    }

    #[DataProvider('invalidItems')]
    public function test_owner_services_tc_serv_004_invalid_create_or_edit_preserves_database(bool $editing, array $values, array $fields): void
    {
        $data = $this->fixture();
        $service = $data['services']['Grooming'];
        $item = $service->vendorServiceItems->first();
        $form = Livewire::test('vendor.services.manage-service', ['categoryServiceId' => $service->category_service_id])
            ->call('openForm', $editing ? $item->id : null);
        $form->set('formData', array_combine(['name', 'price', 'duration'], $values))->call('save')->assertHasErrors($fields)->assertSet('showForm', true);
        $this->assertDatabaseCount('vendor_service_items', 3);
        $this->assertSame('Grooming Prioritas Owner', $item->fresh()->name);
    }

    public function test_owner_services_tc_serv_005_unknown_category_returns_404(): void
    {
        $data = $this->fixture();
        $this->get('http://'.$data['vendor']->slug.'.'.config('app.domain').'/admin/services/999999/manage')->assertNotFound();
    }

    public function test_owner_services_tc_serv_005_front_office_cannot_see_switch_or_force_toggle(): void
    {
        $data = $this->fixture();
        $this->actingAs($data['frontOffice'], 'vendor');
        $service = $data['services']['Grooming'];
        Livewire::test('vendor.services.services')->assertDontSeeHtml('wire:click="toggleService(')
            ->call('toggleService', $service->category_service_id)->assertForbidden();
        $this->assertDatabaseHas('vendor_services', ['id' => $service->id, 'status_service' => true]);
    }
}
