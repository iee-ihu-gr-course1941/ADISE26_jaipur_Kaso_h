<?php
// Entry point of the API. Example: POST /jaipur.php/players

// O router, ola ta request pernane apo edw.

// Gia to URL /jaipur/jaipur.php/players/me, o apache vazei "$_SERVER['PATH_INFO']" + oti akolouthei to jaipur.php
// To trim vgazei tis '/' kai to explode to xwrizei se kommatia "parts[1] == 'me'"

// ta lathi tis php na min fainontai ston client (mono sto error log)
ini_set('display_errors', '0');

require_once __DIR__ . '/lib/dbconnect.php';
require_once __DIR__ . '/lib/response.php';
// Any uncaught error comes back as a JSON 500 instead of a php error page.
set_exception_handler('server_error');
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/setup.php';
require_once __DIR__ . '/lib/games.php';
require_once __DIR__ . '/lib/moves.php';
require_once __DIR__ . '/lib/scoring.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '/';
$parts = explode('/', trim($path, '/'));
$input = read_input();

// to HEAD einai idio me to GET, o apache den stelnei to body
if ($method == 'HEAD') {
    $method = 'GET';
}

// analoga me to prwto kommati tou path kai to method kaloume tin swsti function
// An to URL yparxei alla to method einai lathos, apantame 405 anti gia 404.
switch ($parts[0]) {
    case 'players':
        if ($method == 'POST' && count($parts) == 1) {
            login($pdo, $input);
        } else if ($method == 'GET' && count($parts) == 1) {
            list_players($pdo); // Neo endopoint, emfanizei olous tous players
        } else if ($method == 'GET' && count($parts) == 2 && $parts[1] == 'me') {
            // Handy for checking that a token works.
            $player = current_player($pdo);
            send_json($player);
        } else if (count($parts) == 1) {
            method_not_allowed('GET, POST');
        } else if (count($parts) == 2 && $parts[1] == 'me') {
            method_not_allowed('GET');
        } else {
            send_error('not found', 404);
        }
        break;

    case 'games':
        // to id tou paixnidiou prepei na einai arithmos
        if (isset($parts[1]) && !ctype_digit($parts[1])) {
            send_error('game id must be a number', 400);
        }

        if ($method == 'GET' && count($parts) == 1) {
            list_games($pdo);
        } else if ($method == 'POST' && count($parts) == 1) {
            create_game($pdo, current_player($pdo));
        } else if ($method == 'GET' && count($parts) == 2) {
            show_game($pdo, current_player($pdo), $parts[1]);
        } else if ($method == 'PUT' && count($parts) == 3 && $parts[2] == 'join') {
            join_game($pdo, current_player($pdo), $parts[1]);
        } else if ($method == 'POST' && count($parts) == 3 && $parts[2] == 'move') {
            make_move($pdo, current_player($pdo), $parts[1], $input);
        } else if ($method == 'POST' && count($parts) == 3 && $parts[2] == 'resign') {
            resign_game($pdo, current_player($pdo), $parts[1]);
        } else if (count($parts) == 1) {
            method_not_allowed('GET, POST');
        } else if (count($parts) == 2) {
            method_not_allowed('GET');
        } else if (count($parts) == 3 && $parts[2] == 'join') {
            method_not_allowed('PUT');
        } else if (count($parts) == 3 && ($parts[2] == 'move' || $parts[2] == 'resign')) {
            method_not_allowed('POST');
        } else {
            send_error('not found', 404);
        }
        break;

    case 'scoreboard':
        if ($method == 'GET' && count($parts) == 1) {
            scoreboard($pdo);
        } else if (count($parts) == 1) {
            method_not_allowed('GET');
        } else {
            send_error('not found', 404);
        }
        break;

    default:
        send_error('not found', 404);
}
