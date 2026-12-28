<?php
// JSON endpoint for the chat widget: POST {"message": "..."} -> {"reply": "...", "list": [...]}
include 'config/db.php';
require 'php/chatbot.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['reply' => 'Please send a POST request.', 'list' => []]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$message = is_array($input) && is_string($input['message'] ?? null) ? $input['message'] : '';
$message = mb_substr(trim($message), 0, 300);      // limit the length of a question

echo json_encode(answerQuestion($conn, $message), JSON_UNESCAPED_UNICODE);
