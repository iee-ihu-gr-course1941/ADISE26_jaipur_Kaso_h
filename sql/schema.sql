-- Jaipur - σχήμα βάσης

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS moves;
DROP TABLE IF EXISTS game_tokens;
DROP TABLE IF EXISTS game_cards;
DROP TABLE IF EXISTS game_rounds;
DROP TABLE IF EXISTS games;
DROP TABLE IF EXISTS players;

SET FOREIGN_KEY_CHECKS = 1;

-- Αποθηκεύει τους εγγεγραμμένους παίκτες, το μοναδικό τους username και το 32-ψήφιο hex authentication token που στέλνουν σε κάθε αίτημα.
CREATE TABLE players (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username    VARCHAR(30)  NOT NULL,
    token       CHAR(32)     NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_players_username (username),
    UNIQUE KEY uq_players_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- games: Κρατά τη γενική κατάσταση κάθε παρτίδας (ποιοι παίζουν, ποιος έχει σειρά, σε ποιον γύρο βρισκόμαστε και πόσες σφραγίδες νίκης/seals έχει ο καθένας).
CREATE TABLE games (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    status             ENUM('waiting','active','ended','aborted') NOT NULL DEFAULT 'waiting',
    player1_id         INT UNSIGNED NOT NULL,
    player2_id         INT UNSIGNED NULL,
    current_player_id  INT UNSIGNED NULL,
    round_no           TINYINT UNSIGNED NOT NULL DEFAULT 1,
    target_seals       TINYINT UNSIGNED NOT NULL DEFAULT 2,
    p1_seals           TINYINT UNSIGNED NOT NULL DEFAULT 0,
    p2_seals           TINYINT UNSIGNED NOT NULL DEFAULT 0,
    winner_id          INT UNSIGNED NULL,
    end_reason         ENUM('rounds','deadlock','timeout','abandoned') NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_action_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_games_status (status),
    CONSTRAINT fk_games_p1     FOREIGN KEY (player1_id)        REFERENCES players(id),
    CONSTRAINT fk_games_p2     FOREIGN KEY (player2_id)        REFERENCES players(id),
    CONSTRAINT fk_games_turn   FOREIGN KEY (current_player_id) REFERENCES players(id),
    CONSTRAINT fk_games_winner FOREIGN KEY (winner_id)         REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- game_rounds: Καταγράφει το τελικό σκορ, τον νικητή και τον λόγο λήξης για κάθε γύρο που ολοκληρώνεται (ώστε να υποστηρίζεται το Best-of-3).
CREATE TABLE game_rounds (
    game_id     INT UNSIGNED NOT NULL,
    round_no    TINYINT UNSIGNED NOT NULL,
    p1_points   SMALLINT UNSIGNED NOT NULL,
    p2_points   SMALLINT UNSIGNED NOT NULL,
    winner_id   INT UNSIGNED NOT NULL,
    end_reason  ENUM('tokens','deck','deadlock') NOT NULL,
    ended_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (game_id, round_no),
    CONSTRAINT fk_rounds_game   FOREIGN KEY (game_id)   REFERENCES games(id) ON DELETE CASCADE,
    CONSTRAINT fk_rounds_winner FOREIGN KEY (winner_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- position: σειρά στο deck (1 = πάνω) ή θέση στην αγορά (1-5)
-- game_cards: Παρακολουθεί τη θέση (deck, market, hand, herd, discard) και τη σειρά (position) καθεμιάς από τις 55 κάρτες της τρέχουσας παρτίδας.
CREATE TABLE game_cards (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    game_id    INT UNSIGNED NOT NULL,
    card_type  ENUM('diamond','gold','silver','cloth','spice','leather','camel') NOT NULL,
    location   ENUM('deck','market','hand','herd','discard') NOT NULL,
    owner_id   INT UNSIGNED NULL,
    position   SMALLINT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_cards_lookup (game_id, location, owner_id),
    CONSTRAINT fk_cards_game  FOREIGN KEY (game_id)  REFERENCES games(id) ON DELETE CASCADE,
    CONSTRAINT fk_cards_owner FOREIGN KEY (owner_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- owner_id NULL σημαίνει ότι η μάρκα είναι ακόμα στη στοίβα
-- game_tokens: Αποθηκεύει όλες τις μάρκες πόντων (εμπορευμάτων, bonus 3/4/5 καρτών και μάρκα καμήλας), την αξία τους και το αν βρίσκονται ακόμα στη στοίβα (owner_id IS NULL) ή στην κατοχή κάποιου παίκτη.
CREATE TABLE game_tokens (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    game_id     INT UNSIGNED NOT NULL,
    token_type  ENUM('diamond','gold','silver','cloth','spice','leather',
                     'bonus3','bonus4','bonus5','camel') NOT NULL,
    value       TINYINT UNSIGNED NOT NULL,
    position    TINYINT UNSIGNED NOT NULL,
    owner_id    INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_tokens_stack (game_id, token_type, owner_id, position),
    CONSTRAINT fk_tokens_game  FOREIGN KEY (game_id)  REFERENCES games(id) ON DELETE CASCADE,
    CONSTRAINT fk_tokens_owner FOREIGN KEY (owner_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- payload: τα δεδομένα της κίνησης σε json
-- moves: Λειτουργεί ως ιστορικό (audit log) καταγράφοντας χρονολογικά κάθε κίνηση (take, exchange, camels, sell) μαζί με τις παραμέτρους της σε JSON μορφή.
CREATE TABLE moves (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    game_id     INT UNSIGNED NOT NULL,
    round_no    TINYINT UNSIGNED NOT NULL,
    player_id   INT UNSIGNED NOT NULL,
    action      ENUM('take','exchange','camels','sell') NOT NULL,
    payload     TEXT NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_moves_game (game_id, id),
    CONSTRAINT fk_moves_game   FOREIGN KEY (game_id)   REFERENCES games(id) ON DELETE CASCADE,
    CONSTRAINT fk_moves_player FOREIGN KEY (player_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;