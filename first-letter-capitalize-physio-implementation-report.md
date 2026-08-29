# Auto-Capitalize First Letter — Therapist (Physio) Panel

Date: 2026-08-30
Rework: 2026-08-30 — trigger changed from live (`input`) to **on-blur**
(`focusout`) to match the existing `name-capitalize.js` convention.

## Summary

One centralized, delegated `focusout` listener capitalizes the first letter of
every text field in the **physio panel only**, when focus leaves the field —
same trigger timing as the ~30 name fields already using `x-name-capitalize`.
First-letter-only (not full title-case). No per-field edits, no backend
normalization, no change to stored data.

## Rework — live → on-blur

- Listener changed from `document.addEventListener('input', fn, true)` to
  `document.addEventListener('focusout', fn)`. `focusout` is used rather than
  `blur` because `blur` does not bubble and cannot be delegated from `document`;
  `focusout` is its bubbling equivalent and fires at the same moment.
  `name-capitalize.js` binds `blur` (capture) directly on each element — same
  timing; `focusout` is the correct form for a single delegated listener.
- Cursor/selection-preservation logic **removed** — the field has already lost
  focus when the transform runs, so there is no caret to keep in place.
- Now dispatches **both** `input` and `change` after the value change (was
  `input` only), matching `name-capitalize.js:22-23`, so `wire:model`,
  `wire:model.blur`, and `wire:model.live` all pick up the corrected value.
- Delegation architecture, physio-only scope, `fi-panel-physio` body-class
  guard, and the email/password + non-text skip list are all **unchanged**.

## Step 1 — Recon findings

### Mechanism / convention to follow

- **No existing panel-wide "first letter" behavior.** The closest thing is
  `public/js/shared/name-capitalize.js` (commit `97bbe6fc`), but it is a
  different mechanism: full **title-case** on **blur**, wired **per field** via
  the Alpine `x-name-capitalize` directive / `x-data="nameCapitalize"` (added to
  ~30 blades), and it is loaded into **all three panels** through
  `filament.shared.flag-searchable-select-scripts`. It is not a fit for
  "all fields, centralized, first-letter-only, every keystroke".
- **Established SPA-safe convention for shared behavior JS:** a standalone file
  under `public/js/...` loaded from a panel render hook as
  `<script ... data-navigate-once>`, self-guarded by a `window.__theralink*`
  sentinel. Exactly how `name-capitalize.js`, `flag-searchable-select.js`, and
  `modal-draft.js` are wired. `@script`/`@endscript` is the other SPA-safe
  pattern but it is **Livewire-component-scoped** (used inside a page component's
  blade, e.g. `analysis.blade.php` chart init) — wrong tool for a panel-wide
  delegated listener. This implementation follows the `data-navigate-once`
  external-script convention.
- **Physio-only injection point:** `PhysioPanelProvider::panel()` renders
  `filament.physio.panel-scripts` at `PanelsRenderHook::SCRIPTS_AFTER` (physio
  only). The shared `flag-searchable-select-scripts` blade is **not** usable
  because Admin (`AdminPanelProvider.php:111`) and Patient
  (`PatientPanelProvider.php:148`) render it too — adding the behavior there
  would leak into both other panels.

### Stable container for delegation

- The physio body wrapper `[data-physio-laralcn-shell]` /
  `.physio-laralcn-shell` (rendered in `LAYOUT_START`) is **re-created** on every
  Filament SPA (`wire:navigate`) navigation, so it is not a safe binding target.
- `document` **is** stable across `wire:navigate`. The listener is attached to
  `document` in capture phase, once, guarded by `data-navigate-once` + a window
  sentinel so it is never double-bound.

### Native inputs vs Filament form-builder

- **The physio panel has zero Filament form-builder usage.** No
  `Filament\Forms\Components\*`, no `TextInput::make`, no `InteractsWithForms` /
  `HasForms` anywhere under `app/Filament/Physio/` or its Livewire components.
- Every physio form is hand-rolled native `<input>` / `<textarea>` / `<select>`
  with `wire:model` (Settings, Add-Patient modal, portal identity fields,
  Edit-Referral modals, session panels, etc.). The centralized approach only
  needs to handle native `<input>` / `<textarea>` — there is no
  form-builder wrapper DOM to special-case.

### Every `type="email"` and `type="password"` field in the physio panel

**Email (3):**

| File | Line | Field | Persists to |
|---|---|---|---|
| `resources/views/filament/physio/pages/settings.blade.php` | 238 | Therapist's own account email (`formProfile.email`) | `users.email` |
| `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` | 155 | New patient email (`addForm_email`) | `users.email` |
| `resources/views/filament/physio/patients/_portal-identity-fields.blade.php` | 164 | Patient portal email edited by therapist (`profileForm_email`) | `users.email` |

**Password (3, all in Settings → change-password modal):**

| File | Line | Field |
|---|---|---|
| `resources/views/filament/physio/pages/settings.blade.php` | 471 | Current password (`formSecurity.current_password`) |
| `resources/views/filament/physio/pages/settings.blade.php` | 504 | New password (`formSecurity.new_password`) |
| `resources/views/filament/physio/pages/settings.blade.php` | 540 | Confirm password (`formSecurity.confirm_password`) |

All three password inputs use `x-bind:type="showX ? 'text' : 'password'"` — they
render as `type="text"` while "show password" is toggled on, so a `type`-only
skip check is not enough on its own.

## Step 2 — Email / password decision (STOP-GATE ITEM)

**Recon surfaced a real, confirmed login-matching risk, so email and password
fields are EXCLUDED from the behavior.**

