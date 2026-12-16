# AGENTS.md — CMUD Telegram Admission Management

## Project objective

Complete the existing standalone PHP Telegram admission system. One bot and one webhook must manage multiple private Telegram channels using a lightweight web administration panel and SQLite. Students provide their name, Student ID and, depending on channel settings, phone number. Telegram administrators manually approve or reject admissions.

This file supersedes earlier project instructions about preserving legacy test records or retaining obsolete tables. The application is hosted but has not officially launched; existing records are test data. Legacy schema compatibility is not required. Future migrations should still be versioned. Never reset a hosted database or change a live webhook implicitly.

## Current development priority

The latest reported implementation has a five-table database and 15 passing foundation checks, but important features are unfinished. Verify the actual repository, then finish the application rather than expanding tests for nonexistent functionality.

Prioritize:
- Dynamic channel routing instead of a hardcoded TELEGRAM_CHANNEL_ID.
- Channel-specific information collection and configurable messages.
- Disabled, optional and required phone collection.
- Multi-channel conversation state and application selection.
- Web login, dashboard, channel CRUD and diagnostics.
- Administrator notifications and approval/rejection using the correct channel.
- Injectable Telegram API transport and reliable webhook processing, including marking successful updates as processed only after required work is durably recorded.
- Tests for each implemented feature.

Do not assume the reported status is still accurate. Inspect the code and run the available baseline tests.

## Development rules

- Use standalone PHP 8.1+, PDO SQLite, cURL, server-side sessions, HTML/CSS and minimal JavaScript.
- Reuse the existing architecture and naming where sensible. Keep responsibilities separate without unnecessary frameworks, packages, layers or abstractions.
- Inspect dependencies before changing the schema, repositories, handlers or configuration. Update every affected application component, not just SQL definitions.
- Implement actual functionality when requested; do not stop after an audit or plan if work can proceed.
- Missing production credentials or live database access is not a development blocker. Use placeholders, synthetic records, temporary databases and fake Telegram responses.
- Keep code readable, use prepared SQL statements, validate inputs, handle nullable values and support Unicode/Bangla.
- Resolve paths relative to the project; support Linux and local Windows development. Do not modify unrelated projects.
- Preserve the existing bot credentials and webhook endpoint where practical; never expose secrets or overwrite the private .env.

## Database contract

Fresh installations must create exactly these five application-defined tables (excluding SQLite internal tables):

| Table | Responsibility |
|---|---|
| channels | Channel identity, status, timestamps and JSON configuration |
| join_requests | Student data, channel relationship, conversation state and decisions |
| processed_updates | Webhook deduplication and recoverable processing state |
| admin_notifications | Notification delivery, message IDs, failures and retries |
| schema_migrations | Applied schema versions |

Do not recreate admin_chats, decision_locks or a users table. Remove active dependencies on obsolete tables. Use global and channel-specific administrator IDs for authorization, and safe atomic decision claims in join_requests for concurrency.

Use a hybrid channel record: relational id, unique telegram_chat_id, status, timestamps, and config_json. Include deleted_at if using soft deletion; keep the initializer, schema.sql, migrations and repositories consistent.

The JSON document contains schema version, display name, description, complete invitation URL, administrator overrides, field settings and custom messages. Validate structure and types, normalize defaults, and keep credentials out of JSON. Do not create separate tables for channel fields or messages.

Keep application data relational. Enforce foreign keys, relevant indexes and at most one active application per Telegram user/channel pair. Preserve separate application histories and support multiple simultaneous channel applications. Use explicit initialization and a confirmed reset command; do not silently reset from Database::connect(). Verify the actual initialized schema, not only a schema file.

## Web administration

Provide a consistent responsive interface for login, dashboard, channel management, student requests and diagnostics; a protected log viewer may be included where useful.

- Single administrator via ADMIN_USERNAME and ADMIN_PASSWORD_HASH in .env; use password_hash/password_verify, secure sessions, regeneration, expiration, logout, rate limiting and CSRF protection.
- Register existing Telegram channels, edit settings and messages, activate/deactivate and archive/delete local configurations. Never delete actual Telegram channels or remove members from these actions.
- Before activation, verify getChat, bot identity, administrator membership and can_invite_users. Allow inactive drafts if Telegram is unavailable.
- Provide message preview, default messages, and explicit test messages restricted to configured administrators.
- Name and Student ID are mandatory. Phone has three modes: disabled, optional with Skip, required. Store NULL when absent; no OTP or automatic identity verification.
- Allow invitation URL entry or explicit bot-generated join-request links. Do not silently revoke or replace active links.
- Use actual database statistics. Keep admission decisions primarily inside Telegram.

