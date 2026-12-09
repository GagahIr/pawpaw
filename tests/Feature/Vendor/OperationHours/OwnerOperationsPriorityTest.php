<?php

namespace Tests\Feature\Vendor\OperationHours;

use App\Models\VendorOperatingHour;
use App\Supports\VendorContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOwnerManagementData;
use Tests\TestCase;

class OwnerOperationsPriorityTest extends TestCase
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

    public function test_owner_operations_tc_ops_001_saves_hours_and_changes_client_booking_slots(): void
    {
        $data = $this->fixture();
        Livewire::test('vendor.operation_hours.form')->set('operatingHours.0.open_time', '08:00')
            ->set('operatingHours.0.close_time', '20:00')->call('save')->assertHasNoErrors()
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'], slots: ['text' => 'Data berhasil diperbarui.']);
        $hour = VendorOperatingHour::where('vendor_id', $data['vendor']->id)->where('day_of_week', 0)->sole();
        $this->assertSame('08:00', substr($hour->open_time, 0, 5));
        $this->assertSame('20:00', substr($hour->close_time, 0, 5));
        Livewire::test('vendor.operation_hours.form')->assertSet('operatingHours.0.open_time', $hour->open_time);
        $this->actingAs($data['client'], 'client');
        app()->instance('vendor.context', new VendorContext);
        $service = $data['services']['Clinic'];
        $date = now()->next('Monday')->toDateString();
        Livewire::test('client.booking.booking', ['slug' => $data['vendor']->slug])
            ->call('selectService', $service->id)->call('selectItem', $service->vendorServiceItems->first()->id)
            ->call('selectDate', $date)->assertSee('08:00')->assertSee('19:00');
    }

    public function test_owner_operations_tc_ops_002_closed_day_persists_null_times_and_client_rejects_booking(): void
    {
        $data = $this->fixture();
        Livewire::test('vendor.operation_hours.form')->set('operatingHours.6.is_closed', true)
            ->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('vendor_operating_hours', ['vendor_id' => $data['vendor']->id,
            'day_of_week' => 6, 'is_closed' => true, 'open_time' => null, 'close_time' => null]);
        $this->actingAs($data['client'], 'client');
        app()->instance('vendor.context', new VendorContext);
        $service = $data['services']['Clinic'];
        Livewire::test('client.booking.booking', ['slug' => $data['vendor']->slug])
            ->call('selectService', $service->id)->call('selectItem', $service->vendorServiceItems->first()->id)
            ->call('selectDate', now()->next('Sunday')->toDateString())->assertSee('Vendor tutup pada tanggal ini.');
    }

    public function test_owner_operations_tc_ops_003_copy_actions_only_persist_after_save(): void
    {
        $data = $this->fixture();
        $form = Livewire::test('vendor.operation_hours.form')->set('operatingHours.0.open_time', '09:00')
            ->set('operatingHours.0.close_time', '18:00')->call('applyToWeekdays')
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        foreach (range(1, 4) as $day) {
            $form->assertSet('operatingHours.'.$day.'.close_time', '18:00');
        }
        $form->assertSet('operatingHours.5.close_time', '17:00:00')->call('copyToAll', 0)->call('save')->assertHasNoErrors();
        $this->assertSame(7, VendorOperatingHour::where('vendor_id', $data['vendor']->id)
            ->where('open_time', '09:00')->where('close_time', '18:00')->count());
    }

    public static function invalidHours(): array
    {
        return ['reversed' => ['19:00', '09:00'], 'equal' => ['09:00', '09:00'],
            'missing open' => ['', '17:00'], 'missing close' => ['09:00', '']];
    }

    #[DataProvider('invalidHours')]
    public function test_owner_operations_tc_ops_004_rejects_invalid_hours_and_preserves_stored_schedule(string $open, string $close): void
    {
        $data = $this->fixture();
        Livewire::test('vendor.operation_hours.form')->set('operatingHours.0.open_time', $open)
            ->set('operatingHours.0.close_time', $close)->call('save')
            ->assertHasErrors();
        $this->assertDatabaseHas('vendor_operating_hours', ['vendor_id' => $data['vendor']->id,
            'day_of_week' => 0, 'open_time' => '09:00', 'close_time' => '17:00']);
    }

    public function test_owner_operations_tc_ops_005_remount_discards_unsaved_edits_and_copies(): void
    {
        $data = $this->fixture();
        Livewire::test('vendor.operation_hours.form')->set('operatingHours.0.open_time', '07:00')->call('applyToWeekdays');
        Livewire::test('vendor.operation_hours.form')->assertSet('operatingHours.0.open_time', '09:00:00')
            ->assertSet('operatingHours.1.open_time', '09:00:00');
        $this->assertSame(7, VendorOperatingHour::where('vendor_id', $data['vendor']->id)->where('open_time', '09:00')->count());
    }
}
