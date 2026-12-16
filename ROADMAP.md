# Roadmap

[Version française](ROADMAP.fr.md)

Each phase delivers something usable and ends with a verifiable exit criterion. Durations are not fixed.

| Phase | Version | What gets built | Exit criterion |
|---|---|---|---|
| 0 · Planning | before any code | Plan, decisions, name, license (AGPL-3.0) | Decisions settled ✅ |
| 1 · Reading | v0.1-alpha | Light IMAP core in PHP, no framework; reading and sorting tools | Works on a real shared-hosting mailbox |
| 2 · Sending and signature | v0.1 | Send, reply, drafts, Markdown; HTML signature; draft mode by default | Signature renders correctly in Gmail, Outlook and Apple Mail |
| 3 · Remote and secure | v0.2 | HTTP transport, OAuth 2.1, shared-hosting archive and Docker image; ChatGPT and Claude | Third-party security review |
| 4 · Events | v0.3 | MCP Events (webhook, poll, stream); IMAP IDLE listener restarted by cron | No missed email over 7 days |
| 5 · General availability | v1.0 | Setup assistant per hosting type, docs, agent-driven install | Installed in under 15 minutes by people who don't code |

**Where we are (v1.0.0-rc.1):** phases 1 to 5 are built and usable as a preview, including the guided setup page and the settings page. New in 0.7: attachments (read and attach), one-click updates from the settings page, and new email alerts in Claude through a Claude Code routine or channel. The setup page now recognises internet provider mailboxes (Orange, Free, SFR…), iCloud, Yahoo and GMX, and tells blocked hosting ports from wrong passwords. Validated on a shared host (O2Switch, cPanel) and on a VPS (Docker, Zimbra mailbox), with ChatGPT and Claude. Still open before v1.0: signature check in Gmail, Outlook and Apple Mail, a third-party security review, 7 days without a missed email, and installs by people who don't code.

**1.0.0-rc.1 · validation in progress.** The [procedure](docs/validation.md) covers signatures, seven days of control messages, independent review and timed installs. See the [matrix](docs/tested-with.md) for local results. Simulations cannot validate a live week. Stable release criteria remain open.

**0.9.0-alpha integrated.** [Delivery controls](docs/try-it.md#control-outgoing-mail) and [routine filters](docs/claude.md) are available. Disposable mailbox tests cover approved delivery and fallback to drafts. Local tests include distinct access limits, revocation, expiry, audit rotation and overnight retries. Field tests with two OAuth clients on a hosted installation and a test Claude routine remain open.

**Development measurements for 0.8.0-alpha.** On local GreenMail, a synthetic 100-message compact thread took 1 MCP call and 21 IMAP commands after login. The complete JSON response weighed 98,715 bytes for 792 body characters, down from 166,909 bytes before trimming headers in the same version. One local run took 942 ms. To reproduce it, run the `testHundredMessageConversationInOneMcpCall` integration test with `ESTAFETTE_BENCHMARK=1` on a **disposable** server. The suite empties test folders.

Simulations cover 100 folders in one LIST-STATUS command, dense and sparse matches among 250,000 messages with PARTIAL, fallback without these extensions and text following a large attachment. Draft tests cover stale versions and a lost connection during the move. **Field validation remains open** on dedicated shared-hosting and VPS test accounts, especially advertised extensions, latency and concurrent phone edits. Hosting tests from earlier versions do not validate these changes.

## Release plan and decisions

The [0.7.0 comparison](docs/comparatif.md) records the findings, baseline measurements and four source revisions. This is the proposed order of work. The v1 exit criteria take priority.

| Release | Work | Validation |
|---|---|---|
| 0.7.1-alpha · fixes | Check the actual Trash destination, guard UIDVALIDITY, reserve shared quota, support retry keys for sends and drafts, minimize logs, handle lost IMAP replies, commit events and deliveries together, window searches | Disconnects, duplicates, concurrent quota use, upgrades, localized folders, replay over 100 events, simulated 250,000-message folder |
| 0.8.0-alpha · performance and usability | Measure IMAP commands and latency on real hosts, PARTIAL where supported, LIST-STATUS, targeted MIME reads, compact threads with a text budget and optional archives, conflict-aware draft editing, structured errors, health check and previewable redacted report | Dense and sparse mailboxes, 100 folders, 100-message threads, large documents, concurrent mobile edits, MCP calls and bytes |
| 0.9.0-alpha · control | Per-connection rights capped by global settings, approval bound to the final message, recipient and forwarding rules, minimal history with rotation, routine controls for folders, time, frequency and detail | Two agents with distinct rights, revocation, expired and denied approvals, draft fallback, recovery |
| 1.0 · validation | Gmail, Outlook and Apple Mail signatures, external review, seven days of observation and self-service setup in under 15 minutes | Refresh the host, mailbox, agent and version matrix on shared hosting and VPS |
| After 1.0 | Google and personal Microsoft mailbox OAuth, multiple accounts, aliases and signatures, scheduled sending with cancellation, read-only ICS invitations, provider-aware labels, templates and reminders | Validate demand with beta testers and document support costs |

### Checks to retain

- Compare test mail deposited, unique events and acknowledgements per consumer over seven days. Measure losses, duplicates, median and 95th percentile latency and catch-up time. Include stopped cron, missing folders, failed webhooks, bursts of 51 messages, token rotation and generation resets. Document messages removed before observation.
- Install the shipped ZIP in a clean directory, upgrade and roll back. Add independent artifact signatures, provenance and fuzz tests for MIME, encodings, files and IMAP responses.
- Consider contacts, analytics, undoing moves, more file formats, sensitive-content warnings, on-demand MCP documentation and optional caching with expiry. Measure before mirroring mail.
- Keep PHP 8.2+, SQLite, ZIP, Docker, cron and separate MCP tools. Keep notification and agent activation separate. Leave intelligent triage to the agent. Avoid mandatory external services, models and long-running processes.

## Testing strategy

- **v1** must be validated on one shared host and one VPS, with ChatGPT and Claude.
- **Other hosts and agents** (Le Chat, Grok, Muse…) are covered by beta testers, who report their results in the [Tested with](docs/tested-with.md) table. See [Become a beta tester](docs/beta.md).

## In development

- Advanced search, counts and attachment previews. The unfiltered first page no longer loads every UID in the folder.
- Agents can [check for updates](docs/try-it.md#check-for-updates) and mention a known update when connecting.

## Later

- **OAuth sign-in to mailboxes** (“Sign in with Microsoft / Google”) for Outlook.com, Hotmail and Gmail Workspace.

## Out of scope

- Business Microsoft 365 (needs the administrator's consent; official connectors exist).
- Deciding what to do with incoming email: Estafette emits events, your agent reacts.
