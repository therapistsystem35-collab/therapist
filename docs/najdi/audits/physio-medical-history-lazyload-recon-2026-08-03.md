# Physio Medical History — Lazy-Load Sections Recon

Phase 1 read-only recon. **No code changes.** Await explicit approval before Phase 2 implementation.

**Reference:** Physio Panel Performance Recon — 2026-08-02, findings **#5** (Frontend Rendering) and **#80** (Database), recommended fix order **#9**.

**Date:** 2026-08-03

---

## Files confirmed (recon doc citations verified)

| Role | Path | Lines (approx.) |
|------|------|-----------------|
| Livewire page | `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` | 1 504 |
| Blade view | `resources/views/filament/physio/patients/folders/medical-history.blade.php` | 1 116 |
| Scoped CSS | `public/css/filament/Physio/Patient/patientMedicalHistory.css` | — |
| Medications partial (same page) | `resources/views/filament/physio/patients/partials/medications-section.blade.php` | 155 |
| Medications trait | `app/Filament/Physio/Patients/Concerns/ManagesPatientMedications.php` | 336 |

> **Correction vs. parent recon:** Finding #5 cited `PatientMedicalHistory.php:1504` as the line reference — that is the file's **last line**, not a specific load call. The actual eager-load entry point is `mount()` → `loadRecords()` at lines **224–241** and **260–268**.

---

## 1. Current `mount()` behavior

### Authorization & patient lookup (always runs)

```224:241:app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php
    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        // ...
        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());
        // ...
        $this->loadRecords();
```

- **1 query** — patient lookup via `IPatientService::findForTherapist()`.
- Policy check `authorize('view', $this->patient)`.

### `loadRecords()` — four independent service calls

```260:275:app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php
    public function loadRecords(): void
    {
        $this->records = app(IMedicalHistoryService::class)
            ->listForPatient($this->patient->user_id);
        $this->rehabRecords = app(IRehabilitationService::class)
            ->listForPatient($this->patient->user_id);
        $this->surgicalRecords = app(ISurgicalHistoryService::class)
            ->listForPatient($this->patient->user_id);
        $this->loadDocuments();
    }

    public function loadDocuments(): void
    {
        $this->documents = app(IPatientDocumentService::class)
            ->listForPatient((int) $this->patient->user_id);
    }
```

| # | Service | Repository method | Table | Query shape | Stored on component |
|---|---------|-------------------|-------|-------------|---------------------|
| 1 | `IMedicalHistoryService` | `MedicalHistoryRepository::listForPatient()` | `medical_history` | `WHERE user_id = ? ORDER BY id DESC` → **`get()` (all rows)** | `$records` |
| 2 | `IRehabilitationService` | `RehabilitationRepository::listForPatient()` | `previous_rehabilation` | `WHERE user_id = ? ORDER BY id DESC` → **`get()` (all rows)** | `$rehabRecords` |
| 3 | `ISurgicalHistoryService` | `SurgicalHistoryRepository::listForPatient()` | `surgical_history` | `WHERE user_id = ? ORDER BY surgery_date DESC` → **`get()` (all rows)** | `$surgicalRecords` |
| 4 | `IPatientDocumentService` | `PatientDocumentRepository::listForPatient()` | `patient_documents` | **`get()` (all rows)** | `$documents` |

**Total on mount: 4 full-table reads** for the patient (plus patient lookup). All results are held in public Livewire properties and serialized into the Livewire snapshot on every subsequent request.

### In-memory post-processing (medical history only)

Chronic conditions and allergies are **not separate DB queries**. Both are derived from the same `$records` collection:

```502:514:app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php
    public function getChronicRecordsProperty(): SupportCollection
    {
        return $this->records
            ->filter(static fn (MedicalHistory $record): bool => filled($record->chronic_disease))
            ->values();
    }

    public function getAllergyRecordsProperty(): SupportCollection
    {
        return $this->records
            ->filter(static fn (MedicalHistory $record): bool => filled($record->allergies))
            ->values();
    }
```

Chronic and allergy tabs already have **client-side pagination** (10 rows/page) via `slice()` on the filtered collection — but the **full collection is still loaded and serialized**:

```546:561:app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php
    public function getPaginatedChronicRecordsProperty(): SupportCollection
    {
        $offset = ($this->effectiveChronicPage - 1) * $this->chronicPerPage;
        return $this->chronicRecords->slice($offset, $this->chronicPerPage)->values();
    }
```

Rehabilitation and surgical tabs have **no pagination** — the blade iterates the full `$rehabRecords` / `$surgicalRecords` collections:

```455:455:resources/views/filament/physio/patients/folders/medical-history.blade.php
          @forelse ($rehabRecords as $index => $record)
```

