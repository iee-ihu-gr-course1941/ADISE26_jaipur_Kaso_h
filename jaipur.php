<?php
ini_set('display_errors', '0');

require_once __DIR__ . '/lib/response.php';
set_exception_handler('server_error'); // Oti sfalma den piasame ginetai JSON 500 anti gia PHP error page

require_once __DIR__ . '/lib/dbconnect.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/games.php'; // Fernoume tis synartiseis gia ta paixnidia



$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';


// To PATH_INFO einai oti akolouthei meta to jaipur.php sto URL (px /players)
$path = '/' . trim($_SERVER['PATH_INFO'] ?? '/', '/');

if ($method === 'POST' && $path === '/players') {
    handle_create_player($pdo);
} elseif ($method === 'GET' && $path === '/') {
    $pdo->query('SELECT 1');
    send_json(['status' => 'ok', 'db' => 'connected']);
} elseif ($method === 'GET' && $path === '/players/me') {
    handle_me($pdo);
}elseif ($method === 'POST' && $path === '/players/logout') {
    handle_logout_player($pdo); // Akyrwsi token tou paikti (logout)
} elseif ($method === 'POST' && $path === '/games') {
    handle_create_game($pdo); // Dimiourgia neou paixnidiou
} elseif ($method === 'GET' && $path === '/games') {
    handle_list_waiting_games($pdo); // Lista paixnidiwn pou perimenoun 2o paikti
} else {
    send_error('Endpoint not found', 404);
}
