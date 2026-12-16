<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1048576) { http_response_code(413); exit; }
if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) { http_response_code(415); exit; }
$secret = envv('TELEGRAM_WEBHOOK_SECRET', '') ?? '';
$provided = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($secret === '' || !hash_equals($secret, $provided)) {
    http_response_code(403);
    exit;
}
$raw = file_get_contents('php://input');
try { $update = json_decode($raw ?: '', true, 64, JSON_THROW_ON_ERROR); }
catch (JsonException) { http_response_code(400); exit; }
if (!is_array($update) || !isset($update['update_id']) || (!is_int($update['update_id']) && !(is_string($update['update_id']) && ctype_digit($update['update_id']))) || (int)$update['update_id'] < 0) {
    http_response_code(400);
    exit;
}
try {
    $bot = new CMUD\Bot();
    (new CMUD\WebhookProcessor($bot))->process($update);
    http_response_code(200);
    echo 'OK';
} catch (Throwable $e) {
    log_app_error($e);
    error_log('[telegram-webhook] ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Internal Server Error';
}
