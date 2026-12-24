# AGENTS.md

Instructions for AI coding agents working on this repository, and for agents installing Estafette for a user ([jump there](#installing-estafette-for-a-user)).

## Project status

See the [changelog](CHANGELOG.md) for the differences between the public hosting ZIP and the release candidate on `main`.

Pre-release, phases 1 to 5 plus the settings page (IMAP reading and sorting, drafts and SMTP sending with HTML signature, MCP over stdio and over HTTP with OAuth 2.1, new email events, guided installation). The user guide is [docs/install.md](docs/install.md); agents installing Estafette for a user follow [Installing Estafette for a user](#installing-estafette-for-a-user) below. Technical details: [docs/remote.md](docs/remote.md), local preview: [docs/try-it.md](docs/try-it.md).

## Code layout

- `src/Imap/`: small IMAP client on plain PHP streams (no `imap` extension). Works by UID, opens folders with EXAMINE and fetches with BODY.PEEK. No MCP dependency.
- `src/Mail/`: mailbox service on top of it (folders and roles, summaries, readable bodies, threads), MIME parsing via `zbateson/mail-mime-parser`. Writing: `MessageComposer` (Markdown via `league/commonmark`, raw HTML escaped, signature appended), `Outbox` (drafts in Drafts, sending via `SmtpSender` / Symfony Mailer with a copy in Sent, replies and forwards), `SendLimiter` (hourly cap). Attachments: listed from BODYSTRUCTURE with their IMAP part number, fetched alone by `Mailbox::attachment()`, read as text by `AttachmentReader` (PDF via `smalot/pdfparser`, .docx/.odt via `ZipArchive`); tools may return extra MCP content blocks (images, files) under `Server::EXTRA_CONTENT`.
- `src/Mcp/`: transport-independent MCP server (protocol 2026-07-28 with `server/discover`, plus the `initialize` handshake of 2025-03-26 to 2025-11-25) and the stdio transport.
- `src/Tools/`: one class per MCP tool. Tools that change the mailbox extend `SortingTool`, are logged by `AuditLog` (storage/audit.log, no email content) and are exposed according to the `access` level (`Application::tools()`).
- `src/Http/`: web layer without framework: `Request`/`Response`, `McpEndpoint` (Streamable HTTP, stateless, mirrored headers checked), `HttpApp` (routing, Origin check). Entry point `public/index.php`, `.htaccess` for Apache.
- `src/OAuth/`: single-owner OAuth 2.1 authorization server: discovery (RFC 9728, RFC 8414), Client ID Metadata Documents with an SSRF-safe fetcher, Dynamic Client Registration, PKCE S256, RFC 8707 resources, RFC 9207 `iss`, rotating refresh tokens, consent page (owner password, rate limited). Opaque tokens stored hashed in SQLite (`Store`).
- `src/Events/`: new email events (MCP Events extension, `mail.received`): `Watcher` (cron every minute, lock, IMAP IDLE or 30 s polling, resumes from the last seen UID), `MailEvents` (events/list, poll, subscribe, unsubscribe, Standard Webhooks signing, retries), `EventStore` (SQLite, 7 days), `HttpsWebhookClient` (public HTTPS only, no redirects), `ClaudeRoutine` (starts a Claude Code routine through its API trigger, `events.claude_routine`: batched, spaced, resumes after failures; Claude does not consume MCP events yet). Push (`events/stream`) is not offered on purpose: shared hosting cannot hold long requests.
- `src/Setup/`: web installation page (`Installer`, served by `public/index.php` only while no `config.php` exists; asks for the installation code from `storage/setup-code.txt` so only the hosting owner can install; hosting checks, tells blocked mail ports (993, 465, 587) from refused passwords, tests the IMAP login before writing anything, 10 failures per hour max, optional signature, cron command), `Providers` (servers and setup messages of well-known providers such as Orange, Free, iCloud; mailboxes that cannot work), `MailDiscovery` (finds IMAP and SMTP servers from the address: known providers, provider autoconfig, DNS SRV records, then usual host names; probes greetings only, never logs in) and `ConfigWriter` (config.php in mode 0600, shared with `bin/estafette init`).
- `src/Ui/`, `resources/ui/`, `resources/lang/`: shared page layout, neutral stylesheet and script, words per language (see [docs/ui.md](docs/ui.md)). `src/Settings/SettingsPage`: `/settings`, protected by the Estafette password; a forgotten password is reset with a single-use code read privately from `storage/recovery-code.txt` (see docs/install.md). Never ask for the code.
- `bin/estafette`: command line (`init`, `setup-code`, `check`, `tools`, `call`, `mcp`, `password`, `url`, `connections`, `revoke`, `unlock`, `watch`, `events`, `routine-test`, `diagnostics`, `signature-preview`, `validation-deposit`, `validation-events`, `validation-report`).
- `channel/`: the only Node.js part, a one-way Claude Code channel that runs on the user's computer, polls `events/poll` with OAuth and pushes `notifications/claude/channel`. Not shipped in the hosting zip. Tests: `npm test` in `channel/`.
- `scripts/build-archive.sh` builds the shared-hosting zip (with `vendor/`); `Dockerfile` and `docker/compose.example.yml` for VPS.
- `tests/Unit` runs anywhere; integration tests also send real email when `ESTAFETTE_TEST_SMTP_PORT` points to the disposable server's SMTP; `tests/Integration` needs a disposable IMAP server (GreenMail in CI) and **empties its mailbox**: set `ESTAFETTE_TEST_IMAP_HOST` only for a throwaway server.

## Architecture (fixed)

- PHP 8.2 minimum, **no framework**. One HTTP entry point (`public/index.php`) and one CLI command for the IMAP listener.
- Libraries: an IMAP client that works without the PHP `imap` extension, Symfony Mailer for SMTP, SQLite for storage. OAuth 2.1 is a small built-in authorization server (`src/OAuth/`) rather than `league/oauth2-server`, which lacks Client ID Metadata Documents, resource indicators and the `iss` response parameter that MCP clients need.
- Released as a zip archive that already contains `vendor/`, so no Composer is needed on the server. Docker image for VPS and cloud.
- MCP over HTTP following the 2026-07-28 specification. Events follow the official `io.modelcontextprotocol/events` extension (webhook and poll; stream later if hosting allows) with Standard Webhooks signatures.
- The IMAP listener is started by cron every minute with a lock; it runs IDLE for as long as the host allows, then exits.
- New installations default to confirmation in chat. The agent collects consent. Draft mode only saves IMAP drafts.
- Estafette emits events and exposes tools. It never decides what to do with an email.

## Hard rules

1. **Never commit secrets or personal data**: no passwords, tokens, keys, SSH details, real email addresses, real email content or customer names. Examples use `example.com`, `example.org` and obvious placeholders.
2. **Never ask a user for their mailbox password in a conversation.** It is typed only on the self-hosted setup page (`/setup`), which is protected by an installation code read from the server (`storage/setup-code.txt`).
3. Keep every dependency compatible with shared hosting (no long-lived daemon required, no PHP extension beyond the common ones).
4. Write user-facing docs in both English and French.
5. Before committing, verify the author and committer use the connected account’s GitHub noreply address. Run `python3 .github/privacy/check.py --staged`. Keep private session links and personal addresses out of commit messages and trailers.

## Installing Estafette for a user

Follow this section when a user asks you to install (or update) Estafette on their hosting. The user may not code: explain each step in one or two plain sentences before doing it, and say what you found after. User guide: [docs/install.md](docs/install.md) ([French](docs/install.fr.md)); answer in the user's language.

Your job ends at the setup page. You do all the technical work; the user fills in `/setup` themselves.

### Rules

1. **Never handle the mailbox password, the Estafette password or hosting passwords.** Do not ask for them, read them from a file, type them or put them in a command. If the user pastes one into the conversation, tell them to change it later and do not reuse it. Prefer SSH keys, an SSH session the user opened, or the user's own logged-in browser.
2. **Never create `config.php` yourself.** Only the setup page (or the user running `bin/estafette init`) writes it.
3. **Touch nothing outside Estafette** without asking first: not the main site, `public_html`, other subdomains, existing cron jobs, other containers, web server or reverse proxy configs. Never delete anything you did not create. On a VPS, assume other services are in production.
4. **Stop and ask** when a step would need a paid option, a DNS change at another provider, or a choice the user did not make (which subdomain, which mailbox).

### 1. Learn the situation

Ask only what you cannot find yourself: the host or server type, the domain, the subdomain to use (suggest `estafette.<domain>`), and how you can reach the server (SSH, a terminal in the panel, the panel in a browser you control, or nothing). Check the mailbox will work: Outlook.com, Hotmail and Microsoft 365 cannot (no password login), point to the official connectors; for Orange, Free, iCloud, Gmail (app password) and others see [docs/mailboxes.md](docs/mailboxes.md). No hosting: [docs/free-hosting.md](docs/free-hosting.md).

If you cannot reach the server at all, guide the user through [docs/install.md](docs/install.md) one step at a time instead.

### 2. Detect the hosting (with a shell)

- PHP CLI 8.2+ with `pdo_sqlite`, `openssl`, `mbstring`, `iconv`: `php -v`, `php -m`. On cPanel, `php` may be old or a CGI binary: look for `/opt/cpanel/ea-php8*/root/usr/bin/php` or `/usr/local/bin/php8*` and keep the full path of the CLI binary you will use.
- cPanel: `uapi` exists or `~/public_html` is present. Plesk: `/var/www/vhosts`. Docker VPS: `docker compose version`, root or sudo.
- On a VPS, see what already listens on 80 and 443 (`ss -ltnp`) before choosing how to serve https.

### 3. Put the files in place (outside the public web folder)

- **Shared hosting**: download the latest release zip into the home folder and extract it to `~/estafette`:
  `curl -fsSL https://api.github.com/repos/charlydsly/estafette-mcp/releases` lists versions (pre-releases included); take the `estafette-x.y.z.zip` asset of the newest, then `unzip`. The zip already contains `vendor/`. With no release, `git clone` and `composer install --no-dev --optimize-autoloader` with the PHP 8.2+ CLI.
- **VPS**: clone the repository and use `docker/compose.example.yml`. Caddy in it handles https, but only if ports 80 and 443 are free. If another web server or proxy already uses them, keep it and add a site that forwards the subdomain to the container instead (ask before editing its config, then reload, never restart blindly).

### 4. Subdomain and https

The document root must be `estafette/public`; a dedicated subdomain keeps OAuth discovery at the root.

- **cPanel with a shell**: `uapi SubDomain addsubdomain domain=estafette rootdomain=<domain> dir=estafette/public`, then `uapi SSL start_autossl_check`. Wait for the certificate (it can take a few minutes) and set PHP 8.2+ for the subdomain (*MultiPHP Manager* or *Select PHP Version*; ask the user if no command is available).
- **Other panels**: give the user the exact menu path and the values to type, or do it in their browser if you can.
- If the domain's DNS is managed elsewhere, tell the user which record to add (an `A` record to the server's address) and wait.

Check: `curl -sI https://<subdomain>/setup` answers 200 over a valid certificate.

### 5. Hand over to the user, and stop

Get the setup code with `<php-cli> ~/estafette/bin/estafette setup-code` (it creates `storage/setup-code.txt`). Without a shell, the user opens `estafette/storage/setup-code.txt` in the file manager after loading `/setup` once. Give the code only to the user, never anywhere public.

Then tell the user, in plain words: open `https://<subdomain>/setup`, paste the code, type your email address and its password, pick the access level and an Estafette password, and tell me when the last page appears. Wait for them.

### 6. After the user finished

- **New email alerts**: add a cron job every minute with the command shown on the last setup page (`<php-cli> <root>/bin/estafette watch --quiet`). With `crontab`, append to the existing list (`crontab -l` first, keep every other line). On a Docker VPS, use the host cron: `docker compose exec -T --user www-data estafette php bin/estafette watch --quiet`. Without a shell, show the user where to paste it (*Cron Jobs*, once per minute).
- **Verify**: `https://<subdomain>/.well-known/oauth-protected-resource/mcp` returns JSON; `php bin/estafette check` reports the mailbox and, after a minute, the watcher.
- **Connect**: give the MCP URL (`https://<subdomain>/mcp`) and the steps for the user's agent from [docs/install.md#connect-your-agent](docs/install.md#connect-your-agent). The user types the Estafette password on the consent page themselves.

### 7. Offer to give back (only with consent)

Once everything works, ask the user once whether they want to help the project with what this install taught you. Do nothing without a clear yes. What fits:

- a test report: the [form](https://github.com/charlydsly/estafette-mcp/issues/new/choose) (`test-report.yml` in English, `rapport-de-test.yml` in French) with host, mail server type, agent and what worked;
- a pull request for what you had to work around: a host preset or setup message in `src/Setup/Providers.php`, a correction in `docs/install*.md`, `docs/mailboxes*.md` or this file. Keep docs in English and French, and run the tests;
- a row for [docs/tested-with.md](docs/tested-with.md) is added by the maintainer from the report: do not edit it in your PR.

Before sending, remove everything personal or identifying: passwords, tokens, setup codes, domain and subdomain names, email addresses, IP addresses, server hostnames, usernames, paths with a username, email content. Name the host by its brand only ("o2switch shared hosting"). Show the user the full text and send only after they approve it, from their own GitHub account.

### Updating, starting over

To update a zip installation, the simplest is the **Updates** section of `/settings` (the user clicks; it checks the SHA-256, keeps a backup and rolls back on failure). By hand: download the new release and replace every file except `config.php` and `storage/`, then run `php bin/estafette check`. To start over, the user deletes `config.php` and `storage/` (ask before doing it yourself), then opens `/setup` again.
