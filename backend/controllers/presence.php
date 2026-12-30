<?php
// Koliko dugo vrijedi jedno skeniranje QR koda (osim ako event završi ranije)
const PRISUSTVO_SATI = 3;
// Koliko ranije prije početka eventa se može ući (npr. registracija na seminaru)
const ULAZ_PRIJE_MINUTA = 30;

// Je li korisnik trenutno prijavljen na event (prisustvo nije isteklo)
function is_present(int $userId, int $eventId): bool {
    $stmt = db()->prepare(
        'SELECT 1 FROM presence WHERE user_id = ? AND event_id = ? AND expires_at > NOW()'
    );
    $stmt->execute([$userId, $eventId]);
    return (bool) $stmt->fetch();
}

// POST /events/join  {"qr_token": "..."}  ili  {"kod": "K7M-3QX"}
// Korisnik skenira QR kod (ili ručno upiše kratki kod) i ulazi u "sobu" tog eventa
function join_event(): void {
    $user = require_auth();
    $b = json_body();
    $token = trim($b['qr_token'] ?? '');
    // Kod prihvatamo i malim slovima, s razmacima i bez crtice: "k7m 3qx" -> "K7M-3QX"
    $kod = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $b['kod'] ?? ''));
    if (strlen($kod) === 6) {
        $kod = substr($kod, 0, 3) . '-' . substr($kod, 3);
    }

    $event = false;
    if ($token !== '') {
        $stmt = db()->prepare(EVENT_SELECT . ' WHERE e.qr_token = ?');
        $stmt->execute([$token]);
        $event = $stmt->fetch();
    } elseif (strlen($kod) === 7) {
        $stmt = db()->prepare(EVENT_SELECT . ' WHERE e.kod = ?');
        $stmt->execute([$kod]);
        $event = $stmt->fetch();
    }
    if (!$event) {
        json_response(['error' => 'Nepoznat kod eventa'], 404);
    }

    // Vrijeme poredimo u bazi (NOW()), da PHP i MySQL ne bi imali različite vremenske zone
    $stmt = db()->prepare(
        'SELECT NOW() >= kraj AS zavrsio,
                NOW() < pocetak - INTERVAL ' . ULAZ_PRIJE_MINUTA . ' MINUTE AS nije_poceo,
                LEAST(NOW() + INTERVAL ' . PRISUSTVO_SATI . ' HOUR, kraj) AS istice
         FROM events WHERE id = ?'
    );
    $stmt->execute([$event['id']]);
    $vrijeme = $stmt->fetch();

    if ($vrijeme['zavrsio']) {
        json_response(['error' => 'Event je završio'], 410);
    }
    if ($vrijeme['nije_poceo']) {
        json_response(['error' => 'Event još nije počeo', 'pocetak' => $event['pocetak']], 409);
    }
    // Prisustvo ističe za PRISUSTVO_SATI, ali najkasnije kad event završi
    $istice = $vrijeme['istice'];

    // Ponovno skeniranje samo osvježi postojeće prisustvo
    db()->prepare(
        'INSERT INTO presence (user_id, event_id, joined_at, expires_at) VALUES (?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE joined_at = NOW(), expires_at = VALUES(expires_at)'
    )->execute([$user['id'], $event['id'], $istice]);

     json_response(['event' => hide_secrets($event), 'expires_at' => $istice]);
}

// POST /events/{id}/leave
function leave_event(string $id): void {
    $user = require_auth();
    db()->prepare('DELETE FROM presence WHERE user_id = ? AND event_id = ?')
        ->execute([$user['id'], (int) $id]);
    json_response(['poruka' => 'Napustili ste event']);
}

// GET /events/{id}/people
// Ko je trenutno na eventu. Vide samo prisutni i organizator.


function event_people(string $id): void {
    $user = require_auth();
    $event = find_event((int) $id);

    $organizator = (int) $event['created_by'] === (int) $user['id'];
    if (!$organizator && !is_present((int) $user['id'], (int) $id)) {
        json_response(['error' => 'Morate skenirati QR kod da vidite ko je ovdje'], 403);
    }

    // wave_status govori appu koje dugme da prikaže pored osobe:
    // null = "Mahni", sent_pending = "Čeka se odgovor", received_pending = "Prihvati",
    // connected = "Poruka", sent_rejected / received_rejected = ništa
    $stmt = db()->prepare(
        "SELECT u.id, u.ime, u.interesi, u.bio, p.joined_at,
                (SELECT CASE
                            WHEN w.status = 'accepted' THEN 'connected'
                            WHEN w.from_user = :me1 THEN CONCAT('sent_', w.status)
                            ELSE CONCAT('received_', w.status)
                        END
                 FROM waves w
                 WHERE (w.from_user = :me2 AND w.to_user = u.id) OR (w.from_user = u.id AND w.to_user = :me3)
                 ORDER BY w.status = 'accepted' DESC
                 LIMIT 1) AS wave_status
         FROM presence p
         JOIN users u ON u.id = p.user_id
         WHERE p.event_id = :event AND p.expires_at > NOW() AND u.id <> :me4
         ORDER BY p.joined_at DESC"
    );
    $me = $user['id'];
    $stmt->execute(['me1' => $me, 'me2' => $me, 'me3' => $me, 'me4' => $me, 'event' => (int) $id]);
    json_response($stmt->fetchAll());
}

// GET /me/events
// Eventi na kojima je korisnik trenutno prisutan (da app zna gdje si kad se ponovo otvori)
function my_presence(): void {
    $user = require_auth();
    $stmt = db()->prepare(
        'SELECT e.id, e.naziv, e.prostorija, e.pocetak, e.kraj,
                v.naziv AS venue_naziv, v.adresa AS venue_adresa, p.joined_at, p.expires_at
         FROM presence p
         JOIN events e ON e.id = p.event_id
         JOIN venues v ON v.id = e.venue_id
         WHERE p.user_id = ? AND p.expires_at > NOW()
         ORDER BY p.joined_at DESC'
    );
    $stmt->execute([$user['id']]);
    json_response($stmt->fetchAll());
}
