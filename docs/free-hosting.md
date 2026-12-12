# Hosting Estafette for free

[Français](free-hosting.fr.md)

Estafette has to run somewhere, on a machine reachable over https. If you have neither hosting nor a server, here are the free options that may fit. **None has been tested by the team yet**: they are leads for beta testers. If you try one, [send a report](beta.md).

## What Estafette needs

1. PHP 8.2 or later, or Docker.
2. A disk that keeps its files (settings and a small SQLite database).
3. A scheduled task every minute that may stay open about 15 minutes (the new email watcher, optional).
4. Permission to connect out to the mail ports **993** (reading), **465** and **587** (sending).
5. An **https** address, required by ChatGPT and Claude.

Many free offers fail on point 3 or 4. The `/setup` page checks point 4 and says so plainly.

## What may work

| Option | Credit card | Strengths | Pitfalls |
| --- | --- | --- | --- |
| **Oracle Cloud Always Free** | Yes | A real machine, free forever, European region possible, Docker | Oracle may reclaim a machine that stays almost idle for 7 days: switch the account to “Pay-As-You-Go” (still free within the limits). Ampere machines are often unavailable; the small AMD ones are enough. |
| **NAS (Synology…) or Raspberry Pi at home** | No | Free if you own the hardware, Docker | The https address goes through Tailscale Funnel (free, .ts.net address) or Cloudflare Tunnel (domain at Cloudflare). Depends on your home connection and power. |
| **Google Cloud e2-micro** | Yes | A machine free forever, ports 465 and 587 open | US regions only, 1 GB of memory. |
| **Alwaysdata Free** (experimental) | No | French host, PHP, https, tasks every minute: close to shared hosting, so the zip fits | 100 MB, non-commercial use. Ports 993/465/587 still to check. |
| **Fly.io** (experimental) | Yes | $5 of usage free each month, a Docker machine that never sleeps, a volume | Port 465 still to check. Beyond $5 it is paid. |

For comparison, the smallest paid server in Europe (Hetzner) costs about €5.50 a month before tax. For a beginner it is often simpler than Oracle: then follow the [VPS guide](install.md).

## What does not work

| Option | Why |
| --- | --- |
| Firebase | No PHP, no disk, no long task. |
| Cloudflare Workers or Pages | No PHP. (Cloudflare Tunnel does help for a machine at home.) |
| Render (free) | Blocks sending ports 465 and 587, sleeps, no disk. |
| Koyeb (free) | Sleeps after 1 hour without visits, no disk. |
| Railway (below Pro) | Blocks sending email. |
| InfinityFree and similar free shared hosts | Port 993 blocked, no scheduled task. |
| PythonAnywhere | No PHP. |
| Cloudflare Quick Tunnel (trycloudflare) | The address changes at every start. |

AWS and Azure offer trial credits limited to 6 or 12 months: not lasting free hosting.

## Sources

Checked on 2026-12-12: [Oracle Always Free](https://docs.oracle.com/en-us/iaas/Content/FreeTier/resourceref.htm), [Google Cloud free](https://docs.cloud.google.com/free) and [sending mail](https://docs.cloud.google.com/compute/docs/sending-mail), [Fly.io Free plan](https://docs.fly.io/about/free-plan), [Alwaysdata tasks](https://help.alwaysdata.com/en/docs/web-hosting/tasks/), [Tailscale Funnel](https://tailscale.com/docs/features/tailscale-funnel), [Render](https://render.com/changelog/free-web-services-will-no-longer-allow-outbound-traffic-to-smtp-ports), [Koyeb](https://www.koyeb.com/docs/run-and-scale/scale-to-zero), [Railway](https://docs.railway.com/networking/outbound-networking), [InfinityFree](https://forum.infinityfree.com/t/can-i-connect-to-other-servers-from-my-website-sockets-curl-and-apis/49348), [Firebase](https://firebase.google.com/docs/functions/quotas).
