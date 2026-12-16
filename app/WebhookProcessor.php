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
        $leaseSeconds = max(30, min(3600, (int) (\envv('WEBHOOK_PROCESSING_LEASE_SECONDS', '300') ?? 300)));
        $claim = $repo->claimUpdate($id, $leaseSeconds);
        if ($claim['state'] === 'completed') return;
        if ($claim['state'] === 'active') {
            $until=$claim['lease_until']??(time()+5);
            throw new WebhookProcessingBusyException(max(1,min(60,$until-time())));
        }
        $token = $claim['token'];
        if (!is_string($token) || $token === '') {
            throw new \RuntimeException('Could not obtain a webhook processing lease.');
        }

        try {
            $this->bot->handle($update);
            if (!$repo->finishSeen($id, $token)) {
                throw new \RuntimeException('Webhook processing lease expired or was replaced before completion.');
            }
        } catch (\Throwable $e) {
            try{$repo->releaseUpdateClaim($id, $token);}
            catch(\Throwable $releaseError){\app_log('component=webhook lease_release_failed update_id=' . $id . ' reason=' . $releaseError->getMessage());}
            throw $e;
        }
    }
}
