<?php
declare(strict_types=1);
namespace CMUD\Handlers;

use CMUD\Repositories\JoinRequestRepository as Repo;
use CMUD\Services\TelegramService as Telegram;
use CMUD\Validator;
use CMUD\Services\TelegramAdminAuthorization;

final class AdminCommandHandler
{
    public function __construct(private Repo $repo, private Telegram $tg) {}

    public static function isAdmin(string $id, ?Repo $repo = null): bool
    {
        $configured = array_filter(array_map('trim', explode(',', envv('TELEGRAM_ADMIN_IDS', '') ?? '')));
        if ($id !== '' && in_array($id, $configured, true)) return true;
        if ($id !== '' && $repo) {
            $stmt=$repo->database()->query('SELECT config_json FROM channels WHERE deleted_at IS NULL');
            foreach($stmt as $row) if(TelegramAdminAuthorization::allowed($id,(string)$row['config_json'])) return true;
        }
        return false;
    }

    public function handle(array $message, string $command): void
    {
        $chat = (string) ($message['chat']['id'] ?? '');
        $user = (string) ($message['from']['id'] ?? '');
        if ($chat === '' || $chat !== $user || !self::isAdmin($user, $this->repo)) return;

        $parts = preg_split('/\s+/', trim($command)) ?: [];
        $cmd = strtolower(explode('@', $parts[0] ?? '')[0]);
        $page = max(1, min(100, (int) ($parts[1] ?? 1)));
        $offset = ($page - 1) * 8;

        if ($cmd === '/start' || $cmd === '/help') {
            $this->tg->sendMessage($chat, "CMUD admission administration.\n\n/pending [page] — review submitted applications\n/approved [page] — recent approvals\n/rejected [page] — recent rejections\n/stats — request totals\n/help — show this help");
            return;
        }
        if ($cmd === '/stats') {
            $counts = in_array($user, self::globalIds(), true) ? $this->repo->counts() : $this->repo->countsForAdmin($user);
            $this->tg->sendMessage($chat, "Request statistics\nTotal requests: " . array_sum($counts) . "\nIncomplete applications: {$counts['collecting']}\nPending approval: {$counts['pending']}\nApproved: {$counts['approved']}\nRejected: {$counts['rejected']}\nExpired: {$counts['expired']}");
            return;
        }

        $statuses = ['/pending' => 'pending', '/approved' => 'approved', '/rejected' => 'rejected'];
        if (!isset($statuses[$cmd])) return;
        $rows = $this->repo->listForAdmin($statuses[$cmd], $user, 8, $offset);
        if (!$rows) {
            $this->tg->sendMessage($chat, $cmd === '/pending' && $page === 1 ? 'There are no pending applications.' : 'No applications on this page.');
            return;
        }

        if ($cmd === '/pending') {
            $counts = $this->repo->pendingCountsForAdmin($user);
            $summary = 'Pending applications: ' . array_sum(array_column($counts, 'count'));
            foreach ($counts as $channelCount) {
                $line = "\n" . Validator::e($channelCount['name']) . ': ' . $channelCount['count'];
                if (mb_strlen($summary . $line, 'UTF-8') > 3500) {
                    $this->tg->sendMessage($chat, $summary);
                    $summary = 'Pending applications by channel (continued):';
                }
                $summary .= $line;
            }
            $this->tg->sendMessage($chat, $summary);
        }

        foreach ($rows as $row) {
            $missing = '[MISSING — check saved application]';
            $name = Validator::e($row['student_name'] ?? null) ?: $missing;
            $studentId = Validator::e($row['student_id'] ?? null) ?: $missing;
            $phone = Validator::e($row['phone_number'] ?? null);
            $submitted = !empty($row['submitted_at']) ? date('Y-m-d H:i', strtotime((string)$row['submitted_at'])) : 'Unknown';
            $text = "<b>Application #{$row['id']}</b>\nChannel: " . Validator::e((string)($row['channel_name'] ?? 'Admissions')) . "\nStudent: {$name}\nStudent ID: {$studentId}";
            if ($phone !== '') $text .= "\nPhone: {$phone}";
            $text .= "\nSubmitted: " . Validator::e($submitted) . "\nStatus: " . Validator::e((string)$row['status']);
            $keyboard = null;
            if ($row['status'] === 'pending') {
                $keyboard = ['inline_keyboard' => [[
                    ['text' => 'Approve', 'callback_data' => 'approve:' . $row['id']],
                    ['text' => 'Reject', 'callback_data' => 'reject:' . $row['id']],
                ]]];
            }
            $this->tg->sendMessage($chat, $text, $keyboard);
        }
        if (count($rows) === 8) $this->tg->sendMessage($chat, 'Next page: ' . $cmd . ' ' . ($page + 1));
    }

    private static function globalIds(): array { return TelegramAdminAuthorization::globalIds(); }
}
