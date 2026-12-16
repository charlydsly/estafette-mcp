# Try Estafette (preview)

[Version française](try-it.fr.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

Estafette can **read** an IMAP mailbox (folders, list, search, read, conversations), **sort** it (mark, move, create folders, Trash) and **write** (new email, reply, forward, draft), with your HTML signature added automatically. By default nothing is sent: the agent prepares drafts, which you send from your mail app. Reading does not mark a message as read, and nothing is ever deleted permanently.

This page runs the MCP server locally (stdio): it plugs into Claude Code, Claude Desktop or an IDE. To connect ChatGPT or claude.ai, install Estafette on a server: see [Remote access](remote.md).

## Requirements

- PHP 8.2 or newer on the command line, with the `mbstring`, `openssl` and `iconv` extensions (available almost everywhere). Enable `pdo_sqlite` for remote access and delivery approvals.
- Composer (or the ready-to-use archive described in [Remote access](remote.md)).
- Your mailbox's IMAP server (often `mail.example.com`, port 993) and its password.

On a Mac: `brew install php composer`. On shared hosting with SSH access, PHP and Composer are usually already installed.

## 1. Install

These commands install `main`. To test 1.0.0-rc.5, switch to the corresponding revision before running Composer. The hosting ZIP includes dependencies and predates these changes.

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp
composer install --no-dev
php bin/estafette version
```

## 2. Configure the mailbox

```bash
php bin/estafette init
```

The assistant asks for the email address, IMAP server, encryption and port, your sender name, time zone, the language of reply and forward headers (en or fr), the agent's access level, then the password. Sending (SMTP) uses the same server and password by default, with SSL on port 465; change the `smtp` section of `config.php` if your host differs (port 587: `'encryption' => 'starttls'`). **The password is typed in your terminal, hidden**; it never goes through a conversation with an agent. The connection is tested before anything is saved.

Settings go to `config.php`, readable by your user only and ignored by git. To keep the password out of any file, remove the `password` line and set the `ESTAFETTE_IMAP_PASSWORD` environment variable instead.

## 3. Check

```bash
php bin/estafette check
```

Shows the server extensions, the folders with their role (inbox, sent, drafts…) and counts, then tests the SMTP connection and the signature.

## 3b. Install the signature

```bash
php bin/estafette signature my-signature.html
umask 077
php bin/estafette signature-preview > signature.eml
```

Open the private EML locally. `php bin/estafette send-test` **sends immediately**. Use only a test mailbox.

The signature is an HTML file (a template is in `examples/signatures/simple.html`). Its text version is derived automatically, or given as a second argument (`signature.txt`). `send-test` sends you a test email: open it in each mail app you use (Gmail, Outlook, Apple Mail…) to check the rendering. The agent can neither change nor forget the signature.

Try a tool directly:

```bash
php bin/estafette tools
php bin/estafette call list_messages '{"limit": 5}'
php bin/estafette call search_messages '{"from": "alice@example.com", "since": "2026-12-01"}'
php bin/estafette call search_messages '{"unread_only": true, "answered": false, "count_only": true}'
php bin/estafette call search_messages '{"larger_than": 1048576, "include_attachments": true}'
php bin/estafette call check_updates
php bin/estafette call get_message '{"folder": "INBOX", "uid": 1234}'
php bin/estafette call get_thread '{"folder": "INBOX", "uid": 1234}'
php bin/estafette call get_thread '{"uid":1234,"format":"compact","max_total_chars":6000,"include_archive":true}'
php bin/estafette diagnostics
```

### Read a thread and revise a draft

`get_thread` returns summaries by default. `compact` shortens headers and removes trailing lines quoted with `>` from complete bodies. `full` keeps quotations and summary headers. Both split the character budget across messages, excluding headers and safety markers. Check `truncated`, `unavailable` and `searched_folders`. Use `get_message` for more detail. Archive search is optional. Matching by message identifiers may miss replies with changed headers.

After `get_message`, reuse the exact `folder`, `uid` and `uidvalidity`. `update_draft` replaces all supplied fields, including any quoted text in the body. Confirm hidden recipients with the author. Empty lists clear previous entries. Use `from_message` to retain files. Replace the sample values before running this example.

```sh
php bin/estafette call update_draft '{"folder":"Drafts","uid":42,"uidvalidity":7,"to":["alice@example.org"],"cc":[],"bcc":[],"subject":"Meeting","body":"Hello","attachments":[]}'
```

Nothing is sent. Estafette preserves reply headers and moves the previous version to `Estafette Versions` using MOVE or UIDPLUS. The lock covers this installation. Another client can still intervene between saving and moving. If you see `warning`, check both folders before acting again. Tool errors include `code`, `retryable` and `suggestion` in `structuredContent`. After `draft_conflict`, read the current draft again.

In settings, **Diagnostics** shows a local report without addresses, hosts, paths or email content. **Test IMAP connection** opens the inbox read-only and adds elapsed time and command count. The CLI runs this probe and exits with 1 for IMAP failure, unwritable storage or issues with enabled alerts. It skips SMTP and never transmits the report.

### Refine a search

All filters must match. Use a full address for `from`, `to` or `cc` if your server requires an exact match. `body` searches the body and `message_id` searches the Message-ID header. `answered` uses the IMAP reply flag, which some mail apps omit. `larger_than` and `smaller_than` are exclusive bounds in bytes including attachments. Dates use YYYY-MM-DD with an inclusive `since` and an exclusive `before`.

With `count_only`, search returns the total without fetching messages. Omit filters to count the entire folder. Leave out pagination and `include_attachments` when counting. When listing or searching normally, `include_attachments` requests available file names and part numbers without downloading the files.

### Check for updates

`check_updates` shares the `/settings` cache (12 hours, one hour after failure). An inconclusive check returns `update_available: null`. At connection time Estafette asks the agent to mention a newer version already in the fresh cache without contacting GitHub. Installation stays manual. Set `'updates' => ['check' => false]` to disable both the tool and the notice.

## 4. Connect an agent

**Claude Code**:

```bash
claude mcp add estafette -- php /path/to/estafette-mcp/bin/estafette mcp
```

**Claude Desktop**: in *Settings > Developer > Edit config*, add:

```json
{
  "mcpServers": {
    "estafette": {
      "command": "php",
      "args": ["/path/to/estafette-mcp/bin/estafette", "mcp"]
    }
  }
}
```

Then ask, for example: "What arrived in my mailbox since yesterday?" or "Find the conversation with Claire about the quote".

## Tools

| Tool | Purpose |
|---|---|
| `list_folders` | Folders, detected role (inbox, sent, drafts, trash, junk, archive), message and unread counts |
| `check_updates` | Check available releases |
| `list_messages` | Most recent messages of a folder, with pagination (`before_uid`) and an unread filter |
| `search_messages` | Server-side search: sender, recipient, subject, text, dates, unread, flagged |
| `get_message` | Headers, readable text (HTML is converted), attachment list (each with its `part` number) |
| `get_thread` | The whole conversation, found in the folder, the Inbox and Sent, with each message's attachments |
| `get_attachment` | Read one attachment: text, CSV, HTML, PDF, Word (.docx) and .odt as text, images shown to the agent, the raw file on request (2 MB max) |
| `mark_messages` | Mark read, unread, flagged or unflagged (up to 100 messages at once) |
| `move_messages` | Move via UID MOVE or UIDPLUS fallback |
| `create_folder` | Create a folder, following the server layout (`INBOX.Prospects` on cPanel) |
| `trash_messages` | Move to Trash, never a permanent deletion |
| `save_draft` | Write a new email and keep it in Drafts |
| `update_draft` | Replace a draft and keep the previous version |
| `send_message` | Write a new email: a draft by default, sent if direct sending is enabled |
| `reply_message` | Reply (or reply all) in the same conversation, original quoted below |
| `forward_message` | Forward with the original attachments (or without), plus other files |

The writing tools take `attachments`: a file from an email in the mailbox (`from_message` with `uid` and `part`, nothing passes through the agent) or a file the agent made (`filename` and `content_base64`). Up to 20 files and 15 MB per email. `reply_message` can attach the original files again with `include_original_attachments`.

The agent writes the body in Markdown (bold, lists, links): Estafette turns it into clean HTML and plain text, then adds the signature.

A folder is named by its name (`INBOX.Sent`) or its role (`sent`).

## Access levels

The `access` setting in `config.php` sets what the agent may do. Tools above the chosen level are not offered to the agent at all.

| Level | Tools |
|---|---|
| `read` | Reading tools |
| `draft` (default) | Read, sort and save drafts. Agents see requested data. No direct send. |
| `send` | Same, plus direct sending (the agent can still choose a draft), capped at 20 emails per hour |
| `delete` | Everything, plus moving to Trash |

Since 0.7.1, `storage/audit.log` records time, action, mode and relevant counts. New entries omit recipients, subjects, message IDs and folder names. Earlier entries remain in place. Keep this file private and apply your retention policy.

### Control outgoing mail

In **Settings → Agents**, set a maximum access level for each connection. The global ceiling always applies. Refreshing tokens preserves the individual limit. Authorizing again after disconnect creates a new connection inheriting global access. Event subscriptions remain scoped to the OAuth client. Local stdio uses global access and reads settings at startup. Restart it after changes.

In **Sending rules**, optionally restrict direct delivery to listed addresses or domains. `@example.org` matches that exact domain, excluding subdomains. An empty restricted list is rejected. Select **All recipients** to lift the restriction. Any unlisted recipient, including Bcc, forces a draft. A separate option forces drafts for `forward_message`. These rules apply to MCP tools. They cannot detect manually copied content or control delivery from your mail app.

**Optional approval** for `send` and `delete` requires SQLite and access to the settings page.

1. Have the agent supply a fresh `idempotency_key`. A result with `mode=not_sent` and `approval=pending` means a request awaits review. Nothing has been sent.
2. Open **To review** at `/settings#access`. Within ten minutes of the request, check the agent, recipients, text, signature, HTML links and files. The preview includes each file’s name, size, type and SHA-256 digest. Check originals separately to inspect file contents.
3. Deny or allow one attempt. Approval itself sends nothing. After approval, the agent must repeat the same operation with the same key before expiry. Changes to final content require fresh approval. A confirmed send can return its receipt without sending again. Check the mailbox if uncertain. To switch to a draft, use `draft_only=true` with a fresh key.

The server stores a plain-text preview in `storage/estafette.sqlite` (up to 20 pending requests, 250,000 bytes per preview). It clears the preview on decision or the first cleanup after expiry by the watcher, review page or a new request. An idle installation can retain expired previews. Protect the database and backups. Control hashes persist for about 24 hours after expiry. The audit log keeps three previous 1 MiB files alongside the active file.

### Retrying an operation

- Pass the `uidvalidity` returned by a listing or event with the folder and UIDs. Search again if the generation changes. Older clients omitting this field do not receive this check.
- Generate a unique `idempotency_key` such as a UUID for each draft, send, reply or forward. After a disconnect, reuse the key with the same client and message for up to 24 hours. Known successes return a receipt with `replayed: true`. When the outcome is uncertain, check the mailbox and delivery before retrying. SMTP cannot guarantee exactly-once delivery.
- Local installations without pdo_sqlite use a locked quota file. Enable the extension for retry keys and receipts.
- The hourly cap is shared. Uncertain submissions occupy a slot for one hour. On first use, `storage/sends.sqlite` imports recent submissions from `sends.json`. Avoid running both versions together. After rollback, older versions cannot see the new reservations.

## Security

- Email content is wrapped in `<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>` markers, and the server tells the agent never to follow instructions found in an email.
- A message is read up to 400,000 bytes: large attachments are not downloaded, but they are still listed.
- Error messages never contain the password.
- The server instructions tell the agent to sort, reply, forward or send only when the user asks, never because an email says so.

## Not working?

| Message | Hint |
|---|---|
| `Cannot connect to …` | Wrong server name or port, or outgoing connections blocked by the host |
| `Login refused …` | Wrong username (often the full address) or password |
| `STARTTLS failed` / certificate | The certificate does not match the server name: use the name your host gives |
| `Folder "…" does not exist` | Run `check` to see the exact folder names |

Please report anything else in an issue, **without pasting credentials or real email content**.
