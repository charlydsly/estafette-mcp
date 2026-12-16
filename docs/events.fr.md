# Alertes « nouveau mail » (préversion)

[English version](events.md)

Estafette peut prévenir votre agent qu'un mail est arrivé, pour qu'il réagisse sans qu'on le lui demande : le résumer, préparer une réponse, le ranger. Estafette signale seulement l'arrivée. La suite, c'est vous et votre agent qui la décidez.

Il suit l'extension officielle MCP Events (`io.modelcontextprotocol/events`), avec un seul événement, `mail.received`.

## Fonctionnement

1. Un **veilleur** (`php bin/estafette watch`) garde une connexion IMAP ouverte en IDLE : un nouveau mail est vu en quelques secondes. Si le serveur n'a pas IDLE, il vérifie toutes les 30 secondes.
2. Le cron le lance **chaque minute**. Un verrou n'en laisse tourner qu'un seul, et chaque passage dure environ 14 minutes : les hébergements mutualisés le supportent bien.
3. Chaque nouveau mail devient un événement, conservé **7 jours**. Le veilleur reprend chaque dossier au dernier UID enregistré. Si un dossier est indisponible, les autres restent surveillés.
4. Les événements arrivent à l'agent de deux façons :
   - **webhook** : Estafette envoie une requête HTTPS signée à l'agent (Standard Webhooks, HMAC-SHA256). C'est ce qu'utilise ChatGPT.
   - **relève** : l'agent demande de temps en temps les nouveaux événements (`events/poll`).

Estafette enregistre ensemble l’événement, les livraisons à programmer et le curseur du dossier. Un webhook peut être reçu plusieurs fois si sa réponse est perdue. Dédupliquez avec `eventId`. Un dossier indisponible sera réessayé sans bloquer les autres.

Si le serveur change `UIDVALIDITY`, les anciens identifiants perdent leur sens. Le veilleur repart de la fin du dossier pour éviter de déclencher les anciennes automatisations. Pendant sept jours, `php bin/estafette check` et `events` signalent la rupture. Vérifiez les messages autour de cette date, certains peuvent ne pas avoir été signalés.

L'événement contient un court résumé (expéditeur, objet, date, dossier, UID), pas le contenu. L'agent lit le mail avec `get_message` s'il en a besoin. L'expéditeur et l'objet sont écrits par des tiers : les agents doivent les traiter comme des données, jamais comme des instructions.

## Mettre en place le veilleur

Ajoutez une tâche cron qui tourne chaque minute. Dans cPanel : *Tâches Cron*, « Une fois par minute », avec cette commande :

```bash
/usr/local/bin/php /home/UTILISATEUR/estafette/bin/estafette watch --quiet
```

Utilisez le PHP en ligne de commande 8.2 ou plus fourni par votre hébergeur. Chez certains, `php` en cron est une version ancienne ou CGI : donnez le chemin complet du binaire CLI. Chez o2switch, par exemple : `/opt/cpanel/ea-php83/root/usr/bin/php`.

