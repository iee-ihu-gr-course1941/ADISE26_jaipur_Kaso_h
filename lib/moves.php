<?php
// The four moves: take, exchange, camels, sell.

// Undoes everything done in the move and sends the error.
function move_error($pdo, $message, $code = 400) {
    $pdo->rollBack();
    send_error($message, $code);
}

function is_goods($type) {
    return in_array($type, ['diamond', 'gold', 'silver', 'cloth', 'spice', 'leather'], true);
}

// Returns the cards (id, position) of one type in one place.
function find_cards($pdo, $game_id, $location, $owner_id, $type) {
    if ($owner_id === null) {
        $stmt = $pdo->prepare('SELECT id, position FROM game_cards WHERE game_id = ? AND location = ? AND card_type = ? ORDER BY position');
        $stmt->execute([$game_id, $location, $type]);
    } else {
        $stmt = $pdo->prepare('SELECT id, position FROM game_cards WHERE game_id = ? AND location = ? AND owner_id = ? AND card_type = ?');
        $stmt->execute([$game_id, $location, $owner_id, $type]);
    }
    return $stmt->fetchAll();
}

function move_card($pdo, $card_id, $location, $owner_id, $position) {
    $stmt = $pdo->prepare('UPDATE game_cards SET location = ?, owner_id = ?, position = ? WHERE id = ?');
    $stmt->execute([$location, $owner_id, $position, $card_id]);
}

// Puts the top card of the deck in an empty market place.
// an i trapoula einai adeia i agora menei me ligotera apo 5 xartia
function refill_market($pdo, $game_id, $position) {
    $stmt = $pdo->prepare("SELECT id FROM game_cards WHERE game_id = ? AND location = 'deck' ORDER BY position LIMIT 1");
    $stmt->execute([$game_id]);
    $card = $stmt->fetch();
    if ($card) {
        move_card($pdo, $card['id'], 'market', null, $position);
    }
}

