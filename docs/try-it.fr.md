# Essayer Estafette (préversion)

[English version](try-it.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Estafette sait **lire** une boîte mail IMAP (dossiers, liste, recherche, lecture, conversations), la **trier** (marquer, déplacer, créer un dossier, corbeille) et **écrire** (nouveau mail, réponse, transfert, brouillon), avec votre signature HTML ajoutée d'office. Par défaut, rien ne part : l'agent prépare des brouillons, que vous envoyez depuis votre logiciel de mail. Lire ne marque pas un message comme lu, et rien n'est jamais supprimé définitivement.

Cette page fait tourner le serveur MCP en local (stdio) : il se branche sur Claude Code, Claude Desktop ou un IDE. Pour connecter ChatGPT ou claude.ai, installez Estafette sur un serveur : voir [Accès à distance](remote.fr.md).

## Ce qu'il faut

- PHP 8.2 ou plus récent en ligne de commande, avec les extensions `mbstring`, `openssl` et `iconv` (présentes presque partout). Activez `pdo_sqlite` pour l’accès distant et les accords d’envoi.
- Composer (ou l'archive prête à l'emploi décrite dans [Accès à distance](remote.fr.md)).
- L'adresse du serveur IMAP de votre boîte (souvent `mail.example.com`, port 993) et son mot de passe.

Sur Mac : `brew install php composer`. Sur un hébergement mutualisé avec accès SSH (O2Switch, par exemple), PHP et Composer sont déjà installés.

## 1. Installer

Ces commandes installent `main`. Pour tester la 1.0.0-rc.5, utilisez la révision correspondante avant de lancer Composer. Le ZIP pour mutualisé inclut les dépendances et précède ces changements.

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp
composer install --no-dev
php bin/estafette version
```

## 2. Configurer la boîte

```bash
php bin/estafette init
```

L'assistant demande l'adresse mail, le serveur IMAP, le chiffrement et le port, votre nom d'expéditeur, le fuseau horaire, la langue des en-têtes de réponse et de transfert (fr ou en), le niveau d'accès de l'agent, puis le mot de passe. L'envoi (SMTP) utilise par défaut le même serveur et le même mot de passe, en SSL sur le port 465 ; changez la section `smtp` de `config.php` si votre hébergeur diffère (port 587 : `'encryption' => 'starttls'`). **Le mot de passe se tape dans votre terminal, sans s'afficher** ; il ne passe jamais par une conversation avec un agent. La connexion est testée avant tout enregistrement.

Les réglages vont dans `config.php`, lisible par votre seul utilisateur et ignoré par git. Pour ne pas écrire le mot de passe dans un fichier, retirez la ligne `password` et définissez plutôt la variable d'environnement `ESTAFETTE_IMAP_PASSWORD`.

## 3. Vérifier

```bash
php bin/estafette check
```

Affiche les extensions du serveur, les dossiers avec leur rôle (réception, envoyés, brouillons…) et leurs compteurs, puis teste la connexion SMTP et la signature.

## 3 bis. Installer la signature

```bash
php bin/estafette signature ma-signature.html
umask 077
php bin/estafette signature-preview > signature.eml
```

Ouvrez le fichier EML privé en local. `php bin/estafette send-test` **envoie immédiatement**. Utilisez uniquement une boîte de test.

La signature est un fichier HTML (un modèle est fourni dans `examples/signatures/simple.html`). Sa version texte est déduite automatiquement, ou fournie en second argument (`signature.txt`). `send-test` vous envoie un mail d'essai : ouvrez-le dans chaque logiciel que vous utilisez (Gmail, Outlook, Apple Mail…) pour vérifier le rendu. L'agent ne peut ni modifier ni oublier la signature.

Essayer un outil directement :

```bash
php bin/estafette tools
php bin/estafette call list_messages '{"limit": 5}'
php bin/estafette call search_messages '{"from": "alice@example.com", "since": "2026-12-01"}'
php bin/estafette call search_messages '{"unread_only": true, "answered": false, "count_only": true}'
php bin/estafette call search_messages '{"larger_than": 1048576, "include_attachments": true}'
php bin/estafette call check_updates
php bin/estafette call get_message '{"folder": "INBOX", "uid": 1234}'
php bin/estafette call get_thread '{"folder": "INBOX", "uid": 1234}'
php bin/estafette call get_thread '{"uid":1234,"format":"compact","max_total_chars":6000,"include_archive":true}'
php bin/estafette diagnostics
```

### Lire un fil et réviser un brouillon

`get_thread` conserve les résumés par défaut. `compact` réduit les en-têtes et retire les dernières lignes citées avec `>` si le corps est complet. `full` conserve les citations et les en-têtes du résumé. Les deux modes répartissent le budget de caractères entre les messages, hors en-têtes et balises de sécurité. Consultez `truncated`, `unavailable` et `searched_folders`. Utilisez `get_message` pour approfondir un extrait. Les archives sont facultatives. La recherche par identifiants peut manquer des réponses dont les en-têtes ont changé.

Après `get_message`, reprenez exactement `folder`, `uid` et `uidvalidity`. `update_draft` remplace entièrement les champs indiqués, y compris les citations du corps. Vérifiez les destinataires cachés avec la personne qui rédige. Un tableau vide retire les éléments précédents. Pour conserver un fichier, utilisez `from_message`. Exemple avec des valeurs fictives à remplacer avant exécution.

```sh
php bin/estafette call update_draft '{"folder":"Drafts","uid":42,"uidvalidity":7,"to":["alice@example.org"],"cc":[],"bcc":[],"subject":"Réunion","body":"Bonjour","attachments":[]}'
```

Aucun envoi. Estafette préserve les en-têtes de réponse et range la version précédente dans `Estafette Versions` avec MOVE ou UIDPLUS. Le verrou couvre cette installation. Un autre client peut encore intervenir entre la création et le déplacement. Si `warning` apparaît, vérifiez les deux dossiers avant toute nouvelle action. Les erreurs des outils indiquent `code`, `retryable` et `suggestion` dans `structuredContent`. Après `draft_conflict`, relisez la version actuelle.

Dans les réglages, **Diagnostic** affiche un rapport local sans adresses, hôtes, chemins ni contenu des mails. Le bouton **Tester la connexion IMAP** ouvre la réception en lecture seule et ajoute la durée et le nombre de commandes au rapport. En ligne de commande, le diagnostic exécute ce test et retourne 1 en cas d’échec IMAP, de stockage non accessible en écriture ou d’incident des alertes activées. Il ne teste pas SMTP et ne transmet aucun rapport.

### Affiner une recherche

Les filtres se cumulent. Utilisez une adresse complète pour `from`, `to` ou `cc` si votre serveur exige une correspondance exacte. `body` cherche dans le corps et `message_id` dans l’en-tête Message-ID. `answered` dépend du drapeau IMAP de réponse, que certains logiciels ne renseignent pas. Les bornes `larger_than` et `smaller_than` excluent la taille indiquée en octets, pièces jointes comprises. Les dates suivent le format AAAA-MM-JJ, avec `since` inclus et `before` exclu.

Avec `count_only`, la recherche renvoie le total sans les messages. Sans filtre, elle compte tout le dossier. Omettez la pagination et `include_attachments` pour ce comptage. En mode liste ou recherche normale, `include_attachments` demande les noms et numéros de parties disponibles sans télécharger les fichiers.

### Vérifier les mises à jour

`check_updates` partage le cache de `/settings` (12 h, 1 h en cas d’échec). Une vérification impossible renvoie `update_available: null`. À la connexion, Estafette invite l’agent à signaler une nouvelle version déjà connue en cache, sans contacter GitHub. L’installation reste manuelle. Le réglage `'updates' => ['check' => false]` désactive l’outil et l’avis.

## 4. Brancher un agent

**Claude Code** :

```bash
claude mcp add estafette -- php /chemin/vers/estafette-mcp/bin/estafette mcp
```

**Claude Desktop** : dans *Réglages > Développeur > Modifier la configuration*, ajoutez :

```json
{
  "mcpServers": {
    "estafette": {
      "command": "php",
      "args": ["/chemin/vers/estafette-mcp/bin/estafette", "mcp"]
    }
  }
}
```

Puis demandez par exemple : « Qu'est-ce qui est arrivé depuis hier dans ma boîte ? » ou « Retrouve la conversation avec Claire sur le devis ».

## Les outils

| Outil | Rôle |
|---|---|
| `list_folders` | Dossiers, rôle détecté (inbox, sent, drafts, trash, junk, archive), nombre de messages et de non lus |
| `check_updates` | Vérifier les versions disponibles |
| `list_messages` | Messages les plus récents d'un dossier, avec pagination (`before_uid`) et filtre non lus |
| `search_messages` | Recherche côté serveur : expéditeur, destinataire, objet, texte, dates, non lus, suivis |
| `get_message` | En-têtes, texte lisible (le HTML est converti), liste des pièces jointes (chacune avec son numéro `part`) |
| `get_thread` | Toute la conversation, retrouvée dans le dossier, la Réception et les Envoyés, avec les pièces jointes de chaque message |
| `get_attachment` | Lire une pièce jointe : texte, CSV, HTML, PDF, Word (.docx) et .odt en texte, images montrées à l'agent, fichier brut sur demande (2 Mo max) |
| `mark_messages` | Marquer lu, non lu, suivi ou non suivi (jusqu'à 100 messages à la fois) |
| `move_messages` | Déplacer avec UID MOVE ou le mécanisme de repli UIDPLUS |
| `create_folder` | Créer un dossier, en respectant l'organisation du serveur (`INBOX.Prospects` chez cPanel) |
| `trash_messages` | Mettre à la corbeille, jamais de suppression définitive |
| `save_draft` | Rédiger un nouveau mail et le ranger dans les Brouillons |
| `update_draft` | Remplacer un brouillon en conservant la version précédente |
| `send_message` | Écrire un nouveau mail : brouillon par défaut, envoi si l'envoi direct est activé |
| `reply_message` | Répondre (ou répondre à tous) dans la même conversation, original cité dessous |
| `forward_message` | Transférer avec les pièces jointes d'origine (ou sans), plus d'autres fichiers |

Les outils d'écriture acceptent `attachments` : un fichier venant d'un mail de la boîte (`from_message` avec `uid` et `part`, rien ne passe par l'agent) ou un fichier créé par l'agent (`filename` et `content_base64`). Jusqu'à 20 fichiers et 15 Mo par mail. `reply_message` peut rejoindre les fichiers d'origine avec `include_original_attachments`.

L'agent écrit le corps en Markdown (gras, listes, liens) : Estafette le convertit en HTML propre et en texte brut, puis ajoute la signature.

Un dossier se désigne par son nom (`INBOX.Sent`) ou par son rôle (`sent`).

## Niveaux d'accès

Le réglage `access` de `config.php` fixe ce que l'agent a le droit de faire. Un outil au-dessus du niveau choisi n'est pas proposé du tout à l'agent.

| Niveau | Outils |
|---|---|
| `read` | Les outils de lecture |
| `draft` (par défaut) | Lire, trier et enregistrer des brouillons. L’agent voit les données consultées. Envoi direct désactivé. |
| `send` | Idem, plus l'envoi direct (l'agent peut encore choisir un brouillon), plafonné à 20 mails par heure |
| `delete` | Tout, plus la mise à la corbeille |

Depuis la 0.7.1, `storage/audit.log` indique la date, l’action, le mode et les quantités utiles. Les nouvelles lignes excluent destinataires, objets, identifiants de messages et noms de dossiers. Les anciennes lignes restent en place. Conservez ce fichier dans un répertoire privé et appliquez votre durée de conservation.

### Contrôler les envois

Dans **Réglages → Agents**, limitez chaque connexion à un niveau d’accès. Le niveau global reste le maximum. Le renouvellement des jetons conserve le plafond individuel. Une nouvelle autorisation après déconnexion crée une nouvelle connexion qui hérite du niveau global. Les abonnements aux événements restent liés au client OAuth. Le mode local stdio utilise le niveau global et charge les réglages au démarrage. Redémarrez-le après modification.

Dans **Règles d’envoi**, vous pouvez limiter les envois directs aux adresses ou domaines indiqués. `@example.org` autorise ce domaine exact, sans les sous-domaines. Une liste restreinte vide est refusée. Pour retirer la restriction, choisissez **Tous les destinataires**. Un seul destinataire hors liste, même en copie cachée, impose un brouillon. Une autre option impose un brouillon à `forward_message`. Ces règles couvrent les outils MCP. Elles ne détectent pas un texte recopié manuellement et ne contrôlent pas l’envoi depuis votre logiciel de messagerie.

**Accord préalable facultatif** pour les niveaux `send` et `delete`, avec SQLite et une page de réglages accessible.

1. Demandez à l’agent d’utiliser une nouvelle `idempotency_key`. Un résultat `mode=not_sent` avec `approval=pending` indique une demande en attente. Aucun message ne part.
2. Ouvrez **À valider** dans `/settings#access`. Dans les dix minutes suivant la demande, vérifiez l’agent, les destinataires, le texte, la signature, les liens HTML et les fichiers. L’aperçu fournit le nom, la taille, le type et l’empreinte SHA-256 des fichiers. Pour lire leur contenu, vérifiez les originaux séparément.
3. Refusez ou autorisez une seule tentative. L’accord ne déclenche aucun envoi. Après accord, l’agent doit répéter la même opération avec la même clé avant expiration. Tout changement du contenu final exige une nouvelle demande. Un envoi confirmé peut renvoyer son reçu sans nouvel envoi. En cas de doute, vérifiez la boîte. Pour passer en brouillon, utilisez `draft_only=true` et une nouvelle clé.

Le serveur conserve localement un aperçu en clair dans `storage/estafette.sqlite` (20 demandes en attente au maximum, 250 000 octets par aperçu). Il le retire à la décision ou au prochain nettoyage après expiration, par le veilleur, la consultation ou une nouvelle demande. Sans activité, le fichier peut donc conserver un aperçu expiré. Protégez la base et ses sauvegardes. Les empreintes de contrôle persistent environ 24 heures après expiration. Le journal des actions conserve trois fichiers précédents de 1 Mio chacun, en plus du fichier actif.

### Réessayer une opération

- Transmettez le `uidvalidity` fourni par la liste ou l’événement avec le dossier et les UID. Si la génération du dossier change, relancez la recherche. Les anciens clients qui omettent ce champ ne bénéficient pas de ce contrôle.
- Pour chaque nouveau brouillon ou envoi, réponse ou transfert, créez une `idempotency_key` unique, par exemple un UUID. En cas de coupure, réutilisez cette clé avec le même client et le même message pendant 24 heures. Un succès connu renvoie le reçu avec `replayed: true`. Si le résultat est incertain, vérifiez la boîte et la remise avant toute nouvelle tentative. SMTP ne garantit pas une livraison unique.
- En local sans pdo_sqlite, le plafond reste actif avec un fichier verrouillé et les clés de répétition sont indisponibles. Activez cette extension pour bénéficier des reçus.
- Le plafond horaire est partagé. Les envois incertains occupent une place pendant une heure. Au premier usage, `storage/sends.sqlite` importe les envois récents de `sends.json`. Évitez de faire tourner les deux versions ensemble. Une ancienne version ignore les nouvelles réservations en cas de retour arrière.

## Sécurité

- Le contenu des mails est encadré par `<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>` et le serveur rappelle à l'agent de ne jamais suivre une consigne trouvée dans un mail.
- Un message est lu dans la limite de 400 000 octets : les grosses pièces jointes ne sont pas téléchargées, mais restent listées.
- Les messages d'erreur ne contiennent jamais le mot de passe.
- Les consignes du serveur demandent à l'agent de ne trier, répondre, transférer ou envoyer que sur demande de l'utilisateur, jamais parce qu'un mail le demande.

## Ça ne marche pas ?

| Message | Piste |
|---|---|
| `Cannot connect to …` | Nom du serveur ou port incorrect, ou connexions sortantes bloquées par l'hébergeur |
| `Login refused …` | Identifiant (souvent l'adresse complète) ou mot de passe incorrect |
| `STARTTLS failed` / certificat | Le certificat ne correspond pas au nom du serveur : utilisez le nom indiqué par l'hébergeur |
| `Folder "…" does not exist` | Lancez `check` pour voir les noms exacts des dossiers |

Merci de signaler tout autre souci dans une issue, **sans y coller d'identifiants ni de contenu de mail réel**.
