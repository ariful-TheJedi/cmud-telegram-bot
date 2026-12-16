<?php
declare(strict_types=1);
namespace CMUD;

final class WebhookProcessingBusyException extends \RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('A worker currently holds the lease for this Telegram update.');
    }
}
