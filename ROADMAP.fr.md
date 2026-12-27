# Feuille de route

[English version](ROADMAP.md) · [Documentation](docs/README.fr.md) · [Versions](CHANGELOG.fr.md)

Les jalons initiaux définissent les objectifs. Consultez l’historique pour les changements intégrés.

| Étape | Version | Ce qui est construit | Critère pour passer à la suite |
|---|---|---|---|
| 0 · Cadrage | avant tout code | Plan, décisions, nom, licence (AGPL-3.0) | Décisions tranchées ✅ |
| 1 · Lecture | v0.1-alpha | Cœur IMAP léger en PHP, sans framework ; outils de lecture et de rangement | Fonctionne sur une vraie boîte en mutualisé |
| 2 · Envoi et signature | v0.1 | Envoi, réponse, brouillons, Markdown ; signature HTML ; mode brouillon par défaut | Signature correcte dans Gmail, Outlook et Apple Mail |
| 3 · Distant et sécurisé | v0.2 | Transport HTTP, OAuth 2.1, archive pour mutualisé et image Docker ; ChatGPT et Claude | Revue de sécurité par un tiers |
| 4 · Événements | v0.3 | MCP Events (webhook, relève) ; écoute IMAP IDLE relancée par cron | Aucun mail manqué sur 7 jours |
| 5 · Grand public | v1.0 | Assistant d'installation par type d'hébergement, documentation, installation par un agent | Installé en moins de 15 minutes par des personnes qui ne codent pas |

**État actuel.** Les cinq étapes sont disponibles à l’essai sur `main`. [Préversion RC10](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.10). Les résultats sur le terrain concernent les versions testées.

**1.0.0-rc.10 · validation en cours.** Le [protocole](docs/validation.fr.md) couvre les signatures, les témoins sur sept jours, la revue indépendante et les installations chronométrées. Les résultats locaux figurent dans la [matrice](docs/tested-with.fr.md). Les simulations ne valident pas la semaine de suivi réel. Les critères de publication stable restent ouverts.

