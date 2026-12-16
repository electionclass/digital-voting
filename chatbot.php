<?php
declare(strict_types=1);

/*
 * Chatbot endpoint. The widget (assets/chatbot.js) sends a POST request here
 * and receives JSON. It never outputs HTML.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/chatbot_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function chatbot_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    chatbot_json(['error' => 'Method not allowed.'], 405);
}

// Same CSRF protection as the other forms of this website
$token = $_POST['csrf'] ?? '';
if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
    chatbot_json(['error' => 'Invalid request token. Please reload the page.'], 400);
}

$lang = ($_POST['lang'] ?? 'en') === 'id' ? 'id' : 'en';
$action = $_POST['action'] ?? 'ask';
$user = $_SESSION['user'] ?? null;

try {
    if ($action === 'init') {
        chatbot_json(chatbot_init($pdo, $user, $lang));
    }

    // Limit: 20 questions per minute per session
    $now = time();
    $hits = array_values(array_filter($_SESSION['chat_hits'] ?? [], fn($t) => $t > $now - 60));
    if (count($hits) >= 20) {
        chatbot_json(['error' => 'Too many messages. Please wait a moment.'], 429);
    }
    $hits[] = $now;
    $_SESSION['chat_hits'] = $hits;

    $message = $_POST['message'] ?? '';
    $topic = $_POST['topic'] ?? '';
    if (!is_string($message) || !is_string($topic) || ($topic !== '' && !preg_match('/^[a-z_]{1,40}$/', $topic))) {
        chatbot_json(['error' => 'Invalid request.'], 400);
    }
    $message = trim($message);
    if ($topic === '' && ($message === '' || mb_strlen($message, 'UTF-8') > CHATBOT_MAX_MESSAGE_LENGTH)) {
        chatbot_json(['error' => 'Invalid message.'], 400);
    }

    chatbot_json(chatbot_reply($pdo, $user, $lang, $message, $topic));
} catch (PDOException $e) {
    error_log('Chatbot database error: ' . $e->getMessage());
    chatbot_json(['error' => 'The assistant is not set up yet. Import database/optional/chatbot_setup.sql in phpMyAdmin.'], 500);
}
