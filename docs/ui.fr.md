# Structure et apparence des pages

[English](ui.md) · [Documentation](README.fr.md)

`/setup` guide l’installation. `/authorize` permet au propriétaire d’autoriser une connexion OAuth. Dans `/settings`, il gère les agents, les alertes, le diagnostic et les mises à jour. Donner son accord dans `/settings#access` permet une tentative d’envoi du message examiné. [Déroulement de l’accord](try-it.fr.md#contrôler-les-envois).

## Fichiers

| Fichier | Responsabilité |
|---|---|
| `resources/ui/estafette.css` | Gris neutres, vert pour les actions et validations, transitions `--es-ease`. Les règles se complètent dans l’ordre du fichier. |
| `resources/ui/estafette.js` | Étapes et transitions, curseur des accès, navigation, sections repliables, dépôt et aperçu de signature, affichage des mots de passe et copie. Tester aussi sans script. |
| `resources/lang/<code>.php` | Libellés traduits. Partir de `en.php`, qui sert aussi de repli. |
| `src/Ui/Html.php` | Structure commune, champs, choix, niveaux d’accès, alertes, copie et icônes. |
| `src/Ui/Guide.php` | Adresse et onglets des agents, carte des alertes partagée entre fin d’installation et réglages. |
| `src/Ui/Lang.php` | Priorité à `?lang=`, puis au cookie et au navigateur. |

Les pages intègrent les styles et le script. Respecter la politique de sécurité et le nonce du script. Héberger les polices localement.

## Repères CSS

- **Page** — `es-page`, variantes `es-page--setup`, `es-page--settings` et `es-page--consent`, puis `es-header`, `es-brand`, `es-lang` et `es-main`.
- **Étapes** — `es-step`, `data-step`, `is-current`, `es-step__head`, `es-hero`, `es-step__title`, `es-step__intro`, `es-step__foot`. Dans `es-form`, `es-sidebar` contient `es-progress` (avec `aria-current="step"` et `is-done`) ou `es-nav`. Voir aussi `es-solo`, `es-recap` et `es-callout`.
- **Champs** — `es-field`, `es-field__label`, `es-field__hint`, `es-field__error`, `es-input`, `es-password`, `es-levels` et ses droits cumulés `es-perms`, `es-choices`, `es-choice`, `es-badge`, `es-tabs`.
- **Retours** — `es-alert--error|warning|success|info`, `es-step__status`, `is-ok`, `es-checks`, `es-check--ok|ko`, `es-tag`, `es-abilities` et `es-ability--yes|no`. Associer icône et texte accessible à chaque état.
- **Actions** — `es-button--primary|secondary|ghost|danger`, `es-copy` et `is-copied`, `es-drop` et `is-over`, `es-preview`, `es-details` et `is-closing`.
- **États** — `html.es-js` ou `html.es-nojs`, `[data-js-only]`, `[data-nojs-only]`, `is-welcome`, `is-slider`, `is-dragging`, `is-hinting` et `is-ready`. Respecter la réduction des animations.

## Visuels de la documentation

Conserver le fond clair à enveloppes discrètes, les cartes blanches avec ombre douce, les titres noirs et les repères verts de la [bannière](images/banner.fr.png). Vérifier [les flux](images/flow.fr.svg) et [l’envoi](images/delivery.fr.svg) dans les deux langues à largeur réduite. [Découvrir les six écrans clés](interface.fr.md).

## Tests de régression de la RC2

Le [plan de refonte](ux-plan.fr.md) distingue les corrections intégrées des parcours à venir. Sous 761 px, le script remplace la navigation latérale par un sélecteur natif. Sans JavaScript, liens et formulaires restent dans l’ordre du document. Seul un identifiant de rubrique peut sélectionner un panneau. Le contenu des mails reste inerte.

Après `composer install`, installez Playwright pour Python et Chromium sur la machine de développement. À la racine du dépôt, lancez `python3 tests/Browser/check.py`. Si besoin, indiquez le chemin de l’exécutable dans `CHROMIUM`. Aucune dépendance navigateur sur le serveur. Les tests produisent des pages PHP temporaires, simulent les réponses intermédiaires de l’installation et vérifient le débordement interne, l’historique, le focus et les modifications non enregistrées. Répétez manuellement à 200 % de zoom et sur des appareils physiques.

## Premier usage · RC3

- L’installation passe à quatre étapes et un récapitulatif modifiable. Le nom, la signature, la langue et le fuseau sont facultatifs. Le niveau Brouillons reste sélectionné par défaut.
- Le guide distingue le test IMAP, la copie de l’adresse, l’autorisation et la première lecture. Le test manuel du brouillon dépend des droits. En cas d’échec final, les secrets sont à ressaisir.

## Réglages · RC4

- Les réglages s’ouvrent sur **Vue d’ensemble**. La rubrique **À valider** conserve le lien `/settings#access`. Elle affiche les demandes par échéance, les copies cachées, les liens en texte et le temps restant. Après accord, l’agent doit répéter sa tentative avant l’échéance initiale.
- **Agents et droits** distingue le plafond de la boîte, la limite de chaque connexion et ses droits effectifs. **Règles d’envoi** refuse une liste restreinte vide.

Les liens `#overview`, `#access`, `#agents` et `#rules` ouvrent ces vues. Sans JavaScript, les rubriques se suivent et l’échéance est en UTC. Avec JavaScript, le décompte utilise l’heure du serveur et l’heure limite est locale. Actualisez pour voir les décisions prises ailleurs. Le serveur vérifie chaque décision.

## Autonomie · RC5

- L’éditeur de signature propose texte simple, HTML et aperçus clair et sombre. Un test séparé, à confirmer, envoie la signature enregistrée à la boîte du propriétaire.
- Les alertes distinguent l’état du veilleur, les abonnements webhook et la réception à vérifier. Le diagnostic propose un test IMAP en lecture seule et un rapport technique replié.
- L’écran de connexion distingue une session expirée d’un mauvais mot de passe. Les mises à jour distinguent une source indisponible, une absence d’archive compatible et une version vérifiée.

## Vérifier la RC6

Depuis la racine avec PHP, les dépendances Composer, Playwright pour Python et Chromium, lancer `python3 tests/Browser/check.py` pour contrôler les parcours, le clavier et le texte agrandi. Puis lancer `python3 tests/Browser/screenshots.py` pour renouveler les 12 images du guide et les deux captures des README. Avec un répertoire de sortie en argument, le script y enregistre les 24 états dans les deux langues et aux deux largeurs. Les données et la réponse de vérification de la boîte sont simulées.

## Contrôle WebKitGTK

Sur Linux avec GTK 3, PyGObject, WebKit2 4.1 et Xvfb, lancer `xvfb-run -a python3 tests/Browser/webkit.py` depuis la racine après installation des dépendances Composer. Vérifier les quatre largeurs et les titres mobiles dans les deux langues. Les essais Safari et lecteurs d’écran restent distincts.
