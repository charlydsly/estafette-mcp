# Choisir un hébergement économique

[English](free-hosting.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Vous avez déjà un site web ? Avant de payer un deuxième hébergement, vérifiez si votre offre actuelle peut aussi accueillir Estafette.

En [stdio local](try-it.fr.md), aucun hébergement public n’est nécessaire. Pour un accès distant, vérifiez les points suivants avant de souscrire. Les tarifs et restrictions évoluent. L’équipe n’a pas testé ces pistes.

## Ce qu'il faut à Estafette

1. PHP 8.2 ou plus, ou Docker.
2. Un disque qui garde ses fichiers (réglages et petite base SQLite).
3. Une tâche planifiée chaque minute qui peut rester ouverte environ 15 minutes (le veilleur des nouveaux mails, facultatif).
4. Accès sortant au port IMAP (souvent 993) et au port SMTP de votre fournisseur (généralement 465 ou 587).
5. Une adresse en **https**, exigée par ChatGPT et Claude.

## Points à vérifier

- **Alwaysdata ou mutualisé** — Vérifiez l’espace privé, les extensions PHP, cron et les connexions sortantes dans `/setup`.
- **Oracle Cloud, Google Cloud ou Fly.io** — Vérifiez la région, les volumes persistants, la mise en veille, le trafic sortant et la facturation après épuisement des crédits. Activez une alerte budgétaire.
- **NAS ou Raspberry Pi** — Prévoyez les coupures de courant et une adresse HTTPS stable. Évaluez la confidentialité d’un tunnel comme Tailscale Funnel ou Cloudflare Tunnel.
- Évitez les adresses temporaires, le stockage éphémère et les offres qui bloquent les ports mail. Après redémarrage, vérifiez les réglages, un brouillon et une alerte témoin. [Partager les résultats](beta.fr.md).

## Sources

Vérifiées le 12/12/2026 : [Oracle Always Free](https://docs.oracle.com/en-us/iaas/Content/FreeTier/resourceref.htm), [Google Cloud free](https://docs.cloud.google.com/free) et [envoi de mail](https://docs.cloud.google.com/compute/docs/sending-mail), [Fly.io Free plan](https://docs.fly.io/about/free-plan), [Alwaysdata tâches](https://help.alwaysdata.com/en/docs/web-hosting/tasks/), [Tailscale Funnel](https://tailscale.com/docs/features/tailscale-funnel), [Render](https://render.com/changelog/free-web-services-will-no-longer-allow-outbound-traffic-to-smtp-ports), [Koyeb](https://www.koyeb.com/docs/run-and-scale/scale-to-zero), [Railway](https://docs.railway.com/networking/outbound-networking), [InfinityFree](https://forum.infinityfree.com/t/can-i-connect-to-other-servers-from-my-website-sockets-curl-and-apis/49348), [Firebase](https://firebase.google.com/docs/functions/quotas).
