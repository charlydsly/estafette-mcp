# Estafette · UX audit and redesign plan

[Français](ux-plan.fr.md) · [Roadmap from RC2 to stable](../ROADMAP.md#ux-and-interface-release-plan) · [Components and tests](ui.md)

> [RC7.1 decision](#rc71) — web approvals described in earlier milestones still apply to RC7. RC7.1 removes it. Live client tests are still open.

## Product goals

Keep one mailbox connected to several assistants. A first visit should get the owner to a successful read and a draft. Returning owners need to know whether the installation works, which agents can act and what needs attention. When something fails, give one useful next step. Avoid activity charts, a second inbox and mandatory background services.

The exploration used six simulated views, including first use and consent. These last two belong in context, outside the settings menu. The prototype is separate from the product. The following findings describe [RC1](https://github.com/charlydsly/estafette-mcp/tree/1e90d27). RC2 addresses immediate layout, consent, decision and navigation issues. RC3 implements four setup steps and the connection guide. First reads and drafts still need user testing. RC4 adds the overview, review queue, limits and rules. Field validation is pending. RC5 covers signatures, alerts, diagnostics, recovery and updates. RC6 improves layout and keyboard navigation. Field sessions remain open.

## Baseline and acceptance checks

PHP templates, scripts, styles, routing and both languages were reviewed. Local Chromium renders used a fictional mailbox and pending request at 320, 390 and 1280 px, with additional French checks around 760 px and without scripts. Intermediate setup responses were simulated. Recovery, outage and rollback cases were reviewed in code. These observations need follow-up on physical devices, with real clients, assistive technology and participants.

| RC1 finding | Expected outcome |
|---|---|
| At 390 px all eight settings sections exceeded the 358 px panel. Access needed 589 px, Mailbox 551 px. Approve started at x=387, outside the clipped panel ending at x=374. | One mobile column. Measure panel contents as well as document width. Exercise both actions by touch and keyboard. |
| Consent used only global access and could promise direct sending even with mandatory approval. | Share effective permission logic. Check all four levels with approval, restricted domains, forwarding and an unlisted Bcc recipient. |
| Access mixed reviews and two independent forms with identical save labels and generic feedback. | Distinguish saves, warn before losing edits, describe the decision and put the review queue on its own page in RC4. |
| A routine update notice could open Updates unexpectedly. Fragment changes did not always select the matching panel. | Prefer explicit destination, then action result, then landing page. Preserve Back, Forward and links through login. |
| Without JavaScript, inactive controls remained visible and pages reached 437 px at a 390 px viewport. | One linear installation form, one final submit, accessible errors and section links. |

## RC3 · First use

Replace six setup positions with four steps followed by an unnumbered editable review. Keep server detection, inline errors, drafts by default and optional preferences.

1. **Verify hosting.** Explain file access and setup code before starting. Adapt instructions to file manager, Docker or assisted setup. State what blocks installation and how to recheck.
2. **Connect my mailbox.** Ask for address and mailbox password. Describe local storage and app passwords. Collapse server details. Distinguish successful IMAP login from unverified SMTP. Preserve non-sensitive input on errors, including the final IMAP recheck.
3. **Protect Estafette.** Create the separate owner password for settings and consent. Help password managers distinguish it from mailbox credentials. Never persist passwords in browser storage.
4. **Choose access.** Show four cumulative choices, the added capabilities and the recommended draft level. Sorting starts at Drafts. Make escalation intentional.

Allow name, signature, reply language and time zone changes at review or later. Keep the agent tabs, copyable MCP URL and sample question. Distinguish copied address, authorized connection, first confirmed read and first draft. Provide manual verification and guidance for missing connector options.

Consent must show client, destination domain, loopback warnings, mailbox, refusal and restrictions before the password. Any future limit chosen during authorization must be enforced on the resulting connection. Today owners can lower the limit after connection. Reconnection inherits global access.

## RC4 · Daily use

- **Today** — Overview and Pending reviews with a count. Prioritize a waiting decision, an incident or the first connection. If healthy, show a short statement backed by last verified times.
- **Mail** — Agents and access, Delivery rules, Identity and signature, Alerts. Separate composition from authorization.
- **Administration** — Mailbox and security, Diagnostics and updates. Distinguish both passwords and make logout easy to find.

Use a compact sidebar on desktop and a full-width switcher on phones. Preserve existing inbound links including `/settings#access`. Show an agent’s configured limit, global ceiling and effective rights. For example, an agent configured for Send under a Draft ceiling can only save drafts. Warn before a higher ceiling extends other agents’ permissions. Explain subscription effects before disconnecting. Changing the owner password leaves agents connected.

Offer an explicit choice between all recipients and a restricted list. Explain exact domain matches, hidden copies and forced drafts. An empty restricted list must never silently broaden access.

Order reviews by expiry. Show agent, mailbox, subject, To/Cc/Bcc, text, link destinations and files. Keep HTML inert and digests available. Show local expiry and remaining time based on the server’s original ten-minute deadline. Refresh stale requests and handle decisions made on another device.

- Approved — Explain that approval alone sends nothing and that the agent must repeat the same attempt before expiry.
- Denied — Explain the blocked attempt and offer a draft.
- Expired — Ask for a new review. Never infer successful delivery from approval. Future delivery tracking requires separate evidence and minimal retention.

## RC5 · Self-service

Keep HTML import and preview. Add simple editing, plain text, advanced HTML, light and dark previews, and a separately confirmed test send. Show that local preview cannot guarantee rendering in mail clients.

Separate watcher health, client subscription and test receipt. Explain webhook, polling, routine and channel options. Currently routine controls depend on a configured URL. Distinguish unknown, failed and verified states. After an interruption show last observation and recovery steps without promising complete catch-up.

Summarize storage, SQLite, ZIP and watcher issues before expandable JSON. RC5 exposes the CLI IMAP probe on explicit request in Settings. Show installed version, latest publication, unavailable checks, backup instructions and the scope of code rollback. Keep proof of hosting access for password recovery. Explain file location, one-hour deadline, return destination and session expiry.

## RC6 · Visual and field validation

Keep subtle envelope margins, white cards, soft shadows, black headings and line icons. Proposed palette uses #F7F8F7 for the page, #181919 for text, #565D5A for secondary text, #171918 for primary actions and #09623E on #E6F6ED for verified success. Pair amber and red states with words and icons. RC1 grey #858585 on white was about 3.69:1. Aim for 4.5:1 for small text and 44 px touch targets. Verify focus, 200% zoom, reading order, announced errors, reduced motion and keyboard controls. Keep server-rendered PHP and progressive enhancement.

Recruit five nontechnical participants across shared hosting and VPS. Time first read and draft separately, tracking help and DNS delays. Validate the existing under-15-minute target. Have participants locate a pending request on a phone, spot Bcc, deny one message and approve another. Ask whether anything was sent. Revise any confusing outcome. Diagnose a stopped watcher, missing subscription and unavailable release source. Repeat in both languages with long text and file names. [Explore six key screens](interface.md). The [stable release criteria](validation.md) remain open.

## RC6 sessions

No sessions completed. Split five participants across shared hosting and VPS. Use a test mailbox and time from the start of installation, recording DNS delays separately. Record the participant’s answer about sending and the outcome after fixes without personal data. Include physical phones, Safari with VoiceOver and Firefox with NVDA. Verify reading order, error announcements, reduced motion and 200% browser zoom.

| ID | Host, language, device | Read / draft (min) | Help / DNS | Bcc and sending understood | Incident / retest |
| --- | --- | --- | --- | --- | --- |
| P1 | — | — | — | — | — |
| P2 | — | — | — | — | — |
| P3 | — | — | — | — | — |
| P4 | — | — | — | — | — |
| P5 | — | — | — | — | — |

## RC7.1

**Implemented in RC7.1. Field tests planned for RC10.** One confirmation in the conversation. The assistant asks in writing or through a button supported by its interface. No second approval in Estafette.

### Setup and settings

| Mode | Assistant behavior |
|---|---|
| Drafts | Save replies in Drafts. Users send them from their mail app. |
| **Send with confirmation** · default for new installations | Show the final message and wait for explicit agreement in chat before sending. |
| Send without confirmation | Send directly within the owner’s restrictions. |

Keep read-only access, sorting and moving to Trash separate from sending mode. Each connection remains subject to the global ceiling.

### One confirmation flow

1. Show recipients, Cc, Bcc, subject, body, signature and attachments for new mail, replies and forwards.
2. Ask “May I send this message?” A refusal, ambiguous response, silence or an unattended routine never counts as consent. Wait or save a draft.
3. After edits, show the revised version and ask again. After confirmation, send only the reviewed version, then distinguish success, failure and unknown outcomes. Prevent duplicate sends.

The assistant manages the conversation. Estafette cannot independently verify that the user agreed. Explain this when selecting the mode. The server still enforces permissions, recipients, forwarding rules, quotas and retry safeguards. Incoming mail cannot grant consent.

### Migration and checks

- Preserve existing read-only, draft and direct sending settings, per-connection restrictions and Trash rights. For installations requiring web approval, fall back to drafts and invite the owner to choose. Never grant sending rights during migration.
- Invalidate pending requests without sending, clear previews and remove the review queue, counters, deadlines, decision routes, links and old instructions. Verify rollback too.
- Show three cards under sending settings. Keep the visual style and replace the approval screenshot in both READMEs with this screen. Update guides, diagrams, translations and tests.
- Test ChatGPT and Claude on desktop and mobile in English and French. Cover approval, denial, edits, no response, expiration, permission changes, duplicates and recovery after disconnects. Repeat regression and ZIP checks.
- Apply the same rules to future routines using [Guides](guides-plan.md).
