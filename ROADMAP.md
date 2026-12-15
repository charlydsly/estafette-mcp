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

**Where we are (v0.7.0-alpha):** phases 1 to 5 are built and usable as a preview, including the guided setup page and the settings page. New in 0.7: attachments (read and attach), one-click updates from the settings page, and new email alerts in Claude through a Claude Code routine or channel. The setup page now recognises internet provider mailboxes (Orange, Free, SFR…), iCloud, Yahoo and GMX, and tells blocked hosting ports from wrong passwords. Validated on a shared host (O2Switch, cPanel) and on a VPS (Docker, Zimbra mailbox), with ChatGPT and Claude. Still open before v1.0: signature check in Gmail, Outlook and Apple Mail, a third-party security review, 7 days without a missed email, and installs by people who don't code.

## Testing strategy

- **v1** is validated on one shared host and one VPS, with ChatGPT and Claude.
- **Other hosts and agents** (Le Chat, Grok, Muse…) are covered by beta testers, who report their results in the [Tested with](docs/tested-with.md) table. See [Become a beta tester](docs/beta.md).

## In development

- Advanced search, counts and attachment previews. The unfiltered first page no longer loads every UID in the folder.
- Agents can [check for updates](docs/try-it.md#check-for-updates) and mention a known update when connecting.

## Later

- **OAuth sign-in to mailboxes** (“Sign in with Microsoft / Google”) for Outlook.com, Hotmail and Gmail Workspace.

## Out of scope

- Business Microsoft 365 (needs the administrator's consent; official connectors exist).
- Deciding what to do with incoming email: Estafette emits events, your agent reacts.
