# Testing and launch check

## Local automated checks

Run from the repository root:

```sh
php tests/run.php
```

The runner creates a temporary SQLite database and supplies a fake Telegram transport. It does not read the configured database, call Telegram, install a webhook, or reset hosted data. It covers schema initialization, persistence, validation, Telegram response handling, phone modes, application isolation, administrator checks and webhook deduplication.

Validate PHP syntax on Windows PowerShell:

```powershell
Get-ChildItem -Recurse -File -Filter *.php | Where-Object { $_.FullName -notmatch '\\storage\\' } | ForEach-Object { php -l $_.FullName }
```

## Before accepting real applicants

1. Back up the configured SQLite file.
2. Run `php scripts/database.php init` and `php scripts/setup.php check` from the deployed private project directory.
3. Confirm every intended channel is active in the admin panel and the bot has `can_invite_users` permission.
4. Run `php scripts/setup.php status`; confirm the webhook URL and allowed updates are correct.
5. Use a dedicated test channel and separate applicant account. Test join request, all configured fields, optional skip, admin notification, approval, rejection and student notification.
6. Inspect admin diagnostics and private logs after the test. Do not use live smoke testing as a substitute for automated checks.

Never run `php scripts/database.php reset` in a hosted environment unless the database target and backup have been reviewed and the reset is explicitly intended.
