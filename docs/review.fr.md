# RC7 · Dossier de revue avant diffusion

[English](review.md) · [Critères de sortie](../ROADMAP.fr.md) · [Mesures](tested-with.fr.md) · [Protocole](validation.fr.md)

Cette revue interne couvre les changements de la candidate et prépare le travail d’un tiers. Le feu vert pour la stable reste ouvert. Utiliser des messages fictifs et une installation isolée.

## Points de contrôle

| Décision à vérifier | Protection et éléments à examiner | Essai complémentaire |
|---|---|---|
| Qui peut agir ? | L’application limite les outils selon la boîte et la connexion. Les tests de RemoteAccessTest couvrent deux connexions et le renouvellement. | Refaire le parcours avec ChatGPT et Claude. Contrôler la révocation depuis un second appareil et la récupération du compte. |
| Quel message peut partir ? | DeliveryPolicy et le stockage OAuth lient l’accord à la connexion, la clé et l’empreinte du contenu. DeliveryControlsTest vérifie aussi qu’un accord ne revient pas après une baisse puis un rétablissement des droits. | Comparer destinataires, Cci, signature et fichiers au message reçu. Vérifier expiration, refus et repli en brouillon. |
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
