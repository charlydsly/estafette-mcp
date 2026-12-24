<p align="center"><img src="docs/images/banner.png" alt="Estafette" width="100%"></p>

[Français](README.fr.md) · [Install](docs/install.md) · [Documentation](docs/README.md) · [Changelog](CHANGELOG.md) · [Roadmap](ROADMAP.md)

# Let your assistant draft the reply. You have the final say.

> “Who’s waiting for a reply from me? Find the quote I received on Thursday and draft a reply asking for more time.”

**Estafette connects your mailbox to ChatGPT or Claude.** Ask as you would a colleague. Your assistant finds the conversation, sums up what matters and saves a reply **in your usual mail app’s Drafts folder**.

Open the draft on your phone, change a sentence and send it when you’re ready.

[Check my mailbox](docs/mailboxes.md) · [Try it step by step](docs/first-steps.md)

## From your request to your drafts

![You ask your assistant to request more time. Estafette saves the reply in Drafts for you to review and send.](docs/images/draft.svg)

## You choose who sends the email

By default, your assistant shows you the email and waits for your OK in chat. Reply in writing or use the button if your assistant offers one. You stay in the same conversation.

![The three sending modes in Estafette](docs/images/rules.png)

[Explore six key screens](docs/interface.md)

## Three ways to save time

| When… | Ask your assistant… |
|---|---|
| You’re back from a break | “Group this week’s requests by client. List deadlines and point me to the original emails.” |
| You need a figure | “Find the latest PDF quote and compare the total with last month’s.” |
| A meeting moves | “Go back to Thursday’s thread and draft a reply with the two new times I just gave you.” |

**Keep your address, your app and your routine.** Estafette is open source and runs on your hosting. You decide what each assistant can do, from reading only to sending under your rules. Revoke access at any time.

Your mail stays with your provider. Your assistant receives the information it accesses. [See how your data travels](#where-does-your-data-go)

**RC9 is under test.** The download below is still RC8. On RC8 and earlier, use `php bin/estafette password` on the server. Remove any old `storage/reset-password.txt`, including before rolling back.

> **[Download the 1.0.0-rc.8 prerelease](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.8)** · Choose `estafette-1.0.0-rc.8.zip`. Field testing is ongoing. Use a test mailbox.

## Choose an installation

| Your environment | Start here |
|---|---|
| Shared hosting with PHP 8.2+ | [Install the published ZIP](docs/install.md#on-web-hosting) without Composer. Expose only `public/` to the web. |
| VPS with Docker | [Build from the repository](docs/install.md#on-a-vps) and persist the `/data` volume. |
| Local Claude Desktop, Claude Code or IDE | [Use stdio](docs/try-it.md) without a public server. |
| Assisted setup with Codex or Claude Code | [Copy the instructions](docs/install.md#let-your-agent-install-it) and enter your passwords yourself. |

Check [mailbox requirements](docs/mailboxes.md) and [hosting options](docs/free-hosting.md). For remote access, open `/setup` over HTTPS, then give your agent the address ending in `/mcp`. Authorize the connection with your **Estafette** password. Never give an agent your mailbox password.

## Set permissions

| Mode | Who sends the email? |
|---|---|
| Drafts · `draft` | You do, from your mail app. |
| **Send with confirmation · `confirm`** (new installation default) | Your assistant after your OK in chat. |
| Send without confirmation · `send` | Your assistant can send directly within your limits. |

**Read only** (`read`) prevents all changes. For other modes, sorting and Trash are separate permissions.

In `/settings`, cap each OAuth connection within the global limit. You can force drafts for forwards or recipients outside an allowlist, including Bcc. No tool offers permanent deletion.

Your assistant collects your consent. Estafette checks that the message matches the preview but cannot verify your reply. To send each email yourself, choose **Drafts**. [Rules and retries](docs/try-it.md#control-outgoing-mail).

![From draft to delivery under your rules](docs/images/delivery.svg)

## What to ask for

Edited a draft on your phone between requests? If there is a conflict, ask your assistant to reread the latest version. When using `update_draft`, the previous draft moves to **Estafette Versions**.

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
