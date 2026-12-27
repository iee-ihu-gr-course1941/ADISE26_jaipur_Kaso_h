<?php
// Fortosi ton stoixeion syndesis aneksartita apo ton fakelo pou to kalei
require_once __DIR__ . '/db_upass.php';

// Epilogi DSN analoga me to perivallon (Unix socket ston server / host topika)
if (gethostname() === 'users.iee.ihu.gr') {
    $dsn = "mysql:unix_socket=/home/student/iee/2022/kasochon/mysql/run/mysql.sock;dbname=$DB_NAME;charset=utf8mb4";
} else {
    $dsn = "mysql:host=localhost;dbname=$DB_NAME;charset=utf8mb4";
}

// Dimiourgia syndesis PDO me ta 3 options mesa se try
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
} catch (PDOException $e) {
    // Katagrafi sfalmatos sto log kai epistrofi JSON me status 500
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Database connection failed']);
    exit; // Stamatame ton kodika gia na mi synexisei xoris vasi
}