- `App\Domains\Users\Support\UserCredentialGuard::findAuthenticatableByEmail()`
  (lines 67–76) does:
  ```php
  $normalized = trim($email);                 // trim only — NOT lowercased
  return User::query()->where('email', $normalized)->first();
  ```
  This is an **exact-match** lookup against `users.email`. Contrast with
  `emailIsReserved()` immediately above it, which deliberately uses
  `whereRaw('LOWER(email) = ?')`. The login/idempotency layer lowercases the
  *typed* input (`LoginIdempotency`, `PasswordRecoveryService`, etc.), so if the
  stored value gets capitalized to `Husseinjounier@gmail.com`, a normal
  lowercased login attempt looks up `where('email', 'husseinjounier@gmail.com')`
  and, on any case-sensitive collation (SQLite in tests; Postgres; MySQL with a
  `_bin`/`_cs` collation), **fails to find the account**.
- All three physio email fields write straight to `users.email`, so this is not
  hypothetical for the therapist's own Settings email, and it also silently
  mangles patient emails.
- **Password fields:** capitalizing the first character changes the actual secret
  string being submitted/stored — categorically different from cosmetic name
  casing — so they are excluded too.

Exclusion is enforced three ways in the listener: `type` in the skip set;
`autocomplete` (`email` / `current-password` / `new-password`); and
`name`/`id`/`class` containing `email` or `password` (covers the toggled
`type="text"` password state and any stray field). Also skipped:
`select` (not targeted), `checkbox`, `radio`, `file`, `number`, `tel`, `url`,
`date`/`datetime-local`/`month`/`week`/`time`, `range`, `color`, and non-data
button types. `type="text"`, `type="search"`, no-type inputs, and `<textarea>`
all get the behavior.

> **Your explicit sign-off is required on excluding the email fields** (per the
> stop gate). If you want email included despite the exact-match auth lookup, say
> so and I will drop `email` from the skip logic — but I recommend against it.

## Step 3 — Scope boundary

- The script is emitted **only** by
  `PhysioPanelProvider` → `filament.physio.first-letter-capitalize-scripts`.
  `grep` confirms neither `AdminPanelProvider`, `PatientPanelProvider`, nor
  `PublicPanelProvider` references `first-letter-capitalize` or any
  `filament.physio.*` view.
- Runtime guard: the handler early-returns unless
  `document.body.classList.contains('fi-panel-physio')` — Filament stamps
  `fi-panel-{id}` on `<body>` (`vendor/filament/filament/.../layout/base.blade.php:133`),
  present on every physio page including teleported modal nodes, absent
  everywhere else.
- Cross-panel navigation (physio → admin/patient) is a full page load, so the
  `document` listener does not carry over regardless.

## Files changed

| File | Change |
|---|---|
| `public/js/filament/physio/first-letter-capitalize.js` | **new** — the delegated listener |
| `resources/views/filament/physio/first-letter-capitalize-scripts.blade.php` | **new** — `data-navigate-once` loader (mirrors `ui-prefs-script.blade.php`) |
| `app/Providers/Filament/PhysioPanelProvider.php` | +1 line — register the render hook at `SCRIPTS_AFTER` |

No CSS, no tokens, no backend/migration changes.

## Verification — automated, run against the live local stack

`node --check` passes on the JS. Blade is a 3-line copy of the existing
`ui-prefs-script.blade.php` pattern.

Runtime verification **was executed** — the local Docker stack
(`myproject-nginx-1` on `:8080`, PHP 8.4 inside the container) is up, so a
Playwright script drove a real headless Chromium against it as the seeded
therapist (user 22 / `ali@example.com`). No in-repo browser tooling exists
(no Dusk / Panther / Cypress / Playwright in `composer.json` / `package.json` /
`tests/Browser/`), so the script lives in the out-of-repo verification harness:
`/home/user/playwright-verify/first-letter-capitalize-verify.mjs`.

Result: **8/8 passed.**

| # | Check | Result |
|---|---|---|
| 0 | Script loads and listener arms on a physio page (`window.__theralinkFirstLetterCapitalizeReady === true`) | PASS |
| 2 | Does **not** capitalize while typing / still focused (`"hello world"` stays lowercase mid-type) | PASS |
| 1 | Capitalizes first letter on blur, **first-letter only** — driven in the Create-Exercise `<textarea>` (no `x-name-capitalize`), `"hello world" → "Hello world"` (not `"Hello World"`), proving it is this listener, not `name-capitalize.js` | PASS |
| 1b | A name field that has `x-name-capitalize` still capitalizes after an edit (`"yoga" → "Yoga"`) | PASS |
| 3 | Survives SPA nav: `Livewire.navigate` exercises → patients → exercises, then blur still capitalizes (`"mobility drills" → "Mobility drills"`); `window.__spaMarker` and the sentinel both survived, confirming no full reload | PASS |
| 4 | Settings profile email — typed `tester@example.com`, blurred → unchanged (restored, never submitted) | PASS |
| 5 | Settings → Security, all three password fields, including current-password toggled to `type="text"` via show-password — `secretpass` / `plainsecret` / `newsecret` / `confirmsecret` all unchanged | PASS |
| 6 | Raw-set `users.id=22 first_name='zoe'` (events bypassed), loaded Settings → field read `zoe` on load and after a 2s idle wait; restored to `Ali` | PASS |

Re-run: `cd /home/user/playwright-verify && sh mint-session.sh && . ./env-libnss.sh && node first-letter-capitalize-verify.mjs`

### Not covered by the automated run (needs a human, low risk)

- **Admin panel + patient portal untouched.** Covered structurally: the script
  is only registered in `PhysioPanelProvider`, `grep` confirms no other panel
  references it, and the runtime `fi-panel-physio` body-class guard. Not
  click-tested in-browser.
