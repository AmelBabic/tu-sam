<?php
require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';

$routes = [
    ['GET', '#^/health$#', function () {
        db()->query('SELECT 1');
        json_response(['status' => 'ok']);
    }],
];

foreach ($routes as [$m, $pattern, $handler]) {
    if ($m === $method && preg_match($pattern, $path, $matches)) {
        array_shift($matches);
        try {
            $handler(...$matches);
        } catch (Throwable $e) {
            json_response(['error' => 'Greška na serveru'], 500);
        }
    }
}

json_response(['error' => 'Ruta ne postoji'], 404);

