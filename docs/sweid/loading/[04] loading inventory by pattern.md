# Loading inventory by case

**Updated:** 2026-05-31 (repo scan)  
**Target components:** `docs/sweid/loading/[03] strategy of implementing the loading components.md`

> Components (`<x-loading.*>`) are **not built yet**. “Correct” = right **case + mechanism**. “Should use” = target component once implemented.

---

## Cases → components (summary)

| Case | Situation | Target component |
|------|-----------|------------------|
| **1** | Save / delete / create / confirm | `<x-loading.busy-button>` + Alpine `*Submitting` + modal `lock-when` |
| **2** | Page / route navigation | `<x-loading.nav-progress>` (panel layout) |
| **3** | Table filter / search / pagination | `<x-loading.table-overlay>` |
| **4** | Section async fetch (API/JS) | `<x-loading.section-overlay>` (`spinner` \| `skeleton`) |
| **5** | File upload | `<x-loading.upload-progress>` |
| **6** | Export / PDF generation | `<x-loading.busy-button>` (`Generating…`) |
| **7** | Toggle / small mutation | Control inline loader (`therapist-active-toggle` pattern) |
| **8** | Open modal after fetch | `<x-loading.busy-button>` (`Loading…` on trigger) |
| **9** | Full POST form (login) | Auth login spinner (isolated) |
| **10** | Setup / wizard panel | `<x-loading.section-overlay variant="pulse">` |

---

## ✅ Using correct loading

Mechanism matches the case. May still be inline markup (not yet extracted to `<x-loading.*>`).

### Case 1 — Button action (Alpine busy + lock)

| Panel | Screen / surface |
|-------|------------------|
| Admin | Therapists — create / edit / delete confirm modals |
| Admin | Exercises — create / edit / delete confirm modals |
| Admin | Exercise details — edit / delete confirm modals |
| Admin | Subscription plans — create / edit / delete confirm modals |
| Admin | Templates — create / edit modals |
| Admin | Patients — add-patient modal (search / create / reset primary flow) |
| Admin | Patient detail — disable / enable account |
| Admin | System settings — save confirm modal |
| Admin | Errors — single + bulk delete confirm (`deleting` + spinner) |
| Admin | Logs — single + bulk delete confirm (`deleting` + spinner) |
| Physio | Exercises — create / edit / delete confirm modals |
| Physio | Exercise details — edit modal |
| Physio | Patients — add-patient modal (primary flow) |
| Physio | Patient profile — deactivate / reactivate / delete confirm modals |
| Physio | Patient → Cases — create case modal |
| Physio | Settings — save confirm modal |

### Case 3 — Table refresh

| Panel | Screen |
|-------|--------|
| Admin | Therapists list — top bar + dim (`table-loading`) |

### Case 4 — Section async fetch

| Panel | Screen | Note |
|-------|--------|------|
| Admin | Exercise details → session usage table | Spinner overlay — correct case, inline CSS |

### Case 5 — File upload

| Panel | Screen |
|-------|--------|
| Physio | Patient → Case detail — document upload panel |
| Physio | Patient → Files → Documents — upload panel |

### Case 6 — Export / PDF

| Panel | Screen |
|-------|--------|
| Physio | Patient profile / case — export record modal (`exportSubmitting` + Generating PDF…) |

### Case 7 — Toggle

| Panel | Screen |
|-------|--------|
| Admin | Therapists list — active/inactive toggle (`therapist-active-toggle`) |

### Case 8 — Open modal after fetch

| Panel | Screen |
|-------|--------|
| Admin | Exercises list — row Edit → `Loading…` (`editingCardId`) |

### Case 9 — Login POST

| Screen |
|--------|
| Auth login — `.is-loading` + button spinner |

### Case 10 — Setup panel

| Screen |
|--------|
| Settings → two-factor setup — pulse overlay |
| Settings → recovery codes regenerate — pulse on control |

---

## ❌ Wrong, partial, or missing — now vs should

### Case 1 — Button action

| Panel | Screen / action | Using now | Should use |
|-------|-----------------|-----------|------------|
| Physio | Case detail — save, close/reopen, session, delete case/doc | `wire:loading` + label swap | Alpine `*Submitting` + `<x-loading.busy-button>` |
| Physio | Session detail — save, exercise CRUD, delete session | `wire:loading` | Alpine + `<x-loading.busy-button>` |
| Physio | Appointments — save appointment, status actions | `wire:loading` (disable + some labels) | Alpine + `<x-loading.busy-button>` |
| Physio | Patient profile — info, referral, meds, notes saves | `wire:loading.attr` only — **no label change** | Alpine + `<x-loading.busy-button>` |
| Physio | Patient profile — booking panel save | `wire:loading` + `Saving...` | Alpine + `<x-loading.busy-button>` |
| Physio | Documents — save document edit | `wire:loading` | Alpine + `<x-loading.busy-button>` |
| Admin | Patient detail — save identity | `wire:loading.attr` only | Alpine + `<x-loading.busy-button>` |
| Admin / Physio | Add-patient — “Add existing”, `forceCreateState` | `wire:loading` on secondary buttons | Alpine flags + `<x-loading.busy-button>` |
| Physio | Exercise form modal (legacy Pattern B) | Alpine `saving` — OK mechanism | Migrate to Pattern A modal + `<x-loading.busy-button>` |
| Physio | Medical / surgical / rehab history inline saves | **None** | Alpine + `<x-loading.busy-button>` |
| Physio | Patient templates — template actions | **None** / minimal | Alpine + `<x-loading.busy-button>` |

