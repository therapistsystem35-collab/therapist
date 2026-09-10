# Medical History — missing `wire:key` on list rows (Phase 1 recon)

**Date:** 2026-09-10  
**Scope:** Recon only — no application code changes.  
**Livewire page:** `App\Filament\Physio\Patients\Pages\PatientMedicalHistory`  
**Main view:** `resources/views/filament/physio/patients/folders/medical-history.blade.php` (~1319 lines)  
**Related partial:** `resources/views/filament/physio/patients/partials/medications-section.blade.php` (included from medical history)

---

## Executive summary

The medical history UI renders **many persisted-data loops without `wire:key` on row roots**, while inline add rows **do** have keys. Each data row can morph among **three** `<tr>` (or document `<tr>` / mobile `<div>`) shapes: view, edit, and delete-confirm. Without stable keys, Livewire’s DOM diff can match siblings **by index** after add, delete, or pagination — risking wrong labels in cells, edit fields bound to the wrong `$record`, or stale Alpine/Livewire state on the wrong row.

**Counts in `medical-history.blade.php`:** 9 `@forelse` / `@foreach` loops, only **4** `wire:key` usages (all on add-row `<tr>`s, not data rows).

The medications partial repeats the same gap (1 `@forelse`, 0 row keys).

A prior perf recon ([physio-panel-perf-recon-2026-08-02.md](physio-panel-perf-recon-2026-08-02.md) item #12) states that patient/case/session loops all use `wire:key` — that is **not accurate** for this page.

**Phase 2 scope:** Blade-only `wire:key` attributes — **no migration, no schema, no save/load logic changes.**

---

## 1. Loops in `medical-history.blade.php` missing row-level `wire:key`

### 1.1 Clinical tables (high risk)

Each `@forelse` iterates persisted models. Inside the loop, **three** row templates branch on `$editingId` / `$deletingId` (or rehab/surgical-specific ids). **None** of the `<tr>` elements carry `wire:key`.

| Section | Loop line | Collection | Model | Edit/delete state props | Row `<tr>` lines (approx.) | Suggested key base |
|---------|-----------|------------|-------|-------------------------|----------------------------|--------------------|
| Chronic conditions | 205 | `$chronicRecords` | `MedicalHistory` | `$editingId`, `$deletingId` | 207, 240, 255 | `chronic-{{ $record->id }}` (+ `-edit` / `-delete` suffix per mode, see §3) |
| Allergies | 390 | `$allergyRecords` | `MedicalHistory` | same shared `$editingId` / `$deletingId` | 392, 425, 440 | `allergy-{{ $record->id }}` |
| Rehabilitation | 581 | `$rehabRecords` | `PreviousRehabilation` | `$rehabEditingId`, `$rehabDeletingId` | 583, 630, 645 | `rehab-{{ $record->id }}` |
| Surgical history | 802 | `$surgicalRecords` | `SurgicalHistory` | `$surgicalEditingId`, `$surgicalDeletingId` | 804, 849, 864 | `surgical-{{ $record->id }}` |

**Add rows (already keyed):**

| Section | Line | Key |
|---------|------|-----|
| Chronic add | 297 | `wire:key="add-chronic-row"` |
| Allergy add | 482 | `wire:key="add-allergy-row"` |
| Rehab add | 689 | `wire:key="add-rehab-row"` |
| Surgical add | 908 | `wire:key="add-surgical-row"` |

**Empty-state rows** inside `@empty` (e.g. 288–292) are static placeholders — low morph risk; optional keys not required for Phase 2.

### 1.2 Documents — desktop table (high risk)

| Loop line | Collection | Model | Branch props | Row roots | Keys |
|-----------|------------|-------|--------------|-----------|------|
| 1093 | `$documents` | `PatientDocument` | `$deletingDocumentId`, `$editingDocumentId` | `<tr>` at 1095, 1111, 1149 | **None** |

Suggested: `document-{{ $document->id }}` with mode suffixes (`-delete`, `-edit`, view).

### 1.3 Documents — hidden legacy mobile list (medium risk, still live in DOM)

Comment at **1205–1206** marks this block as legacy reference; it remains in the template with `class="hidden …"` but **still binds Livewire** (`wire:model`, `wire:click`) and duplicates the same `$documents` loop.

| Loop line | Row roots | Keys |
|-----------|-----------|------|
| 1207 | `<div class="doc-mobile-card…">` at 1209, 1217, 1241 | **None** |

Livewire morph runs over hidden nodes on each request — missing keys here can still cause duplicate/confused bindings alongside the desktop table (same document ids, two DOM trees).

**Recommendation for Phase 2:** Add keys to **both** desktop and hidden mobile document loops (or remove the hidden duplicate in a separate cleanup if product agrees).

### 1.4 Category `<option>` loops (low risk — out of Phase 2 row scope)

These are static enumerations from `$this->documentCategories()`, not persisted entity rows:

| Lines | Purpose |
|-------|---------|
| 1054–1056 | Upload form category `<select>` |
| 1127–1129 | Edit document category `<select>` |
| 1225–1227 | Hidden mobile edit category `<select>` |

Optional: `wire:key="doc-cat-{{ md5($category) }}"` on `<option>` — not required for the row-identity bug class.

---

## 2. `medications-section.blade.php` (same Livewire page)

Included at `medical-history.blade.php` ~840. Same morph pattern as clinical tabs.

| Loop line | Collection | Model | State props | Row `<tr>` lines | Keys |
|-----------|------------|-------|-------------|-------------------|------|
| 26 | `$medicationRecords` | `MedicationHistory` | `$this->editingMedicationId`, `$this->deletingMedicationId` | 28, 64, 84 | **None** |

**Add medication row** (lines 116–117+): **no** `wire:key` (unlike chronic/allergy add rows).

Suggested:

- Data rows: `medication-{{ $medication->id }}` (+ mode suffix).
- Add row: `wire:key="add-medication-row"` (static, matches other sections).

---

## 3. Stable key design (Phase 2 guidance)

### 3.1 Persisted rows

- **Id source:** `$record->id`, `$document->id`, `$medication->id` — all models use standard auto-increment / factory ids; **always present** for rows returned from repository pagination (no client-side “draft id” in these loops).
- **Prefix by section:** Use `chronic-`, `allergy-`, `rehab-`, etc., so keys never collide across tabs that stay mounted under `x-show` (all six tab panels remain in the DOM).
- **Edit / delete / view branches:** Follow the pattern already used in `case-session-panel.blade.php` (706, 769, 795): **one key per branch**, e.g. `wire:key="chronic-row-{{ $record->id }}-edit"` on the edit `<tr>`, `-delete` on confirm row, and `wire:key="chronic-row-{{ $record->id }}"` on the view row. Same logical record, distinct keys per mode avoids morph trying to patch a view row into an edit row in place incorrectly.

Reference (good pattern in codebase):

```706:795:resources/views/filament/physio/patients/livewire/case-session-panel.blade.php
          <tr wire:key="session-exercise-row-{{ $ex->id }}-edit" ...>
          ...
          <tr wire:key="session-exercise-row-{{ $ex->id }}-delete" ...>
          ...
          <tr wire:key="session-exercise-row-{{ $ex->id }}" ...>
```

### 3.2 In-progress add rows (no persisted id yet)

Add flows use a **single** inline row controlled by `$showAddForm` + `$activeSection` (or `$showAddMedication`), not a loop over unsaved entities. Keys are **static strings** (already present for chronic/allergy/rehab/surgical). No UUID needed unless the product later supports **multiple simultaneous** unsaved add rows.

Medications add row should get a static key in Phase 2.

### 3.3 Shared `$editingId` / `$deletingId` (chronic + allergy)

Both sections use the same Livewire properties (`PatientMedicalHistory.php` ~188, ~202). Only one section should be in edit/delete mode at a time (tab UX), but **both tables exist in the DOM**. Section-prefixed keys (`chronic-*` vs `allergy-*`) prevent cross-section morph bleed even though ids are globally unique on `medical_history`.

---

## 4. Other Livewire/Filament views — same pattern (grep survey)

Heuristic: files under `resources/views/filament` and `resources/views/livewire` where `@forelse`/`@foreach` count **exceeds** `wire:key` count (category/options loops often explain the gap).

**High relevance (data rows + Livewire bindings, likely need review in future passes):**

| File | loops | wire:key | Notes |
|------|-------|----------|-------|
| `medical-history.blade.php` | 9 | 4 | This audit |
| `medications-section.blade.php` | 1 | 0 | This audit |
| `rom-strength-fill-layout.blade.php` | 6 | 0 | Template fill grid |
| `template-field-render.blade.php` | 6 | 2 | Partial keys |
| `admin/pages/patients.blade.php` | 3 | 0 | Search result cards |
| `edit-session-modal.blade.php` | 3 | 0 | Session modal lists |
| `admin-exercise-form-fields*.blade.php` | 4 | 0 | Alpine-heavy forms |

**Already in better shape (examples):**

| File | Notes |
|------|-------|
| `case-session-panel.blade.php` | Exercise rows keyed per mode |
| `notification-inbox.blade.php` | 4 loops, 3 keys (near parity) |
| Many case/detail session carousels | Keys on session ids (per prior perf notes) |

This Phase 2 task is **scoped to medical history + medications partial** only unless you expand scope.

---

## 5. Test coverage and morph blind spot

### 5.1 Existing tests (behavior, not DOM identity)

| File | What it covers |
|------|----------------|
| `tests/Feature/Filament/Physio/PatientMedicalHistoryClinicalSectionsTest.php` | Lazy-load sections; add/update/delete **one** record per section; pagination counts (`assertCount`, `gotoChronicPage`, etc.) |
| `tests/Feature/Filament/Physio/PatientMedicalHistoryDocumentsTest.php` | Upload, download, edit metadata, delete documents |
| `tests/Feature/Filament/Physio/PatientMedicalHistorySleepPatternTest.php` | Sleep pattern + truncated notes display |
| Unit tests under `tests/Unit/Domains/Patients/Actions/MedicalHistory/` | Domain actions, not Livewire morph |

**Delete/update tests** (e.g. clinical sections ~274–386) assert:

- DB `fresh()` state,
- `assertSee` / `assertDontSee` text,
- totals and collection counts,

They do **not**:

- Create **two** distinguishable rows, delete the **first**, then assert the **second** row still shows the correct name and that `edit(secondId)` loads the correct `editForm_*` values.
- Assert HTML `wire:key` attributes or DOM node persistence.

So the row-identity morph bug is an **untested blind spot**; tests could pass while UI mis-associates rows intermittently.

### 5.2 Recommended Phase 2 test (from user brief)

- Seed **two** chronic conditions with distinct names.
- Delete the **first** via Livewire (`confirmDelete` + `delete`).
- Assert the remaining row still shows the **second** record’s name (not the deleted one).
- Optionally: `edit(secondId)` and assert `editForm_chronic_disease` matches before save.
- Repeat for at least one other section (e.g. allergy or rehab).

---

## 6. Known bugs / docs / git history

| Source | Finding |
|--------|---------|
| `docs/najdi/audits/medical-history-row-ui-fix-audit.md` | Aug 2026 — inline row **layout/CSS** drift across tabs; **no mention of `wire:key` or wrong-record morph** |
| `docs/najdi/audits/medical-history-ux-audit.md` | Show more/less notes bug, sleep pattern storage — unrelated to row keys |
| `docs/najdi/audits/physio-panel-perf-recon-2026-08-02.md` #12 | Claims all patient/case/session `@foreach` use `wire:key` — **contradicted** by this page |
| Git `476fa8a8` | “Fix … medical history row UI” — presentation fix, not Livewire keys |
| Git / docs grep | **No** explicit ticket text for “wrong row”, “wrong record”, or morph mis-association on medical history |

**Conclusion:** No documented production bug report tied to row identity; risk is **inferred** from Livewire best practices + missing keys + multi-row edit/delete/pagination + all tabs mounted in DOM (`x-show`).

### Contributing UX factors (not bugs, increase morph surface)

- All tab panels stay in the DOM (`x-show` only) — see perf recon.
- Chronic/allergy share `$editingId` / `$deletingId`.
- Pagination changes which ids appear in `$chronicRecords` etc. — index-based morph is especially risky when keys are absent.

---

## 7. Phase 2 checklist (after approval)

1. Add `wire:key` to **every** data-row root in §1.1–1.3 and §2 (mode suffix pattern like `case-session-panel`).
2. Add `wire:key="add-medication-row"` on medications add `<tr>`.
3. Do **not** change PHP save/load/validation.
4. Add chronic **two-row delete** identity test (+ one other section if time).
5. **No database changes** — confirm before starting; if any step requires DB, stop.

---

## 8. References

- Page class: `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php`
- Traits: chronic/allergy CRUD on page; medications in `ManagesPatientMedications`
- Prior row UI audit: [medical-history-row-ui-fix-audit.md](medical-history-row-ui-fix-audit.md)
- Lazy-load recon: [physio-medical-history-lazyload-recon-2026-08-03.md](physio-medical-history-lazyload-recon-2026-08-03.md)

**Phase 1 complete.** Awaiting approval before Phase 2 implementation.
