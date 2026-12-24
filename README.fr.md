<p align="center"><img src="docs/images/banner.fr.png" alt="Estafette" width="100%"></p>

[English](README.md) · [Installer](docs/install.fr.md) · [Documentation](docs/README.fr.md) · [Historique](CHANGELOG.fr.md) · [Feuille de route](ROADMAP.fr.md)

# Votre assistant prépare les réponses. Vous gardez le dernier mot.

> « À qui dois-je encore répondre ? Retrouve le devis reçu jeudi et prépare une réponse pour demander un délai. »

**Estafette relie votre boîte mail à ChatGPT ou à Claude.** Posez votre question comme vous le feriez à un collègue. Votre assistant retrouve les échanges, en résume les points importants et dépose sa proposition **dans le dossier Brouillons de votre messagerie habituelle**.

Ouvrez le brouillon sur votre téléphone, changez une phrase et envoyez-le quand vous êtes prêt.

[Ma boîte est-elle compatible ?](docs/mailboxes.fr.md) · [Faire un premier essai](docs/first-steps.fr.md)

## De votre demande à vos brouillons

![Votre assistant prépare une demande de délai pour le devis. Estafette enregistre sa réponse dans vos brouillons. Vous la relisez et décidez de l’envoyer.](docs/images/draft.fr.svg)

## Vous choisissez qui envoie le mail

Par défaut, votre assistant vous montre le mail et attend votre accord dans la conversation. Répondez par écrit ou utilisez le bouton proposé par votre assistant. Vous restez dans la même conversation.

![Les trois modes d’envoi dans Estafette](docs/images/rules.fr.png)

[Découvrir les six écrans clés](docs/interface.fr.md)

## Trois façons de gagner du temps

| Quand… | Demandez à votre assistant… |
|---|---|
| Vous revenez de congé | « Regroupe les demandes de la semaine par client. Indique les échéances et cite les messages concernés. » |
| Vous cherchez un chiffre | « Retrouve le dernier devis en PDF et compare le montant à celui du mois dernier. » |
| Une réunion se décale | « Reprends le fil de jeudi et prépare une réponse avec les deux nouveaux créneaux que je viens de te donner. » |

**Gardez votre adresse, votre application et vos habitudes.** Estafette est un logiciel libre que vous installez sur votre hébergement. Vous choisissez ce que chaque assistant peut faire, de la simple lecture à l’envoi sous conditions. Vous pouvez retirer son accès à tout moment.

Votre courrier reste chez votre fournisseur. L’assistant reçoit les informations qu’il consulte. [Comprendre le trajet de vos données](SECURITY.md#français)

**La RC9 est en test.** Le téléchargement ci-dessous reste celui de la RC8. En RC8 et versions antérieures, utilisez `php bin/estafette password` sur le serveur. Supprimez tout ancien fichier `storage/reset-password.txt`, y compris avant un retour en arrière.

> **[Télécharger la préversion 1.0.0-rc.8](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.8)** · Choisissez le fichier `estafette-1.0.0-rc.8.zip`. Les essais terrain se poursuivent. Utilisez une boîte de test.

## Choisir une installation

| Votre situation | Parcours |
|---|---|
| Hébergement mutualisé avec PHP 8.2+ | [Installer le ZIP publié](docs/install.fr.md#sur-un-hébergement-web) sans Composer. Seul `public/` doit être accessible sur le Web. |
| VPS avec Docker | [Construire depuis le dépôt](docs/install.fr.md#sur-un-vps) et conserver le volume `/data`. |
| Claude Desktop, Claude Code ou IDE en local | [Utiliser stdio](docs/try-it.fr.md) sans exposer de serveur public. |
| Installation assistée par Codex ou Claude Code | [Copier la consigne](docs/install.fr.md#laisser-votre-agent-linstaller) et saisir vous-même les mots de passe. |

Vérifiez [les prérequis de votre boîte](docs/mailboxes.fr.md) et les [options d’hébergement](docs/free-hosting.fr.md). Pour un accès distant, ouvrez `/setup` en HTTPS puis ajoutez à votre agent l’adresse qui se termine par `/mcp`. Autorisez la connexion avec le mot de passe **Estafette**. Ne communiquez jamais le mot de passe de la boîte à un agent.

## Définir les droits

| Mode | Qui envoie le mail ? |
|---|---|
| Brouillons · `draft` | Vous, depuis votre messagerie. |
| **Envoi avec confirmation · `confirm`** (par défaut à l’installation) | L’assistant après votre accord dans la conversation. |
| Envoi sans confirmation · `send` | L’assistant peut envoyer directement dans les limites fixées. |

**Lecture seule** (`read`) interdit toute modification. Pour les autres modes, le classement et la corbeille se règlent séparément.

Dans `/settings`, limitez chaque connexion OAuth sous le plafond global. Vous pouvez imposer les brouillons pour les transferts ou les destinataires hors liste, y compris en copie cachée. Aucun outil ne propose de suppression définitive.

L’assistant recueille votre accord. Estafette vérifie que le message correspond à l’aperçu, mais ne peut pas vérifier votre réponse. Pour garder la main sur chaque envoi, choisissez **Brouillons**. [Règles et reprises](docs/try-it.fr.md#contrôler-les-envois).

![Du brouillon à l’envoi selon vos règles](docs/images/delivery.fr.svg)

## Ce que vous pouvez demander

Vous avez corrigé un brouillon sur votre téléphone entre deux demandes ? En cas de conflit, demandez à votre assistant de relire la dernière version. Lors d’une révision avec `update_draft`, il déplace le brouillon précédent dans **Estafette Versions**.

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
