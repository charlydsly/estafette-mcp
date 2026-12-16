<p align="center"><img src="docs/images/banner.fr.png" alt="Estafette : votre boîte mail hébergée, pilotée par vos agents IA. Auto-hébergé et open source." width="100%"></p>

<p align="center">
  <a href="README.md">English</a> ·
  <a href="docs/install.fr.md"><strong>Installer</strong></a> ·
  <a href="https://github.com/charlydsly/estafette-mcp/releases">Télécharger</a> ·
  <a href="ROADMAP.fr.md">Feuille de route</a> ·
  <a href="docs/beta.fr.md">Bêta-test</a> ·
  <a href="CONTRIBUTING.md">Contribuer</a>
</p>

# Votre boîte mail, enfin accessible à vos agents IA

ChatGPT et Claude savent déjà gérer une boîte Gmail ou Outlook. Mais si votre adresse est hébergée chez un hébergeur web (O2Switch, OVH, Infomaniak, Hostinger, un cPanel, un Plesk…) ou sur votre propre serveur, il n'existait jusqu'ici aucun connecteur complet.

**Estafette comble ce manque.** C'est un petit serveur que vous installez sur votre hébergement, à côté de votre boîte. Il la relie à vos agents IA par une simple adresse, sans service tiers entre eux et vos mails.

> **Préversion.** Estafette fonctionne en conditions réelles (mutualisé O2Switch et VPS, avec ChatGPT et Claude), mais n'est pas encore conseillé pour un usage quotidien. [Dernière version](https://github.com/charlydsly/estafette-mcp/releases)

**1.0.0-rc.1** est la première candidate à la version stable. [Protocole de validation et contrôles restants](docs/validation.fr.md)

