# New email events (preview)

[Version française](events.fr.md)

Estafette can tell your agent that an email arrived, so it can react without being asked: summarize it, prepare a reply, sort it. Estafette only reports the arrival. What happens next is decided by you and your agent.

It follows the official MCP Events extension (`io.modelcontextprotocol/events`), with one event, `mail.received`.

## How it works

1. A **watcher** (`php bin/estafette watch`) keeps an IMAP connection open with IDLE, so a new email is seen within seconds. Without IDLE on the server, it checks every 30 seconds.
2. Cron starts it **every minute**. A lock keeps a single copy running, and each run lasts about 14 minutes, so shared hosting stays happy.
3. Each new email becomes an event, kept for **7 days**. The watcher resumes each folder from its last stored UID. If a folder is unavailable, the others are still checked.
4. Events reach the agent in two ways:
   - **webhook**: Estafette sends a signed HTTPS request to the agent (Standard Webhooks, HMAC-SHA256). This is what ChatGPT uses.
   - **poll**: the agent asks for new events from time to time (`events/poll`).

Estafette commits each event, its queued deliveries and the folder cursor together. A lost acknowledgement can cause repeat webhook deliveries. Deduplicate using `eventId`. An unavailable folder is retried independently of the others.

If the server changes `UIDVALIDITY`, the old identifiers lose their meaning. The watcher resumes at the end of the folder to avoid triggering historical automations. For seven days, `php bin/estafette check` and `events` report the gap. Review messages around that time for missed notifications.

The event holds a short summary (sender, subject, date, folder, UID), not the body. The agent reads the email with `get_message` if it needs to. Sender and subject are written by third parties: agents must treat them as data, never as instructions.

## Set up the watcher

Add a cron job that runs every minute. In cPanel: *Cron Jobs*, "Once Per Minute", with this command:

```bash
/usr/local/bin/php /home/USER/estafette/bin/estafette watch --quiet
```

Use the command-line PHP 8.2 or newer that your host provides. Some hosts run `php` in cron as an old or CGI version: use the full path of the CLI binary. On o2switch, for example: `/opt/cpanel/ea-php83/root/usr/bin/php`.

On a VPS with Docker, run the same command in the container every minute (cron on the host, or a small scheduler container).

Then check:

```bash
php bin/estafette events     # watcher status, webhook subscriptions, last events
php bin/estafette check      # also shows the watcher status
```

## Monitor alerts for seven days

Run `php bin/estafette events --health` every minute from your monitoring system. Add `--require-webhook` if you expect at least one active subscription. Without this option, polling-only or Claude-only setups can be healthy.

The command prints one JSON line and exits with 0 when `ok` is true or 1 when it detects an issue. It reports counts and diagnostic codes, excluding folder names, addresses, URLs, subjects and raw errors. It does not contact the mailbox or any receiver.

- `never_started`, `heartbeat_invalid`, `folders_stale` or `imap_error` indicate startup, clock, polling or connection issues. Check cron and run `php bin/estafette events` locally. The monitoring threshold is 180 seconds.
- `webhook_overdue` means a delivery is over 180 seconds past its scheduled attempt. `webhook_failed` remains visible while a permanent failure is retained for an active subscription.
- Codes starting with `routine_` concern Claude configuration, startup or the last call.

For end-to-end validation use a dedicated test mailbox. Each day compare numbered test messages with received events, deduplicating by `eventId`. Include a planned interruption and recovery. A healthy report alone cannot prove every event arrived.

## Settings

In `config.php` (all optional):

```php
'events' => [
    'enabled' => true,              // false to switch events off
    'folders' => ['INBOX'],         // watched folders (the first one uses IDLE)
    'watch_seconds' => 840,         // length of one watcher run
],
```

## Connect your agent

- **ChatGPT**: events are available in Work chats on ChatGPT web, in the desktop app with Cloud selected, and with dots. After updating Estafette, rescan the plugin so ChatGPT sees the new event, then ask in a Work chat, for example: "Subscribe to new emails from Estafette and summarize each one for me." ChatGPT registers its webhook and renews it on its own.
- **Claude**: Claude does not receive MCP events yet. Estafette can start a Claude Code routine (claude.ai/code and the Claude app) or push alerts into Claude Code in your terminal through a channel: see [claude.md](claude.md).
- **Other clients**: any client that speaks the Events extension can poll (`events/poll`) or subscribe with a webhook (`events/subscribe`).

## Manage subscriptions

- `php bin/estafette events` lists the webhook subscriptions and the delivery counts.
- Disconnecting an agent (`php bin/estafette revoke`) also removes its subscriptions.
- A webhook subscription lasts at most 24 hours unless the agent renews it.

## Technical details

- Event `mail.received`, argument `folder` (one of the watched folders). Delivery modes: `poll` and `webhook`. Push (`events/stream`) is not offered: it needs a long-lived request that shared hosting cannot hold.
- Webhooks: endpoint verification by challenge before the first delivery, `webhook-id` equal to the event id, `X-MCP-Subscription-Id`, up to 5 attempts over about 17 minutes, no retry after `410` or `413`, HTTPS to public addresses only, no redirects.
- Cursors are opaque (`c` followed by a number). A webhook cursor never skips an event still waiting to be delivered.

## Recovering after an interruption

Check the last run and errors with `php bin/estafette events`. After an IMAP outage the watcher catches up with messages still in each folder. The first check and a UIDVALIDITY change establish a new baseline. Mail moved or deleted before a check can be missed.

Save the cursor after processing and deduplicate by `eventId`. After an interruption renew the subscription with this cursor to replay retained events, even beyond 100 messages. If `truncated` is `true`, check older mail with `search_messages`. Delivery can repeat when an acknowledgment is lost.
