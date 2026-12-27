# Roadmap

[Version française](ROADMAP.fr.md) · [Documentation](docs/README.md) · [Versions](CHANGELOG.md)

The original milestones define goals. See the changelog for delivered changes.

| Phase | Version | What gets built | Exit criterion |
|---|---|---|---|
| 0 · Planning | before any code | Plan, decisions, name, license (AGPL-3.0) | Decisions settled ✅ |
| 1 · Reading | v0.1-alpha | Light IMAP core in PHP, no framework; reading and sorting tools | Works on a real shared-hosting mailbox |
| 2 · Sending and signature | v0.1 | Send, reply, drafts, Markdown; HTML signature; draft mode by default | Signature renders correctly in Gmail, Outlook and Apple Mail |
| 3 · Remote and secure | v0.2 | HTTP transport, OAuth 2.1, shared-hosting archive and Docker image; ChatGPT and Claude | Third-party security review |
| 4 · Events | v0.3 | MCP Events (webhook, poll); IMAP IDLE listener restarted by cron | No missed email over 7 days |
| 5 · General availability | v1.0 | Setup assistant per hosting type, docs, agent-driven install | Installed in under 15 minutes by people who don't code |

**Current status.** Test the five phases on `main`. [RC10 prerelease](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.10). Earlier field results apply to the versions tested.

**1.0.0-rc.10 · validation in progress.** The [procedure](docs/validation.md) covers signatures, seven days of control messages, independent review and timed installs. See the [matrix](docs/tested-with.md) for local results. Simulations cannot validate a live week. Stable release criteria remain open.

