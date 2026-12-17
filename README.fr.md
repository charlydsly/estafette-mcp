<p align="center"><img src="docs/images/banner.fr.png" alt="Estafette" width="100%"></p>

[English](README.md) · [Installer](docs/install.fr.md) · [Documentation](docs/README.fr.md) · [Historique](CHANGELOG.fr.md) · [Feuille de route](ROADMAP.fr.md)

# Votre boîte mail dans ChatGPT, Claude et les autres agents MCP

Estafette relie **une boîte IMAP/SMTP** à vos assistants. Vous l’installez sur votre hébergement et vous continuez à utiliser votre messagerie habituelle. Par défaut, l’agent prépare des brouillons que vous relisez et envoyez vous-même.

> **Quelle version allez-vous installer ?** Cette révision est en **1.0.0-rc.6**. Le [dernier ZIP publié](https://github.com/charlydsly/estafette-mcp/releases/tag/v0.7.0-alpha) est la **0.7.0-alpha**. Il précède les correctifs de la 0.7.1 et les contrôles décrits ci-dessous. Pour essayer la RC, utilisez les [sources](docs/try-it.fr.md) ou [Docker](docs/install.fr.md#sur-un-vps). La validation en conditions réelles reste en cours.

## Estafette en images

![Vue d’ensemble avec une demande en attente](docs/images/overview.fr.png)

[Découvrir les six écrans clés](docs/interface.fr.md)

## Un premier essai

> Retrouve mes échanges sur le devis, y compris dans les archives. Résume les points en suspens et prépare une réponse pour jeudi. Garde-la en brouillon.

Ouvrez le dossier Brouillons dans votre messagerie. Demandez ensuite à l’agent de modifier la date et de conserver les pièces jointes. Avec `update_draft`, Estafette vérifie la version du brouillon et déplace l’ancienne dans **Estafette Versions**. Si vous avez aussi modifié le message sur votre téléphone, demandez à l’agent de relire la dernière version en cas de conflit.

![Du message rédigé au brouillon ou à l’envoi selon vos règles](docs/images/delivery.fr.svg)

## Choisir une installation

| Votre situation | Parcours |
|---|---|
| Hébergement mutualisé avec PHP 8.2+ | [Installer le ZIP publié](docs/install.fr.md#sur-un-hébergement-web) sans Composer. Seul `public/` doit être accessible sur le Web. |
| VPS avec Docker | [Construire depuis le dépôt](docs/install.fr.md#sur-un-vps) et conserver le volume `/data`. |
| Claude Desktop, Claude Code ou IDE en local | [Utiliser stdio](docs/try-it.fr.md) sans exposer de serveur public. |
| Installation assistée par Codex ou Claude Code | [Copier la consigne](docs/install.fr.md#laisser-votre-agent-linstaller) et saisir vous-même les mots de passe. |

Vérifiez [les prérequis de votre boîte](docs/mailboxes.fr.md) et les [options d’hébergement](docs/free-hosting.fr.md). Pour un accès distant, ouvrez `/setup` en HTTPS puis ajoutez à votre agent l’adresse qui se termine par `/mcp`. Autorisez la connexion avec le mot de passe **Estafette**. Ne communiquez jamais le mot de passe de la boîte à un agent.

## Définir les droits

| Niveau | Lire et chercher | Trier et rédiger | Envoyer | Corbeille |
|---|:---:|:---:|:---:|:---:|
| `read` | ✓ | | | |
| **`draft`** (par défaut) | ✓ | ✓ | | |
| `send` | ✓ | ✓ | ✓ | |
| `delete` | ✓ | ✓ | ✓ | ✓ |

Dans `/settings`, limitez chaque connexion OAuth sous le plafond global. Vous pouvez imposer les brouillons pour les transferts ou les destinataires hors liste, y compris en copie cachée. Aucun outil ne propose de suppression définitive.

**Accord facultatif avant envoi.** Vérifiez le message dans `/settings#access`. L’accord autorise une seule tentative dans les dix minutes suivant la demande. L’agent doit répéter l’opération à l’identique. Un accord seul ne déclenche aucun envoi. [Comprendre les règles et les reprises](docs/try-it.fr.md#contrôler-les-envois).

## Ce que vous pouvez demander

- **Lire et classer** sans marquer les messages comme lus. Recherchez, comptez, déplacez ou suivez un [fil compact](docs/try-it.fr.md#lire-un-fil-et-réviser-un-brouillon).
- **Préparer un message** avec votre signature HTML. Consultez des PDF, DOCX, ODT, textes ou images et réutilisez un fichier déjà joint à un mail.
- **Suivre les arrivées** dans les dossiers surveillés. Activez le [veilleur et les événements MCP](docs/events.fr.md). Pour Claude, choisissez une [routine ou un channel](docs/claude.fr.md).
- **Diagnostiquer un incident** dans les réglages. Vérifiez le rapport avant partage. Les installations ZIP compatibles peuvent aussi installer une version publiée et restaurer le code précédent.

## Où passent vos données ?

![Accès distant et local, données privées et alertes facultatives](docs/images/flow.fr.svg)

La boîte reste chez votre fournisseur. Votre agent reçoit les données que ses outils consultent. Les alertes peuvent transmettre des en-têtes à un service externe. Protégez `config.php`, `storage/` et leurs sauvegardes. [Données conservées et signalement privé](SECURITY.md#français).

## Participer à la validation

Consultez les [essais par version](docs/tested-with.fr.md), le [protocole de la RC](docs/validation.fr.md) et le [guide bêta](docs/beta.fr.md). Pour un retour ou une correction, voir [Contribuer](CONTRIBUTING.md#français).

## Licence

[GNU AGPL-3.0](LICENSE). Si vous proposez une version modifiée sur un réseau, donnez à ses utilisateurs accès au code source correspondant selon les termes de la licence. Le nom Estafette et son logo sont exclus de cette licence.
