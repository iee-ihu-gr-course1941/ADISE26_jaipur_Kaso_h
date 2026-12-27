-- Jaipur - db schema

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS moves;
DROP TABLE IF EXISTS game_tokens;
DROP TABLE IF EXISTS game_cards;
DROP TABLE IF EXISTS game_rounds;
DROP TABLE IF EXISTS games;
DROP TABLE IF EXISTS players;

SET FOREIGN_KEY_CHECKS = 1;

-- players: username kai auth token kathe paikti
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

-- games: katastasi, paiktes, gyros kai seals kathe partidas
CREATE TABLE games (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    status             ENUM('waiting','active','ended','aborted') NOT NULL DEFAULT 'waiting',
    player1_id         INT UNSIGNED NOT NULL,
    player2_id         INT UNSIGNED NULL,
    current_player_id  INT UNSIGNED NULL,
    round_no           TINYINT UNSIGNED NOT NULL DEFAULT 1,
    p1_seals           TINYINT UNSIGNED NOT NULL DEFAULT 0,
    p2_seals           TINYINT UNSIGNED NOT NULL DEFAULT 0,
    winner_id          INT UNSIGNED NULL,
    end_reason         ENUM('rounds','timeout','abandoned') NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_action_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_games_status (status),
    CONSTRAINT fk_games_p1     FOREIGN KEY (player1_id)        REFERENCES players(id),
    CONSTRAINT fk_games_p2     FOREIGN KEY (player2_id)        REFERENCES players(id),
    CONSTRAINT fk_games_turn   FOREIGN KEY (current_player_id) REFERENCES players(id),
    CONSTRAINT fk_games_winner FOREIGN KEY (winner_id)         REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- game_rounds: skor, nikitis kai logos liksis kathe gyrou
CREATE TABLE game_rounds (
    game_id     INT UNSIGNED NOT NULL,
    round_no    TINYINT UNSIGNED NOT NULL,
    p1_points   SMALLINT UNSIGNED NOT NULL,
    p2_points   SMALLINT UNSIGNED NOT NULL,
    winner_id   INT UNSIGNED NOT NULL,
    end_reason  ENUM('tokens','deck') NOT NULL,
    ended_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (game_id, round_no),
    CONSTRAINT fk_rounds_game   FOREIGN KEY (game_id)   REFERENCES games(id) ON DELETE CASCADE,
    CONSTRAINT fk_rounds_winner FOREIGN KEY (winner_id) REFERENCES players(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- game_cards: thesi (deck/market/hand/herd/discard) kai seira kathe kartas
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

-- game_tokens: markes ponton, aksia kai katoxos (NULL = akoma sti stoiva)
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

-- moves: istoriko kiniseon kathe paikti me parametrous se JSON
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