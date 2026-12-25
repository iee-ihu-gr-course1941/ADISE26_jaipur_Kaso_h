<?php
// Creating, joining, listing and showing games.

// Returns the game row or stops with 404.
function find_game($pdo, $game_id) {
    $stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
    $stmt->execute([$game_id]);
    $game = $stmt->fetch();
    if (!$game) {
        send_error('game not found', 404);
    }
    return $game;
}

// True if the player is already in a waiting or active game.
function in_open_game($pdo, $player_id) {
    $stmt = $pdo->prepare("SELECT id FROM games WHERE status IN ('waiting', 'active') AND (player1_id = ? OR player2_id = ?)");
    $stmt->execute([$player_id, $player_id]);
    return $stmt->fetch() ? true : false;
}

function create_game($pdo, $player) {
    // kathe paiktis mporei na einai se ena mono paixnidi ti fora
    if (in_open_game($pdo, $player['id'])) {
        send_error('you are already in a game', 409);
    }

    $stmt = $pdo->prepare('INSERT INTO games (player1_id) VALUES (?)');
    $stmt->execute([$player['id']]);

    send_json([
        'game_id' => (int)$pdo->lastInsertId(),
        'status'  => 'waiting'
    ], 201);
}

// Shows the games that are waiting for a player or being played.
function list_games($pdo) {
    $sql = "SELECT g.id, g.status, g.round_no, p1.username AS player1, p2.username AS player2, g.created_at
            FROM games g
            JOIN players p1 ON p1.id = g.player1_id
            LEFT JOIN players p2 ON p2.id = g.player2_id
            WHERE g.status IN ('waiting', 'active')
            ORDER BY g.id";
    send_json($pdo->query($sql)->fetchAll());
}

function join_game($pdo, $player, $game_id) {
    $pdo->beginTransaction();

    // FOR UPDATE kleidwnei ti grammi, an 2 paiktes kanoun join tin idia stigmi o deuteros perimenei
    $stmt = $pdo->prepare('SELECT * FROM games WHERE id = ? FOR UPDATE');
    $stmt->execute([$game_id]);
    $game = $stmt->fetch();

    if (!$game) {
        $pdo->rollBack();
        send_error('game not found', 404);
    }
    if ($game['status'] != 'waiting') {
        $pdo->rollBack();
        send_error('game is not waiting for players', 409);
    }
    if ($game['player1_id'] == $player['id']) {
        $pdo->rollBack();
        send_error('you cannot join your own game', 409);
    }
    if (in_open_game($pdo, $player['id'])) {
        $pdo->rollBack();
        send_error('you are already in a game', 409);
    }

    // o paiktis pou paizei prwtos dialegetai tyxaia
    if (random_int(0, 1) == 0) {
        $first = $game['player1_id'];
    } else {
        $first = $player['id'];
    }

    $stmt = $pdo->prepare("UPDATE games SET player2_id = ?, status = 'active', current_player_id = ?, last_action_at = NOW() WHERE id = ?");
    $stmt->execute([$player['id'], $first, $game_id]);

    start_round($pdo, $game_id, $game['player1_id'], $player['id']);

    $pdo->commit();

    send_json(game_state($pdo, $game_id, $player));
}

function show_game($pdo, $player, $game_id) {
    send_json(game_state($pdo, $game_id, $player));
}

// Resign from a game. In a game that is still waiting this just cancels it.
function resign_game($pdo, $player, $game_id) {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT * FROM games WHERE id = ? FOR UPDATE');
    $stmt->execute([$game_id]);
    $game = $stmt->fetch();
    $me = $player['id'];

    if (!$game) {
        $pdo->rollBack();
        send_error('game not found', 404);
    }
    if ($game['player1_id'] != $me && $game['player2_id'] != $me) {
        $pdo->rollBack();
        send_error('you are not a player in this game', 403);
    }
    if ($game['status'] != 'waiting' && $game['status'] != 'active') {
        $pdo->rollBack();
        send_error('game is already over', 409);
    }

    // an den exei mpei akoma antipalos den kerdizei kaneis
    if ($game['status'] == 'waiting') {
        $winner = null;
    } else {
        $winner = ($game['player1_id'] == $me) ? $game['player2_id'] : $game['player1_id'];
    }

    $stmt = $pdo->prepare("UPDATE games SET status = 'aborted', end_reason = 'abandoned', winner_id = ?, last_action_at = NOW() WHERE id = ?");
    $stmt->execute([$winner, $game_id]);

    $pdo->commit();

    send_json(game_state($pdo, $game_id, $player));
}

