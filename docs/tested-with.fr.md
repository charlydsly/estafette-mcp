# Testé avec

[English version](tested-with.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Ce tableau se remplit à partir d'installations réelles, une ligne par combinaison hébergement, serveur mail et agent. Vous avez essayé une autre combinaison ? [Devenez bêta-testeur](beta.fr.md). Chaque résultat vaut uniquement pour la version indiquée.

✅ fonctionne · ⚠️ fonctionne avec des réserves · ❌ ne fonctionne pas

| Hébergement | Type | Serveur mail | Agent | Version | Résultat | Testé par |
|---|---|---|---|---|---|---|
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | ChatGPT (web et iPhone) | 0.4.0-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | Claude (claude.ai) | 0.4.0-alpha | ✅ Tout fonctionne sauf les alertes, que Claude ne gère pas encore | mainteneur, déc. 2026 |
| OVH | VPS Ubuntu 24.04, Docker | Zimbra | ChatGPT | 0.5.1-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |

## 1.0.0-rc.8

**Préversion.** Après chaque essai, remplacer « À faire » par la date, la révision ou le SHA-256, le client et sa version, le résultat et les réserves. Utiliser une ligne par appareil si les résultats diffèrent. Ne publier aucune adresse privée.

| Installation | ChatGPT | Claude | Routine Claude | Suivi sur sept jours |
|---|---|---|---|---|
| Mutualisé · ZIP | À faire | À faire | À faire | À faire |
| VPS · Docker | À faire | À faire | À faire | À faire |

[Procédure et critères](validation.fr.md). Les essais locaux avec GreenMail ne remplissent aucune case de ce tableau.

### Contrôles locaux du ZIP public

Révision `4da46de` · SHA-256 `42825026a8ea651b35930f3c7ce4ed350782ab522c5d1a30c1209e976331ea20`.

- **Intégration** — 40 tests et 292 assertions réussis avec PHP 8.4 et GreenMail sur les classes extraites du ZIP, avec PHPUnit du dépôt.
- **Mise à jour réseau** — La 0.7.0-alpha a détecté la RC8 sur GitHub, téléchargé et installé le ZIP puis restauré la 0.7.0-alpha. Le banc de test a fourni le proxy HTTPS aux flux PHP. Le réseau direct de l’hébergeur reste à vérifier.
- **Docker local** — PHP 8.3 et Apache avec les fichiers du ZIP public. Après remplacement du conteneur, le même volume a conservé la configuration, la signature, le jeton de test et ses restrictions. La découverte OAuth a répondu 200 et MCP sans jeton a répondu 401 avant et après. Le test utilise les dépendances du ZIP, car le téléchargement Composer dans le conteneur a échoué sur la chaîne TLS du Cloud.
- **Relève IMAP** — GreenMail isolé, 40 messages puis 60 pendant une pause. Après reprise, 100 événements distincts récupérés par lots de 17, aucun manquant et aucun nouvel événement à la relève suivante. Ce test court ne mesure ni les webhooks externes ni sept jours de fiabilité.
- **Performances** — Sur 101 dossiers sans LIST-STATUS, 104 commandes et 4,69 s avec compteurs, 3 commandes et 97 ms sans compteurs. Utiliser `list_folders` avec `include_counts=false` pour découvrir les noms seuls. Un fil de 100 messages a demandé 9 commandes et 407 ms pour ses résumés. Mesures ponctuelles locales à reproduire chez les hébergeurs.

## 1.0.0-rc.7.1

PHP 8.4 et GreenMail en local, tests unitaires PHP 8.2 et 8.3, Chromium en français et anglais sur neuf largeurs avec et sans JavaScript, WebKitGTK et connecteur local. Les essais dans ChatGPT et Claude sur ordinateur et téléphone restent à effectuer.

## 1.0.0-rc.7

Essais locaux sur données de test. PHP 8.4 avec GreenMail, 220 tests. PHP 8.2 et 8.3, 182 tests unitaires chacun. Chromium en deux langues avec et sans JavaScript sur neuf largeurs. WebKitGTK 2.52.6 sur Linux, 112 contrôles de mise en page en français et anglais à 320, 390, 768 et 1 280 px. Le rendu sur Safari et téléphone reste à vérifier. [Revue et limites](review.fr.md).

Sur la révision `03d3ba7`, le ZIP local a passé les contrôles d’installation et les allers-retours depuis la 0.7.0-alpha publiée, la 0.9.0-alpha, la RC5 et la RC6. Dans un conteneur Apache existant avec le code du ZIP RC7 monté en lecture seule, découverte OAuth HTTP 200 et accès MCP sans jeton HTTP 401. La construction Docker complète reste à vérifier en CI. Les dépendances sont inchangées depuis le [dernier audit automatisé](https://github.com/charlydsly/estafette-mcp/actions/runs/50001360661).

GreenMail local, un essai du fil de 100 messages en mode compact. Un appel MCP, 21 commandes IMAP après connexion, 98 715 octets et environ 933 ms. Pic mémoire signalé par PHPUnit sur la suite PHP 8.4 complète de 30 Mo. Ces valeurs ne prédisent ni la latence ni la mémoire requise chez votre hébergeur.

## 1.0.0-rc.6

Pages PHP avec données fictives en français et anglais. Chromium avec et sans JavaScript, texte agrandi à 200 % sur les largeurs 320, 768 et 1 280 px. Contrôle de mise en page Firefox ESR avec JavaScript à 320, 390, 768, 844 et 1 280 px. Sur 19 états à 390 et 1 280 px par langue, axe-core 4.10.3 ne signale aucune violation des règles activées. Ces tests automatisés ne garantissent pas la conformité. [Essais terrain à mener](ux-plan.fr.md#sessions-rc6).

## 1.0.0-rc.5

Tests unitaires sous PHP 8.2 et 8.3, suite complète sous PHP 8.4 avec GreenMail jetable, dont un test HTTP du diagnostic IMAP. Test de signature avec transport simulé. Chromium vérifie les deux langues sur neuf largeurs. Les rendus des clients mail et la réception chez un agent réel restent à vérifier.

## 1.0.0-rc.4

Tests locaux sous PHP 8.2 et 8.3 (unitaires), PHP 8.4 (GreenMail jetable) et Chromium. Vérifications des listes vides, des Cci, des liens inertes, de l’échéance et de la navigation sur neuf largeurs. Les essais sur téléphone physique restent à faire.

## 1.0.0-rc.3

Tests locaux sous PHP 8.2 et 8.3 (unitaires), PHP 8.4 (avec GreenMail jetable) et Chromium (neuf largeurs, deux langues, avec et sans JavaScript). Les réponses intermédiaires sont simulées dans le navigateur. Le raccordement à un assistant réel reste à vérifier.

## 1.0.0-rc.2

PHP 8.4 avec GreenMail jetable et Chromium 156 en local. Les [tests du navigateur](ui.fr.md) utilisent des données fictives. Appareils physiques, lecteurs d’écran et validation terrain restent à tester.

## 1.0.0-rc.1 · validation en cours

Essais locaux réussis sur PHP 8.4 avec GreenMail, ZIP vierge et aller-retour depuis la 0.9.0-alpha. Le ZIP a aussi été chargé dans un conteneur Apache de test isolé. La découverte OAuth répond et le point MCP refuse les requêtes sans jeton. Ces résultats ne remplacent pas les essais hébergés.

| Hébergement | Boîte de test prévue | ChatGPT | Claude | Installation autonome | Suivi réel de 7 jours |
|---|---|---|---|---|---|
| Mutualisé ZIP | cPanel | À faire | À faire | À chronométrer | À faire |
| VPS Docker | Zimbra | À faire | À faire | À chronométrer | À faire |

Les rendus Gmail, Outlook et Apple Mail et la revue externe restent ouverts. [Protocole et critères](validation.fr.md)

## Pas encore testé

On cherche en priorité :

- **Hébergeurs mutualisés** : OVH, Infomaniak, Hostinger, PlanetHoster, LWS, Ionos, et tout panneau Plesk.
- **Serveurs mail** : Postfix et Dovecot, Mailcow, Mail-in-a-Box, Stalwart.
- **Agents** : Le Chat, Grok, Claude Desktop, Claude Code, et tout autre client MCP avec OAuth.
- **Alertes dans Claude** (0.7.0-alpha) : par une routine ou un channel Claude Code ([claude.fr.md](claude.fr.md)).

Hors périmètre : Gmail et Microsoft 365, qui ont leurs connecteurs officiels.