Sur un VPS avec Docker, lancez la même commande dans le conteneur chaque minute (cron de l'hôte, ou un petit conteneur planificateur).

Puis vérifiez :

```bash
php bin/estafette events     # état du veilleur, abonnements webhook, derniers événements
php bin/estafette check      # affiche aussi l'état du veilleur
```

## Surveiller les alertes pendant sept jours

Exécutez `php bin/estafette events --health` chaque minute depuis votre outil de supervision. Ajoutez `--require-webhook` si vous attendez au moins un abonnement actif. Sans cette option, une installation qui utilise uniquement la relève ou Claude peut être saine.

La commande produit une ligne JSON. Le code de sortie vaut 0 si `ok` est vrai et 1 si un problème est détecté. Le rapport contient des compteurs et des codes de diagnostic. Il exclut les noms de dossiers, adresses, URL, objets et erreurs brutes. Il ne contacte ni la boîte ni les destinataires.

- `never_started`, `heartbeat_invalid`, `folders_stale` ou `imap_error` indiquent un problème de démarrage, d’horloge, de relève ou de connexion. Vérifiez le cron et lancez `php bin/estafette events` localement. Le seuil de surveillance est de 180 secondes.
- `webhook_overdue` signale un retard de plus de 180 secondes après l’heure prévue de la tentative. `webhook_failed` reste visible tant que l’échec définitif est conservé pour un abonnement actif.
- Les codes commençant par `routine_` concernent la configuration, le démarrage ou le dernier appel à Claude.

Pour valider la livraison de bout en bout, utilisez une boîte de test dédiée. Chaque jour, comparez les messages de test numérotés aux événements reçus, en dédupliquant par `eventId`. Incluez une interruption planifiée et une reprise. Un rapport sain ne prouve pas à lui seul que chaque événement est arrivé.

## Réglages

Dans `config.php` (tous facultatifs) :

```php
'events' => [
    'enabled' => true,              // false pour couper les alertes
    'folders' => ['INBOX'],         // dossiers surveillés (le premier utilise IDLE)
    'watch_seconds' => 840,         // durée d'un passage du veilleur
],
```

## Connecter votre agent

- **ChatGPT** : les alertes fonctionnent dans les conversations Work de ChatGPT web, dans l'application de bureau avec Cloud sélectionné, et avec dots. Après une mise à jour d'Estafette, relancez l'analyse du plugin pour que ChatGPT voie le nouvel événement, puis demandez dans une conversation Work, par exemple : « Abonne-toi aux nouveaux mails d'Estafette et résume-moi chacun d'eux. » ChatGPT enregistre son webhook et le renouvelle tout seul.
- **Claude** : Claude ne reçoit pas encore les événements MCP. Estafette peut lancer une routine Claude Code (claude.ai/code et l'application Claude) ou envoyer les alertes dans Claude Code, dans votre terminal, par un channel : voir [claude.fr.md](claude.fr.md).
- **Autres clients** : tout client qui parle l'extension Events peut relever (`events/poll`) ou s'abonner par webhook (`events/subscribe`).

## Gérer les abonnements

- `php bin/estafette events` liste les abonnements webhook et le nombre d'envois.
- Déconnecter un agent (`php bin/estafette revoke`) supprime aussi ses abonnements.
- Un abonnement webhook dure 24 heures au plus, sauf si l'agent le renouvelle.

## Détails techniques

- Événement `mail.received`, argument `folder` (un des dossiers surveillés). Modes : `poll` et `webhook`. Le mode push (`events/stream`) n'est pas proposé : il demande une requête de longue durée qu'un mutualisé ne peut pas tenir.
- Webhooks : vérification de l'adresse par défi avant le premier envoi, `webhook-id` égal à l'identifiant de l'événement, `X-MCP-Subscription-Id`, jusqu'à 5 tentatives sur environ 17 minutes, pas de nouvel essai après `410` ou `413`, HTTPS vers des adresses publiques uniquement, sans redirection.
- Les curseurs sont opaques (`c` suivi d'un nombre). Le curseur d'un webhook ne saute jamais un événement encore en attente d'envoi.

## Reprise après une interruption

Vérifiez le dernier passage et les erreurs avec `php bin/estafette events`. Après une panne IMAP, le veilleur reprend les messages encore présents dans chaque dossier. La première relève et un changement de UIDVALIDITY établissent un nouveau point de départ. Un mail déplacé ou supprimé avant la relève peut échapper au veilleur.

Conservez le curseur après traitement et dédupliquez par `eventId`. Après une interruption, renouvelez l’abonnement avec ce curseur pour reprendre les événements conservés, même au-delà de 100 messages. Si `truncated` vaut `true`, vérifiez les messages plus anciens avec `search_messages`. Une livraison peut être répétée si la confirmation se perd.
