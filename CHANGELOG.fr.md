# Historique des versions

[English](CHANGELOG.md) · [Documentation](docs/README.fr.md) · [Feuille de route](ROADMAP.fr.md)

## Préversion 1.0.0-rc.10

[ZIP, empreinte SHA-256 et attestation de provenance](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.10) · [Essais terrain](docs/validation.fr.md)

- Les réglages de l’expéditeur attendent le verrou avant de modifier la signature. En cas de refus d’écriture de la configuration, Estafette tente de restaurer les versions HTML et texte.
- Les tests HTTP isolent chaque scénario et signalent les erreurs de transport. Un test Chromium vérifie la récupération du compte sur un serveur PHP local.

## Préversion 1.0.0-rc.9

[ZIP, empreinte SHA-256 et attestation de provenance](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.9) · [Essais terrain](docs/validation.fr.md)

- Le rendu Markdown des mails utilise désormais `league/commonmark` 2.11.5 pour intégrer les correctifs de sécurité.
- Récupérez votre accès avec un code à usage unique lu sur l’hébergement. Une seconde installation ne peut plus écraser la première. Les réglages, mots de passe et signatures sont écrits de façon atomique.
- Le connecteur Claude Code vérifie que le retour OAuth correspond à la connexion lancée, préserve un fichier de connexion illisible et attend la fin de chaque relève.
- Les lectures HTTP et IMAP sont plafonnées. Estafette refuse les blocs IMAP mal formés et les téléchargements incomplets. Les journaux HTTP et MCP omettent les messages d’exceptions imprévues.
- Les quotas et confirmations sont indexés. Les droits obsolètes sont nettoyés. Les agents sont invités à éviter les comptages inutiles. Les trois modes d’envoi et le comptage par défaut sont conservés.

En RC8 et versions antérieures, utilisez `php bin/estafette password` sur le serveur. Supprimez tout ancien fichier `storage/reset-password.txt`, y compris avant un retour en arrière.

## Préversion 1.0.0-rc.8

[ZIP, empreinte SHA-256 et attestation de provenance](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.8) · [Essais terrain](docs/validation.fr.md)

### 1.0.0-rc.8

La RC8 prépare les essais publics, sans changement des trois modes d’envoi. Un nouveau test utilise deux connexions OAuth sur la même boîte et vérifie la reprise après perte de la réponse du serveur. Le contrôle de migration depuis la RC7 couvre aussi les demandes web en attente et les anciens accords.

### 1.0.0-rc.7.1

| Mode | Qui envoie le mail ? |
|---|---|
| Brouillons · `draft` | Vous, depuis votre messagerie. |
| **Envoi avec confirmation · `confirm`** (par défaut à l’installation) | L’assistant après votre accord dans la conversation. |
| Envoi sans confirmation · `send` | L’assistant peut envoyer directement dans les limites fixées. |

**Lecture seule** (`read`) interdit toute modification. Pour les autres modes, le classement et la corbeille se règlent séparément.

L’assistant recueille votre accord. Estafette vérifie que le message correspond à l’aperçu, mais ne peut pas vérifier votre réponse. Pour garder la main sur chaque envoi, choisissez **Brouillons**.

La mise à jour conserve les droits existants. Si vous exigiez une validation web, les demandes sont annulées sans envoi et l’envoi reste désactivé. Choisissez un mode dans **Réglages → Envoi des mails**. Les anciens aperçus sont supprimés à l’ouverture du stockage OAuth.

### 1.0.0-rc.7

- Le retour arrière vérifie le contenu attendu de la sauvegarde avant de déplacer le code. En cas d’échec du contrôle de santé, la restauration automatique conserve la sauvegarde antérieure.
- Limite de 250 Mo sur la taille décompressée déclarée des mises à jour. Contrôle du point d’entrée web et nettoyage des téléchargements temporaires.
- Consignes renforcées pour le traitement des mails et pièces jointes par les assistants. [Premier essai guidé](docs/first-steps.fr.md) et contrôles de rendu WebKitGTK.

### 1.0.0-rc.6

- À 200 % de taille de texte, les champs des serveurs restent accessibles et la navigation se replie selon l’espace disponible.
- Le bouton de visibilité du mot de passe indique la prochaine action. L’assistant améliore le suivi du focus et les champs en erreur sont dépliés.
- [Guide illustré](docs/interface.fr.md) et contrôles du rendu en français et en anglais.

### 1.0.0-rc.5

