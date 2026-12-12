# Estafette

**A self-hosted MCP connector that gives any AI agent full control of any hosted mailbox (IMAP/SMTP), with live events for every new email.**

[Lire en français](README.fr.md)

> **Status: pre-release ([latest version](https://github.com/charlydsly/estafette-mcp/releases)).** Phases 1 to 5 of the [roadmap](ROADMAP.md) are built and their exit criteria are being checked: Estafette can already read and sort any IMAP mailbox, and write drafts, replies and emails with your HTML signature, from a local agent (Claude Code, Claude Desktop) or, installed on a server, from ChatGPT and claude.ai over OAuth. It can also tell your agent when an email arrives ([docs/events.md](docs/events.md)). It is not ready for everyday use yet. To install it on your hosting: [docs/install.md](docs/install.md) (about 15 minutes, no coding, guided setup page in English or French). Developers: [docs/try-it.md](docs/try-it.md) (local) and [docs/remote.md](docs/remote.md) (server details).

---

## What it does

Estafette is a small server you install next to your own mailbox. It connects your mailbox to the AI agents you use (ChatGPT, Claude, Le Chat, Grok and any other MCP client) through a single URL.

- **Full mailbox control**: read, search, sort, move, flag, archive, reply, write.
- **Live events**: a `mail.received` event for every new email, following the official [MCP Events](https://modelcontextprotocol.io/extensions/events/overview) extension (webhook, poll and stream). What your agent does with it is entirely up to you.
- **Automatic HTML signature**: your signature is added to every email the agent writes.
- **Draft mode by default**: nothing is sent without your approval until you decide otherwise.
- **Your mailbox password never goes through a chat**: it is typed once, on the installation page of your own server.

## Who it is for

Anyone with an email address hosted by a web host (cPanel, Plesk, OVH, Infomaniak, Hostinger, O2Switch…) or on their own mail server. Gmail and Microsoft 365 are out of scope: official connectors already exist for them.

## Works with

| | Status |
|---|---|
| **Hosting**: shared hosting (cPanel, Plesk), VPS, cloud, local machine | Shared hosting and VPS validated first, others through beta testers |
| **Mail servers**: any standard IMAP/SMTP server over TLS | Tested on a shared host (cPanel) and a VPS (Zimbra), others through beta testers |
| **Agents**: ChatGPT, Claude | Tested for v1 |
| **Agents**: Le Chat, Grok, Muse and other MCP clients | Open to beta testers |

The "Tested with" table will be filled in from real installations. Want to help? See [Contributing](CONTRIBUTING.md).

## How it works

Step by step guide: [docs/install.md](docs/install.md).


1. **Install** Estafette on your hosting: upload an archive, use Docker, or ask your coding agent to follow [AGENTS.md](AGENTS.md).
2. **Open the setup page** on your own server and follow the five short steps: installation code, mailbox, what agents may do, Estafette password, signature. Server settings are detected automatically.
3. **Change anything later** in the settings page (`/settings`): agents, access level, signature, passwords, new email alerts.
4. **Add the MCP URL** to your agent and authorize it (OAuth 2.1).
5. **Use it**: "Sort the replies from this week into a Prospects folder", "Draft an answer to Claire proposing Thursday", "What arrived since last night?".

## Technical choices

- Light PHP 8.2, no framework: runs on virtually every shared host, shipped as a ready-to-use archive with its dependencies.
- MCP over HTTP (specification 2026-07-28), built-in single-user OAuth 2.1.
- IMAP IDLE listener restarted by cron, adapted to each host's limits.
- SQLite storage, secrets encrypted at rest.

## License

[GNU AGPL-3.0](LICENSE). You are free to use, study, modify and share Estafette. If you distribute a modified version, or offer it to others as an online service, you must publish your changes under the same license.

The name "Estafette" and its logo are not covered by the license.
