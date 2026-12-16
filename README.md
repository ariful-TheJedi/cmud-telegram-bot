# CMUD Student Admission Telegram Bot

Standalone PHP 8.1+ webhook bot for collecting student details and letting configured administrators manually approve or decline channel join requests in Telegram.

## Requirements

- PHP 8.1 or later with `curl`, `pdo_sqlite`, `mbstring`, `openssl`, and `json` enabled.
- An HTTPS URL for Telegram's webhook. The bot must be a channel administrator with permission to invite users.
- Writable `storage/` directory.

## Configure locally

1. Copy `.env.example` to `.env` and set the bot token, channel ID, invite link, HTTPS webhook URL, and secret. Keep `.env` private.
2. Generate a secret using `php scripts/setup.php secret` and put the result in `TELEGRAM_WEBHOOK_SECRET`.
3. Run `php scripts/setup.php check` after the bot and channel settings are configured.
4. Point a secure HTTPS tunnel (for example, Cloudflare Tunnel or ngrok) to the local PHP web server. From the project root run `php -S 127.0.0.1:8080 -t public`; set `TELEGRAM_WEBHOOK_URL` to the tunnel URL ending in `/telegramwebhook.php`.
5. Run `php scripts/setup.php install`. Check it with `php scripts/setup.php status`.
6. Use a separate Telegram account to request to join the channel, finish the form, and verify the admin message and buttons.

`php scripts/setup.php remove` removes the webhook while retaining queued Telegram updates.

## cPanel deployment

1. Select PHP 8.1+ in cPanel and enable cURL, PDO SQLite, SQLite3, mbstring, OpenSSL and JSON.
2. Upload the project to a private directory outside `public_html`, such as `/home/ACCOUNT/cmud-telegram-bot`.
3. Copy `.env.example` to `.env`; fill in the configuration. Use the full channel ID (typically a negative numeric ID for a channel) and a bot token from BotFather. Never add the token to source control.
4. Keep the project root, `.env`, `storage/`, `database/`, `app/`, and `scripts/` outside the web document root. Make only `public/` web-accessible: configure the domain/subdomain document root to `/home/ACCOUNT/cmud-telegram-bot/public`. If cPanel cannot set a subdirectory document root, place only the public entry point in the web root and change its bootstrap include to the private absolute project path. Do not copy private project files into `public_html`.
5. Set directory permissions so the PHP account can write to `storage/` (typically 750 or 770, depending on host ownership). Avoid world-writable permissions. Configure Nginx to disable directory listing and deny direct access to files other than `telegramwebhook.php` in the public document root.
6. Set `TELEGRAM_WEBHOOK_URL` to `https://your-domain.example/telegramwebhook.php`. Generate a secret with `php scripts/setup.php secret`, then save it to `.env`.
7. From cPanel Terminal, run `php scripts/setup.php check`, then `php scripts/setup.php install`, and verify with `php scripts/setup.php status`. If no Terminal is available, run these scripts with the host's PHP CLI through support-provided access.
8. Create a cPanel Cron Job to run daily: `php /home/ACCOUNT/cmud-telegram-bot/scripts/cleanup.php`. Choose a quiet time. It marks old incomplete applications expired and prunes old update IDs; submitted records are retained.
9. Test with a separate Telegram account. The applicant must have started a private bot chat through the join request so the bot can continue messaging after Telegram's limited initial contact window.

## Webhook and data security

Only `public/` is the intended document root. Configure Nginx to disable directory listings and deny direct access to files other than `telegramwebhook.php`; `.htaccess` rules are not read by Nginx. The endpoint accepts POST only, checks Telegram's secret header using constant-time comparison, limits updates to the configured channel, and deduplicates update IDs. Student-provided fields are HTML-escaped and database access uses PDO prepared statements. Logs exclude student fields and the bot token. Restrict access to `.env`, database, and logs at the hosting layer too.

The bot contacts the applicant at `chat_join_request.user_chat_id`, and takes approval/decline actions with `chat_join_request.from.id` as required by Telegram. A failed applicant notification after a confirmed decision does not undo that decision. Requests initiated by a student who has not opened the bot may be impossible to message after Telegram's permitted initial window; `/start` provides a resume path.

## Commands

Student: `/start`, `/status`, `/edit`, `/help`. Applicants must request to join the configured channel before a record can be opened.

Administrator IDs listed in `TELEGRAM_ADMIN_IDS` (comma-separated): `/pending [page]`, `/approved [page]`, `/rejected [page]`, `/stats`, `/help`.

Phone numbers are normalized to `+8801XXXXXXXXX`. No student identity, ID ownership, or phone ownership is verified.

## Troubleshooting

- `401 Unauthorized`: check that `TELEGRAM_BOT_TOKEN` is the current BotFather token.
- `400 Bad Request: chat not found`: verify `TELEGRAM_CHANNEL_ID` and that the bot is in the channel.
- `403 Forbidden`: the bot was blocked, cannot initiate a private message, or lost channel administrator rights. Have the applicant open the bot and use `/start`; restore bot channel permissions.
- `429 Too Many Requests`: Telegram rate limited API calls; wait the indicated `retry_after` interval and retry the action. The bot leaves failed administrative decisions pending.
- Webhook status has a recent error: check HTTPS certificate validity, endpoint reachability, PHP logs, secret header configuration, and write access to `storage/`.
- SQLite `unable to open database`: confirm the parent directory exists and is writable by the PHP user.
- For live channel testing, do not use the administrator's account as the applicant; use a separate account.

## Tests

Run `php tests/run.php` for the standalone local validation and persistence checks. Run `Get-ChildItem -Recurse -File -Filter *.php | ForEach-Object { php -l $_.FullName }` (PowerShell) or `find . -name '*.php' -print0 | xargs -0 -n1 php -l` (Unix) for syntax checks. These tests do not contact Telegram or claim a live integration test.
