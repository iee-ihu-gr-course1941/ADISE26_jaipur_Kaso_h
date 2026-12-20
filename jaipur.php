<?php
// Entry point of the API. Example: POST /jaipur.php/players

// O router, ola ta request pernane apo edw.

// Gia to URL /jaipur/jaipur.php/players/me, o apache vazei "$_SERVER['PATH_INFO']" + oti akolouthei to jaipur.php
// To trim vgazei tis '/' kai to explode to xwrizei se kommatia "parts[1] == 'me'"

require_once __DIR__ . '/lib/dbconnect.php';
require_once __DIR__ . '/lib/response.php';
require_once __DIR__ . '/lib/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '/';
$parts = explode('/', trim($path, '/'));
$input = read_input();

// analoga me to prwto kommati tou path kai to method kaloume tin swsti function
switch ($parts[0]) {
    case 'players':
        if ($method == 'POST' && count($parts) == 1) {
            login($pdo, $input);
        } else if ($method == 'GET' && count($parts) == 1) {
            list_players($pdo); // Neo endopoint, emfanizei olous tous players
        } else if ($method == 'GET' && isset($parts[1]) && $parts[1] == 'me') {
            // Handy for checking that a token works.
            $player = current_player($pdo);
            send_json($player);
        } else {
            send_error('not found', 404);
        }
        break;

    default:
        send_error('not found', 404);
}
