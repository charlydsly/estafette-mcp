# Pages: structure and look

Estafette shows three kinds of pages to people: the installation (`/setup`), the settings (`/settings`) and the agent approval (`/authorize`). They share one layout and one set of classes, so the look can be designed in one place.

## Files

| File | Role |
| --- | --- |
| `resources/ui/estafette.css` | The whole look. Today a neutral placeholder; colours and sizes are CSS variables at the top. |
| `resources/ui/estafette.js` | Steps of the installation, signature drop and preview, Show password, Copy. Every page works without it. |
| `resources/lang/<code>.php` | The words, one file per language. Copy `en.php` to add a language; a missing sentence falls back to English. |
| `src/Ui/Html.php` | Page layout and building blocks (field, choices, alert, copy, icons). |
| `src/Ui/Lang.php` | Language: `?lang=` in the address, then the cookie, then the browser. |

Both files are inlined in each page (no extra request). The page's security policy only allows its own script (nonce), so no third-party script or font can be loaded: fonts must be shipped and inlined or served from `public/`.

## Classes

- Page: `es-page es-page--setup|settings|consent`, `es-header`, `es-brand`, `es-lang`, `es-main`, `es-intro`, `es-title`, `es-lead`.
- Blocks: `es-step` (one installation step, `data-step`, current one gets `is-current`), `es-section`, `es-card`, `es-progress` (`aria-current="step"`, `is-done`), `es-recap`.
- Fields: `es-field`, `es-field__label`, `es-field__hint`, `es-field__error`, `es-input`, `es-password`, `es-choices` / `es-choice` (radio cards, `es-choice--recommended|warning`), `es-badge`.
- Messages: `es-alert es-alert--error|warning|success|info`, `es-step__status` (`is-ok`), `es-checks` / `es-check--ok|ko`, `es-abilities` / `es-ability--yes|no`.
- Actions: `es-button es-button--primary|secondary|ghost|danger`, `es-copy`, `es-drop` (`is-over` while dragging), `es-preview`.
- States set by the script: `html.es-js` (script running) or `html.es-nojs`; `[data-js-only]` and `[data-nojs-only]` parts.

Status is never shown by colour alone: every alert, check and ability carries an icon and words for screen readers.
