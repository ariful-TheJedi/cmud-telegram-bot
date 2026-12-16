# Deployment guide

This guide targets PHP 8.2, SQLite, aaPanel/Nginx, and the subdirectory URL `https://dev.cmudusg.com/cmud-telegram-bot/`. Keep `.env`, SQLite files, logs, backups, and CLI scripts outside the web-accessible surface. Only `public/` is served.

## Required PHP environment

Enable PHP 8.1+ (8.2 recommended) with `curl`, `pdo_sqlite`, and `mbstring`. PHP-FPM and CLI must use compatible PHP versions. Confirm the PHP-FPM socket configured in Nginx matches aaPanel's PHP version.

## First installation

1. Clone the repository into `/www/wwwroot/dev.cmudusg.com/cmud-telegram-bot` and keep the domain document root at `/www/wwwroot/dev.cmudusg.com`.
2. Create `.env` from `.env.example`. Set the real bot token, webhook URL, a secret from `php scripts/setup.php secret`, global administrator IDs, and a password hash. Never commit `.env`.
3. Set `DB_PATH=storage/admissions.sqlite` (or another private, ignored path) and `LOG_PATH=storage/logs/bot.log`. Set `WEBHOOK_PROCESSING_LEASE_SECONDS=300` unless your PHP-FPM maximum request time requires a longer lease.
4. Create writable storage and initialize as the PHP-FPM user:

   ```sh
   mkdir -p storage/logs storage/backups
   chown -R www:www storage
   chmod 750 storage storage/logs storage/backups
   sudo -u www php scripts/database.php init
   sudo -u www php scripts/database.php status
   ```

5. Configure the Nginx locations below, then run `nginx -t` and reload Nginx.
6. Add the bot as a channel administrator with permission to invite users. Sign in to the web panel, register the numeric channel ID, configure at least one administrator, activate it, and generate a join-request link.
7. Check runtime configuration, then register the webhook and bot commands:

   ```sh
   sudo -u www php scripts/setup.php check
   sudo -u www php scripts/setup.php install
   sudo -u www php scripts/setup.php status
   ```

`install` is an explicit Telegram API write. It preserves pending updates. Do not call `getUpdates` while the webhook is installed.

## Nginx subdirectory configuration

Add these locations inside the existing `server {}` block. Keep the PHP locations ahead of the general PHP denial rule. Do not add `^~` to the app prefix location, because that would prevent the PHP regex locations from running.

```nginx
location = /cmud-telegram-bot {
    return 301 /cmud-telegram-bot/;
}

location = /cmud-telegram-bot/telegramwebhook.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /www/wwwroot/dev.cmudusg.com/cmud-telegram-bot/public/telegramwebhook.php;
    fastcgi_param HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN $http_x_telegram_bot_api_secret_token;
    fastcgi_pass unix:/tmp/php-cgi-82.sock;
}

location ~ ^/cmud-telegram-bot/(index|admin)\.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /www/wwwroot/dev.cmudusg.com/cmud-telegram-bot/public/$1.php;
    fastcgi_pass unix:/tmp/php-cgi-82.sock;
}

location ~ ^/cmud-telegram-bot/.*\.php$ {
    return 404;
}

location /cmud-telegram-bot/ {
    alias /www/wwwroot/dev.cmudusg.com/cmud-telegram-bot/public/;
    index index.php;
}
```

Keep the site's existing TLS configuration and avoid duplicating `listen ... http2` options. The webhook must be reachable over HTTPS and must receive the `X-Telegram-Bot-Api-Secret-Token` header. Verify a GET request to the webhook returns `405` with `Allow: POST`; that is expected.

## Safe update procedure

Before each update, take a consistent SQLite backup and inspect the current database path/status:

```sh
sudo -u www php scripts/database.php backup
sudo -u www php scripts/database.php status
```

Then update source and migrate explicitly:

