# Changelog

[Français](CHANGELOG.fr.md) · [Documentation](docs/README.md) · [Roadmap](ROADMAP.md)

## 1.0.0-rc.10 prerelease

[ZIP, SHA-256 checksum and provenance attestation](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.10) · [Field tests](docs/validation.md)

- Sender settings wait for the lock before changing the signature. If configuration writes fail, Estafette attempts to restore the HTML and plain text versions.
- HTTP tests isolate each scenario and report transport errors. A Chromium test exercises account recovery on a local PHP server.

## 1.0.0-rc.9 prerelease

[ZIP, SHA-256 checksum and provenance attestation](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.9) · [Field tests](docs/validation.md)

- Email Markdown rendering now uses `league/commonmark` 2.11.5 to include upstream security fixes.
- Recover access with a one-time code read on the host. A second installation cannot replace a completed one. Settings, passwords and signatures use atomic writes.
- Claude Code checks the OAuth return against the login it started, preserves unreadable connection files and waits for each poll to finish.
- Limit HTTP and IMAP reads, reject malformed literals and incomplete downloads, and omit unexpected exception messages from HTTP and MCP logs.
- Index send quotas and confirmations, remove stale connection permissions and guide agents to skip unnecessary folder counts. Sending modes and default counts are unchanged.

On RC8 and earlier, use `php bin/estafette password` on the server. Remove any old `storage/reset-password.txt`, including before rolling back.

## 1.0.0-rc.8 prerelease

[ZIP, SHA-256 checksum and provenance attestation](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.8) · [Field tests](docs/validation.md)

### 1.0.0-rc.8

RC8 prepares for field testing and keeps the three sending modes unchanged. A new test uses two OAuth connections on one mailbox and checks recovery after a lost server response. The RC7 migration check now covers pending requests and previously granted web approvals.

### 1.0.0-rc.7.1

| Mode | Who sends the email? |
|---|---|
| Drafts · `draft` | You do, from your mail app. |
| **Send with confirmation · `confirm`** (new installation default) | Your assistant after your OK in chat. |
| Send without confirmation · `send` | Your assistant can send directly within your limits. |

**Read only** (`read`) prevents all changes. For other modes, sorting and Trash are separate permissions.

Your assistant collects your consent. Estafette checks that the message matches the preview but cannot verify your reply. To send each email yourself, choose **Drafts**.

Upgrading preserves existing permissions. If you required web approval, pending requests are cancelled without sending and sending remains disabled. Choose a mode under **Settings → Sending email**. Old previews are removed when the OAuth store opens.

### 1.0.0-rc.7

- Rollback checks expected backup entries before moving code. If the health check fails, automatic recovery preserves the previous backup.
- Updates cap declared uncompressed size at 250 MB, check the web entry point and clean temporary downloads.
- Stronger instructions for assistants handling email and attachments. [First reply walkthrough](docs/first-steps.md) and WebKitGTK layout checks.

### 1.0.0-rc.6

- At 200% text size, server fields remain accessible and navigation collapses to fit the available space.
- Password visibility buttons describe the next action. Setup improves focus handling and invalid fields are revealed.
- [Illustrated guide](docs/interface.md) and rendering checks in English and French.

### 1.0.0-rc.5

- Signatures have plain text editing, HTML import and light and dark previews. A separately confirmed test sends the saved signature to the owner’s mailbox.
- Alerts separate watcher health, webhook subscriptions and manual delivery confirmation. Diagnostics offers a read-only IMAP probe and a collapsible technical report.
- Login distinguishes expired sessions from incorrect passwords. Updates distinguish an unavailable source, no compatible archive and a verified version.

### 1.0.0-rc.4

- Settings now opens on **Overview**. **To review** keeps the `/settings#access` link. Requests appear in deadline order with Bcc, inert link destinations and time remaining. After approval, the agent must retry before the original deadline.
- **Agents and access** distinguishes mailbox ceiling, connection limits and effective access. **Sending rules** rejects an empty restricted list.

### 1.0.0-rc.3

- Setup now has four steps and an editable review. Name, signature, language and time zone are optional. Drafts remains the default.
- The guide separates the IMAP check, copying the URL, authorization and first read. The manual draft test depends on permissions. A failed final check requires entering secrets again.

### 1.0.0-rc.2

- Single-column settings on phones, stacked permission choices on small screens, stronger contrast and keyboard focus. Browser history and section links work together. The script-free installer hides inactive controls.
- Consent and connected agents explain actual sending restrictions. Pending reviews are counted in Access. Decisions distinguish approval from delivery. Independent forms warn before discarding other edits.
- [UX plan](docs/ux-plan.md) and offline regression checks. The four-step installer and separate review queue are scheduled for later candidates.

### [1.0.0-rc.1](https://github.com/charlydsly/estafette-mcp/pull/30)

Adds a [validation protocol](docs/validation.md) and commands to deposit control messages, record events and report gaps. Signature rendering, seven days of delivery, independent security review and timed installation still need field evidence.

### [0.9.0-alpha](https://github.com/charlydsly/estafette-mcp/pull/29)

- Limit each connection, restrict recipients and forwards, or require approval of the exact outgoing message. Review the [delivery rules](docs/try-it.md#control-outgoing-mail) before enabling direct sends.
- Rotate audit logs and control Claude routine folders, hours, frequency and level of detail.

### [0.8.0-alpha](https://github.com/charlydsly/estafette-mcp/pull/29)

- Read compact threads across folders, revise drafts with conflict detection and keep previous versions.
- Reduce IMAP traffic with targeted MIME reads, LIST-STATUS and PARTIAL where available. Structured errors and a report you can review before sharing help diagnose problems.

### [0.7.1-alpha](https://github.com/charlydsly/estafette-mcp/pull/28)

- Check the actual Trash folder and mailbox generation (UIDVALIDITY). Reserve quota across concurrent requests and use retry keys for sends and drafts.
- Commit events and pending deliveries together, improve cursor recovery, split searches into windows and reduce logged data.

## [Published archives](https://github.com/charlydsly/estafette-mcp/releases)

The latest ZIP predates the fixes above. Use an isolated test mailbox and keep draft mode enabled.

| Version | Date | Highlights |
|---|---|---|
| [0.7.0-alpha](https://github.com/charlydsly/estafette-mcp/releases/tag/v0.7.0-alpha) | 2026-12-12 | Attachments, updates from settings, Claude routine and channel |
| 0.6.0-alpha | 2026-12-12 | Automatic mail server discovery and provider guidance |
| 0.5.1-alpha | 2026-12-12 | Preserved line breaks, separate message body and HTML signature |
| 0.5.0-alpha | 2026-12-10 | Guided setup and web interface |
| 0.4.0-alpha | 2026-12-10 | Hosted IMAP/SMTP, OAuth, mail tools, drafts and alerts |
