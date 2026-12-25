# Jaipur - Web API

My project for the ADISE26 course (Web Systems Development) at IHU. I worked on it alone.

Jaipur is a card game for two players. You are traders in the market of Jaipur: you collect goods, sell them for points and whoever wins 2 rounds wins the game. In this project there is no graphical interface. The whole game is a Web API in PHP: you play it with curl or Postman, every answer is JSON, and the state of every game is kept in a MySQL database. So two people can play against each other from two different terminals.

**Live version:** the link on users.iee.ihu.gr will be added here after the deploy.

## Contents

- [The game in short](#the-game-in-short)
- [Running it locally](#running-it-locally)
- [How the API works](#how-the-api-works)
- [A full game step by step](#a-full-game-step-by-step)
- [Endpoints](#endpoints)
- [The game state](#the-game-state)
- [Errors](#errors)
- [Project structure and database](#project-structure-and-database)
- [Postman](#postman)

## The game in short

These are the rules as they are implemented in the API.

**Cards.** 55 cards in total: 6 diamonds, 6 gold, 6 silver, 8 cloth, 8 spice, 10 leather and 11 camels.

**Start of a round.** The market gets 3 camels and 2 cards from the deck, and each player gets 5 cards. Camels never stay in your hand, they go to your herd (the camels you own). The player who plays first in round 1 is chosen at random.

**Your turn.** On your turn you do exactly one of these four things:

| Action | What it does |
|---|---|
| `take` | Take one goods card from the market. The empty place is filled from the deck. |
| `exchange` | Take 2 or more goods cards from the market and give back the same number of cards, from your hand and/or camels from your herd. You cannot take and give the same type of card. |
| `camels` | Take all the camels from the market. The empty places are filled from the deck. |
| `sell` | Sell cards of one type from your hand. Diamonds, gold and silver are sold at least 2 at a time, the rest can be sold even one at a time. |

You can never have more than 7 cards in your hand (camels don't count, they are in the herd).

**Tokens.** When you sell, you get one token from the stack of that type of goods for every card you sell, from the top of the stack (the most valuable first), as long as the stack has tokens left. The stacks are:

| Goods | Tokens, from top to bottom |
|---|---|
| diamond | 7, 7, 5, 5, 5 |
| gold | 6, 6, 5, 5, 5 |
| silver | 5, 5, 5, 5, 5 |
| cloth | 5, 3, 3, 2, 2, 1, 1 |
| spice | 5, 3, 3, 2, 2, 1, 1 |
| leather | 4, 3, 2, 1, 1, 1, 1, 1, 1 |

If you sell 3, 4 or 5+ cards at once, you also get a bonus token. Bonus tokens are shuffled, and your opponent can't see how much yours are worth until the end of the round:

| Sold | Bonus token values |
|---|---|
| 3 cards | 1 to 3 |
| 4 cards | 4 to 6 |
| 5 or more | 8 to 10 |

**End of a round.** A round ends right after a move when 3 goods token stacks are empty, or when the market cannot be filled back to 5 cards because the deck is empty. Then:

1. The player with more camels in the herd gets the camel token (5 points). If both have the same number, nobody gets it.
2. The player with more points wins the round. If the points are equal, the one with more bonus tokens wins, and if that is equal too, the one with more goods tokens. In the very rare case that everything is equal, I made a simple rule: the player who did *not* make the last move wins.
3. The winner gets a seal of excellence.

**End of the game.** Whoever gets 2 seals first wins the game. If nobody has 2 yet, a new round starts with new cards and tokens, and the loser of the previous round plays first.

**Leaving and timeout.** You can resign from a game at any time and then your opponent wins. Each player has 10 minutes for every move. If you don't play in time, you lose the game. There is no cron job for this: the server checks the time every time someone opens or plays in the game.

## Running it locally

You need XAMPP (or any Apache + PHP 8.2 or newer + MySQL/MariaDB).

1. Clone the repository somewhere on your computer.
2. Create a database called `jaipur_db` and import `sql/schema.sql`. You can do it from phpMyAdmin or MySQL Workbench, or from the command line in Git Bash or cmd (the `<` does not work in PowerShell, and with XAMPP the `mysql` program is in `C:\xampp\mysql\bin`):
   ```bash
   mysql -u root -e "CREATE DATABASE jaipur_db"
   mysql -u root jaipur_db < sql/schema.sql
   ```
3. Copy `lib/db_upass.example.php` to `lib/db_upass.php` and put your own database user, password and database name in it. This file is in `.gitignore`, so passwords never go to GitHub.
4. Make Apache serve the project folder at `http://localhost/jaipur/`. With XAMPP I added an alias at the end of `apache/conf/extra/httpd-xampp.conf` (it works in `httpd.conf` too):
   ```apache
   Alias /jaipur "C:/path/to/ADISE26_jaipur_Kaso_h"
   <Directory "C:/path/to/ADISE26_jaipur_Kaso_h">
       Require all granted
   </Directory>
   ```
5. Restart Apache and try it:
   ```bash
   curl -X POST http://localhost/jaipur/jaipur.php/players -d '{"username":"kaso"}'
   ```
   If you get back a `token`, everything works. Opening `http://localhost/jaipur/` in the browser shows a small start page with the address of the API.

On the users.iee.ihu.gr server the code connects to MySQL through a socket instead of `localhost` (see `lib/dbconnect.php`).

## How the API works

**Base URL.** Every endpoint is under `jaipur.php`. Locally that is:

```
http://localhost/jaipur/jaipur.php
```

so for example the list of games is `GET http://localhost/jaipur/jaipur.php/games`. In the rest of this README I only write the part after `jaipur.php`.

**JSON.** The body of a request is a JSON object, and every response is JSON (`Content-Type: application/json`). Requests that don't need data can be sent without a body. A body that is not a JSON object (for example broken JSON) is rejected with 400 `request body must be a JSON object`.

**Login and token.** There are no passwords. You log in with a username, the server creates the player and gives you a token, and from then on you send the token in the `X-Token` header of every request that needs a player:

```
X-Token: 3f2c9a7d1e8b4c6a9f0e2d5b7a1c3e8f
```

The token is the only proof of who you are, so you keep it to yourself. A username can be used only once: if it already exists you get 409 and you have to pick another one. This way nobody can get the token of another player just by knowing their username. If you lose your token, just log in again with a new name.

**Which requests need a token:**

| Method | URL | Token | What it does |
|---|---|---|---|
| POST | `/players` | no | Log in (create a player) |
| GET | `/players` | no | List of all players |
| GET | `/players/me` | yes | Who am I |
| POST | `/games` | yes | Create a new game |
| GET | `/games` | no | Games that are waiting or being played |
| GET | `/games/{id}` | yes | The state of a game, as you see it |
| PUT | `/games/{id}/join` | yes | Join a game as the second player |
| POST | `/games/{id}/move` | yes | Make a move |
| POST | `/games/{id}/resign` | yes | Resign (or cancel your game if nobody joined yet) |
| GET | `/scoreboard` | no | Wins and losses of all players |

**Times** like `created_at` are in UTC.

**One game at a time.** A player can be in only one waiting or active game at a time. When a game ends (or you resign) you can create or join a new one.

## A full game step by step

Two players, kaso and eleni, each in their own terminal. On Windows: in PowerShell write `curl.exe` instead of `curl` (there `curl` is something else), and in Windows PowerShell 5.1 (the one that comes with Windows) also put a `\` before every `"` in the body, like `-d '{\"username\":\"kaso\"}'`, otherwise the quotes get lost and you get 400 `request body must be a JSON object`. In `cmd` the quotes are different, write the body as `-d "{\"username\":\"kaso\"}"`.

```bash
# 1. both log in and keep their token (if you already made kaso in the test above, use that token)
curl -X POST http://localhost/jaipur/jaipur.php/players -d '{"username":"kaso"}'
curl -X POST http://localhost/jaipur/jaipur.php/players -d '{"username":"eleni"}'

# 2. kaso creates a game (the answer has the game_id, say 7)
curl -X POST http://localhost/jaipur/jaipur.php/games -H "X-Token: KASO_TOKEN"

# 3. eleni finds it in the list and joins, the game starts
curl http://localhost/jaipur/jaipur.php/games
curl -X PUT http://localhost/jaipur/jaipur.php/games/7/join -H "X-Token: ELENI_TOKEN"

# 4. each player looks at the game, "your_turn" says who plays now
curl http://localhost/jaipur/jaipur.php/games/7 -H "X-Token: KASO_TOKEN"

# 5. the player whose turn it is makes a move
curl -X POST http://localhost/jaipur/jaipur.php/games/7/move -H "X-Token: KASO_TOKEN" -d '{"action":"camels"}'

# 6. the other player checks the state again: "opponent_moves" shows what was played,
#    "your_turn" is now true, and so on until someone wins 2 rounds
curl http://localhost/jaipur/jaipur.php/games/7 -H "X-Token: ELENI_TOKEN"

# 7. at the end, the scoreboard
curl http://localhost/jaipur/jaipur.php/scoreboard
```

There is no push from the server, so the player who waits checks the state from time to time. When `your_turn` becomes `true` it's your move.

## Endpoints

### POST /players - log in

Creates a new player and returns the token.

Body:

```json
{"username": "kaso"}
```

The username must be 3 to 30 characters: English letters, numbers or `_`.

Response `201 Created`:

```json
{
  "player_id": 12,
  "username": "kaso",
  "token": "3f2c9a7d1e8b4c6a9f0e2d5b7a1c3e8f"
}
```

| Status | Error | When |
|---|---|---|
| 400 | `username is required` | There is no `username` in the body or it is not text |
| 400 | `username must be 3-30 letters, numbers or _` | Wrong length or characters |
| 409 | `username already taken` | A player with this name already exists |

### GET /players - list of players

No token needed. The tokens of the players are never shown.

Response `200 OK`:

```json
[
  {"id": 12, "username": "kaso", "created_at": "2026-12-25 14:15:02", "last_seen": "2026-12-25 14:20:41"},
  {"id": 13, "username": "eleni", "created_at": "2026-12-25 14:15:30", "last_seen": "2026-12-25 14:19:58"}
]
```

`last_seen` is the last time the player sent a request that needs the token.

### GET /players/me - who am I

Handy to check that your token works. Header: `X-Token`.

Response `200 OK`:

```json
{"id": 12, "username": "kaso"}
```

| Status | Error | When |
|---|---|---|
| 401 | `missing X-Token header` | No token sent |
| 401 | `invalid token` | The token does not belong to any player |

These two 401 errors are the same for every endpoint that needs a token, so I don't repeat them below.

### POST /games - create a game

Creates a new game and you are its first player. The game waits until someone joins. Header: `X-Token`. No body.

Response `201 Created`:

```json
{"game_id": 7, "status": "waiting"}
```

| Status | Error | When |
|---|---|---|
| 409 | `you are already in a game` | You already have a waiting or active game |
| 503 | `server busy, please try again` | Very rare, another create or join request of yours was still running after 10 seconds (a double click just gives 409) |

### GET /games - open games

No token needed. Shows the games that are waiting for a second player and the games that are being played right now. Games that have ended are not shown.

Response `200 OK`:

```json
[
  {"id": 5, "status": "active", "round_no": 2, "player1": "nikos", "player2": "maria", "created_at": "2026-12-25 13:40:11"},
  {"id": 7, "status": "waiting", "round_no": 1, "player1": "kaso", "player2": null, "created_at": "2026-12-25 14:15:02"}
]
```

A game where the player to move has run out of time is not shown either, even if nobody has opened it since.

### GET /games/{id} - game state

Shows the game as you see it: your hand, the market, the tokens, the scores and what your opponent played. Only the two players of the game can see it. Header: `X-Token`.

The response is described in [The game state](#the-game-state) below.

| Status | Error | When |
|---|---|---|
| 400 | `game id must be a number` | For example `/games/abc` |
| 403 | `you are not a player in this game` | The game belongs to other players |
| 404 | `game not found` | There is no game with this id |

### PUT /games/{id}/join - join a game

You become the second player. The game starts right away: the cards are dealt and the first player is chosen at random. Header: `X-Token`. No body.

Response `200 OK`: the full [game state](#the-game-state), look at `your_turn` to see who plays first.

| Status | Error | When |
|---|---|---|
| 404 | `game not found` | There is no game with this id |
| 409 | `game is not waiting for players` | Somebody else joined first, or the game is over |
| 409 | `you cannot join your own game` | You created this game |
| 409 | `you are already in a game` | You have another waiting or active game |
| 503 | `server busy, please try again` | Very rare, another create or join request of yours was still running after 10 seconds |

### POST /games/{id}/move - make a move

Header: `X-Token`. The body says which action you do. Card names are always `diamond`, `gold`, `silver`, `cloth`, `spice`, `leather` and `camel`.

**take** one goods card from the market:

```json
{"action": "take", "card": "cloth"}
```

**exchange** two or more cards. `take` are the goods you take from the market, `give` are the cards you give back (from your hand, or `camel` from your herd). The two lists must have the same length:

```json
{"action": "exchange", "take": ["gold", "silver"], "give": ["leather", "camel"]}
```

**camels**, take all the camels of the market:

```json
{"action": "camels"}
```

**sell** cards of one type from your hand. `count` is a number:

```json
{"action": "sell", "card": "leather", "count": 3}
```

Response `200 OK`: the new [game state](#the-game-state). After a good move `your_turn` becomes `false`. If your move ended a round, the result is in `finished_rounds` and `round` has gone up. One exception for `your_turn`: if you lost that round, you play first in the new round, so `your_turn` is `true` again. If your move ended the game, `status` is `ended`, `round` stays at the last round and `your_turn` is `false`.

Errors for every action:

| Status | Error | When |
|---|---|---|
| 400 | `game id must be a number` | For example `/games/abc/move` |
| 403 | `you are not a player in this game` | The game belongs to other players |
| 404 | `game not found` | There is no game with this id |
| 409 | `game is not active` | The game is still waiting, or it is over |
| 409 | `it is not your turn` | Wait for your opponent |
| 400 | `action must be take, exchange, camels or sell` | Missing or unknown `action` |

Errors of each action (all of them 400):

| Action | Error | When |
|---|---|---|
| take | `card must be diamond, gold, silver, cloth, spice or leather` | Missing or wrong card. Camels are taken with the `camels` action |
| take | `there is no cloth in the market` | That card is not in the market |
| take | `you cannot have more than 7 cards in your hand` | Your hand is full |
| exchange | `take and give must be lists of cards` | `take` or `give` is missing or not a list |
| exchange | `you must take at least 2 cards` | For one card use `take` |
| exchange | `take and give must have the same number of cards` | |
| exchange | `you can only take goods, camels are taken with the camels action` | There is a camel or an unknown name in `take` |
| exchange | `unknown card in give` | A wrong name in `give` |
| exchange | `you cannot take and give the same type of card` | For example take gold and give gold |
| exchange | `there are not enough gold in the market` | The market doesn't have the cards you asked for |
| exchange | `you do not have enough leather` | You don't have the cards (or camels) you want to give |
| exchange | `you cannot have more than 7 cards in your hand` | You would end up with more than 7 cards |
| camels | `there are no camels in the market` | |
| sell | `card must be diamond, gold, silver, cloth, spice or leather` | Missing or wrong card. Camels can't be sold |
| sell | `count must be a number from 1 and up` | `count` is missing, not a whole number, or less than 1 |
| sell | `you must sell at least 2 gold` | Diamonds, gold and silver are sold at least 2 at a time |
| sell | `you do not have 3 leather` | You don't have that many cards of this type |

When a move is rejected nothing changes and it is still your turn.

### POST /games/{id}/resign - resign

Header: `X-Token`. No body.

- In a game that is still waiting (nobody joined), the game is just cancelled and nobody wins.
- In an active game you lose and your opponent wins.

In both cases the game gets `status: "aborted"` and `end_reason: "abandoned"`.

Response `200 OK`: the [game state](#the-game-state). For example, when kaso resigns from an active game, eleni (player 13) is the winner:

```jsonc
{
  "game_id": 9,
  "status": "aborted",
  "round": 1,
  "your_turn": false,
  "seals": {"you": 0, "opponent": 0},
  "winner_id": 13,
  "end_reason": "abandoned",
  // ... and then market, hands, tokens etc. like in every game state
}
```

| Status | Error | When |
|---|---|---|
| 403 | `you are not a player in this game` | The game belongs to other players |
| 404 | `game not found` | There is no game with this id |
| 409 | `game is already over` | The game has ended, was cancelled, or someone already resigned or ran out of time |

### GET /scoreboard - wins and losses

No token needed. Counts every game that has a winner: games that ended normally, games where someone resigned and games lost by timeout (a timeout counts from the moment the server notices it, see *Leaving and timeout* above). Cancelled games (nobody joined) don't count. Sorted by wins, then by fewer losses.

Response `200 OK`:

```json
[
  {"username": "kaso", "played": 3, "wins": 2, "losses": 1},
  {"username": "eleni", "played": 3, "wins": 1, "losses": 2}
]
```

Players who have not finished any game are not in the list.

## The game state

`GET /games/{id}`, `PUT /games/{id}/join`, `POST /games/{id}/move` and `POST /games/{id}/resign` all return the state of the game, as the player who sent the request sees it. You see your own hand, but only the *number* of cards of your opponent, and the bonus tokens only show how many are left, not their values.

A game that is still waiting has only the first fields:

```json
{
  "game_id": 7,
  "status": "waiting",
  "round": 1,
  "your_turn": false,
  "seals": {"you": 0, "opponent": 0},
  "winner_id": null,
  "end_reason": null
}
```

When both players are in, the state is complete. This is what eleni sees right after kaso sold a leather, so now it is eleni's turn:

```json
{
  "game_id": 7,
  "status": "active",
  "round": 1,
  "your_turn": true,
  "seals": {"you": 0, "opponent": 0},
  "winner_id": null,
  "end_reason": null,
  "seconds_left": 596,
  "market": ["spice", "diamond", "gold", "cloth", "diamond"],
  "your_hand": ["gold", "silver", "cloth", "leather"],
  "your_camels": 0,
  "opponent_hand_size": 1,
  "opponent_camels": 6,
  "deck_size": 37,
  "tokens": {
    "goods": {
      "diamond": [7, 7, 5, 5, 5],
      "gold": [6, 6, 5, 5, 5],
      "silver": [5, 5, 5, 5, 5],
      "cloth": [3, 3, 2, 2, 1, 1],
      "spice": [5, 3, 3, 2, 2, 1, 1],
      "leather": [3, 2, 1, 1, 1, 1, 1, 1]
    },
    "bonus_left": {"bonus3": 7, "bonus4": 6, "bonus5": 5},
    "camel_token": true
  },
  "your_points": 5,
  "opponent_tokens": 1,
  "finished_rounds": [],
  "opponent_moves": [
    {"round": 1, "action": "sell", "details": {"card": "leather", "count": 1}}
  ]
}
```

What each field means:

| Field | Meaning |
|---|---|
| `game_id` | The id of the game |
| `status` | `waiting` (needs a second player), `active` (being played), `ended` (someone won 2 rounds) or `aborted` (resign, cancel or timeout) |
| `round` | The round being played now (or the last one, if the game is over) |
| `your_turn` | `true` if you must play now. Always `false` when the game is not active |
| `seals` | Rounds won so far by you and by your opponent |
| `winner_id` | The `player_id` of the winner of the game (your own id is in `/players/me`), `null` while it is being played or if it was cancelled |
| `end_reason` | Why the game ended: `rounds` (2 rounds won), `abandoned` (resign or cancel), `timeout`. `null` while it is being played |
| `seconds_left` | Only in active games: how many seconds the player to move has left. When the time runs out, that player loses |
| `market` | The cards in the market, in the order of their places (normally 5) |
| `your_hand` | Your cards, grouped by type in the order diamond, gold, silver, cloth, spice, leather. Never more than 7 |
| `your_camels` | How many camels you have in your herd |
| `opponent_hand_size` | How many cards your opponent has in hand |
| `opponent_camels` | How many camels your opponent has (the herd is public) |
| `deck_size` | Cards left in the deck |
| `tokens.goods` | The tokens still in each goods stack, the first one is the one you get next |
| `tokens.bonus_left` | How many bonus tokens are left for selling 3, 4 and 5+ cards |
| `tokens.camel_token` | `true` while the camel token has not been given (it is given at the end of each round) |
| `your_points` | Your points in this round (the tokens you have) |
| `opponent_tokens` | How many tokens your opponent has. Their points stay hidden until the end of the round, because the bonus tokens are secret |
| `finished_rounds` | The result of every round that has ended: `round`, `your_points`, `opponent_points`, `you_won`, `end_reason` (`tokens` = 3 stacks empty, `deck` = deck empty) |
| `opponent_moves` | What your opponent played since your last move. Usually one move, sometimes two when a new round starts with your opponent. `details` is the body of that move without `action`, and for `camels` it is how many camels were taken, for example `{"card": "leather", "count": 1}` or `{"camels": 2}` |

The `status` of a game changes like this:

```mermaid
stateDiagram-v2
    [*] --> waiting: POST /games
    waiting --> active: PUT join
    waiting --> aborted: resign, nobody wins
    active --> active: moves and new rounds
    active --> ended: someone wins 2 rounds
    active --> aborted: resign or timeout, the other player wins
```

At the end of the game, `status` is `ended`, `winner_id` is set, `end_reason` is `rounds`, and `finished_rounds` has every round:

```json
"finished_rounds": [
  {"round": 1, "your_points": 61, "opponent_points": 52, "you_won": true, "end_reason": "tokens"},
  {"round": 2, "your_points": 47, "opponent_points": 55, "you_won": false, "end_reason": "deck"},
  {"round": 3, "your_points": 58, "opponent_points": 49, "you_won": true, "end_reason": "tokens"}
]
```

## Errors

Every error comes back with an HTTP status code and a JSON body with the message:

```json
{"error": "it is not your turn"}
```

| Status | Meaning |
|---|---|
| 200 OK | Everything went fine |
| 201 Created | A player or a game was created |
| 400 Bad Request | Something is wrong in the request: broken JSON, missing field, illegal move |
| 401 Unauthorized | No token, or a token that doesn't exist |
| 403 Forbidden | The game is not yours |
| 404 Not Found | The game or the URL does not exist |
| 405 Method Not Allowed | The URL exists but not with this method, for example `DELETE /games`. The `Allow` header says which methods work |
| 409 Conflict | The request is fine but the game doesn't allow it right now: not your turn, game over, username taken, already in a game |
| 500 Internal Server Error | Something went wrong on the server. The details go to the server log, not to the response |
| 503 Service Unavailable | The server waited 10 seconds for another create or join request of the same player, try again |

On every `/games/{id}/...` URL, an id that is not a number (for example `/games/abc`) gives 400 `game id must be a number`.

## Project structure and database

```
index.php           small start page with the address of the API
jaipur.php          the router: every request comes here and goes to the right function
lib/
  dbconnect.php     connection to the database (PDO)
  db_upass.php      database user and password (not on GitHub)
  db_upass.example.php  what db_upass.php looks like
  response.php      JSON answers, errors and reading the request body
  auth.php          login and checking the token
  games.php         create, join, list and show games, resign, timeout, scoreboard
  setup.php         deals the cards and the tokens of a new round
  moves.php         the four moves
  scoring.php       end of a round, seals and the winner of the game
sql/schema.sql      the tables of the database
postman/            my Postman collection
```

The router reads the path after `jaipur.php` (`PATH_INFO`), splits it on `/` and calls the function for that method and path.

Tables:

| Table | What it keeps |
|---|---|
| `players` | Username and token of every player |
| `games` | Who plays, whose turn it is, round, seals, status, winner and the time of the last move |
| `game_cards` | Where each of the 55 cards of the current round is: deck, market, hand, herd or discard |
| `game_tokens` | All the tokens of the current round and who owns them (`owner_id` empty means still in the stack) |
| `game_rounds` | The score and the winner of every finished round |
| `moves` | Every move that was played, with its details in JSON |

A few things I took care of:

- Every move runs in a transaction and locks the game row (`SELECT ... FOR UPDATE`). If something fails in the middle, nothing is saved. Two requests at the same time can't both play.
- All queries are prepared statements, so the input of the user never goes straight into the SQL.
- The tokens are random (`random_bytes`), and they are never shown in any list.
- Unexpected errors come back as a JSON 500 without the details of the server.

## Postman

In the `postman/` folder is the collection I used for testing. It uses these collection variables:

- `base_url`: you set it yourself, for example `http://localhost/jaipur`
- `token` and `token2`: the tokens of the two players, filled in by the login requests
- `game_id`: filled in by the create game request
- `turn_token`: the token of the player whose turn it is, so the move requests always use the right player. The join and move requests update it after every move.

The values are empty in the repository. The collection is in the file format of the Postman desktop app, one YAML file for every request in `postman/collections/Jaipur/`.