```sh
git pull origin main
sudo -u www php scripts/database.php status
sudo -u www php scripts/database.php init
sudo -u www php scripts/database.php status
sudo -u www php scripts/setup.php check
```

`init` applies forward-only migrations transactionally. It does not erase channels, student applications, or pending Telegram updates. Do not use `reset` for deployment.

### Existing checkouts with tracked runtime files

Older repository revisions tracked `storage/database.sqlite` and `storage/logs/bot.log`. The stabilization revision ignores these runtime files and removes them from Git tracking. If `git status` shows either file modified, do not force a pull or discard the changes. Make a SQLite-consistent snapshot first using the old checkout's PHP/PDO SQLite runtime:

```sh
mkdir -p storage/backups
sudo -u www php -r 'require "bootstrap.php"; $source=CMUD\Database::path(); $target=APP_ROOT."/storage/backups/pre-update-".date("Ymd-His").".sqlite"; $db=new PDO("sqlite:".$source,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); $db->exec("PRAGMA busy_timeout=10000"); $db->exec("VACUUM INTO ".$db->quote($target)); echo $target, PHP_EOL;'
```

If the live database is `storage/database.sqlite`, copy the verified snapshot to an ignored live path (for example `storage/admissions-live.sqlite`), set `DB_PATH=storage/admissions-live.sqlite` in `.env`, and set its owner to `www`. Preserve the snapshot and old log under `storage/backups/`, then remove only the obsolete tracked working-tree copies so Git can apply their repository deletions. Do not proceed unless `php scripts/database.php status` points at the intended live database and reports the data/schema you expect.

## Permissions

The PHP-FPM user must be able to read application code and `.env`, and write the database directory, SQLite WAL/SHM sidecars, logs, backups, and login throttling state. Keep source and `.env` non-public. A typical aaPanel arrangement is source owned by the deployer and readable by group `www`, with `storage/` owned by `www:www` and mode `750`; `.env` can be `640` with group `www`. Do not expose the project root through Nginx.

## Webhook recovery and diagnostics

The database status command reports applied/pending migrations and active, expired, and completed webhook leases. An update left in `processing` is reclaimed on Telegram's retry after its lease expires. The migration backfills older processing rows from `started_at`; it does not delete them. The worker's fencing token prevents a former worker from completing or releasing a newer claim.

For no-reply cases, run:

```sh
sudo -u www php scripts/database.php status
sudo -u www php scripts/setup.php check
sudo -u www php scripts/setup.php status
tail -n 30 storage/logs/bot.log
```

`setup.php check` is read-only: it verifies required extensions, database compatibility/integrity, log access, active channel permissions, webhook URL, and allowed update types. A historical `last_error_message` alone does not prove a current failure. Never paste bot tokens, webhook secrets, invite links, or student data into support messages.

Telegram permits `chat_join_request.user_chat_id` for only five minutes while the request is pending, assuming no other administrator contacted the user. A delayed retry may therefore preserve the application but fail to send the initial private message. In that case, the applicant should open the bot and send `/start` to resume. See the [Telegram Bot API](https://core.telegram.org/bots/api#chatjoinrequest).

## Testing and live smoke test

Run automated checks against temporary SQLite databases only:

```sh
php tests/run.php
```

Run PHP syntax checks after deployment. For live testing, use a dedicated channel and a separate Telegram account; submit a new join request, complete the student flow, and verify admin decisions. Mocked tests are not proof of a live Telegram delivery.

## Rollback

Take another backup before rollback. Revert source with a reviewed Git revert; do not reset the SQLite database or drop the new lease columns. The schema change is additive. Keep the lease-aware webhook code in service when possible; rolling back to pre-lease code can reintroduce stale-update blocking. To restore a backup, stop or drain PHP-FPM first, preserve the current database separately, restore the snapshot to the configured `DB_PATH`, restore `www` ownership, and run `database.php status` before re-enabling traffic.
