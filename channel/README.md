# Estafette channel for Claude Code

Pushes Estafette's new email alerts (`mail.received`) into a running Claude Code session, as a one-way [Claude Code channel](https://code.claude.com/docs/en/channels-reference). It polls your Estafette server (`events/poll`, OAuth like any other agent) and only reports arrivals.

Setup: [docs/claude.md](../docs/claude.md#2-a-claude-code-channel) · Français : [docs/claude.fr.md](../docs/claude.fr.md#2-un-channel-claude-code)

```bash
npm install
node estafette-channel.mjs login https://estafette.example.com/mcp
claude mcp add --scope user estafette-channel -- node "$PWD/estafette-channel.mjs"
claude --dangerously-load-development-channels server:estafette-channel
```

Tests: `npm test`.