function make_move($pdo, $player, $game_id, $input) {
    // an o paiktis argise para poli to paixnidi teleiwnei edw
    check_timeout($pdo, $game_id);
    $pdo->beginTransaction();

    // kleidwnoume to paixnidi gia na min ginoun 2 kiniseis tautoxrona
    $stmt = $pdo->prepare('SELECT * FROM games WHERE id = ? FOR UPDATE');
    $stmt->execute([$game_id]);
    $game = $stmt->fetch();
    $me = $player['id'];

    if (!$game) {
        move_error($pdo, 'game not found', 404);
    }
    if ($game['player1_id'] != $me && $game['player2_id'] != $me) {
        move_error($pdo, 'you are not a player in this game', 403);
    }
    if ($game['status'] != 'active') {
        move_error($pdo, 'game is not active', 409);
    }
    if ($game['current_player_id'] != $me) {
        move_error($pdo, 'it is not your turn', 409);
    }

    // is_string giati sto php to true == 'take' vgainei true
    $action = (isset($input['action']) && is_string($input['action'])) ? $input['action'] : '';

    if ($action == 'take') {
        $payload = do_take($pdo, $game, $me, $input);
    } else if ($action == 'exchange') {
        $payload = do_exchange($pdo, $game, $me, $input);
    } else if ($action == 'camels') {
        $payload = do_camels($pdo, $game, $me);
    } else if ($action == 'sell') {
        $payload = do_sell($pdo, $game, $me, $input);
    } else {
        move_error($pdo, 'action must be take, exchange, camels or sell', 400);
    }

    // Save the move in the history.
    $stmt = $pdo->prepare('INSERT INTO moves (game_id, round_no, player_id, action, payload) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$game_id, $game['round_no'], $me, $action, json_encode($payload)]);

    // seira pairnei o allos paiktis
    $opponent = ($game['player1_id'] == $me) ? $game['player2_id'] : $game['player1_id'];
    $stmt = $pdo->prepare('UPDATE games SET current_player_id = ?, last_action_at = NOW() WHERE id = ?');
    $stmt->execute([$opponent, $game_id]);

    // meta apo kathe kinisi elegxoume an teleiwse o gyros
    $reason = round_end_reason($pdo, $game_id);
    if ($reason !== null) {
        end_round($pdo, $game_id, $reason);
    }

    $pdo->commit();

    send_json(game_state($pdo, $game_id, $player));
}

// Take one goods card from the market.
function do_take($pdo, $game, $me, $input) {
    $type = isset($input['card']) ? $input['card'] : '';
    if (!is_goods($type)) {
        move_error($pdo, 'card must be diamond, gold, silver, cloth, spice or leather');
    }

    $cards = find_cards($pdo, $game['id'], 'market', null, $type);
    if (count($cards) == 0) {
        move_error($pdo, "there is no $type in the market");
    }
    if (count_cards($pdo, $game['id'], 'hand', $me) >= 7) {
        move_error($pdo, 'you cannot have more than 7 cards in your hand');
    }

    move_card($pdo, $cards[0]['id'], 'hand', $me, null);
    refill_market($pdo, $game['id'], $cards[0]['position']);

    return ['card' => $type];
}

// Take 2 or more goods and give back the same number of cards (goods or camels).
function do_exchange($pdo, $game, $me, $input) {
    $take = isset($input['take']) ? $input['take'] : null;
    $give = isset($input['give']) ? $input['give'] : null;

    if (!is_array($take) || !is_array($give)) {
        move_error($pdo, 'take and give must be lists of cards');
    }
    // an steilei json object anti gia lista, kratame mono tis times
    $take = array_values($take);
    $give = array_values($give);
    if (count($take) < 2) {
        move_error($pdo, 'you must take at least 2 cards');
    }
    if (count($take) != count($give)) {
        move_error($pdo, 'take and give must have the same number of cards');
    }
    foreach ($take as $type) {
        if (!is_goods($type)) {
            move_error($pdo, 'you can only take goods, camels are taken with the camels action');
        }
    }
    foreach ($give as $type) {
        if (!is_goods($type) && $type !== 'camel') {
            move_error($pdo, 'unknown card in give');
        }
    }
    // den mporeis na pareis kai na dwseis to idio eidos
    if (count(array_intersect($take, $give)) > 0) {
        move_error($pdo, 'you cannot take and give the same type of card');
    }

    // array_count_values gives for example ['gold' => 2, 'silver' => 1]
    $take_ids = [];
    $positions = [];
    foreach (array_count_values($take) as $type => $n) {
        $cards = find_cards($pdo, $game['id'], 'market', null, $type);
        if (count($cards) < $n) {
            move_error($pdo, "there are not enough $type in the market");
        }
        for ($i = 0; $i < $n; $i++) {
            $take_ids[] = $cards[$i]['id'];
            $positions[] = $cards[$i]['position'];
        }
    }

    $give_ids = [];
    $give_from_hand = 0;
    foreach (array_count_values($give) as $type => $n) {
        // oi kamiles einai sto herd, ta alla sto xeri
        $location = ($type == 'camel') ? 'herd' : 'hand';
        $cards = find_cards($pdo, $game['id'], $location, $me, $type);
        if (count($cards) < $n) {
            move_error($pdo, "you do not have enough $type");
        }
        for ($i = 0; $i < $n; $i++) {
            $give_ids[] = $cards[$i]['id'];
        }
        if ($type != 'camel') {
            $give_from_hand += $n;
        }
    }

    $hand = count_cards($pdo, $game['id'], 'hand', $me);
    if ($hand - $give_from_hand + count($take) > 7) {
        move_error($pdo, 'you cannot have more than 7 cards in your hand');
    }

    // The given cards go to the places of the taken ones.
    foreach ($take_ids as $id) {
        move_card($pdo, $id, 'hand', $me, null);
    }
    foreach ($give_ids as $i => $id) {
        move_card($pdo, $id, 'market', null, $positions[$i]);
    }

    return ['take' => $take, 'give' => $give];
}

// Take all camels from the market.
function do_camels($pdo, $game, $me) {
    $cards = find_cards($pdo, $game['id'], 'market', null, 'camel');
    if (count($cards) == 0) {
        move_error($pdo, 'there are no camels in the market');
    }

    foreach ($cards as $card) {
        move_card($pdo, $card['id'], 'herd', $me, null);
    }
    foreach ($cards as $card) {
        refill_market($pdo, $game['id'], $card['position']);
    }

    return ['camels' => count($cards)];
}

// Sell cards of one type and take the tokens.
function do_sell($pdo, $game, $me, $input) {
    $type = isset($input['card']) ? $input['card'] : '';
    $count = isset($input['count']) ? $input['count'] : 0;

    if (!is_goods($type)) {
        move_error($pdo, 'card must be diamond, gold, silver, cloth, spice or leather');
    }
    if (!is_int($count) || $count < 1) {
        move_error($pdo, 'count must be a number from 1 and up');
    }
    // ta akriva emporeumata poulienai toulaxiston 2 2
    if (in_array($type, ['diamond', 'gold', 'silver']) && $count < 2) {
        move_error($pdo, "you must sell at least 2 $type");
    }

    $cards = find_cards($pdo, $game['id'], 'hand', $me, $type);
    if (count($cards) < $count) {
        move_error($pdo, "you do not have $count $type");
    }

    for ($i = 0; $i < $count; $i++) {
        move_card($pdo, $cards[$i]['id'], 'discard', null, null);
    }

    // One token for each card sold, as long as the stack has tokens.
    take_tokens($pdo, $game['id'], $type, $count, $me);

    if ($count >= 5) {
        take_tokens($pdo, $game['id'], 'bonus5', 1, $me);
    } else if ($count == 4) {
        take_tokens($pdo, $game['id'], 'bonus4', 1, $me);
    } else if ($count == 3) {
        take_tokens($pdo, $game['id'], 'bonus3', 1, $me);
    }

    return ['card' => $type, 'count' => $count];
}

// Gives the player the top $n tokens of a stack.
function take_tokens($pdo, $game_id, $type, $n, $me) {
    $stmt = $pdo->prepare('SELECT id FROM game_tokens WHERE game_id = ? AND token_type = ? AND owner_id IS NULL ORDER BY position');
    $stmt->execute([$game_id, $type]);
    $tokens = array_slice($stmt->fetchAll(), 0, $n);

    $stmt = $pdo->prepare('UPDATE game_tokens SET owner_id = ? WHERE id = ?');
    foreach ($tokens as $token) {
        $stmt->execute([$me, $token['id']]);
    }
}
