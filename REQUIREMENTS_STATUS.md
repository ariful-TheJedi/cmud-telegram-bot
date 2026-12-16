# Requirements status

Updated 2026-12-16 after implementation and local checks. No production database, live Telegram channel, credentials, or webhook were used or modified.

## Implemented in this checkout

- One webhook dynamically routes join requests to active channels; no runtime dependency on a single `TELEGRAM_CHANNEL_ID`.
- Five application-defined SQLite tables, explicit initialization, migrations through schema version 2, request-level channel configuration snapshots, foreign keys, indexes, and a partial unique index for active user/channel applications.
- Channel JSON validation for required data, phone modes, administrator IDs, HTTPS invite URLs, supported message fields and safe placeholders.
- Student application selection/resume, required name and Student ID, disabled/optional/required phone modes, confirmation/edit/submit, and configured channel-specific messages.
- Web admin login, CSRF protected POST actions and logout, idle session expiry, session regeneration, persistent IP-based login throttling, dashboard, channel CRUD/archive, request listings, diagnostics, activation checks, message preview/test and explicit join-request link generation.
- Global and channel-scoped Telegram administrator authorization; decision callbacks identify the saved channel and applicant. API timeout/5xx decisions remain in `processing` for manual reconciliation instead of being blindly replayed. Notification failures do not undo confirmed decisions.
- Injectable Telegram transport with TLS verification, timeouts, structured sanitized errors and `retry_after`; webhook POST, secret, size, JSON and update ID validation; deduplication, retry of failed work and reclamation of stale update claims.
- `.env.example`, multi-channel deployment guidance, migration/reset guidance and `TESTING.md`.

## Verification

- `php tests/run.php`: **49 checks, 0 failed** using temporary SQLite and mocked Telegram responses.
- PHP syntax validation: all project PHP files passed `php -l`.
- No live Telegram integration test has been performed. No hosting provider, DNS, HTTPS configuration, credentials, or channel permissions were available in this development run.

## Hosting steps still required

1. Fill `.env` privately and initialize with `php scripts/database.php init`.
2. Open `/admin.php`, register each channel as an inactive draft, set its invitation URL and phone mode, then activate after bot permission checks succeed.
3. Run `php scripts/setup.php check`, install the webhook deliberately with `php scripts/setup.php install`, and inspect `php scripts/setup.php status`.
4. Use a dedicated test channel and separate applicant account for the first live join, student form, admin notification, approve/reject and message checks.
5. Investigate any application left in `processing` by checking the actual Telegram channel join-request state before reconciliation; never blindly repeat an uncertain decision.

Mocked tests do not guarantee hosting compatibility or eliminate all integration bugs. Keep the first live run limited to a dedicated test channel and inspect the PHP/application logs after each step.
