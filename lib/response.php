<?php
// Stelnoume JSON apantisi me status code
function send_json($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Voithitiki gia lathi
function send_error(string $message, int $status = 400): void {
    send_json(['error' => $message], $status);
}

// Katagrafi aprosmenou sfalmatos sto log kai JSON 500
function server_error(Throwable $e): void {
    error_log((string) $e);
    send_error('Server error', 500);
}

// Diavazei to JSON body tou request
function read_json_body(): array {
    $raw = trim((string) file_get_contents('php://input'));
    if ($raw === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        send_error('Invalid JSON body', 400);
    }

    return $data;
}