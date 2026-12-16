# Contributing / Contribuer

## English

Keep the [documentation](docs/README.md), diagrams and changelog in sync in English and French. Distinguish published versions from source builds. Use a disposable mailbox for integration tests. They empty test folders and can send mail.

Estafette is in pre-release. Version 1 is being built by its maintainer; **code contributions will open once v1 works end to end.**

What already helps:

- **Beta testing**: install the latest pre-release on your hosting and with your agent, then fill in a [test report](https://github.com/charlydsly/estafette-mcp/issues/new?template=test-report.yml). The [beta testing guide](docs/beta.md) explains what to try. Results fill the [Tested with](docs/tested-with.md) table.
- **Hosting presets**: IMAP/SMTP settings and quirks of your web host.
- **Feedback** on the roadmap and the README.
- **Let your agent report back**: if Claude Code, Codex or another agent installed Estafette for you, it can offer to turn what it learned into a test report, a host preset or a doc fix (see [AGENTS.md](AGENTS.md#7-offer-to-give-back-only-with-consent)). You review the text before anything is sent.

Rules for every contribution:

- Contributions are accepted under the project license, GNU AGPL-3.0.
- Never commit a real password, token, key, email address or email content. Use `example.com` and obvious placeholders.
- Keep the core light: PHP 8.2, no framework, no dependency that would not run on shared hosting.

### Privacy checks

Copy your GitHub noreply address from [email settings](https://github.com/settings/emails). Set it in each clone with `git config --local user.email "YOUR_GITHUB_NOREPLY_ADDRESS"`, replacing the placeholder. Check the index with `python3 .github/privacy/check.py --staged`. Python 3 is only needed for development checks.

The Privacy workflow checks new author and committer addresses, commit messages, added text and file names on branch pushes and pull requests. It flags personal addresses, home directories, session links and sensitive file names. The maintainer’s approved work address is allowed only in Git author and committer fields. The check compares a SHA-256 digest and still flags the address in messages and added text. Use example domains in fixtures. Email addresses in `composer.lock` are exempt because dependency metadata credits upstream authors. Gitleaks handles secrets separately. Review binaries and screenshots manually. CI runs after publication, so check locally before pushing.

## Français

Maintenez la [documentation](docs/README.fr.md), les schémas et l’historique à jour en français et en anglais. Distinguez les versions publiées des sources. Réservez une boîte jetable aux tests d’intégration. Ils vident les dossiers de test et peuvent envoyer des mails.

Estafette est en préversion. La version 1 est construite par son mainteneur ; **les contributions de code ouvriront une fois la v1 fonctionnelle de bout en bout.**

Ce qui aide déjà :

- **Bêta-test** : installez la dernière préversion sur votre hébergement et avec votre agent, puis remplissez un [rapport de test](https://github.com/charlydsly/estafette-mcp/issues/new?template=rapport-de-test.yml). Le [guide du bêta-testeur](docs/beta.fr.md) explique quoi essayer. Les résultats remplissent le tableau [Testé avec](docs/tested-with.fr.md).
- **Préréglages d'hébergeurs** : réglages IMAP/SMTP et particularités de votre hébergeur.
- **Retours** sur la feuille de route et le README.
- **Laissez votre agent faire le retour** : si Claude Code, Codex ou un autre agent a installé Estafette pour vous, il peut proposer de transformer ce qu'il a appris en rapport de test, en préréglage d'hébergeur ou en correction de la doc (voir [AGENTS.md](AGENTS.md#7-offer-to-give-back-only-with-consent)). Vous relisez le texte avant tout envoi.

Règles pour toute contribution :

- Les contributions sont acceptées sous la licence du projet, GNU AGPL-3.0.
- Ne versionnez jamais de vrai mot de passe, jeton, clé, adresse mail ou contenu de mail. Utilisez `example.com` et des valeurs fictives évidentes.
- Gardez le cœur léger : PHP 8.2, sans framework, sans dépendance qui ne tournerait pas en mutualisé.

### Contrôles de confidentialité

Copiez votre adresse noreply dans les [réglages GitHub](https://github.com/settings/emails). Dans chaque clone, remplacez la valeur fictive dans `git config --local user.email "VOTRE_ADRESSE_NOREPLY_GITHUB"`. Vérifiez les fichiers préparés avec `python3 .github/privacy/check.py --staged`. Python 3 sert uniquement aux contrôles de développement.

Le contrôle Privacy examine les adresses de l’auteur et du validateur de chaque nouveau commit, les messages de commit, les ajouts de texte et les noms de fichiers sur les branches et les PR. Il signale les adresses personnelles, chemins de répertoires personnels, liens de session et noms de fichiers sensibles. Seuls les champs Git de l’auteur et du validateur acceptent l’adresse professionnelle approuvée du responsable du dépôt. Le contrôle compare son empreinte SHA-256 et continue de signaler cette adresse dans les messages et le texte ajouté. Utilisez des domaines d’exemple dans les tests. Les adresses de `composer.lock` sont exemptées car elles identifient les auteurs des dépendances. Gitleaks vérifie séparément les secrets. Vérifiez manuellement les fichiers binaires et captures d’écran. Les contrôles GitHub ont lieu après publication, d’où l’intérêt de vérifier localement avant l’envoi.
