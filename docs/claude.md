# New email alerts in Claude

[Version française](claude.fr.md)

Claude does not receive MCP events yet (December 2026): the Claude apps and claude.ai don't subscribe to the `mail.received` event the way ChatGPT does. Estafette offers two other ways to tell Claude that an email arrived. As always, Estafette only reports the arrival: what Claude does with it is written by you.

| Where you use Claude | Way | What you need |
|---|---|---|
| Claude Code on the web (claude.ai/code), and the Claude apps where your Claude Code sessions show | [Routine](#1-a-claude-code-routine) | A Pro, Max, Ultra, Team or Enterprise plan with Claude Code on the web. Nothing to install on your computer. |
| Claude Code in a terminal on your computer | [Channel](#2-a-claude-code-channel) | Node.js 20+ on your computer. Channels are a research preview. |
| claude.ai chats, Claude desktop and mobile chats | Not possible yet | Claude still uses the Estafette tools when you ask it to. |

Both need the watcher to run (the cron job of [events.md](events.md)).

## 1. A Claude Code routine

A [routine](https://code.claude.com/docs/en/routines) is a saved prompt that Claude runs in the cloud. Estafette starts it each time new email arrives, through the routine's API trigger, and gives it the list of new emails (sender, subject, folder, uid, never the body). Each run appears as a session at claude.ai/code and in the Claude app.

1. **Connect Estafette to Claude** if not done yet ([install.md](install.md#connect-your-agent)), so the routine can read the emails.
2. At [claude.ai/code/routines](https://claude.ai/code/routines), create a routine. Write in its prompt what you want done with new email, for example: "For each new email listed, read it with Estafette and write me a three-line summary. Do nothing else." Add the Estafette connector to it.
3. In the routine, *Add another trigger*, choose **API**, then *Generate token*. Copy the URL and the token (the token is shown only once).
4. In Estafette's `config.php`:

   ```php
   'events' => [
       'claude_routine' => [
           'url' => 'https://api.anthropic.com/v1/claude_code/routines/trig_…/fire',
           'token' => 'sk-ant-oat01-…',   // or leave out and set ESTAFETTE_CLAUDE_ROUTINE_TOKEN
       ],
   ],
   ```

   Keep `config.php` private (it already holds your settings): never share or commit it.
5. Check with `php bin/estafette routine-test`: it starts the routine once and prints the session link. Then `php bin/estafette events` shows the last call.

Good to know:

- Each run uses your Claude subscription like any Claude Code session. A routine accepts about 30 runs per hour, so Estafette groups emails: at most one run every 2 minutes (`'min_interval' => 120`, in seconds, 60 minimum), with up to 20 emails listed per run.
- In **Settings → Alerts**, an existing routine accepts watched folder names (`folders`), a local time window (`hours`, e.g. `22:00-06:00`), the minimum interval and level of detail (`detail`). Empty hours allow all day. Mail waits for the next window within the seven-day event retention period. The folder filter leaves other alerts unchanged.
- The `count` mode sends only the number of new messages to the routine. The default `headers` mode includes headers. The agent retains the read permissions of its connection.
- If a call fails, nothing is lost: the next attempt covers every email since the last success. After a refused token or a paused routine, Estafette waits an hour before trying again.
- Only `https://api.anthropic.com/v1/claude_code/routines/…/fire` addresses are accepted, so the token never goes anywhere else.
- The first run after you set it up starts from that moment: older email is not announced.

## 2. A Claude Code channel

A [channel](https://code.claude.com/docs/en/channels) pushes messages into a Claude Code session that is open in your terminal. The Estafette channel (in [`channel/`](../channel)) runs on your computer, asks your Estafette server for new email every 30 seconds and shows each one in the session as `<channel source="estafette" …>`.

1. Get the files: clone the repository (or download it), then in `channel/` run `npm install`.
2. Connect it to your Estafette server once:

   ```bash
   node /path/to/estafette-mcp/channel/estafette-channel.mjs login https://estafette.example.com/mcp
   ```

   Your browser opens the Estafette consent page: type your Estafette password. The connection is saved in `~/.config/estafette-channel/` (readable by you only).
3. Add it to Claude Code, with the Estafette tools so Claude can read the emails:

   ```bash
   claude mcp add --scope user estafette-channel -- node /path/to/estafette-mcp/channel/estafette-channel.mjs
   claude mcp add --scope user --transport http estafette https://estafette.example.com/mcp
   ```

4. Start Claude Code with the channel. During the research preview, channels that are not in Anthropic's list need the development flag:

   ```bash
   claude --dangerously-load-development-channels server:estafette-channel
   ```

   Then tell Claude what to do with new email, for example: "When an Estafette email arrives, summarize it in one line."

Good to know:

- The session must stay open: the channel only works while Claude Code runs. On Team and Enterprise plans an administrator must allow channels first.
- Settings (environment): `ESTAFETTE_FOLDER` (watched folder, default `INBOX`), `ESTAFETTE_POLL_SECONDS` (default 30, 15 minimum), `ESTAFETTE_URL` (when several servers are saved).
- `node estafette-channel.mjs status` shows the saved connection, `logout` forgets it. On the server, `php bin/estafette connections` lists it and `revoke` disconnects it.
- Restarting the channel resumes where it stopped: no email is announced twice, none is skipped (within the 7 days events are kept).
