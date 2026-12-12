# AGENTS.md

Instructions for AI coding agents working on this repository, and later for agents installing Estafette for a user.

## Project status

Pre-release, phases 1 to 5 plus the settings page (IMAP reading and sorting, drafts and SMTP sending with HTML signature, MCP over stdio and over HTTP with OAuth 2.1, new email events, guided installation). The user guide is [docs/install.md](docs/install.md); agents installing Estafette for a user follow [Installing Estafette for a user](#installing-estafette-for-a-user) below. Technical details: [docs/remote.md](docs/remote.md), local preview: [docs/try-it.md](docs/try-it.md).

## Code layout

- `src/Imap/`: small IMAP client on plain PHP streams (no `imap` extension). Works by UID, opens folders with EXAMINE and fetches with BODY.PEEK. No MCP dependency.
- `src/Mail/`: mailbox service on top of it (folders and roles, summaries, readable bodies, threads), MIME parsing via `zbateson/mail-mime-parser`. Writing: `MessageComposer` (Markdown via `league/commonmark`, raw HTML escaped, signature appended), `Outbox` (drafts in Drafts, sending via `SmtpSender` / Symfony Mailer with a copy in Sent, replies and forwards), `SendLimiter` (hourly cap).
- `src/Mcp/`: transport-independent MCP server (protocol 2026-07-28 with `server/discover`, plus the `initialize` handshake of 2025-03-26 to 2025-11-25) and the stdio transport.
- `src/Tools/`: one class per MCP tool. Tools that change the mailbox extend `SortingTool`, are logged by `AuditLog` (storage/audit.log, no email content) and are exposed according to the `access` level (`Application::tools()`).
- `src/Http/`: web layer without framework: `Request`/`Response`, `McpEndpoint` (Streamable HTTP, stateless, mirrored headers checked), `HttpApp` (routing, Origin check). Entry point `public/index.php`, `.htaccess` for Apache.
- `src/OAuth/`: single-owner OAuth 2.1 authorization server: discovery (RFC 9728, RFC 8414), Client ID Metadata Documents with an SSRF-safe fetcher, Dynamic Client Registration, PKCE S256, RFC 8707 resources, RFC 9207 `iss`, rotating refresh tokens, consent page (owner password, rate limited). Opaque tokens stored hashed in SQLite (`Store`).
- `src/Events/`: new email events (MCP Events extension, `mail.received`): `Watcher` (cron every minute, lock, IMAP IDLE or 30 s polling, resumes from the last seen UID), `MailEvents` (events/list, poll, subscribe, unsubscribe, Standard Webhooks signing, retries), `EventStore` (SQLite, 7 days), `HttpsWebhookClient` (public HTTPS only, no redirects). Push (`events/stream`) is not offered on purpose: shared hosting cannot hold long requests.
- `src/Setup/`: web installation page (`Installer`, served by `public/index.php` only while no `config.php` exists; asks for the installation code from `storage/setup-code.txt` so only the hosting owner can install; hosting checks, tells blocked mail ports (993, 465, 587) from refused passwords, tests the IMAP login before writing anything, 10 failures per hour max, optional signature, cron command), `Providers` (servers and setup messages of well-known providers such as Orange, Free, iCloud; mailboxes that cannot work), `MailDiscovery` (finds IMAP and SMTP servers from the address: known providers, provider autoconfig, DNS SRV records, then usual host names; probes greetings only, never logs in) and `ConfigWriter` (config.php in mode 0600, shared with `bin/estafette init`).
- `src/Ui/`, `resources/ui/`, `resources/lang/`: shared page layout, neutral stylesheet and script, words per language (see [docs/ui.md](docs/ui.md)). `src/Settings/SettingsPage`: `/settings`, protected by the Estafette password; a forgotten password is reset by creating `storage/reset-password.txt` (valid one hour).
- `bin/estafette`: command line (`init`, `setup-code`, `check`, `tools`, `call`, `mcp`, `password`, `url`, `connections`, `revoke`, `unlock`, `watch`, `events`).
- `scripts/build-archive.sh` builds the shared-hosting zip (with `vendor/`); `Dockerfile` and `docker/compose.example.yml` for VPS.
- `tests/Unit` runs anywhere; integration tests also send real email when `ESTAFETTE_TEST_SMTP_PORT` points to the disposable server's SMTP; `tests/Integration` needs a disposable IMAP server (GreenMail in CI) and **empties its mailbox**: set `ESTAFETTE_TEST_IMAP_HOST` only for a throwaway server.

## Architecture (fixed)

- PHP 8.2 minimum, **no framework**. One HTTP entry point (`public/index.php`) and one CLI command for the IMAP listener.
- Libraries: an IMAP client that works without the PHP `imap` extension, Symfony Mailer for SMTP, SQLite for storage. OAuth 2.1 is a small built-in authorization server (`src/OAuth/`) rather than `league/oauth2-server`, which lacks Client ID Metadata Documents, resource indicators and the `iss` response parameter that MCP clients need.
- Released as a zip archive that already contains `vendor/`, so no Composer is needed on the server. Docker image for VPS and cloud.
- MCP over HTTP following the 2026-07-28 specification. Events follow the official `io.modelcontextprotocol/events` extension (webhook and poll; stream later if hosting allows) with Standard Webhooks signatures.
- The IMAP listener is started by cron every minute with a lock; it runs IDLE for as long as the host allows, then exits.
- Draft mode is the default: sending tools create IMAP drafts unless the user enabled direct sending.
- Estafette emits events and exposes tools. It never decides what to do with an email.

## Hard rules

1. **Never commit secrets or personal data**: no passwords, tokens, keys, SSH details, real email addresses, real email content or customer names. Examples use `example.com`, `example.org` and obvious placeholders.
2. **Never ask a user for their mailbox password in a conversation.** It is typed only on the self-hosted setup page (`/setup`), which is protected by an installation code read from the server (`storage/setup-code.txt`).
3. Keep every dependency compatible with shared hosting (no long-lived daemon required, no PHP extension beyond the common ones).
4. Write user-facing docs in both English and French.

## Installing Estafette for a user

Follow these steps when a user asks you to install Estafette on their hosting. Explain each step in plain words: the user may not code.

1. **Never handle the mailbox password.** Do not ask for it, do not read it from a file, do not type it. The user types it on the setup page (`/setup`) of their own server. The same goes for the Estafette password and hosting passwords.
2. **Check the target**: a (sub)domain with valid https (ChatGPT and Claude refuse anything else), PHP 8.2+ with `pdo_sqlite`, `openssl`, `mbstring`, `iconv`. Outlook.com, Hotmail and Microsoft 365 mailboxes cannot be opened (no password login): point the user to the official connectors. For other providers (Orange, Free, iCloud, Gmail with an app password…) see [docs/mailboxes.md](docs/mailboxes.md); with no hosting, [docs/free-hosting.md](docs/free-hosting.md).
3. **Put the files in place**, outside the public web folder:
   - shared hosting: the release zip (`estafette-x.y.z.zip`, contains `vendor/`) extracted to `~/estafette`. If no release is published yet, `git clone` this repository and run `composer install --no-dev --optimize-autoloader` with the PHP 8.2+ CLI;
   - VPS: `docker/compose.example.yml` (Caddy handles https), see [docs/install.md](docs/install.md).
4. **Point the (sub)domain's document root to `estafette/public`** and enable https (Let's Encrypt or AutoSSL). A dedicated subdomain is simplest: OAuth discovery then sits at the root.
5. **Send the user to `https://<subdomain>/setup`.** The page first asks for the installation code: give it to the user from `php bin/estafette setup-code` if you have a shell, otherwise tell them to open `estafette/storage/setup-code.txt` in their file manager. The code is not a secret worth hiding from the user, but never post it anywhere public. The page then checks the hosting, finds the mail servers, tests the login and writes `config.php` (mode 0600). Never create `config.php` yourself with a password in it.
6. **New email alerts (optional)**: add a cron job every minute with the command shown at the end of the setup (`<php-cli> <root>/bin/estafette watch --quiet`). On cPanel hosts `php` in cron is often a CGI binary: use the CLI one (for example `/opt/cpanel/ea-php83/root/usr/bin/php`). Leave the user's other cron jobs untouched.
7. **Verify**: `https://<subdomain>/.well-known/oauth-protected-resource/mcp` returns JSON; if you have a shell, `php bin/estafette check` reports the mailbox and, with the cron, the watcher. Then give the user the MCP URL (`https://<subdomain>/mcp`) and the steps to add it to their agent ([docs/install.md#connect-your-agent](docs/install.md#connect-your-agent)).

To start over: delete `config.php` and `storage/`, then open `/setup` again. Updating keeps both: replace the other files only.
