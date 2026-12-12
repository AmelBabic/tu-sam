<?php
function register(): void {
    $b = json_body();
    $ime = trim($b['ime'] ?? '');
    $email = strtolower(trim($b['email'] ?? ''));
    $lozinka = $b['lozinka'] ?? '';

    if ($ime === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($lozinka) < 8) {
        json_response(['error' => 'Neispravni podaci (lozinka min. 8 znakova)'], 422);
    }

    $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        json_response(['error' => 'Email je već registrovan'], 409);
    }

    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO users (ime, email, password_hash, api_token) VALUES (?, ?, ?, ?)')
        ->execute([$ime, $email, password_hash($lozinka, PASSWORD_DEFAULT), $token]);

    json_response(['id' => (int) db()->lastInsertId(), 'ime' => $ime, 'token' => $token], 201);
}

function login(): void {
    $b = json_body();
    $email = strtolower(trim($b['email'] ?? ''));
    $lozinka = $b['lozinka'] ?? '';

    $stmt = db()->prepare('SELECT id, ime, password_hash FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($lozinka, $user['password_hash'])) {
        json_response(['error' => 'Pogrešan email ili lozinka'], 401);
    }

    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE users SET api_token = ? WHERE id = ?')->execute([$token, $user['id']]);

    json_response(['id' => (int) $user['id'], 'ime' => $user['ime'], 'token' => $token]);
}
