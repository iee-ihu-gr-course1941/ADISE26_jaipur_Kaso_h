<?php
// Synartiseis gia ta paixnidia (games)
require_once __DIR__ . '/auth.php';     // Fernoume ton current_player gia elegxo token
require_once __DIR__ . '/response.php'; // Fernoume send_json kai send_error

// Psaxnei an o paiktis exei anoixto paixnidi (waiting i active), alliws false
function find_open_game_of_player(PDO $pdo, int $player_id): array|false {
    // Parentheseis gia na mi spasei to AND me to OR
    $stmt = $pdo->prepare(
        "SELECT id, status FROM games WHERE status IN ('waiting', 'active') AND (player1_id = ? OR player2_id = ?) LIMIT 1"
    );
    $stmt->execute([$player_id, $player_id]);

    return $stmt->fetch();
}

// Dimiourgia neou paixnidiou (POST /games)
function handle_create_game(PDO $pdo): void {
    $player = current_player($pdo); // Elegxei token, alliws 401
    $player_id = (int) $player['id'];

    $open_game = find_open_game_of_player($pdo, $player_id);
    if ($open_game !== false) {
        send_error('You already have an open game', 409); // Den mporei na exei 2 anoixta paixnidia
    }

    $stmt = $pdo->prepare('INSERT INTO games (player1_id) VALUES (?)'); // To status ginetai 'waiting' apo default
    $stmt->execute([$player_id]);

    $new_game_id = (int) $pdo->lastInsertId();

    send_json([
        'game_id' => $new_game_id,
        'status'  => 'waiting',
        'player1' => $player['username'],
    ], 201);
}



// Lista me ta paixnidia pou perimenoun 2o paikti (GET /games), xwris token
function handle_list_waiting_games(PDO $pdo): void {
    // JOIN gia na paroume to username tou player1
    $stmt = $pdo->query("
        SELECT g.id AS game_id, g.created_at, p.username AS player1
        FROM games g
        JOIN players p ON p.id = g.player1_id
        WHERE g.status = 'waiting'
        ORDER BY g.created_at ASC
    ");

    // An den yparxei kanena paixnidi, to fetchAll() epistrefei [] kai oxi false
    $waiting_games = $stmt->fetchAll();

    // Tyleigoume tin lista se 'games' gia na mporoume na prosthesoume kleidia argotera xwris na xalasoun oi clients
    send_json(['games' => $waiting_games]);
}
