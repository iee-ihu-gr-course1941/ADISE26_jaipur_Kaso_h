<?php
// Small helpers for JSON input and output.


// Vazei to hhtp status, to header Content-Type:application/json
// print ta dedomena me json_encode kai stamataei me exit.
function send_json($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// H function stelnei mnm lathous me ton kwdiko sfalmatos
function send_error($message, $code = 400) {
    send_json(['error' => $message], $code);
}

// Returns the JSON body of the request as an array (empty if there is none).
// Diavazei to body tou request apo to php://input kai to kanei array me json.decode(), 
// An to body den einai egkiro JSON, epistrefei keno pinaka anti gia null.
function read_input() {
    $body = file_get_contents('php://input');
    $data = json_decode($body, true);
    if (!is_array($data)) {
        return [];
    }
    return $data;
}
