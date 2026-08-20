# Medical History UX Fixes — Phase 1 Audit

**Date:** 2026-08-20  
**Scope:** Physio panel Medical History page (`/physio-dashboard/patients/medical-history`) — quick-add affordance audit, sleep pattern storage options, Show more/less bug root cause.  
**Status:** Read-only recon — **STOP GATE**. No code changes outside this document. Await Najdi review before Phase 2.

**Related prior recon:** [medical-history-row-ui-fix-audit.md](medical-history-row-ui-fix-audit.md) (inline row markup drift), [physio-medical-history-lazyload-recon-2026-08-03.md](physio-medical-history-lazyload-recon-2026-08-03.md) (rehab/surgical lazy-load).

---

## Executive summary

| Issue | Finding |
|---|---|
| **Quick-add buttons** | All six tabs already expose a top-right primary action. None are missing. Label text and add UX diverge (inline table row vs upload panel vs `+ Add record` generic label). |
| **Sleep pattern** | No existing column fits. `medical_history` has no spare columns (`alchohol_use` was dropped; not in repo migrations). Best fit is a new encrypted column on `patients` (singleton narrative), not a row on `medical_history`. Psychological status is a separate, case-scoped domain — **open question**. |
| **Show more/less** | Read-only Notes previews render the toggle whenever `notes` is non-empty, with no overflow check. CSS `-webkit-line-clamp: 2` truncates visually only when text exceeds two lines; the button is unconditional. Pattern is local to this page. |

---

## 1. File map

One Filament Page backs all six tabs — not separate Livewire components per tab.

| Role | Path |
|---|---|
| Page class | `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` |
| Medications trait | `app/Filament/Physio/Patients/Concerns/ManagesPatientMedications.php` |
| Main Blade view | `resources/views/filament/physio/patients/folders/medical-history.blade.php` |
| Medications partial | `resources/views/filament/physio/patients/partials/medications-section.blade.php` |
| Scoped CSS | `public/css/filament/Physio/Patient/patientMedicalHistory.css` |

Route: panel `physio-dashboard`, slug `patients/medical-history`.

---

## 2. Tab-by-tab add-entry audit

Reference pattern (Chronic Conditions): top-right `.mh-btn-primary` in `.mh-card-head` → `wire:click="showAdd('chronic')"` → inline add row appended to table tbody → save via Action layer.

### Summary table

| Tab | Add button | Placement | Trigger | Add UX | Matches Chronic pattern? |
|---|---|---|---|---|---|
| Chronic Conditions | `+ Add condition` | `.mh-card-head` top-right | `showAdd('chronic')` | Inline table row | **Reference** |
| Allergies | `+ Add allergy` | Same | `showAdd('allergy')` | Inline table row | **Yes** (label differs only) |
| Rehabilitation | `+ Add record` | Same | `showAdd('rehab')` | Inline table row | **Mostly** — generic label, lazy-load on first tab visit |
| Surgical History | `+ Add record` | Same | `showAdd('surgical')` | Inline table row | **Mostly** — generic label, lazy-load on first tab visit |
| Medications | `+ Add medication` | Same (partial) | `showAddMedicationForm()` | Inline table row | **Mostly** — separate trait method, not `showAdd()` |
| Documents | `+ Upload Document` | Same | `openUploadForm()` | **Panel above table** (not inline row) | **Partial** — different affordance label and UX shape |

### Per-tab detail

#### Chronic Conditions

- **Button:** `medical-history.blade.php:94–96` — `+ Add condition`, class `mh-btn-primary`, `wire:click="showAdd('chronic')"`.
- **Visibility guard:** Hidden when any edit/add/delete/upload/medication UI is active (shared `@if` on lines 94, 276, 458, 676, 914).
- **Add form:** Inline `<tr class="mh-add-row">` at lines 204–241; saves via `saveChronicCondition()` → `CreateMedicalHistoryAction`.
- **Verdict:** Reference implementation.

#### Allergies

- **Button:** Lines 276–278 — `+ Add allergy`, `showAdd('allergy')`.
- **Add form:** Lines 386–423; saves via `saveAllergy()`.
- **Verdict:** Structurally identical to Chronic; only label differs.

#### Rehabilitation

- **Button:** Lines 458–460 — `+ Add record` (not “Add rehabilitation”).
- **Lazy load:** Tab data fetched on first visit via Alpine `goToTab('rehab')` → `$wire.loadSection('rehab')` (page lines 292–311). Add button visible before data loads.
- **Add form:** Lines 590–639; saves via `saveRehab()` → `CreateRehabilitationAction`.
- **Verdict:** Same placement and inline-row pattern; label is generic (`+ Add record` shared with Surgical).

#### Surgical History

