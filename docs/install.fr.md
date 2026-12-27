# Installer Estafette

[English version](install.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

À la fin de ce guide, vous pourrez demander à votre assistant de retrouver un message et vérifier sa réponse dans vos brouillons. Préparez une boîte de test et l’accès à votre hébergement. [Voir le résultat attendu](first-steps.fr.md).

**[Télécharger la RC10](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.10)**. Prenez `estafette-1.0.0-rc.10.zip`, qui contient les dépendances. Les archives « Source code » de GitHub ne les contiennent pas. Utilisez une boîte de test.

Une installation en moins de 15 minutes reste un objectif de validation. Prévoyez un délai supplémentaire pour le DNS et le HTTPS. Pour tester la RC sur mutualisé, [construisez le ZIP localement](validation.fr.md).

Il y a deux façons de faire :

- **[Laisser votre agent l'installer](#laisser-votre-agent-linstaller)**, si vous utilisez déjà Claude Code, Codex ou un agent du même genre. Il fait la partie technique, vous gardez la main sur vos mots de passe.
- **[L'installer vous-même](#linstaller-vous-même)**, avec le panneau de votre hébergeur. Chaque étape est expliquée.

Dans les deux cas, c'est vous qui terminez sur la page d'installation d'Estafette, avec votre adresse mail et son mot de passe.

## Avant de commencer

Rassemblez trois choses :

1. **Votre adresse mail et son mot de passe**, celui que vous tapez dans votre logiciel de messagerie ou votre webmail.
2. **L'accès à votre hébergement** : l'identifiant du panneau d'administration (cPanel, Plesk ou celui de votre hébergeur), ou l'accès à votre serveur.
3. **Un nom pour l'adresse d'Estafette**, par exemple `estafette.example.com`. C'est un sous-domaine de votre site : il ne change rien au site lui-même.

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
Mon hébergement : [o2switch, OVH, un VPS…]. Mon site : [example.com].
Je veux utiliser l'adresse [estafette.example.com].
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

**1. Créez le sous-domaine.** Dans le panneau, ouvrez *Domaines* ou *Sous-domaines*. Tapez le nom choisi, par exemple `estafette.example.com`. Dans le champ *Racine* ou *Dossier*, écrivez `estafette/public`. Ce dossier est séparé de votre site, qui ne sera pas touché.

**2. Activez le https.** Ouvrez *État SSL/TLS*, *Let's Encrypt* ou *Certificats SSL*, puis générez le certificat gratuit du sous-domaine. Sans le cadenas du https, ChatGPT et Claude refusent de se connecter. Le certificat peut mettre quelques minutes à arriver.

**3. Vérifiez la version de PHP.** Ouvrez *Sélectionner une version de PHP*, *MultiPHP Manager* ou *Réglages PHP*, et choisissez 8.2 ou plus récent pour le sous-domaine. PHP est le langage dans lequel Estafette est écrit ; votre hébergeur le fournit déjà.

**4. Déposez Estafette.** Téléchargez le fichier `estafette-x.y.z.zip` de la [dernière version](https://github.com/charlydsly/estafette-mcp/releases). Dans le panneau, ouvrez le *Gestionnaire de fichiers* et allez dans votre dossier personnel, celui qui contient `public_html`. Envoyez-y le zip, puis faites clic droit et *Extraire*. Un dossier `estafette` apparaît.

**5. Ouvrez la page d'installation.** Dans votre navigateur, allez sur `https://estafette.example.com/setup` et suivez [Remplir la page d'installation](#remplir-la-page-dinstallation).

**6. Alertes facultatives.** Dans *Tâches cron*, planifiez chaque minute la commande indiquée en fin d’installation. Puis [connectez un client aux événements](events.fr.md).

### Sur un VPS

Il vous faut Docker et un sous-domaine qui pointe vers le serveur.

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp/docker
cp compose.example.yml compose.yml
# Dans compose.yml, remplacez estafette.example.com par votre domaine
${EDITOR:-vi} compose.yml
docker compose up -d --build
```

Le https se met en place tout seul. Si un autre site tourne déjà sur le serveur (Nginx, Caddy, Apache…), les ports 80 et 443 sont pris : branchez Estafette derrière lui plutôt que de l'arrêter.

Ouvrez ensuite `https://estafette.example.com/setup` et suivez [Remplir la page d'installation](#remplir-la-page-dinstallation). Pour les alertes « nouveau mail », ajoutez au cron du serveur, une fois par minute : `cd /path/to/estafette-mcp/docker && docker compose exec -T --user www-data estafette php bin/estafette watch --quiet`. Adaptez le chemin absolu au répertoire de votre installation.

## Remplir la page d'installation

La RC10 propose quatre étapes après les vérifications de l’accueil.

1. **Code d'installation.** Il prouve que l'hébergement est bien à vous. Si un agent a fait l'installation, il vous l'a donné. Sinon, ouvrez le fichier `estafette/storage/setup-code.txt` dans le gestionnaire de fichiers et copiez son contenu. Sous Docker, lancez `docker compose exec --user www-data estafette php bin/estafette setup-code` depuis le dossier contenant `compose.yml`.
2. **Votre boîte mail.** Tapez l'adresse et son mot de passe. Estafette trouve tout seul les réglages de la boîte. S'il n'y arrive pas, ouvrez *Je veux régler les serveurs moi-même* et recopiez ce que votre hébergeur appelle « serveur entrant » (IMAP) et « serveur sortant » (SMTP). La connexion est testée avant que quoi que ce soit soit enregistré.
3. **Votre mot de passe Estafette.** Choisissez-en un nouveau, d'au moins 12 caractères, différent de celui de la boîte. Vous le taperez une fois pour autoriser chaque agent.
4. Par défaut, votre assistant vous montre le mail et attend votre accord dans la conversation. Répondez par écrit ou utilisez le bouton proposé par votre assistant. Vous restez dans la même conversation.

Au récapitulatif, vérifiez les droits. Vous pouvez ajouter votre nom, votre signature HTML, la langue et le fuseau horaire. Cliquez sur **Installer Estafette**. Copiez l’adresse dans votre assistant puis autorisez la connexion. Ouvrez **Tester la connexion** et comparez la réponse à votre boîte. Si le niveau choisi le permet, vérifiez aussi la présence du brouillon. Le test IMAP ne vérifie pas l’envoi SMTP.

## Connecter votre agent

Utilisez l'adresse affichée à la fin de l'installation. Elle se termine par `/mcp`.

- **ChatGPT** : *Plugins*, **+**, **Add custom MCP server**, collez l'adresse, choisissez **OAuth**.
- **Claude** (site, application, mobile) : *Personnaliser*, *Connecteurs*, **Ajouter un connecteur personnalisé**, collez l'adresse.
- **Claude Code** : `claude mcp add --transport http estafette https://estafette.example.com/mcp`, puis `/mcp`.

La première fois, une page d'Estafette s'ouvre : tapez votre mot de passe Estafette et cliquez sur **Autoriser**. C'est prêt. Essayez par exemple : « Qu'est-ce qui est arrivé dans ma boîte depuis hier ? »

Pour les alertes, vérifiez si votre offre et votre client permettent les [abonnements MCP](events.fr.md). Pour Claude, choisissez une [routine ou un channel](claude.fr.md).

Plus de détails techniques : [remote.fr.md](remote.fr.md).

## En cas de problème

| Ce que vous voyez | Que faire |
|---|---|
| Une page blanche ou « erreur 500 » | La version de PHP est trop ancienne, ou le zip n'a pas été entièrement extrait. Revoyez les étapes 3 et 4. |
| Une alerte de sécurité dans le navigateur | Le certificat https n'est pas encore prêt. Attendez quelques minutes, ou relancez sa création (étape 2). |
| « Le serveur mail n'a pas été trouvé automatiquement » | Cherchez « IMAP » dans l'aide de votre hébergeur. C'est souvent `mail.example.com`. |
| « La boîte a refusé la connexion » | Vérifiez le mot de passe en vous connectant à votre webmail. Après 10 essais ratés, la page attend une heure. |
| ChatGPT ou Claude n'arrive pas à se connecter | Ouvrez `https://estafette.example.com/.well-known/oauth-protected-resource/mcp` : un court texte doit s'afficher, sans alerte de sécurité. |
| Pas d'alerte quand un mail arrive | Ouvrez **Alertes** et vérifiez le dernier signal du veilleur. |

Toujours bloqué ? Ouvrez un [rapport de test](https://github.com/charlydsly/estafette-mcp/issues/new/choose) : ça aide aussi les autres.

## Mettre à jour

Sauvegardez d’abord `config.php` et `storage/` en lieu sûr (volume Docker sous `/data`). Sur une installation ZIP accessible en écriture avec ZipArchive, ouvrez **Réglages → Mises à jour**. Estafette vérifie l’empreinte SHA-256 du téléchargement et conserve le code précédent. La restauration couvre uniquement le code. Vérifiez la connexion, la création de brouillons et le veilleur après chaque mise à jour ou restauration.

Sur Docker ou une copie git, la page donne la commande à lancer sur le serveur. Sans le bouton (dossier en lecture seule, PHP sans zip), à la main : téléchargez le nouveau zip et extrayez-le par-dessus le dossier `estafette`, en gardant le fichier `config.php` et le dossier `storage`. Vos réglages et vos agents connectés restent en place. Un agent peut aussi le faire pour vous : demandez-lui de « mettre à jour Estafette en suivant AGENTS.md ».

## Changer vos réglages

Ouvrez `https://estafette.example.com/settings` et tapez votre mot de passe Estafette. Vous y retrouvez les agents connectés (et pouvez les déconnecter), le niveau d'accès, votre nom, votre signature et les mots de passe.

La mise à jour conserve les droits existants. Si vous exigiez une validation web, les demandes sont annulées sans envoi et l’envoi reste désactivé. Choisissez un mode dans **Réglages → Envoi des mails**. Les anciens aperçus sont supprimés à l’ouverture du stockage OAuth.

Si la version précédente ne peut pas appliquer vos nouveaux droits, le retour arrière depuis les réglages est bloqué. Pour revenir en arrière, restaurez ensemble le code, la configuration et le stockage sauvegardés avant la mise à jour. Isolez d’abord la boîte et vérifiez les anciennes demandes, les connexions révoquées et les envois récents avant de reconnecter vos agents.

Dans la RC, vérifiez les droits par agent, les [règles d’envoi](try-it.fr.md#contrôler-les-envois) et le diagnostic. Relisez le rapport avant partage.

Dans **Identité et signature**, saisissez le texte ou importez le HTML. Passer au texte simple remplace la mise en forme après confirmation. L’aperçu local ignore les images et les styles importés. Sans JavaScript, utilisez le volet HTML. Enregistrez avant de choisir **Tester la signature enregistrée**. Confirmez uniquement si vous souhaitez envoyer un vrai mail à votre propre adresse. Une acceptation SMTP ne prouve pas sa réception. Vérifiez la boîte avant de recommencer.

Dans **Alertes**, vérifiez le dernier signal du veilleur, puis les abonnements webhook. La relève et le canal Claude Code peuvent fonctionner sans webhook. Envoyez-vous un message identifiable et vérifiez sa notification dans l’agent. Après une interruption, consultez aussi directement la boîte. Dans **Diagnostic**, lancez le test IMAP pour vérifier l’accès en lecture seule.

**Mot de passe Estafette oublié ?** En RC10, créez un fichier vide `estafette/storage/recovery-code.txt` dans le gestionnaire de fichiers de votre hébergement. Rechargez `/settings`, rouvrez le fichier et saisissez son code sur cette page dans l’heure. Le fichier disparaît après utilisation. Ne partagez jamais ce code. Les agents existants restent connectés.

En RC8 et versions antérieures, utilisez `php bin/estafette password` sur le serveur. Supprimez tout ancien fichier `storage/reset-password.txt`, y compris avant un retour en arrière.

Pour repartir de zéro, utilisez un autre répertoire et un stockage distinct. Conservez une sauvegarde privée de l’installation initiale.

## Petit lexique

- **Agent IA** : un assistant comme ChatGPT ou Claude. Un *agent de code* (Claude Code, Codex) peut en plus taper des commandes sur un ordinateur ou un serveur.
- **Cron (tâche cron)** : une commande que l'hébergement lance tout seul à intervalle régulier. Estafette s'en sert pour surveiller l'arrivée des mails.
- **Gestionnaire de fichiers** : l'outil du panneau qui montre les fichiers de votre hébergement, comme le Finder ou l'Explorateur.
- **https** : la version sécurisée d'une adresse web, celle avec le cadenas.
- **IMAP et SMTP** : les deux façons standard de lire (IMAP) et d'envoyer (SMTP) des mails. Votre logiciel de messagerie les utilise déjà.
- **MCP** : le langage commun qui permet aux agents IA de se brancher sur des outils. L'adresse qui finit par `/mcp` est la prise d'Estafette.
- **PHP** : le langage dans lequel Estafette est écrit. Presque tous les hébergeurs web le proposent.
- **SSH** : un accès à votre serveur en ligne de commande. C'est par là qu'un agent de code travaille.
- **Sous-domaine** : une adresse rattachée à votre domaine, comme `estafette.example.com` pour `example.com`.
- **VPS** : un serveur loué rien que pour vous, que vous gérez vous-même.
