<?php
function json_response($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_body(): array {
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];

}


function require_auth(): array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(\S+)$/', $header, $m)) {
        json_response(['error' => 'Niste prijavljeni'], 401);
    }
        $stmt = db()->prepare('SELECT id, ime, email, interesi, bio FROM users WHERE api_token = ?');
    $stmt->execute([$m[1]]);
    $user = $stmt->fetch();
    if (!$user) {
        json_response(['error' => 'Neispravan token'], 401);
    }
    return $user;
}
