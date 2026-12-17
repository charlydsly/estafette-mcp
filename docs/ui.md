# Pages: structure and look

[Français](ui.fr.md) · [Documentation](README.md)

Estafette shows three kinds of pages to people: the installation (`/setup`), the settings (`/settings`) and the agent approval (`/authorize`). They share one layout and one set of classes, so the look can be designed in one place.

OAuth consent authorizes a connection. In `/settings`, owners manage agents, alerts, diagnostics and updates. [Approval in `/settings#access`](try-it.md#control-outgoing-mail) allows one delivery attempt for the reviewed message.

## Files

| File | Role |
| --- | --- |
| `resources/ui/estafette.css` | The whole look: neutral greys, one green for actions and ticks, one motion curve (`--es-ease`). Later rules refine earlier ones, so read it top to bottom. |
| `resources/ui/estafette.js` | Steps of the installation and their motion (arrival, card resizing), the access-level slider, the settings menu, folding sections, signature drop and preview, Show password, Copy. Every page works without it. |
| `resources/lang/<code>.php` | The words, one file per language. Copy `en.php` to add a language; a missing sentence falls back to English. |
| `src/Ui/Html.php` | Page layout and building blocks (field, choices, access levels, alert, copy, icons). |
| `src/Ui/Guide.php` | Connecting an agent (address, one tab per agent) and the optional new-mail alerts card, shared by the installed page and the settings. |
| `src/Ui/Lang.php` | Language: `?lang=` in the address, then the cookie, then the browser. |

Both files are inlined in each page (no extra request). The page's security policy only allows its own script (nonce), so no third-party script or font can be loaded: fonts must be shipped and inlined or served from `public/`.

## Classes

- Page: `es-page es-page--setup` plus `es-page--settings|consent` on those pages, `es-header` (name top left, languages top right), `es-brand`, `es-lang`, `es-main`.
- Blocks: `es-step` (one card or step, `data-step`, current one gets `is-current`) with `es-step__head` (`es-hero` pictogram, `es-step__title`, `es-step__intro`) and `es-step__foot`; the wide panel `es-form` holds `es-sidebar` (menu: `es-progress` with `aria-current="step"` and `is-done`, or `es-nav` in the settings) and the current step; `es-solo` for a single centred card (login, reset, consent); `es-recap`; `es-callout`.
- Fields: `es-field`, `es-field__label`, `es-field__hint`, `es-field__error`, `es-input`, `es-password`, `es-levels` (access levels that add up: radio buttons, a slider added by the script, `es-perms` ticked up to the chosen level), `es-choices` / `es-choice` (radio cards), `es-badge`, `es-tabs` (radio tabs).
- Messages: `es-alert es-alert--error|warning|success|info`, `es-step__status` (`is-ok`), `es-checks` / `es-check--ok|ko` (also on the welcome card's `es-tag`s), `es-abilities` / `es-ability--yes|no`.
- Actions: `es-button es-button--primary|secondary|ghost|danger`, `es-copy` (`is-copied` for a moment), `es-drop` (`is-over` while dragging), `es-preview`, `es-details` (folding section, `is-closing` while it folds).
- States set by the script: `html.es-js` (script running) or `html.es-nojs`; `[data-js-only]` and `[data-nojs-only]` parts; `is-welcome` on `.es-setup`; `is-slider`, `is-dragging`, `is-hinting` on `.es-levels`; `is-ready` on the settings panel. All motion stops when the system asks for reduced motion.

Status is never shown by colour alone: every alert, check and ability carries an icon and words for screen readers.

## Documentation visuals

Follow the [banner](images/banner.png) with faint envelopes on a light background, softly shaded white cards, black headings and green markers. Review [data flow](images/flow.svg) and [delivery](images/delivery.svg) at small widths in both languages. [Explore six key screens](interface.md).

## RC2 regression checks

The [UX plan](ux-plan.md) separates shipped fixes from future journeys. Below 761 px the script switches the sidebar to a native picker. Without JavaScript, anchor links and forms stay in document order. Only a section ID may select a panel. Mail content remains inert.

After `composer install`, install Playwright for Python and Chromium on a development machine. From the repository root run `python3 tests/Browser/check.py`. Set `CHROMIUM` to a custom executable if needed. No browser dependency ships with the web application. The suite generates temporary PHP pages, simulates intermediate setup responses and checks clipping inside panels, history, focus and unsaved edits. Repeat manually at 200% zoom and on real devices.

## First use · RC3

- Setup now has four steps and an editable review. Name, signature, language and time zone are optional. Drafts remains the default.
- The guide separates the IMAP check, copying the URL, authorization and first read. The manual draft test depends on permissions. A failed final check requires entering secrets again.

## Settings · RC4

- Settings now opens on **Overview**. **To review** keeps the `/settings#access` link. Requests appear in deadline order with Bcc, inert link destinations and time remaining. After approval, the agent must retry before the original deadline.
- **Agents and access** distinguishes mailbox ceiling, connection limits and effective access. **Sending rules** rejects an empty restricted list.

Use `#overview`, `#access`, `#agents` and `#rules` for these views. Without JavaScript, sections appear in sequence with UTC deadlines. With JavaScript, the countdown uses server time and the deadline appears in local time. Refresh to see decisions made elsewhere. The server validates every decision.

## Self-service · RC5

- Signatures have plain text editing, HTML import and light and dark previews. A separately confirmed test sends the saved signature to the owner’s mailbox.
- Alerts separate watcher health, webhook subscriptions and manual delivery confirmation. Diagnostics offers a read-only IMAP probe and a collapsible technical report.
- Login distinguishes expired sessions from incorrect passwords. Updates distinguish an unavailable source, no compatible archive and a verified version.

## Checking RC6

From the repository root with PHP, Composer dependencies, Python Playwright and Chromium, run `python3 tests/Browser/check.py` to check navigation, keyboard controls and enlarged text. Run `python3 tests/Browser/screenshots.py` to refresh the 12 guide images and both README screenshots. Pass an output directory to write all 24 states there in both languages and at both widths. Data and mailbox verification responses are simulated.

## WebKitGTK checks

On Linux with GTK 3, PyGObject, WebKit2 4.1 and Xvfb, run `xvfb-run -a python3 tests/Browser/webkit.py` from the root after installing Composer dependencies. Check four widths and mobile headings in both languages. Safari and screen reader sessions remain separate.
