<?php

use App\Notifications\ClientResetPassword;
use App\Notifications\VendorResetPassword;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;

$root = dirname(__DIR__, 3);
$postgres = getenv('PAWPAW_E2E_DATABASE') === 'pgsql';
$runtime = $root.'/test-results/runtime/browser'.($postgres ? '/pgsql' : '');
$database = $runtime.'/database.sqlite';
$expectedConnection = $postgres ? 'pgsql' : 'sqlite';
$expectedDatabase = $postgres ? 'pawpaw_e2e_priority_test' : $database;
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== $expectedConnection
    || getenv('DB_DATABASE') !== $expectedDatabase || getenv('DB_URL')) {
    throw new RuntimeException('E2E requires its dedicated testing database.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Kernel::class)->bootstrap();
Vite::useHotFile($runtime.'/unused-vite.hot');
if (getenv('PAWPAW_E2E_OWNER_WORKFLOWS') === '1') {
    // Livewire selects this disk whenever APP_ENV=testing, including browser requests.
    // Use a real local disk shared by the PHP workers, contained within the test runtime.
    config(['filesystems.disks.tmp-for-tests' => [
        'driver' => 'local', 'root' => $runtime.'/storage/app/uploads', 'throw' => true,
    ]]);
}
if (! $app->environment('testing') || config('database.default') !== $expectedConnection
    || config('database.connections.'.$expectedConnection.'.database') !== $expectedDatabase
    || config('database.connections.'.$expectedConnection.'.url')) {
    throw new RuntimeException('E2E database configuration does not match the isolated test environment.');
}

Event::listen(NotificationSent::class,
    static function (NotificationSent $event) use ($runtime): void {
        if ($event->notification instanceof ClientResetPassword && $event->channel === 'mail') {
            file_put_contents($runtime.'/client-reset-links.jsonl', json_encode([
                'email' => $event->notifiable->email,
                'url' => $event->notification->toMail($event->notifiable)->actionUrl,
            ], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    });

if (getenv('PAWPAW_E2E_OWNER_LOGIN') === '1') {
    // Capture the URL after the real notification renders through the array mail transport.
    Event::listen(NotificationSent::class,
        static function (NotificationSent $event) use ($runtime): void {
            if ($event->notification instanceof VendorResetPassword && $event->channel === 'mail') {
                file_put_contents($runtime.'/owner-reset-links.jsonl', json_encode([
                    'email' => $event->notifiable->email,
                    'url' => $event->notification->toMail($event->notifiable)->actionUrl,
                ], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
            }
        });
}

// This hook exists only in the isolated PostgreSQL browser harness, never in application source.
$raceId = $_SERVER['HTTP_X_PAWPAW_RACE'] ?? '';
if ($postgres && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && preg_match('/^tc-resv-(012|013)-[a-f0-9-]+-[ab]$/', $raceId)) {
    $pid = DB::selectOne('select pg_backend_pid() as pid')->pid;
    $record = static function (string $event) use ($runtime, $raceId, $pid): void {
        file_put_contents($runtime.'/race-requests.jsonl', json_encode([
            'id' => $raceId, 'pid' => $pid, 'event' => $event, 'time' => microtime(true),
        ], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
    };
    $record('start');
    DB::listen(static function (QueryExecuted $query) use ($record): void {
        if (str_contains(strtolower($query->sql), 'for update') && str_contains($query->sql, 'vendor_service_items')) {
            $record('locked');
            usleep(750000);
        }
    });
    $app->terminating(static function () use ($record): void {
        $record('end');
    });
}

return $app;
