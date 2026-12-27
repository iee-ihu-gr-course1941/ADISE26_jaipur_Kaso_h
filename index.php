<?php
// Syndesi me tin vasi (mesa apo ton fakelo lib)
require_once __DIR__ . '/lib/dbconnect.php';

// Aplo query gia na epiveveosoume oti i syndesi doulevei
$pdo->query('SELECT 1');

// Dilwnoume oti i apantisi einai JSON
header('Content-Type: application/json');

// Epistrofi epitiximenis apantisis
echo json_encode([
    'status' => 'ok',
    'db'     => 'connected',
]);