<p align="center"><img src="docs/images/banner.png" alt="Estafette" width="100%"></p>

[Français](README.fr.md) · [Install](docs/install.md) · [Documentation](docs/README.md) · [Changelog](CHANGELOG.md) · [Roadmap](ROADMAP.md)

# Use your mailbox with ChatGPT, Claude and other MCP agents

Estafette connects **one IMAP/SMTP mailbox** to your assistants. Install it on your own hosting and keep using your usual email app. By default, the agent writes drafts for you to review and send.

> **Which version will you install?** This revision contains **1.0.0-rc.6**. The [latest published ZIP](https://github.com/charlydsly/estafette-mcp/releases/tag/v0.7.0-alpha) is **0.7.0-alpha**. It predates the 0.7.1 fixes and the controls below. Use [source](docs/try-it.md) or [Docker](docs/install.md#on-a-vps) to try the candidate. Field validation is still in progress.

## Inside Estafette

![Overview with a pending request](docs/images/overview.png)

[Explore six key screens](docs/interface.md)

## Try a conversation

> Find the conversation about the quote, including archived messages. Summarize the open questions and draft a reply suggesting Thursday. Keep it in Drafts.

Open Drafts in your mail app. Ask the agent to change the date and keep the attachments. With `update_draft`, Estafette checks the draft version and moves the previous one to **Estafette Versions**. If you also edited it on your phone and a conflict occurs, have the agent read the latest version again.

![From a composed message to draft or delivery under your rules](docs/images/delivery.svg)

## Choose an installation

| Your environment | Start here |
|---|---|
| Shared hosting with PHP 8.2+ | [Install the published ZIP](docs/install.md#on-web-hosting) without Composer. Expose only `public/` to the web. |
| VPS with Docker | [Build from the repository](docs/install.md#on-a-vps) and persist the `/data` volume. |
| Local Claude Desktop, Claude Code or IDE | [Use stdio](docs/try-it.md) without a public server. |
| Assisted setup with Codex or Claude Code | [Copy the instructions](docs/install.md#let-your-agent-install-it) and enter your passwords yourself. |

Check [mailbox requirements](docs/mailboxes.md) and [hosting options](docs/free-hosting.md). For remote access, open `/setup` over HTTPS, then give your agent the address ending in `/mcp`. Authorize the connection with your **Estafette** password. Never give an agent your mailbox password.

## Set permissions

| Level | Read and search | Sort and draft | Send | Trash |
|---|:---:|:---:|:---:|:---:|
| `read` | ✓ | | | |
| **`draft`** (default) | ✓ | ✓ | | |
| `send` | ✓ | ✓ | ✓ | |
| `delete` | ✓ | ✓ | ✓ | ✓ |

In `/settings`, cap each OAuth connection within the global limit. You can force drafts for forwards or recipients outside an allowlist, including Bcc. No tool offers permanent deletion.

**Optional approval before sending.** Review the message at `/settings#access`. Approval permits one attempt within ten minutes of the request. The agent must repeat the same operation. Approval alone sends nothing. [Understand the rules and retries](docs/try-it.md#control-outgoing-mail).

## What to ask for

- **Read and organize** without marking messages as read. Search, count, move or follow a [compact thread](docs/try-it.md#read-a-thread-and-revise-a-draft).
- **Prepare mail** with your HTML signature. Inspect PDF, DOCX, ODT, text or image attachments and reuse a file already attached to an email.
- **Track arrivals** in watched folders. Enable the [watcher and MCP events](docs/events.md). For Claude, choose a [routine or channel](docs/claude.md).
- **Diagnose problems** in settings. Review the report before sharing. Compatible ZIP installations can also install a published update and restore the previous code.

## Where does your data go?

![Remote and local access, private storage and optional alerts](docs/images/flow.svg)

Your provider keeps the mailbox. Your agent receives the data its tools retrieve. Alerts may send headers to an external service. Protect `config.php`, `storage/` and backups. [Stored data and private reporting](SECURITY.md#english).

## Help validate the candidate

Check [results by version](docs/tested-with.md), the [RC protocol](docs/validation.md) and the [beta guide](docs/beta.md). See [Contributing](CONTRIBUTING.md#english) for feedback and corrections.

## License

[GNU AGPL-3.0](LICENSE). If you offer a modified version over a network, give its users access to the corresponding source under the license terms. The Estafette name and logo are excluded from this license.
