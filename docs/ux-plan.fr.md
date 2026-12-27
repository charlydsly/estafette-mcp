# Estafette · Audit UX/UI et proposition de refonte

Base étudiée — [1.0.0-rc.1, commit 1e90d27](https://github.com/charlydsly/estafette-mcp/tree/1e90d27). [English](ux-plan.md) · [Jalons RC2 à stable](../ROADMAP.fr.md#plan-de-refonte-ux-et-interface)

> [Décision RC7.1](#rc71) — la validation web décrite dans les anciens jalons reste celle de la RC7. La RC7.1 la retire. Les essais sur clients réels restent ouverts.

> Les mesures et anomalies ci-dessous décrivent la RC1. La RC2 corrige les blocages mobiles, le consentement, le retour après décision et la navigation. La RC3 implémente les quatre étapes et le guide de connexion. La RC4 ajoute la vue d’ensemble, les demandes, les limites et les règles. Les parcours restent à vérifier avec des utilisateurs. La RC5 couvre les signatures, les alertes, le diagnostic, la récupération et les mises à jour. La RC6 corrige le rendu et la navigation au clavier. Les essais terrain restent ouverts. La maquette exploratoire en français reste hors du produit.

## Décision proposée

Conserver le modèle actuel d’une boîte reliée aux assistants. Donner à chaque visite un objectif immédiatement compréhensible. À l’installation, réussir une première lecture. Après connexion, savoir qui peut agir et ce qui attend le propriétaire. En cas d’incident, identifier la prochaine action utile.

La maquette simule six moments, accessibles par le menu. « Premier démarrage » et « Consentement » servent à parcourir la démo. Dans l’application, ces deux écrans restent contextuels, hors du menu des réglages. Le délai et les états de connexion sont fictifs. Aucun service externe ni stockage persistant. Pour comparer refus et accord, utiliser « Recommencer ».

## Périmètre et méthode

Lecture des vues PHP, du routage de l’installation et des réglages, du consentement, des textes FR/EN, du CSS et du JavaScript. Génération locale de pages avec une configuration fictive et une demande d’envoi de test. Vérifications de rendu Chromium en français et anglais à 320, 390 et 1 280 px, puis contrôles ciblés en français à 760 et 768 px. Contrôles complémentaires sans JavaScript à 390 px. Les réponses intermédiaires de l’assistant ont été simulées pour mesurer chaque étape. Les mesures dépendent de la police, de la langue et du contenu.

Les observations portent sur le code et les rendus. Aucun participant, compte de messagerie réel, échange OAuth externe ou envoi réel. Les états de panne, de réinitialisation et de restauration ont été étudiés dans le code. Une validation sur appareils physiques, avec lecteur d’écran et avec les vrais clients reste nécessaire.

## 1 · Anomalies à corriger en priorité

| Constat reproductible | Effet | Critère de correction |
|---|---|---|
| À 390 px, les huit rubriques dépassent le panneau de 358 px. Accès occupe 589 px, Boîte mail 551 px. Le conteneur masque le surplus. | Avec une demande de test, « Refuser » est visible à x=200. « Autoriser une fois » commence à x=387, hors du panneau qui finit à x=374. Les deux boutons Enregistrer commencent à x=440. | Une seule colonne sur écran étroit. À 320, 360, 390, 430, 760 et 768 px, chaque commande doit tenir **dans son conteneur visible**, être accessible au clavier et activable au toucher. |
| Le consentement ne reçoit que le niveau global, la boîte et la langue. Au niveau Envoi il annonce « Envoyer des mails sans votre relecture », même quand l’accord est obligatoire. | Le propriétaire décide sur une information incomplète. | Dériver un résumé partagé des droits effectifs. Vérifier les quatre niveaux avec accord activé ou désactivé, exceptions de domaine, transfert bloqué et Cci hors liste. |
| Une demande en attente se trouve dans Accès, avant deux formulaires indépendants. Les deux boutons portent le même nom. Après accord ou refus, le retour générique est « C’est enregistré. » | Confusion possible entre décision, changement de règle et envoi effectif. Un autre formulaire modifié peut perdre sa saisie au rechargement. | Réserver une vue aux demandes, nommer chaque sauvegarde, afficher le résultat exact et prévenir avant de perdre une modification. |
| Au chargement, le script cherche la première rubrique contenant une alerte, même informative. Dans le test, une erreur de vérification GitHub ouvre Mises à jour malgré une demande en attente. Modifier uniquement le fragment de l’URL ne change pas la rubrique affichée. | Mauvais point d’arrivée et liens internes fragiles. | Priorité à la destination explicite, puis au résultat de l’action, puis à l’accueil. Gérer précédent, suivant et changements de fragment. Préserver la destination interne après connexion. |
| Sans JavaScript, des boutons « Commencer », « Retour » et « Continuer » restent visibles malgré le parent marqué hidden. À 390 px le document atteint 437 px. | Certains boutons sont inertes ou soumettent prématurément le formulaire complet. | Un formulaire linéaire avec une seule soumission finale. Masquer les contrôles réservés au script, conserver les erreurs et liens de section. |

Origine technique — [grille mobile et réglages](https://github.com/charlydsly/estafette-mcp/blob/1e90d27/resources/ui/estafette.css#L850), [sélection de la rubrique](https://github.com/charlydsly/estafette-mcp/blob/1e90d27/resources/ui/estafette.js#L190), [construction du consentement](https://github.com/charlydsly/estafette-mcp/blob/1e90d27/src/Application.php#L442), [décisions](https://github.com/charlydsly/estafette-mcp/blob/1e90d27/src/Settings/SettingsPage.php#L281), [demandes et règles](https://github.com/charlydsly/estafette-mcp/blob/1e90d27/src/Settings/SettingsPage.php#L645). La règle spécifique des réglages réimpose la deuxième colonne après le point de rupture mobile. Prévoir des colonnes réductibles, des champs à largeur bornée et le retour à la ligne des actions.

## 2 · Parcours à concevoir

### Première installation

Conserver les contrôles préalables, la détection des serveurs, les erreurs par champ, le récapitulatif modifiable et le mode brouillon par défaut. L’accueil annonce cinq étapes et environ cinq minutes, puis la progression affiche six numéros et cinq points. Le code à récupérer chez l’hébergeur arrive après cette promesse.

Proposition à tester avec des débutants — quatre étapes numérotées puis un récapitulatif hors compteur.

1. **Vérifier l’hébergement**. Annoncer l’accès aux fichiers dès l’accueil. Afficher l’aide selon le contexte, gestionnaire de fichiers ou commande Docker. Pour chaque anomalie indiquer ce qui bloque et comment revérifier.
2. **Connecter ma boîte**. Adresse et mot de passe de la boîte. Signaler le stockage local et orienter vers le mot de passe d’application si nécessaire. Options serveur repliées. Distinguer « Lecture IMAP testée » de « Envoi SMTP non vérifié ». Un échec conserve les informations non sensibles.
3. **Protéger Estafette**. Créer le mot de passe propre à Estafette. Expliquer ses deux usages, ouvrir les réglages et autoriser un agent. Distinguer explicitement les deux identifiants dans le gestionnaire de mots de passe.
4. **Choisir les droits**. Quatre options explicites avec conséquences, Brouillons sélectionné. Montrer les capacités ajoutées à chaque niveau, en particulier le tri dès Brouillons. Toute extension d’accès doit être intentionnelle.

Au récapitulatif, proposer de modifier le nom, la signature, la langue des réponses et le fuseau. Laisser ces options accessibles après installation. Indiquer « Vous pourrez ajouter votre signature plus tard ». Ne jamais conserver les mots de passe dans le stockage du navigateur. Tester l’échec du second contrôle IMAP à la soumission finale.

### Raccorder le premier agent

Le guide de fin d’installation contient déjà l’URL à copier, des onglets par agent et un exemple de requête. Garder ces repères. Ajouter « Adresse copiée », « Connexion autorisée » et « Première lecture à confirmer ». La copie ne prouve aucune connexion. Un jeton créé ne prouve aucune lecture. Prévoir une vérification manuelle et une aide quand le client ne propose pas de connecteur.

Sur le consentement, garder le nom du client, le domaine de retour, l’avertissement local, la boîte et le refus. Afficher les restrictions avant le mot de passe. Si une limitation avant autorisation est proposée, la lier réellement à la nouvelle connexion côté serveur. Aujourd’hui la limite individuelle se règle après connexion. Une reconnexion hérite du plafond global.

### Revenir dans Estafette

Menu proposé pour les réglages courants, organisé en trois groupes.

- **Aujourd’hui** — Vue d’ensemble et À valider, avec nombre de demandes. Si aucune demande et aucune anomalie, une phrase suffit. Sans agent, action principale « Connecter mon premier agent ».
- **Messagerie** — Agents et droits, Règles d’envoi, Identité et signature, Alertes. Distinguer préparation des mails et permission de les expédier.
- **Administration** — Boîte et sécurité, Diagnostic et mises à jour. Séparer clairement les deux mots de passe. Déconnexion disponible depuis le menu de compte.

Sur ordinateur, conserver une barre latérale compacte. Sur mobile, une sélection pleine largeur avec rubrique active et compteur. Conserver les liens entrants existants, notamment la destination des demandes depuis /settings#access. Aucun besoin d’une liste de mails, de graphiques d’activité ou d’un nouveau service en arrière-plan.

### Modifier les droits et prendre une décision

Pour chaque agent, présenter le droit demandé, le plafond et la conséquence réelle. Exemple avec un plafond Brouillons et une limite Envoi — « Brouillons uniquement. Le plafond de la boîte empêche l’envoi. » Prévenir si relever le plafond étend les droits d’autres agents. Avant déconnexion, nommer le client et expliquer les conséquences pour ses abonnements. Le changement de mot de passe Estafette ne révoque pas les agents.

Dans Règles d’envoi, remplacer l’interprétation implicite du champ vide par un choix explicite entre tous les destinataires et une liste. Afficher des exemples de correspondance de domaines, les copies cachées et le repli en brouillon. Une liste restreinte vide ne doit jamais élargir silencieusement les autorisations.

Dans À valider, trier par expiration. Montrer agent, boîte, objet, À/Cc/Cci, texte, destinations des liens et fichiers. Garder le HTML inerte. Placer les données techniques et empreintes dans un volet. Afficher heure locale et temps restant à partir de l’expiration serveur. Conserver les dix minutes depuis la demande initiale. En cas d’expiration ou de décision depuis un autre appareil, recharger l’état avant toute nouvelle tentative.

- Après accord — « Accord donné. Aucun mail envoyé. Demandez à Claude de répéter la même tentative avant 14 h 30. »
- Après refus — « Demande refusée. Aucun mail envoyé. Vous pouvez demander un brouillon. »
- Après expiration — « Le délai est dépassé. Demandez une nouvelle validation. »

Ne jamais annoncer la livraison à partir de l’accord. Un suivi ultérieur d’envoi demanderait une preuve distincte et une politique de conservation minimale.

### Alertes, incidents et maintenance

L’écran actuel explique surtout la tâche cron. Les options de routine apparaissent si une URL existe déjà. Séparer les trois questions « La boîte est-elle surveillée ? », « Quel client est abonné ? » et « A-t-il reçu le test ? ». Selon la méthode, présenter webhook, relève, routine ou channel. Distinguer absence de preuve, erreur et succès. En cas d’interruption, donner la dernière observation et la marche à suivre, sans promettre le rattrapage de tous les événements.

Avant la RC5, le diagnostic web exposait surtout du JSON. Montrer d’abord stockage, SQLite, ZIP et anomalies du veilleur, puis un rapport dépliable. La RC5 reprend le test IMAP de la CLI à la demande dans les réglages. Pour les mises à jour, distinguer version installée, dernière publication et vérification indisponible. Expliquer la sauvegarde et la portée du retour arrière avant confirmation.

Pour un mot de passe oublié, garder la preuve d’accès à l’hébergement. Expliquer où créer le fichier, le délai d’une heure et le retour à la page d’origine. Distinguer une session expirée d’un mauvais mot de passe. Sur la signature, conserver le dépôt de fichier et l’aperçu, proposer une édition simple et replier le HTML. Indiquer qu’un aperçu local ne garantit pas le rendu des clients mail.

## 3 · Direction artistique et accessibilité

Conserver la bannière comme référence. Enveloppes discrètes dans les marges, cartes blanches sur fond légèrement grisé, titres noirs, icônes au trait, ombres douces. Employer le vert pour un état positif vérifié, le gris pour une étape inconnue, l’ambre pour une attention et le rouge pour les échecs. Toujours ajouter un texte ou une icône. Ne pas donner à une demande en attente l’apparence d’un succès.

Base proposée — texte #181919, secondaire #565D5A, fond #F7F8F7, action #171918, vert texte #09623E sur #E6F6ED. Le gris actuel #858585 sur blanc donne environ 3,69:1, sous le seuil de 4,5:1 pour les petits textes. Vérifier les états de focus, le zoom à 200 %, l’ordre de tabulation, les erreurs annoncées et les titres après navigation. Cibles tactiles visées de 44 px. Conserver le mode de mouvement réduit, les libellés accessibles et les boutons radio natifs. Aucune police externe nécessaire.

## 4 · Ordre de réalisation et validation

1. **Correctifs indépendants du design** — débordements, retour navigateur, mauvais écran initial, consentement fidèle, résultat après décision, mode sans script. Ajouter des tests de rendu qui vérifient les limites du panneau et la possibilité de cliquer, en plus de la largeur du document.
2. **Premier succès** — assistant, première connexion et aperçu des droits. Tester avec cinq personnes peu techniques sur mutualisé et VPS. Mesurer le temps jusqu’à la lecture puis au brouillon, noter séparément l’aide et les attentes DNS. Objectif existant de moins de quinze minutes à valider.
3. **Usage quotidien** — vue d’ensemble, demandes, règles et limites. Faire retrouver une demande sur téléphone, repérer une Cci, refuser puis valider un autre message. Demander « Le message est-il parti ? ». Toute confusion sur ce point impose une révision.
4. **Autonomie** — diagnostic guidé, alertes et récupération. Faire identifier un veilleur arrêté, une absence d’abonnement et une mise à jour indisponible. Vérifier les réponses FR/EN, les textes longs, les noms de fichier inhabituels, sans données personnelles.

Conserver le rendu PHP et l’amélioration progressive. Centrer les modifications sur les composants partagés, les libellés et les états serveur connus. La maquette est une aide à la décision en français, séparée du produit. [Découvrir les six écrans clés](interface.fr.md).

## Sessions RC6

Aucune session réalisée. Répartir les cinq personnes entre mutualisé et VPS. Utiliser une boîte de test, chronométrer depuis le début de l’installation et consigner les délais DNS séparément. Noter la réponse exacte sur l’envoi et le résultat après correction sans conserver de données personnelles. Tester aussi sur téléphones physiques, dans Safari avec VoiceOver et dans Firefox avec NVDA. Vérifier l’ordre de lecture, l’annonce des erreurs, la réduction des animations et le zoom navigateur à 200 %.

| ID | Hébergement, langue, appareil | Lecture / brouillon (min) | Aide / DNS | Cci et envoi compris | Incident / nouvel essai |
| --- | --- | --- | --- | --- | --- |
| P1 | — | — | — | — | — |
| P2 | — | — | — | — | — |
| P3 | — | — | — | — | — |
| P4 | — | — | — | — | — |
| P5 | — | — | — | — | — |

## RC7.1

**Implémenté en RC7.1. Essais terrain prévus en RC10.** Une seule confirmation, dans la conversation. L’assistant demande l’accord par écrit ou avec un bouton selon son interface. Aucun second accord dans Estafette.

### Choix à l’installation et dans les réglages

| Mode | Ce que fera l’assistant |
|---|---|
| Brouillons | Enregistrer les réponses dans les brouillons. L’utilisateur les envoie depuis sa messagerie. |
| **Envoi avec confirmation** · par défaut sur nouvelle installation | Montrer le message final et attendre un accord explicite dans la conversation avant d’envoyer. |
| Envoi sans confirmation | Envoyer directement dans les limites fixées par le propriétaire. |

Distinguer le mode d’envoi du droit de lecture seule et des autorisations de classement et de mise à la corbeille. Chaque connexion reste limitée par le plafond global.

### Un seul parcours de confirmation

1. Présenter destinataires, Cc, Cci, objet, texte, signature et pièces jointes pour un nouveau message, une réponse ou un transfert.
2. Demander « Puis-je envoyer ce message ? ». Un refus, une réponse ambiguë, le silence ou une routine sans interlocuteur ne valent jamais accord. Attendre ou enregistrer un brouillon.
3. En cas de modification, présenter la nouvelle version et redemander l’accord. Après accord, envoyer uniquement la version présentée, puis distinguer réussite, échec et résultat incertain. Éviter les doubles envois.

L’agent gère le dialogue. Estafette ne peut pas certifier indépendamment que l’utilisateur a répondu oui. L’expliquer au choix du mode. Le serveur conserve ses contrôles de droits, de destinataires, de transferts, de quotas et de répétition. Un mail reçu ne peut pas donner l’accord.

### Migration et vérifications

- Conserver lecture seule, brouillons et envoi direct existants, ainsi que les restrictions par connexion et les droits de corbeille. Pour une configuration qui exigeait l’accord web, revenir aux brouillons et inviter le propriétaire à choisir. Ne jamais activer l’envoi à la faveur d’une migration.
- Invalider les demandes en attente sans les envoyer, supprimer leurs aperçus et retirer « À valider », compteurs, échéances, routes de décision, liens et anciennes consignes. Vérifier aussi le retour arrière.
- Présenter les trois cartes dans « Envoi des mails ». Conserver la direction artistique et remplacer la capture de validation dans les README par cet écran. Actualiser guides, schémas, traductions et tests.
- Tester ChatGPT et Claude, sur ordinateur et mobile, en français et anglais. Vérifier accord, refus, correction, absence de réponse, expiration, changement de droits, doublons et reprise après coupure. Rejouer les tests des versions précédentes et vérifier le ZIP.
- Pour les futures routines, appliquer les mêmes règles aux [Guides](guides-plan.fr.md).
