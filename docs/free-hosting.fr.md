# Héberger Estafette gratuitement

[English](free-hosting.md)

Estafette doit tourner quelque part, sur une machine joignable en https. Si vous n'avez ni hébergement ni serveur, voici les solutions gratuites qui peuvent convenir. **Aucune n'a encore été testée par l'équipe** : ce sont des pistes pour les bêta-testeurs. Si vous essayez, [envoyez un rapport](beta.fr.md).

## Ce qu'il faut à Estafette

1. PHP 8.2 ou plus, ou Docker.
2. Un disque qui garde ses fichiers (réglages et petite base SQLite).
3. Une tâche planifiée chaque minute qui peut rester ouverte environ 15 minutes (le veilleur des nouveaux mails, facultatif).
4. Le droit de se connecter vers les ports mail **993** (lecture), **465** et **587** (envoi).
5. Une adresse en **https**, exigée par ChatGPT et Claude.

Beaucoup d'offres gratuites échouent sur le point 3 ou 4. La page `/setup` vérifie le point 4 et le dit clairement.

## Ce qui peut marcher

| Solution | Carte bancaire | Points forts | Pièges |
| --- | --- | --- | --- |
| **Oracle Cloud Always Free** | Oui | Vraie machine gratuite à vie, région Europe possible, Docker | Oracle peut reprendre une machine trop peu utilisée sur 7 jours : passez le compte en « Pay-As-You-Go » (reste gratuit dans les limites). Les machines Ampere sont souvent indisponibles, les petites AMD suffisent. |
| **NAS (Synology…) ou Raspberry Pi à la maison** | Non | Gratuit si vous avez le matériel, Docker | L'adresse https passe par Tailscale Funnel (gratuit, adresse en .ts.net) ou Cloudflare Tunnel (nom de domaine chez Cloudflare). Dépend de votre box et de votre électricité. |
| **Google Cloud e2-micro** | Oui | Machine gratuite à vie, ports 465 et 587 ouverts | Régions des États-Unis seulement, 1 Go de mémoire. |
| **Alwaysdata Free** (expérimental) | Non | Hébergeur français, PHP, https, tâches à la minute : proche d'un mutualisé, donc compatible avec le zip | 100 Mo, usage non commercial. Ouverture des ports 993/465/587 à vérifier. |
| **Fly.io** (expérimental) | Oui | 5 $ d'usage offerts par mois, machine Docker qui ne s'endort pas, disque | Port 465 à vérifier. Au-delà de 5 $, c'est payant. |

Pour comparer, le plus petit serveur payant en Europe (Hetzner) coûte environ 5,50 € par mois hors taxes. Pour un débutant, c'est souvent plus simple qu'Oracle : suivez alors le [guide VPS](install.fr.md).

## Ce qui ne marche pas

| Solution | Pourquoi |
| --- | --- |
| Firebase | Pas de PHP, pas de disque, pas de tâche longue. |
| Cloudflare Workers ou Pages | Pas de PHP. (Cloudflare Tunnel, lui, sert bien pour une machine à la maison.) |
| Render (gratuit) | Bloque les ports d'envoi 465 et 587, s'endort, pas de disque. |
| Koyeb (gratuit) | S'endort après 1 h sans visite, pas de disque. |
| Railway (hors offre Pro) | Bloque l'envoi de mails. |
| InfinityFree et hébergeurs mutualisés gratuits du même genre | Port 993 bloqué, pas de tâche planifiée. |
| PythonAnywhere | Pas de PHP. |
| Cloudflare Quick Tunnel (trycloudflare) | L'adresse change à chaque démarrage. |

AWS et Azure offrent des crédits d'essai, limités à 6 ou 12 mois : ce n'est pas un hébergement gratuit durable.

## Sources

Vérifiées le 12/12/2026 : [Oracle Always Free](https://docs.oracle.com/en-us/iaas/Content/FreeTier/resourceref.htm), [Google Cloud free](https://docs.cloud.google.com/free) et [envoi de mail](https://docs.cloud.google.com/compute/docs/sending-mail), [Fly.io Free plan](https://docs.fly.io/about/free-plan), [Alwaysdata tâches](https://help.alwaysdata.com/en/docs/web-hosting/tasks/), [Tailscale Funnel](https://tailscale.com/docs/features/tailscale-funnel), [Render](https://render.com/changelog/free-web-services-will-no-longer-allow-outbound-traffic-to-smtp-ports), [Koyeb](https://www.koyeb.com/docs/run-and-scale/scale-to-zero), [Railway](https://docs.railway.com/networking/outbound-networking), [InfinityFree](https://forum.infinityfree.com/t/can-i-connect-to-other-servers-from-my-website-sockets-curl-and-apis/49348), [Firebase](https://firebase.google.com/docs/functions/quotas).
