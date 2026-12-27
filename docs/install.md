# Install Estafette

[Version française](install.fr.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

By the end of this guide you can ask your assistant to find a message and check its reply in Drafts. Have a test mailbox and access to your hosting ready. [See the walkthrough](first-steps.md).

**[Download RC10](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.10)**. Choose `estafette-1.0.0-rc.10.zip`, which includes dependencies. GitHub’s “Source code” downloads omit them. Use a test mailbox.

Setup in under 15 minutes is a validation target. Allow extra time for DNS and HTTPS. For a shared-hosting RC test, [build the ZIP locally](validation.md).

There are two ways to do it:

- **[Let your agent install it](#let-your-agent-install-it)**, if you already use Claude Code, Codex or a similar agent. It does the technical part, you keep your passwords to yourself.
- **[Install it yourself](#install-it-yourself)**, from your hosting control panel. Every step is explained.

Either way, you finish on Estafette's setup page, with your email address and its password.

## Before you start

Gather three things:

1. **Your email address and its password**, the one you type in your email app or webmail.
2. **Access to your hosting**: the login for your control panel (cPanel, Plesk or your host's own), or access to your server.
3. **A name for Estafette's address**, for example `estafette.example.com`. It is a subdomain of your site: it does not change the site itself.

Also check that your mailbox is supported. Mailboxes from your web host or your own mail server work. Orange, Free, SFR, La Poste, iCloud, Yahoo, GMX and Gmail work too, with a few settings: see [My mailbox](mailboxes.md). Outlook.com and Microsoft 365 do not work yet: use their official connectors.

## Let your agent install it

A coding agent such as Claude Code or Codex can read the repository's instructions and do the install for you. The repository has an [AGENTS.md](../AGENTS.md) file written for it.

### What you need

An agent that can act on your server. The simplest:

- **Claude Code** or **Codex** on your computer, with SSH access to your hosting. Most shared hosts offer it (o2switch, PlanetHoster, Infomaniak, OVH…), often under *SSH access* or *Terminal*. A VPS always has it.
- Without SSH, the agent can drive your host's control panel in your browser, if it is able to (Claude with the Chrome extension, for example). It is slower, but it works.

If your agent cannot do anything on the server, it will guide you step by step and you do the clicks yourself.

### The text to give your agent

Copy this text, replace what is in brackets and paste it into your agent:

```text
Install Estafette (https://github.com/charlydsly/estafette-mcp) on my server.
Follow the repository's AGENTS.md file, section "Installing Estafette for a user".
My hosting: [o2switch, OVH, a VPS…]. My site: [example.com].
I want to use the address [estafette.example.com].
Explain each step to me in simple words, and ask me before changing anything outside Estafette.
Never ask me for my mailbox password: I will type it myself on the setup page.
```

With Claude Code: open your terminal, type `claude`, then paste the text.

### What the agent does, what you do

The agent handles the technical part: it checks your hosting, puts the files in place, creates the subdomain and turns on https. Then it stops and gives you two things: the link to your setup page and a setup code.

You open that link, paste the code, then fill in the page yourself: see [Fill in the setup page](#fill-in-the-setup-page). The agent never sees your mailbox password or your Estafette password. If it asks for them, say no: it does not need them.

When you are done, tell the agent. It sets up the new email alerts, checks that everything answers and explains how to plug Estafette into ChatGPT or Claude.

## Install it yourself

### Where is your site?

| Your situation | Follow |
|---|---|
| You have web hosting with a control panel (cPanel, Plesk…). This is the most common case: o2switch, OVH, Infomaniak, PlanetHoster, Hostinger… | [On web hosting](#on-web-hosting) |
| You have a server of your own (a VPS) | [On a VPS](#on-a-vps) |
| You have no hosting | [Host Estafette for free](free-hosting.md) |
| You only want to try it on your computer, with Claude Desktop or Claude Code | [Try it on your computer](try-it.md) |

Not sure? Log in to your host's customer area: if it offers a *cPanel*, *Plesk* or *Manage hosting* button, you are in the first case.

### On web hosting

Menu names vary a little between hosts. Look for the closest one.

**1. Create the subdomain.** In the control panel, open *Domains* or *Subdomains*. Type the chosen name, for example `estafette.example.com`. In the *Document root* or *Folder* field, write `estafette/public`. This folder is separate from your site, which stays untouched.

**2. Turn on https.** Open *SSL/TLS Status*, *Let's Encrypt* or *SSL Certificates*, then issue the free certificate for the subdomain. Without the https padlock, ChatGPT and Claude refuse to connect. The certificate can take a few minutes to arrive.

**3. Check the PHP version.** Open *Select PHP Version*, *MultiPHP Manager* or *PHP Settings*, and pick 8.2 or newer for the subdomain. PHP is the language Estafette is written in; your host already provides it.

**4. Upload Estafette.** Download `estafette-x.y.z.zip` from the [latest release](https://github.com/charlydsly/estafette-mcp/releases). In the control panel, open the *File Manager* and go to your home folder, the one that contains `public_html`. Upload the zip there, then right-click and *Extract*. An `estafette` folder appears.

**5. Open the setup page.** In your browser, go to `https://estafette.example.com/setup` and follow [Fill in the setup page](#fill-in-the-setup-page).

**6. Optional alerts.** Schedule the command shown after setup every minute in *Cron Jobs*. Then [connect an event consumer](events.md).

### On a VPS

You need Docker and a subdomain that points to the server.

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp/docker
cp compose.example.yml compose.yml
# Edit compose.yml and replace estafette.example.com with your domain
${EDITOR:-vi} compose.yml
docker compose up -d --build
```

https is set up on its own. If another site already runs on the server (Nginx, Caddy, Apache…), ports 80 and 443 are taken: put Estafette behind it rather than stopping it.

Then open `https://estafette.example.com/setup` and follow [Fill in the setup page](#fill-in-the-setup-page). For new email alerts, add to the server's cron, once per minute: `cd /path/to/estafette-mcp/docker && docker compose exec -T --user www-data estafette php bin/estafette watch --quiet`. Replace the example path with your checkout’s absolute path.

## Fill in the setup page

RC10 has four steps after the initial checks.

1. **Setup code.** It proves the hosting is yours. If an agent did the install, it gave it to you. Otherwise, open `estafette/storage/setup-code.txt` in the file manager and copy its content. With Docker, run `docker compose exec --user www-data estafette php bin/estafette setup-code` from the directory containing `compose.yml`.
2. **Your mailbox.** Type the address and its password. Estafette finds the mailbox settings on its own. If it cannot, open *I want to set the servers myself* and copy what your host calls "incoming server" (IMAP) and "outgoing server" (SMTP). The connection is tested before anything is saved.
3. **Your Estafette password.** Choose a new one, at least 12 characters, different from the mailbox one. You type it once to authorize each agent.
4. By default, your assistant shows you the email and waits for your OK in chat. Reply in writing or use the button if your assistant offers one. You stay in the same conversation.

Review permissions and optionally add your name, HTML signature, language and time zone. Click **Install Estafette**. Copy the address into your assistant and authorize the connection. Open **Test the connection** and check the response against your mailbox. If permissions allow, verify the draft as well. The IMAP test does not check SMTP sending.

## Connect your agent

Use the address shown at the end of the setup. It ends with `/mcp`.

- **ChatGPT**: *Plugins*, **+**, **Add custom MCP server**, paste the address, choose **OAuth**.
- **Claude** (web, desktop, mobile): *Customize*, *Connectors*, **Add custom connector**, paste the address.
- **Claude Code**: `claude mcp add --transport http estafette https://estafette.example.com/mcp`, then `/mcp`.

The first time, an Estafette page opens: type your Estafette password and click **Allow**. You are set. Try for example: "What arrived in my mailbox since yesterday?"

For alerts, check whether your plan and client support [MCP subscriptions](events.md). For Claude, choose a [routine or channel](claude.md).

More technical details: [remote.md](remote.md).

## Troubleshooting

| What you see | What to do |
|---|---|
| A blank page or "error 500" | PHP is too old, or the zip was not fully extracted. Go over steps 3 and 4 again. |
| A security warning in the browser | The https certificate is not ready yet. Wait a few minutes, or issue it again (step 2). |
| "The mail server was not found automatically" | Search for "IMAP" in your host's help pages. It is often `mail.example.com`. |
| "The mailbox refused the connection" | Check the password by logging in to your webmail. After 10 failed tries, the page waits one hour. |
| ChatGPT or Claude cannot connect | Open `https://estafette.example.com/.well-known/oauth-protected-resource/mcp`: a short text should appear, with no security warning. |
| No alert when an email arrives | Open **Alerts** and check the last watcher signal. |

Still stuck? Open a [test report](https://github.com/charlydsly/estafette-mcp/issues/new/choose): it helps others too.

## Update

Back up `config.php` and `storage/` privately first (Docker volume at `/data`). On a writable ZIP installation with PHP ZipArchive, open **Settings → Updates**. Estafette verifies the download against its SHA-256 digest and keeps the previous code. Restoration covers code only. Check login, draft creation and the watcher after upgrading or restoring.

On Docker or a git copy, the page gives the command to run on the server. Without the button (read-only folder, PHP without zip), by hand: download the new zip and extract it over the `estafette` folder, keeping the `config.php` file and the `storage` folder. Your settings and connected agents stay in place. An agent can also do it for you: ask it to "update Estafette following AGENTS.md".

## Change your settings

Open `https://estafette.example.com/settings` and type your Estafette password. You find the connected agents (and can disconnect them), the access level, your name, your signature and the passwords.

Upgrading preserves existing permissions. If you required web approval, pending requests are cancelled without sending and sending remains disabled. Choose a mode under **Settings → Sending email**. Old previews are removed when the OAuth store opens.

If the previous version cannot enforce your new permissions, rollback from settings is blocked. To roll back, restore the previous code, configuration and storage together from the pre-upgrade backup. Isolate the mailbox first and check old requests, revoked connections and recent sends before reconnecting agents.

In the RC, review each agent’s access, [delivery rules](try-it.md#control-outgoing-mail) and diagnostics. Inspect the report before sharing.

In **Identity and signature**, type text or import HTML. Switching to simple text replaces formatting after confirmation. The local preview omits images and imported styles. Without JavaScript, use the HTML panel. Save before choosing **Test the saved signature**. Only confirm if you want to send a real email to your own address. SMTP acceptance does not prove receipt. Check your mailbox before retrying.

In **Alerts**, check the latest watcher signal and webhook subscriptions. Polling and the Claude Code channel can work without a webhook. Send yourself a distinctive message and check the notification in the agent. Check your mailbox directly after an interruption. In **Diagnostics**, start the IMAP test to check read-only access.

**Forgot your Estafette password?** On RC10, create an empty `estafette/storage/recovery-code.txt` in your hosting file manager. Reload `/settings`, reopen the file and enter its code on that page within an hour. The file is deleted on use. Never share this code. Existing agents remain connected.

On RC8 and earlier, use `php bin/estafette password` on the server. Remove any old `storage/reset-password.txt`, including before rolling back.

For a clean installation, use a separate directory and separate storage. Keep the original installation private and backed up.

## Glossary

- **AI agent**: an assistant such as ChatGPT or Claude. A *coding agent* (Claude Code, Codex) can also type commands on a computer or a server.
- **Cron (cron job)**: a command your hosting runs on its own at regular intervals. Estafette uses it to watch for new email.
- **File Manager**: the control panel tool that shows your hosting's files, like Finder or File Explorer.
- **https**: the secure version of a web address, the one with the padlock.
- **IMAP and SMTP**: the two standard ways to read (IMAP) and send (SMTP) email. Your email app already uses them.
- **MCP**: the common language that lets AI agents plug into tools. The address ending with `/mcp` is Estafette's socket.
- **PHP**: the language Estafette is written in. Almost every web host offers it.
- **SSH**: command-line access to your server. This is how a coding agent works.
- **Subdomain**: an address attached to your domain, such as `estafette.example.com` for `example.com`.
- **VPS**: a server rented just for you, which you manage yourself.
