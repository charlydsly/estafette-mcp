# Installer Estafette

[English version](install.md)

À la fin de ce guide, ChatGPT, Claude ou un autre agent IA pourra lire votre boîte mail, la trier et vous préparer des brouillons. Pas besoin de savoir coder. Comptez 15 minutes environ.

Il y a deux façons de faire :

- **[Laisser votre agent l'installer](#laisser-votre-agent-linstaller)**, si vous utilisez déjà Claude Code, Codex ou un agent du même genre. Il fait la partie technique, vous gardez la main sur vos mots de passe.
- **[L'installer vous-même](#linstaller-vous-même)**, avec le panneau de votre hébergeur. Chaque étape est expliquée.

Dans les deux cas, c'est vous qui terminez sur la page d'installation d'Estafette, avec votre adresse mail et son mot de passe.

## Avant de commencer

Rassemblez trois choses :

1. **Votre adresse mail et son mot de passe**, celui que vous tapez dans votre logiciel de messagerie ou votre webmail.
2. **L'accès à votre hébergement** : l'identifiant du panneau d'administration (cPanel, Plesk ou celui de votre hébergeur), ou l'accès à votre serveur.
3. **Un nom pour l'adresse d'Estafette**, par exemple `estafette.mon-domaine.fr`. C'est un sous-domaine de votre site : il ne change rien au site lui-même.

Vérifiez aussi que votre boîte est compatible. Les boîtes de votre hébergeur web ou de votre propre serveur marchent. Orange, Free, SFR, La Poste, iCloud, Yahoo, GMX et Gmail marchent aussi, avec quelques réglages : voir [Ma boîte mail](mailboxes.fr.md). Outlook.com et Microsoft 365 ne marchent pas encore : utilisez leurs connecteurs officiels.

## Laisser votre agent l'installer

Un agent de code comme Claude Code ou Codex sait lire les instructions du dépôt et faire l'installation à votre place. Le dépôt contient un fichier [AGENTS.md](../AGENTS.md) écrit pour lui.

### Ce qu'il faut

Un agent qui peut agir sur votre serveur. Le plus simple :

- **Claude Code** ou **Codex** sur votre ordinateur, avec un accès SSH à votre hébergement. La plupart des hébergeurs mutualisés le proposent (o2switch, PlanetHoster, Infomaniak, OVH…), souvent dans un menu *Accès SSH* ou *Terminal*. Un VPS l'a toujours.
- Sans SSH, l'agent peut piloter le panneau de votre hébergeur dans votre navigateur, s'il en a la possibilité (Claude avec l'extension Chrome, par exemple). C'est plus lent, mais ça marche.

Si votre agent ne peut rien faire sur le serveur, il vous guidera étape par étape et vous ferez les clics vous-même.

### Le texte à donner à votre agent

Copiez ce texte, remplacez ce qui est entre crochets et collez-le dans votre agent :

```text
Installe Estafette (https://github.com/charlydsly/estafette-mcp) sur mon serveur.
Suis le fichier AGENTS.md du dépôt, section « Installing Estafette for a user ».
Mon hébergement : [o2switch, OVH, un VPS…]. Mon site : [mon-domaine.fr].
Je veux utiliser l'adresse [estafette.mon-domaine.fr].
Explique-moi chaque étape simplement, et demande-moi avant de modifier quoi que ce soit en dehors d'Estafette.
Ne me demande jamais le mot de passe de ma boîte mail : je le taperai moi-même sur la page d'installation.
```

Avec Claude Code : ouvrez votre terminal, tapez `claude`, puis collez le texte.

### Ce que fait l'agent, ce que vous faites

L'agent s'occupe de la partie technique : il vérifie votre hébergement, dépose les fichiers, crée le sous-domaine et active le https. Puis il s'arrête et vous donne deux choses : le lien de votre page d'installation et un code d'installation.

Vous ouvrez ce lien, vous collez le code, puis vous remplissez la page vous-même : voir [Remplir la page d'installation](#remplir-la-page-dinstallation). L'agent ne voit donc jamais le mot de passe de votre boîte ni celui d'Estafette. S'il vous les demande, refusez : il n'en a pas besoin.

Quand vous avez fini, dites-le à l'agent. Il met en place les alertes « nouveau mail », vérifie que tout répond et vous explique comment brancher Estafette sur ChatGPT ou Claude.

## L'installer vous-même

### Où est votre site ?

| Votre situation | Suivez |
|---|---|
| Vous avez un hébergement web avec un panneau (cPanel, Plesk…). C'est le cas le plus courant : o2switch, OVH, Infomaniak, PlanetHoster, LWS, Hostinger… | [Sur un hébergement web](#sur-un-hébergement-web) |
| Vous avez un serveur à vous (un VPS) | [Sur un VPS](#sur-un-vps) |
| Vous n'avez pas d'hébergement | [Héberger Estafette gratuitement](free-hosting.fr.md) |
| Vous voulez seulement essayer sur votre ordinateur, avec Claude Desktop ou Claude Code | [Essayer sur votre ordinateur](try-it.fr.md) |

Vous ne savez pas ? Connectez-vous à l'espace client de votre hébergeur : s'il propose un bouton *cPanel*, *Plesk* ou *Gérer l'hébergement*, vous êtes dans le premier cas.

### Sur un hébergement web

Les noms des menus changent un peu d'un hébergeur à l'autre. Cherchez celui qui s'en approche le plus.

**1. Créez le sous-domaine.** Dans le panneau, ouvrez *Domaines* ou *Sous-domaines*. Tapez le nom choisi, par exemple `estafette.mon-domaine.fr`. Dans le champ *Racine* ou *Dossier*, écrivez `estafette/public`. Ce dossier est séparé de votre site, qui ne sera pas touché.

**2. Activez le https.** Ouvrez *État SSL/TLS*, *Let's Encrypt* ou *Certificats SSL*, puis générez le certificat gratuit du sous-domaine. Sans le cadenas du https, ChatGPT et Claude refusent de se connecter. Le certificat peut mettre quelques minutes à arriver.

**3. Vérifiez la version de PHP.** Ouvrez *Sélectionner une version de PHP*, *MultiPHP Manager* ou *Réglages PHP*, et choisissez 8.2 ou plus récent pour le sous-domaine. PHP est le langage dans lequel Estafette est écrit ; votre hébergeur le fournit déjà.

**4. Déposez Estafette.** Téléchargez le fichier `estafette-x.y.z.zip` de la [dernière version](https://github.com/charlydsly/estafette-mcp/releases). Dans le panneau, ouvrez le *Gestionnaire de fichiers* et allez dans votre dossier personnel, celui qui contient `public_html`. Envoyez-y le zip, puis faites clic droit et *Extraire*. Un dossier `estafette` apparaît.

**5. Ouvrez la page d'installation.** Dans votre navigateur, allez sur `https://estafette.mon-domaine.fr/setup` et suivez [Remplir la page d'installation](#remplir-la-page-dinstallation).

**6. Facultatif : soyez prévenu des nouveaux mails.** La dernière page de l'installation affiche une commande. Dans le panneau, ouvrez *Tâches Cron*, choisissez « Une fois par minute » et collez la commande. Votre agent sera alors averti dès qu'un mail arrive. Plus de détails : [events.fr.md](events.fr.md).

### Sur un VPS

Il vous faut Docker et un sous-domaine qui pointe vers le serveur.

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp/docker
cp compose.example.yml compose.yml      # remplacez estafette.example.com par votre adresse
docker compose up -d --build
```

Le https se met en place tout seul. Si un autre site tourne déjà sur le serveur (Nginx, Caddy, Apache…), les ports 80 et 443 sont pris : branchez Estafette derrière lui plutôt que de l'arrêter.

Ouvrez ensuite `https://estafette.mon-domaine.fr/setup` et suivez [Remplir la page d'installation](#remplir-la-page-dinstallation). Pour les alertes « nouveau mail », ajoutez au cron du serveur, une fois par minute : `docker compose exec -T --user www-data estafette php bin/estafette watch --quiet`.

## Remplir la page d'installation

La page vous guide en cinq courtes étapes, avec la liste à gauche.

1. **Vérification de l'hébergement.** Tout doit être coché. S'il y a une croix, la page dit quoi corriger. Cliquez ensuite sur **Commencer**.
2. **Code d'installation.** Il prouve que l'hébergement est bien à vous. Si un agent a fait l'installation, il vous l'a donné. Sinon, ouvrez le fichier `estafette/storage/setup-code.txt` dans le gestionnaire de fichiers et copiez son contenu.
3. **Votre boîte mail.** Tapez l'adresse et son mot de passe. Estafette trouve tout seul les réglages de la boîte. S'il n'y arrive pas, ouvrez *Je veux régler les serveurs moi-même* et recopiez ce que votre hébergeur appelle « serveur entrant » (IMAP) et « serveur sortant » (SMTP). La connexion est testée avant que quoi que ce soit soit enregistré.
4. **Ce que vos agents ont le droit de faire.** Le niveau recommandé, *lire, trier et préparer des brouillons*, n'envoie jamais rien tout seul : les brouillons vous attendent dans votre messagerie.
5. **Votre mot de passe Estafette.** Choisissez-en un nouveau, d'au moins 12 caractères, différent de celui de la boîte. Vous le taperez une fois pour autoriser chaque agent. Vous pouvez aussi ajouter votre signature mail (fichier `.html` ou code HTML collé), la langue et le fuseau horaire.

Cliquez sur **Installer Estafette**. La dernière page donne l'adresse à coller dans votre agent. La page d'installation se verrouille ensuite ; tout reste modifiable dans les réglages.

## Connecter votre agent

Utilisez l'adresse affichée à la fin de l'installation. Elle se termine par `/mcp`.

- **ChatGPT** : *Plugins*, **+**, **Add custom MCP server**, collez l'adresse, choisissez **OAuth**.
- **Claude** (site, application, mobile) : *Personnaliser*, *Connecteurs*, **Ajouter un connecteur personnalisé**, collez l'adresse.
- **Claude Code** : `claude mcp add --transport http estafette https://estafette.mon-domaine.fr/mcp`, puis `/mcp`.

La première fois, une page d'Estafette s'ouvre : tapez votre mot de passe Estafette et cliquez sur **Autoriser**. C'est prêt. Essayez par exemple : « Qu'est-ce qui est arrivé dans ma boîte depuis hier ? »

Alertes « nouveau mail » : ChatGPT s'abonne tout seul ([events.fr.md](events.fr.md)) ; pour Claude, voir [claude.fr.md](claude.fr.md).

Plus de détails techniques : [remote.fr.md](remote.fr.md).

## En cas de problème

| Ce que vous voyez | Que faire |
|---|---|
| Une page blanche ou « erreur 500 » | La version de PHP est trop ancienne, ou le zip n'a pas été entièrement extrait. Revoyez les étapes 3 et 4. |
| Une alerte de sécurité dans le navigateur | Le certificat https n'est pas encore prêt. Attendez quelques minutes, ou relancez sa création (étape 2). |
| « Le serveur mail n'a pas été trouvé automatiquement » | Cherchez « IMAP » dans l'aide de votre hébergeur. C'est souvent `mail.mon-domaine.fr`. |
| « La boîte a refusé la connexion » | Vérifiez le mot de passe en vous connectant à votre webmail. Après 10 essais ratés, la page attend une heure. |
| ChatGPT ou Claude n'arrive pas à se connecter | Ouvrez `https://estafette.mon-domaine.fr/.well-known/oauth-protected-resource/mcp` : un court texte doit s'afficher, sans alerte de sécurité. |
| Pas d'alerte quand un mail arrive | Vérifiez la tâche cron de l'étape 6. |

Toujours bloqué ? Ouvrez un [rapport de test](https://github.com/charlydsly/estafette-mcp/issues/new/choose) : ça aide aussi les autres.

## Mettre à jour

Ouvrez `/settings`, rubrique **Mises à jour**. Quand une nouvelle version existe, un avis l'annonce ; le bouton **Installer la version…** la télécharge depuis GitHub, vérifie son empreinte (SHA-256), garde une copie de la version actuelle et la remet en place si la nouvelle ne démarre pas. Vos réglages (`config.php`) et le dossier `storage` ne sont jamais touchés. Le bouton **Revenir à la version…** remet la précédente.

Sur Docker ou une copie git, la page donne la commande à lancer sur le serveur. Sans le bouton (dossier en lecture seule, PHP sans zip), à la main : téléchargez le nouveau zip et extrayez-le par-dessus le dossier `estafette`, en gardant le fichier `config.php` et le dossier `storage`. Vos réglages et vos agents connectés restent en place. Un agent peut aussi le faire pour vous : demandez-lui de « mettre à jour Estafette en suivant AGENTS.md ».

## Changer vos réglages

Ouvrez `https://estafette.mon-domaine.fr/settings` et tapez votre mot de passe Estafette. Vous y retrouvez les agents connectés (et pouvez les déconnecter), le niveau d'accès, votre nom, votre signature et les mots de passe.

Mot de passe Estafette oublié : dans le gestionnaire de fichiers, créez un fichier vide nommé `reset-password.txt` dans `estafette/storage`, puis rechargez `/settings` dans l'heure.

Pour tout recommencer : supprimez `config.php` et le dossier `storage` dans `estafette`, puis rouvrez `/setup`.

## Petit lexique

- **Agent IA** : un assistant comme ChatGPT ou Claude. Un *agent de code* (Claude Code, Codex) peut en plus taper des commandes sur un ordinateur ou un serveur.
- **Cron (tâche cron)** : une commande que l'hébergement lance tout seul à intervalle régulier. Estafette s'en sert pour surveiller l'arrivée des mails.
- **Gestionnaire de fichiers** : l'outil du panneau qui montre les fichiers de votre hébergement, comme le Finder ou l'Explorateur.
- **https** : la version sécurisée d'une adresse web, celle avec le cadenas.
- **IMAP et SMTP** : les deux façons standard de lire (IMAP) et d'envoyer (SMTP) des mails. Votre logiciel de messagerie les utilise déjà.
- **MCP** : le langage commun qui permet aux agents IA de se brancher sur des outils. L'adresse qui finit par `/mcp` est la prise d'Estafette.
- **PHP** : le langage dans lequel Estafette est écrit. Presque tous les hébergeurs web le proposent.
- **SSH** : un accès à votre serveur en ligne de commande. C'est par là qu'un agent de code travaille.
- **Sous-domaine** : une adresse rattachée à votre domaine, comme `estafette.mon-domaine.fr` pour `mon-domaine.fr`.
- **VPS** : un serveur loué rien que pour vous, que vous gérez vous-même.
