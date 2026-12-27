# RC10 · Dossier de revue avant diffusion

[English](review.md) · [Critères de sortie](../ROADMAP.fr.md) · [Mesures](tested-with.fr.md) · [Protocole](validation.fr.md)

Cette revue interne couvre les changements de la candidate et prépare le travail d’un tiers. Le feu vert pour la stable reste ouvert. Utiliser des messages fictifs et une installation isolée.

## Contrôles RC10

- Vérifier les signatures HTML et texte lors de deux enregistrements simultanés et d’un refus d’écriture. Rejouer la récupération et la fermeture de l’ancienne session avec `python3 tests/Browser/live.py`.
- Vérifier l’expiration, les erreurs de saisie et la réutilisation du code dans SettingsPageTest. InstallerTest couvre une seconde installation. Contrôler les permissions après remplacement des fichiers.
- ImapPerformanceTest vérifie la découverte de 100 dossiers en une commande LIST même sans LIST-STATUS. DeliveryControlsTest vérifie le nettoyage des droits obsolètes.
- Le point d’entrée HTTP lit au plus 1 000 001 octets pour limiter le corps à 1 000 000 octets. PHP traite séparément les fichiers multipart. Le client IMAP limite les lignes à 8 Mio, vérifie un budget de 32 Mo avant chaque bloc littéral et accepte 128 niveaux d’imbrication. Vérifier les gros messages et les réponses propres aux fournisseurs sur le terrain.

## Points de contrôle

| Décision à vérifier | Protection et éléments à examiner | Essai complémentaire |
|---|---|---|
| Qui peut agir ? | L’application limite les outils selon la boîte et la connexion. Les tests de RemoteAccessTest couvrent deux connexions et le renouvellement. | Refaire le parcours avec ChatGPT et Claude. Contrôler la révocation depuis un second appareil et la récupération du compte. |
| Quel message peut partir ? | Une référence lie la connexion, la clé et le contenu pendant dix minutes. | Comparer les Cci, la signature et les fichiers reçus. Vérifier la réaction de l’agent au refus. |
| Comment traiter le texte reçu ? | Les consignes de l’assistant couvrent aussi les en-têtes, liens et pièces jointes. MailHelpersTest vérifie la séparation des marqueurs dans le texte. | Un assistant peut mal interpréter une consigne. Conserver les droits minimaux, vérifier les destinataires et utiliser un accord pour les envois sensibles. |
| Quelles données sortent ? | HttpsWebhookClient vérifie la destination publique et le certificat. Examiner les abonnements, les alertes Claude, la rotation du journal et les données de diagnostic. | Vérifier les données transmises à chaque service, les droits sur les sauvegardes et la confidentialité des journaux de l’hébergeur. |
| Peut-on revenir à la version précédente ? | Updater vérifie l’empreinte, la taille déclarée des fichiers extraits (250 Mo cumulés), le point d’entrée et les éléments de sauvegarde. UpdateTest couvre aussi les anciens inventaires et les téléchargements interrompus. | Vérifier l’archive signée, la mise à jour réseau, le manque d’espace et la restauration des volumes Docker. Conserver une copie indépendante de la configuration et des données. |

## Limites et reprise

Le retour arrière remplace le code. Il ne restaure ni les mails ni une base de données. Le contrôle automatique intervient quand la page de vérification échoue avec une erreur serveur ou quand la sonde lève une exception. Une sonde indisponible peut renvoyer un résultat inconnu. Après chaque mise à jour, rouvrir les réglages et confirmer une lecture depuis l’assistant. En cas d’interruption brutale, conserver le dossier de mise à jour et les sauvegardes avant toute intervention. Un inventaire des entrées principales ne garantit pas l’intégrité de chaque fichier.

Pour les grandes boîtes, comparer les mesures de la [feuille de route](../ROADMAP.fr.md) sur serveur réel. Les tests locaux comprennent les recherches denses et clairsemées, les gros fichiers, les encodages et les échanges MIME générés. Mesurer aussi la mémoire disponible sur mutualisé.

## Compte rendu indépendant à remplir

| Révision et SHA-256 | Date et périmètre | Risque résiduel | Correction et contre-essai | Décision |
|---|---|---|---|---|
| À renseigner | Revue externe en attente | À évaluer | À renseigner | Ouverte |

Inclure l’installation, les sessions, OAuth, le stockage, les sorties réseau, les dépendances, les signatures et le processus de publication. Signaler les détails sensibles via la [procédure privée](../SECURITY.md#français). Ne publier que les conclusions anonymisées.
