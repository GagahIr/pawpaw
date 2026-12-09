<?php

use App\Actions\Client\Booking\BookingAction;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('PAWPAW_ALLOW_PG_TEST_RESET') !== '1') {
    throw new RuntimeException('The booking worker is CLI-only and testing-only.');
}
$input = $argv[1] ?? '';
$data = json_decode(file_get_contents($input), true, 512, JSON_THROW_ON_ERROR);
if (($data['connection']['database'] ?? '') !== 'pawpaw_priority_test'
    || ($data['connection']['driver'] ?? '') !== 'pgsql' || ! empty($data['connection']['url'])) {
    throw new RuntimeException('The booking worker requires the isolated PostgreSQL test database.');
}
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $data['connection']]);
DB::purge('pgsql');
$user = User::findOrFail($data['userId']);
$pid = DB::selectOne('select pg_backend_pid() as pid')->pid;

// Extend the real lock's lifetime, without replacing the query or its result.
// The second process must contend for the same PostgreSQL row lock.
DB::listen(function (QueryExecuted $query): void {
    if (str_contains(strtolower($query->sql), 'for update') && str_contains($query->sql, 'vendor_service_items')) {
        usleep(500000);
    }
});
$directory = dirname($input);
touch($directory.'/ready-'.$data['index']);
$deadline = microtime(true) + 15;
while (! is_file($directory.'/release')) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('The parent did not release the start barrier.');
    }
    usleep(10000);
}
$result = ['index' => $data['index'], 'pid' => $pid, 'start' => microtime(true)];
try {
    $booking = $app->make(BookingAction::class)->execute(
        $user, $data['slug'], $data['serviceId'], $data['itemId'],
        $data['date'], $data['timeSlot'], $data['endDate'],
    );
    $result += ['status' => 'created', 'bookingId' => $booking->id];
} catch (ValidationException $exception) {
    $result += ['status' => 'rejected', 'errors' => $exception->errors()];
}
$result['end'] = microtime(true);
echo json_encode($result, JSON_THROW_ON_ERROR);
