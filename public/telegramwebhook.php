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
    $db = CMUD\Database::connect();
    CMUD\Migrator::assertCurrent($db);
    $bot = new CMUD\Bot(null, $db);
    (new CMUD\WebhookProcessor($bot))->process($update);
    if (isset($update['chat_join_request'])) {
        $request = $update['chat_join_request'];
        app_log('component=webhook update_id=' . (string)$update['update_id'] . ' type=chat_join_request channel_id=' . (string)($request['chat']['id'] ?? 'unknown') . ' completed=1');
    }
    http_response_code(200);
    echo 'OK';
} catch (Throwable $e) {
    $type = isset($update['chat_join_request']) ? 'chat_join_request' : (isset($update['callback_query']) ? 'callback_query' : (isset($update['message']) ? 'message' : 'other'));
    $context = ['component'=>'webhook', 'update_id'=>(string)$update['update_id'], 'update_type'=>$type];
    if ($type === 'chat_join_request') $context['channel_id'] = (string)($update['chat_join_request']['chat']['id'] ?? 'unknown');
    log_app_error($e, $context);
    error_log('[telegram-webhook] update_id=' . (string)$update['update_id'] . ' type=' . $type . ' ' . get_class($e) . ': ' . $e->getMessage());
    $status = 500;
    $retryAfter = 0;
    if ($e instanceof CMUD\DatabaseSchemaException || $e instanceof CMUD\DatabaseUnavailableException || $e instanceof CMUD\WebhookProcessingBusyException || $e instanceof PDOException) {
        $status = 503;
        $retryAfter = $e instanceof CMUD\WebhookProcessingBusyException ? $e->retryAfterSeconds : 60;
    } elseif ($e instanceof CMUD\Services\TelegramApiException && $e->isRetryable()) {
        $status = 503;
        $retryAfter = max(1, min(60, $e->retryAfterSeconds ?? 10));
    }
    if ($retryAfter > 0) header('Retry-After: ' . $retryAfter);
    http_response_code($status);
    echo 'Internal Server Error';
}