```646:646:resources/views/filament/physio/patients/folders/medical-history.blade.php
          @forelse ($surgicalRecords as $index => $record)
```

### Server render vs. visible tab

The page root uses Alpine **tabs** (`activeTab`, `x-show`) — only one tab panel is visible, but **Blade renders every tab's table on the initial server response**. Hidden panels remain in the DOM (`x-show`, not `x-if`). All row HTML is generated up front.

Default tab: `activeTab: 'chronic'` (Alpine init, line 10 of blade). Chronic tab is visible first; rehab/surgical/allergy/medications/documents HTML is still emitted.

### Medications (out of task scope but loaded on first render)

Medications are **not** loaded in `mount()`. The `ManagesPatientMedications` trait exposes a computed property that queries on every Livewire render:

```55:64:app/Filament/Physio/Patients/Concerns/ManagesPatientMedications.php
    public function getMedicationsProperty(): Collection
    {
        // ...
        return app(IMedicationService::class)->listForPatient((int) $patient->user_id);
    }
```

Because the medications tab panel is rendered in the initial Blade response, **`$this->medications` is evaluated on first paint** even though the tab is hidden.

### Typical vs. long-history row counts (seed / demo data)

| Source | Medical history | Rehabilitation | Surgical |
|--------|-----------------|----------------|----------|
| `DemoClinicalSeeder` | 1 row (hypertension; no separate allergy row) | 1 row | 1 row |
| `FullDemoDatasetSeeder` | ~25% of patients get **1** row (chronic and/or allergy in same row via `optional()`) | ~12% get **1** row | ~15% get **1** row |
| Dedicated bulk seeder | **None** — no demo patient is seeded with tens/hundreds of clinical rows |

**Typical demo patient:** 0–1 rows per section (often 0 for rehab/surgical if probabilistic seed skipped them).

**Long-history patient (production risk):** Unbounded — repositories use `->get()` with no `limit`. A patient with 50 chronic conditions + 30 allergies (50+ rows in `medical_history`, possibly overlapping) + 20 rehab + 15 surgical would load **~85+ encrypted rows** into memory, serialize them in Livewire state, and render **~85 table rows' worth of HTML** (rehab/surgical unbounded; chronic/allergy paginated visually but fully loaded).

Encrypted fields (`chronic_disease`, `allergies`, `notes`, rehab/surgical text columns) add decryption CPU cost proportional to row count on every load.

---

## 2. Section boundaries — are the three data sources independent?

**Yes.** Three separate models, tables, repositories, and services:

| UI section(s) | Model | Table | Service | Repository |
|---------------|-------|-------|---------|------------|
| Chronic Conditions + Allergies | `MedicalHistory` | `medical_history` | `MedicalHistoryService` | `MedicalHistoryRepository` |
| Previous Rehabilitation | `PreviousRehabilation` | `previous_rehabilation` | `RehabilitationService` | `RehabilitationRepository` |
| Surgical History | `SurgicalHistory` | `surgical_history` | `SurgicalHistoryService` | `SurgicalHistoryRepository` |

There is **no combined query** joining these tables. Splitting load timing per section is architecturally clean.

**Nuance — medical history sub-sections:** Chronic and allergy are **one data source** (`$records` / `medical_history` table). A row may hold chronic disease, allergy, or conceptually one type per record (create actions set one field null). Lazy-loading "medical history" can serve both tabs with:
- one shared fetch + in-memory filter (current pattern, deferred), or
- two paginated repository methods filtering `WHERE chronic_disease IS NOT NULL` / `WHERE allergies IS NOT NULL` (better for large histories).

**Intentional typo columns (do not rename):** `PreviousRehabilation` model / `previous_rehabilation` table; `medicationm_name` on medications (separate tab). No column renames required for this work.

---

## 3. Existing UI patterns to match

### What this page uses today: Alpine tabs (not accordion)

```31:68:resources/views/filament/physio/patients/folders/medical-history.blade.php
  <nav class="mh-tabs" role="tablist" aria-label="Medical history sections">
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'chronic' }"
            x-on:click="goToTab('chronic')">Chronic Conditions</button>
    <!-- allergy, rehab, surgical, medications, documents -->
  </nav>
```

Tab switch is **pure Alpine** (`goToTab`) — no Livewire round-trip on tab change today.

### Collapsible / accordion patterns elsewhere in physio panel

| Pattern | Example | Mechanism | Livewire on open? |
|---------|---------|-----------|-------------------|
| `pcd-section-collapse` | `patients/cases/detail.blade.php` (Sessions) | Alpine toggle + CSS height transition | No — data already on page |
| `pp-info-collapse` | `patients/partials/patient-info-summary.blade.php` | Alpine toggle | No |
| `ed-section-collapse` | `pages/exercise-details.blade.php` | Alpine toggle | No |
| Alpine tabs + `x-show` | **This page** | Client-only tab switch | No |

