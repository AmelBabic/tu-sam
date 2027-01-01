<?php
require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/controllers/auth.php';
require __DIR__ . '/controllers/events.php';
require __DIR__ . '/controllers/venues.php';
require __DIR__ . '/controllers/presence.php';
require __DIR__ . '/controllers/waves.php';
require __DIR__ . '/controllers/messages.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';

$routes = [
    ['GET', '#^/health$#', function () {
        db()->query('SELECT 1');
        json_response(['status' => 'ok']);
    }],
    ['POST', '#^/register$#', 'register'],
    ['POST', '#^/login$#', 'login'],
    ['GET',  '#^/me$#', function () {
        json_response(require_auth());
    }],
    ['PUT',    '#^/me$#', 'update_profile'],
    ['GET',    '#^/me/events$#', 'my_presence'],
    ['POST',   '#^/waves$#', 'send_wave'],
    ['GET',    '#^/waves/incoming$#', 'incoming_waves'],
    ['POST',   '#^/waves/(\d+)/respond$#', 'respond_wave'],
    ['GET',    '#^/connections$#', 'my_connections'],
    ['GET',    '#^/connections/(\d+)/messages$#', 'list_messages'],
    ['POST',   '#^/connections/(\d+)/messages$#', 'send_message'],
    ['GET',    '#^/venues/nearby$#', 'nearby_venues'],
    ['POST',   '#^/venues/import$#', 'import_venues'],
    ['POST',   '#^/events$#', 'create_event'],
    ['POST',   '#^/events/join$#', 'join_event'],
    ['POST',   '#^/events/(\d+)/leave$#', 'leave_event'],
    ['GET',    '#^/events/(\d+)/people$#', 'event_people'],
    ['GET',    '#^/events/mine$#', 'my_events'],
    ['GET',    '#^/events/active$#', 'active_events_nearby'],
    ['GET',    '#^/events/(\d+)$#', 'get_event'],
    ['PUT',    '#^/events/(\d+)$#', 'update_event'],
    ['DELETE', '#^/events/(\d+)$#', 'delete_event'],

];

foreach ($routes as [$m, $pattern, $handler]) {
    if ($m === $method && preg_match($pattern, $path, $matches)) {
        array_shift($matches);
        try {
            $handler(...$matches);
                } catch (Throwable $e) {
            error_log($e->getMessage() . ' u ' . $e->getFile() . ':' . $e->getLine());
            json_response(['error' => 'Greška na serveru'], 500);
        }
    }
}

json_response(['error' => 'Ruta ne postoji'], 404);

