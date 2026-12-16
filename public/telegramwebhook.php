<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
$secret = envv('TELEGRAM_WEBHOOK_SECRET', '') ?? '';
$provided = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($secret === '' || !hash_equals($secret, $provided)) {
    http_response_code(403);
    exit;
}
$update = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($update) || !isset($update['update_id'])) {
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
