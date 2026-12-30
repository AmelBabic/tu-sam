<?php
// Zajednički SELECT: event zajedno s podacima o lokaciji (venue)
const EVENT_SELECT = '
    SELECT e.*, v.naziv AS venue_naziv, v.adresa AS venue_adresa, v.grad AS venue_grad,
           v.lat AS venue_lat, v.lng AS venue_lng
    FROM events e
    JOIN venues v ON v.id = e.venue_id';

// Provjerava podatke za kreiranje/izmjenu eventa i vraća očišćen niz
function validate_event(array $b): array {
    $naziv      = trim($b['naziv'] ?? '');
    $opis       = trim($b['opis'] ?? '');
    $prostorija = trim($b['prostorija'] ?? '');
    $venueId    = $b['venue_id'] ?? null;
    $pocetak    = DateTime::createFromFormat('Y-m-d H:i:s', $b['pocetak'] ?? '');
    $kraj       = DateTime::createFromFormat('Y-m-d H:i:s', $b['kraj'] ?? '');

    $greske = [];
    if ($naziv === '' || mb_strlen($naziv) > 150) {
        $greske[] = 'Naziv je obavezan (max 150 znakova)';
    }
    if (mb_strlen($prostorija) > 100) {
        $greske[] = 'Prostorija može imati najviše 100 znakova';
    }
    if (!is_numeric($venueId) || !venue_exists((int) $venueId)) {
        $greske[] = 'Lokacija ne postoji';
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
        'naziv'      => $naziv,
        'opis'       => $opis,
        'prostorija' => $prostorija,
        'venue_id'   => (int) $venueId,
        'pocetak'    => $pocetak->format('Y-m-d H:i:s'),
        'kraj'       => $kraj->format('Y-m-d H:i:s'),
    ];
}



// Kratki kod za ručni unos, npr. "K7M-3QX".
// Bez znakova koji se lako zamijene (0/O, 1/I/L), da se može pročitati sa projektora.
function generate_event_code(): string {
    $znakovi = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    do {
        $kod = '';
        for ($i = 0; $i < 6; $i++) {
            $kod .= $znakovi[random_int(0, strlen($znakovi) - 1)];
        }
        $kod = substr($kod, 0, 3) . '-' . substr($kod, 3);
        $stmt = db()->prepare('SELECT 1 FROM events WHERE kod = ?');
        $stmt->execute([$kod]);
    } while ($stmt->fetch()); // u rijetkom slučaju da kod već postoji, pravimo novi
    return $kod;
}

// QR token i kod su "ključevi" za ulazak, pa ih vidi samo organizator
function hide_secrets(array $event): array {
    unset($event['qr_token'], $event['kod']);
    return $event;
}



function venue_exists(int $id): bool {
    $stmt = db()->prepare('SELECT 1 FROM venues WHERE id = ?');
    $stmt->execute([$id]);
    return (bool) $stmt->fetch();
}

// Vraća event ili prekida s 404
function find_event(int $id): array {
    $stmt = db()->prepare(EVENT_SELECT . ' WHERE e.id = ?');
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
    $d['kod'] = generate_event_code();
    $d['created_by'] = $user['id'];

    db()->prepare(
                'INSERT INTO events (created_by, venue_id, naziv, opis, prostorija, qr_token, kod, pocetak, kraj)
         VALUES (:created_by, :venue_id, :naziv, :opis, :prostorija, :qr_token, :kod, :pocetak, :kraj)'
    )->execute($d);

    json_response(find_event((int) db()->lastInsertId()), 201);
}

function my_events(): void {
    $user = require_auth();
    $stmt = db()->prepare(EVENT_SELECT . ' WHERE e.created_by = ? ORDER BY e.pocetak DESC');
    $stmt->execute([$user['id']]);
    json_response($stmt->fetchAll());
}

function get_event(string $id): void {
    require_auth();
    json_response(hide_secrets(find_event((int) $id)));
}

// GET /events/active?lat=..&lng=..&radius=..
// Eventi koji upravo traju na lokacijama u blizini ("ima li ovdje nešto?")
function active_events_nearby(): void {
    require_auth();
    [$lat, $lng, $radius] = read_coords($_GET, 10000);

    $venues = venues_near($lat, $lng, $radius);
    if (!$venues) {
        json_response([]);
    }
    $udaljenost = array_column($venues, 'udaljenost_m', 'id');

    $mjesta = implode(',', array_fill(0, count($udaljenost), '?'));
    $stmt = db()->prepare(
        EVENT_SELECT . " WHERE e.venue_id IN ($mjesta) AND NOW() BETWEEN e.pocetak AND e.kraj"
    );
    $stmt->execute(array_keys($udaljenost));
    $eventi = $stmt->fetchAll();

    foreach ($eventi as &$e) {
        $e = hide_secrets($e);
        $e['udaljenost_m'] = $udaljenost[$e['venue_id']];
    }
    unset($e);
    usort($eventi, fn($a, $b) => $a['udaljenost_m'] <=> $b['udaljenost_m']);

    json_response($eventi);
}

function update_event(string $id): void {
    $user = require_auth();
    find_own_event((int) $id, $user);
    $d = validate_event(json_body());
    $d['id'] = (int) $id;

    db()->prepare(
        'UPDATE events SET naziv = :naziv, opis = :opis, prostorija = :prostorija, venue_id = :venue_id,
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
