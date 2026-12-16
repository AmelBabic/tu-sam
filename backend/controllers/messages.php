<?php
// Vraća prihvaćeni wave (konekciju) ako je trenutni korisnik njen učesnik, inače 404
function find_connection(int $waveId, array $user): array {
    $stmt = db()->prepare(
        "SELECT * FROM waves WHERE id = ? AND status = 'accepted' AND (from_user = ? OR to_user = ?)"
    );
    $stmt->execute([$waveId, $user['id'], $user['id']]);
    $wave = $stmt->fetch();
    if (!$wave) {
        json_response(['error' => 'Konekcija ne postoji'], 404);
    }
    return $wave;
}

// GET /connections/{id}/messages?after_id=0
// App ovo poziva svakih par sekundi (polling) i traži samo poruke novije od zadnje koju ima
function list_messages(string $id): void {
    $user = require_auth();
    find_connection((int) $id, $user);
    $afterId = max(0, (int) ($_GET['after_id'] ?? 0));

    $stmt = db()->prepare(
        'SELECT id, sender_id, sadrzaj, nonce, sent_at, sender_id = ? AS moja
         FROM messages
         WHERE wave_id = ? AND id > ?
         ORDER BY id
         LIMIT 100'
    );
    $stmt->execute([$user['id'], (int) $id, $afterId]);
    json_response($stmt->fetchAll());
}

// POST /connections/{id}/messages  {"sadrzaj": "..."}
function send_message(string $id): void {
    $user = require_auth();
    find_connection((int) $id, $user);
    $sadrzaj = trim(json_body()['sadrzaj'] ?? '');

    if ($sadrzaj === '' || mb_strlen($sadrzaj) > 2000) {
        json_response(['error' => 'Poruka mora imati između 1 i 2000 znakova'], 422);
    }

    db()->prepare('INSERT INTO messages (wave_id, sender_id, sadrzaj) VALUES (?, ?, ?)')
        ->execute([(int) $id, $user['id'], $sadrzaj]);

    $stmt = db()->prepare('SELECT id, sender_id, sadrzaj, nonce, sent_at, 1 AS moja FROM messages WHERE id = ?');
    $stmt->execute([(int) db()->lastInsertId()]);
    json_response($stmt->fetch(), 201);
}
