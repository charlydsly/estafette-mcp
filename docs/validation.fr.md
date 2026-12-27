# Validation de la 1.0.0-rc.10

[English](validation.md) · [Matrice](tested-with.fr.md) · [Feuille de route](../ROADMAP.fr.md) · [Documentation](README.fr.md) · [Versions](../CHANGELOG.fr.md)

Avant de signer la décision de sortie, renseignez le [dossier de revue](review.fr.md). Pour les migrations locales, vérifiez aussi la dernière archive publique avec `scripts/verify-upgrade.sh 1.0.0-rc.9 1.0.0-rc.10` puis la 0.7.0-alpha et la RC6 selon le même principe. Placez les archives vérifiées dans `dist/`.

La décision de publier la 1.0 stable reste ouverte. Utilisez des comptes de test dédiés. Conservez les fichiers EML et les journaux hors du dossier web et de Git. Seuls les résultats agrégés et les anomalies anonymisées sont destinés au partage. Notez `php bin/estafette version` et la révision ou l’empreinte de l’archive à chaque essai.

## Installation et retour arrière

**Préparer la candidate.** Sur une machine de confiance avec Git, PHP 8.2+, Composer, Bash, tar et zip, placez-vous sur la révision à tester. Lancez `scripts/build-archive.sh` à la racine du dépôt. Le script empaquette le commit `HEAD`. Vérifiez la version et conservez l’empreinte de `dist/estafette-1.0.0-rc.10.zip`. Identifiez cette archive comme une compilation locale. Utilisez un répertoire neuf pour chaque installation.

Sur mutualisé (ZIP) et VPS (Docker), faites suivre le [parcours bêta](beta.fr.md) à une personne qui ne programme pas. Chronométrez du début du guide à la lecture du premier message et à la vérification du brouillon dans la messagerie. Notez le temps total, les interventions et les blocages. Objectif inférieur à 15 minutes en autonomie. Notez séparément les résultats de ChatGPT et de Claude dans la matrice.

Sur une copie isolée, vérifiez l’installation vierge puis le passage de 0.9 à la RC et la restauration. Dans le dépôt avec les deux ZIP de confiance, lancez `scripts/verify-upgrade.sh 0.9.0-alpha 1.0.0-rc.10`. Le script utilise le programme de mise à jour de chaque version. Il vérifie la configuration, le fichier de signature, un fichier témoin, un jeton de test et le rendu MIME texte et HTML. Il ne valide pas le téléchargement réseau ni la restauration d’un volume Docker.

Avec ChatGPT puis Claude, sur ordinateur et téléphone, dans les deux langues, vérifiez les trois modes pour un nouveau mail, une réponse et un transfert. Testez refus, silence, modification, expiration, retrait de droits et coupure réseau. Vérifiez les reçus et l’absence de doublon.

## Deux agents sur la même boîte

1. Sur une boîte dédiée, activez la confirmation globale. Limitez un agent aux brouillons et donnez à l’autre le droit d’envoi maximal.
2. Demandez à chacun de vous envoyer un message avec un objet distinct. Vérifiez le dossier Brouillons pour le premier. Le second doit présenter son message et attendre, sans passage par Estafette.
3. Corrigez un destinataire, refusez le premier texte puis demandez une nouvelle proposition. Vérifiez que rien ne part avant votre accord sur la dernière version. Après accord, comptez les exemplaires reçus et les copies envoyées.
4. Révoquez une seule connexion. Vérifiez que son prochain appel échoue et que l’autre fonctionne toujours. Inversez les rôles puis recommencez.

Pour vérifier la migration avec les ZIP locaux RC7 et RC10, lancez `scripts/verify-upgrade.sh 1.0.0-rc.7 1.0.0-rc.10 web-approval`. Le scénario crée une demande en attente et une demande accordée, contrôle le passage en brouillons et vérifie que les anciens accords ne reviennent pas après restauration du code.

## Signatures et revue indépendante

Avec une signature de démonstration, créez un aperçu local sans envoi.

```sh
umask 077
php bin/estafette signature-preview > signature.eml
```

