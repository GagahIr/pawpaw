<?php

namespace Tests\Browser\Owner;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class OperationsTest extends DuskTestCase
{
    private function openOperations(Browser $browser, array $data): void
    {
        $this->loginOwner($browser, $data);
        $browser->visitReady($data['base'].'/admin/operations')->waitFor('input[type="time"]');
    }

    private function hour(int $day, string $field): string
    {
        return 'input[wire\\:model="operatingHours.'.$day.'.'.$field.'"]';
    }

    public function test_owner_operations_tc_ops_001_saved_hours_change_client_slots_and_clinic_profile(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $owner, Browser $client) use ($data): void {
            $this->openOperations($owner, $data);
            $this->setNativeValue($owner, $this->hour(0, 'open_time'), '08:00');
            $this->setNativeValue($owner, $this->hour(0, 'close_time'), '20:00');
            $owner->press('Simpan Perubahan')->waitForText('Data berhasil diperbarui.');
            $saved = $this->fixture('inspect-owner-management', (string) $data['vendorId'])['hours'][0];
            $this->assertSame('08:00:00', $saved['open_time']);
            $owner->refresh()->waitFor('input[type="time"]')->assertInputValue($this->hour(0, 'close_time'), '20:00:00');
            $this->openClientBooking($client, $data, 'Clinic');
            $this->selectBookingDate($client, 'bookingDate', 'Tanggal kunjungan', $data['monday']);
            $client->waitFor('button[aria-label="Pilih jam 08:00"]')->assertVisible('button[aria-label="Pilih jam 08:00"]')->assertVisible('button[aria-label="Pilih jam 19:00"]')->visitReady('/clinic/'.$data['slug'])->scrollIntoView('.clinic-hours')->waitFor('.clinic-hours');
            $this->assertMatchesRegularExpression('/08:00\s*[-\x{2013}]\s*20:00/u', $client->text('.clinic-hours'));
        });
    }

    public function test_owner_operations_tc_ops_002_closed_sunday_has_null_hours_and_disabled_client_dates(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $owner, Browser $client) use ($data): void {
            $this->openOperations($owner, $data);
            $owner->click('[wire\\:model\\.live="operatingHours.6.is_closed"]')->waitUntilMissing($this->hour(6, 'open_time'))->press('Simpan Perubahan')->waitForText('Data berhasil diperbarui.');
            $saved = $this->fixture('inspect-owner-management', (string) $data['vendorId'])['hours'][6];
            $this->assertTrue($saved['is_closed']);
            $this->assertNull($saved['open_time']);
            $this->assertNull($saved['close_time']);
            $this->openClientBooking($client, $data, 'Clinic');
            $closedButtons = [];
            $client->waitUsing(30, 100, function () use ($client, &$closedButtons): bool {
                $closedButtons = $client->driver->executeScript('return [...document.querySelectorAll("button")].filter(el=>el.textContent.includes("Tutup")).map(el=>el.disabled);');

                return $closedButtons !== [];
            });
            $this->assertNotEmpty($closedButtons);
            $this->assertNotContains(false, $closedButtons);
            $client->visitReady('/clinic/'.$data['slug'])->scrollIntoView('.clinic-hours')->waitFor('.clinic-hours')->assertSeeIn('.clinic-hours', 'Minggu')->assertSeeIn('.clinic-hours', 'Tutup');
        });
    }

    public function test_owner_operations_tc_ops_003_quick_copy_to_weekdays_and_all_days_persists(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openOperations($browser, $data);
            $this->setNativeValue($browser, $this->hour(0, 'close_time'), '18:00');
            $browser->press('Terapkan Senin ke Selasa-Jumat')->waitForText('Jam operasional Senin berhasil diterapkan ke Selasa-Jumat');
            foreach ([1, 2, 3, 4] as $day) {
                $browser->assertInputValue($this->hour($day, 'close_time'), '18:00');
            }
            $browser->press('Salin waktu ini ke semua hari')->waitForText('Jam operasional berhasil disalin ke semua hari')->press('Simpan Perubahan')->waitForText('Data berhasil diperbarui.');
            foreach ($this->fixture('inspect-owner-management', (string) $data['vendorId'])['hours'] as $hour) {
                $this->assertSame('18:00:00', $hour['close_time']);
            }
        });
    }

    public static function invalidHours(): array
    {
        return ['reversed' => ['19:00', '09:00'], 'equal' => ['09:00', '09:00'], 'empty-open' => ['', '17:00'], 'empty-close' => ['09:00', '']];
    }

    #[DataProvider('invalidHours')]
    public function test_owner_operations_tc_ops_004_invalid_hours_reject_without_database_change(string $open, string $close): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data, $open, $close): void {
            $this->openOperations($browser, $data);
            $this->setNativeValue($browser, $this->hour(0, 'open_time'), $open);
            $this->setNativeValue($browser, $this->hour(0, 'close_time'), $close);
            $this->observeRequests($browser);
            $this->pressReady($browser, 'Simpan Perubahan');
            $this->assertSame(200, $this->responseStatus($browser, 'save'));
            $browser->waitUsing(10, 100, fn () => $browser->elements('[data-flux-error]:not(.hidden)') !== [] || str_contains((string) $browser->driver->executeScript('return document.body.innerText;'), 'Data berhasil diperbarui.'));
            $this->assertNotEmpty($browser->elements('[data-flux-error]:not(.hidden)'), 'Invalid operating hours must be rejected with a validation error.');
            $saved = $this->fixture('inspect-owner-management', (string) $data['vendorId'])['hours'][0];
            $this->assertSame('09:00:00', $saved['open_time']);
            $this->assertSame('17:00:00', $saved['close_time']);
        });
    }

    public function test_owner_operations_tc_ops_005_navigation_discards_unsaved_hours(): void
    {
        $data = $this->fixture('owner-management-empty');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openOperations($browser, $data);
            $this->setNativeValue($browser, $this->hour(0, 'open_time'), '07:00');
            $browser->press('Terapkan Senin ke Selasa-Jumat')->waitForText('Jam operasional Senin berhasil diterapkan ke Selasa-Jumat')->clickLink('Dashboard')->clickLink('Mitra Operations')->waitFor('input[type="time"]')->assertInputValue($this->hour(0, 'open_time'), '09:00:00');
            foreach ($this->fixture('inspect-owner-management', (string) $data['vendorId'])['hours'] as $hour) {
                $this->assertSame('09:00:00', $hour['open_time']);
            }
        });
    }
}
