<?php

use Illuminate\Http\Request;

$root = dirname(__DIR__, 3);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$public = realpath($root.'/public');
$file = realpath($public.$path);
if ($file && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file)) {
    return false;
}

if (str_starts_with($path, '/storage/')) {
    $storage = realpath($root.'/test-results/runtime/browser'.(getenv('PAWPAW_E2E_DATABASE') === 'pgsql' ? '/pgsql' : '').'/storage/app/public');
    $image = $storage ? realpath($storage.'/'.substr($path, strlen('/storage/'))) : false;
    if ($image && str_starts_with($image, $storage.DIRECTORY_SEPARATOR) && is_file($image)) {
        header('Content-Type: '.mime_content_type($image));
        readfile($image);

        return;
    }
    http_response_code(404);

    return;
}

$app = require __DIR__.'/bootstrap.php';
$app->handleRequest(Request::capture());