**0.9.0-alpha** permet de limiter chaque connexion, de vérifier les envois avant autorisation et de filtrer les alertes Claude. [Configurer les contrôles](docs/try-it.fr.md#contrôler-les-envois)

**0.8.0-alpha** ajoute les fils compacts, la révision des brouillons avec historique et un diagnostic local. [Exemples et limites](docs/try-it.fr.md#lire-un-fil-et-réviser-un-brouillon)

## Comment ça marche

<p align="center"><img src="docs/images/diagram.fr.png" alt="Comment ça marche : 1. vous demandez à votre agent IA de préparer une réponse ; 2. Estafette retrouve le mail, rédige la réponse et ajoute votre signature ; 3. le brouillon vous attend dans votre messagerie, rien ne part sans vous. Quand un mail arrive, votre agent est prévenu aussitôt." width="100%"></p>

Vous parlez à votre agent comme d'habitude :

- « Classe les réponses de la semaine dans un dossier Prospects. »
- « Prépare une réponse à Claire pour lui proposer jeudi. »
- « Qu'est-ce qui est arrivé depuis hier soir ? »

L'agent passe par Estafette, qui lit, trie ou rédige dans votre boîte. Rien ne change pour vous : vos mails restent chez votre hébergeur et vous continuez d'utiliser votre logiciel de messagerie habituel.

## Ce que ça apporte

| | |
|---|---|
| **Contrôle complet de la boîte** | Lire, chercher, suivre une conversation, trier, déplacer, marquer, créer des dossiers, rédiger, répondre, transférer. |
| **Alertes « nouveau mail »** | Votre agent est prévenu à chaque mail reçu, selon l'extension officielle [MCP Events](https://modelcontextprotocol.io/extensions/events/overview). Ce qu'il en fait vous appartient. Claude les reçoit par une routine ou un channel Claude Code ([comment](docs/claude.fr.md)). |
| **Pièces jointes** | L'agent lit les fichiers joints (PDF, Word, texte, images) et peut joindre des fichiers aux mails qu'il rédige. |
| **Signature HTML automatique** | Votre signature est ajoutée à chaque mail rédigé par l'agent. Il suffit de glisser votre fichier `.html`. |
| **Brouillon par défaut** | L'agent prépare, vous envoyez. Vous pouvez lui donner plus de droits à tout moment, ou moins. |
| **Mot de passe protégé** | Le mot de passe de votre boîte n'est jamais donné à une conversation. Il est saisi une seule fois, sur la page d'installation de votre propre serveur. |
| **Rien n'est jamais effacé** | Au plus haut niveau d'accès, un mail part à la corbeille. Jamais de suppression définitive. |
| **Mises à jour en un clic** | La page des réglages signale une nouvelle version et l'installe en gardant vos réglages, avec retour possible. |

## Quatre niveaux d'accès

Vous choisissez ce que vos agents ont le droit de faire. Les niveaux s'additionnent.

| Niveau | Lire et chercher | Trier et rédiger des brouillons | Envoyer | Mettre à la corbeille |
|---|:-:|:-:|:-:|:-:|
| Lecture seule | ✓ | | | |
| **Brouillons** (recommandé) | ✓ | ✓ | | |
| Envoi | ✓ | ✓ | ✓ | |
| Envoi et corbeille | ✓ | ✓ | ✓ | ✓ |

L'envoi direct est plafonné par heure, et chaque action qui modifie la boîte est consignée dans un journal (sans le contenu des mails).

## Installer en trois temps

1. **Déposez Estafette sur votre hébergement** : une archive zip à décompresser (aucune commande à taper), ou une image Docker pour un VPS.
2. **Ouvrez la page d'installation** de votre serveur. Elle vérifie l'hébergement, trouve toute seule les réglages de votre boîte et vous guide en cinq courtes étapes, en français ou en anglais. Comptez environ 5 minutes.
3. **Ajoutez l'adresse MCP à votre agent** (ChatGPT, Claude…) et autorisez-le. C'est prêt.

Tout se modifie ensuite dans la page des réglages : niveau d'accès, signature, agents connectés, alertes.

**→ [Guide d'installation pas à pas](docs/install.fr.md)**

### Ou laissez votre agent l'installer

Si vous utilisez Claude Code, Codex ou un autre agent de code qui peut accéder à votre serveur, donnez-lui ce texte et il s'occupe de la partie technique ([ce qu'il lui faut](docs/install.fr.md#laisser-votre-agent-linstaller)) :

```text
Installe Estafette (https://github.com/charlydsly/estafette-mcp) sur mon serveur.
Suis le fichier AGENTS.md du dépôt, section « Installing Estafette for a user ».
Ne me demande jamais le mot de passe de ma boîte mail : je le taperai moi-même sur la page d'installation.
```

Il s'arrête à la page d'installation et vous donne le lien et un code d'installation. Vous terminez le paramétrage vous-même : vos mots de passe ne passent jamais par la conversation.

## Compatibilité

| | Statut |
|---|---|
| **Hébergement** : mutualisé (cPanel, Plesk), VPS, cloud, machine locale | Mutualisé et VPS validés, les autres via les bêta-testeurs |
| **Serveurs mail** : tout serveur IMAP/SMTP standard avec TLS | Testé sur cPanel (O2Switch) et Zimbra, les autres via les bêta-testeurs |
| **Agents** : ChatGPT, Claude | Testés |
| **Agents** : Le Chat, Grok et autres clients MCP | Ouverts aux bêta-testeurs |

Les boîtes des fournisseurs d'accès (Orange, Free, SFR, La Poste…), iCloud, Yahoo et GMX marchent aussi : voir [Ma boîte mail](docs/mailboxes.fr.md). Outlook.com et Microsoft 365 sont hors périmètre pour l'instant : des connecteurs officiels existent. Pas d'hébergement ? Voir [Héberger Estafette gratuitement](docs/free-hosting.fr.md).

Le détail, installation par installation, est dans [Testé avec](docs/tested-with.fr.md).

**Votre hébergeur ou votre agent n'y figure pas ?** [Devenez bêta-testeur](docs/beta.fr.md) : une demi-heure, sans savoir coder, et votre essai rejoint le tableau.

## Architecture

<p align="center"><img src="docs/images/architecture.fr.png" alt="Schéma d'architecture : vos agents IA se connectent à Estafette (OAuth 2.1) puis lui font des demandes (MCP). Estafette, sur votre hébergement, lit et trie votre boîte (IMAP) et y dépose les brouillons (IMAP, SMTP), avec votre signature. Son veilleur repère chaque nouveau mail (IMAP IDLE) et prévient l'agent (webhook mail.received). Mots de passe et réglages restent dans un coffre chiffré. Aucun service tiers ne voit vos mails." width="100%"></p>

- **PHP 8.2 léger, sans framework** : fonctionne sur quasiment tous les mutualisés, livré en archive prête à l'emploi avec ses dépendances.
- **MCP sur HTTP** (spécification 2026-07-28) et **OAuth 2.1** mono-utilisateur intégré, compatible ChatGPT et claude.ai.
- **Veilleur IMAP IDLE** relancé chaque minute par cron, adapté aux limites de chaque hébergeur. Événements signés (Standard Webhooks).
- **SQLite**, secrets chiffrés au repos.

Pour aller plus loin : [installation en local](docs/try-it.fr.md), [détails serveur](docs/remote.fr.md), [alertes](docs/events.fr.md) ([dans Claude](docs/claude.fr.md)), [sécurité](SECURITY.md).

## Licence

[GNU AGPL-3.0](LICENSE). Vous êtes libre d'utiliser, d'étudier, de modifier et de partager Estafette. Si vous distribuez une version modifiée, ou la proposez à d'autres sous forme de service en ligne, vous devez publier vos modifications sous la même licence.

Le nom « Estafette » et son logo ne sont pas couverts par la licence.