- **Button:** Lines 676–678 — `+ Add record`.
- **Lazy load:** Same as Rehabilitation (`loadSection('surgical')`).
- **Add form:** Lines 806–853; saves via `saveSurgical()` → `CreateSurgicalHistoryAction`.
- **Verdict:** Same as Rehabilitation.

#### Medications

- **Button:** `medications-section.blade.php:7–9` — `+ Add medication`, `wire:click="showAddMedicationForm"`.
- **Host:** `@include` at `medical-history.blade.php:884`; logic in `ManagesPatientMedications` trait.
- **Add form:** Inline row in partial lines 114–154; saves via `CreateMedicationAction`.
- **Row actions differ:** Edit/Delete use text ghost buttons, not pencil/trash icon buttons used on Chronic–Surgical.
- **Verdict:** Has a consistent top-right add entry; implementation path differs from `showAdd($section)`.

#### Documents

- **Button:** Lines 914–921 — `+ Upload Document`, `wire:click="openUploadForm"`, additionally gated by Alpine `x-show="!showUpload"`.
- **Add UX:** Expands `.doc-upload-panel` above the table (lines 925–965), not an inline table row. Upload via `UploadPatientDocumentFileAction` (includes `AuditLogService`).
- **Empty state:** When no documents and upload panel closed, centered empty state with icon (lines 1177–1182) — no inline “add row”.
- **Verdict:** Intentionally different UX (file upload panel). Label says “Upload” not “Add”. Placement and button styling match (`.mh-btn-primary` in `.mh-card-head`).

### Shared visibility guard

All six tabs use the same compound `@if` to hide the add button while any cross-tab edit/delete/upload state is active. Example (Chronic, line 94):

```blade
@if (! $showAddForm && ! $editingId && ! $rehabEditingId && ! $surgicalEditingId && ! $editingDocumentId && ! $showUploadForm && ! $showAddMedication && ! $editingMedicationId && ! $deletingMedicationId)
```

### Phase 1 conclusion — quick-add

**No tab is missing an add entry point.** If the objective is strict label/consistency with `+ Add condition`:

| Tab | Phase 2 action needed? |
|---|---|
| Chronic Conditions | No |
| Allergies | Optional — already consistent |
| Rehabilitation | **Optional** — rename `+ Add record` → `+ Add rehabilitation` (or similar) |
| Surgical History | **Optional** — rename `+ Add record` → `+ Add surgery` (or similar) |
| Medications | No (already has `+ Add medication`) |
| Documents | **Product decision** — keep `+ Upload Document` or rename to `+ Add document` while retaining upload-panel UX |

**Najdi to confirm:** Is the task about tabs with *no* button (none found), or about normalizing labels/UX across tabs?

---

## 3. Sleep pattern — data model recon

### Paper form context

Reference screenshot 2 shows a physio assessment form section titled **“Sleep pattern and psychological status”** alongside **“Pain assessment”**. The form couples sleep and psychological items in one section; TheraLink currently stores these in different places (see below).

### Current `medical_history` schema

Base migration `database/migrations/2026_04_29_000006_create_medical_history_table.php`:

| Column | Type | Encrypted (model) |
|---|---|---|
| `id` | bigint PK | — |
| `user_id` | FK → users | — |
| `chronic_disease` | text nullable | yes |
| `allergies` | text nullable | yes |
| `since` | date nullable | no |
| `notes` | text nullable | yes |
| timestamps | | |

**No unused columns.** Docs reference `medical_history.alchohol_use` dropped in `2026_06_02_000003_drop_unused_columns_from_medical_history_table.php` ([TheraLink-DB-Reference.md](../../[04]%20Main/TheraLink-DB-Reference.md):327). That migration file is **not present in the repo** (likely squashed into the base schema); the column does not exist in the current base migration. **Nothing to repurpose.**

`medical_history` is a **multi-row** table: each row is either a chronic condition (`chronic_disease` set) or an allergy (`allergies` set). It is not suited to a single patient-level narrative like sleep pattern unless modeled as a one-off row hack (not recommended).

### Related existing fields elsewhere

| Location | Field(s) | Scope | UI today | Fit for sleep pattern |
|---|---|---|---|---|
| `patients.general_health_status` | text | Patient (per therapist row) | Subjective Info → “GHS — General health status” placeholder: *“Smoking, alcohol use, chronic conditions summary…”* | **Poor** — different semantic bucket |
| `patients.activities_*` | `activities_personal`, `activities_work`, `activities_devices` | Patient | Subjective Info → Activities section | **Poor** — ADL/work/device aids, not sleep |
| `injury_lifestyles.sleep_quality` | string | **Case** (injury) | Case assessments / exports | **Partial** — sleep *quality* enum-like string, not free-text sleep *pattern*; not on Medical History page |
| `injury_psychological.*` | `stress_level`, `motivation_level`, `mental_barriers`, `compliance_level`, `notes` | **Case** (injury) | Case detail / exports | **Psychological status** — case-scoped, not patient Medical History |

