# Loading patterns overview

**Updated:** 2026-05-31 (repo scan)

---

## TL;DR

**Yes — loading feedback is implemented**, but **not consistently**. The codebase uses **8 distinct patterns** side by side. The intended standard for modals and form submits is **Pattern A** (Alpine instant busy flags), documented in `.cursor/rules/theralink-form-modal-pattern.mdc`. Many legacy and inline screens still use **Pattern B** (`wire:loading`), which is explicitly discouraged for Pattern A modals because it reacts late and can flash on DOM morph.

| Pattern | Role | Surfaces (approx.) | Consistent? |
|---------|------|-------------------|-------------|
| **A** — Alpine instant busy | Modals, confirms, settings save | **~28** | ✅ Standard (internal) |
| **B** — Livewire `wire:loading` | Inline actions, hybrid pages | **14 files / ~103 attrs** | ❌ Legacy / mixed |
| **C** — Table top-bar loader | Paginated table refresh | **1** | ❌ One-off |
| **D** — Async fetch / list state | Client-side data fetch | **2** | ❌ One-off each |
| **E** — Bulk-delete spinner | Admin destructive bulk ops | **2** | ✅ Pair-consistent |
| **F** — Upload progress | Livewire file uploads | **2** | ✅ Pair-consistent |
| **G** — Vanilla JS button spinner | Auth login | **1** | ❌ Isolated |
| **H** — Partial / weak feedback | Disabled-only, pulse, fake download | **~6** | ❌ Incomplete |

---

## Pattern A — Alpine instant busy (target standard)

**Mechanism:** Page-scoped `*Submitting` boolean → set `true` synchronously on submit → `$wire.action().finally(() => false)` → `lock-when` on `<x-form-modal>` / `<x-confirm-modal>` → `fieldset x-bind:disabled` → button label swap via `x-show` + `x-cloak`.

**Why:** Immediate feedback; modal shell stays locked; avoids `wire:loading` delay and morph flash.

### Modal / confirm partials using `lock-when` — 22 components

| Panel | Component | Busy flag(s) | Label |
|-------|-----------|--------------|-------|
| Admin | `TherapistPage/AddTherapist.blade.php` | `submitting` | Creating… |
| Admin | `TherapistPage/EditTherapist.blade.php` | `editSubmitting` | Saving… |
| Admin | `TherapistPage/DeleteTherapistConfirm.blade.php` | `deleteConfirming` | Deleting… |
| Admin | `partials/add-admin-exercise-modal.blade.php` | `exerciseCreateSubmitting` | Creating… |
| Admin | `partials/edit-admin-exercise-modal.blade.php` | `exerciseEditSubmitting` | Saving… |
| Admin | `partials/edit-exercise-details-modal.blade.php` | `exerciseEditSubmitting` | Saving… |
| Admin | `partials/delete-exercise-details-confirm.blade.php` | `deleteConfirming` | Deleting… |
| Admin | `partials/add-subscription-plan-modal.blade.php` | `planCreateSubmitting` | Creating… |
| Admin | `partials/edit-subscription-plan-modal.blade.php` | `planEditSubmitting` | Saving… |
| Admin | `partials/delete-subscription-plan-confirm.blade.php` | `deleteConfirming` | Deleting… |
| Admin | `partials/create-template-modal.blade.php` | `templateCreateSubmitting` | Creating… |
| Admin | `partials/edit-template-modal.blade.php` | `templateEditSubmitting` | Saving… |
| Admin | `partials/add-patient-modal.blade.php` | `patientSearchSubmitting`, `patientCreateSubmitting`, `patientStateSubmitting` | Searching… / Creating… / Resetting… |
| Admin | `components/settings-save-confirm-modal.blade.php` | `settingsSaveSubmitting` | Saving… |
| Physio | `partials/create-exercise-modal.blade.php` | `createSubmitting` | Saving… |
| Physio | `partials/exercise-details-edit-modal.blade.php` | `editSubmitting` | Saving… |
| Physio | `partials/exercise-delete-confirm-modal.blade.php` | `deleteSubmitting` | Deleting… |
| Physio | `partials/add-patient-modal.blade.php` | same as admin add-patient | Searching… / Creating… / Resetting… |
| Physio | `partials/create-case-modal.blade.php` | `createCaseSubmitting` | Creating… |
| Physio | `partials/delete-patient-confirm-modal.blade.php` | `deletePatientSubmitting` | Deleting… |
| Physio | `partials/deactivate-patient-confirm-modal.blade.php` | `deactivateSubmitting` | Processing… |
| Physio | `partials/reactivate-patient-confirm-modal.blade.php` | `reactivateSubmitting` | Processing… |
| Physio | `partials/export-modal.blade.php` | `exportSubmitting` | Generating PDF… |

