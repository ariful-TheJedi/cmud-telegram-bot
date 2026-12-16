<?php
declare(strict_types=1);
namespace CMUD\Handlers;

use CMUD\Repositories\JoinRequestRepository as Repo;
use CMUD\Services\TelegramService as Telegram;
use CMUD\Validator;

final class AdminCommandHandler
{
    public function __construct(private Repo $repo, private Telegram $tg) {}

    public static function isAdmin(string $id): bool
    {
        $configured = array_filter(array_map('trim', explode(',', envv('TELEGRAM_ADMIN_IDS', '') ?? '')));
        return $id !== '' && in_array($id, $configured, true);
    }

    public function handle(array $message, string $command): void
    {
        $chat = (string) ($message['chat']['id'] ?? '');
        $user = (string) ($message['from']['id'] ?? '');
        if ($chat === '' || !self::isAdmin($user)) return;

        $parts = preg_split('/\s+/', trim($command)) ?: [];
        $cmd = strtolower(explode('@', $parts[0] ?? '')[0]);
        $page = max(1, min(100, (int) ($parts[1] ?? 1)));
        $offset = ($page - 1) * 8;

        if ($cmd === '/start' || $cmd === '/help') {
            $this->tg->sendMessage($chat, "CMUD admission administration.\n\n/pending [page] — review submitted applications\n/approved [page] — recent approvals\n/rejected [page] — recent rejections\n/stats — request totals\n/help — show this help");
            return;
        }
        if ($cmd === '/stats') {
            $counts = $this->repo->counts();
            $this->tg->sendMessage($chat, "Request statistics\nTotal requests: " . array_sum($counts) . "\nIncomplete applications: {$counts['collecting']}\nPending approval: {$counts['pending']}\nApproved: {$counts['approved']}\nRejected: {$counts['rejected']}\nExpired: {$counts['expired']}");
            return;
        }

        $statuses = ['/pending' => 'pending', '/approved' => 'approved', '/rejected' => 'rejected'];
        if (!isset($statuses[$cmd])) return;
        $rows = $this->repo->list($statuses[$cmd], 8, $offset);
        if (!$rows) {
            $this->tg->sendMessage($chat, 'No applications on this page.');
            return;
        }

        foreach ($rows as $row) {
            $missing = '[MISSING — check saved application]';
            $name = Validator::e($row['student_name'] ?? null) ?: $missing;
            $studentId = Validator::e($row['student_id'] ?? null) ?: $missing;
            $phone = Validator::e($row['phone_number'] ?? null) ?: $missing;
            $text = "<b>Application #{$row['id']}</b>\n{$name}\nStudent ID: {$studentId}\nMobile: {$phone}\nStatus: " . Validator::e((string) $row['status']);
            $keyboard = null;
            if ($row['status'] === 'pending') {
                $keyboard = ['inline_keyboard' => [[
                    ['text' => '✅ Approve', 'callback_data' => 'approve:' . $row['id']],
                    ['text' => '❌ Reject', 'callback_data' => 'reject:' . $row['id']],
                ]]];
            }
            $this->tg->sendMessage($chat, $text, $keyboard);
        }
        if (count($rows) === 8) $this->tg->sendMessage($chat, 'Next page: ' . $cmd . ' ' . ($page + 1));
    }
}
