# Estafette

**Un connecteur MCP auto-hébergé qui donne à n'importe quel agent IA le contrôle complet de n'importe quelle boîte mail hébergée (IMAP/SMTP), avec des événements en direct à chaque nouveau mail.**

[Read in English](README.md)

> **Statut : préversion ([dernière version](https://github.com/charlydsly/estafette-mcp/releases)).** Les étapes 1 à 5 de la [feuille de route](ROADMAP.fr.md) sont construites et leurs critères sont en cours de vérification : Estafette sait déjà lire et trier n'importe quelle boîte IMAP, et rédiger brouillons, réponses et mails avec votre signature HTML, depuis un agent local (Claude Code, Claude Desktop) ou, installé sur un serveur, depuis ChatGPT et claude.ai via OAuth. Il peut aussi prévenir votre agent quand un mail arrive ([docs/events.fr.md](docs/events.fr.md)). Ce n'est pas encore prêt pour un usage quotidien. Pour l'installer sur votre hébergement : [docs/install.fr.md](docs/install.fr.md) (environ 15 minutes, sans coder, page d'installation guidée en français ou en anglais). Développeurs : [docs/try-it.fr.md](docs/try-it.fr.md) (en local) et [docs/remote.fr.md](docs/remote.fr.md) (détails serveur).

---

## Ce que ça fait

Estafette est un petit serveur que vous installez à côté de votre boîte mail. Il relie votre boîte aux agents IA que vous utilisez (ChatGPT, Claude, Le Chat, Grok et tout autre client MCP) avec une simple URL.

- **Contrôle complet de la boîte** : lire, chercher, trier, déplacer, marquer, archiver, répondre, rédiger.
- **Événements en direct** : un événement `mail.received` à chaque nouveau mail, selon l'extension officielle [MCP Events](https://modelcontextprotocol.io/extensions/events/overview) (webhook, relève et flux). Ce que votre agent en fait vous appartient entièrement.
- **Signature HTML automatique** : votre signature est ajoutée à chaque mail rédigé par l'agent.
- **Mode brouillon par défaut** : rien ne part sans votre validation, tant que vous n'en décidez pas autrement.
- **Le mot de passe de votre boîte ne passe jamais par une conversation** : il est saisi une seule fois, sur la page d'installation de votre propre serveur.

## Pour qui

Toute personne dont l'adresse mail est hébergée chez un hébergeur web (cPanel, Plesk, OVH, Infomaniak, Hostinger, O2Switch…) ou sur son propre serveur mail. Gmail et Microsoft 365 sont hors périmètre : des connecteurs officiels existent déjà.

## Compatibilité

| | Statut |
|---|---|
| **Hébergement** : mutualisé (cPanel, Plesk), VPS, cloud, machine locale | Mutualisé et VPS validés en premier, les autres via les bêta-testeurs |
| **Serveurs mail** : tout serveur IMAP/SMTP standard avec TLS | Testé sur un mutualisé (cPanel) et un VPS (Zimbra), les autres via les bêta-testeurs |
| **Agents** : ChatGPT, Claude | Testés pour la v1 |
| **Agents** : Le Chat, Grok, Muse et autres clients MCP | Ouverts aux bêta-testeurs |

Le tableau « Testé avec » sera rempli à partir d'installations réelles. Envie d'aider ? Voir [Contribuer](CONTRIBUTING.md).

## Comment ça marche

Guide pas à pas : [docs/install.fr.md](docs/install.fr.md).


1. **Installez** Estafette sur votre hébergement : en déposant une archive, avec Docker, ou en demandant à votre agent de code de suivre [AGENTS.md](AGENTS.md).
2. **Ouvrez la page d'installation** de votre propre serveur et suivez les cinq courtes étapes : code d'installation, boîte mail, ce que les agents peuvent faire, mot de passe Estafette, signature. Les réglages des serveurs sont détectés automatiquement.
3. **Modifiez tout plus tard** dans la page des réglages (`/settings`) : agents, niveau d'accès, signature, mots de passe, alertes « nouveau mail ».
4. **Ajoutez l'URL MCP** à votre agent et autorisez-le (OAuth 2.1).
5. **Utilisez-le** : « Classe les réponses de la semaine dans un dossier Prospects », « Prépare une réponse à Claire pour proposer jeudi », « Qu'est-ce qui est arrivé depuis hier soir ? ».

## Choix techniques

- PHP 8.2 léger, sans framework : fonctionne sur quasiment tous les mutualisés, livré en archive prête à l'emploi avec ses dépendances.
- MCP sur HTTP (spécification 2026-07-28), OAuth 2.1 mono-utilisateur intégré.
- Écoute IMAP IDLE relancée par cron, adaptée aux limites de chaque hébergeur.
- Stockage SQLite, secrets chiffrés au repos.

## Licence

[GNU AGPL-3.0](LICENSE). Vous êtes libre d'utiliser, d'étudier, de modifier et de partager Estafette. Si vous distribuez une version modifiée, ou la proposez à d'autres sous forme de service en ligne, vous devez publier vos modifications sous la même licence.

Le nom « Estafette » et son logo ne sont pas couverts par la licence.
