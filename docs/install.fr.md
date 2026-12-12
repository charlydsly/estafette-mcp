# Installer Estafette

[English version](install.md)

Ce guide s'adresse aux personnes qui ne codent pas. Comptez environ 15 minutes. Il vous faut :

- votre adresse mail et son mot de passe (celui que vous tapez dans votre logiciel de messagerie) ;
- l'accès au panneau de votre hébergement (cPanel, Plesk ou celui de votre hébergeur) ;
- un domaine ou un sous-domaine disponible, par exemple `estafette.example.com`.

Estafette fonctionne avec les boîtes hébergées chez un hébergeur web ou sur votre propre serveur mail. Orange, Free, SFR, La Poste, iCloud, Yahoo, GMX et Gmail marchent aussi : voir [Ma boîte mail](mailboxes.fr.md) pour ce qu'il faut à chacun. Outlook.com et Microsoft 365 ne sont pas encore pris en charge : utilisez leurs connecteurs officiels. Pas d'hébergement ? Voir [Héberger Estafette gratuitement](free-hosting.fr.md).

## Quel chemin suivre ?

| Votre hébergement | À suivre |
|---|---|
| Mutualisé avec **cPanel** (o2switch, PlanetHoster, LWS…) | [Hébergement mutualisé](#hébergement-mutualisé-cpanel-plesk-ou-équivalent) |
| Mutualisé avec **Plesk** ou le panneau de l'hébergeur (OVH, Infomaniak…) | [Hébergement mutualisé](#hébergement-mutualisé-cpanel-plesk-ou-équivalent), avec les noms de menu de votre panneau |
| Un **VPS** ou un serveur cloud | [VPS avec Docker](#vps-ou-cloud-avec-docker) |
| Votre **propre ordinateur**, pour Claude Desktop ou Claude Code seulement | [docs/try-it.fr.md](try-it.fr.md) |

## Hébergement mutualisé (cPanel, Plesk ou équivalent)

Les noms de menu changent d'un panneau à l'autre : cherchez le plus proche.

1. **Créez un sous-domaine** (2 minutes environ). Panneau : *Domaines* ou *Sous-domaines*. Nom : `estafette.example.com`. Racine (dossier) : `estafette/public`, en dehors de `public_html`.
2. **Activez le https** (2 minutes environ). Panneau : *État SSL/TLS*, *Let's Encrypt* ou *Certificats SSL*. Générez un certificat gratuit pour le sous-domaine. ChatGPT et Claude ne se connectent qu'en https.
3. **Choisissez PHP 8.2 ou plus** (1 minute). Panneau : *Sélectionner une version de PHP*, *MultiPHP Manager* ou *Réglages PHP*. Vérifiez que l'extension `pdo_sqlite` est activée (elle l'est en général).
4. **Déposez Estafette** (3 minutes environ). Téléchargez `estafette-x.y.z.zip` depuis les [versions publiées](https://github.com/charlydsly/estafette-mcp/releases). Dans le *Gestionnaire de fichiers* du panneau, déposez-le dans votre dossier personnel (celui qui contient `public_html`) et décompressez-le. Vous obtenez un dossier `estafette`.
5. **Ouvrez tout de suite la page d'installation** (5 minutes environ) : `https://estafette.example.com/setup`.
   - La première page vérifie votre hébergement. Corrigez ce qui est marqué ✗ avant de continuer, puis cliquez sur **Commencer**. L'installation se fait ensuite étape par étape, avec la liste des étapes à gauche.
   - **Code d'installation** : dans le *Gestionnaire de fichiers*, ouvrez le fichier `estafette/storage/setup-code.txt` (il apparaît quand vous ouvrez la page) et copiez le code dans le premier champ. Cela prouve que l'hébergement est à vous : personne d'autre ne peut installer Estafette à votre place.
   - Saisissez votre adresse mail et son mot de passe. Les serveurs mail sont trouvés automatiquement ; sinon, ouvrez *Je veux régler les serveurs moi-même* et indiquez ce que votre hébergeur appelle « serveur IMAP » ou « serveur entrant ». Le serveur d'envoi (SMTP) est cherché à côté ; s'il est ailleurs, indiquez-le aussi.
   - Choisissez ce que les agents ont le droit de faire avec le curseur (4 niveaux, chacun s'ajoute au précédent). Le niveau recommandé, *lire, trier et préparer des brouillons*, n'envoie jamais rien tout seul.
   - Choisissez un **mot de passe Estafette** : 12 caractères minimum, différent de celui de la boîte. Vous le taperez pour autoriser ChatGPT ou Claude.
   - Facultatif : déposez le fichier `.html` de votre signature, ou collez son code HTML. Choisissez la langue et le fuseau horaire de vos mails.
   - Cliquez sur **Installer Estafette**. La connexion à votre boîte est testée avant tout enregistrement. La dernière page donne l'adresse à coller dans votre agent, avec les étapes pour ChatGPT, Claude et les autres agents. La page d'installation se verrouille ensuite définitivement ; tout reste disponible dans les réglages (`/settings`).

   Pas de gestionnaire de fichiers ? Si votre hébergeur propose un terminal, `php bin/estafette setup-code` affiche le même code.
6. **Facultatif : alertes « nouveau mail »** (2 minutes). La dernière page (carte *Être prévenu des nouveaux mails*) affiche une commande. Panneau : *Tâches Cron*, « Une fois par minute », collez la commande. Voir [events.fr.md](events.fr.md).
7. **Connectez votre agent** : voir [Connecter votre agent](#connecter-votre-agent).

## VPS ou cloud avec Docker

Il vous faut Docker et un domaine dont le DNS pointe vers le serveur.

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp/docker
cp compose.example.yml compose.yml      # remplacez estafette.example.com par votre domaine
docker compose up -d --build
```

Caddy obtient le certificat https tout seul. Ouvrez ensuite `https://estafette.example.com/setup` et remplissez la page comme à l'étape 5 ci-dessus. Pour les alertes « nouveau mail », lancez `php bin/estafette watch --quiet` dans le conteneur chaque minute (cron de l'hôte : `docker compose exec -T --user www-data estafette php bin/estafette watch --quiet`).

## Connecter votre agent

Utilisez l'adresse affichée à la fin de l'installation, qui se termine par `/mcp`.

- **ChatGPT** : *Plugins*, **+**, **Add custom MCP server**, collez l'adresse, choisissez **OAuth**.
- **Claude** (claude.ai, Desktop, mobile) : *Personnaliser > Connecteurs*, **Ajouter un connecteur personnalisé**, collez l'adresse.
- **Claude Code** : `claude mcp add --transport http estafette https://estafette.example.com/mcp`, puis `/mcp`.

La première fois, l'agent ouvre une page d'Estafette : tapez votre mot de passe Estafette et autorisez. Plus de détails : [remote.fr.md](remote.fr.md).

## En cas de problème

| Ce que vous voyez | Que faire |
|---|---|
| La page d'installation affiche une erreur 500 ou une page blanche | PHP est plus ancien que 8.2, ou les fichiers sont incomplets. Revoyez l'étape 3, puis décompressez à nouveau l'archive. |
| « Le serveur mail n'a pas été trouvé automatiquement » | L'aide de votre hébergeur indique le serveur IMAP (souvent `mail.votre-domaine`). Saisissez-le dans *Réglages des serveurs*. |
| « La boîte a refusé la connexion » | Vérifiez d'abord le mot de passe dans votre messagerie ou votre webmail. Après 10 échecs, la page attend une heure. |
| ChatGPT ou Claude n'arrive pas à se connecter | Ouvrez `https://estafette.example.com/.well-known/oauth-protected-resource/mcp` : un court texte JSON doit s'afficher, sans alerte de certificat. |
| Pas d'alerte quand un mail arrive | Vérifiez la tâche cron, puis lancez `php bin/estafette events` dans un terminal si votre hébergeur en propose un. |

## Mettre à jour

Téléchargez la nouvelle archive et décompressez-la par-dessus le dossier `estafette`, en gardant `config.php` et le dossier `storage`. Vos réglages, votre signature et les connexions de vos agents restent en place.

## Changer vos réglages

Ouvrez `https://estafette.example.com/settings` et tapez votre mot de passe Estafette. Vous pouvez y voir et déconnecter vos agents, changer le niveau d'accès, votre nom, votre signature, le mot de passe de la boîte et le mot de passe Estafette.

Mot de passe Estafette oublié : dans le gestionnaire de fichiers, créez un fichier vide `reset-password.txt` dans `estafette/storage`, puis rechargez `/settings` dans l'heure qui suit.

Pour repartir de zéro, supprimez `config.php` et le dossier `storage` dans le dossier `estafette`, puis rouvrez `/setup`.
