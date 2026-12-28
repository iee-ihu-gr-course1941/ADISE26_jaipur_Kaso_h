<?php
require_once __DIR__ . '/response.php';

// Dimiourgia paikti (POST /players)
function handle_create_player(PDO $pdo): void {
    $body = read_json_body();
    $username = $body['username'] ?? null;

    if (!is_string($username) || !preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
        send_error('Username must be 3-30 letters, numbers or _', 400);
    }

    // Xrisimopoioume random_bytes gia kriptografika asfales, mi provlepsimo token
    $token = bin2hex(random_bytes(16));

    try {
        // Prepared statement: xwrizei ta dedomena apo tin SQL entoli gia na empodizei SQL injection
        $stmt = $pdo->prepare('INSERT INTO players (username, token) VALUES (?, ?)');
        $stmt->execute([$username, $token]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) === 1062) {
            send_error('Username already taken', 409);
        }
        throw $e;
    }

    send_json([
        'id'       => (int) $pdo->lastInsertId(),
        'username' => $username,
        'token'    => $token,
    ], 201);
}