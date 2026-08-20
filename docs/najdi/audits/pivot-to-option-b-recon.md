# Pivot to Option B — Recon Report

Date: 2026-08-20  
Scope: Phase 0 state verification + Phase 1 read-only recon (no implementation yet)

## Phase 0 — State Verification

### Git state

| Check | Result |
|-------|--------|
| Current branch | `dev` ✅ |
| Working tree | Clean |
| Option A core commit | `2842a0f1` — *Move case referral data onto injuries and persist physio modal drafts.* |
| `2842a0f1` in local `main`? | **No** |
| `2842a0f1` in `origin/main`? | **No** |
| Branches containing `2842a0f1` | `dev`, `origin/dev` only |
| Commits on `dev` not in `main` | **5** (`2842a0f1`, `f629fd40`, `06c90ed3`, `11de2667`, `a02534bc`) |

**Important discrepancy vs prompt assumption:** Local `dev` is **up to date with `origin/dev`**. The Option A work **has been pushed to the remote `dev` branch**. It has **not** been merged to `main` or `origin/main`.

### Local Docker DB state

| Check | Result |
|-------|--------|
| Migration `2026_08_20_120000_add_referral_background_columns_to_injuries_table` | **Ran**, batch **[4]** ✅ |
| All 8 `injuries` columns present | ✅ |

**Column names on `injuries` (not the same as `patients`):**

- `referred_by_dr`
- `date_of_referral`
- `chief_complaint`
- `past_medical_history`
- `general_health_status`
- `activities_personal`
- `activities_work`
- `activities_devices`

**Patient-level equivalents (`patients` table, unchanged schema):**

| Patient column | Injury column (Option A) |
|----------------|--------------------------|
| `reffered_by` | `referred_by_dr` |
| `referred_date` | `date_of_referral` |
| `note` | `chief_complaint` |
| `pmh` | `past_medical_history` |
| `general_health_status` | `general_health_status` |
| `activities_personal` | `activities_personal` |
| `activities_work` | `activities_work` |
| `activities_devices` | `activities_devices` |

**Local data in case-scoped columns (24 total injuries):**

| Column | Non-null rows |
|--------|---------------|
| `referred_by_dr` | 3 |
| `date_of_referral` | 2 |
| `chief_complaint` | 2 |
| `past_medical_history` | 0 |
| `general_health_status` | 0 |
| `activities_personal` | 1 |
| `activities_work` | 0 |
| `activities_devices` | 0 |

Likely demo/seed or manual test data — not production.

### Staging / production

- No SSH session, no `.env.production` usage, and no remote migration commands were run in this task.
- Only `.env.production.example` exists locally; no safe read-only production `migrate:status` access from this environment.
- **Production/staging migration state must be verified by you via SSH** if needed. Given `origin/main` does not contain `2842a0f1`, production should not have the injuries migration unless deployed from a non-`main` branch manually.

---

## Phase 1 — Current Implementation (Option A live locally)

### Case-scoped infrastructure (present, wired to UI today)

| Artifact | Status |
|----------|--------|
| Migration `2026_08_20_120000_add_referral_background_columns_to_injuries_table.php` | Present, ran locally |
| `UpdateCaseReferralBackgroundAction` | Present |
| `UpdateCaseReferralBackgroundData` DTO | Present |
| `CaseReferralBackfillService` + `ICaseReferralBackfillService` | Present |
| `BackfillCaseReferralDataCommand` (`theralink:backfill-case-referral-data`) | Present |
| `Injury` model fillable + encrypted casts for 8 columns | Present |
| `InjuryService::updateReferralBackground()` | Present |
| `InjuryRepository` update path | Present |
| Unit test `UpdateCaseReferralBackgroundActionTest` | Present |
| Feature test `BackfillCaseReferralDataCommandTest` | Present |

### Case Details UI (currently case-scoped — Option A)

**Page:** `PatientCaseDetail.php`  
**Blade:** `cases/detail.blade.php`  
**Modal:** `edit-case-referral-background-modal.blade.php`

- Collapsible **Referral & Background** section with three display blocks: **Referral**, **Reason for Referral**, **Activities**.
- Section subtitle currently reads: *"Case-specific referral context and activity limits"* — implies per-case data (incorrect under Option B).
- **Read path:** `$case->referred_by_dr`, `$case->chief_complaint`, `$case->activities_*`, etc.
- **Write path:** `saveCaseReferralBackground()` → `UpdateCaseReferralBackgroundAction` → `InjuryService::updateReferralBackground()` → `injuries` table.
- Modal draft persistence key: `modal-edit-referral:{caseId}` (per-case drafts).

