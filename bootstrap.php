<?php
declare(strict_types=1);
define('APP_ROOT', __DIR__);
spl_autoload_register(static function (string $class): void {
    $prefix = 'CMUD\\';
    if (str_starts_with($class, $prefix)) {
        $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
    }
});
$envFile = APP_ROOT . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2); $key = trim($key); $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) $value = substr($value, 1, -1);
        if (getenv($key) === false) { putenv("$key=$value"); $_ENV[$key] = $value; }
    }
}
function envv(string $key, ?string $default = null): ?string { $v = getenv($key); return $v === false ? $default : $v; }
function log_app_error(Throwable $e): void {
    $path = APP_ROOT . '/' . (envv('LOG_PATH', 'storage/logs/bot.log') ?: 'storage/logs/bot.log');
    $frames = [];
    foreach (array_slice($e->getTrace(), 0, 12) as $index => $frame) {
        $location = ($frame['file'] ?? '[internal]') . ':' . ($frame['line'] ?? 0);
        $call = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
        $frames[] = '#' . $index . ' ' . $location . ' ' . $call;
    }
    $trace = implode(' | ', $frames);
    $line = '[' . date(DATE_ATOM) . '] ' . get_class($e) . ' at ' . $e->getFile() . ':' . $e->getLine() . ': ' . $e->getMessage() . ($trace !== '' ? ' | trace: ' . $trace : '') . PHP_EOL;
    @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
}
date_default_timezone_set(envv('APP_TIMEZONE', 'Asia/Dhaka') ?: 'Asia/Dhaka');
set_exception_handler(static function (Throwable $e): void {
    log_app_error($e);
    if (PHP_SAPI !== 'cli') { http_response_code(500); echo 'Internal Server Error'; }
    else fwrite(STDERR, 'Application error. See configured log.' . PHP_EOL);
});
@mkdir(APP_ROOT . '/storage/logs', 0750, true);
