<?php
declare(strict_types=1);
namespace CMUD\Handlers;

use CMUD\Repositories\JoinRequestRepository as Repo;
use CMUD\Services\TelegramApiException;
use CMUD\Services\TelegramService as Telegram;
use CMUD\StudentKeyboard;
use CMUD\Validator;
use CMUD\Services\TelegramAdminAuthorization;
use CMUD\ChannelConfig;

final class CallbackHandler
{
    public function __construct(private Repo $repo, private Telegram $tg) {}

    public function handle(array $query): void
    {
        $callbackId = (string) ($query['id'] ?? '');
        $data = (string) ($query['data'] ?? '');
        $userId = (string) ($query['from']['id'] ?? '');
        $chatId = (string) ($query['message']['chat']['id'] ?? '');
        $messageId = (int) ($query['message']['message_id'] ?? 0);

        if ($callbackId === '') {
            error_log('Callback update has no callback query ID; ignored.');
            return;
        }

        if (str_starts_with($data, 'student:')) {
            // Telegram's temporary join-request user_chat_id need not match from.id.
            // A private message plus callback sender ID and repository ownership is authoritative.
            if (($query['message']['chat']['type'] ?? '') !== 'private') {
                $this->answerCallback($callbackId, 'Please use these options in a private chat with the bot.');
                return;
            }
            $action = substr($data, 8);
            if (!in_array($action, ['start_application', 'status', 'help', 'skip_phone'], true) && !preg_match('/^select:\\d+$/',$action)) {
                $this->answerCallback($callbackId, 'Invalid action.');
                return;
            }
            (new MessageHandler($this->repo, $this->tg))->studentAction($chatId, $userId, $action);
            $this->answerCallback($callbackId);
            return;
        }

        if (!preg_match('/^(approve|reject|submit|edit):(\d+)$/', $data, $matches)) {
            $this->answerCallback($callbackId, 'Invalid action.');
            return;
        }
        if (($query['message']['chat']['type'] ?? '') !== 'private') {
            $this->answerCallback($callbackId, 'Please use these actions in a private chat with the bot.');
            return;
        }

        $action = $matches[1];
        $requestId = (int) $matches[2];
        $request = $this->repo->byId($requestId);
        if (!$request) {
            $this->answerCallback($callbackId, 'Application not found.');
            return;
        }

        if ($action === 'approve' || $action === 'reject') {
            $this->decide($callbackId, $action, $userId, $chatId, $messageId, $request);
            return;
        }

        if ($userId !== (string) $request['telegram_user_id'] || ($query['message']['chat']['type'] ?? '') !== 'private') {
            $this->answerCallback($callbackId, 'This action is not for your account.');
            return;
        }

        if ($action === 'edit') {
            if ($request['status'] !== 'collecting') {
                $this->answerCallback($callbackId, 'This application can no longer be edited.');
                return;
            }
            $this->repo->update($requestId, ['conversation_step' => 'name']);
            $this->editMessage($chatId, $messageId, 'Please update your full name.');
            $this->answerCallback($callbackId);
            return;
        }

        $this->submit($callbackId, $userId, $chatId, $messageId, $request);
    }

