<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

/**
 * Router khusus PHP CLI built-in web server untuk browser testing terisolasi:
 * `php -S 127.0.0.1:<port> -t public scripts/browser-test-router.php`
 *
 * Tidak pernah menggunakan `php artisan serve` atau membaca `.env` operasional.
 */

$basePath = dirname(__DIR__);
$publicPath = realpath($basePath . DIRECTORY_SEPARATOR . 'public');

$uriPath = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if ($uriPath !== '/' && $publicPath !== false) {
    $candidate = realpath($publicPath . DIRECTORY_SEPARATOR . ltrim($uriPath, '/\\'));
    if (
        $candidate !== false &&
        str_starts_with($candidate, $publicPath . DIRECTORY_SEPARATOR) &&
        is_file($candidate) &&
        strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'php' &&
        !str_starts_with(basename($candidate), '.')
    ) {
        return false;
    }
}

define('LARAVEL_START', microtime(true));

require_once __DIR__ . DIRECTORY_SEPARATOR . 'browser-test-bootstrap.php';

try {
    $bundle = sidatexCreateIsolatedBrowserApp($basePath);
    /** @var Application $app */
    $app = $bundle['app'];
    $app->handleRequest(Request::capture());
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Browser Test Server Isolation Error: ' . $e->getMessage() . PHP_EOL;
    exit(1);
}
