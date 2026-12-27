# RC10 · Pre-release review brief

[Français](review.fr.md) · [Release criteria](../ROADMAP.md) · [Measurements](tested-with.md) · [Protocol](validation.md)

This internal review covers candidate changes and prepares independent review. Stable approval remains open. Use fictional messages on an isolated installation.

## RC10 checks

- Check HTML and plain text signatures during concurrent saves and a rejected write. Exercise account recovery and previous session invalidation with `python3 tests/Browser/live.py`.
- Verify recovery code expiry, incorrect entries and replay in SettingsPageTest. InstallerTest covers a second installation. Inspect storage permissions after replacing files.
- ImapPerformanceTest checks discovery of 100 folders with a single LIST even without LIST-STATUS. DeliveryControlsTest checks cleanup of stale permissions.
- The HTTP entry point reads at most 1,000,001 bytes to enforce a 1,000,000-byte body limit. PHP handles multipart uploads separately. The IMAP client limits metadata lines to 8 MiB, checks a 32 MB budget before each literal and allows 128 levels of nesting. Verify large messages and provider-specific responses in field trials.

## Review checklist

| Decision | Safeguards and evidence to inspect | Follow-up |
|---|---|---|
| Who can act? | The application limits tools by mailbox and connection. RemoteAccessTest covers two connections and token renewal. | Repeat with ChatGPT and Claude. Check revocation from another device and account recovery. |
| Which message can leave? | A reference binds connection, key and content for ten minutes. | Compare Bcc, signature and files received. Check how the agent handles refusal. |
| How should incoming text be handled? | Assistant instructions include headers, links and attachments. MailHelpersTest checks marker separation in text. | Assistants may misinterpret instructions. Keep permissions minimal, verify recipients and use drafts for sensitive mail. |
| What leaves the host? | HttpsWebhookClient checks the public destination and certificate. Review subscriptions, Claude alerts, log rotation and diagnostic data. | Check what each service receives, backup permissions and hosting log privacy. |
| Can users roll back? | Updater checks the digest, declared extracted size (250 MB total), web entry point and backup entries. UpdateTest covers legacy manifests and interrupted downloads. | Check the signed archive, network update, low disk space and Docker volume restoration. Keep independent copies of configuration and data. |

## Limits and recovery

Rollback replaces code. It cannot restore email or a database. Recovery runs automatically when the probe returns a server error or throws an exception. An unavailable probe may return an unknown result. After every update, reopen settings and confirm the assistant can read a message. After an abrupt interruption, preserve the update folder and backups before intervening. A top-level inventory cannot guarantee the integrity of every file.

For large mailboxes, repeat the [roadmap measurements](../ROADMAP.md) on real servers. Local tests include dense and sparse searches, large files, encodings and generated MIME exchanges. Measure available memory on shared hosting too.

## Independent report to complete

| Commit and SHA-256 | Date and scope | Residual risk | Fix and retest | Decision |
|---|---|---|---|---|
| Pending | External review pending | To assess | Pending | Open |

Include installation, sessions, OAuth, storage, outbound traffic, dependencies, signatures and release process. Use [private reporting](../SECURITY.md#english) for sensitive details. Publish only anonymized conclusions.