    private function submit(string $callbackId, string $userId, string $chatId, int $messageId, array $request): void
    {
        $requestId = (int) $request['id'];
        if ($userId !== (string) $request['telegram_user_id']) {
            $this->answerCallback($callbackId, 'This action is not for your account.');
            return;
        }

        if ($request['status'] === 'pending') {
            // Retry the confirmation/unsent notifications after a prior partial failure.
            $this->answerCallback($callbackId, 'Your application has been submitted.');
            $request = $this->repo->byId($requestId) ?? $request;
            $this->showSubmissionConfirmation($chatId, $messageId, $request);
            $this->notifyAdmins($request);
            return;
        }

        $requestConfig = ChannelConfig::decode((string)$request['config_json']);
        if ($request['status'] !== 'collecting' || $request['conversation_step'] !== 'confirm'
            || !Validator::name((string) ($request['student_name'] ?? ''))
            || !Validator::studentId((string) ($request['student_id'] ?? ''))
            || ($requestConfig['phone_mode'] === 'required' && Validator::phone((string)($request['phone_number'] ?? '')) === null)
            || (($request['phone_number'] ?? null) !== null && Validator::phone((string)$request['phone_number']) === null)) {
            $this->answerCallback($callbackId, 'Please complete all application details before submitting.');
            return;
        }

        if (!$this->repo->submitIfComplete($requestId, $userId)) {
            $this->answerCallback($callbackId, 'This application was already submitted or is incomplete.');
            return;
        }

        // Commit and confirm the student's submission before attempting admin delivery.
        $this->answerCallback($callbackId, 'Submitting your application…');
        $request = $this->repo->byId($requestId) ?? $request;
        $this->showSubmissionConfirmation($chatId, $messageId, $request);
        $this->notifyAdmins($request);
    }

    private function showSubmissionConfirmation(string $chatId, int $messageId, array $request): void
    {
        $text = $this->renderMessage($request, 'submitted');
        $this->editMessage($chatId, $messageId, $text, StudentKeyboard::checkStatus());
    }

    private function notifyAdmins(array $request): void
    {
        $requestId = (int) $request['id'];
        $adminIds = TelegramAdminAuthorization::idsForConfig((string)$request['config_json']);
        $retryableFailure = null;
        $submissionTime = !empty($request['submitted_at'])
            ? date('Y-m-d H:i:s T', strtotime((string) $request['submitted_at']))
            : date('Y-m-d H:i:s T');
        $text = "📨 <b>NEW STUDENT APPLICATION</b>\n\n" .
            "Application ID: #{$requestId}\n" .
            "Full Name: " . $this->requiredField($request['student_name'] ?? null) . "\n" .
            "Student ID: " . $this->requiredField($request['student_id'] ?? null) . "\n" .
            "Mobile Number: " . $this->requiredField($request['phone_number'] ?? null) . "\n" .
            "Channel: " . Validator::e((string) ($request['channel_name'] ?? 'CMUD Private Channel')) . "\n" .
            "Submitted: " . Validator::e($submissionTime);
        $keyboard = ['inline_keyboard' => [[
            ['text' => '✅ Approve', 'callback_data' => 'approve:' . $requestId],
            ['text' => '❌ Reject', 'callback_data' => 'reject:' . $requestId],
        ]]];

        foreach ($adminIds as $adminId) {
            if ($this->repo->adminNotified($requestId, $adminId)) continue;
            try {
                $message = $this->tg->sendMessage($adminId, $text, $keyboard);
                $this->repo->markAdminNotified($requestId, $adminId, (int) ($message['message_id'] ?? 0));
            } catch (TelegramApiException $e) {
                $this->repo->recordAdminNotificationFailure($requestId, $adminId, $e->httpStatus, $e->description);
                if ($e->isRetryable()) {
                    $retryableFailure ??= $e;
                    continue;
                }
                error_log('Application #' . $requestId . ' admin notification failed with HTTP ' . $e->httpStatus . ': ' . $e->description);
            }
        }

        if ($retryableFailure) throw $retryableFailure;
    }

