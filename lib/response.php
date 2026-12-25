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

// Sends 405 together with the methods that this URL accepts.
function method_not_allowed($allowed) {
    header('Allow: ' . $allowed);
    send_error('method not allowed', 405);
}

// Last safety net: an error we did not expect still comes back as JSON, without details.
// ta details pane sto error log tou apache kai oxi ston client
function server_error($e) {
    global $pdo;
    error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (isset($pdo) && $pdo->inTransaction()) {
        // an xathike i syndesi, to rollBack petaei ki auto lathos (i vasi kanei rollback monh tis)
        try {
            $pdo->rollBack();
        } catch (Exception $e2) {
        }
    }
    send_error('server error, please try again', 500);
}

// Returns the JSON body of the request as an array (empty if there is none).
// Diavazei to body tou request apo to php://input kai to kanei array me json.decode(),
// An to body den einai egkiro JSON object, stelnei lathos 400.
function read_input() {
    $body = file_get_contents('php://input');
    if (trim($body) === '') {
        return [];
    }
    $data = json_decode($body, true);
    // prepei na einai object {...}, oxi lista [...] i sketo keimeno
    if (!is_array($data) || ltrim($body)[0] != '{') {
        send_error('request body must be a JSON object', 400);
    }
    return $data;
}
