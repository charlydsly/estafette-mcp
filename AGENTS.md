# AGENTS.md

Instructions for AI coding agents working on this repository, and later for agents installing Estafette for a user.

## Project status

Pre-release. No installable version exists yet. Do not try to install Estafette on a server until a release is published; the installation procedure will be written here at phase 5 of [ROADMAP.md](ROADMAP.md).

## Architecture (fixed)

- PHP 8.2 minimum, **no framework**. One HTTP entry point (`public/index.php`) and one CLI command for the IMAP listener.
- Libraries: an IMAP client that works without the PHP `imap` extension, Symfony Mailer for SMTP, `league/oauth2-server` for OAuth 2.1 (with dynamic client registration and PKCE added around it), SQLite for storage.
- Released as a zip archive that already contains `vendor/`, so no Composer is needed on the server. Docker image for VPS and cloud.
- MCP over HTTP following the 2026-07-28 specification. Events follow the official `io.modelcontextprotocol/events` extension (webhook, poll, stream) with Standard Webhooks signatures.
- The IMAP listener is started by cron every minute with a lock; it runs IDLE for as long as the host allows, then exits.
- Draft mode is the default: sending tools create IMAP drafts unless the user enabled direct sending.
- Estafette emits events and exposes tools. It never decides what to do with an email.

## Hard rules

1. **Never commit secrets or personal data**: no passwords, tokens, keys, SSH details, real email addresses, real email content or customer names. Examples use `example.com`, `example.org` and obvious placeholders.
2. **Never ask a user for their mailbox password in a conversation.** It is typed only on the self-hosted setup page reached through a one-time link.
3. Keep every dependency compatible with shared hosting (no long-lived daemon required, no PHP extension beyond the common ones).
4. Write user-facing docs in both English and French.
