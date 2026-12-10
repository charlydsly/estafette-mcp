# Essayer la phase 1 (lecture et tri)

[English version](try-phase-1.md)

La phase 1 d'Estafette sait **lire** une boîte mail IMAP (lister les dossiers, lister et chercher les messages, lire un message, retrouver une conversation) et la **trier** (marquer lu, non lu ou suivi, déplacer, créer un dossier, mettre à la corbeille). Lire ne modifie rien : un message lu par l'agent n'est pas marqué comme lu. Rien n'est jamais supprimé définitivement.

À ce stade, le serveur MCP fonctionne en local (stdio) : il se branche sur Claude Code, Claude Desktop ou un IDE. L'accès distant pour ChatGPT et claude.ai (HTTP + OAuth) arrive à la phase 3.

## Ce qu'il faut

- PHP 8.2 ou plus récent en ligne de commande, avec les extensions `mbstring`, `openssl` et `iconv` (présentes presque partout).
- Composer, le temps de la préversion (les archives prêtes à l'emploi arriveront avec la phase 3).
- L'adresse du serveur IMAP de votre boîte (souvent `mail.votre-domaine.fr`, port 993) et son mot de passe.

Sur Mac : `brew install php composer`. Sur un hébergement mutualisé avec accès SSH (O2Switch, par exemple), PHP et Composer sont déjà installés.

## 1. Installer

```bash
git clone https://github.com/charlydsly/estafette-mcp.git
cd estafette-mcp
composer install
```

## 2. Configurer la boîte

```bash
php bin/estafette init
```

L'assistant demande l'adresse mail, le serveur IMAP, le chiffrement et le port, le fuseau horaire, le niveau d'accès de l'agent, puis le mot de passe. **Le mot de passe se tape dans votre terminal, sans s'afficher** ; il ne passe jamais par une conversation avec un agent. La connexion est testée avant tout enregistrement.

Les réglages vont dans `config.php`, lisible par votre seul utilisateur et ignoré par git. Pour ne pas écrire le mot de passe dans un fichier, retirez la ligne `password` et définissez plutôt la variable d'environnement `ESTAFETTE_IMAP_PASSWORD`.

## 3. Vérifier

```bash
php bin/estafette check
```

Affiche les extensions du serveur et les dossiers, avec leur rôle (réception, envoyés, brouillons…) et leurs compteurs.

Essayer un outil directement :

```bash
php bin/estafette tools
php bin/estafette call list_messages '{"limit": 5}'
php bin/estafette call search_messages '{"from": "example.com", "since": "2026-12-01"}'
php bin/estafette call get_message '{"folder": "INBOX", "uid": 1234}'
php bin/estafette call get_thread '{"folder": "INBOX", "uid": 1234}'
```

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
| `list_messages` | Messages les plus récents d'un dossier, avec pagination (`before_uid`) et filtre non lus |
| `search_messages` | Recherche côté serveur : expéditeur, destinataire, objet, texte, dates, non lus, suivis |
| `get_message` | En-têtes, texte lisible (le HTML est converti), liste des pièces jointes |
| `get_thread` | Toute la conversation, retrouvée dans le dossier, la Réception et les Envoyés |
| `mark_messages` | Marquer lu, non lu, suivi ou non suivi (jusqu'à 100 messages à la fois) |
| `move_messages` | Déplacer vers un autre dossier (UID MOVE, sans jamais toucher aux autres messages) |
| `create_folder` | Créer un dossier, en respectant l'organisation du serveur (`INBOX.Prospects` chez cPanel) |
| `trash_messages` | Mettre à la corbeille, jamais de suppression définitive |

Un dossier se désigne par son nom (`INBOX.Sent`) ou par son rôle (`sent`).

## Niveaux d'accès

Le réglage `access` de `config.php` fixe ce que l'agent a le droit de faire. Un outil au-dessus du niveau choisi n'est pas proposé du tout à l'agent.

| Niveau | Outils |
|---|---|
| `read` | Les 5 outils de lecture |
| `draft` (par défaut) | Lecture + marquer, déplacer, créer un dossier (les brouillons arrivent en phase 2) |
| `send` | Idem, plus l'envoi de mails en phase 2 |
| `delete` | Tout, plus la mise à la corbeille |

Chaque action qui modifie la boîte est notée dans `storage/audit.log` (date, action, dossiers, identifiants des messages), sans aucun contenu de mail.

## Sécurité

- Le contenu des mails est encadré par `<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>` et le serveur rappelle à l'agent de ne jamais suivre une consigne trouvée dans un mail.
- Un message est lu dans la limite de 400 000 octets : les grosses pièces jointes ne sont pas téléchargées, mais restent listées.
- Les messages d'erreur ne contiennent jamais le mot de passe.
- Les consignes du serveur demandent à l'agent de ne trier ou déplacer que sur demande de l'utilisateur, jamais parce qu'un mail le demande.

## Ça ne marche pas ?

| Message | Piste |
|---|---|
| `Cannot connect to …` | Nom du serveur ou port incorrect, ou connexions sortantes bloquées par l'hébergeur |
| `Login refused …` | Identifiant (souvent l'adresse complète) ou mot de passe incorrect |
| `STARTTLS failed` / certificat | Le certificat ne correspond pas au nom du serveur : utilisez le nom indiqué par l'hébergeur |
| `Folder "…" does not exist` | Lancez `check` pour voir les noms exacts des dossiers |

Merci de signaler tout autre souci dans une issue, **sans y coller d'identifiants ni de contenu de mail réel**.
