<?php
// End of a round: camel token, round winner, seals and end of the game.

// Returns 'tokens' or 'deck' if the round is over, otherwise null.
function round_end_reason($pdo, $game_id) {
    // posa eidi emporeumatwn exoun akoma markes, an menoun 3 i ligotera adeiasan 3 stoives
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT token_type) FROM game_tokens
                           WHERE game_id = ? AND owner_id IS NULL
                           AND token_type IN ('diamond', 'gold', 'silver', 'cloth', 'spice', 'leather')");
    $stmt->execute([$game_id]);
    if ($stmt->fetchColumn() <= 3) {
        return 'tokens';
    }

    // an i trapoula teleiwse i agora den gemizei pia
    if (count_cards($pdo, $game_id, 'market', null) < 5) {
        return 'deck';
    }

    return null;
}

// Points, bonus tokens and goods tokens of one player in this round.
function player_score($pdo, $game_id, $player_id) {
    // to SUM(token_type IN (...)) metraei poses grammes einai bonus i emporeumata
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(value), 0) AS points,
                                  SUM(token_type IN ('bonus3', 'bonus4', 'bonus5')) AS bonus,
                                  SUM(token_type IN ('diamond', 'gold', 'silver', 'cloth', 'spice', 'leather')) AS goods
                           FROM game_tokens WHERE game_id = ? AND owner_id = ?");
    $stmt->execute([$game_id, $player_id]);
    $row = $stmt->fetch();

    return [
        'points' => (int)$row['points'],
        'bonus'  => (int)$row['bonus'],
        'goods'  => (int)$row['goods']
    ];
}

// Called inside the move transaction when the round is over.
function end_round($pdo, $game_id, $reason) {
    $stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
    $stmt->execute([$game_id]);
    $game = $stmt->fetch();
    $p1 = $game['player1_id'];
    $p2 = $game['player2_id'];

    // i marka kamilas paei se opoion exei tis perissoteres kamiles, se isopalia den tin pairnei kaneis
    $camels1 = count_cards($pdo, $game_id, 'herd', $p1);
    $camels2 = count_cards($pdo, $game_id, 'herd', $p2);
    if ($camels1 > $camels2) {
        take_tokens($pdo, $game_id, 'camel', 1, $p1);
    } else if ($camels2 > $camels1) {
        take_tokens($pdo, $game_id, 'camel', 1, $p2);
    }

    $score1 = player_score($pdo, $game_id, $p1);
    $score2 = player_score($pdo, $game_id, $p2);

    // Tie on points: more bonus tokens wins, then more goods tokens.
    if ($score1['points'] != $score2['points']) {
        $winner = ($score1['points'] > $score2['points']) ? $p1 : $p2;
    } else if ($score1['bonus'] != $score2['bonus']) {
        $winner = ($score1['bonus'] > $score2['bonus']) ? $p1 : $p2;
    } else if ($score1['goods'] != $score2['goods']) {
        $winner = ($score1['goods'] > $score2['goods']) ? $p1 : $p2;
    } else {
        // an einai ola isa kerdizei autos pou den ekane tin teleutaia kinisi
        $winner = $game['current_player_id'];
    }
    $loser = ($winner == $p1) ? $p2 : $p1;

    $stmt = $pdo->prepare('INSERT INTO game_rounds (game_id, round_no, p1_points, p2_points, winner_id, end_reason) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$game_id, $game['round_no'], $score1['points'], $score2['points'], $winner, $reason]);

    $p1_seals = $game['p1_seals'];
    $p2_seals = $game['p2_seals'];
    if ($winner == $p1) {
        $p1_seals++;
        $winner_seals = $p1_seals;
    } else {
        $p2_seals++;
        $winner_seals = $p2_seals;
    }

    if ($winner_seals >= $game['target_seals']) {
        // telos paixnidiou
        $stmt = $pdo->prepare("UPDATE games SET p1_seals = ?, p2_seals = ?, status = 'ended', winner_id = ?, end_reason = 'rounds', current_player_id = NULL WHERE id = ?");
        $stmt->execute([$p1_seals, $p2_seals, $winner, $game_id]);
    } else {
        // New round, the loser of this round plays first.
        $stmt = $pdo->prepare('UPDATE games SET p1_seals = ?, p2_seals = ?, round_no = round_no + 1, current_player_id = ? WHERE id = ?');
        $stmt->execute([$p1_seals, $p2_seals, $loser, $game_id]);
        start_round($pdo, $game_id, $p1, $p2);
    }
}