// Builds what one player is allowed to see. The opponent's hand stays hidden.
function game_state($pdo, $game_id, $player) {
    $game = find_game($pdo, $game_id);
    $me = $player['id'];

    if ($game['player1_id'] != $me && $game['player2_id'] != $me) {
        send_error('you are not a player in this game', 403);
    }

    if ($game['player1_id'] == $me) {
        $opponent = $game['player2_id'];
        $my_seals = $game['p1_seals'];
        $opp_seals = $game['p2_seals'];
    } else {
        $opponent = $game['player1_id'];
        $my_seals = $game['p2_seals'];
        $opp_seals = $game['p1_seals'];
    }

    $state = [
        'game_id'   => (int)$game['id'],
        'status'    => $game['status'],
        'round'     => (int)$game['round_no'],
        'your_turn' => ($game['status'] == 'active' && $game['current_player_id'] == $me),
        'seals'     => ['you' => (int)$my_seals, 'opponent' => (int)$opp_seals],
        'winner_id' => ($game['winner_id'] === null) ? null : (int)$game['winner_id'],
        'end_reason' => $game['end_reason']
    ];

    // an den mpike pote deuteros paiktis den yparxoun xartia
    if ($game['player2_id'] === null) {
        return $state;
    }

    $stmt = $pdo->prepare("SELECT card_type FROM game_cards WHERE game_id = ? AND location = 'market' ORDER BY position");
    $stmt->execute([$game_id]);
    $state['market'] = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt = $pdo->prepare("SELECT card_type FROM game_cards WHERE game_id = ? AND location = 'hand' AND owner_id = ? ORDER BY card_type");
    $stmt->execute([$game_id, $me]);
    $state['your_hand'] = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $state['your_camels'] = count_cards($pdo, $game_id, 'herd', $me);
    $state['opponent_hand_size'] = count_cards($pdo, $game_id, 'hand', $opponent);
    $state['opponent_camels'] = count_cards($pdo, $game_id, 'herd', $opponent);
    $state['deck_size'] = count_cards($pdo, $game_id, 'deck', null);

    // The goods tokens are public, the bonus tokens only show how many are left.
    $goods = ['diamond' => [], 'gold' => [], 'silver' => [], 'cloth' => [], 'spice' => [], 'leather' => []];
    $bonus = ['bonus3' => 0, 'bonus4' => 0, 'bonus5' => 0];
    $camel_token = false;

    $stmt = $pdo->prepare('SELECT token_type, value FROM game_tokens WHERE game_id = ? AND owner_id IS NULL ORDER BY token_type, position');
    $stmt->execute([$game_id]);
    foreach ($stmt->fetchAll() as $row) {
        $type = $row['token_type'];
        if (isset($bonus[$type])) {
            $bonus[$type]++;
        } else if ($type == 'camel') {
            $camel_token = true;
        } else {
            $goods[$type][] = (int)$row['value'];
        }
    }
    $state['tokens'] = ['goods' => $goods, 'bonus_left' => $bonus, 'camel_token' => $camel_token];

    // tous pontous tou antipalou den tous vlepeis, mono posa tokens exei
    $stmt = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(value), 0) AS points FROM game_tokens WHERE game_id = ? AND owner_id = ?');
    $stmt->execute([$game_id, $me]);
    $row = $stmt->fetch();
    $state['your_points'] = (int)$row['points'];

    $stmt->execute([$game_id, $opponent]);
    $row = $stmt->fetch();
    $state['opponent_tokens'] = (int)$row['n'];

    // ta apotelesmata twn gyrwn pou exoun teleiwsei
    $stmt = $pdo->prepare('SELECT round_no, p1_points, p2_points, winner_id, end_reason FROM game_rounds WHERE game_id = ? ORDER BY round_no');
    $stmt->execute([$game_id]);
    $state['finished_rounds'] = [];
    foreach ($stmt->fetchAll() as $row) {
        $i_am_p1 = ($game['player1_id'] == $me);
        $state['finished_rounds'][] = [
            'round'           => (int)$row['round_no'],
            'your_points'     => (int)($i_am_p1 ? $row['p1_points'] : $row['p2_points']),
            'opponent_points' => (int)($i_am_p1 ? $row['p2_points'] : $row['p1_points']),
            'you_won'         => ($row['winner_id'] == $me),
            'end_reason'      => $row['end_reason']
        ];
    }

    return $state;
}

// Counts cards in one place. owner_id null is for the deck.
function count_cards($pdo, $game_id, $location, $owner_id) {
    if ($owner_id === null) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM game_cards WHERE game_id = ? AND location = ?');
        $stmt->execute([$game_id, $location]);
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM game_cards WHERE game_id = ? AND location = ? AND owner_id = ?');
        $stmt->execute([$game_id, $location, $owner_id]);
    }
    return (int)$stmt->fetchColumn();
}