### Case 2 — Page navigation

| Panel | Screen | Using now | Should use |
|-------|--------|-----------|------------|
| Admin + Physio | All panel pages (sidebar, links, `wire:navigate`) | **None** — blank wait | `<x-loading.nav-progress>` in panel layout |

### Case 3 — Table refresh

| Panel | Screen | Using now | Should use |
|-------|--------|-----------|------------|
| Admin | Patients list | **None** | `<x-loading.table-overlay>` |
| Admin | Errors list | **None** | `<x-loading.table-overlay>` |
| Admin | Logs list | **None** | `<x-loading.table-overlay>` |
| Admin | Exercises list | **None** | `<x-loading.table-overlay>` |
| Admin | Subscription plans / templates grids | Row disable only while edit opens | `<x-loading.table-overlay>` on filter/pagination if added |
| Physio | Patients list — pills + pagination | `wire:loading.attr` disable only | `<x-loading.table-overlay>` |

### Case 4 — Section async fetch

| Panel | Screen | Using now | Should use |
|-------|--------|-----------|------------|
| Physio | Exercises library (JSON fetch) | Text: “Loading exercises…” | `<x-loading.section-overlay variant="spinner">` |
| Physio | Analysis page | **None** (static mock) | `<x-loading.section-overlay>` when wired to data |

### Case 5 — File upload

| Panel | Screen | Using now | Should use |
|-------|--------|-----------|------------|
| — | *(none wrong)* | Case detail + Documents OK inline | Extract to `<x-loading.upload-progress>` |

### Case 6 — Export / PDF

| Panel | Screen | Using now | Should use |
|-------|--------|-----------|------------|
| Physio | Appointments — Print day / Export week | `wire:loading` + `Generating…` | Alpine + `<x-loading.busy-button>` |

### Case 7 — Toggle

| Panel | Screen | Using now | Should use |
|-------|--------|-----------|------------|
| Admin / Physio | Any other inline toggle/switch | **None** | Reuse `therapist-active-toggle` pattern |

### Case 8 — Open modal after fetch

| Panel | Screen | Using now | Should use |
|-------|--------|-----------|------------|
| Admin | Plan details — Edit button | `wire:loading` + `Loading…` | Alpine on trigger + `<x-loading.busy-button>` |
| Admin | Subscription plans / Templates — row Edit | Disable row only while submitting | Add `Loading…` on trigger + `<x-loading.busy-button>` |

### Case 9 — Login POST

| Screen | Using now | Should use |
|--------|-----------|------------|
| — | Login correct | Keep isolated — do not reuse in app |

### Case 10 — Setup panel

| Screen | Using now | Should use |
|--------|-----------|------------|
| — | 2FA correct (inline pulse) | Extract to `<x-loading.section-overlay variant="pulse">` when component exists |

---

## Counts

| Status | Case 1 | Case 2 | Case 3 | Case 4 | Case 5 | Case 6 | Case 7 | Case 8 | Case 9 | Case 10 |
|--------|--------|--------|--------|--------|--------|--------|--------|--------|--------|---------|
| ✅ Correct | ~16 screen groups | 0 | 1 | 1 | 2 | 1 | 1 | 1 | 1 | 2 |
| ❌ Wrong / partial | ~11 | all panels | ~6 | 1 | 0* | 1 | other toggles | 2 | — | extract only |
| ❌ Missing | ~3 | all panels | — | 1 | — | — | — | — | — | — |

\*Case 5: pattern correct; only needs extraction to shared component.

---

## Migration priority

1. **Case 3** — table overlay on patients, errors, logs (high visibility, one component)
2. **Case 1** — case detail, session detail, profile inline (high traffic)
3. **Case 2** — nav progress in panel layout (once)
4. **Case 4** — exercises library spinner (unify with session usage)
5. **Case 6 / 8** — appointments export, plan-details edit (small fixes)

---

## Related

- [01] overview_of_my_loading_patterns.md  
- [02] cases and ther loading.md  
- [03] strategy of implementing the loading components.md  
- `.cursor/rules/theralink-loading-pattern.mdc`
