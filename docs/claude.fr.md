# Alertes « nouveau mail » dans Claude

[English version](claude.md)

Claude ne reçoit pas encore les événements MCP (décembre 2026) : les applications Claude et claude.ai ne s'abonnent pas à l'événement `mail.received` comme le fait ChatGPT. Estafette propose donc deux autres façons de prévenir Claude qu'un mail est arrivé. Comme toujours, Estafette signale seulement l'arrivée : ce que Claude en fait, c'est vous qui l'écrivez.

| Où vous utilisez Claude | Moyen | Ce qu'il faut |
|---|---|---|
| Claude Code sur le web (claude.ai/code), et les applications Claude où vos sessions Claude Code s'affichent | [Routine](#1-une-routine-claude-code) | Un abonnement Pro, Max, Ultra, Team ou Enterprise avec Claude Code sur le web. Rien à installer sur votre ordinateur. |
| Claude Code dans un terminal sur votre ordinateur | [Channel](#2-un-channel-claude-code) | Node.js 20 ou plus sur votre ordinateur. Les channels sont en préversion de recherche. |
| Conversations claude.ai, Claude desktop et mobile | Pas encore possible | Claude utilise toujours les outils d'Estafette quand vous le lui demandez. |

Les deux demandent que le veilleur tourne (la tâche cron de [events.fr.md](events.fr.md)).

## 1. Une routine Claude Code

Une [routine](https://code.claude.com/docs/fr/routines) est un prompt enregistré que Claude exécute dans le cloud. Estafette la lance à chaque arrivée de mail, par le déclencheur API de la routine, et lui donne la liste des nouveaux mails (expéditeur, objet, dossier, uid, jamais le contenu). Chaque exécution apparaît comme une session sur claude.ai/code et dans l'application Claude.

1. **Connectez Estafette à Claude** si ce n'est pas déjà fait ([install.fr.md](install.fr.md)), pour que la routine puisse lire les mails.
2. Sur [claude.ai/code/routines](https://claude.ai/code/routines), créez une routine. Écrivez dans son prompt ce que vous voulez faire des nouveaux mails, par exemple : « Pour chaque nouveau mail listé, lis-le avec Estafette et écris-moi un résumé en trois lignes. Ne fais rien d'autre. » Ajoutez-lui le connecteur Estafette.
3. Dans la routine, *Add another trigger*, choisissez **API**, puis *Generate token*. Copiez l'adresse et le jeton (le jeton ne s'affiche qu'une fois).
4. Dans le `config.php` d'Estafette :

   ```php
   'events' => [
       'claude_routine' => [
           'url' => 'https://api.anthropic.com/v1/claude_code/routines/trig_…/fire',
           'token' => 'sk-ant-oat01-…',   // ou laissez vide et définissez ESTAFETTE_CLAUDE_ROUTINE_TOKEN
       ],
   ],
   ```

   Gardez `config.php` privé (il contient déjà vos réglages) : ne le partagez et ne le versionnez jamais.
5. Vérifiez avec `php bin/estafette routine-test` : la commande lance la routine une fois et affiche le lien de la session. Ensuite, `php bin/estafette events` montre le dernier appel.

Bon à savoir :

- Chaque exécution compte dans votre abonnement Claude comme toute session Claude Code. Une routine accepte environ 30 exécutions par heure, donc Estafette regroupe les mails : une exécution toutes les 2 minutes au plus (`'min_interval' => 120`, en secondes, 60 au minimum), avec jusqu'à 20 mails listés par exécution.
- Dans **Réglages → Alertes**, une routine déjà configurée accepte les noms des dossiers surveillés (`folders`), une plage locale (`hours`, par exemple `22:00-06:00`), le délai minimum et le détail (`detail`). Une plage vide couvre toute la journée. Les messages attendent la prochaine plage, dans la limite de conservation des événements de sept jours. Le filtre de dossier ne modifie pas les autres alertes.
- Le mode `count` communique uniquement le nombre de nouveaux mails à la routine. Le mode par défaut `headers` inclut les en-têtes. L’agent conserve les droits de lecture de sa connexion.
- Si un appel échoue, rien n'est perdu : l'essai suivant couvre tous les mails depuis le dernier succès. Après un jeton refusé ou une routine en pause, Estafette attend une heure avant de réessayer.
- Seules les adresses `https://api.anthropic.com/v1/claude_code/routines/…/fire` sont acceptées : le jeton ne part jamais ailleurs.
- Le premier passage après le réglage part de ce moment : les mails plus anciens ne sont pas annoncés.

## 2. Un channel Claude Code

Un [channel](https://code.claude.com/docs/fr/channels) envoie des messages dans une session Claude Code ouverte dans votre terminal. Le channel d'Estafette (dans [`channel/`](../channel)) tourne sur votre ordinateur, demande à votre serveur Estafette les nouveaux mails toutes les 30 secondes et affiche chacun dans la session sous la forme `<channel source="estafette" …>`.

1. Récupérez les fichiers : clonez le dépôt (ou téléchargez-le), puis dans `channel/` lancez `npm install`.
2. Connectez-le une fois à votre serveur Estafette :

   ```bash
   node /chemin/vers/estafette-mcp/channel/estafette-channel.mjs login https://estafette.example.com/mcp
   ```

   Votre navigateur ouvre la page d'autorisation d'Estafette : tapez votre mot de passe Estafette. La connexion est enregistrée dans `~/.config/estafette-channel/` (lisible par vous seul).
3. Ajoutez-le à Claude Code, avec les outils d'Estafette pour que Claude puisse lire les mails :

   ```bash
   claude mcp add --scope user estafette-channel -- node /chemin/vers/estafette-mcp/channel/estafette-channel.mjs
   claude mcp add --scope user --transport http estafette https://estafette.example.com/mcp
   ```

4. Lancez Claude Code avec le channel. Pendant la préversion de recherche, les channels absents de la liste d'Anthropic demandent l'option de développement :

   ```bash
   claude --dangerously-load-development-channels server:estafette-channel
   ```

   Dites ensuite à Claude quoi faire des nouveaux mails, par exemple : « Quand un mail Estafette arrive, résume-le en une ligne. »

Bon à savoir :

- La session doit rester ouverte : le channel ne fonctionne que pendant que Claude Code tourne. Sur les abonnements Team et Enterprise, un administrateur doit d'abord autoriser les channels.
- Réglages (variables d'environnement) : `ESTAFETTE_FOLDER` (dossier surveillé, `INBOX` par défaut), `ESTAFETTE_POLL_SECONDS` (30 par défaut, 15 au minimum), `ESTAFETTE_URL` (si plusieurs serveurs sont enregistrés).
- `node estafette-channel.mjs status` affiche la connexion enregistrée, `logout` l'oublie. Sur le serveur, `php bin/estafette connections` la liste et `revoke` la déconnecte.
- Relancer le channel reprend là où il s'était arrêté : aucun mail n'est annoncé deux fois, aucun n'est sauté (dans la limite des 7 jours de conservation des événements).
