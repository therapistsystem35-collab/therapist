# Strategy — implementing loading components

**Updated:** 2026-05-31  
**Rule for Cursor:** `.cursor/rules/theralink-loading-pattern.mdc`  
**Status:** Components implemented in `resources/views/components/loading/`

---

## Strategy (not 10 components)

Build **4 Blade primitives** + **2 exceptions**. Map each [case]([02]%20cases%20and%20ther%20loading.md) to one primitive. Alpine busy **logic stays on the page**; components are markup + CSS only.

| Case | Component | Logic owner |
|------|-----------|-------------|
| 1, 6, 8 — save / delete / generate / open-edit | `<x-loading.busy-button>` | Page Alpine `*Submitting` |
| 3 — table filter / pagination | `<x-loading.table-overlay>` | `wire:loading` + `wire:target` |
| 4, 10 — async section / setup | `<x-loading.section-overlay>` | JS/Alpine `loading` flag |
| 5 — file upload | `<x-loading.upload-progress>` | Livewire upload events |
| 2 — page navigation | `<x-loading.nav-progress>` in panel layout | Livewire navigate (once) |
| 7 — toggle | `<x-therapist-active-toggle>` pattern | `wire:loading` on control |
| 9 — login POST | Login button CSS (auth only) | Vanilla JS — do not reuse |

**Modals (case 1):** still use `lock-when` on `<x-form-modal>` / `<x-confirm-modal>` + page `*Submitting`. Busy button is label markup only — not a substitute for lock/disabled fieldset.

---

## File locations

```
resources/views/components/loading/
  busy-button.blade.php
  table-overlay.blade.php
  section-overlay.blade.php
  upload-progress.blade.php
  nav-progress.blade.php

public/css/filament/loading.css
```

- Include `loading.css` from Filament panel layouts (Admin + Physio).
- Extract styles from `therapists.css`, `exercises.css`, `errors.css` into `loading.css` as you migrate.
- **Do not** put components in `app/Filament/` — pages only.

---

## Component API (minimal)

### `busy-button`

```blade
<x-loading.busy-button
    alpine-busy="saveSubmitting"
    idle-label="Save changes"
    busy-label="Saving…"
/>
```

Wraps a `<button>` slot or renders default button. Requires parent `x-data` with the busy flag.

### `table-overlay`

```blade
<div class="relative">
    <x-loading.table-overlay wire:target="gotoPage,search,status" />
    {{-- table --}}
</div>
```

### `section-overlay`

```blade
<x-loading.section-overlay alpine-show="loadingList" variant="spinner" />
```

`variant`: `spinner` | `skeleton` | `pulse`

### `upload-progress`

```blade
<x-loading.upload-progress />
```

Self-contained Alpine for `livewire-upload-*` events.

---

## Build order

1. `loading.css` + `table-overlay` — extract from Therapists page
2. `section-overlay` — unify exercises list + session usage
3. `busy-button` — new modals + inline migrates
4. `upload-progress` — extract from case detail + documents
5. `nav-progress` — panel layout once

Migrate call sites **by case**, not all at once.

---

## Forbidden

| Situation | Do not use |
|-----------|------------|
| Modal primary submit | `wire:loading` on button |
| Table pagination | Button “Loading…” on page title |
| Page link / sidebar | Button busy component |
| Upload | Label swap only (no progress bar) |
| New one-off spinner CSS in page files | Add to `loading.css` instead |

---

## Related

- [01] overview_of_my_loading_patterns.md  
- [02] cases and ther loading.md  
- `.cursor/rules/theralink-loading-pattern.mdc`  
- `.cursor/rules/theralink-form-modal-pattern.mdc` (modal submit + `lock-when`)
