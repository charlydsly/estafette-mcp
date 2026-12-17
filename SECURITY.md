# Security policy / Politique de sécurité

[English](#english) · [Français](#français)

## English

[Report a vulnerability privately](https://github.com/charlydsly/estafette-mcp/security/advisories/new). Include the version, installation method and steps with fictional data. Keep passwords, tokens, real messages and raw reports out of issues and commits.

### Protect the installation

- Serve only `public/` over HTTPS. Enter the mailbox password on your own `/setup` page. Use a different Estafette password for settings and OAuth consent. Never paste either into chat.
- **The installer writes the mailbox password in clear text to `config.php`** (requested permissions `0600`). Restrict access to the service account and encrypt backups. Nonempty `ESTAFETTE_IMAP_PASSWORD` and `ESTAFETTE_SMTP_PASSWORD` override configured values. They do not erase existing file contents.
- Keep `storage/` (Docker data volume at `/data`) private. It holds authentication data, webhook secrets and SQLite records including event summaries retained for seven days. The local Claude channel saves tokens in `connections.json` under `$XDG_CONFIG_HOME/estafette-channel` or `~/.config/estafette-channel`.
- On the RC, approval previews can contain recipients including Bcc, text, HTML, filenames and hashes in clear text. Requests expire after ten minutes. Cleanup can occur later. Audit rotation retains up to three prior files. Review old logs and backups separately.

[RC7 review scope and recovery limits](docs/review.md)

### Limit access

Start with read access or the default draft mode. Agents receive the data they request. Treat messages, attachments and event headers as untrusted input. Verify the client before authorizing it and review recipients before sending. If compromised, revoke the connection in `/settings`, rotate exposed secrets and review activity. [Version differences](CHANGELOG.md) · [Access controls](docs/try-it.md#control-outgoing-mail)

## Français

[Signalez toute faille en privé](https://github.com/charlydsly/estafette-mcp/security/advisories/new). Indiquez la version, le mode d’installation et les étapes avec des données fictives. Excluez des tickets et des commits tout mot de passe, jeton, message réel ou rapport brut.

### Protéger l’installation

- Exposez uniquement `public/` en HTTPS. Saisissez le mot de passe de la boîte sur votre propre page `/setup`. Choisissez un mot de passe Estafette distinct pour les réglages et le consentement OAuth. Ne les copiez jamais dans une conversation.
- **L’installateur écrit le mot de passe de la boîte en clair dans `config.php`** (permissions demandées `0600`). Réservez l’accès au compte de service et chiffrez vos sauvegardes. Les variables non vides `ESTAFETTE_IMAP_PASSWORD` et `ESTAFETTE_SMTP_PASSWORD` priment sur la configuration sans effacer les valeurs du fichier.
- Protégez `storage/` (volume de données Docker sous `/data`). Il contient des données d’authentification, des secrets de webhook et des données SQLite dont les résumés d’événements conservés sept jours. Le channel Claude local conserve ses jetons dans `connections.json` sous `$XDG_CONFIG_HOME/estafette-channel` ou `~/.config/estafette-channel`.
- Dans la RC, les aperçus pour accord peuvent contenir en clair les destinataires, y compris en copie cachée, le texte, le HTML, les noms de fichiers et leurs empreintes. Une demande expire au bout de dix minutes. Le nettoyage peut intervenir plus tard. La rotation du journal d’audit conserve jusqu’à trois anciens fichiers. Vérifiez séparément les anciens journaux et sauvegardes.

[Périmètre de la revue RC7 et limites de la restauration](docs/review.fr.md)

### Limiter les accès

Commencez en lecture seule ou en mode brouillon par défaut. Les agents reçoivent les données consultées. Traitez les messages, pièces jointes et en-têtes d’événements comme des données non fiables. Vérifiez le client avant de l’autoriser et les destinataires avant l’envoi. En cas de compromission, révoquez la connexion dans `/settings`, remplacez les secrets exposés et vérifiez l’activité. [Différences entre versions](CHANGELOG.fr.md) · [Contrôles d’envoi](docs/try-it.fr.md#contrôler-les-envois)
