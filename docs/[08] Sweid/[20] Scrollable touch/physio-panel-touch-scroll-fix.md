# Physio Panel — Touch Scroll Fix Report

**Date:** 2026-09-02  
**Scope:** Therapist Filament panel (`/physio-dashboard`) — finger/touch scrolling on Windows touchscreen laptops  
**Status:** Fixed (Phase 1 + Phase 2)

---

## Executive summary

On some **Windows laptops with a touchscreen**, finger scrolling inside the Physio panel did not work (could not scroll down with touch on the display). The same pages worked correctly on:

- Phones and tablets
- Laptops using **touchpad** or **mouse wheel**
- Most non-touch desktop setups

The issue was **Physio-specific**. The Admin panel was unaffected because it uses a different scroll architecture.

Two coordinated fixes were applied:

1. **Phase 1 (CSS)** — Enable touch pan on the nested scroll container and remove `background-attachment: fixed` on coarse-pointer devices.
2. **Phase 2 (JS / Blade)** — Migrate modal scroll locking from `document.body.style.overflow` to `theralinkBodyScrollLock`, which targets the real Physio scroll element and preserves scroll position.

---

## Symptoms

| Input method | Behavior |
|---|---|
| Finger on laptop touchscreen | Scroll down often **failed** |
| Touchpad two-finger scroll | Worked |
| Mouse wheel | Worked |
| Phone / tablet touch | Worked |
| Affected area | Primarily **Physio panel** pages |

Reported as intermittent across devices: only certain touchscreen laptops exhibited the problem, which is consistent with how Windows + Chrome/Edge route touch-pan gestures to nested scroll containers.

---

## Root cause

### 1. Nested scroll container (primary)

The Physio panel uses a custom **LaralCN shell** where the page does **not** scroll on `html` / `body`. Instead, scrolling happens inside:

```
.physio-laralcn-shell__inset     ← fixed height: calc(100svh - frame gap)
  .physio-laralcn-shell__header  ← sticky
  .physio-laralcn-shell__body     ← overflow-y: auto  ← actual scroll target
```

Relevant CSS: `public/css/filament/Physio/laralcn-sidebar.css`

The Admin panel’s `.admin-laralcn-shell__body` does **not** set `overflow-y: auto`, so Admin scrolls at the document level and avoids this class of touch bug.

### 2. Fixed backgrounds on shell ancestors

The Physio shell gradient uses `background-attachment: fixed` on several ancestors (shell, provider, sidebar panels, layout). On Windows touchscreen hardware, fixed backgrounds are a known cause of **broken or erratic touch scrolling** inside nested overflow containers.

### 3. Incorrect modal scroll lock (secondary)

Many Physio pages locked scroll with:

```js
document.body.style.overflow = 'hidden'
```

But the **visible scroll** in Physio lives in `.physio-laralcn-shell__body`, not `body`. Locking `body` overflow:

- Did not reliably control the nested scroller
- Could leave scroll in a bad state after closing a modal
- Did not preserve scroll position (risk of jumping to top)

`public/js/filament/filament/modal-draft.js` already exposed `window.theralinkBodyScrollLock` for this, but only **case detail** and **session panel** used it before this fix.

---

## Architecture diagram

```mermaid
flowchart TB
    subgraph physio [Physio shell - nested scroll]
        inset["physio-laralcn-shell__inset\nfixed height 100svh"]
        header["physio-laralcn-shell__header\nsticky"]
        body["physio-laralcn-shell__body\noverflow-y: auto"]
        inset --> header
        inset --> body
    end
    subgraph admin [Admin shell - window scroll]
        adminBody["admin-laralcn-shell__body\nno overflow-y"]
    end
```

---

## Fix — Phase 1 (CSS)

**File:** `public/css/filament/Physio/laralcn-sidebar.css`

### Change A — Explicit vertical touch pan

Added to `.physio-laralcn-shell__body`:

```css
touch-action: pan-y;
```

Tells the browser this element accepts vertical finger pans. Child widgets that need custom touch (pain map, SurveyJS sliders) keep their own `touch-action: none` in:

- `public/css/filament/Physio/Patient/painMap.css`
- `public/css/filament/Physio/Pages/surveyjs-physio.css`

Child rules override the parent, so drag interactions remain intact.

### Change B — Fixed backgrounds only on touch hardware

```css
@media (pointer: coarse) {
    .physio-laralcn-shell,
    .physio-laralcn-shell__provider,
    .fi-body:has([data-physio-laralcn-shell]) .fi-layout,
    .physio-laralcn-shell .laralcn-sidebar-panel__inner,
    .physio-laralcn-shell .laralcn-sidebar-mobile__panel {
        background-attachment: scroll;
    }
}
```

`(pointer: coarse)` limits the change to touch-capable devices. Desktop mouse/touchpad users keep the fixed gradient frame.

**Cache busting:** `resources/views/filament/physio/styles.blade.php` already appends `?v=filemtime(...)` for this CSS file.

---

## Fix — Phase 2 (scroll lock migration)

