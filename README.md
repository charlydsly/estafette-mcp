<p align="center"><img src="docs/images/banner.png" alt="Estafette: your hosted mailbox, run by your AI agents. Self-hosted and open source." width="100%"></p>

<p align="center">
  <a href="README.fr.md">Français</a> ·
  <a href="docs/install.md"><strong>Install</strong></a> ·
  <a href="https://github.com/charlydsly/estafette-mcp/releases">Download</a> ·
  <a href="ROADMAP.md">Roadmap</a> ·
  <a href="docs/beta.md">Beta testing</a> ·
  <a href="CONTRIBUTING.md">Contribute</a>
</p>

# Your mailbox, finally open to your AI agents

ChatGPT and Claude can already manage a Gmail or Outlook inbox. But if your address is hosted by a web host (OVH, Infomaniak, Hostinger, O2Switch, any cPanel or Plesk…) or on your own server, there was no complete connector until now.

**Estafette fills that gap.** It is a small server you install on your hosting, next to your mailbox. It connects your mailbox to your AI agents through a single address, with no third-party service between them and your email.

> **Pre-release.** Estafette works in real conditions (O2Switch shared hosting and a VPS, with ChatGPT and Claude), but is not yet recommended for everyday use. [Latest version](https://github.com/charlydsly/estafette-mcp/releases)

**1.0.0-rc.1** is the first release candidate. [Validation procedure and remaining checks](docs/validation.md)

**0.9.0-alpha** adds connection limits, optional pre-send review and Claude routine filters. [Configure delivery controls](docs/try-it.md#control-outgoing-mail)

**0.8.0-alpha** adds compact threads, draft revisions with history and local diagnostics. [Examples and limitations](docs/try-it.md#read-a-thread-and-revise-a-draft)

## How it works

<p align="center"><img src="docs/images/diagram.png" alt="How it works: 1. you ask your AI agent to draft a reply; 2. Estafette finds the email, writes the reply and adds your signature; 3. the draft waits in your mail app, nothing leaves without you. When an email arrives, your agent is told right away." width="100%"></p>

You talk to your agent as usual:

- "Sort this week's replies into a Prospects folder."
- "Draft an answer to Claire proposing Thursday."
- "What arrived since last night?"

The agent goes through Estafette, which reads, sorts or writes in your mailbox. Nothing changes for you: your email stays with your host and you keep using your usual mail app.

## What you get

| | |
|---|---|
| **Full mailbox control** | Read, search, follow a thread, sort, move, flag, create folders, write, reply, forward. |
| **New email alerts** | Your agent is told about every incoming email, following the official [MCP Events](https://modelcontextprotocol.io/extensions/events/overview) extension. What it does next is up to you. Claude gets them through a Claude Code routine or channel ([how](docs/claude.md)). |
| **Attachments** | The agent reads attached files (PDF, Word, text, images) and can attach files to the emails it writes. |
| **Automatic HTML signature** | Your signature is added to every email the agent writes. Just drop in your `.html` file. |
| **Drafts by default** | The agent prepares, you send. Give it more rights at any time, or fewer. |
| **Protected password** | Your mailbox password is never given to a chat. It is typed once, on the setup page of your own server. |
| **Nothing is ever erased** | At the highest access level, an email goes to the Trash. Never a permanent deletion. |
| **One-click updates** | The settings page tells you when a new version is out and installs it while keeping your settings, with a way back. |

## Four access levels

You choose what your agents are allowed to do. Levels add up.

| Level | Read and search | Sort and write drafts | Send | Move to Trash |
|---|:-:|:-:|:-:|:-:|
| Read only | ✓ | | | |
| **Drafts** (recommended) | ✓ | ✓ | | |
| Send | ✓ | ✓ | ✓ | |
| Send and trash | ✓ | ✓ | ✓ | ✓ |

Direct sending is capped per hour, and every action that changes the mailbox is written to a log (without email content).

## Install in three moves

1. **Put Estafette on your hosting**: a zip archive to extract (no command to type), or a Docker image for a VPS.
2. **Open the setup page** on your server. It checks the hosting, finds your mailbox settings by itself and walks you through five short steps, in English or French. Allow about 5 minutes.
3. **Add the MCP address to your agent** (ChatGPT, Claude…) and approve it. Done.

Everything can be changed later in the settings page: access level, signature, connected agents, alerts.

**→ [Step by step installation guide](docs/install.md)**

### Or let your agent install it

If you use Claude Code, Codex or another coding agent that can reach your server, give it this text and it does the technical part ([what it needs](docs/install.md#let-your-agent-install-it)):

```text
Install Estafette (https://github.com/charlydsly/estafette-mcp) on my server.
Follow the repository's AGENTS.md file, section "Installing Estafette for a user".
Never ask me for my mailbox password: I will type it myself on the setup page.
```

It stops at the setup page and gives you the link and a setup code. You finish the configuration yourself, so your passwords never go through the conversation.

## Works with

| | Status |
|---|---|
| **Hosting**: shared hosting (cPanel, Plesk), VPS, cloud, local machine | Shared hosting and VPS validated, others through beta testers |
| **Mail servers**: any standard IMAP/SMTP server over TLS | Tested on cPanel (O2Switch) and Zimbra, others through beta testers |
| **Agents**: ChatGPT, Claude | Tested |
| **Agents**: Le Chat, Grok and other MCP clients | Open to beta testers |

Internet provider mailboxes (Orange, Free, SFR, La Poste…), iCloud, Yahoo and GMX work too: see [My mailbox](docs/mailboxes.md). Outlook.com and Microsoft 365 are out of scope for now: official connectors exist for them. No hosting? See [Hosting Estafette for free](docs/free-hosting.md).

The details, installation by installation, are in [Tested with](docs/tested-with.md).

**Your host or agent is not listed?** [Become a beta tester](docs/beta.md): half an hour, no coding needed, and your test joins the table.

## Architecture

<p align="center"><img src="docs/images/architecture.png" alt="Architecture diagram: your AI agents connect to Estafette (OAuth 2.1), then send it requests (MCP). Estafette, on your hosting, reads and sorts your mailbox (IMAP) and saves drafts there (IMAP, SMTP) with your signature. Its watcher spots every new email (IMAP IDLE) and tells the agent (mail.received webhook). Passwords and settings stay in an encrypted vault. No third-party service sees your email." width="100%"></p>

- **Light PHP 8.2, no framework**: runs on virtually every shared host, shipped as a ready-to-use archive with its dependencies.
- **MCP over HTTP** (specification 2026-07-28) and built-in single-user **OAuth 2.1**, compatible with ChatGPT and claude.ai.
- **IMAP IDLE watcher** restarted every minute by cron, adapted to each host's limits. Signed events (Standard Webhooks).
- **SQLite**, secrets encrypted at rest.

Going further: [run it locally](docs/try-it.md), [server details](docs/remote.md), [alerts](docs/events.md) ([in Claude](docs/claude.md)), [security](SECURITY.md).

## License

[GNU AGPL-3.0](LICENSE). You are free to use, study, modify and share Estafette. If you distribute a modified version, or offer it to others as an online service, you must publish your changes under the same license.

The name "Estafette" and its logo are not covered by the license.
