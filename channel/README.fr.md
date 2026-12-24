# Channel Estafette pour Claude Code

[English](README.md) · [Guide complet](../docs/claude.fr.md) · [Documentation](../docs/README.fr.md)

Utilisez ce guide pour signaler les nouveaux mails à Claude Code sur votre ordinateur. Pour une solution qui fonctionne ordinateur éteint, consultez les [routines Claude](../docs/claude.fr.md).

Ce [channel](https://code.claude.com/docs/en/channels-reference) à sens unique interroge `events/poll` via OAuth et signale les événements `mail.received` dans une session ouverte. Configurez d’abord le [veilleur](../docs/events.fr.md). Lire les messages nécessite une connexion MCP distincte.

Utilisez Node.js 20+ depuis la racine du dépôt sur votre ordinateur. Ce composant est absent du ZIP pour mutualisé. Remplacez l’adresse. Chargez uniquement un channel de développement dont vous avez vérifié le code.

```bash
cd channel
npm ci
node estafette-channel.mjs login https://estafette.example.com/mcp
claude mcp add --scope user estafette-channel -- node "$PWD/estafette-channel.mjs"
claude --dangerously-load-development-channels server:estafette-channel
```

Dans `channel/`, lancez `node estafette-channel.mjs status` pour vérifier la connexion. `node estafette-channel.mjs logout` supprime les identifiants locaux. Révoquez aussi l’accès dans `/settings`.

Tests — `npm test`.

Une seule relève s’exécute à la fois. Quand le serveur le fournit, le champ `uidvalidity` permet de distinguer les générations successives d’un même dossier.
