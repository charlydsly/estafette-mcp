# Accès à distance : ChatGPT, Claude et autres agents (préversion)

[English version](remote.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Vous avez terminé l’installation ? Gardez l’adresse de connexion affichée à la dernière étape. Vous allez la donner à votre assistant, choisir ses droits puis [vérifier le premier brouillon](first-steps.fr.md).

> Vous cherchez l'installation simple, pas à pas ? Lisez [install.fr.md](install.fr.md). Cette page donne les détails techniques.

**Choisissez votre version.** Le ZIP pour mutualisé (0.7.0-alpha) contient les dépendances. Prenez le fichier `estafette-…zip`. Les archives « Source code » de GitHub ne les contiennent pas. Docker construit depuis cette révision installe la 1.0.0-rc.7.1 avec les correctifs de fiabilité et les contrôles d’envoi ajoutés depuis. Utilisez une boîte de test.

Installé sur un serveur, Estafette donne à votre boîte mail une adresse MCP comme `https://estafette.example.com/mcp`. Vous la collez dans ChatGPT, claude.ai ou tout agent qui accepte les serveurs MCP distants. La première fois, l'agent ouvre une page d'Estafette où vous l'autorisez avec **votre mot de passe Estafette** (pas celui de la boîte mail). L'agent reçoit alors un jeton qui ne fonctionne que sur votre Estafette.

## Ce qu'il faut

- Un sous-domaine en https, par exemple `estafette.example.com`. Un sous-domaine dédié est le plus simple : tout se trouve alors à la racine, là où les agents le cherchent.
- PHP 8.2 ou plus récent avec les extensions `mbstring`, `openssl`, `iconv` et `pdo_sqlite` (présentes chez la plupart des hébergeurs).
- Les réglages IMAP et SMTP. Saisissez vous-même le mot de passe de la boîte sur votre page d’installation HTTPS.

## Option A : hébergement mutualisé (cPanel, par exemple o2switch)

1. **Sous-domaine** : dans cPanel, ouvrez *Domaines* (ou *Sous-domaines*) et créez `estafette.example.com` avec la racine `estafette/public` (en dehors de `public_html`).
2. **https** : vérifiez que le sous-domaine a un certificat (cPanel *État SSL/TLS*, AutoSSL ou Let's Encrypt). Attendez que `https://estafette.example.com` s'ouvre sans avertissement.
3. **Version de PHP** : dans *Sélectionner une version de PHP* ou *MultiPHP Manager*, choisissez 8.2 ou plus pour le sous-domaine et vérifiez que `pdo_sqlite` est activé.
4. **Fichiers** : téléchargez `estafette-x.y.z.zip` depuis les [versions publiées](https://github.com/charlydsly/estafette-mcp/releases), déposez-le dans votre dossier personnel avec le *Gestionnaire de fichiers* et décompressez-le. Vous obtenez un dossier `estafette/` dont le `public/` correspond à l'étape 1.
5. **Configuration sans terminal** : juste après la décompression, ouvrez `https://estafette.example.com/setup`. Renseignez les réglages de la boîte, l'adresse publique et un mot de passe Estafette (celui que vous taperez pour autoriser un agent). La connexion à la boîte est testée avant tout enregistrement, puis la page disparaît définitivement et affiche l'adresse à donner à votre agent. La page demande d'abord le code d'installation écrit dans `storage/setup-code.txt` (gestionnaire de fichiers, SFTP, ou `php bin/estafette setup-code`), pour que personne d'autre ne puisse installer Estafette à votre place.

   **Ou avec un terminal** : ouvrez le *Terminal* de cPanel (ou connectez-vous en SSH) et lancez :

   ```bash
   cd ~/estafette
   php bin/estafette init        # réglages de la boîte ; à la question de l'adresse https publique, répondez https://estafette.example.com
   php bin/estafette check       # teste IMAP, SMTP et l'accès à distance
   php bin/estafette password    # le mot de passe que vous taperez pour autoriser un agent
   php bin/estafette url         # l'adresse à donner à votre agent
   ```

   Si la commande `php` du terminal est trop ancienne, utilisez celle que nomme votre hébergeur, comme `/usr/local/bin/php82` ou `ea-php82`.

Le fichier `config.php` et le dossier `storage/` restent en dehors de la racine web et ne sont jamais servis.

## Option B : VPS ou cloud avec Docker

Sur un serveur avec Docker et un domaine qui pointe vers lui :

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp/docker
cp compose.example.yml compose.yml
# Dans compose.yml, remplacez estafette.example.com par votre domaine
${EDITOR:-vi} compose.yml
docker compose build
docker compose run --rm --user www-data estafette php bin/estafette init
docker compose run --rm --user www-data estafette php bin/estafette password
docker compose up -d
```

Caddy obtient seul le certificat https. La configuration et les données vivent dans le volume `estafette-data` (`/data` dans le conteneur).

## Connecter votre agent

L'adresse est celle qu'affiche `php bin/estafette url`, terminée par `/mcp`.

**ChatGPT** (mode développeur, selon votre abonnement) : ouvrez *Plugins*, choisissez **+**, puis **Add custom MCP server**. Saisissez un nom (Estafette), l'adresse, et choisissez l'authentification **OAuth**. Confirmez, créez le plugin, installez-le, puis utilisez-le dans une conversation. Les confirmations varient selon le client. Fixez les limites dans Estafette.

**Claude** (claude.ai, Desktop et mobile) : ouvrez *Personnaliser > Connecteurs*, choisissez **Ajouter un connecteur personnalisé**, saisissez l'adresse et validez. Si la fenêtre propose un choix de client OAuth, gardez **l'identité publiée de Claude**. Avec les offres Team et Enterprise, c'est un propriétaire qui l'ajoute dans *Paramètres de l'organisation > Connecteurs*.

**Claude Code** : `claude mcp add --transport http estafette https://estafette.example.com/mcp`, puis `/mcp` pour vous connecter.

Dans chaque cas, une page s'ouvre : elle indique quelle application demande l'accès, la boîte concernée et ce que l'agent pourra faire. Tapez votre mot de passe Estafette et choisissez **Autoriser**.

## Alertes « nouveau mail »

Pour que votre agent soit prévenu quand un mail arrive, ajoutez la tâche cron du veilleur : voir [events.fr.md](events.fr.md).

## Gérer les agents connectés

```bash
php bin/estafette connections        # qui est connecté
php bin/estafette revoke <id>        # déconnecter un agent
php bin/estafette revoke all         # tout déconnecter
php bin/estafette unlock             # après trop de mots de passe incorrects
```

Quand la dernière connexion d’un client OAuth est révoquée, Estafette supprime ses abonnements webhook, les livraisons en attente et les vérifications d’adresse. Cela vaut aussi pour `/revoke` et pour la déconnexion automatique en cas de réutilisation d’un jeton. Une requête déjà envoyée ne peut plus être rappelée. La commande `revoke all` invalide aussi les codes d’autorisation en attente.

Dans la RC, le niveau global plafonne chaque connexion. Réduisez les droits individuels dans **Réglages → Agents**. Après révocation, une nouvelle autorisation hérite du niveau global. Vérifiez-la à nouveau. Les abonnements aux événements appartiennent au client OAuth. [Règles d’envoi](try-it.fr.md#contrôler-les-envois).

## Sécurité

- L’installateur stocke le mot de passe de la boîte en clair dans `config.php`. Un mot de passe distinct, conservé sous forme de hachage, protège les réglages et le consentement OAuth.
- OAuth 2.1 avec PKCE, jetons liés à votre adresse Estafette, valables une heure et renouvelés automatiquement. Un jeton de renouvellement utilisé deux fois déconnecte l'agent (signe d'une copie).
- Cinq mots de passe incorrects depuis la même adresse bloquent la page 15 minutes ; vingt en une heure la bloquent pour tout le monde jusqu'à `php bin/estafette unlock`.
- Les codes et les jetons OAuth sont hachés. Protégez le répertoire `storage/` et ses sauvegardes. La base SQLite contient aussi des résumés de mails et des secrets de signature des webhooks.
- Vérifiez le domaine et le client avant de donner votre accord. [Politique de sécurité](../SECURITY.md#français).

## Détails techniques

- Point d'accès MCP : `POST /mcp` (Streamable HTTP, protocole 2026-07-28, répond aussi aux clients 2025-03-26 à 2025-11-25). Sans état : pas de session, pas de flux SSE.
- Découverte : `/.well-known/oauth-protected-resource/mcp` (RFC 9728) et `/.well-known/oauth-authorization-server` (RFC 8414).
- Clients : Client ID Metadata Documents (`client_id_metadata_document_supported`) et enregistrement dynamique (`/register`). Les redirections locales (Claude Code) sont acceptées sur tout port.
- Émetteur renvoyé dans la réponse d'autorisation (RFC 9207), indicateurs de ressource (RFC 8707), révocation sur `/revoke` (RFC 7009).