### Screens hosting Pattern A (beyond modal partials) — 6

| Panel | Screen | Notes |
|-------|--------|-------|
| Admin | System settings | `settingsSaveSubmitting` + save confirm modal |
| Admin | Patients list | Alpine busy on add-patient modal wrapper |
| Admin | Patient detail | `disableSubmitting` / `enableSubmitting` on account toggles |
| Admin | Subscription plans | Row Edit button disabled while `planEditSubmitting` |
| Admin | Templates | Row Edit button disabled while `templateEditSubmitting` |
| Physio | Settings | Same save-confirm flow as admin settings |

**Pattern A total: ~28 user-facing submit flows** (22 modal components + settings ×2 + inline toggles/row guards).

**Refs:** `resources/views/components/form-modal.blade.php`, `resources/views/components/confirm-modal.blade.php`, `.cursor/rules/theralink-form-modal-pattern.mdc`.

---

## Pattern B — Livewire `wire:loading`

**Mechanism:** `wire:loading.attr="disabled"` + optional `wire:loading.remove` / `wire:loading` label swap, scoped with `wire:target`.

**Problem:** Feedback starts after the Livewire round-trip begins (noticeable lag). Forbidden on Pattern A modal primary buttons for that reason.

### Files — 14 (unique paths)

| File | `wire:loading*` count | What loads |
|------|----------------------|------------|
| `filament/physio/patients/cases/detail.blade.php` | 24 | Save case, upload, delete doc, create session, close/reopen, delete case |
| `filament/physio/patients/profile.blade.php` | 16 | Inline sections (info, referral, meds, notes), booking panel |
| `filament/physio/patients/sessions/detail.blade.php` | 15 | Save session, exercise CRUD, delete session |
| `filament/physio/pages/appointments.blade.php` | 14 | Export PDF, save appointment, status actions |
| `filament/physio/patients/folders/documents.blade.php` | 9 | Upload, save edit |
| `filament/physio/pages/partials/add-patient-modal.blade.php` | 6 | Secondary “Add existing” + `forceCreateState` (hybrid with Pattern A) |
| `components/therapist-active-toggle.blade.php` | 5 | Active/inactive toggle per row |
| `filament/physio/pages/patients.blade.php` | 5 | Status pills + pagination (disabled only, no label) |
| `filament/admin/pages/plan-details.blade.php` | 3 | Open edit modal |
| `filament/admin/TherapistPage/therapists.blade.php` | 2 | Combined with Pattern C overlay |
| `filament/admin/pages/partials/add-patient-modal.blade.php` | 2 | Secondary actions (hybrid) |
| `filament/admin/pages/patient-detail.blade.php` | 1 | Save identity (disabled only, no label) |
| `livewire/settings/two-factor/recovery-codes.blade.php` | 1 | Pulse class only |

**~103 `wire:loading` directives total** across these files.

### Screens with weak Pattern B (disabled only, no busy label)

- **Physio patient profile** — info, referral, medications, notes: buttons disable but label stays “Save changes”.
- **Physio patients list** — filter pills / pagination: disable only.
- **Admin patient detail** — identity save: disable only.

---

## Pattern C — Table top loading bar + dim

**Mechanism:** Absolute 3px animated bar + semi-transparent dim over table; triggered by `wire:loading` on pagination/filter/toggle targets.

| Panel | Screen | CSS | Targets |
|-------|--------|-----|---------|
| Admin | Therapists list | `public/css/filament/Admin/Pages/therapists.css` | `gotoPage`, `search`, `status`, `planId`, `setTherapistActive` |

**Count: 1 screen.** No other admin/physio table reuses this pattern (patients, errors, logs, exercises lists have no equivalent bar).

---

## Pattern D — Async fetch / client-side list loading

**Mechanism:** Alpine/JS boolean set around `fetch()`; show/hide content regions.

| Panel | Screen | Flag | UI |
|-------|--------|------|-----|
| Physio | Exercises library | `loadingList` (`public/js/filament/filament/exercises.js`) | Text: “Loading exercises…”; hides stats + cards |
| Admin | Exercise details → session usage | `sessionUsage.loading` (`public/js/filament/admin/admin-exercise-details.js`) | CSS spinner overlay on usage table (`exercises-page__modal-loading-spinner`) |