**No existing physio page** implements "fetch section data from Livewire on first expand/open." Closest precedent is **Pattern B1** (JSON fetch + `wire:ignore`) on exercise libraries — overkill here.

**Recommendation for Phase 2 UI:** Extend the **existing tab pattern** with a Livewire `wire:click` / `$wire.loadSection('rehab')` hook inside `goToTab()` rather than introducing a new accordion layout. Optionally reuse `pcd-section-collapse` CSS if we add in-tab loading skeletons, but the tab bar should stay as-is.

---

## 4. Write paths — inline CRUD and refresh behavior

All three in-scope sections support **full inline add / edit / delete** on this same page. No separate Filament Resources.

### Medical history (chronic + allergy)

| Action | Livewire method | Refresh after success |
|--------|-----------------|----------------------|
| Add chronic | `saveChronicCondition()` → `finishSave()` | `loadRecords()` (all 4 lists) |
| Add allergy | `saveAllergy()` → `finishSave()` | `loadRecords()` |
| Edit | `edit()` → inline row; `update()` | `loadRecords()` |
| Delete | `confirmDelete()` → `delete()` | `loadRecords()` |

Domain layer: `CreateMedicalHistoryAction`, `UpdateMedicalHistoryAction`, `DeleteMedicalHistoryAction` — no direct `AuditLog::create()` in the page (audit handled inside actions if at all).

**Pagination coupling:** `edit()` / `confirmDelete()` call `focusChronicPageForRecord()` / `focusAllergyPageForRecord()` which search **`$this->chronicRecords` / `$this->allergyRecords`** — the in-memory filtered collection. If that section is not loaded, these helpers need a repository lookup or the section must be loaded before edit.

### Rehabilitation

| Action | Method | Refresh |
|--------|--------|---------|
| Add | `showAdd('rehab')` → `saveRehab()` | `loadRecords()` |
| Edit | `editRehab()` → `updateRehab()` | `loadRecords()` |
| Delete | `confirmDeleteRehab()` → `deleteRehab()` | `loadRecords()` |

### Surgical history

| Action | Method | Refresh |
|--------|--------|---------|
| Add | `showAdd('surgical')` → `saveSurgical()` | `loadRecords()` |
| Edit | `editSurgical()` → `updateSurgical()` | `loadRecords()` |
| Delete | `confirmDeleteSurgical()` → `deleteSurgical()` | `loadRecords()` |

### Implications for lazy-loading

1. **`loadRecords()` is the universal refresh** — called from 10 mutation paths. Phase 2 should replace with **targeted section reloads** (e.g. `loadRehabRecords()` only) to preserve lazy-load gains after writes.
2. **`findOwnedRecord()` / `findOwnedRehabRecord()` / `findOwnedSurgicalRecord()`** already fetch by ID via services — edit/delete authorization does **not** depend on the full list being loaded.
3. **`showAdd('chronic'|'allergy')`** jumps to last page via `$this->chronicLastPage` — requires total count (cheap `COUNT(*)` or loaded collection).
4. **Cross-section UI mutex** — blade hides "+ Add" on one section when another is editing (checks `$editingId`, `$rehabEditingId`, etc.). Lazy-load must not break this; editing state is ID-based, not list-based.

### Out of scope but same page

- **Documents** — full CRUD; uses `loadDocuments()` separately (still called from `loadRecords()` today).
- **Medications** — CRUD via trait; computed property refresh on render.

---

## 5. Test coverage

### Feature tests touching `PatientMedicalHistory`

| File | What it covers | In-scope sections? |
|------|----------------|-------------------|
| `tests/Feature/Filament/Physio/PatientMedicalHistoryDocumentsTest.php` | Document upload/download/edit/delete/quota | Documents only |
| `tests/Feature/Filament/Physio/BreadcrumbComponentTest.php` | Mount + breadcrumb trail | Mount only |
| `tests/Feature/Domains/Patients/Batch1ValidationFixesTest.php` | Medication date validation via Livewire | Medications only |
| `tests/Feature/Security/SvgDocumentUploadRiskTest.php` | SVG upload rejection | Documents |

### Unit / domain tests (page-adjacent)

- `tests/Unit/Domains/Patients/Actions/MedicalHistory/*` — create/update/delete actions
- `tests/Unit/Domains/Patients/Repositories/MedicalHistoryRepositoryTest.php` — repository list/find
- `tests/Unit/Domains/Patients/DTO/CreateMedicalHistoryDataTest.php`
- `tests/Unit/Domains/Patients/Encryption/MedicalHistoryEncryptionTest.php`