`general_health_status` and `activities_*` are **not encrypted** in `Patient` model casts today (unlike `pmh`, `family_history`). `MedicalHistory` allergies are encrypted in the model though omitted from older DB reference docs.

### Storage options

#### (a) New column on `medical_history` (e.g. `sleep_pattern`)

- **Pros:** Keeps field near other history tables.
- **Cons:** Table is row-oriented for conditions/allergies; a patient-level singleton would either duplicate on every row or require a sentinel row. Awkward query/update model.
- **Encryption:** Would follow `notes` convention if adopted.
- **Recommendation:** **Not preferred.**

#### (b) New tab + new table

- **Pros:** Supports multiple dated sleep entries over time.
- **Cons:** Highest implementation cost (migration, model, repo, service, actions, tab UI, tests, export wiring). Paper form reads like a single narrative block, not a list.
- **Recommendation:** Only if product requires **historical sleep entries** as first-class rows.

#### (c) Reuse existing patient fields

| Candidate | Verdict |
|---|---|
| `general_health_status` | **Reject** — already used for smoking/alcohol/chronic summary on Subjective Info |
| `activities_*` | **Reject** — ADL / work / devices |
| `injury_lifestyles.sleep_quality` | **Reject for Medical History page** — case-level, different field semantics |
| `injury_psychological` | **Reject for sleep** — psychological status only; case-level |

#### (d) Recommended: new column on `patients` (e.g. `sleep_pattern`)

- **Pros:** Patient-level singleton matches paper form “sleep pattern” narrative; same `user_id`-keyed clinical data model as other history tables; natural home on Medical History as a **non-tabular section or dedicated tab** (textarea + save, similar to Subjective Info fields).
- **Cons:** Requires migration + encrypt decision + profile/export updates; `Patient` is per `(user_id, therapist_id)` so sleep pattern is per therapist–patient relationship (consistent with PMH/GHS).
- **Encryption:** **Should be encrypted** — clinical free text (PHI). Follow `pmh` / `family_history` pattern; add to `Patient` casts and encryption migration batch if needed.
- **UI shape:** Likely a 7th tab **“Sleep pattern”** (single textarea + save) or a card above tabs — not an inline table row.

### Psychological status — open question

The paper form section title combines **“Sleep pattern and psychological status”**. In TheraLink:

- **Psychological status** already exists at **case level** in `injury_psychological` (stress, motivation, mental barriers, compliance, notes) — wired on case detail / assessments, not Medical History.
- There is **no patient-level psychological status** field on `patients` or `medical_history`.

**Open questions for Najdi:**

1. Is Phase 2 **sleep pattern only**, or also **psychological status** on the Medical History page?
2. If psychological status is in scope, should it **mirror case-level** `injury_psychological` fields, or be a **new patient-level** narrative field (e.g. `patients.psychological_status`)?
3. Should sleep pattern appear as a **new tab**, a **section within an existing tab**, or on **Subjective Info** instead?

---

## 4. Show more/less — root cause

### Symptom (matches reference screenshot 1)

Chronic Conditions Notes column shows **“Show more”** under short text (e.g. *“Well controlled with lifestyle changes.”*) that is not visually truncated.

### Where it renders

**Read-only row previews** (bug) — four tab types, same markup:

| Tab | Blade lines (preview block) |
|---|---|
| Chronic Conditions | 169–173 |
| Allergies | 351–355 |
| Rehabilitation | 555–559 |
| Surgical History | 771–775 |

Example (Chronic):

```blade
@if (filled($record->notes))
  <div class="mh-notes-preview" x-data="{ notesOpen: false }">
    <p class="mh-notes-preview__text" :class="{ 'is-expanded': notesOpen }">{{ $record->notes }}</p>
    <button type="button" class="mh-notes-toggle" ...></button>
  @endif
```

The toggle button is **always rendered** when notes is non-empty. There is no `@if`, Alpine `x-show`, or server-side helper gating it.

**Edit/add textarea rows** (different intent) — lines 127–131, 219–223, etc. Toggle expands textarea height (`.mh-notes--expanded`). Always visible in form context; **not the reported bug**, but could be refined separately.

### CSS truncation

`patientMedicalHistory.css:86–98`:

```css
.mh-notes-preview__text {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    ...
}
.mh-notes-preview__text.is-expanded {
    -webkit-line-clamp: unset;
    overflow: visible;
}
```

Truncation is **CSS-only**. Short text fits within two lines → **no visual truncation**, but the button still appears.

### Why no conditional exists

