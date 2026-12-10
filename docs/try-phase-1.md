# Try phase 1 (reading and sorting)

[Version française](try-phase-1.fr.md)

Phase 1 of Estafette can **read** an IMAP mailbox (list folders, list and search messages, read a message, follow a conversation) and **sort** it (mark read, unread or flagged, move, create folders, move to Trash). Reading changes nothing: a message the agent reads is not marked as read. Nothing is ever deleted permanently.

At this stage the MCP server runs locally (stdio): it plugs into Claude Code, Claude Desktop or an IDE. Remote access for ChatGPT and claude.ai (HTTP + OAuth) comes in phase 3.

## Requirements

- PHP 8.2 or newer on the command line, with the `mbstring`, `openssl` and `iconv` extensions (available almost everywhere).
- Composer, during the preview (ready-to-use archives come with phase 3).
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

The assistant asks for the email address, IMAP server, encryption and port, time zone, the agent's access level, then the password. **The password is typed in your terminal, hidden**; it never goes through a conversation with an agent. The connection is tested before anything is saved.

Settings go to `config.php`, readable by your user only and ignored by git. To keep the password out of any file, remove the `password` line and set the `ESTAFETTE_IMAP_PASSWORD` environment variable instead.

## 3. Check

```bash
php bin/estafette check
```

Shows the server extensions and the folders, with their role (inbox, sent, drafts…) and counts.

Try a tool directly:

```bash
php bin/estafette tools
php bin/estafette call list_messages '{"limit": 5}'
php bin/estafette call search_messages '{"from": "example.com", "since": "2026-12-01"}'
php bin/estafette call get_message '{"folder": "INBOX", "uid": 1234}'
php bin/estafette call get_thread '{"folder": "INBOX", "uid": 1234}'
```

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
| `list_messages` | Most recent messages of a folder, with pagination (`before_uid`) and an unread filter |
| `search_messages` | Server-side search: sender, recipient, subject, text, dates, unread, flagged |
| `get_message` | Headers, readable text (HTML is converted), attachment list |
| `get_thread` | The whole conversation, found in the folder, the Inbox and Sent |
| `mark_messages` | Mark read, unread, flagged or unflagged (up to 100 messages at once) |
| `move_messages` | Move to another folder (UID MOVE, never touching other messages) |
| `create_folder` | Create a folder, following the server layout (`INBOX.Prospects` on cPanel) |
| `trash_messages` | Move to Trash, never a permanent deletion |

A folder is named by its name (`INBOX.Sent`) or its role (`sent`).

## Access levels

The `access` setting in `config.php` sets what the agent may do. Tools above the chosen level are not offered to the agent at all.

| Level | Tools |
|---|---|
| `read` | The 5 reading tools |
| `draft` (default) | Reading + mark, move, create folders (drafts come in phase 2) |
| `send` | Same, plus sending email in phase 2 |
| `delete` | Everything, plus moving to Trash |

Every action that changes the mailbox is written to `storage/audit.log` (time, action, folders, message uids), never any email content.

## Security

- Email content is wrapped in `<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>` markers, and the server tells the agent never to follow instructions found in an email.
- A message is read up to 400,000 bytes: large attachments are not downloaded, but they are still listed.
- Error messages never contain the password.
- The server instructions tell the agent to sort or move only when the user asks, never because an email says so.

## Not working?

| Message | Hint |
|---|---|
| `Cannot connect to …` | Wrong server name or port, or outgoing connections blocked by the host |
| `Login refused …` | Wrong username (often the full address) or password |
| `STARTTLS failed` / certificate | The certificate does not match the server name: use the name your host gives |
| `Folder "…" does not exist` | Run `check` to see the exact folder names |

Please report anything else in an issue, **without pasting credentials or real email content**.