### Gaps (no existing coverage)

- No tests for `saveChronicCondition`, `saveAllergy`, `saveRehab`, `saveSurgical` on the Livewire page
- No tests for chronic/allergy pagination (`gotoChronicPage`, `gotoAllergyPage`)
- No tests asserting mount query count or lazy-load behavior
- No tests for rehab/surgical list rendering

**Phase 2 test plan (scoped):** Add feature tests for lazy-load orchestration (mount loads counts only; tab open loads section; mutation refreshes affected section). Extend repository tests for paginated/count methods. Re-run existing `PatientMedicalHistoryDocumentsTest`, `BreadcrumbComponentTest`, and medication validation test — they should pass unchanged if documents/medications behavior is preserved.

---

## 6. Proposed approach

### Options evaluated

| Approach | Fit with current UI | DB/memory win | Write-path complexity | Verdict |
|----------|--------------------|--------------|-----------------------|---------|
| **A. Lazy-load on first tab open** | **High** — tabs already hide sections; hook `goToTab()` | Defers 2–3 queries until tab visited | Medium — targeted reload after mutations | **Recommended primary** |
| **B. Per-section pagination (all visible)** | **Low** — contradicts tab UX (sections not visible simultaneously) | Helps per section but still loads default tab + renders all tab DOM | Lower | **Not recommended as primary** |
| **C. Accordion lazy-load** | **Low** — would replace tab bar | Same as A | Medium + UX redesign | **Reject** — unnecessary UX change |

### Recommended: **Tab-first-open lazy load + server-side pagination**

**Why not accordion:** The page already invested in a 6-tab layout (`mh-tabs`). Collapsing to accordions would regress UX and diverge from the established pattern on this page.

**Why not pagination-only:** Tabs mean only one section is viewed at a time. Loading all sections up front (even paginated to 10 rows each) still hits 4 queries and renders 6 tab panels on first paint. Pagination alone does not fix the rehab/surgical "load all rows" issue or the hidden-tab HTML bloat.

**Why tab-first-open fits:** Matches user mental model — data for Rehab/Surgical/Docs is fetched when the physio clicks that tab. Default tab (Chronic) loads on mount or on first interaction; other tabs defer.

### Phase 2 implementation sketch (pending approval)

1. **`mount()`**
   - Load patient + authorization only.
   - Load **section counts** via new repository methods (`countForPatient()` or paginated total) — 3 cheap `COUNT(*)` queries (medical history may need `countChronic` + `countAllergies`).
   - Initialize collections empty; set `$loadedSections = []` flags.
   - **Do not** call full `loadRecords()`.

2. **Tab open hook** (Alpine `goToTab` → `$wire.loadSection('rehab')`)
   - Idempotent: skip if section already loaded.
   - Delegate to service/repository — **no raw Eloquent in the page**.
   - For chronic/allergy: server-side paginated fetch (page size 10, matching existing UI).
   - For rehab/surgical: paginated fetch (new UI — reuse `<x-ui.pagination-numbered>`).

3. **Mutations**
   - Replace `loadRecords()` with section-specific reload (e.g. after `saveRehab()` → reload rehab only + update count).
   - Keep `findOwned*()` as-is for edit/delete guards.

4. **Blade**
   - Optional: `x-if` or `@if($sectionLoaded)` around tab panel bodies to avoid rendering empty tables server-side for unloaded sections.
   - Loading state: reuse existing `x-loading` / busy-button patterns per `theralink-loading-pattern.mdc`.

5. **Repository layer** (DDD)
   - Add to interfaces: `countForPatient()`, `paginateForPatient(int $userId, int $page, int $perPage, ?filter)`.
   - Implement in existing repositories; wire through services.

6. **Out of scope for this task** (flagged, not silently changed)
   - Documents lazy-load (also eager today via `loadRecords()`).
   - Medications lazy-load (computed on render).
   - Changing data displayed or formatting.

### Complexity flags

| Risk | Severity | Mitigation |
|------|----------|------------|
| Chronic/allergy share one table | Medium | Two paginated repo methods with column filters, or one fetch cached for both tabs |
| `focusChronicPageForRecord()` needs index | Low | Compute page from repo `findPosition()` or load page containing ID |
| Livewire snapshot size | Medium | Empty collections until loaded; paginated rows only |
| Tab switch without Livewire today | Low | One round-trip on first open per tab — acceptable UX with loading indicator |

---

## Stop gate

Phase 1 recon complete. **No code was changed.**

**Proposed approach:** Tab-first-open lazy load with server-side pagination (not accordion; not all-sections-visible pagination).

Await explicit approval before Phase 2 implementation.
