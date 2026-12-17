# Testé avec

[English version](tested-with.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Ce tableau se remplit à partir d'installations réelles, une ligne par combinaison hébergement, serveur mail et agent. Vous avez essayé une autre combinaison ? [Devenez bêta-testeur](beta.fr.md). Chaque résultat vaut uniquement pour la version indiquée.

✅ fonctionne · ⚠️ fonctionne avec des réserves · ❌ ne fonctionne pas

| Hébergement | Type | Serveur mail | Agent | Version | Résultat | Testé par |
|---|---|---|---|---|---|---|
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | ChatGPT (web et iPhone) | 0.4.0-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |
| O2Switch | Mutualisé, cPanel, archive zip | cPanel | Claude (claude.ai) | 0.4.0-alpha | ✅ Tout fonctionne sauf les alertes, que Claude ne gère pas encore | mainteneur, déc. 2026 |
| OVH | VPS Ubuntu 24.04, Docker | Zimbra | ChatGPT | 0.5.1-alpha | ✅ Tout fonctionne, alertes comprises | mainteneur, déc. 2026 |

## 1.0.0-rc.7

Essais locaux sur données de test. PHP 8.4 avec GreenMail, 220 tests. PHP 8.2 et 8.3, 182 tests unitaires chacun. Chromium en deux langues avec et sans JavaScript sur neuf largeurs. WebKitGTK 2.52.6 sur Linux, 112 contrôles de mise en page en français et anglais à 320, 390, 768 et 1 280 px. Le rendu sur Safari et téléphone reste à vérifier. [Revue et limites](review.fr.md).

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
