# Estafette and four email projects for agents

[Full French research notes with source links](comparatif.fr.md) · [Current release plan](../ROADMAP.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

> Historical baseline. See the [changelog](../CHANGELOG.md) for changes through 1.0.0-rc.1.

This is the baseline for [Estafette 0.7.0-alpha](https://github.com/charlydsly/estafette-mcp/tree/b0f4c74f6862577728ae12912c5ca3d91001d6a8), before the 0.7.1 changes. The other four repositories were reviewed statically. Only Estafette was run. Its original 139 PHP tests, 719 assertions and two channel tests passed. These checks complement the independent review planned for v1.

## Product and architecture

Keep PHP 8.2, plain streams, SQLite, cron, the shared-hosting ZIP and the VPS image. Keep the mail layer independent of MCP and retain separate read, sort and write tools. Let the owner grant access to existing mailboxes from multiple assistants. Keep automated decisions with the agent. Preserve draft mode, non-marking reads, server-side attachment reuse and the ability to revoke access.

| Revision | Lessons from the code | Trade-offs |
|---|---|---|
| [AgenticMail 8f9a2ee](https://github.com/agenticmail/agenticmail/tree/8f9a2ee1909a372b131ba1fcc73f24500f37978a) | Testable outbound checks, approval queue and distinct mail delivery and worker activation. Let the owner control routine frequency, folders, hours and detail. | Sender headers alone do not authenticate a person. Pattern matches can be wrong. Stalwart, relay management, FTS5 copies and large client-specific dispatchers add operational costs. |
| [email-tool ded2de3](https://github.com/skhan61/email-tool/tree/ded2de3d02f400da2217059c3f0388af993fa16e) | Combine global and mailbox policies, bind expiring approval to the final recipients and content, preserve the old draft until the replacement exists, preview redacted diagnostics. Test shipped bundles, fuzz parsers, verify signatures and provenance. | A desktop keyring and local OAuth callbacks require adaptation for hosted PHP. Check client support before relying on interactive approval. A local log key offers limited protection against full host compromise. |
| [email-mcp 7d31cd5](https://github.com/codefuturist/email-mcp/tree/7d31cd5eac8788bd69237c18e3ee1e1fe2816ab7) | Track SMTP submission separately from confirmation, bound conversation text, handle flowed text, parse ICS and adapt labels to the provider. Expose data freshness. | An optional mirror needs invalidation, deletion tracking and retention. Its sync engine documents incomplete QRESYNC support. Measure before adding a mirror. |
| [email f22348e](https://github.com/n24q02m/email/tree/f22348ec7523bdcc4ae0bd8276d0a732638057b2) | Window IMAP searches, test sparse results and unordered fetches, distinguish unavailable accounts from empty results, provide structured recovery guidance and on-demand MCP help. | A single tool combining search and sending cannot give each action distinct read-only annotations. Check PARTIAL support independently of ESEARCH and handle server refusal. |

## Baseline reliability findings

- In a temporary SQLite database, interrupting delivery insertion and repeating the event left one event and zero queued webhooks. Commit the event, deliveries and watched UID together. Deduplicate network retries by event ID. Report continuity gaps after folder generation changes.
- Two hourly quota checks before either write allowed two submissions with a limit of one. Reserve before network access. Retain uncertain outcomes, distinguish successful SMTP from a failed Sent copy, and avoid blind APPEND or COPY retries.
- Check Trash permissions after resolving the destination. Bind operations to folder generation when available. Minimize logs, which previously included subjects and To, Cc and Bcc. Future per-client consent should survive token renewal and require fresh approval for increases.
- The original thread search used the source folder, Inbox and Sent, up to 20 reference IDs and bounded pages. Indicate the actual scope. Measure calls and context cost for a whole conversation. Test partial MIME bodies and files arriving before the text part.

## Baseline measurements

A synthetic SEARCH response with consecutive UIDs on PHP 8.4.27 used the following additional peak memory before network latency, summary fetching and final pagination. Each size was measured once.

| Matching UIDs | Peak increase | Local processing |
|---:|---:|---:|
| 1,000 | 0.17 MiB | 1 ms |
| 10,000 | 2.12 MiB | 16 ms |
| 100,000 | 18.44 MiB | 166 ms |
| 250,000 | 40.74 MiB | 423 ms |

Compact JSON tool listings measured 6,392 bytes for read, 18,096 for draft, 18,414 for send and 19,158 for delete. The corresponding tool counts were 6, 13, 13 and 14. Measure actual client caching and token use separately. Prioritize independent installation success, duplicate sends, event delivery, latency, thread fidelity and calls per correct draft.