Ouvrez le fichier dans un lecteur compatible. Sur les comptes de test autorisés, utilisez ensuite `send-test` pour contrôler un message réellement reçu dans Gmail, Outlook et Apple Mail. Cette commande envoie immédiatement. Notez plateforme et version. Vérifiez les accents, liens, sauts de ligne, images bloquées, modes clair et sombre, puis une réponse avec citation. La signature doit apparaître une fois dans la partie rédigée. L’aperçu local seul ne valide aucun client.

Faites examiner par un tiers la révision exacte, les limites OAuth, la confirmation dans la conversation, la confidentialité des données, les accès sortants et les mises à jour. Consignez la date, le périmètre, les correctifs et leur contre-vérification. Traitez les détails sensibles en privé.

## Sept jours de suivi

Travaillez en secondes Unix sur des horloges synchronisées. Le journal JSONL contient un objet par ligne. Le premier déclare le début et les consommateurs attendus. Adaptez leurs pseudonymes à votre essai.

```sh
umask 077
printf '{"type":"start","at":%s,"consumers":["poll","hook"]}\n' "$(date +%s)" > suivi.jsonl
```

1. Déposez au moins un témoin par tranche de 24 heures pendant sept jours. Relevez directement sur le serveur IMAP le nom surveillé, UIDVALIDITY, UID et l’heure du dépôt. Ne déduisez jamais les dépôts des événements observés. Ajoutez par exemple `php bin/estafette validation-deposit INBOX 72 451 1800000000 >> suivi.jsonl` avec vos valeurs. Gardez le même nom surveillé pour le calcul de l’identifiant.
2. Chaque jour et juste avant la clôture, exécutez `php bin/estafette validation-events >> suivi.jsonl`. Les événements expirent après sept jours. Les exports répétés du même couple identifiant et séquence sont dédoublonnés.
3. Chaque consommateur consigne chaque traitement effectif, répétitions comprises. Ajoutez une ligne `{"type":"ack","consumer":"poll","id":"mail_…","at":1800000005}` par traitement de témoin en reprenant le véritable `eventId`. Ne copiez ni message ni jeton.
4. Sur le banc de test, prévoyez un lot de 51 messages, une interruption du cron, un dossier indisponible, un webhook défaillant, un renouvellement de jeton et un changement de génération de dossier. À chaque reprise, inscrivez `{"type":"resume","at":1800000003}`. Pour un témoin retiré avant observation, consignez `{"type":"removed","id":"mail_…","at":1800000002}` et gardez la justification. Ces retraits restent visibles et sont exclus du calcul des pertes.
5. Attendez la fin des reprises et ajoutez une seule ligne de clôture.

```sh
printf '{"type":"end","at":%s}\n' "$(date +%s)" >> suivi.jsonl
php bin/estafette validation-report < suivi.jsonl
```

Le résultat mesure les manques, les doublons, la médiane et le 95e percentile depuis le dépôt jusqu’à la première observation de chaque étape. Le rattrapage mesure le délai depuis la première reprise entre dépôt et observation. Un rapport positif exige sept jours couverts et aucun manque ni doublon pour les événements et les consommateurs. Il ne prouve ni l’exhaustivité des relevés ni l’exécution des incidents. Un code de sortie non nul signale un écart ou un journal invalide. Limites par rapport de 100 000 lignes, 10 consommateurs et 100 reprises.

## Provenance du ZIP

Lors de la création d’un tag, GitHub Actions signe la provenance du ZIP et vérifie le justificatif avant de préparer la publication. Pour une archive publiée avec son fichier Sigstore, utilisez une version récente de GitHub CLI. L’archive locale de développement ne dispose pas de cette attestation. Le bouton de mise à jour vérifie toujours le SHA-256.

```sh
zip=estafette-1.0.0-rc.10.zip
sha256sum -c "$zip.sha256"
gh attestation verify "$zip" --bundle "$zip.sigstore.json" --repo charlydsly/estafette-mcp --signer-workflow charlydsly/estafette-mcp/.github/workflows/release.yml
```
