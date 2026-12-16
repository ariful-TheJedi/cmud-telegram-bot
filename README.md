# CMUD Telegram Admission Bot

Standalone PHP 8.1+ webhook application for managing admission requests across multiple private Telegram channels. It uses one bot, one webhook, SQLite, and a protected web administration panel. Students submit their name and Student ID, with phone collection configurable as disabled, optional, or required. Telegram administrators make the final join decision.

## Before hosting

- PHP 8.1+ with `curl`, `pdo_sqlite`, `mbstring`, `openssl`, and `json`.
- HTTPS for the public webhook and a writable private `storage/` directory.
- A bot token from BotFather. Add the bot to each channel as an administrator with invite users permission.

## Local setup

1. Copy `.env.example` to `.env`. Set the bot token, webhook URL and secret, global administrator Telegram IDs, admin username, and password hash. Generate a password hash with `php -r "echo password_hash('your-long-password', PASSWORD_DEFAULT), PHP_EOL;"`; generate the webhook secret with `php scripts/setup.php secret`.
2. Initialize SQLite explicitly: `php scripts/database.php init`. Initialization is safe to repeat and applies versioned migrations.
3. Run the app locally with `php -S 127.0.0.1:8080 -t public` and expose it through an HTTPS tunnel for Telegram. Open `/admin.php`, sign in, and add each channel using its numeric Telegram channel ID. Save the channel as inactive first if Telegram is unavailable. Activation checks the bot identity, channel type, membership and invite permission.
4. Configure the complete invitation URL and phone mode. Add channel-specific administrator Telegram IDs if needed. Save to activate. Keep the bot token and all private files outside the web document root.
5. Run `php scripts/setup.php check`, then `php scripts/setup.php install`. Check webhook status with `php scripts/setup.php status`.
6. Use a separate Telegram account to request to join the test channel and complete the student form. Verify the notification and decision buttons in Telegram.

## Hosting

Keep the repository, `.env`, SQLite database, logs and backups outside `public_html`. Configure the domain document root to the project's `public/` directory. If that is not supported, expose only the PHP entry points and point their bootstrap include to the private application path. Deny directory listing and direct access to all non-public files. Use HTTPS and grant only the PHP worker access to `storage/`.

Configure a daily cPanel cron job for cleanup:

```text
php /absolute/private/path/cmud-telegram-bot/scripts/cleanup.php
```

To remove a webhook deliberately, run `php scripts/setup.php remove`; pending updates are retained. The application does not install or remove webhooks automatically.

## Admin and channel configuration

The web admin username and password hash are configured by `ADMIN_USERNAME` and `ADMIN_PASSWORD_HASH`. Telegram global admins are in `TELEGRAM_ADMIN_IDS`; channel admins are configured on each channel. Admin commands are `/pending`, `/approved`, `/rejected`, `/stats`, and `/help`. Web decisions are not provided; review and decide in Telegram.

Channel JSON includes a schema version, display name, description, invitation URL, administrator IDs, phone mode, and supported custom messages. Supported message placeholders are `{channel_name}`, `{student_name}`, `{student_id}`, and `{phone_number}`. Dynamic values are HTML-escaped. Each request snapshots its channel configuration when created, so later edits do not change an in-progress application.

The invite-link generation action creates a separate join-request link without expiry or member limit. Creating a replacement does not revoke an earlier link. Channel archive only removes the local configuration from active routing; it never changes Telegram membership or deletes the Telegram channel.

## Database and migrations

The application defines five tables: `channels`, `join_requests`, `processed_updates`, `admin_notifications`, and `schema_migrations`. Run `php scripts/database.php init` after deploying new code. Future schema changes must be added as forward-only, versioned migrations and reflected in `database/schema.sql`.

Reset is destructive and requires the full resolved database path as confirmation:

```text
php scripts/database.php reset "RESET:/absolute/path/to/storage/database.sqlite"
```

Never run reset against hosted data without first making a backup and confirming the target. Restore using your host's SQLite-safe backup procedure with the application stopped or after checkpointing WAL.

## Telegram behavior and limits

Join requests are routed by Telegram chat ID. Applicant identity and approval use `chat_join_request.from.id`; the initial private message uses `user_chat_id`, which Telegram permits for five minutes while the request is pending. Applicants can use `/start` to resume when they have opened the bot. Required phone collection has no skip path; optional phone collection stores `NULL` when skipped. No OTP or identity ownership checks are performed.

Transport timeouts and Telegram 5xx responses during an approve/reject call are uncertain: the application holds the decision in `processing` for administrator review rather than repeating a potentially completed remote action. Check the Telegram channel's pending requests and reconcile before taking further action. Notification delivery failures do not reverse a confirmed decision.

## Testing

Run `php tests/run.php` for isolated SQLite and mocked Telegram checks. Run `Get-ChildItem -Recurse -File -Filter *.php | Where-Object { $_.FullName -notmatch '\\storage\\' } | ForEach-Object { php -l $_.FullName }` in PowerShell for syntax validation. See [TESTING.md](TESTING.md). These are local mocked checks, not a live Telegram integration test.