## Telegram workflows and reliability

Use https://core.telegram.org/bots/api and https://core.telegram.org/bots/faq as the authoritative references. Verify relevant current API behavior before changing integration.

- Use one injectable Telegram client with TLS verification, timeouts, response validation and sanitized structured errors. Respect documented API limits, retry_after and permission failures. Do not blindly retry uncertain remote mutations.
- Route chat_join_request by chat.id to an active channel record. Use from.id for applicant identity and admission decisions; use user_chat_id for initial temporary messaging, respecting Telegram's limited contact window. Support /start to resume recorded applications.
- Track selected application when a user applies to multiple channels. Keep data and configuration revisions isolated. Collect, review, edit, confirm and submit information using the appropriate channel messages.
- Render only supported safe placeholders; escape dynamic content and handle NULL without errors. No executable templates.
- Admin commands and callbacks must use actual authorization, correct application/channel identifiers and current state. Preserve /start, /pending, /approved, /rejected, /stats and /help.
- Claim decisions atomically; avoid holding SQLite write locks over network calls. Confirm remote approval/rejection before recording final success; reconcile ambiguous outcomes or flag for review. Notification failure must not reverse a successful decision.
- Deduplicate webhook updates, retain recoverable failures and acknowledge safely ignored update types. Validate POST, JSON and the webhook secret. Do not acknowledge silently lost required work.
- Generate invitation links explicitly using createChatInviteLink with creates_join_request=true; omit member limits and unwanted expiry. Preserve full URLs and never use masked API metadata as a complete link.
- Use one webhook, not one per channel. Do not poll getUpdates while a webhook is installed or automatically discard pending updates.

## Diagnostics and security

Distinguish configuration, PHP/hosting, database, network, Telegram API and application errors. Check runtime extensions, SQLite/schema, bot identity, channel permissions, webhook status, recent processing and notification failures. Diagnostics are authenticated and read-only by default; historical errors are not proof of a current outage.

Only public/ should be web-accessible. Protect .env, SQLite files, backups, logs, source and CLI scripts. Use HTTPS, server-side authorization, CSRF protection and output escaping. Log useful sanitized error details, never tokens, passwords, webhook secrets, full private invites or unnecessary personal information.

## Testing and completion standards

Follow standard software testing practices proportionate to this standalone application. Do not maximize test counts or create excessive infrastructure.

- Keep php tests/run.php as the main entry point; organize tests into maintainable groups as needed.
- Test actual production components, not copied business logic. Use isolated temporary databases, synthetic data and injectable mocked Telegram transport. Prevent accidental production API calls or database resets.
- Cover critical behavior: five-table schema, channel CRUD/JSON, multi-channel isolation, student flow and all phone modes, administrator authorization and decisions, notifications, web authentication, webhook deduplication, API errors, security, concurrency and recovery.
- Use meaningful positive, negative and boundary cases. Verify state changes and side effects. Add regression tests for genuine defects.
- Implement features and corresponding tests together. Never write tests that pretend missing features exist; complete the features instead.
- Run PHP syntax validation and the full available suite. Report actual failures, skipped tests and limitations. The reported 15 foundation checks alone are not evidence that the application is complete.
- Keep live Telegram smoke tests separate and read-only by default. Use a dedicated test channel for manual end-to-end admission testing. Never claim live verification from mocked tests.

## Deployment and deliverables

Maintain README.md, .env.example, AGENTS.md and concise testing documentation. Supply initialization/reset instructions, configuration guidance, deployment steps and future migration procedures. Before resetting a hosted test database, obtain explicit confirmation, optionally back it up, and ensure the application schema and code are compatible. Do not register a new production webhook or alter live Telegram resources without authorization.

Finish each task with implemented changes, modified files, actual test results, known limitations and next steps. Complete essential application functionality and its tests whenever possible; distinguish genuine external blockers from work that can be done locally.
