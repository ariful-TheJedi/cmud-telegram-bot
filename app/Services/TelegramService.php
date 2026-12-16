<?php

declare(strict_types=1);

namespace CMUD\Services;

use RuntimeException;

class TelegramService
{
    private string $token;
    /** @var null|callable(string,string,array):array{body:string|false,error:string,status:int} */
    private $transport;

    public function __construct(?string $token = null, ?callable $transport = null)
    {
        $this->transport = $transport;
        $this->token = $token ?? (envv('TELEGRAM_BOT_TOKEN', '') ?: '');

        if ($this->token === '') {
            throw new RuntimeException(
                'TELEGRAM_BOT_TOKEN is not configured'
            );
        }
    }

    /**
     * @return array<string, mixed>|bool
     */
    public function call(string $method, array $params = []): array|bool
    {
        if ($this->transport !== null) {
            $response = ($this->transport)($method, 'https://api.telegram.org/bot' . $this->token . '/' . $method, $params);
            return $this->decodeResponse($method, $response['body'], $response['error'], $response['status']);
        }
        $ch = curl_init(
            'https://api.telegram.org/bot' . $this->token . '/' . $method
        );

        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(
                $params,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($body === false || $err !== '') {
            throw new TelegramApiException(
                $method,
                0,
                'Connection failed: ' . str_replace($this->token, '[redacted]', $err !== '' ? $err : 'empty response')
            );
        }

        return $this->decodeResponse($method, $body, '', $status);
    }

    private function decodeResponse(string $method, string|false $body, string $err, int $status): array|bool
    {
        if ($body === false || $err !== '') throw new TelegramApiException($method, 0, 'Connection failed: ' . str_replace($this->token, '[redacted]', $err ?: 'empty response'));
        $data = json_decode($body, true);

        if (
            $status < 200 ||
            $status >= 300 ||
            !is_array($data) ||
            ($data['ok'] ?? false) !== true
        ) {
            $desc = is_array($data)
                ? ($data['description'] ?? 'Telegram API error')
                : 'Invalid Telegram response';
            $desc = str_replace($this->token, '[redacted]', (string)$desc);

            throw new TelegramApiException(
                $method,
                $status,
                (string) $desc,
                is_array($data) && isset($data['error_code']) ? (int) $data['error_code'] : null,
                is_array($data) && isset($data['parameters']['retry_after']) ? max(0, (int)$data['parameters']['retry_after']) : null
            );
        }

        if (!array_key_exists('result', $data)) {
            throw new RuntimeException(
                'Telegram ' . $method . ' response has no result'
            );
        }

        $result = $data['result'];

        if (!is_array($result) && !is_bool($result)) {
            throw new RuntimeException(
                'Unexpected Telegram response type for ' . $method
            );
        }

        return $result;
    }

    public function getMe(): array
    {
        return $this->arrayResult('getMe');
    }

    public function getChat(string $id): array
    {
        return $this->arrayResult('getChat', [
            'chat_id' => $id,
        ]);
    }

    public function getChatMember(string $chat, string $user): array
    {
        return $this->arrayResult('getChatMember', [
            'chat_id' => $chat,
            'user_id' => $user,
        ]);
    }

    public function createJoinRequestInviteLink(string $chat): string
    {
        $result = $this->arrayResult('createChatInviteLink', [
            'chat_id' => $chat,
            'creates_join_request' => true,
        ]);
        $url = $result['invite_link'] ?? null;
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Telegram returned an invalid invitation link');
        }
        return $url;
    }

    public function sendMessage(
        string $chat,
        string $text,
        ?array $markup = null
    ): array {
        $params = [
            'chat_id' => $chat,
            'text' => $text,
            'parse_mode' => 'HTML',
        ];

        if ($markup) {
            $params['reply_markup'] = $markup;
        }

        return $this->arrayResult('sendMessage', $params);
    }

    public function editMessageText(
        string $chat,
        int $id,
        string $text,
        ?array $markup = null
    ): array|bool {
        $params = [
            'chat_id' => $chat,
            'message_id' => $id,
            'text' => $text,
            'parse_mode' => 'HTML',
        ];
        if ($markup !== null) $params['reply_markup'] = $markup;
        return $this->call('editMessageText', $params);
    }

    public function editMessageReplyMarkup(
        string $chat,
        int $id,
        array $markup = []
    ): array|bool {
        return $this->call('editMessageReplyMarkup', [
            'chat_id' => $chat,
            'message_id' => $id,
            'reply_markup' => $markup ?: [
                'inline_keyboard' => [],
            ],
        ]);
    }

    public function answerCallbackQuery(
        string $id,
        string $text = ''
    ): bool {
        return $this->call('answerCallbackQuery', [
            'callback_query_id' => $id,
            'text' => $text,
        ]);
    }

    public function approveChatJoinRequest(
        string $chat,
        string $user
    ): bool {
        return $this->call('approveChatJoinRequest', [
            'chat_id' => $chat,
            'user_id' => $user,
        ]);
    }

    public function declineChatJoinRequest(
        string $chat,
        string $user
    ): bool {
        return $this->call('declineChatJoinRequest', [
            'chat_id' => $chat,
            'user_id' => $user,
        ]);
    }

    public function setWebhook(
        string $url,
        string $secret
    ): bool {
        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => [
                'message',
                'callback_query',
                'chat_join_request',
            ],
            'drop_pending_updates' => false,
        ]);
    }

    public function getWebhookInfo(): array
    {
        return $this->arrayResult('getWebhookInfo');
    }

    public function deleteWebhook(): bool
    {
        return $this->call('deleteWebhook', [
            'drop_pending_updates' => false,
        ]);
    }

    public function setMyCommands(array $commands): bool
    {
        return $this->call('setMyCommands', [
            'commands' => $commands,
        ]);
    }

    private function arrayResult(string $method, array $params = []): array
    {
        $result = $this->call($method, $params);
        if (!is_array($result)) {
            throw new RuntimeException('Telegram ' . $method . ' returned an unexpected result type');
        }
        return $result;
    }
}
