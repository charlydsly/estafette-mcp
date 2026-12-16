# Try Estafette (preview)

[Version française](try-it.fr.md)

Estafette can **read** an IMAP mailbox (folders, list, search, read, conversations), **sort** it (mark, move, create folders, Trash) and **write** (new email, reply, forward, draft), with your HTML signature added automatically. By default nothing is sent: the agent prepares drafts, which you send from your mail app. Reading does not mark a message as read, and nothing is ever deleted permanently.

This page runs the MCP server locally (stdio): it plugs into Claude Code, Claude Desktop or an IDE. To connect ChatGPT or claude.ai, install Estafette on a server: see [Remote access](remote.md).

## Requirements

- PHP 8.2 or newer on the command line, with the `mbstring`, `openssl` and `iconv` extensions (available almost everywhere).
- Composer (or the ready-to-use archive described in [Remote access](remote.md)).
- Your mailbox's IMAP server (often `mail.your-domain.com`, port 993) and its password.

On a Mac: `brew install php composer`. On shared hosting with SSH access, PHP and Composer are usually already installed.

## 1. Install

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp
composer install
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
php bin/estafette send-test
```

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
```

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
| `move_messages` | Move to another folder (UID MOVE, never touching other messages) |
| `create_folder` | Create a folder, following the server layout (`INBOX.Prospects` on cPanel) |
| `trash_messages` | Move to Trash, never a permanent deletion |
| `save_draft` | Write a new email and keep it in Drafts |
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
| `read` | The 5 reading tools |
| `draft` (default) | Reading, sorting, and writing as drafts only: nothing leaves without you |
| `send` | Same, plus direct sending (the agent can still choose a draft), capped at 20 emails per hour |
| `delete` | Everything, plus moving to Trash |

Since 0.7.1, `storage/audit.log` records time, action, mode and relevant counts. New entries omit recipients, subjects, message IDs and folder names. Earlier entries remain in place. Keep this file private and apply your retention policy.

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