### Subjective-info UI (patient-level paths still in PHP, sections removed from Blade)

**Removed from subjective-info in Option A:**

- Referral block (`reffered_by`, `referred_date`)
- Reason for Referral block (`note`, `pmh`, `general_health_status`)
- Activities block (`activities_personal`, `activities_work`, `activities_devices`)

**Still on subjective-info:**

- **Insurance & Referral** tab — only **Referral Diagnosis** + **Family history** (patient-level via `saveInsuranceReferralDetails()`).
- Helper copy: *"Patient-level referral fields — These remain shared across all cases for this patient"* (for diagnosis/FH only).

**Patient-level save methods still exist** in `ManagesPatientSubjectiveSections.php` but are **not exposed in subjective-info UI** for Referral/Reason/Activities:

- `saveReferral()` → `UpdatePatientProfileDetailsAction` → `patients` (`reffered_by`, `referred_date`, `note`, `pmh`, `general_health_status`, …)
- `saveActivities()` → `patients` (`activities_*`)

`saveReferral()` is still tested via `PatientProfilePageTest.php` (legacy page), not subjective-info.

### Activities — ambiguous, needs decision

| Layer | Current state |
|-------|---------------|
| DB | Both `patients.activities_*` and `injuries.activities_*` exist |
| Case Details UI | Reads/writes **injuries** (case-scoped) via referral modal |
| Subjective-info UI | **Removed** — no Activities block |
| `saveActivities()` | Still writes **patients** — no UI caller on subjective-info |

### Exports (currently case-scoped for referral/activities)

All pull from **`injuries`** columns:

- `resources/views/exports/patient-record.blade.php`
- `resources/views/exports/patient-case-report.blade.php`
- `resources/views/exports/case-report.blade.php`
- `resources/views/exports/therapist-export-case-report.blade.php`
- `app/Domains/Exports/Actions/GenerateTherapistExportAction.php`

`GenerateTherapistExportActionTest` asserts case-scoped export fields.

### Tests reflecting Option A

- `PatientProfileSectionSaveTest.php` — no `saveReferral` / `saveActivities` tests; `saveInsuranceReferralDetails` asserts legacy patient referral fields are **not wiped** when saving diagnosis/FH.
- Case-scoped action/command tests remain for unused-after-pivot code paths.

---

## Option B Pivot — Planned scope (pending confirmation)

### Confirmed direction (Referral + Reason for Referral)

- Case Details display + edit → read/write **`patients`** columns via existing patient save path (`UpdatePatientProfileDetailsAction` → `PatientService::updateProfileAttributes()` → `PatientRepository::updateProfileDetails()`).
- Add visible UI notice: data is shared across all cases for this patient.
- **Do not delete** migration, backfill command, case-scoped Action/Service — leave unused.

### Field mapping for pivot (Case Details ↔ patients)

| UI label | Patient column |
|----------|----------------|
| Referred by Dr. | `reffered_by` |
| Date of referral | `referred_date` |
| Chief Complaint | `note` |
| Past Medical History | `pmh` |
| General Health Status | `general_health_status` |

### Open decisions (STOP — need user input)

1. **Activities:** Keep case-scoped on `injuries` (current UI) **or** revert to patient-level on `patients` (matching Referral/Reason)?
2. **Subjective-info:** Should Referral + Reason for Referral **also** return to subjective-info, or remain **Case Details only** for editing (subjective-info stays as-is)?
3. **Remote push:** Acknowledge work is already on `origin/dev` — pivot will add new local commits only (no push unless you request).

---

## Summary matrix

| Concern | Option A (current) | Option B (target) |
|---------|-------------------|-------------------|
| Referral / Reason storage | `injuries` | `patients` |
| Referral / Reason UI edit | Case Details only | Case Details (+ notice) |
| Activities storage | `injuries` | **TBD** |
| Activities UI | Case Details only | **TBD** |
| Subjective-info Referral/Reason | Removed | **TBD** |
| Case-scoped code/migration | Active | Keep, unused |
| Exports | `injuries` | Revert Referral/Reason to `patients` (+ Activities TBD) |
