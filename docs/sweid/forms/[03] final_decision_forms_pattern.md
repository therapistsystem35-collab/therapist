# Final decision: forms pattern (TheraLink)

**Status:** Accepted  
**Date:** 2026-05-26  
**Applies to:** Admin and Physio Filament panels (custom Pages — modals and full-page forms)

---

## Decision

**Pattern A — TheraLink standard** is the **only** pattern for **new** create/edit modals and the **target** when refactoring existing screens.

All new form UI in Admin/Physio must follow the same stack:

| Layer | Role |
|-------|------|
| **Alpine** | Open/close only (`createModalOpen` / `editModalOpen`) |
| **Livewire** | `$formData` / `$createData` / `$editData`, `rules()`, `messages()`, `updated()` + `validateOnly`, submit method |
| **Blade** | `<x-form-modal>` + `tm-*` classes + `form-modal.css` |
| **JS (optional)** | `TheraLinkFormValidator` + entity-specific rules before `$wire.save` |
| **Domain** | DTO → Action |

**Reference implementation:** `Therapists` page + `AddTherapist.blade.php` + `public/css/filament/form-modal.css`.

**Enforcement:** `.cursor/rules/theralink-form-modal-pattern.mdc` (always applied).

---

## What does not change (backend)

Regardless of UI pattern, persistence stays:

```
User input → Filament Page (thin) → validate → DTO → Action → Service/Repository → DB
```

- Business logic lives in **Actions**, not Blade, JS, or Filament callbacks (except mapping/validation).
- PHP validation is **authoritative**; HTML5, Livewire `validateOnly`, and optional JS only improve UX.
- Pages do not run domain rules or raw queries inline.

This aligns with `.cursor/rules/theralink-ddd-laravel-architecture.mdc`.

---

## Why this decision

1. **Consistency** — The codebase had 4–5 modal/form styles (see [01]). New work must not add another variant.
2. **UX** — Alpine open/close avoids server round-trips; modals feel instant.
3. **Maintainability** — One shell (`<x-form-modal>`), one CSS file (`tm-*`), one Livewire binding style (`wire:model.blur`).
4. **DDD** — Pattern A keeps the Page thin while matching the existing therapist create flow that already worked well.

Background analysis and comparison of all patterns: **[02] overview_and_difference_ways_of_forms_used_to_decide.md**.

---

## Rules for new work

| Do | Don't |
|----|--------|
| Use Pattern A for new create/edit modals | Add Pattern B (`$showModal` + `@if`, `wire:click` to open) |
| Use `tm-*` + `form-modal.css` | Add new plan-modal / vanilla `openModal()` / `data-*-open` (Pattern C) on greenfield |
| Prefer Pattern A for **both** create and edit on the same entity | Split create (C) + edit (G) on one screen without a migration plan |
| Validate before Action; close modal + toast when request ends | Call Actions before `$this->validate()` |
| Use optional JS only for `TheraLinkFormValidator` gate | Use JS for open/close |
| Migrate legacy screens to A when touching them | Leave `novalidate` on new forms |

**Full-page forms** (settings, profile, long flows) remain **Pattern F** — Livewire on the page, not `<x-form-modal>`. Same backend pipeline applies.

**Filament Resources** (table CRUD) may use stock Filament actions; custom card/grid Pages use Pattern A for modals.

---

## Legacy patterns (existing code only)

These remain in the repo until migrated. **Do not extend them** without explicit approval and a migration plan.

| ID | Name | Notes |
|----|------|--------|
| **B** | Livewire-owned modal | `$showModal` + `@if` — migrate away |
| **C** | Plan-modal + vanilla JS + defer | e.g. Subscription plans, Templates create — migrate to A when touched |
| **D** | Alpine field state | Heavy client UX (e.g. exercise builder) — exception for non-standard UIs |
| **G** | Filament `mountAction` + schema | e.g. Templates edit — allowed legacy hybrid; prefer A for new edit modals |

Inventory of what exists today: **[01] overview_of_current_forms_types.md**.

---

## Validation strategy (Pattern A)

| Layer | Required? | Purpose |
|-------|-----------|---------|
| HTML5 | Yes (no `novalidate`) | Instant browser blocking; mirror backend constraints |
| Livewire `validateOnly` in `updated()` | Yes | Per-field errors under inputs |
| `TheraLinkFormValidator` (JS) | Optional | Extra client gate before `$wire.save` |
| PHP `rules()` + validate on submit | Yes | Authoritative; blocks Action on failure |

---

## File conventions (Pattern A)

```
app/Filament/{Admin|Physio}/Pages/.../SomePage.php
resources/views/filament/{panel}/.../some-page.blade.php
resources/views/filament/{panel}/.../partials/{entity}-form-modal.blade.php
resources/views/components/form-modal.blade.php          # shared — do not fork
public/css/filament/form-modal.css                       # shared — do not fork
public/js/filament/{Entity}/{entity}-form.js             # optional — validator only
```

---

## Migration priority (when editing existing screens)

1. New features → **Pattern A** immediately.
2. Screens still on B or C → move to A when the screen is next changed.
3. Avoid three modal systems on one page (e.g. unify Templates create + edit onto A over time).
4. Visual: converge on `tm-*`; stop new `plan-modal__` or one-off modal CSS.

---

## Related documents

| Doc | Purpose |
|-----|---------|
| [01] overview_of_current_forms_types.md | What exists today |
| [02] overview_and_difference_ways_of_forms_used_to_decide.md | Full pattern comparison and decision guide |
| `.cursor/rules/theralink-form-modal-pattern.mdc` | Agent/dev checklist for Pattern A |
| `.cursor/rules/theralink-ddd-laravel-architecture.mdc` | Actions, DTOs, layers |
| `docs/sweid/real_flow_example.md` | Therapist create walkthrough (Pattern A) |

---

## One-line summary

**UI:** one standard — Alpine open/close + Livewire form state + `<x-form-modal>` (`tm-*`). **Backend:** always Page → validate → DTO → Action. **Legacy:** B/C/G stay until migrated; no new instances without approval.
