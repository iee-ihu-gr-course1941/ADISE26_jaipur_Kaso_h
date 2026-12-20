<?php
// Prepares the cards and tokens for a new round.

// Ola ta xartia kai oi markes tou prohgoumenou gyrou svinontai kai ftiaxnontai apo tin arxi.
// Prepei na kaleitai mesa se transaction apo ton caller.
function start_round($pdo, $game_id, $player1_id, $player2_id) {
    $stmt = $pdo->prepare('DELETE FROM game_cards WHERE game_id = ?');
    $stmt->execute([$game_id]);
    $stmt = $pdo->prepare('DELETE FROM game_tokens WHERE game_id = ?');
    $stmt->execute([$game_id]);

    // 55 cards in total. 3 of the 11 camels go straight to the market.
    $counts = [
        'diamond' => 6,
        'gold'    => 6,
        'silver'  => 6,
        'cloth'   => 8,
        'spice'   => 8,
        'leather' => 10,
        'camel'   => 8
    ];

    $deck = [];
    foreach ($counts as $type => $count) {
        for ($i = 0; $i < $count; $i++) {
            $deck[] = $type;
        }
    }
    shuffle($deck);

    // i agora ksekinaei me 3 kamiles kai 2 xartia apo tin trapoula
    $market = ['camel', 'camel', 'camel', array_shift($deck), array_shift($deck)];
    $hand1 = array_splice($deck, 0, 5);
    $hand2 = array_splice($deck, 0, 5);

    $stmt = $pdo->prepare('INSERT INTO game_cards (game_id, card_type, location, owner_id, position) VALUES (?, ?, ?, ?, ?)');

    foreach ($market as $i => $type) {
        $stmt->execute([$game_id, $type, 'market', null, $i + 1]);
    }

    // Camels in a hand go to the player's herd.
    foreach ($hand1 as $type) {
        $location = ($type == 'camel') ? 'herd' : 'hand';
        $stmt->execute([$game_id, $type, $location, $player1_id, null]);
    }
    foreach ($hand2 as $type) {
        $location = ($type == 'camel') ? 'herd' : 'hand';
        $stmt->execute([$game_id, $type, $location, $player2_id, null]);
    }

    // position 1 einai to pano xarti tis trapoulas
    foreach ($deck as $i => $type) {
        $stmt->execute([$game_id, $type, 'deck', null, $i + 1]);
    }

    create_tokens($pdo, $game_id);
}

// Creates all point tokens. Position 1 is the top of each stack.
function create_tokens($pdo, $game_id) {
    // oi markes ton emporeumaton einai taksinomimenes, i megaliteri pano
    $stacks = [
        'diamond' => [7, 7, 5, 5, 5],
        'gold'    => [6, 6, 5, 5, 5],
        'silver'  => [5, 5, 5, 5, 5],
        'cloth'   => [5, 3, 3, 2, 2, 1, 1],
        'spice'   => [5, 3, 3, 2, 2, 1, 1],
        'leather' => [4, 3, 2, 1, 1, 1, 1, 1, 1]
    ];

    // Bonus tokens are shuffled so nobody knows their value.
    $bonus = [
        'bonus3' => [3, 3, 2, 2, 2, 1, 1],
        'bonus4' => [6, 6, 5, 5, 4, 4],
        'bonus5' => [10, 10, 9, 8, 8]
    ];
    foreach ($bonus as $type => $values) {
        shuffle($values);
        $stacks[$type] = $values;
    }

    // mia marka kamilas, ti pairnei opoios exei tis perissoteres kamiles sto telos
    $stacks['camel'] = [5];

    $stmt = $pdo->prepare('INSERT INTO game_tokens (game_id, token_type, value, position) VALUES (?, ?, ?, ?)');
    foreach ($stacks as $type => $values) {
        foreach ($values as $i => $value) {
            $stmt->execute([$game_id, $type, $value, $i + 1]);
        }
    }
}
