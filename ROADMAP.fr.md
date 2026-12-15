# Feuille de route

[English version](ROADMAP.md)

Chaque étape livre quelque chose d'utilisable et se ferme sur un critère vérifiable. Les durées ne sont pas fixées.

| Étape | Version | Ce qui est construit | Critère pour passer à la suite |
|---|---|---|---|
| 0 · Cadrage | avant tout code | Plan, décisions, nom, licence (AGPL-3.0) | Décisions tranchées ✅ |
| 1 · Lecture | v0.1-alpha | Cœur IMAP léger en PHP, sans framework ; outils de lecture et de rangement | Fonctionne sur une vraie boîte en mutualisé |
| 2 · Envoi et signature | v0.1 | Envoi, réponse, brouillons, Markdown ; signature HTML ; mode brouillon par défaut | Signature correcte dans Gmail, Outlook et Apple Mail |
| 3 · Distant et sécurisé | v0.2 | Transport HTTP, OAuth 2.1, archive pour mutualisé et image Docker ; ChatGPT et Claude | Revue de sécurité par un tiers |
| 4 · Événements | v0.3 | MCP Events (webhook, relève, flux) ; écoute IMAP IDLE relancée par cron | Aucun mail manqué sur 7 jours |
| 5 · Grand public | v1.0 | Assistant d'installation par type d'hébergement, documentation, installation par un agent | Installé en moins de 15 minutes par des personnes qui ne codent pas |

**Où on en est (v0.7.0-alpha) :** les étapes 1 à 5 sont construites et utilisables en préversion, avec la page d'installation guidée et la page des réglages. Nouveau en 0.7 : les pièces jointes (lire et joindre), la mise à jour en un clic depuis la page des réglages, et les alertes « nouveau mail » dans Claude par une routine ou un channel Claude Code. La page d'installation reconnaît maintenant les boîtes des fournisseurs d'accès (Orange, Free, SFR…), iCloud, Yahoo et GMX, et distingue un hébergement qui bloque les ports d'un mauvais mot de passe. Validé sur un mutualisé (O2Switch, cPanel) et sur un VPS (Docker, boîte Zimbra), avec ChatGPT et Claude. Reste avant la v1.0 : vérifier la signature dans Gmail, Outlook et Apple Mail, une revue de sécurité par un tiers, 7 jours sans mail manqué, et des installations par des personnes qui ne codent pas.

## Stratégie de test

- **La v1** est validée sur un mutualisé et un VPS, avec ChatGPT et Claude.
- **Les autres hébergeurs et agents** (Le Chat, Grok, Muse…) sont couverts par des bêta-testeurs, qui remontent leurs résultats dans le tableau [Testé avec](docs/tested-with.fr.md). Voir [Devenir bêta-testeur](docs/beta.fr.md).

## En développement

- Recherche avancée, comptage et aperçu des pièces jointes. La première page sans filtre ne charge plus tous les identifiants du dossier.
- L’agent peut [vérifier les mises à jour](docs/try-it.fr.md#vérifier-les-mises-à-jour) et signaler une version récente connue au moment de la connexion.

## Plus tard

- **Connexion OAuth aux boîtes** (« Se connecter avec Microsoft / Google ») pour Outlook.com, Hotmail et Gmail Workspace.

## Hors périmètre

- Microsoft 365 en entreprise (accord de l'administrateur requis ; des connecteurs officiels existent).
- Décider quoi faire des mails reçus : Estafette émet les événements, votre agent réagit.
