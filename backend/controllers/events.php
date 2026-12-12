<?php
// Provjerava podatke za kreiranje/izmjenu eventa i vraća očišćen niz
function validate_event(array $b): array {
    $naziv    = trim($b['naziv'] ?? '');
    $opis     = trim($b['opis'] ?? '');
    $lokacija = trim($b['lokacija'] ?? '');
    $lat      = $b['lat'] ?? null;
    $lng      = $b['lng'] ?? null;
    $pocetak  = DateTime::createFromFormat('Y-m-d H:i:s', $b['pocetak'] ?? '');
    $kraj     = DateTime::createFromFormat('Y-m-d H:i:s', $b['kraj'] ?? '');

    $greske = [];
    if ($naziv === '' || mb_strlen($naziv) > 150) {
        $greske[] = 'Naziv je obavezan (max 150 znakova)';
    }
    if (!is_numeric($lat) || $lat < -90 || $lat > 90 || !is_numeric($lng) || $lng < -180 || $lng > 180) {
        $greske[] = 'Neispravne koordinate';
    }
    if (!$pocetak || !$kraj) {
        $greske[] = 'Datumi moraju biti u formatu YYYY-MM-DD HH:MM:SS';
    } elseif ($kraj <= $pocetak) {
        $greske[] = 'Kraj mora biti nakon početka';
    }
    if ($greske) {
        json_response(['error' => 'Neispravni podaci', 'detalji' => $greske], 422);
    }

    return [
        'naziv'    => $naziv,
        'opis'     => $opis,
        'lokacija' => $lokacija,
        'lat'      => (float) $lat,
        'lng'      => (float) $lng,
        'pocetak'  => $pocetak->format('Y-m-d H:i:s'),
        'kraj'     => $kraj->format('Y-m-d H:i:s'),
    ];
}

// Vraća event ili prekida s 404
function find_event(int $id): array {
    $stmt = db()->prepare('SELECT * FROM events WHERE id = ?');
    $stmt->execute([$id]);
    $event = $stmt->fetch();
    if (!$event) {
        json_response(['error' => 'Event ne postoji'], 404);
    }
    return $event;
}

// Vraća event samo ako ga je kreirao trenutni korisnik, inače 403
function find_own_event(int $id, array $user): array {
    $event = find_event($id);
    if ((int) $event['created_by'] !== (int) $user['id']) {
        json_response(['error' => 'Nemate pravo mijenjati ovaj event'], 403);
    }
    return $event;
}

function create_event(): void {
    $user = require_auth();
    $d = validate_event(json_body());
    $d['qr_token'] = bin2hex(random_bytes(16));
    $d['created_by'] = $user['id'];

    db()->prepare(
        'INSERT INTO events (created_by, naziv, opis, lokacija, lat, lng, qr_token, pocetak, kraj)
         VALUES (:created_by, :naziv, :opis, :lokacija, :lat, :lng, :qr_token, :pocetak, :kraj)'
    )->execute($d);

    json_response(find_event((int) db()->lastInsertId()), 201);
}

function my_events(): void {
    $user = require_auth();
    $stmt = db()->prepare('SELECT * FROM events WHERE created_by = ? ORDER BY pocetak DESC');
    $stmt->execute([$user['id']]);
    json_response($stmt->fetchAll());
}

function get_event(string $id): void {
    require_auth();
    $event = find_event((int) $id);
    unset($event['qr_token']); // QR token vidi samo organizator
    json_response($event);
}

function update_event(string $id): void {
    $user = require_auth();
    find_own_event((int) $id, $user);
    $d = validate_event(json_body());
    $d['id'] = (int) $id;

    db()->prepare(
        'UPDATE events SET naziv = :naziv, opis = :opis, lokacija = :lokacija, lat = :lat, lng = :lng,
         pocetak = :pocetak, kraj = :kraj WHERE id = :id'
    )->execute($d);

    json_response(find_event((int) $id));
}

function delete_event(string $id): void {
    $user = require_auth();
    find_own_event((int) $id, $user);
    db()->prepare('DELETE FROM events WHERE id = ?')->execute([(int) $id]);
    json_response(['poruka' => 'Event obrisan']);
}
