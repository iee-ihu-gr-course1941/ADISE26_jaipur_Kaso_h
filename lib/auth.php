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

// Vriskei ton paikti apo to X-Token, alliws 401
function current_player(PDO $pdo): array {
    $token = $_SERVER['HTTP_X_TOKEN'] ?? '';

    if (!is_string($token) || !preg_match('/^[0-9a-f]{32}$/', $token)) {
        send_error('Missing or invalid X-Token header', 401);
    }

    $stmt = $pdo->prepare('SELECT id, username FROM players WHERE token = ?');
    $stmt->execute([$token]);
    $player = $stmt->fetch();

    if (!$player) {
        send_error('Invalid token', 401);
    }

    return $player;
}

// Epistrefei ta stoixeia tou trexontos paikti (GET /players/me)
function handle_me(PDO $pdo): void {
    $player = current_player($pdo);

    send_json([
        'id'       => (int) $player['id'],
        'username' => $player['username'],
    ]);
}

// Logout (POST /players/logout): akyrwnei to token tou paikti
function handle_logout_player(PDO $pdo): void {
    $player = current_player($pdo); // Xwris swsto token epistrefei 401 kai stamataei

    // Neo mistiko token (confidential!!!), opote to palio stamataei na douleyei
    $new_token = bin2hex(random_bytes(16));

    // H seira sta execute() metraei: ta ? gemizoun apo aristera pros ta deksia (prwta token, meta id)
    $stmt = $pdo->prepare('UPDATE players SET token = ? WHERE id = ?');
    $stmt->execute([$new_token, (int) $player['id']]);

    send_json(['message' => 'Logged out']);
}
