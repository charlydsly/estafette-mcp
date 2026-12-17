# Remote access: ChatGPT, Claude and other agents (preview)

[Version française](remote.fr.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

Finished setup? Keep the connection address from the final step handy. You’ll give it to your assistant, choose its permissions and [check your first draft](first-steps.md).

> Looking for the simple, step by step installation? Read [install.md](install.md). This page gives the technical details.

**Choose a version first.** The hosted ZIP (0.7.0-alpha) includes dependencies. Select the `estafette-…zip` asset. GitHub’s “Source code” downloads omit them. Building Docker from this revision gives you 1.0.0-rc.7.1, including later reliability fixes and delivery controls. Use a test mailbox.

Installed on a server, Estafette gives your mailbox an MCP address such as `https://estafette.example.com/mcp`. You paste it into ChatGPT, claude.ai or any agent that supports remote MCP servers. The first time, the agent opens an Estafette page where you approve it with **your Estafette password** (not your mailbox password). The agent then receives a token that only works on your Estafette.

## What you need

- A subdomain with https, for example `estafette.example.com`. A dedicated subdomain is the simplest: everything then sits at the root, where agents look for it.
- PHP 8.2 or newer with the `mbstring`, `openssl`, `iconv` and `pdo_sqlite` extensions (standard on most hosts).
- IMAP and SMTP settings. Enter the mailbox password yourself on your HTTPS setup page.

## Option A: shared hosting (cPanel, for example o2switch)

1. **Subdomain**: in cPanel, open *Domains* (or *Subdomains*) and create `estafette.example.com` with the document root `estafette/public` (outside `public_html`).
2. **https**: make sure the subdomain has a certificate (cPanel *SSL/TLS Status*, AutoSSL or Let's Encrypt). Wait until `https://estafette.example.com` opens without a warning.
3. **PHP version**: in *Select PHP Version* or *MultiPHP Manager*, choose 8.2 or newer for the subdomain and check that `pdo_sqlite` is enabled.
4. **Files**: download `estafette-x.y.z.zip` from the [releases](https://github.com/charlydsly/estafette-mcp/releases), upload it to your home folder with the *File Manager* and extract it. You get an `estafette/` folder whose `public/` matches step 1.
5. **Configuration without a terminal**: right after extracting, open `https://estafette.example.com/setup`. Fill in the mailbox settings, the public address and an Estafette password (the one you will type to approve an agent). The mailbox connection is tested before anything is saved, then the page disappears for good and shows the address to give your agent. The page first asks for the installation code written in `storage/setup-code.txt` (file manager, SFTP, or `php bin/estafette setup-code`), so nobody else can install Estafette in your place.

   **Or with a terminal**: open cPanel's *Terminal* (or connect over SSH) and run:

   ```bash
   cd ~/estafette
   php bin/estafette init        # mailbox settings; answer the "public https address" question with https://estafette.example.com
   php bin/estafette check       # tests IMAP, SMTP and remote access
   php bin/estafette password    # the password you will type to approve an agent
   php bin/estafette url         # the address to give your agent
   ```

   If the terminal command is `php` in an older version, use the one your host names, such as `/usr/local/bin/php82` or `ea-php82`.

The `config.php` file and the `storage/` folder stay outside the web root and are never served.

## Option B: VPS or cloud with Docker

On a server with Docker and a domain pointing to it:

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp/docker
cp compose.example.yml compose.yml
# Edit compose.yml and replace estafette.example.com with your domain
${EDITOR:-vi} compose.yml
docker compose build
docker compose run --rm --user www-data estafette php bin/estafette init
docker compose run --rm --user www-data estafette php bin/estafette password
docker compose up -d
```

Caddy gets the https certificate on its own. The configuration and the data live in the `estafette-data` volume (`/data` in the container).

## Connect your agent

The address is the one shown by `php bin/estafette url`, ending in `/mcp`.

**ChatGPT** (developer mode, depending on your plan): open *Plugins*, select **+**, then **Add custom MCP server**. Enter a name (Estafette), the address, and choose **OAuth** authentication. Confirm, create the plugin, install it, then use it in a conversation. Client confirmation prompts vary. Set limits in Estafette.

**Claude** (claude.ai, Desktop and mobile): open *Customize > Connectors*, select **Add custom connector**, enter the address and add it. If the dialog offers a choice of OAuth client, keep **Use Claude's published identity**. On Team and Enterprise plans, an Owner adds it in *Organization settings > Connectors*.

**Claude Code**: `claude mcp add --transport http estafette https://estafette.example.com/mcp`, then `/mcp` to sign in.

In each case a page opens: it shows which app is asking, the mailbox and what the agent will be allowed to do. Type your Estafette password and choose **Allow**.

## New email alerts

To let your agent know when an email arrives, add the watcher's cron job: see [events.md](events.md).

## Manage connected agents

```bash
php bin/estafette connections        # who is connected
php bin/estafette revoke <id>        # disconnect one agent
php bin/estafette revoke all         # disconnect everything
php bin/estafette unlock             # after too many wrong passwords
```

Revoking an OAuth client's last connection removes its webhook subscriptions, queued deliveries and endpoint verifications. This includes revocation through `/revoke` and automatic disconnection on token reuse. Requests already sent cannot be recalled. The `revoke all` command also invalidates pending authorization codes.

In the RC, global access caps every connection. Lower an individual limit in **Settings → Agents**. After revocation, a new authorization inherits global access. Check it again. Event subscriptions belong to the OAuth client. [Delivery rules](try-it.md#control-outgoing-mail).

## Security

- The installer stores the mailbox password in clear text in `config.php`. A separate hashed password protects settings and agent consent.
- OAuth 2.1 with PKCE, tokens bound to your Estafette address, valid one hour and renewed automatically. A renewal token that is used twice disconnects the agent (sign of a copy).
- Five wrong passwords from the same address block the page for 15 minutes; twenty in an hour block it for everyone until `php bin/estafette unlock`.
- OAuth codes and tokens are hashed. Protect `storage/` and its backups. The SQLite database also holds email summaries and webhook signing secrets.
- Check the domain and client before consenting. [Security policy](../SECURITY.md#english).

## Technical details

- MCP endpoint: `POST /mcp` (Streamable HTTP, protocol 2026-07-28, also answers 2025-03-26 to 2025-11-25 clients). Stateless: no session, no SSE stream.
- Discovery: `/.well-known/oauth-protected-resource/mcp` (RFC 9728) and `/.well-known/oauth-authorization-server` (RFC 8414).
- Clients: Client ID Metadata Documents (`client_id_metadata_document_supported`) and Dynamic Client Registration (`/register`). Loopback redirects (Claude Code) match on any port.
- Issuer returned in the authorization response (RFC 9207), resource indicators (RFC 8707), revocation at `/revoke` (RFC 7009).