**0.9.0-alpha intégrée.** Les [contrôles d’envoi](docs/try-it.fr.md#contrôler-les-envois) et les [filtres de routine](docs/claude.fr.md) sont disponibles. La boîte jetable couvre l’envoi après accord et le repli en brouillon. Les tests locaux couvrent notamment les plafonds distincts, la révocation, l’expiration, la rotation du journal et la reprise de nuit. Restent à essayer avec deux clients OAuth sur hébergement réel et une routine Claude de test.

**Mesures de la 0.8.0-alpha en développement.** Sur GreenMail local, un fil synthétique de 100 messages en mode compact a demandé 1 appel MCP et 21 commandes IMAP après connexion. La réponse JSON complète pesait 98 715 octets pour 792 caractères de corps, contre 166 909 octets avant réduction des en-têtes dans cette même version. Durée indicative sur une exécution locale de 942 ms. Pour reproduire la mesure, lancez le test d’intégration `testHundredMessageConversationInOneMcpCall` avec `ESTAFETTE_BENCHMARK=1` sur un serveur **jetable**. La suite vide les dossiers de test.

Les simulations vérifient 100 dossiers en une commande LIST-STATUS, deux répartitions de résultats dans 250 000 messages avec PARTIAL, le repli sans ces extensions et la lecture du texte après une pièce jointe volumineuse. Les tests de brouillons couvrent une version périmée et la perte de connexion pendant le déplacement. **À valider sur le terrain** avec des comptes de test dédiés sur hébergements mutualisés et VPS, notamment les extensions annoncées, la latence et la modification simultanée depuis un téléphone. Les essais d’hébergement des versions précédentes ne valident pas ces nouveautés.

## Jalons et vérifications restantes

Le [comparatif](docs/comparatif.fr.md) conserve les mesures de départ et les quatre révisions étudiées. Les changements jusqu’à la 0.9 sont intégrés. Les critères de sortie de la v1 restent ouverts.

| Version | Travaux | Validation |
|---|---|---|
| 0.7.1-alpha · correctifs | Droit de mise à la corbeille sur le dossier réel, UIDVALIDITY, quota partagé, clés de répétition des envois et brouillons, journal minimal, reprise IMAP, événements et livraisons atomiques, recherche par fenêtres | Coupures, doublons, concurrence, migration de quota, dossiers localisés, reprise de plus de 100 événements, boîte simulée de 250 000 messages |
| 0.8.0-alpha · performances et usage | Mesurer la latence et les commandes IMAP sur serveurs réels, PARTIAL si disponible, LIST-STATUS, lecture MIME ciblée, fils compacts avec budget de texte et archives en option, modification de brouillons avec contrôle de version, erreurs structurées, diagnostic de santé et rapport anonymisé prévisualisable | Boîtes denses et clairsemées, 100 dossiers, 100 échanges, documents volumineux, édition concurrente depuis un téléphone, nombre d’appels et volume MCP |
| 0.9.0-alpha · contrôle | Droits par connexion sous le plafond global, accord explicite lié au message final, règles sur les destinataires et transferts, historique minimal avec rotation, réglages des routines par dossier, horaires, fréquence et niveau de détail | Deux agents aux droits distincts, révocation, refus et expiration de l’accord, repli en brouillon, relance après incident |
| 1.0 · validation | Signatures Gmail, Outlook et Apple Mail, revue externe, suivi pendant 7 jours, installation autonome en moins de 15 minutes | Actualiser la matrice hébergeur, boîte, agent et version, sur mutualisé et VPS |
| Après 1.0 | OAuth fournisseur Google et Microsoft personnel, multi-comptes, alias et signatures multiples, envoi programmé et annulation avant départ, invitations ICS en lecture seule, libellés selon les capacités du serveur, modèles et rappels | Vérifier les cas d’usage avec les bêta-testeurs et documenter les coûts de support |

### Vérifications à conserver

- Comparer sur sept jours les mails témoins effectivement déposés, les événements uniques et les accusés de chaque consommateur. Mesurer pertes, répétitions, retard médian, 95e percentile et rattrapage. Inclure arrêt du cron, dossier indisponible, webhook en échec, lots de 51 messages, renouvellement de jeton et réinitialisation de dossier. Documenter les messages retirés avant observation.
- Tester le ZIP livré dans un répertoire vierge, le passage de la version précédente et le retour arrière. Ajouter la signature indépendante des livrables et la provenance, puis des tests génératifs sur MIME, encodages, pièces jointes et réponses IMAP.
- Explorer selon les retours les contacts, statistiques, annulation des déplacements, lecture de formats supplémentaires, alertes de contenu sensible, documentation MCP à la demande et cache facultatif avec purge. Mesurer avant de stocker une copie locale du courrier.
- Garder PHP 8.2+, SQLite, le ZIP, Docker, cron et les outils MCP séparés. Préserver la limite entre signaler une arrivée et lancer un agent. Le tri intelligent reste chez l’agent. Éviter les dépendances obligatoires à un service externe, un modèle ou un processus permanent.

## Stratégie de test

- **La v1** doit être validée sur un mutualisé et un VPS, avec ChatGPT et Claude.
- **Les autres hébergeurs et agents** (Le Chat, Grok, Muse…) sont couverts par des bêta-testeurs, qui remontent leurs résultats dans le tableau [Testé avec](docs/tested-with.fr.md). Voir [Devenir bêta-testeur](docs/beta.fr.md).

## Plan de refonte UX et interface

[Audit, parcours et critères de validation](docs/ux-plan.fr.md) · [Guide des composants](docs/ui.fr.md)

| Jalon | Périmètre | Critère de sortie |
|---|---|---|
| 1.0.0-rc.2 · fondations | Adaptation aux écrans, DA, accessibilité, navigation, consentement fidèle et résultat des décisions | Deux langues sur neuf largeurs avec et sans JavaScript, tests des accords et droits |
| 1.0.0-rc.3 · premier usage réalisé, validation terrain à faire | Quatre étapes, identité facultative, récapitulatif, consentement et connexion guidée | Réussir une première lecture et un brouillon, distinguer adresse copiée et agent connecté |
| 1.0.0-rc.4 · quotidien réalisé, validation terrain à faire | Vue d’ensemble, demandes à valider, limites des agents, règles d’envoi et droits effectifs | Retrouver et traiter une demande sur mobile, comprendre l’expiration et la relance, vérifier les Cci |
| 1.0.0-rc.5 · autonomie réalisée, validation terrain à faire | Signatures, configuration et suivi des alertes, récupération, diagnostic et mises à jour | Résoudre un arrêt du veilleur, un abonnement absent, un identifiant incorrect et une source de mise à jour indisponible |
| 1.0.0-rc.6 · interface réalisée, validation terrain à faire | Tests utilisateurs, navigateurs et aides techniques, traductions, documentation et captures finales | Consigner les difficultés restantes et répéter les parcours corrigés |
| 1.0.0-rc.7 · consolidation | Sécurité, restauration, robustesse et documentation | Revue interne et non-régression |
| 1.0.0-rc.7.1 · réalisée, essais terrain à faire | [Trois modes d’envoi](docs/ux-plan.fr.md#rc71), confirmation dans la conversation et retrait de la validation web | Migration sans élargir les droits, essais ChatGPT et Claude |
| 1.0.0-rc.8 · préversion publique | Distribution et essais réels | Résultats par version, hébergement et agent |
| 1.0.0-rc.9 · préversion publique | Récupération, Claude Code, limites et accès concurrents | Rejouer les parcours et mesures concernés |
| 1.0.0-rc.10 · préversion publique | Enregistrement des signatures et isolation des tests HTTP | Vérifier les écritures concurrentes, la récupération et la migration RC9 |
| 1.0.0 · stable | Maintien de tous les critères fonctionnels et de sécurité existants | [Protocole terrain](docs/validation.fr.md) et [résultats](docs/tested-with.fr.md) |

## Décider de la sortie de la 1.0

Geler les fonctionnalités après la RC7.1. Rattacher chaque résultat à une révision et une empreinte dans la [matrice](docs/tested-with.fr.md). Une simulation locale ne clôt pas un essai terrain. Les cases restent ouvertes tant que les preuves sont incomplètes.

- [ ] **RC7** — revoir les frontières de confiance, permissions et approbations, tests MIME et IMAP, dépendances, limites mémoire, performances, erreurs, mises à jour et sauvegardes. Contrôler PHP 8.2 à 8.4, Docker, le channel, les deux langues, le clavier et WebKit. [Dossier de revue](docs/review.fr.md).
- [ ] **RC7.1** — proposer Brouillons, Envoi avec confirmation (par défaut sur nouvelle installation) et Envoi sans confirmation. Confier la confirmation à l’agent. Vérifier les restrictions, les migrations et le retrait des demandes web avant la préversion publique.
- [ ] **RC8** — publier une préversion vérifiée. Installer le ZIP sur mutualisé et Docker sur VPS. Vérifier la mise à jour réseau depuis la dernière version publique, la restauration et les volumes. Tester ChatGPT et Claude sur chacun, deux connexions aux droits différents et une routine Claude. Mesurer les grosses boîtes et l’édition simultanée sur téléphone.
- [ ] **Fiabilité** — sur chaque hébergement, suivre les témoins sept jours sans perte ni doublon, incidents compris. Mesurer les délais et la reprise selon le [protocole](docs/validation.fr.md). Vérifier les signatures reçues dans Gmail, Outlook et Apple Mail, en clair et sombre, réponse et transfert compris.
- [ ] **Sécurité** — faire examiner la révision par un tiers, corriger et contre-vérifier. Aucune anomalie critique ou élevée connue ouverte. Documenter les risques résiduels.
- [ ] **Utilisabilité** — [cinq sessions](docs/ux-plan.fr.md#sessions-rc6), lecture et brouillon en autonomie en moins de quinze minutes, Cci, distinction brouillon, confirmation et envoi réel, révocation, récupération et diagnostic. iPhone, Android, Safari, VoiceOver, NVDA, zoom réel à 200 % et animations réduites.
- [ ] **RC10 en validation** — corriger les écarts et refaire les essais touchés, y compris les sept jours si la surveillance change. Actualiser guides, captures, limitations, migration, historique et notes FR/EN.
- [ ] **Stable** — valider le commit final, passer en 1.0.0, fusionner, créer le tag `v1.0.0`, vérifier dans le brouillon GitHub le ZIP, son SHA-256 et sa provenance Sigstore. Installer ce ZIP, publier puis suivre les incidents. Décider séparément d’une signature indépendante du service de construction.

## Plus tard

- **Connexion OAuth aux boîtes** (« Se connecter avec Microsoft / Google ») pour Outlook.com, Hotmail et Gmail Workspace.

### Guides

Après la 1.0, permettre aux utilisateurs et aux agents autorisés de créer et mettre à jour des fichiers de règles versionnés dans Estafette. Un guide principal oriente chaque mission vers les règles utiles, comme l’identité, le style, la prospection et les préférences de modèles IA. [Parcours, exemples et critères de validation](docs/guides-plan.fr.md).

## Hors périmètre

- Microsoft 365 en entreprise (accord de l'administrateur requis ; des connecteurs officiels existent).
- Décider quoi faire des mails reçus : Estafette émet les événements, votre agent réagit.
