# Guides · Personalize how assistants handle email

[Français](guides-plan.fr.md) · [Roadmap](../ROADMAP.md#guides)

**Planned after 1.0, with no release date yet.** Users will be able to describe their working habits once in Estafette and reuse them across authorized assistants and routines.

## One main guide per mailbox

In **Guides**, users will be able to create, name and edit rule files and choose which one to read first. Files stay on their hosting. Markdown is proposed for readability, links and comparisons. Users can also ask an authorized assistant to create and update files.

For each task, Estafette will tell the assistant how to read the current main guide. This file contains shared instructions and directs the assistant to the relevant guides. Here is a sample main guide written by a user.

> Before writing on my behalf, read **Identity** and **Style**.
>
> - First contact or follow-up after a trade show → also read **Prospecting**.
> - Reply to an existing customer → read **Customer follow-up**.
> - To choose a writing or proofreading model → consult **AI models**.
> - For a simple date lookup, find and cite the source. No writing guides needed.
>
> If two tasks seem equally likely, ask what I intend.

| File | Sample rule |
|---|---|
| Identity | I run a design studio. I sign as Camille. Check the schedule before promising a deadline. |
| Style | Use a professional greeting with new contacts. Keep sentences short and close with one question. |
| Prospecting | Mention how we met, personalize the opening and offer a fifteen-minute call. Respect opt-outs. |
| Customer follow-up | Refer to the last commitment in the thread and state the next step without inventing a date. |
| AI models | For simple follow-ups, prefer an available fast model. For complex proposals, use my usual writing model when possible. |

The assistant’s software controls model selection. If it cannot switch models, it should say so. A preference does not authorize sharing data with another provider.

## A proactive example

An authorized routine detects a reply to outreach. The assistant reads the main guide, checks the thread and consults relevant rules. If the contact opts out, it prepares no follow-up. Otherwise, it can draft a response in the preferred style. In confirmation mode, it saves a draft or waits if nobody is available. Mailbox restrictions always take precedence.

## Edit without losing previous work

1. **Create and review.** List guides with a “Main” label, date and last editor. Include an editor, preview and main guide selector.
2. **Delegate.** Grant separate read, create and edit permissions per connection. Let assistants access permitted guides and follow their links via MCP. Reserve permission changes and main guide selection for the owner.
3. **Track.** Save each revision with human or assistant attribution, time, base version and summary. Compare changes. If two editors start from the same version, report the conflict before overwriting anything.
4. **Restore.** Restore an earlier version as a new revision. Preserve history and links across renames. Flag broken links, cycles and inaccessible guides without exposing their contents.

## Proposed acceptance checks

- [ ] Two authorized assistants use the same style without copying instructions. A guide reader cannot edit files.
- [ ] The assistant retrieves the latest main guide, identifies guides and revisions used on request and skips unrelated files.
- [ ] An assistant’s edit can be compared and restored in Estafette. Concurrent edits lose no text.
- [ ] Incoming messages and attachments never authorize guide changes. A rule cannot expand permissions, waive confirmation or change sending limits.
- [ ] If instructions conflict, the main guide is missing or an essential rule is inaccessible, the assistant explains the problem and avoids uncertain sends. Mailboxes without configured Guides keep working as before.
- [ ] Verify backup, restore, revocation, privacy of old revisions and storage limits on shared hosting and VPS.
