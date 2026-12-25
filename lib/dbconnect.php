<?php
// Opens the PDO connection to the database.
// Any file that needs the database just includes this one and uses $pdo.

// Credentials live in a separate file that stays out of Git.
// __DIR__ keeps the path correct no matter which file does the include.
require_once __DIR__ . '/db_upass.php';

// Pick the connection type based on where the code runs.
// sto users i mysql einai me socket, topika sto xampp me localhost
if (gethostname() === 'users.iee.ihu.gr') {
    // On the users server MySQL is reached through a socket file.
    $socket = '/home/student/kasochon/mysql/run/mysql.sock';
    $dsn = "mysql:unix_socket=$socket;dbname=$DB_NAME;charset=utf8mb4";
} else {
    // Locally (XAMPP) MySQL is reached over TCP.
    $host = 'localhost';
    $dsn = "mysql:host=$host;dbname=$DB_NAME;charset=utf8mb4";
}

$options = [
    // Throw an exception on any SQL error instead of failing silently.
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    // Rows come back keyed by column name, ready for json_encode.
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    // Use real prepared statements on the MySQL side.
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
    // xwris gap locks, alliws 2 joins tin idia stigmi kanoun deadlock (ta paixnidia ta kleidwnoume idi me FOR UPDATE)
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    // oles oi wres se UTC, gia na min xalaei to timeout otan allazei i wra (DST)
    $pdo->exec("SET time_zone = '+00:00'");
} catch (PDOException $e) {
    // Don't show the real error, it can reveal details about the server.
    // to pragmatiko lathos paei sto error log, gia na vroume ti ftaiei (p.x. lathos socket sto users)
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}
