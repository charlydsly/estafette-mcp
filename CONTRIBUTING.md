# Contributing / Contribuer

## English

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

## Français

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
