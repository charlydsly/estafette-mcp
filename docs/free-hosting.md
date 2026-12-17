# Choosing low-cost hosting

[Français](free-hosting.fr.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

Already have a website? Before paying for another plan, check whether your current host can run Estafette too.

For [local stdio](try-it.md), no public hosting is required. For remote access, check the following before signing up. Prices and restrictions change. These leads have not been tested by the team.

## What Estafette needs

1. PHP 8.2 or later, or Docker.
2. A disk that keeps its files (settings and a small SQLite database).
3. A scheduled task every minute that may stay open about 15 minutes (the new email watcher, optional).
4. Outbound IMAP (usually 993) and the SMTP port your provider uses (typically 465 or 587).
5. An **https** address, required by ChatGPT and Claude.

## What to verify

- **Alwaysdata or shared hosting** — Check private disk space, PHP extensions, cron and outgoing connections in `/setup`.
- **Oracle Cloud, Google Cloud or Fly.io** — Check region, persistent volumes, sleep, outbound traffic and charges after credits expire. Set a budget alert.
- **NAS or Raspberry Pi** — Plan for power failures and a stable HTTPS address. Check the privacy implications of a tunnel such as Tailscale Funnel or Cloudflare Tunnel.
- Avoid temporary URLs, ephemeral storage and services that block mail ports. After a restart, check settings, a draft and a test alert. [Report results](beta.md).

## Sources

Checked on 2026-12-12: [Oracle Always Free](https://docs.oracle.com/en-us/iaas/Content/FreeTier/resourceref.htm), [Google Cloud free](https://docs.cloud.google.com/free) and [sending mail](https://docs.cloud.google.com/compute/docs/sending-mail), [Fly.io Free plan](https://docs.fly.io/about/free-plan), [Alwaysdata tasks](https://help.alwaysdata.com/en/docs/web-hosting/tasks/), [Tailscale Funnel](https://tailscale.com/docs/features/tailscale-funnel), [Render](https://render.com/changelog/free-web-services-will-no-longer-allow-outbound-traffic-to-smtp-ports), [Koyeb](https://www.koyeb.com/docs/run-and-scale/scale-to-zero), [Railway](https://docs.railway.com/networking/outbound-networking), [InfinityFree](https://forum.infinityfree.com/t/can-i-connect-to-other-servers-from-my-website-sockets-curl-and-apis/49348), [Firebase](https://firebase.google.com/docs/functions/quotas).
