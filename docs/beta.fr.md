# Devenir bêta-testeur

[English version](beta.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Aidez-nous à vérifier qu’une personne qui découvre Estafette peut lire un premier mail et créer un brouillon sans aide. Essayez le [parcours guidé](first-steps.fr.md) avec une boîte de test et notez où vous avez hésité.

Consultez les [essais sur le terrain](tested-with.fr.md). La RC reste à valider indépendamment.

Si votre adresse mail est hébergée chez un hébergeur web ou sur votre propre serveur, et que vous utilisez un agent IA, votre essai est précieux. Une demi-heure suffit, et vous n'avez pas besoin de savoir coder.

## Qui on cherche

| Vous avez… | Ce que votre essai nous apprend |
|---|---|
| Une boîte chez un hébergeur **mutualisé** autre qu'O2Switch (OVH, Infomaniak, Hostinger, PlanetHoster, LWS, Ionos…) | Si la page d'installation trouve vos réglages et si la tâche cron tient dans les limites de l'hébergeur |
| Un panneau **Plesk** ou le panneau maison de votre hébergeur | Si le guide d'installation reste clair avec d'autres noms de menu |
| Un **VPS** ou votre propre serveur mail (Postfix et Dovecot, Mailcow, Mail-in-a-Box…) | Si l'image Docker et le veilleur fonctionnent avec votre serveur |
| **Le Chat**, **Grok**, **Claude Desktop**, **Claude Code** ou un autre client MCP | Si la connexion OAuth et les outils fonctionnent avec cet agent |

Gmail et Microsoft 365 ne sont pas concernés : des connecteurs officiels existent déjà.

## Ce qu'il vous faut

- Une adresse mail hébergée, de préférence **une boîte créée pour l'essai** (la plupart des hébergeurs en offrent plusieurs). Estafette ne supprime jamais rien, mais une boîte de test vous laisse essayer sans souci.
- L'accès au panneau de votre hébergement, ou à votre serveur.
- Un sous-domaine libre, par exemple `estafette.example.com`, en https.
- Environ 30 minutes.

## Le parcours de test

1. [Installez Estafette](install.fr.md) sur une boîte de test dédiée. Notez la version, le ZIP ou la révision, la durée, l’aide et les difficultés.
2. **Connectez votre agent** avec l'adresse qui se termine par `/mcp`, au niveau d'accès *Brouillons*.
3. **Demandez-lui quelques tâches simples**, par exemple :
   - « Quels dossiers a ma boîte mail ? »
   - « Montre-moi les cinq derniers mails reçus. »
   - « Cherche les mails qui parlent de facture. »
   - « Crée un dossier Essai Estafette et ranges-y le dernier mail. »
   - « Prépare une réponse au dernier mail pour dire que je reviens vers lui demain. »
4. **Ouvrez votre messagerie** : le brouillon doit être dans le dossier Brouillons, avec votre signature si vous en avez ajouté une. Sur la RC, demandez une modification et vérifiez **Estafette Versions**.
5. Si les [alertes](events.fr.md) sont activées, envoyez un message témoin et notez le délai et la méthode (abonnement, [routine ou channel Claude](claude.fr.md)).

Rien ne marche ? C'est aussi un résultat utile. Notez le message affiché et l'étape où vous êtes bloqué.

## Envoyer votre retour

Remplissez le formulaire **[Rapport de test](https://github.com/charlydsly/estafette-mcp/issues/new?template=rapport-de-test.yml)** sur GitHub (un compte gratuit suffit). Il vous demande votre hébergeur, votre serveur mail, votre agent et ce qui a marché, en quelques clics.

Si un agent a installé Estafette pour vous, il peut aussi rédiger le rapport, ou proposer une correction de ce qui a coincé (un préréglage d'hébergeur, une précision dans la doc) sous forme de pull request. Il ne le fait qu'avec votre accord, vous montre le texte avant et laisse de côté tout ce qui est listé ci-dessous.


## Ce qui ne doit jamais apparaître dans un rapport

Gardez les fichiers EML et les journaux bruts confidentiels.

Les rapports sont publics. N'y mettez jamais :

- un mot de passe, un code d'installation ou un jeton ;
- votre vraie adresse mail ou celle de vos correspondants (écrivez `vous@example.com`) ;
- le contenu d'un mail.

L'adresse de votre serveur Estafette n'est pas nécessaire non plus. Si vous découvrez une faille de sécurité, ne l'écrivez pas dans un rapport : utilisez le [signalement privé](https://github.com/charlydsly/estafette-mcp/security/advisories/new).

## Ce que devient votre retour

Chaque rapport est lu. Ce qui fonctionne entre dans le tableau [Testé avec](tested-with.fr.md), avec votre pseudo GitHub si vous le souhaitez. Ce qui ne fonctionne pas devient une correction ou une précision dans le guide, et vous êtes prévenu dans le rapport quand elle sort.