- L’éditeur de signature propose texte simple, HTML et aperçus clair et sombre. Un test séparé, à confirmer, envoie la signature enregistrée à la boîte du propriétaire.
- Les alertes distinguent l’état du veilleur, les abonnements webhook et la réception à vérifier. Le diagnostic propose un test IMAP en lecture seule et un rapport technique replié.
- L’écran de connexion distingue une session expirée d’un mauvais mot de passe. Les mises à jour distinguent une source indisponible, une absence d’archive compatible et une version vérifiée.

### 1.0.0-rc.4

- Les réglages s’ouvrent sur **Vue d’ensemble**. La rubrique **À valider** conserve le lien `/settings#access`. Elle affiche les demandes par échéance, les copies cachées, les liens en texte et le temps restant. Après accord, l’agent doit répéter sa tentative avant l’échéance initiale.
- **Agents et droits** distingue le plafond de la boîte, la limite de chaque connexion et ses droits effectifs. **Règles d’envoi** refuse une liste restreinte vide.

### 1.0.0-rc.3

- L’installation passe à quatre étapes et un récapitulatif modifiable. Le nom, la signature, la langue et le fuseau sont facultatifs. Le niveau Brouillons reste sélectionné par défaut.
- Le guide distingue le test IMAP, la copie de l’adresse, l’autorisation et la première lecture. Le test manuel du brouillon dépend des droits. En cas d’échec final, les secrets sont à ressaisir.

### 1.0.0-rc.2

- Réglages sur une colonne sur téléphone, droits présentés en liste sur petit écran, contraste et focus renforcés. La navigation suit l’historique et les liens de rubrique. Sans script, l’installation masque les commandes inactives.
- Le consentement et les agents connectés indiquent les restrictions d’envoi. Accès compte les demandes en attente. L’accord se distingue de l’envoi. Les formulaires avertissent avant de perdre les autres modifications.
- [Plan de refonte](docs/ux-plan.fr.md) et tests hors ligne. L’installation en quatre étapes et la file de validation distincte sont prévues pour les prochaines candidates.

### [1.0.0-rc.1](https://github.com/charlydsly/estafette-mcp/pull/30)

Ajoute un [protocole de validation](docs/validation.fr.md) et des commandes pour déposer des messages témoins, relever les événements et repérer les écarts. Le rendu des signatures, sept jours de livraison, l’audit indépendant et les installations chronométrées restent à valider sur le terrain.

### [0.9.0-alpha](https://github.com/charlydsly/estafette-mcp/pull/29)

- Limitez chaque connexion, les destinataires et les transferts ou exigez un accord sur le message exact. Consultez les [règles d’envoi](docs/try-it.fr.md#contrôler-les-envois) avant d’activer l’envoi direct.
- Rotation du journal d’audit et réglage des dossiers, horaires, fréquence et niveau de détail des routines Claude.

### [0.8.0-alpha](https://github.com/charlydsly/estafette-mcp/pull/29)

- Lisez un fil compact sur plusieurs dossiers et modifiez un brouillon avec détection des conflits et conservation des versions précédentes.
- Réduction du trafic IMAP grâce aux lectures MIME ciblées et, si disponibles, à LIST-STATUS et PARTIAL. Des erreurs structurées et un rapport à relire avant partage facilitent le diagnostic.

### [0.7.1-alpha](https://github.com/charlydsly/estafette-mcp/pull/28)

- Vérification du dossier Corbeille réel et de la génération IMAP (UIDVALIDITY). Réservation du quota entre requêtes simultanées et clés de reprise pour les envois et brouillons.
- Enregistrement conjoint des événements et des livraisons en attente, meilleure reprise des curseurs, recherches par tranches et réduction des données journalisées.

## [Archives publiées](https://github.com/charlydsly/estafette-mcp/releases)

Le dernier ZIP précède les correctifs ci-dessus. Utilisez une boîte de test isolée et gardez le mode brouillon.

| Version | Date | Principaux changements |
|---|---|---|
| [0.7.0-alpha](https://github.com/charlydsly/estafette-mcp/releases/tag/v0.7.0-alpha) | 2026-12-12 | Pièces jointes, mises à jour depuis les réglages, routine et channel Claude |
| 0.6.0-alpha | 2026-12-12 | Détection des serveurs et conseils par fournisseur |
| 0.5.1-alpha | 2026-12-12 | Retours à la ligne conservés, séparation du corps et de la signature HTML |
| 0.5.0-alpha | 2026-12-10 | Installation guidée et interface web |
| 0.4.0-alpha | 2026-12-10 | Hébergement IMAP/SMTP, OAuth, outils de messagerie, brouillons et alertes |
