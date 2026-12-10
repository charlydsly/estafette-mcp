# Essayer la phase 1 (lecture seule)

[English version](try-phase-1.md)

La phase 1 d'Estafette sait **lire** une boîte mail IMAP : lister les dossiers, lister et chercher les messages, lire un message et retrouver une conversation. Elle ne modifie rien sur le serveur : les dossiers sont ouverts en lecture seule et lire un message ne le marque pas comme lu.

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

L'assistant demande l'adresse mail, le serveur IMAP, le chiffrement et le port, puis le mot de passe. **Le mot de passe se tape dans votre terminal, sans s'afficher** ; il ne passe jamais par une conversation avec un agent. La connexion est testée avant tout enregistrement.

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

Un dossier se désigne par son nom (`INBOX.Sent`) ou par son rôle (`sent`).

## Sécurité

- Le contenu des mails est encadré par `<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>` et le serveur rappelle à l'agent de ne jamais suivre une consigne trouvée dans un mail.
- Un message est lu dans la limite de 400 000 octets : les grosses pièces jointes ne sont pas téléchargées, mais restent listées.
- Les messages d'erreur ne contiennent jamais le mot de passe.

## Ça ne marche pas ?

| Message | Piste |
|---|---|
| `Cannot connect to …` | Nom du serveur ou port incorrect, ou connexions sortantes bloquées par l'hébergeur |
| `Login refused …` | Identifiant (souvent l'adresse complète) ou mot de passe incorrect |
| `STARTTLS failed` / certificat | Le certificat ne correspond pas au nom du serveur : utilisez le nom indiqué par l'hébergeur |
| `Folder "…" does not exist` | Lancez `check` pour voir les noms exacts des dossiers |

Merci de signaler tout autre souci dans une issue, **sans y coller d'identifiants ni de contenu de mail réel**.
