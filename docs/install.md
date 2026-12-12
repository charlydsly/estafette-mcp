# Install Estafette

[Version française](install.fr.md)

This guide is for people who do not code. It takes about 15 minutes. You need:

- your email address and its password (the one you type in your mail app);
- access to your hosting control panel (cPanel, Plesk or your host's own panel);
- a domain or subdomain you can use, for example `estafette.example.com`.

Estafette works with mailboxes hosted by a web host or on your own mail server. Orange, Free, SFR, La Poste, iCloud, Yahoo, GMX and Gmail work too: see [My mailbox](mailboxes.md) for what each one needs. Outlook.com and Microsoft 365 are not supported yet: use their official connectors. No hosting? See [Hosting Estafette for free](free-hosting.md).

## Which path?

| Your hosting | Follow |
|---|---|
| Shared hosting with **cPanel** (o2switch, PlanetHoster, LWS…) | [Shared hosting](#shared-hosting-cpanel-plesk-or-similar) |
| Shared hosting with **Plesk** or your host's own panel (OVH, Infomaniak…) | [Shared hosting](#shared-hosting-cpanel-plesk-or-similar), with the menu names of your panel |
| A **VPS** or a cloud server | [VPS with Docker](#vps-or-cloud-with-docker) |
| Your **own computer**, for Claude Desktop or Claude Code only | [docs/try-it.md](try-it.md) |

## Shared hosting (cPanel, Plesk or similar)

Menu names vary between panels: look for the closest one.

1. **Create a subdomain** (about 2 minutes). Panel: *Domains* or *Subdomains*. Name: `estafette.example.com`. Document root (folder): `estafette/public`, outside `public_html`.
2. **Turn on https** (about 2 minutes). Panel: *SSL/TLS Status*, *Let's Encrypt* or *SSL certificates*. Issue a free certificate for the subdomain. ChatGPT and Claude only connect over https.
3. **Choose PHP 8.2 or newer** (1 minute). Panel: *Select PHP Version*, *MultiPHP Manager* or *PHP settings*. Check that the `pdo_sqlite` extension is enabled (it usually is).
4. **Upload Estafette** (about 3 minutes). Download `estafette-x.y.z.zip` from the [releases](https://github.com/charlydsly/estafette-mcp/releases). In the panel's *File Manager*, upload it to your home folder (the folder that contains `public_html`) and extract it. You get a folder named `estafette`.
5. **Open the setup page right away** (about 5 minutes): `https://estafette.example.com/setup`.
   - The first page checks your hosting. Fix what is marked ✗ before going on, then click **Start**. The setup then goes step by step, with the list of steps on the left.
   - **Installation code**: in the *File Manager*, open the file `estafette/storage/setup-code.txt` (it appears when you open the page) and copy the code into the first field. This proves the hosting is yours: nobody else can install Estafette in your place.
   - Enter your email address and its password. The mail servers are found automatically; if not, open *I want to set the servers myself* and enter what your host calls the "IMAP server" or "incoming server". The sending (SMTP) server is looked for next to it; if it lives elsewhere, enter it too.
   - Choose what agents may do with the slider (4 levels, each one adds to the previous). The recommended level, *read, sort and write drafts*, never sends anything on its own.
   - Choose an **Estafette password**: at least 12 characters, different from the mailbox one. You will type it to approve ChatGPT or Claude.
   - Optional: drop your signature's `.html` file, or paste its HTML code. Choose the language and time zone of your emails.
   - Click **Install Estafette**. The connection to your mailbox is tested before anything is saved. The last page gives the address to paste into your agent, with steps for ChatGPT, Claude and other agents. The setup page then locks for good; everything stays available in the settings (`/settings`).

   No file manager? If your host gives you a terminal, `php bin/estafette setup-code` shows the same code.
6. **Optional: new email alerts** (2 minutes). The last page (card *Get told about new email*) shows a command. Panel: *Cron Jobs*, "Once Per Minute", paste the command. See [events.md](events.md).
7. **Connect your agent**: see [Connect your agent](#connect-your-agent).

## VPS or cloud with Docker

You need Docker and a domain whose DNS points to the server.

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp/docker
cp compose.example.yml compose.yml      # replace estafette.example.com with your domain
docker compose up -d --build
```

Caddy gets the https certificate on its own. Then open `https://estafette.example.com/setup` and fill in the page as in step 5 above. The installation code: `docker compose exec estafette php bin/estafette setup-code`. For new email alerts, run `php bin/estafette watch --quiet` in the container every minute (cron on the host: `docker compose exec -T --user www-data estafette php bin/estafette watch --quiet`).

## Connect your agent

Use the address shown at the end of the setup, ending in `/mcp`.

- **ChatGPT**: *Plugins*, **+**, **Add custom MCP server**, paste the address, choose **OAuth**.
- **Claude** (claude.ai, Desktop, mobile): *Customize > Connectors*, **Add custom connector**, paste the address.
- **Claude Code**: `claude mcp add --transport http estafette https://estafette.example.com/mcp`, then `/mcp`.

The first time, the agent opens an Estafette page: type your Estafette password and approve. More details: [remote.md](remote.md).

## If something goes wrong

| What you see | What to do |
|---|---|
| The setup page shows an error 500 or a blank page | PHP is older than 8.2, or the files are incomplete. Check step 3, then extract the archive again. |
| "The mail server could not be found automatically" | Your host's help pages give the IMAP server (often `mail.your-domain`). Enter it in *Server settings*. |
| "The mailbox refused the connection" | Check the password in your mail app or webmail first. After 10 failures, the page waits an hour. |
| ChatGPT or Claude says it cannot connect | Open `https://estafette.example.com/.well-known/oauth-protected-resource/mcp`: it must show a short JSON text without a certificate warning. |
| No alert when an email arrives | Check the cron job, then run `php bin/estafette events` in a terminal if your host has one. |

## Update

Download the new archive and extract it over the `estafette` folder, keeping `config.php` and the `storage` folder. Your settings, signature and agent connections stay in place.

## Change your settings

Open `https://estafette.example.com/settings` and type your Estafette password. There you can see and disconnect your agents and change the access level, your name, your signature, the mailbox password and the Estafette password.

Forgot the Estafette password: in the file manager, create an empty file `reset-password.txt` in `estafette/storage`, then reload `/settings` within the hour.

To start again from scratch, delete `config.php` and the `storage` folder in the `estafette` folder, then open `/setup` again.