Replaced `document.body.style.overflow = 'hidden'` with:

```js
window.theralinkBodyScrollLock?.syncOwner('<owner-id>', <boolean-expression>)
```

`theralinkBodyScrollLock` (in `public/js/filament/filament/modal-draft.js`):

1. Resolves the scroll element: `.physio-laralcn-shell__body` (fallback: admin body, `.fi-main-ctn`, `documentElement`)
2. Pins `scrollTop` when a modal opens
3. Restores position when all modal owners release the lock
4. Uses a refcount / owner map so multiple modals on one page do not fight each other

### Migrated pages (12 blades)

| Blade | Owner ID |
|---|---|
| `resources/views/filament/physio/pages/patients.blade.php` | `patients-list` |
| `resources/views/filament/physio/pages/exercises.blade.php` | `exercises` |
| `resources/views/filament/physio/pages/exercise-details.blade.php` | `exercise-details` |
| `resources/views/filament/physio/pages/appointments.blade.php` | `appointments` |
| `resources/views/filament/physio/pages/settings.blade.php` | `settings` |
| `resources/views/filament/physio/pages/finance/income-statement.blade.php` | `income-statement` |
| `resources/views/filament/physio/pages/subscription.blade.php` | `subscription` |
| `resources/views/filament/physio/livewire/subscription-history-table.blade.php` | `subscription-history` |
| `resources/views/filament/physio/patients/profile.blade.php` | `patient-profile` |
| `resources/views/filament/physio/patients/folders/subjective-info.blade.php` | `subjective-info` |
| `resources/views/filament/physio/patients/folders/appointments-chain.blade.php` | `appointments-chain` |
| `resources/views/filament/physio/templates/template-details.blade.php` | `template-details` |

Already correct before Phase 2:

- `resources/views/filament/physio/patients/cases/detail.blade.php` → `case-detail`
- `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` → `session-panel`

### Added `modal-draft-js` on pages that lacked it

`theralinkBodyScrollLock` ships inside `modal-draft.js`. These pages now include `filament.physio.partials.modal-draft-js`:

- `settings.blade.php`
- `income-statement.blade.php`
- `subscription.blade.php`
- `template-details.blade.php`

Other consumer pages already loaded it directly or via `exercises-js`.

### Test update

`tests/Feature/Filament/Physio/FormDraftPersistencePhase2Test.php`:

- **Dashboard** remains the only page that must **not** load `modal-draft.js`
- **Settings**, **Income statement**, and **Subscription** added to the modal-draft consumer list

---

## What was intentionally NOT changed

| Item | Reason |
|---|---|
| `.physio-laralcn-shell__inset` fixed height | Preserves card-in-frame layout and appointments immersive height calc |
| Removing nested scroll / scrolling `body` instead | Large regression risk across all Physio pages |
| Admin / Patient `laralcn-sidebar.css` | Issue was Physio-specific |
| Pain map / SurveyJS `touch-action: none` | Required for drag interactions |

---

## Tradeoffs

| Tradeoff | Acceptable? |
|---|---|
| On touch laptops, gradient may scroll with content instead of staying fixed | Yes — only under `(pointer: coarse)` |
| Four more pages load `modal-draft.js` (~16KB) | Yes — required for scroll lock helper; still route-scoped, not global |

---

## Manual verification checklist

Run on a **Windows touchscreen laptop** after hard refresh (Ctrl+Shift+R):

1. **Patients** — finger scroll through list; touchpad still works
2. **Case detail** — scroll long session content
3. **Open + close a modal** (e.g. add patient) — scroll position preserved; scrolling works again
4. **Appointments** — calendar area scrolls inside its layout
5. **Pain map modal** — body drag still works
6. **Desktop without touch** — gradient frame and scroll unchanged

### Automated test

```bash
php artisan test tests/Feature/Filament/Physio/FormDraftPersistencePhase2Test.php
```

---

## Files changed (summary)

| File | Phase |
|---|---|
| `public/css/filament/Physio/laralcn-sidebar.css` | 1 |
| 12 Physio Blade views (see table above) | 2 |
| `tests/Feature/Filament/Physio/FormDraftPersistencePhase2Test.php` | 2 |

---

## Future guidance

When adding a new Physio page with modals:

1. Use `window.theralinkBodyScrollLock?.syncOwner('unique-owner-id', modalOpenExpression)` — **not** `document.body.style.overflow`
2. Include `@include('filament.physio.partials.modal-draft-js')` if the page does not already load it
3. Use a **unique owner ID** per page/component so multiple locks can coexist (e.g. subscription page + subscription-history table)
4. Do not set `overflow: hidden` on `.physio-laralcn-shell__body` — it resets `scrollTop` to 0 (documented in `modal-draft.js` and `public/css/filament/modal-overlay.css`)

If finger scrolling still fails on a specific page after this fix, check for page-local `touch-action: none`, full-screen overlays with `pointer-events: auto`, or additional nested `overflow-y: auto` containers that may capture the gesture before it reaches the shell body.
