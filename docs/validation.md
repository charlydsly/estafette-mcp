# Validating 1.0.0-rc.10

[Français](validation.fr.md) · [Matrix](tested-with.md) · [Roadmap](../ROADMAP.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

Before signing off, complete the [review brief](review.md). For local upgrades, also check the last public archive with `scripts/verify-upgrade.sh 1.0.0-rc.9 1.0.0-rc.10`, then 0.7.0-alpha and RC6 in the same way. Place verified archives in `dist/`.

Stable release approval remains open. Use dedicated test accounts. Keep EML files and logs outside the web root and Git. Share only aggregate results and redacted findings. Record `php bin/estafette version` and the commit or archive checksum for every run.

## Installation and rollback

**Preparing the candidate.** On a trusted machine with Git, PHP 8.2+, Composer, Bash, tar and zip, check out the intended revision. Run `scripts/build-archive.sh` from the repository root. The script packages the committed `HEAD`. Check the version and save the checksum of `dist/estafette-1.0.0-rc.10.zip`. Label it as a local build. Use a fresh directory for each installation.

On shared hosting (ZIP) and a VPS (Docker), have a non-programmer follow the [beta steps](beta.md). Time the process from opening the guide to reading the first message and confirming a draft in the mail app. Record elapsed time, assistance and blockers. The target is under 15 minutes without assistance. Record separate results for ChatGPT and Claude in the matrix.

Check a clean install, upgrade from 0.9 and restore in isolation. From the repository with both trusted archives, run `scripts/verify-upgrade.sh 0.9.0-alpha 1.0.0-rc.10`. It runs each version’s updater and checks configuration, signature file, a marker file, a test token and the text and HTML signature in MIME. Network download and Docker volume restoration need separate checks.

With ChatGPT and Claude on desktop and phone, in both languages, check all three modes for new messages, replies and forwards. Test refusal, silence, edits, expiry, revoked rights and network loss. Check receipts and duplicates.

## Two agents on one mailbox

1. On a dedicated test mailbox, enable global confirmation. Limit one agent to drafts and give the other the highest sending permission.
2. Ask each to send you a message with a distinct subject. Check Drafts for the first agent. The second should present its email and wait in the conversation.
3. Correct a recipient, decline the first text and request a new proposal. Check that nothing leaves until you agree to the final version. Count delivered messages and sent copies after confirmation.
4. Revoke one connection. Verify its next call fails while the other still works. Swap roles and repeat.

With local RC7 and RC10 archives, run `scripts/verify-upgrade.sh 1.0.0-rc.7 1.0.0-rc.10 web-approval`. The scenario seeds a pending and a granted request, checks draft fallback and ensures old grants stay invalid after code rollback.

## Signatures and independent review

With a sample signature, generate a local preview without sending.

```sh
umask 077
php bin/estafette signature-preview > signature.eml
```

Open the file in a compatible reader. Then use `send-test` on authorized test accounts to verify delivery in Gmail, Outlook and Apple Mail. It sends immediately. Record platform and version. Check accents, links, line breaks, blocked images, light and dark modes and a reply with quoted text. The new signature should appear once in the authored part. A local preview alone cannot validate a client.

Have an independent reviewer assess the exact revision, OAuth limits, in-chat confirmation, privacy, outbound requests and updates. Record date, scope, fixes and retesting. Keep sensitive details private.

## Seven-day observation

Use Unix seconds and synchronized clocks. Each JSONL line contains one object. Start by declaring the expected consumers. Adjust aliases to match your test.

```sh
umask 077
printf '{"type":"start","at":%s,"consumers":["poll","hook"]}\n' "$(date +%s)" > trial.jsonl
```

1. Deposit at least one control message per 24-hour period for seven days. Independently obtain the watched name, UIDVALIDITY, UID and deposit time from IMAP. Never infer deposits from events. For example, run `php bin/estafette validation-deposit INBOX 72 451 1800000000 >> trial.jsonl` with actual values. Use the same watched name for ID generation.
2. Daily and before closing, run `php bin/estafette validation-events >> trial.jsonl`. Events expire after seven days. Repeated exports of the same ID and sequence count once.
3. Each consumer records every actual processing of a control message including repeats. Append one line such as `{"type":"ack","consumer":"poll","id":"mail_…","at":1800000005}` with the actual `eventId`. Omit message data and tokens.
4. Exercise a 51-message batch, stopped cron, unavailable folder, webhook failure, token refresh and folder generation change on the test system. Record each recovery with `{"type":"resume","at":1800000003}`. Document controls removed before observation with `{"type":"removed","id":"mail_…","at":1800000002}` and keep supporting evidence. These appear separately and are excluded from loss counts.
5. Wait for catch-up and add one closing line.

```sh
printf '{"type":"end","at":%s}\n' "$(date +%s)" >> trial.jsonl
php bin/estafette validation-report < trial.jsonl
```

The report counts losses and duplicates, median and 95th percentile seconds from deposit to first observation at each stage. Catch-up measures time from the first recovery between deposit and observation. Success requires seven covered days with no missing or duplicate events or consumer receipts. It cannot verify completeness of source logs or coverage of incident scenarios. A nonzero exit indicates a discrepancy or invalid log. Limits are 100,000 lines, 10 consumers and 100 recoveries per report.

## ZIP provenance

On tag creation, GitHub Actions signs ZIP provenance and checks the bundle before drafting the release. For a published archive with a Sigstore bundle, use a recent GitHub CLI. Local development builds lack this attestation. The update button still checks SHA-256.

```sh
zip=estafette-1.0.0-rc.10.zip
sha256sum -c "$zip.sha256"
gh attestation verify "$zip" --bundle "$zip.sigstore.json" --repo charlydsly/estafette-mcp --signer-workflow charlydsly/estafette-mcp/.github/workflows/release.yml
```
