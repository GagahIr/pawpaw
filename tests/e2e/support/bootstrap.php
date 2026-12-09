<?php

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 3);
$runtime = $root.'/tests/e2e/.runtime';
$database = $runtime.'/database.sqlite';
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== $database || getenv('DB_URL')) {
    throw new RuntimeException('E2E requires its dedicated testing SQLite database.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== $database) {
    throw new RuntimeException('E2E database configuration does not match the isolated test environment.');
}

return $app;
