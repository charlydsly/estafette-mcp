# Become a beta tester

[Version française](beta.fr.md)

Estafette runs today on two real installations: O2Switch shared hosting and a VPS with a Zimbra mailbox, with ChatGPT and Claude. That is a good start, but there are hundreds of web hosts and more and more AI agents. The only way to know where Estafette works is to install it, on your side.

If your email address is hosted by a web host or on your own server, and you use an AI agent, your test is valuable. Half an hour is enough, and you don't need to know how to code.

## Who we are looking for

| You have… | What your test tells us |
|---|---|
| A mailbox on **shared hosting** other than O2Switch (OVH, Infomaniak, Hostinger, PlanetHoster, LWS, Ionos…) | Whether the setup page finds your settings and the cron job fits within the host's limits |
| A **Plesk** panel or your host's own panel | Whether the install guide stays clear with other menu names |
| A **VPS** or your own mail server (Postfix and Dovecot, Mailcow, Mail-in-a-Box…) | Whether the Docker image and the watcher work with your server |
| **Le Chat**, **Grok**, **Claude Desktop**, **Claude Code** or another MCP client | Whether OAuth sign-in and the tools work with that agent |

Gmail and Microsoft 365 are not concerned: official connectors already exist for them.

## What you need

- A hosted email address, ideally **a mailbox created for the test** (most hosts include several). Estafette never deletes anything, but a test mailbox lets you try things without worry.
- Access to your hosting panel, or to your server.
- A free subdomain, for example `estafette.example.com`, over https.
- About 30 minutes.

## The test run

1. **Install the latest pre-release** by following the [installation guide](install.md). Note the time it took and where you hesitated.
2. **Connect your agent** with the address ending in `/mcp`, at the *Drafts* access level.
3. **Ask it a few simple tasks**, for example:
   - "Which folders does my mailbox have?"
   - "Show me the last five emails I received."
   - "Find the emails about invoices."
   - "Create an Estafette test folder and move the latest email into it."
   - "Draft a reply to the latest email saying I'll get back to them tomorrow."
4. **Open your mail app**: the draft should be in the Drafts folder, with your signature if you added one.
5. **Send yourself an email** from another address and see whether your agent is told. Today only ChatGPT receives these alerts; with another agent, just note what happens.

Nothing works? That is a useful result too. Note the message shown and the step where you got stuck.

## Send your report

Fill in the **[Test report](https://github.com/charlydsly/estafette-mcp/issues/new?template=test-report.yml)** form on GitHub (a free account is enough). It asks for your host, your mail server, your agent and what worked, in a few clicks.

If an agent installed Estafette for you, it can also write the report, or propose a fix for what went wrong (a host preset, a doc correction) as a pull request. It only does so if you agree, shows you the text first, and leaves out everything listed below.


## What must never appear in a report

Reports are public. Never include:

- a password, a setup code or a token;
- your real email address or your contacts' addresses (write `you@example.com`);
- the content of an email.

The address of your Estafette server is not needed either. If you find a security flaw, don't write it in a report: use [private reporting](https://github.com/charlydsly/estafette-mcp/security/advisories/new).

## What happens to your report

Every report is read. What works goes into the [Tested with](tested-with.md) table, with your GitHub handle if you wish. What doesn't work becomes a fix or a clarification in the guide, and you are told in the report when it ships.