**Count: 2 screens.** Different visuals (text vs spinner).

---

## Pattern E — Bulk delete with SVG spinner

**Mechanism:** Page `x-data` `deleting: false`; confirm modal shows inline SVG spinner + “Deleting…”.

| Panel | Screen | CSS class |
|-------|--------|-----------|
| Admin | Errors | `errors-page__spinner`, `errors-page__modal-loading` |
| Admin | Logs | `logs-page__spinner`, `logs-page__confirm-loading` |

**Count: 2 screens.** Visually similar (paired design) but separate CSS namespaces.

---

## Pattern F — Livewire upload progress

**Mechanism:** Alpine `x-on:livewire-upload-start|finish|error` → `uploading` + `progress` bar.

| Panel | Screen |
|-------|--------|
| Physio | Patient → Case detail (document upload panel) |
| Physio | Patient → Files → Documents |

Also uses Pattern B `wire:loading` on the Upload button label (“Uploading…”).

**Count: 2 screens** (consistent with each other).

---

## Pattern G — Vanilla JS login spinner

**Mechanism:** `public/js/login.js` toggles `.is-loading` on submit; CSS hides label and shows `.login-button__loader` ring.

| Screen | Files |
|--------|-------|
| Auth login | `resources/views/auth/login.blade.php`, `public/css/login.css` |

**Count: 1 screen.** Outside Filament/Livewire stack.

---

## Pattern H — Partial / misc feedback

| Location | Behavior | Complete? |
|----------|----------|-----------|
| `filament/admin/pages/exercises.blade.php` | Row “Edit” → “Loading…” via `editingCardId` | ✅ |
| `filament/physio/pages/partials/exercise-form-modal.blade.php` | Alpine `saving` (Pattern B form, not `x-form-modal`) | ✅ |
| `filament/physio/patients/cases/detail.blade.php` | Download link: fake `downloading` for 3s | ⚠️ Cosmetic |
| `livewire/settings/two-factor.blade.php` | `animate-pulse` overlay during setup | ✅ |
| `filament/physio/pages/analysis.blade.php` | Static mock — **no loading** | ❌ N/A |
| Documented but **missing** | `resources/views/components/feedback/loader.blade.php` | ❌ Dead doc |
| Documented but **missing** | `resources/views/components/form/button.blade.php` (`loading` prop) | ❌ Dead doc |

---

## Consistency verdict

| Area | Status |
|------|--------|
| Pattern A modals (`tm-*` + `lock-when`) | **Consistent** among themselves (~22 modals share same UX) |
| Pattern A vs Pattern B on forms | **Inconsistent** — modals use Alpine; many full-page inline forms still use `wire:loading` |
| Table/list refresh loading | **Inconsistent** — only Therapists has a bar; other tables show nothing |
| Async data loading | **Inconsistent** — text vs spinner, no shared component |
| Bulk delete | **Consistent** within admin Errors/Logs pair |
| Upload | **Consistent** within the two document upload surfaces |
| Copy / typography | **Minor drift** — `Saving…` vs `Saving...`, `Uploading...` vs ellipsis style |
| Shared loader component | **Not implemented** despite `components/ui/doc.md` describing one |

---

## Coverage gaps (no loading feedback)

- Physio / Admin **patients tables** — pagination and search re-render with no overlay or bar.
- **Analysis** page — static placeholder; no async fetch yet.
- **Patient profile inline edits** (info, referral, meds, notes) — disable buttons only.
- Most **Pattern E inline folder forms** (medical/surgical/rehab history) — no scanned loading attrs.
- **Filament native** table column toggles (`public/js/filament/tables/...`) — internal `isLoading` only; not surfaced in custom pages.

---

## Suggested standardization (optional)

1. **Keep Pattern A** for all modals and confirm dialogs (already the rule).
2. **Migrate Pattern B inline submits** on high-traffic pages first: case detail, session detail, patient profile, appointments.
3. **Extract one table loader** from Therapists CSS/markup → reuse on patients, errors, logs lists.
4. **Extract one async loader** (text + spinner variants) for exercises list and session-usage table.
5. **Implement or delete** the documented `feedback/loader.blade.php` and `form/button.blade.php` — currently referenced in `components/ui/doc.md` only.

---

## Related

- `.cursor/rules/theralink-form-modal-pattern.mdc` — Submit UX (Pattern A loading)
- `docs/sweid/forms/[04] forms_inventory_by_pattern.md` — form surfaces (many overlap with Pattern A loading)
- `resources/views/components/ui/doc.md` — aspirational loader/button docs (files not present)
