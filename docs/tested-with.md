# Tested with

[Version française](tested-with.fr.md)

This table is filled in from real installations, one row per combination of hosting, mail server and agent. Tried another combination? [Become a beta tester](beta.md).

✅ works · ⚠️ works with caveats · ❌ does not work

| Hosting | Type | Mail server | Agent | Version | Result | Tested by |
|---|---|---|---|---|---|---|
| O2Switch | Shared, cPanel, zip archive | cPanel | ChatGPT (web and iPhone) | 0.4.0-alpha | ✅ Everything works, alerts included | maintainer, Dec. 2026 |
| O2Switch | Shared, cPanel, zip archive | cPanel | Claude (claude.ai) | 0.4.0-alpha | ✅ Everything works except alerts, which Claude does not handle yet | maintainer, Dec. 2026 |
| OVH | VPS Ubuntu 24.04, Docker | Zimbra | ChatGPT | 0.5.1-alpha | ✅ Everything works, alerts included | maintainer, Dec. 2026 |

## Not tested yet

We are looking first for:

- **Shared hosts**: OVH, Infomaniak, Hostinger, PlanetHoster, LWS, Ionos, and any Plesk panel.
- **Mail servers**: Postfix and Dovecot, Mailcow, Mail-in-a-Box, Stalwart.
- **Agents**: Le Chat, Grok, Claude Desktop, Claude Code, and any other MCP client with OAuth.
- **Alerts in Claude** (0.7.0-alpha): through a Claude Code routine or channel ([claude.md](claude.md)).

Out of scope: Gmail and Microsoft 365, which have their official connectors.
