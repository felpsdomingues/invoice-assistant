<?php

declare(strict_types=1);

use InvoiceEngine\Config\Env;
use InvoiceEngine\Http\App;

if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $file = __DIR__ . $path;
    if ($path !== '/' && is_file($file)) {
        return false;
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

Env::loadFile(dirname(__DIR__) . '/.env');

$kernel = App::create();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
$body = file_get_contents('php://input');
if ($body === false) {
    $body = '';
}

$response = $kernel->handle($method, $uri, $headers, $body);
http_response_code($response->status);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(
    $response->body,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
);
