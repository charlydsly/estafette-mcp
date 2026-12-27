# Testé avec

[English version](tested-with.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Ce tableau se remplit à partir d'installations réelles, une ligne par combinaison hébergement, serveur mail et agent. Vous avez essayé une autre combinaison ? [Devenez bêta-testeur](beta.fr.md). Chaque résultat vaut uniquement pour la version indiquée.

✅ fonctionne · ⚠️ fonctionne avec des réserves · ❌ ne fonctionne pas

| Hébergement | Type | Serveur mail | Agent | Version | Résultat | Testé par |
|---|---|---|---|---|---|---|
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | ChatGPT (web et iPhone) | 0.4.0-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | Claude (claude.ai) | 0.4.0-alpha | ✅ Tout fonctionne sauf les alertes, que Claude ne gère pas encore | mainteneur, déc. 2026 |
| OVH | VPS Ubuntu 24.04, Docker | Zimbra | ChatGPT | 0.5.1-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |

## 1.0.0-rc.9 · ZIP public

[Préversion](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.9) · révision `975e8c3` · SHA-256 `de669eda78219957d45a2ed39af87aca142d80d46a54ed077799c612280e4caf`.

**Décision provisoire — différer la stable.** Le ZIP publié inclut CommonMark 2.11.5. Il faut encore livrer le correctif des signatures ci-dessous et poursuivre le [protocole terrain](validation.fr.md).

- **Mise à jour réseau.** Sur une installation isolée de la RC8 publique, détection de la RC9 sur GitHub, contrôle de l’empreinte attendue, téléchargement via le proxy de développement, installation et retour en RC8. Configuration et témoin de stockage identiques aux deux étapes. Le code installé correspond au ZIP public.
- **Conteneur.** ZIP monté en lecture seule sur PHP/Apache. Le remplacement du conteneur avec le même volume a conservé la configuration, la signature, les restrictions et le jeton. Découverte OAuth en HTTP 200 et MCP sans jeton en 401 avant et après. Le VPS reste à tester.
- **Relève GreenMail.** 101 dossiers et 1 000 messages fictifs. 49 événements avant l’interruption, 951 à la reprise puis zéro. Lecture par pages de 17, 1 000 objets de test distincts, aucun manque ni doublon. Pic PHP de 14 Mio. Cette mesure locale ne couvre pas sept jours ni une livraison webhook réelle.
- **Navigateur.** Chromium avec deux sessions isolées sur le serveur PHP local, en français à 390 px et en anglais à 320 px. Code erroné refusé, code valide accepté, ancien accès aux réglages fermé, nouvelle signature enregistrée. Rejouer avec `python3 tests/Browser/live.py` depuis la racine du dépôt.

### Incident HTTP du tag

Les [journaux du premier essai](https://github.com/charlydsly/estafette-mcp/actions/runs/52088751258/attempts/1) montrent une connexion acceptée et un cookie reçu. Ensuite, le test des réglages a vu un corps vide et le test MCP un statut cURL de zéro, sans réponse HTTP. La [relance](https://github.com/charlydsly/estafette-mcp/actions/runs/52088751258/attempts/2) a réussi sur le même commit. Le banc partageait un serveur sur le port 8766, convertissait un échec cURL en chaîne vide et ne conservait ni erreur de transport ni état du processus dans les journaux CI.

L’arrêt contrôlé du serveur juste après la connexion reproduit les deux échecs à l’identique. Cela explique la cascade possible. Le déclencheur historique reste indéterminé. Les 40 répétitions sans injection sur PHP 8.2.36 et 8.3.37 ont réussi. Les machines GitHub utilisaient 8.2.37 et 8.3.38.

Après isolation du serveur, du port et des fichiers par scénario, la même interruption signale cURL 7 et le signal 15 pour les réglages, puis MCP réussit. Aucun nouvel essai automatique. Les 24 passages aléatoires sur PHP 8.2 et 8.3 et quatre suites simultanées sous PHP 8.4 passent. Au prochain incident, consulter la méthode, le chemin, le délai, le code cURL et le statut du processus avant toute relance.

### Signature et identité de l’expéditeur

Sur le ZIP public, deux formulaires concurrents modifient la signature alors que le verrou est encore retenu. Un verrou indisponible provoque un HTTP 400 mais laisse la nouvelle signature avec l’ancien nom. Après correction locale, les modifications attendent le verrou. Les tests de refus d’écriture vérifient la restauration des signatures HTML et texte lors de la création, du remplacement et de la suppression. Ce mécanisme de restauration ne couvre pas une interruption brutale du processus entre deux écritures.

**Contre-vérification locale hors ZIP** — révisions `98c3cd5` et `c718597`. 232 tests et 1 605 assertions sous PHP 8.4 avec GreenMail, 191 tests unitaires sous PHP 8.2 et 8.3, six tests du connecteur et contrôles Chromium sur neuf largeurs dans les deux langues, avec et sans JavaScript. Le parcours de récupération a également réussi sur la version corrigée. Vérifier la prochaine archive et ses tests GitHub avant diffusion.

## 1.0.0-rc.9 · candidate locale

Révision `9e4c286` · ZIP local · SHA-256 `f2bd6aae22fbd3bebef80f29c5d28b212b699c679e197574e030132c74b40ad9`.

- **Code et interface.** 230 tests sous PHP 8.4 avec GreenMail, dont 41 tests d’intégration. 189 tests unitaires sous PHP 8.2 et 8.3. Six tests Node pour le connecteur Claude Code. Chromium en français et anglais sur neuf largeurs avec et sans JavaScript. 104 contrôles de mise en page WebKitGTK.
- **Installation et restauration.** Vérification du ZIP et aller-retour depuis 0.7.0-alpha, 0.9.0-alpha, RC6, RC7, RC7.1 et le ZIP public RC8. Reprise des anciennes validations web testée séparément depuis RC7. Le ZIP RC9 monté dans l’environnement Docker local PHP/Apache a conservé les réglages, la signature, les droits et le jeton après remplacement du conteneur.
- **Relève.** 40 messages, puis 60 pendant l’arrêt. À la reprise, 100 événements uniques au total et aucun doublon au passage suivant.
- **Dépendances.** Après ces essais locaux, l’audit Composer sur GitHub Actions a signalé `PKSA-pfdn-kcbw-n4m7`. La préversion remplace `league/commonmark` 2.10.11 par 2.11.5. Pour vérifier le téléchargement public, utilisez l’empreinte jointe à la préversion.
- **À valider.** Hébergement mutualisé, VPS OVH, boîte réelle, ChatGPT, Claude, mise à jour par le réseau, suivi sur sept jours et revue indépendante restent au [protocole terrain](validation.fr.md).

Deux passages GreenMail par version, en inversant l’ordre des ZIP. Pic mémoire de 14 Mio et mêmes nombres de commandes sur les deux versions. Les temps en millisecondes sont indicatifs.

| Opération | Commandes | RC8 (ms) | RC9 (ms) |
|---|---:|---:|---:|
| 101 dossiers sans compteurs | 3 | 91,4 / 89,6 | 97,9 / 90,0 |
| 101 dossiers avec compteurs | 104 | 4623,5 / 4635,2 | 4568,1 / 4714,0 |
| Liste de 20 messages | 5 | 195,3 / 185,2 | 191,9 / 184,7 |
| Recherche de 20 messages | 6 | 232,8 / 226,6 | 232,6 / 248,6 |
| Fil de 100 messages | 9 | 358,1 / 395,3 | 406,2 / 378,9 |
| Extraits du fil | 13 | 553,4 / 547,6 | 569,5 / 593,9 |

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
