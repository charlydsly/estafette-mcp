# Ma boîte mail

[English](mailboxes.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

**Puis-je garder mon adresse ?** Oui, si votre fournisseur permet à une application de lire et d’envoyer des mails avec les accès décrits ci-dessous. Cherchez d’abord son nom dans cette page.

Vérifiez que votre offre autorise l’authentification par mot de passe en IMAP et SMTP. Activez les deux protocoles et utilisez un mot de passe d’application si besoin. Testez les serveurs proposés par `/setup`.

Les fiches marquées **à tester** viennent des pages d'aide des fournisseurs mais n'ont pas encore été validées avec Estafette. Si vous essayez, [envoyez un rapport](beta.fr.md) : la fiche passera dans le tableau [« Testé avec »](tested-with.fr.md).

## En bref

| Fournisseur | Ça marche ? | Ce qu'il faut |
| --- | --- | --- |
| Boîte sur votre nom de domaine (O2Switch, OVH, Ionos, Hostinger, Infomaniak, Gandi…) | Oui, testé sur O2Switch et Zimbra | Le mot de passe de la boîte |
| Orange (orange.fr, wanadoo.fr) | À tester | Le mot de passe, ou un mot de passe d'application |
| Free (free.fr) | À tester | Le mot de passe de l'adresse mail |
| SFR (sfr.fr, neuf.fr…) | À tester | Le mot de passe |
| Bouygues Telecom (bbox.fr) | À tester | Le mot de passe de l'espace client |
| La Poste (laposte.net) | À tester | Le mot de passe, IMAP activé |
| iCloud | À tester | Un mot de passe d'application |
| Yahoo, AOL | À tester | Un mot de passe d'application |
| GMX | À tester | IMAP activé dans les réglages |
| Gmail | À tester | Un mot de passe d'application |
| Outlook.com, Hotmail, Live | Non, pas encore | Utilisez le connecteur officiel de Claude ou ChatGPT |
| Microsoft 365 (entreprise) | Non | Connecteur officiel, activé par votre administrateur |
| Proton Mail | Seulement sur un VPS, avec Proton Mail Bridge | Une offre Proton payante |
| Tuta | Non | Tuta ne propose pas d'IMAP |
| Zoho Mail gratuit | Non | L'IMAP est réservé aux offres payantes |
| Fastmail | Inutile | Fastmail a son propre connecteur officiel |

## Orange

- Serveurs : `imap.orange.fr` port 993, `smtp.orange.fr` port 465.
- Le mot de passe habituel marche encore. Si vous avez créé un **mot de passe d'application** dans l'Espace client Orange, c'est celui-là qu'il faut : une fois créé, l'ancien ne marche plus dans les logiciels.
- Après une alerte de sécurité, Orange coupe parfois l'accès IMAP. Le message « mot de passe refusé » apparaît alors même avec le bon mot de passe : réactivez l'accès depuis l'aide Orange.
- Le SMTP d'Orange n'envoie que depuis une adresse Orange, et refuse les envois à plus de 80 destinataires environ.

## Free

- Serveurs : `imap.free.fr` port 993, `smtp.free.fr` port 465 (ou 587).
- Le mot de passe est celui de l'adresse mail, pas celui du compte abonné.
- L'envoi depuis l'extérieur du réseau Free peut demander d'activer le « SMTP authentifié » dans la console abonné (option récente, à confirmer).
- Une boîte restée longtemps sans connexion peut être désactivée.

## SFR

- Serveurs : `imap.sfr.fr` port 993, `smtp.sfr.fr` port 465.
- Les adresses 06/07…@sfr.fr disparaissent à la résiliation. Une boîte sans connexion pendant 12 mois est supprimée.

## Bouygues Telecom

- Serveurs : `imap.bbox.fr` port 993, `smtp.bbox.fr` port 465.
- Le mot de passe est celui de l'espace client.

## La Poste

- Serveurs : `imap.laposte.net` port 993, `smtp.laposte.net` port 465.
- L'accès IMAP peut devoir être activé dans les paramètres de la boîte laposte.net.

## iCloud

- Serveurs : `imap.mail.me.com` port 993, `smtp.mail.me.com` port 587.
- **Mot de passe d'application obligatoire** : sur appleid.apple.com, Connexion et sécurité, Mots de passe pour app.
- Si l'adresse complète est refusée comme identifiant IMAP, ouvrez « Réglages des serveurs » et mettez seulement la partie avant le @.

## Yahoo et AOL

- Serveurs : `imap.mail.yahoo.com` / `smtp.mail.yahoo.com`, `imap.aol.com` / `smtp.aol.com`, ports 993 et 465.
- **Mot de passe d'application obligatoire** : Paramètres du compte, Sécurité, Générer un mot de passe d'application.

## GMX

- Serveurs : `imap.gmx.fr` et `mail.gmx.fr` (`.com` ou `.net` selon votre adresse), ports 993 et 465.
- L'IMAP est **désactivé par défaut** : Paramètres, POP3 & IMAP. GMX le recoupe après une longue période sans usage.

## Gmail

- Serveurs : `imap.gmail.com` port 993, `smtp.gmail.com` port 465.
- Il faut la validation en deux étapes puis un **mot de passe d'application** (myaccount.google.com, Sécurité). Google déconseille cette méthode, mais elle marche encore.
- Claude, ChatGPT et Le Chat ont un connecteur Gmail officiel. Estafette reste utile pour la signature HTML, le mode brouillon garanti, les alertes « nouveau mail » et les autres agents.

## Outlook.com, Hotmail et Microsoft 365

Depuis septembre 2024, Microsoft refuse les mots de passe pour l'IMAP sur Outlook.com et Hotmail. Il faudrait une connexion « Se connecter avec Microsoft », prévue pour une version suivante. En attendant, utilisez le connecteur Microsoft 365 de Claude (comptes personnels acceptés) ou l'app Outlook de ChatGPT.

## Proton Mail

Proton chiffre les mails et ne s'ouvre qu'à travers **Proton Mail Bridge**, réservé aux offres payantes. Bridge doit tourner sur la même machine qu'Estafette : c'est possible sur un VPS (mode `--cli`), impossible sur un hébergement mutualisé. Bridge utilise un certificat auto-signé, que la page `/setup` refuse aujourd'hui : cette piste reste **à tester**.

## Si ça ne marche pas

- **« Votre hébergement bloque les connexions vers les serveurs mail »** : le problème vient de l'hébergement d'Estafette, pas de la boîte. Certains hébergeurs gratuits ou mutualisés ferment le port 993. Voir [Héberger Estafette gratuitement](free-hosting.fr.md).
- **« Le serveur de votre boîte ne répond pas »** : le nom ou le port du serveur est faux.
- **« Votre boîte a refusé ce mot de passe »** : le mot de passe est faux, ou le fournisseur demande un mot de passe d'application.
