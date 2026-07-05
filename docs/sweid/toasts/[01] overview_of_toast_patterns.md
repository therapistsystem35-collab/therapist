# Toast patterns overview

**Updated:** 2026-07-06 (post Pattern G migration)  
**Reference (correct pattern):** [physio-panel-toasts.md](../references/physio-panel-toasts.md)  
**Full inventory:** [02] toast_inventory_by_pattern.md

---

## TL;DR (current)

The codebase is **aligned on Pattern B** for all Filament page toasts. Legacy PHP dispatch (C/H) and legacy Blade renderers (D/E/F/G) are **eliminated**.

| Pattern | Mechanism | Current runtime | Aligned? |
|---------|-----------|-----------------|----------|
| **B** — `NotifiesWithFilament` trait | `notifySuccess` / `notifyError` / `notifyWarning` / `notifyValidationFailure` → `Notification::make()` | **10 pages** use shared trait | ✅ Standard |
| **A** — Direct `Notification::make()` | Inline on pages/traits not yet on shared trait | ~25 PHP files | ✅ Correct |
| **C** — `dispatch('notify')` | Livewire browser event | **0** in `app/Filament/` | ✅ Eliminated |
| **D** — `notify-toast` partial | `@include` + Alpine stack | **0** | ✅ Eliminated |
| **E** — `patientInfoToast` Alpine | Per-page fixed toast div | **0** | ✅ Eliminated |
| **F** — `pcd-toast` / `appt-toast` | Page-specific Alpine + CSS | **0** Blade/CSS references | ✅ Eliminated |
| **G** — Exercises JS `showToast()` | Client-side Alpine + `sessionStorage` | **0** | ✅ Eliminated |
| **H** — `dispatchPageToast()` | `$this->js()` + `CustomEvent('notify')` | **0** | ✅ Eliminated |
| **I** — Edit-mode coupling | `@notify.window` message match | **0** — replaced by `*-edit-close` events on profile | ✅ Fixed |

**Remaining cleanup:** None for toast patterns.

---

## Migration snapshot (current)

| Panel | Screens with toasts | Fully aligned | Legacy / hybrid | Dead markup |
|-------|--------------------:|--------------:|----------------:|------------:|
| **Admin** | 11 | **11** | 0 | 0 |
| **Physio** | 17 | **17** | 0 | 0 |
| **Patient** | 2 | **2** | 0 | 0 |
| **Total** | **30** | **30 (100%)** | **0** | **0** |

---

## Correct pattern (reference)

Standard: add [`NotifiesWithFilament`](../../../app/Filament/Concerns/NotifiesWithFilament.php) to the page, call helpers from actions.

```php
$this->notifySuccess('Chronic condition added.');
$this->notifyError('Record not found.');
$this->notifyWarning('Activation link already sent recently.');
```

Helpers wrap Filament `Notification::make()`. The panel renders toasts automatically (top-right stack). **No Blade toast markup.**

| Method | Use |
|--------|-----|
| `notifySuccess(string $message)` | Save / update / delete OK |
| `notifyError(string $message)` | Failure, not found, caught exceptions |
| `notifyWarning(string $message)` | Non-blocking warnings (e.g. rate limit) |
| `notifyValidationFailure(ValidationException $e)` | Form invalid (+ rethrow) |

**Pages using shared trait (2026-07-06):** Storage, Therapist details, Appointments, Patient profile, Case detail, Session detail, Patient templates, Assessments, Exercises, Exercise details.

**Pages with private helpers (pre-trait):** Medical history, Surgical history, Rehabilitation, Files, Settings, Plan details, etc. — optional refactor to shared trait.

See [physio-panel-toasts.md](../references/physio-panel-toasts.md).

---

## Architecture (current)

```mermaid
flowchart LR
  subgraph correct [Correct — all pages]
    Trait["NotifiesWithFilament"]
    Trait --> Filament["Notification::make()"]
    Filament --> Panel["Filament panel render"]
  end
```

---

## When to toast

| Action outcome | Toast | Inline `@error` |
|----------------|-------|-----------------|
| Save / update / delete OK | `notifySuccess('…')` | — |
| Validation failed | `notifyValidationFailure()` + rethrow | Yes — keep both |
| Record not found | `notifyError('…')` | — |
| Known domain exception | `notifyError($e->getMessage())` | — |
| Uncaught unexpected exception | — (global handler / `system_errors`) | — |

---

## Pre-migration baseline (2026-07-06 scan)

Before Pattern C migration, the codebase had **54** `dispatch('notify')` calls across **9** PHP files, **3** `notify-toast` includes, **4** `patientInfoToast` pages, and **2** page-specific Alpine toasts. **67%** of screens were fully aligned. See [02] for full historical tables.

---

## Related docs

- **Reference:** [physio-panel-toasts.md](../references/physio-panel-toasts.md)
- **Full inventory:** [02] toast_inventory_by_pattern.md
