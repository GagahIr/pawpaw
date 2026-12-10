<?php

namespace Tests\Feature\Client\Reservation;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\Fixtures\CreatesClientBookingData;
use Tests\TestCase;

class BookingConcurrencyTest extends TestCase
{
    use CreatesClientBookingData;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('PAWPAW_ALLOW_PG_TEST_RESET') !== '1') {
            $this->markTestSkipped('Run explicitly with tests/Config/PHPUnit/concurrency.xml on its dedicated PostgreSQL database.');
        }
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('pawpaw_priority_test', config('database.connections.pgsql.database'));
        $this->assertEmpty(config('database.connections.pgsql.url'));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        // No RefreshDatabase transaction: child processes must see committed fixtures.
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true, '--no-interaction' => true]));
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public static function appointmentCategories(): array
    {
        return ['clinic' => ['Clinic', 'bookings_clinic'], 'grooming' => ['Grooming', 'bookings_grooming']];
    }

    #[DataProvider('appointmentCategories')]
    public function test_client_tc_resv_012_only_one_of_two_clients_obtains_last_slot(string $category, string $table): void
    {
        $this->race($category, $table, false);
    }

    public function test_client_tc_resv_013_only_one_overlapping_hotel_booking_obtains_last_capacity(): void
    {
        $this->race('Pet Hotel', 'bookings_pet_hotel', true);
    }

    private function race(string $category, string $table, bool $hotel): void
    {
        $vendor = $this->createVendor();
        $this->openEveryDay($vendor);
        $service = $this->addService($vendor, $category, [[
            'name' => 'Last Capacity', 'price' => 100000,
            'duration' => $hotel ? 1440 : 60, 'capacity' => 1,
        ]]);
        $item = $service->vendorServiceItems->first();
        $users = [$this->createClientUser(), $this->createClientUser()];
        $directory = sys_get_temp_dir().'/pawpaw-race-'.bin2hex(random_bytes(12));
        File::makeDirectory($directory, 0700, true);
        $processes = [];

        try {
            foreach ($users as $index => $user) {
                $payload = [
                    'connection' => config('database.connections.pgsql'),
                    'userId' => $user->id, 'slug' => $vendor->slug,
                    'serviceId' => $service->id, 'itemId' => $item->id,
                    'date' => now()->addDays($hotel ? 10 + $index : 5)->toDateString(),
                    'endDate' => $hotel ? now()->addDays(12 + $index)->toDateString() : null,
                    'timeSlot' => 660, 'index' => $index,
                ];
                $input = $directory.'/input-'.$index.'.json';
                file_put_contents($input, json_encode($payload, JSON_THROW_ON_ERROR));
                chmod($input, 0600);
                $process = new Process([PHP_BINARY, base_path('tests/Support/Concurrency/booking-race-worker.php'), $input], base_path(), [
                    'APP_ENV' => 'testing', 'PAWPAW_ALLOW_PG_TEST_RESET' => '1',
                    'APP_KEY' => config('app.key'), 'DB_URL' => '',
                    'APP_CONFIG_CACHE' => $directory.'/unused-config.php',
                ]);
                $process->setTimeout(30)->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 15;
            while (! is_file($directory.'/ready-0') || ! is_file($directory.'/ready-1')) {
                foreach ($processes as $process) {
                    $this->assertTrue($process->isRunning(), $process->getErrorOutput().$process->getOutput());
                }
                $this->assertLessThan($deadline, microtime(true), 'Workers did not reach the start barrier.');
                usleep(10000);
            }
            touch($directory.'/release');
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput().$process->getOutput());
                $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }
            $this->assertNotSame($results[0]['pid'], $results[1]['pid']);
            $this->assertLessThan(min($results[0]['end'], $results[1]['end']), max($results[0]['start'], $results[1]['start']), 'The requests must overlap in time.');
            $winners = array_values(array_filter($results, fn (array $result): bool => $result['status'] === 'created'));
            $losers = array_values(array_filter($results, fn (array $result): bool => $result['status'] === 'rejected'));
            $this->assertCount(1, $winners);
            $this->assertCount(1, $losers);
            $this->assertSame($hotel
                ? ['end_date' => ['Kapasitas pet hotel penuh pada rentang tanggal tersebut.']]
                : ['time_slot' => ['Slot sudah penuh.']], $losers[0]['errors']);
            $this->assertDatabaseCount($table, 1);
            $booking = DB::table($table)->sole();
            $this->assertSame('pending', $booking->status);
            $this->assertSame((int) $item->id, (int) $booking->vendor_service_item_id);
            $winnerIndex = $winners[0]['index'];
            $this->assertSame((int) $users[$winnerIndex]->userClient->id, (int) $booking->user_client_id);
            if ($hotel) {
                $this->assertSame(now()->addDays(10 + $winnerIndex)->toDateString(), substr($booking->start_date, 0, 10));
                $this->assertSame(now()->addDays(12 + $winnerIndex)->toDateString(), substr($booking->end_date, 0, 10));
            } else {
                $this->assertSame(now()->addDays(5)->toDateString(), substr($booking->booking_date, 0, 10));
                $this->assertSame(660, (int) $booking->time_slot);
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            File::deleteDirectory($directory);
        }
    }
}