    private function decide(string $callbackId, string $action, string $userId, string $chatId, int $messageId, array $request): void
    {
        if (!TelegramAdminAuthorization::allowed($userId,(string)($request['channel_config_json'] ?? $request['config_json'])) || $chatId !== $userId) {
            $this->answerCallback($callbackId, 'Not authorized.');
            return;
        }
        if ($request['status'] !== 'pending') {
            $this->answerCallback($callbackId, 'This application has already been processed.');
            return;
        }
        if (!$this->repo->claimDecision((int) $request['id'],$userId)) {
            $this->answerCallback($callbackId, 'Another administrator is processing this application.');
            return;
        }

        try {
            $channelId = (string) $request['telegram_chat_id'];
            $applicantId = (string) $request['telegram_user_id'];
            $confirmed = $action === 'approve'
                ? $this->tg->approveChatJoinRequest($channelId, $applicantId)
                : $this->tg->declineChatJoinRequest($channelId, $applicantId);
            if ($confirmed !== true) throw new \RuntimeException('Telegram did not confirm the requested decision.');
        } catch (\Throwable $e) {
            $uncertain = $e instanceof TelegramApiException && ($e->httpStatus === 0 || $e->httpStatus >= 500);
            if (!$uncertain) $this->repo->releaseDecision((int) $request['id']);
            if ($uncertain) throw $e;
            if ($e instanceof TelegramApiException) {
                error_log('Application #' . $request['id'] . ' Telegram decision failed with HTTP ' . $e->httpStatus . ': ' . $e->description);
            }
            $retry = $e instanceof TelegramApiException && $e->httpStatus === 429;
            $message = $retry ? 'Telegram rate limited this action. Retry in '.max(1,$e->retryAfterSeconds??1).' seconds.' : 'Telegram could not complete this decision. The application remains pending.';
            $this->answerCallback($callbackId, $message);
            return;
        }

        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        if (!$this->repo->finalizeDecision((int) $request['id'], $newStatus, $userId)) {
            throw new \RuntimeException('Telegram confirmed a decision but the pending application could not be finalized.');
        }

        $label = $newStatus === 'approved' ? 'APPROVED' : 'REJECTED';
        $adminText = "<b>Application #{$request['id']} — {$label}</b>\n" .
            Validator::e((string) ($request['student_name'] ?? '')) . "\nStudent ID: " .
            Validator::e((string) ($request['student_id'] ?? '')) . "\nMobile: " .
            Validator::e((string) ($request['phone_number'] ?? ''));
        $this->editMessage($chatId, $messageId, $adminText);
        $this->answerCallback($callbackId, 'Decision recorded.');

        $notice = $this->renderMessage($request, $newStatus);
        try {
            $this->tg->sendMessage(
                (string) ($request['telegram_private_chat_id'] ?: $request['telegram_user_id']),
                $notice,
                $newStatus === 'approved' ? StudentKeyboard::approved(\CMUD\ChannelConfig::decode((string)$request['config_json'])['invitation_link']) : null
            );
        } catch (TelegramApiException $e) {
            if (!$e->isPermanentMessageDeliveryFailure()) throw $e;
            error_log('Permanent applicant decision notification failure for application #' . $request['id'] . ': HTTP ' . $e->httpStatus . ' ' . $e->description);
        }
    }

    private function renderMessage(array $request, string $key): string
    {
        $config=ChannelConfig::decode((string)$request['config_json']);
        $values=['channel_name'=>(string)($request['channel_name']??''),'student_name'=>(string)($request['student_name']??''),'student_id'=>(string)($request['student_id']??''),'phone_number'=>(string)($request['phone_number']??'Not provided')];
        $text=(string)$config['messages'][$key];
        foreach($values as $name=>$value)$text=str_replace('{'.$name.'}',Validator::e($value),$text);
        return $text;
    }

    private function answerCallback(string $id, string $text = ''): void
    {
        try {
            $this->tg->answerCallbackQuery($id, $text);
        } catch (TelegramApiException $e) {
            if (!$e->isExpiredCallbackQueryFailure()) throw $e;
            error_log('Expired Telegram callback query acknowledged without callback response.');
        }
    }

    private function editMessage(string $chat, int $id, string $text, ?array $markup = null): void
    {
        try {
            $this->tg->editMessageText($chat, $id, $text, $markup);
        } catch (TelegramApiException $e) {
            if ($e->httpStatus !== 400 || !str_contains(strtolower($e->description), 'message is not modified')) throw $e;
            error_log('Telegram edit was already applied; duplicate edit acknowledged.');
        }
    }

    private function requiredField(?string $value): string
    {
        $escaped = Validator::e($value);
        return $escaped !== '' ? $escaped : '[MISSING — check saved application]';
    }
}
