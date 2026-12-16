<?php
// Ko je drugi korisnik u wave-u iz ugla trenutnog korisnika
function other_user_id(array $wave, int $userId): int {
    return (int) $wave['from_user'] === $userId ? (int) $wave['to_user'] : (int) $wave['from_user'];
}

// POST /waves  {"to_user": 5, "event_id": 1}
// "Mahni" nekome ko je na istom eventu
function send_wave(): void {
    $user = require_auth();
    $b = json_body();
    $me = (int) $user['id'];
    $to = (int) ($b['to_user'] ?? 0);
    $eventId = (int) ($b['event_id'] ?? 0);

    if ($to === $me) {
        json_response(['error' => 'Ne možete mahnuti sami sebi'], 422);
    }
    // Oboje moraju biti trenutno na istom eventu
    if (!is_present($me, $eventId) || !is_present($to, $eventId)) {
        json_response(['error' => 'Oboje morate biti prisutni na eventu'], 403);
    }

    // Je li druga osoba već mahnula nama?
    $stmt = db()->prepare('SELECT * FROM waves WHERE from_user = ? AND to_user = ?');
    $stmt->execute([$to, $me]);
    $obrnuti = $stmt->fetch();
    if ($obrnuti) {
        if ($obrnuti['status'] !== 'accepted') {
            // Oboje su zainteresovani, pa se odmah povezuju
            db()->prepare("UPDATE waves SET status = 'accepted', responded_at = NOW() WHERE id = ?")
                ->execute([$obrnuti['id']]);
        }
        json_response(['wave_id' => (int) $obrnuti['id'], 'status' => 'accepted', 'poruka' => 'Povezani ste!']);
    }

    $stmt = db()->prepare('SELECT id FROM waves WHERE from_user = ? AND to_user = ?');
    $stmt->execute([$me, $to]);
    if ($stmt->fetch()) {
        json_response(['error' => 'Već ste mahnuli ovoj osobi'], 409);
    }

    db()->prepare('INSERT INTO waves (from_user, to_user, event_id) VALUES (?, ?, ?)')
        ->execute([$me, $to, $eventId]);
    json_response(['wave_id' => (int) db()->lastInsertId(), 'status' => 'pending'], 201);
}

// GET /waves/incoming
// Ko je meni mahnuo, a još nisam odgovorio
function incoming_waves(): void {
    $user = require_auth();
    $stmt = db()->prepare(
        "SELECT w.id AS wave_id, w.created_at, u.id AS user_id, u.ime, u.interesi, u.bio,
                e.naziv AS event_naziv
         FROM waves w
         JOIN users u ON u.id = w.from_user
         LEFT JOIN events e ON e.id = w.event_id
         WHERE w.to_user = ? AND w.status = 'pending'
         ORDER BY w.created_at DESC"
    );
    $stmt->execute([$user['id']]);
    json_response($stmt->fetchAll());
}

// POST /waves/{id}/respond  {"accept": true}
function respond_wave(string $id): void {
    $user = require_auth();
    $stmt = db()->prepare('SELECT * FROM waves WHERE id = ?');
    $stmt->execute([(int) $id]);
    $wave = $stmt->fetch();

    if (!$wave || (int) $wave['to_user'] !== (int) $user['id']) {
        json_response(['error' => 'Wave ne postoji'], 404); // tuđe wave-ove ne otkrivamo
    }
    if ($wave['status'] !== 'pending') {
        json_response(['error' => 'Već ste odgovorili'], 409);
    }

    $status = !empty(json_body()['accept']) ? 'accepted' : 'rejected';
    db()->prepare('UPDATE waves SET status = ?, responded_at = NOW() WHERE id = ?')
        ->execute([$status, (int) $id]);
    json_response(['wave_id' => (int) $id, 'status' => $status]);
}

// GET /connections
// Svi s kojima sam povezan, sa zadnjom porukom (lista chatova)
function my_connections(): void {
    $user = require_auth();
    $stmt = db()->prepare(
        "SELECT w.id AS wave_id, w.responded_at AS povezani_od,
                u.id AS user_id, u.ime, u.interesi, u.bio, e.naziv AS event_naziv,
                (SELECT sadrzaj FROM messages m WHERE m.wave_id = w.id ORDER BY m.id DESC LIMIT 1) AS zadnja_poruka,
                (SELECT sent_at FROM messages m WHERE m.wave_id = w.id ORDER BY m.id DESC LIMIT 1) AS zadnja_poruka_at
         FROM waves w
         JOIN users u ON u.id = IF(w.from_user = :me1, w.to_user, w.from_user)
         LEFT JOIN events e ON e.id = w.event_id
         WHERE w.status = 'accepted' AND (w.from_user = :me2 OR w.to_user = :me3)
         ORDER BY COALESCE(zadnja_poruka_at, w.responded_at) DESC"
    );
    $stmt->execute(['me1' => $user['id'], 'me2' => $user['id'], 'me3' => $user['id']]);
    json_response($stmt->fetchAll());
}