**0.9.0-alpha integrated.** [Delivery controls](docs/try-it.md#control-outgoing-mail) and [routine filters](docs/claude.md) are available. Disposable mailbox tests cover approved delivery and fallback to drafts. Local tests include distinct access limits, revocation, expiry, audit rotation and overnight retries. Field tests with two OAuth clients on a hosted installation and a test Claude routine remain open.

**Development measurements for 0.8.0-alpha.** On local GreenMail, a synthetic 100-message compact thread took 1 MCP call and 21 IMAP commands after login. The complete JSON response weighed 98,715 bytes for 792 body characters, down from 166,909 bytes before trimming headers in the same version. One local run took 942 ms. To reproduce it, run the `testHundredMessageConversationInOneMcpCall` integration test with `ESTAFETTE_BENCHMARK=1` on a **disposable** server. The suite empties test folders.

Simulations cover 100 folders in one LIST-STATUS command, dense and sparse matches among 250,000 messages with PARTIAL, fallback without these extensions and text following a large attachment. Draft tests cover stale versions and a lost connection during the move. **Field validation remains open** on dedicated shared-hosting and VPS test accounts, especially advertised extensions, latency and concurrent phone edits. Hosting tests from earlier versions do not validate these changes.

## Milestones and remaining checks

The [comparison](docs/comparatif.md) preserves the baseline and four source revisions. Changes through 0.9 are integrated. The v1 exit criteria remain open.

| Release | Work | Validation |
|---|---|---|
| 0.7.1-alpha · fixes | Check the actual Trash destination, guard UIDVALIDITY, reserve shared quota, support retry keys for sends and drafts, minimize logs, handle lost IMAP replies, commit events and deliveries together, window searches | Disconnects, duplicates, concurrent quota use, upgrades, localized folders, replay over 100 events, simulated 250,000-message folder |
| 0.8.0-alpha · performance and usability | Measure IMAP commands and latency on real hosts, PARTIAL where supported, LIST-STATUS, targeted MIME reads, compact threads with a text budget and optional archives, conflict-aware draft editing, structured errors, health check and previewable redacted report | Dense and sparse mailboxes, 100 folders, 100-message threads, large documents, concurrent mobile edits, MCP calls and bytes |
| 0.9.0-alpha · control | Per-connection rights capped by global settings, approval bound to the final message, recipient and forwarding rules, minimal history with rotation, routine controls for folders, time, frequency and detail | Two agents with distinct rights, revocation, expired and denied approvals, draft fallback, recovery |
| 1.0 · validation | Gmail, Outlook and Apple Mail signatures, external review, seven days of observation and self-service setup in under 15 minutes | Refresh the host, mailbox, agent and version matrix on shared hosting and VPS |
| After 1.0 | Google and personal Microsoft mailbox OAuth, multiple accounts, aliases and signatures, scheduled sending with cancellation, read-only ICS invitations, provider-aware labels, templates and reminders | Validate demand with beta testers and document support costs |

### Checks to retain

- Compare test mail deposited, unique events and acknowledgements per consumer over seven days. Measure losses, duplicates, median and 95th percentile latency and catch-up time. Include stopped cron, missing folders, failed webhooks, bursts of 51 messages, token rotation and generation resets. Document messages removed before observation.
- Install the shipped ZIP in a clean directory, upgrade and roll back. Add independent artifact signatures, provenance and fuzz tests for MIME, encodings, files and IMAP responses.
- Consider contacts, analytics, undoing moves, more file formats, sensitive-content warnings, on-demand MCP documentation and optional caching with expiry. Measure before mirroring mail.
- Keep PHP 8.2+, SQLite, ZIP, Docker, cron and separate MCP tools. Keep notification and agent activation separate. Leave intelligent triage to the agent. Avoid mandatory external services, models and long-running processes.

## Testing strategy

- **v1** must be validated on one shared host and one VPS, with ChatGPT and Claude.
- **Other hosts and agents** (Le Chat, Grok, Muse…) are covered by beta testers, who report their results in the [Tested with](docs/tested-with.md) table. See [Become a beta tester](docs/beta.md).

## UX and interface release plan

[Audit, journeys and acceptance tests](docs/ux-plan.md) · [Component guide](docs/ui.md)

| Milestone | Scope | Exit check |
|---|---|---|
| 1.0.0-rc.2 · foundations | Responsive layouts, visual system, accessible controls, navigation, accurate consent and decision feedback | Both languages at nine widths with and without JavaScript, approval and permission tests |
| 1.0.0-rc.3 · first use implemented, field validation pending | Four setup steps, optional identity, review, client consent and connection guidance | Reach a first read and draft, distinguish copied URL from connected client |
| 1.0.0-rc.4 · daily use implemented, field validation pending | Overview, pending reviews, agent limits, delivery rules and effective permissions | Find and decide a request on mobile, understand expiry and retry, check Bcc |
| 1.0.0-rc.5 · self-service implemented, field validation pending | Signatures, alert setup and health, recovery, diagnostics, updates | Recover from a stopped watcher, missing subscription, bad credentials and unavailable update source |
| 1.0.0-rc.6 · UI implemented, field validation pending | Usability sessions, cross-browser and assistive technology tests, final translations, documentation and screenshots | Record remaining friction and repeat corrected journeys |
| 1.0.0-rc.7 · consolidation | Security, recovery, reliability and guides | Internal review and regression tests |
| 1.0.0-rc.7.1 · implemented, field tests pending | [Three sending modes](docs/ux-plan.md#rc71), confirmation in chat and retirement of web approvals | Preserve permissions on upgrade and test ChatGPT and Claude |
| 1.0.0-rc.8 · public preview | Distribution and field sessions | Evidence by build, host and assistant |
| 1.0.0-rc.9 · public preview | Recovery, Claude Code, resource limits and concurrency | Repeat affected journeys and measurements |
| 1.0.0-rc.10 · public preview | Signature saves and HTTP test isolation | Check concurrent edits, account recovery and RC9 upgrades |
| 1.0.0 · stable | All prior functional and security criteria remain required | [Field protocol](docs/validation.md) and [evidence](docs/tested-with.md) |

## Deciding when to ship 1.0

Freeze features after RC7.1. Record each revision and digest in the [matrix](docs/tested-with.md). Local simulations cannot close field checks. Leave boxes open until evidence is complete.

- [ ] **RC7** — review trust boundaries, permissions and approvals, MIME and IMAP tests, dependencies, memory, performance, errors, updates and backups. Check PHP 8.2–8.4, Docker, channel, both languages, keyboard and WebKit. [Review brief](docs/review.md).
- [ ] **RC7.1** — offer Drafts, Send with confirmation (default for new installations) and Send without confirmation. Delegate confirmation to the assistant. Check restrictions, upgrades and removal of web requests before public preview.
- [ ] **RC8** — publish a verified preview. Install the ZIP on shared hosting and Docker on a VPS. Check network upgrades from the latest public build, rollback and volumes. Test ChatGPT and Claude on both, two connections with different rights and a Claude routine. Measure large mailboxes and concurrent editing on a phone.
- [ ] **Reliability** — on each host track control messages for seven days without loss or duplicates, including incidents. Measure delays and recovery using the [protocol](docs/validation.md). Check signatures received in Gmail, Outlook and Apple Mail in light and dark modes, including replies and forwards.
- [ ] **Security** — obtain independent review of the revision, fix and retest. No known high or critical issues open. Document residual risks.
- [ ] **Usability** — [five sessions](docs/ux-plan.md#rc6-sessions), independent first read and draft in under fifteen minutes, Bcc, drafts, confirmation and actual delivery, revocation, recovery and diagnostics. Include iPhone, Android, Safari, VoiceOver, NVDA, actual 200% zoom and reduced motion.
- [ ] **RC10 in validation** — correct findings and rerun affected checks, including seven days if monitoring changes. Refresh guides, screenshots, limitations, migration, changelog and release notes in both languages.
- [ ] **Stable** — validate the final commit, bump to 1.0.0, merge, tag `v1.0.0`, check the ZIP, SHA-256 and Sigstore provenance in the GitHub draft. Install that ZIP, publish and monitor incidents. Decide separately on signing independently of the build service.

## Later

- **OAuth sign-in to mailboxes** (“Sign in with Microsoft / Google”) for Outlook.com, Hotmail and Gmail Workspace.

### Guides

After 1.0, let users and authorized assistants create and update versioned rule files in Estafette. A main guide directs each task to the relevant rules, including identity, style, prospecting and AI model preferences. [User journeys, examples and acceptance checks](docs/guides-plan.md).

## Out of scope

- Business Microsoft 365 (needs the administrator's consent; official connectors exist).
- Deciding what to do with incoming email: Estafette emits events, your agent reacts.
