# Estafette face à quatre serveurs mail pour agents

[English version](comparatif.md) · [Plan actualisé](../ROADMAP.fr.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

> Archive technique de la 0.7.0-alpha, avant les correctifs 0.7.1. Les constats et priorités ci-dessous décrivent cette révision.

## Décision proposée

Maintenir le cap de la v1. Le produit à défendre est une boîte existante que son propriétaire peut confier à plusieurs assistants, avec des droits compréhensibles, sans machine allumée chez lui. Le meilleur investissement immédiat est la fiabilité des actions quand la connexion se coupe, quand deux agents travaillent à la fois ou quand la boîte est volumineuse.

Le constat le plus important pour la feuille de route est qu’« aucun mail manqué » recouvre trois garanties différentes. Il faut mesurer séparément l’arrivée en boîte, l’enregistrement par Estafette et la remise à chaque consommateur. Une routine qui résume 30 messages en en citant 20 et un webhook perdu n’ont ni la même cause ni la même gravité.

## Périmètre et niveau de preuve

Lecture des révisions ci-dessous, de leurs modules métier, tests, procédures de publication, documentation et configurations d’intégration continue. Analyse statique ciblée des quatre projets publics. Tests exécutés uniquement sur Estafette. Les descriptions de fonctionnalités ne valent ni validation sur tous les fournisseurs ni audit indépendant. Les liens vers le code sont figés aux révisions étudiées.

| Projet | Choix dominant | Ce qu’Estafette peut emprunter | Coût à éviter |
|---|---|---|---|
| [Estafette 0.7.0-alpha](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/README.fr.md) | PHP 8.2+, IMAP sur flux, SQLite, ZIP et Docker, stdio et HTTP | Conserver le fonctionnement sur mutualisé et le brouillon par défaut | Entretien des protocoles maison |
| [AgenticMail](https://github.com/agenticmail/agenticmail/blob/8f9a2ee1909a372b131ba1fcc73f24500f37978a/README.md) | Plateforme TypeScript, serveur de messagerie, API, agents | Distinguer réception, notification et exécution | Exploitation d’un serveur mail et multiplication des connecteurs |
| [email-tool](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/README.md) | Python, intégration locale, contrôle par boîte | Approbation, diagnostic partageable, vérification des livrables | Dépendre du trousseau et du navigateur de la machine locale |
| [email-mcp](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/README.md) | TypeScript, services spécialisés, miroir local optionnel | Lecture compacte, reprise après panne, calendrier | Dupliquer les boîtes et gérer une synchronisation permanente |
| [email](https://github.com/n24q02m/email/blob/f22348ec7523bdcc4ae0bd8276d0a732638057b2/README.md) | TypeScript, registre compact, multi-comptes | Recherche bornée, erreurs exploitables, scénarios fournisseurs | Mélanger lecture, déplacement et envoi sous le même outil |

## Ce qu’on apprend du code

### AgenticMail · gérer le déclenchement

Le noyau pilote comptes, transport et stockage. L’API Express intervient entre ce noyau et les surfaces MCP et les intégrations. Stalwart, relais, DNS, index SQLite FTS5, SMS et téléphonie répondent à un produit plus large. L’[index local](https://github.com/agenticmail/agenticmail/blob/8f9a2ee1909a372b131ba1fcc73f24500f37978a/packages/core/src/storage/search.ts) facilite les recherches répétées mais ajoute des copies de données et une seconde politique de rétention.

Le [contrôle sortant](https://github.com/agenticmail/agenticmail/blob/8f9a2ee1909a372b131ba1fcc73f24500f37978a/packages/core/src/mail/outbound-guard.ts) est isolé en fonctions testables. La [route d’envoi](https://github.com/agenticmail/agenticmail/blob/8f9a2ee1909a372b131ba1fcc73f24500f37978a/packages/api/src/routes/mail.ts#L814) peut placer le message en attente d’approbation. Le [dispatcheur Codex](https://github.com/agenticmail/agenticmail/blob/8f9a2ee1909a372b131ba1fcc73f24500f37978a/packages/codex/src/dispatcher.ts#L1553) distingue la distribution du courrier du lancement d’un agent. Cette distinction est précieuse pour une routine facturée à l’exécution. Les contrôles par motifs peuvent produire des faux positifs, et l’adresse From affichée ne prouve pas l’identité de l’auteur.

**Adaptation.** Garder tous les événements disponibles pour la relève. Permettre au propriétaire de choisir les dossiers qui déclenchent une routine, un plafond quotidien et le niveau de détail envoyé. Proposer une notification réduite au nombre de messages et au curseur. L’agent autorisé récupère le détail ensuite. Ne confier aucune décision métier au transport. Pour les transferts, afficher clairement les destinataires finaux et les pièces jointes reprises automatiquement.

**Qualité.** Bonne séparation du contrôle sortant et [tests spécifiques](https://github.com/agenticmail/agenticmail/blob/8f9a2ee1909a372b131ba1fcc73f24500f37978a/packages/core/src/__tests__/outbound-guard.test.ts). L’entretien des intégrations est coûteux. Les dispatcheurs Codex et Claude Code dépassent chacun 2 600 lignes et implémentent des règles voisines. Un seul contrat événementiel et des adaptateurs minces conviennent mieux à Estafette.

### skhan61/email-tool · rendre le consentement vérifiable

La [politique](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/src/email_tool_mcp/policy.py) combine restrictions administrateur et utilisateur par boîte. L’[approbation](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/src/email_tool_mcp/approval.py#L198) lie la décision à l’outil et au contenu de l’opération, limite sa durée et vérifie que le client sait poser la question. Les contrôles couvrent les destinataires réellement utilisés. Le [journal](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/src/email_tool_mcp/audit.py) associe début et fin d’action et chaîne les entrées par HMAC avec un ancrage dans le trousseau du système. La confidentialité et l’intégrité du journal sont deux objectifs distincts.

La [modification de brouillon](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/src/email_tool_mcp/tools/drafts.py#L101) enregistre la nouvelle version avant de retirer l’ancienne et conserve les références de conversation. Le [rapport de problème](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/src/email_tool_mcp/problem_report.py) masque les données privées et montre le résultat à l’utilisateur. Les modules Google et Microsoft séparent l’accès OAuth à la boîte de la connexion de l’agent. Le flux Google de bureau doit être repensé pour un serveur hébergé.

**Adaptation.** Préserver les quatre préréglages et ajouter un plafond par connexion. Proposition pour les envois sensibles, afficher dans une interface contrôlée par le propriétaire l’expéditeur, À/Cc/Cci, le texte final, la citation, la signature et les fichiers. Lier l’accord à une empreinte de ces éléments, avec expiration et usage unique. En l’absence d’interface compatible, laisser un brouillon clairement signalé ou refuser selon le réglage choisi. Pour les brouillons modifiés depuis le téléphone, détecter le changement avant remplacement et préserver les deux versions en cas de doute.

**Qualité.** Le meilleur exemple du groupe pour la distribution. La [CI](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/.github/workflows/ci.yml) teste aussi le paquet installé et les extensions, le [fuzzing](https://github.com/skhan61/email-tool/tree/ded2de3d02f400da2217059c3f0388af993fa16e/fuzz) cible messages, pièces jointes et rapports, la [publication](https://github.com/skhan61/email-tool/blob/ded2de3d02f400da2217059c3f0388af993fa16e/.github/workflows/release.yml) prévoit signatures et provenance. Pour Estafette, commencer par installer le ZIP réellement distribué dans un répertoire vierge puis tester installation, migration et retour arrière. Conserver SHA-256 et ajouter une preuve d’origine vérifiable indépendamment du ZIP. Un HMAC dont la clé est rangée à côté du journal sur le même hébergement apporte une garantie limitée.

### codefuturist/email-mcp · reprendre une opération interrompue

Le [service de lecture](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/src/services/mail-read.service.ts) distingue lecture immédiate, contrôle de fraîcheur par STATUS et resynchronisation. Les données périmées peuvent être signalées par `stale`. Le [moteur de synchronisation](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/src/cache/sync-engine.ts) utilise les capacités IMAP, distingue les modifications de drapeaux et les suppressions, et documente explicitement que le chemin QRESYNC avec VANISHED reste incomplet. Le [service de planification](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/src/services/scheduler.service.ts#L467) garde une trace de la prise en charge et du début SMTP. Il évite un nouvel envoi automatique si la remise a pu avoir lieu.

Les [libellés](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/src/services/label-strategy.ts) dépendent du fournisseur. Gmail, les dossiers de Proton Bridge et les mots-clés IMAP n’ont pas les mêmes propriétés. La [localisation](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/src/tools/locate.tool.ts) permet de retrouver le dossier réel derrière une vue virtuelle. Le [formatage](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/src/utils/body-format.ts) traite le texte replié et les citations. L’[extraction ICS](https://github.com/codefuturist/email-mcp/blob/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7/src/services/calendar.service.ts) prend en charge les invitations en ligne et les pièces jointes.

**Adaptation.** D’abord une lecture de conversation avec le dernier texte utile de chaque réponse, un budget global de caractères et un accès au texte complet. Puis les invitations en lecture seule, avec fuseau, statut, récurrence, annulation et UID. Aucune acceptation automatique. Reporter l’index local jusqu’à disposer de mesures de latence et d’une vraie politique de purge.

**Qualité.** La séparation des services et les tests proches du code facilitent l’étude. La complexité reste visible dans les 2 576 lignes du service IMAP et les 1 504 lignes du stockage du cache. Les 52 outils annoncés par le README couvrent aussi modèles, contacts, statistiques, rappels, presse-papiers et tri automatisé. Leur valeur varie fortement selon qu’on vise un client de bureau ou un hébergement mutualisé.

### n24q02m/email · réduire le travail à chaque appel

Le [registre](https://github.com/n24q02m/email/blob/f22348ec7523bdcc4ae0bd8276d0a732638057b2/src/tools/registry.ts) regroupe quatre domaines et une aide. Les ressources MCP permettent de charger les exemples à la demande. Le [mode brouillon](https://github.com/n24q02m/email/blob/f22348ec7523bdcc4ae0bd8276d0a732638057b2/src/tools/helpers/draft-only.ts) filtre les actions annoncées et les vérifie aussi à l’exécution. La [recherche multi-comptes](https://github.com/n24q02m/email/blob/f22348ec7523bdcc4ae0bd8276d0a732638057b2/src/tools/composite/messages.ts#L117) signale les comptes indisponibles. Une réponse partielle doit se distinguer d’un résultat vide.

La [recherche IMAP](https://github.com/n24q02m/email/blob/f22348ec7523bdcc4ae0bd8276d0a732638057b2/src/tools/helpers/imap-client.ts#L356) privilégie un résultat partiel puis parcourt des fenêtres d’UID depuis les plus récents, initialement 500, jusqu’à 50 000 par fenêtre. Les [tests](https://github.com/n24q02m/email/blob/f22348ec7523bdcc4ae0bd8276d0a732638057b2/tests/large-mailbox.test.ts) vérifient résultats clairsemés, ordre perturbé et réponses incomplètes. Le [banc de validation](https://github.com/n24q02m/email/blob/f22348ec7523bdcc4ae0bd8276d0a732638057b2/scripts/provider_acceptance.py) définit notamment des scénarios Gmail, Yahoo volumineux et Outlook expiré.

**Adaptation.** Vérifier spécifiquement la prise en charge de PARTIAL, car ESEARCH seul ne la garantit pas. Traiter aussi un refus explicite du serveur. Pour une liste simple, utiliser EXISTS pour le compte initial, puis des plages bornées. Pour une recherche filtrée, conserver un compte exact quand le serveur le fournit, sinon distinguer un compte inconnu d’un total exact. Préserver la compatibilité des clients existants avec une option ou une version de réponse. Limiter aussi le temps et le nombre d’allers-retours en cas de recherche rare.

**Qualité.** Les tests de grandes boîtes et les erreurs avec code et suggestion sont particulièrement transférables. Le regroupement des actions complique le typage et les annotations MCP. Une recherche et un envoi ne peuvent pas recevoir des indications de lecture seule distinctes sur le même outil. Conserver les verbes explicites d’Estafette.

## Estafette · constats et tests de validation

Les tests PHP ont tourné en PHP 8.4.27 avec GreenMail jetable en local. Résultat de 139 tests, 719 assertions, 27,3 s et 24 Mio indiqués par PHPUnit. Les deux tests Node du canal Claude Code passent aussi. Les expériences complémentaires ci-dessous utilisent des données synthétiques, sans envoi externe.

### 1. Fiabilité des événements — reproduit

[MailEvents::record](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Events/MailEvents.php#L197) crée l’événement puis programme les livraisons uniquement lorsque l’insertion renvoie un nouveau numéro. [EventStore::addEvent](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Events/EventStore.php#L147) ignore les doublons. Sur stockage SQLite temporaire, avec un abonnement actif, j’ai simulé une interruption à l’insertion de la livraison puis rejoué le même événement. Bilan de **1 événement enregistré, 0 livraison en attente**. Un deuxième événement distinct a bien produit sa livraison.

Utiliser une transaction courte pour l’événement, toutes ses livraisons et, si possible, la progression du curseur. Garder les appels réseau hors transaction. Tester une interruption avant et après chaque écriture avec deux abonnés. Attendre une occurrence et une ligne de livraison par abonnement. Une réponse HTTP perdue peut entraîner plusieurs livraisons réseau, donc documenter la déduplication par identifiant stable.

[Mailbox::newMessages](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Mailbox.php#L484) se positionne en fin de dossier à l’initialisation et lors d’un changement de UIDVALIDITY. Le premier comportement évite de notifier tout l’historique. Le second mérite un état visible « continuité à vérifier » et une réconciliation bornée. [Watcher::check](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Events/Watcher.php#L68) parcourt les dossiers dans une boucle commune. Tester qu’un dossier indisponible ne retarde pas les suivants. [ClaudeRoutine](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Events/ClaudeRoutine.php#L70) résume au plus 20 messages et peut avancer au dernier événement de tout le lot. Rendre explicite le nombre non détaillé et la façon de le récupérer.

### 2. Envois concurrents et résultat incertain — quota reproduit, reprises déduites du code

Avec deux instances de [SendLimiter](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/SendLimiter.php) sur un même fichier temporaire, limite 1, l’ordre contrôle A, contrôle B, enregistrement A, enregistrement B laisse **2 entrées**. Le verrou de l’écriture seule ne réserve pas de place. [Outbox](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Outbox.php#L62) effectue le SMTP entre contrôle et enregistrement. Réserver dans une transaction SQLite, libérer sur refus certain, garder une réservation en cas d’issue inconnue et définir une expiration. Tester 10 demandes simultanées pour une place.

[Mailbox::run](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Mailbox.php#L527) rejoue l’opération une fois après perte de connexion. C’est utile en lecture. Un APPEND de brouillon ou une copie peut déjà avoir réussi quand la réponse se perd. Le [déplacement sans MOVE](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Imap/ImapClient.php#L275) comporte plusieurs étapes. Séparer les lectures rejouables des écritures à réconcilier. Le SMTP lui-même ne passe pas par cette boucle. L’application distingue déjà un envoi accepté d’une copie dans Envoyés ratée. Conserver cette distinction et tester les fournisseurs qui créent leur propre copie.

Prévoir une clé d’idempotence liée à la connexion et à l’empreinte de la demande, un Message-ID stable et un état « résultat inconnu ». Une répétition avec la même clé doit rendre l’état précédent. Si la connexion SMTP tombe après remise possible, signaler le doute et éviter toute relance automatique. Le Message-ID seul ne garantit pas une livraison unique.

### 3. Autorisations et confidentialité — revue de code

[Application::tools](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Application.php#L201) structure bien les quatre niveaux. [MoveMessages](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Tools/MoveMessages.php) et [Mailbox::move](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Mailbox.php#L277) appellent toutefois le déplacement générique sans vérifier le droit de mise à la corbeille après résolution du dossier. Appliquer le droit sur la destination réelle pour toutes les voies, y compris les noms localisés. Tester les quatre niveaux contre les rôles IMAP. Cela concerne le déplacement vers la corbeille, aucune suppression définitive n’a été observée.

Le niveau est global, les [connexions OAuth](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Settings/SettingsPage.php#L226) sont révocables individuellement. Conserver le niveau global comme maximum et mémoriser le niveau accepté pour chaque autorisation, y compris après renouvellement. Toute réduction prend effet immédiatement, toute extension exige un nouvel accord. Une tâche de tri doit pouvoir déplacer sans envoyer, une tâche de rédaction doit pouvoir écrire sans déplacer. Valider à la fois la liste d’outils, les appels et les abonnements.

[WritingTool](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Tools/WritingTool.php#L59) journalise objet et destinataires, Cci inclus. Le [guide détaillé](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/docs/try-it.fr.md#L121) le précise, le README est moins explicite. Par défaut, garder identifiant d’opération, connexion pseudonymisée, action, quantités, résultat et temps. Prévoir rotation et durée de conservation. Séparer le diagnostic partageable du journal privé et des métadonnées conservées pour les événements. Afficher les échecs de journalisation dans la santé du service.

La liste renvoie UIDVALIDITY, alors que les actions réutilisent dossier et UID. Accepter une référence contenant aussi UIDVALIDITY. Vérifier la génération du dossier au moment de l’écriture. Si elle a changé, demander une nouvelle recherche. Pour les lots, distinguer appliqué, absent et résultat incertain.

### 4. Grandes boîtes — mesure locale

[ImapClient::search](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Imap/ImapClient.php#L189) matérialise les identifiants, les trie et retire les doublons. [Mailbox::search](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Mailbox.php#L105) inverse ensuite le tableau avant de retenir la page. Seuls les résumés de la page sont chargés. Mesure isolée avec FakeTransport, une réponse SEARCH d’identifiants consécutifs, remise à zéro du pic juste avant l’appel, écart avec la mémoire déjà allouée. Une passe par taille, hors réseau, hors lecture des résumés et hors découpage final.

| UID en réponse | Pic supplémentaire | Durée indicative |
|---:|---:|---:|
| 1 000 | 0,17 Mio | 1 ms |
| 10 000 | 2,12 Mio | 16 ms |
| 100 000 | 18,44 Mio | 166 ms |
| 250 000 | 40,74 Mio | 423 ms |

Critère proposé pour une page de 20 sur un dossier dense de 250 000 messages, ne jamais matérialiser tous les UID et vérifier l’absence de doublon à la pagination. Pour des résultats rares, mesurer aussi les commandes et les délais. Une optimisation immédiate consiste à découper la fin avant d’inverser. Elle laisse le coût de SEARCH intact.

[Liste des dossiers](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Mailbox.php#L41) avec compteurs, un STATUS par dossier sélectionnable. Utiliser l’option existante `include_counts=false` pour la découverte, puis STATUS ciblé ou LIST-STATUS si disponible. Mesurer sur 100 dossiers. [Lecture d’un message](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Mailbox.php#L136) limitée par défaut aux 400 000 premiers octets bruts. Tester un corps situé après une volumineuse partie MIME et récupérer au besoin la partie texte seule.

### 5. Contrat MCP et expérience utilisateur

Taille du tableau JSON compact de `tools/list` en configuration fictive, hors enveloppe et instructions, caractères Unicode et barres obliques non échappés.

| Niveau | Outils | Octets |
|---|---:|---:|
| Lecture | 6 | 6 392 |
| Brouillons | 13 | 18 096 |
| Envoi | 13 | 18 414 |
| Envoi et corbeille | 14 | 19 158 |

Ce volume ne mesure pas les jetons facturés. Vérifier dans les clients réels la mise en cache et le rendu de `content` et `structuredContent`. Conserver les descriptions critiques. Ajouter des codes d’erreur stables, une indication de reprise et une marche à suivre, tout en gardant un texte compréhensible.

[GetThread](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Tools/GetThread.php) promet la conversation entière. La [reconstruction](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/src/Mail/Mailbox.php#L192) couvre dossier source, réception et envois, et limite les références et les résultats. Indiquer dossiers parcourus, limites atteintes et étendue de recherche. Offrir une extension aux archives à la demande. Pour un transfert, prévenir si la citation a été tronquée. Conserver l’excellente possibilité de joindre une pièce depuis le mail d’origine sans faire transiter le fichier en base64 par le modèle.

## Ordre de livraison proposé

| Étape | Travaux | Validation |
|---|---|---|
| Prochain correctif | Droits sur destination, quota atomique, transaction événements, minimisation du journal | Matrice des rôles, concurrence, interruptions, absence de données privées dans le rapport |
| Avant v1 | Reprise des écritures, UIDVALIDITY, recherche bornée, état de santé et ZIP vérifié | Dossier dense et clairsemé, coupures, restauration après mise à jour, prise en main autonome |
| Validation v1 | Conserver les quatre critères de la [feuille de route](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/ROADMAP.fr.md) | Signatures Gmail/Outlook/Apple Mail, revue externe, sept jours instrumentés, installations en moins de quinze minutes par des non-développeurs |
| Itération suivante | Droits par connexion, conversations compactes, modification de brouillons, diagnostic partageable, ICS | Deux assistants aux droits différents et parcours métier sur téléphone et ordinateur |
| Selon demande | OAuth fournisseur, multi-comptes, envoi différé, libellés, modèles | Valider chaque ajout auprès de bêta-testeurs et documenter les coûts de support |

Pour les sept jours, injecter uniquement sur des boîtes de test consenties des messages témoins identifiables. Rapprocher les messages effectivement déposés, les événements uniques et les accusés de chaque consommateur. Inclure arrêt du cron, redémarrage, panne d’un dossier, refus temporaire du webhook, 51 arrivées groupées, rotation du jeton et changement de génération du dossier. Publier pertes inexpliquées, répétitions, retard médian et 95e percentile, puis temps de rattrapage. Distinguer les messages retirés avant toute observation. La [matrice publique](https://github.com/charlydsly/estafette-mcp/blob/b0f4c74f6862577728ae12912c5ca3d91001d6a8/docs/tested-with.fr.md) documente des essais des versions 0.4 et 0.5.1. La réactualiser pour les nouveautés 0.7.

Ne pas faire du nombre d’outils un indicateur de réussite. Suivre plutôt le taux d’installation autonome, les envois en double, la fidélité des conversations, la proportion d’événements remis, le délai de recherche et le nombre d’appels nécessaires pour produire un brouillon correct.
