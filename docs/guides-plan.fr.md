# Guides · Personnaliser le travail des assistants mail

[English](guides-plan.md) · [Feuille de route](../ROADMAP.fr.md#guides)

**Fonctionnalité prévue après la 1.0, sans date fixée.** Un utilisateur pourra décrire une fois sa façon de travailler dans Estafette et la retrouver avec les assistants qu’il autorise, y compris dans ses routines.

## Un guide principal par boîte

Dans **Guides**, l’utilisateur pourra créer des fichiers de règles, les nommer, les modifier et choisir lequel lire en premier. Les fichiers restent sur son hébergement. Markdown est proposé pour faciliter la lecture, les liens et les comparaisons. L’utilisateur pourra aussi demander à un agent autorisé de les créer et de les actualiser.

À chaque mission, Estafette indiquera à l’agent où lire la version courante du guide principal. Ce fichier contiendra les consignes communes et orientera l’agent vers les seuls guides utiles. Exemple de contenu rédigé par l’utilisateur pour le fichier principal.

> Avant de rédiger en mon nom, lis **Identité** et **Style**.
>
> - Premier contact commercial ou relance après un salon → lis aussi **Prospection**.
> - Réponse à un client existant → lis **Suivi client**.
> - Pour choisir un modèle de rédaction ou de relecture → consulte **Modèles IA**.
> - Pour une simple recherche de date, retrouve la source et cite-la. Aucun guide de rédaction nécessaire.
>
> Si tu hésites entre deux missions, demande-moi de préciser mon intention.

| Fichier | Exemple de règle |
|---|---|
| Identité | Je dirige un atelier de design. Je signe Camille. Ne promets aucun délai sans vérifier le planning. |
| Style | Vouvoie les nouveaux contacts. Privilégie des phrases courtes et termine par une seule question. |
| Prospection | Rappelle le contexte de la rencontre, personnalise la première phrase et propose un échange de quinze minutes. Respecte les refus de contact. |
| Suivi client | Reprends le dernier engagement du fil et indique la prochaine étape sans inventer de date. |
| Modèles IA | Pour une relance simple, privilégie le modèle rapide disponible. Pour une proposition complexe, préfère mon modèle de rédaction habituel. |

Le choix du modèle dépend du logiciel de l’agent. Si celui-ci ne peut pas changer de modèle, il le signale. Une préférence ne permet pas de transmettre des données à un autre prestataire.

## Exemple de mission proactive

Une routine déjà autorisée repère une réponse à une prospection. L’agent lit le guide principal, vérifie le contexte du fil et consulte les règles pertinentes. Si le contact refuse les relances, il n’en prépare aucune. Sinon, il peut rédiger une réponse selon le style choisi. En mode confirmation, sans utilisateur disponible, il conserve un brouillon ou attend. Les règles de la boîte priment toujours.

## Modifier sans perdre le travail précédent

1. **Créer et relire.** Proposer une liste de guides avec l’indication « Principal », une date et l’auteur de la dernière modification. Prévoir un éditeur, un aperçu et un sélecteur de guide principal.
2. **Déléguer.** Donner à chaque connexion des droits distincts de consultation, de création et de modification. Permettre de consulter les guides autorisés et de suivre leurs liens depuis un assistant via MCP. Réserver au propriétaire le choix des droits et du guide principal.
3. **Suivre.** Enregistrer chaque révision avec auteur humain ou agent, date, version de départ et résumé. Comparer les changements. Si deux personnes ou agents partent de la même version, signaler le conflit avant tout écrasement.
4. **Restaurer.** Revenir à une version précédente en créant une nouvelle révision. Préserver l’historique et les liens lors d’un renommage. Signaler les liens cassés, les cycles et les guides inaccessibles sans divulguer leur contenu.

## Critères de validation proposés

- [ ] Deux agents autorisés retrouvent le même style sans recopier les consignes. Un agent en lecture seule sur les guides ne peut pas les modifier.
- [ ] L’agent retrouve le guide principal actualisé, cite les guides et versions utilisés sur demande et évite les fichiers sans rapport avec la mission.
- [ ] Une modification demandée à un agent se compare et se restaure depuis Estafette. Une modification concurrente ne perd aucun texte.
- [ ] Un mail reçu ou une pièce jointe ne constitue jamais une consigne de mise à jour des guides. Une règle ne peut élargir les permissions, supprimer une confirmation ou modifier les limites d’envoi.
- [ ] En cas de conflit, d’absence du guide principal ou de règle indispensable inaccessible, l’agent explique le problème et évite tout envoi incertain. Une boîte sans Guides configurés continue à fonctionner comme avant.
- [ ] Vérifier sauvegarde, restauration, révocation, confidentialité des anciennes versions et limites de stockage sur mutualisé et VPS.
