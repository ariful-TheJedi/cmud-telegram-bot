<?php
declare(strict_types=1);
namespace CMUD;

final class WebhookProcessor
{
    public function __construct(private Bot $bot) {}

    public function process(array $update): void
    {
        $repo = $this->bot->repository();
        $id = (string) $update['update_id'];
        if (!$repo->updateSeen($id)) return;

        try {
            $this->bot->handle($update);
            $repo->finishSeen($id);
        } catch (\Throwable $e) {
            $repo->forgetSeen($id);
            throw $e;
        }
    }
}
