<?php
declare(strict_types=1);
namespace CMUD\Services;

use RuntimeException;

final class TelegramApiException extends RuntimeException
{
    public function __construct(
        string $method,
        public readonly int $httpStatus,
        public readonly string $description,
        public readonly ?int $errorCode = null,
        public readonly ?int $retryAfterSeconds = null
    ) {
        parent::__construct('Telegram ' . $method . ' failed (HTTP ' . $httpStatus . '): ' . $description);
    }

    public function isPermanentMessageDeliveryFailure(): bool
    {
        if ($this->httpStatus !== 403 && $this->httpStatus !== 400) return false;
        $reason = strtolower($this->description);
        foreach (["bot can't initiate conversation", 'bot cannot initiate conversation', 'bot was blocked by the user', 'user is deactivated', 'chat not found'] as $permanentReason) {
            if (str_contains($reason, $permanentReason)) return true;
        }
        return false;
    }

    public function isRetryable(): bool
    {
        return $this->httpStatus === 0 || $this->httpStatus === 429 || $this->httpStatus >= 500;
    }

    public function isExpiredCallbackQueryFailure(): bool
    {
        if ($this->httpStatus !== 400) return false;
        $reason = strtolower($this->description);
        return str_contains($reason, 'query is too old') || str_contains($reason, 'query id is invalid');
    }
}