Unlike the Documents tab, which uses server-side length checks:

```php
// PatientMedicalHistory.php:971–977
public function isFileNameTruncated(?string $fileName): bool
{
    return mb_strlen((string) $fileName) > self::TABLE_FILE_NAME_PREVIEW_LENGTH;
}
```

Notes previews have **no equivalent** `isNotesTruncated()` helper and **no client-side** `scrollHeight > clientHeight` measurement after render.

### Root cause (confirmed)

**Unconditional toggle markup** + **CSS line-clamp that only hides overflow when content exceeds two lines** = toggle visible on all non-empty notes regardless of length.

### Reuse elsewhere in the app

| Location | Pattern | Conditional? |
|---|---|---|
| `medical-history.blade.php` | `.mh-notes-toggle` / `.mh-notes-preview__text` | **No** (bug) |
| `categories-section.blade.php` (Finance) | “Show all (N more)” / “Show less” | **Yes** — `@if ($overflowCount > 0)` |
| Documents file name preview | `isFileNameTruncated()` + `title` attribute | **Yes** — server-side char count |

The `.mh-notes-*` preview pattern appears **only on the Medical History page**. No shared Blade component exists.

### Recommended fix direction (Phase 2 — pending approval)

1. **Read-only previews:** Hide toggle unless content overflows 2-line clamp.
   - **Preferred:** Alpine `x-init` / `x-ref` comparing `scrollHeight` vs `clientHeight` on `.mh-notes-preview__text` (handles font/width accurately).
   - **Alternative:** Server-side heuristic (character count) — simpler but less accurate vs actual line wrap.
2. **Centralize:** Extract a small Blade component (e.g. `<x-ui.truncated-notes>`) used in all four preview blocks — fix once, apply consistently on this page.
3. **Edit/add textareas:** Keep expand toggle or always show expanded textarea — **separate decision**; out of scope unless Najdi wants those toggles hidden until content exceeds 3 rows.
4. **Do not fix** Finance or other modules without separate approval (per task rules).

---

## 5. Audit logging note (Phase 2 constraint)

Current Medical History CRUD actions (`CreateMedicalHistoryAction`, rehabilitation/surgical/medication actions) delegate to services/repositories **without** `AuditLogService` calls. Document upload **does** audit via `UploadPatientDocumentFileAction`.

If Phase 2 adds new write paths (sleep pattern, new buttons), task rules require routing writes through Service/Action layer and audit via `AuditLogService` — may need explicit audit events where none exist today.

---

## 6. STOP GATE — decisions required from Najdi

Before Phase 2, please confirm:

| # | Decision | Options / recommendation |
|---|---|---|
| 1 | **Quick-add scope** | All tabs already have add/upload buttons. Proceed with **label normalization only** (Rehab/Surgical `+ Add record`), or **no Phase 2 work** on quick-add? |
| 2 | **Sleep pattern storage** | **Recommended:** `patients.sleep_pattern` (encrypted text). Alternatives: new table + tab, or reject `medical_history` column. |
| 3 | **Psychological status in scope?** | **Open** — exclude (sleep only) vs include as patient-level field vs defer to case-level `injury_psychological`. |
| 4 | **Sleep pattern UI placement** | New 7th tab vs card/section vs Subjective Info page. |
| 5 | **Show more/less fix** | Confirm fix read-only previews only (recommended) vs also edit/add textarea toggles. |
| 6 | **Centralized component** | Approve shared `<x-ui.truncated-notes>` for four preview blocks on this page. |

---

## Appendix A — Tab → backend mapping

| Tab | Model / table | Create Action |
|---|---|---|
| Chronic Conditions | `MedicalHistory` / `medical_history` | `CreateMedicalHistoryAction` |
| Allergies | `MedicalHistory` / `medical_history` | `CreateMedicalHistoryAction` |
| Rehabilitation | `PreviousRehabilation` / `previous_rehabilation` | `CreateRehabilitationAction` |
| Surgical History | `SurgicalHistory` / `surgical_history` | `CreateSurgicalHistoryAction` |
| Medications | `MedicationHistory` / `medication_history` | `CreateMedicationAction` |
| Documents | `PatientDocument` / `patient_document` | `UploadPatientDocumentFileAction` |

---

## Appendix B — Screenshot cross-check

| Reference | Expected | Code finding |
|---|---|---|
| Screenshot 1 — Chronic tab | `+ Add condition` top-right; Show more on short Notes | Button present at line 95. Show more unconditional at lines 169–173 when notes filled. |
| Screenshot 2 — Paper form | “Sleep pattern and psychological status” section | No patient-level sleep field on Medical History page. Case-level `injury_lifestyles.sleep_quality` and `injury_psychological` exist elsewhere. |
