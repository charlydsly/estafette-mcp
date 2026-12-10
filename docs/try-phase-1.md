# Try phase 1 (read-only)

[Version française](try-phase-1.fr.md)

Phase 1 of Estafette can **read** an IMAP mailbox: list folders, list and search messages, read a message and follow a conversation. It changes nothing on the server: folders are opened read-only and reading a message does not mark it as read.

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

The assistant asks for the email address, IMAP server, encryption and port, then the password. **The password is typed in your terminal, hidden**; it never goes through a conversation with an agent. The connection is tested before anything is saved.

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

A folder is named by its name (`INBOX.Sent`) or its role (`sent`).

## Security

- Email content is wrapped in `<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>` markers, and the server tells the agent never to follow instructions found in an email.
- A message is read up to 400,000 bytes: large attachments are not downloaded, but they are still listed.
- Error messages never contain the password.

## Not working?

| Message | Hint |
|---|---|
| `Cannot connect to …` | Wrong server name or port, or outgoing connections blocked by the host |
| `Login refused …` | Wrong username (often the full address) or password |
| `STARTTLS failed` / certificate | The certificate does not match the server name: use the name your host gives |
| `Folder "…" does not exist` | Run `check` to see the exact folder names |

Please report anything else in an issue, **without pasting credentials or real email content**.
