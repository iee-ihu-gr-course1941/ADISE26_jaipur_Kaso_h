<?php
// Login with a username and token checks for later requests.

// Ftiaxnei neo paikti me to username kai tou epistrefei to token tou.
function login($pdo, $input) {
    if (!isset($input['username']) || !is_string($input['username'])) {
        send_error('username is required', 400);
    }
    $username = trim($input['username']);

    // Only letters, numbers and _, from 3 to 30 characters.
    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
        send_error('username must be 3-30 letters, numbers or _', 400);
    }

    $stmt = $pdo->prepare('SELECT id FROM players WHERE username = ?');
    $stmt->execute([$username]);
    // an to onoma yparxei idi den dinoume neo token, gia na min mporei kapoios na parei ton logariasmo allou
    if ($stmt->fetch()) {
        send_error('username already taken', 409);
    }

    // 16 random bytes give a 32 character hex token.
    $token = bin2hex(random_bytes(16));

    $stmt = $pdo->prepare('INSERT INTO players (username, token) VALUES (?, ?)');
    // an erthoun 2 requests me to idio onoma mazi, to UNIQUE tis vasis stamataei to deutero
    try {
        $stmt->execute([$username, $token]);
    } catch (PDOException $e) {
        if ($e->getCode() == '23000') {
            send_error('username already taken', 409);
        }
        throw $e;
    }
    $id = $pdo->lastInsertId();

    send_json([
        'player_id' => (int)$id,
        'username'  => $username,
        'token'     => $token
    ], 201);
}

// Returns all players without their tokens.
// to token den to deixnoume pote, alliws opoios to vlepei mporei na paiksei san allos paiktis
function list_players($pdo) {
    $stmt = $pdo->query('SELECT id, username, created_at, last_seen FROM players ORDER BY id');
    send_json($stmt->fetchAll());
}

// Finds the player from the X-Token header, or stops with 401.
// Tha tin kaloun ola ta endpoints pou theloun login.
// To header X-Token i php to dinei san $_SERVER['HTTP_X_TOKEN'].
function current_player($pdo) {
    if (!isset($_SERVER['HTTP_X_TOKEN'])) {
        send_error('missing X-Token header', 401);
    }

    $stmt = $pdo->prepare('SELECT id, username FROM players WHERE token = ?');
    $stmt->execute([$_SERVER['HTTP_X_TOKEN']]);
    $player = $stmt->fetch();
    if (!$player) {
        send_error('invalid token', 401);
    }

    // to last_seen tha xreiastei argotera gia to timeout
    $stmt = $pdo->prepare('UPDATE players SET last_seen = NOW() WHERE id = ?');
    $stmt->execute([$player['id']]);

    return $player;
}
