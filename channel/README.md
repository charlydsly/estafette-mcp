# Estafette channel for Claude Code

[Français](README.fr.md) · [Full guide](../docs/claude.md) · [Documentation](../docs/README.md)

Use this guide to notify Claude Code of new mail on your computer. For an option that works with your computer off, see [Claude routines](../docs/claude.md).

This one-way [channel](https://code.claude.com/docs/en/channels-reference) polls `events/poll` via OAuth and reports `mail.received` in an open session. Set up the [watcher](../docs/events.md) first. Reading messages requires a separate MCP connection.

Use Node.js 20+ from the repository root on your computer. The hosting ZIP excludes this component. Replace the URL. Only load a development channel whose code you trust.

```bash
cd channel
npm ci
node estafette-channel.mjs login https://estafette.example.com/mcp
claude mcp add --scope user estafette-channel -- node "$PWD/estafette-channel.mjs"
claude --dangerously-load-development-channels server:estafette-channel
```

In `channel/`, run `node estafette-channel.mjs status` to check the connection. `node estafette-channel.mjs logout` removes the local credentials. Also revoke access in `/settings`.

Tests — `npm test`.

Only one poll runs at a time. When available, notification metadata includes `uidvalidity` to distinguish different generations of the same folder.
