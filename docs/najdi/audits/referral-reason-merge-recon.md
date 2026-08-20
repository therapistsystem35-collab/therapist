# Referral + Reason for Referral merge — Phase 1 recon

Date: 2026-08-21  
Scope: Read-only recon of the Case Detail "Referral & Background" panel. No application code was changed.  
Page: `physio-dashboard/patients/case` (`PatientCaseDetail`)

---

## Executive summary

The two **edit** flows are already one form and one save. Both pencil icons on Case Detail open the same modal (`edit-case-referral-modal.blade.php`) and persist through the same Livewire method (`saveCaseReferral()` → `UpdatePatientProfileDetailsAction::executeAttributes()` → `patients` columns).

What still looks like two forms is **display only**:

- Two stacked cards (Referral vs Reason for Referral)
- Two independent eye/view buttons that open the shared Alpine text preview with different titles and bodies

**Activities is a genuine separate concern.** It has its own card, modal, Livewire methods, and storage (`injuries.activities_*`). Leave it untouched.

**Storage is not split across domains for Referral vs Reason.** Both live on `patients`. (Dormant Option A columns still exist on `injuries` from the earlier case-scope experiment; Case Detail referral save does not write them.)

Phase 2 should be a **Blade/UI merge of the two cards + one combined view preview**, reusing the existing modal and Action. A new Action is not required unless you want audit logging added (see §6).

---

## 1. Components

### Page / panel

| Piece | Path |
|---|---|
| Livewire page | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` |
| Blade | `resources/views/filament/physio/patients/cases/detail.blade.php` |
| Alpine open helpers | same Blade, `@script` `physioCaseDetailPage()` |
| Preview modal (eye icon) | `resources/views/filament/physio/patients/partials/case-text-preview-modal.blade.php` |

Panel heading: **Referral & Background**  
Subtitle (expanded): *"Referral details (shared across cases) and activity limits (specific to this case)"*

### Referral card (display)

- Blade: `detail.blade.php` ~698–728
- Label: **Referral**
- Hint already on this card: *"Referral and reason for referral apply to this patient across all cases."*
- Pencil: `x-on:click="openEditCaseReferralModal()"` (hidden when case is closed)
- Eye: `openCaseTextPreview('Referral', $referralDisplay)`

Display source (`$referralDisplay`):

- `patients.reffered_by` → `"Referred by Dr.: …"`
- `patients.referred_date` → `"Date of referral: M d, Y"`

### Reason for Referral card (display)

- Blade: `detail.blade.php` ~730–757
- Label: **Reason for Referral**
- Pencil: **same** `openEditCaseReferralModal()` as Referral
- Eye: `openCaseTextPreview('Reason for Referral', $reasonDisplay)` (separate preview payload)

Display source (`$reasonDisplay`):

- `patients.note` → `"Chief Complaint:\n…"`
- `patients.pmh` → `"Past Medical History:\n…"`
- `patients.general_health_status` → `"General Health Status:\n…"`

### Shared edit modal (already combined)

- Partial: `resources/views/filament/physio/patients/partials/edit-case-referral-modal.blade.php`
- Included once: `detail.blade.php:1224`
- Title: **Edit Referral**
- Subtitle: *"Referral and reason for referral apply to this patient across all cases."*
- Two `tm-section`s in one form: **Referral** (referred by + date) then **Reason for referral** (CC / PMH / GHS)
- Submit: `$wire.saveCaseReferral()`
- Draft key: `modal-edit-referral:${patientId}` (patient-scoped, correct for shared data)

### Activities card (leave untouched)

- Blade: `detail.blade.php` ~759–786
- Pencil: `openEditCaseActivitiesModal()`
- Eye: `openCaseTextPreview('Activities', $activitiesDisplay)`
- Modal: `resources/views/filament/physio/patients/partials/edit-case-activities-modal.blade.php`
- Livewire: `openEditCaseActivities()` / `saveCaseActivities()` / `resetEditCaseActivities()`
- Persistence: `UpdateCaseReferralBackgroundAction` writing **only** `injuries.activities_*` (referral columns on the injury are passed through unchanged)
- Draft key: `modal-edit-activities:${caseId}` (case-scoped)

Confirmed separate: different model, different Action, different modal, different Alpine flags.

### Dead leftover (not wired)

`resources/views/filament/physio/patients/partials/edit-case-referral-background-modal.blade.php` is the old Option A combined modal (Referral + Reason + Activities, `injuries` field names, `$wire.saveCaseReferralBackground()`). **Nothing includes it.** `saveCaseReferralBackground()` no longer exists on `PatientCaseDetail`. Optional cleanup later; not required for this merge.

---

## 2. Data model

Both Referral and Reason for Referral already live on **`patients`**. Merging UI does **not** require merging storage across models.

| UI label | Livewire property | Table.column | Encrypted? |
|---|---|---|---|
| Referred by Dr. | `caseReferralEdit_reffered_by` | `patients.reffered_by` | No (plain string; **intentional typo — do not rename**) |
| Date of referral | `caseReferralEdit_referred_date` | `patients.referred_date` | No (`date` cast) |
| Chief Complaint | `caseReferralEdit_note` | `patients.note` | **Yes** (`encrypted`) |
| Past Medical History | `caseReferralEdit_pmh` | `patients.pmh` | **Yes** (`encrypted`) |
| General Health Status | `caseReferralEdit_general_health_status` | `patients.general_health_status` | **No** (fillable, not in `Patient` casts) |

Allow-list used by Case Detail save: `PatientProfileSectionAttributes::REFERRAL_REASON`  
(`reffered_by`, `referred_date`, `note`, `pmh`, `general_health_status`)

Intentionally **not** on this Case Detail form (stay on subjective-info Insurance & Referral tab):

- `patients.diagnosis` (Referral Diagnosis)
- `patients.family_history` (FH)

### Dormant injury columns (Option A leftover)

Migration `2026_08_20_120000_add_referral_background_columns_to_injuries_table` added parallel columns on `injuries`. Case Detail **referral save does not write them** (`PatientCaseDetailReferralSaveTest` asserts they stay stale). Encrypted on `Injury`: `chief_complaint`, `past_medical_history`, `general_health_status`, `activities_*`. `referred_by_dr` is not encrypted.

Activities **does** still use `injuries.activities_*`.

### Audit logging today

| Path | Audit? | LogRedactor? |
|---|---|---|
| `saveCaseReferral()` → `UpdatePatientProfileDetailsAction::executeAttributes()` → `PatientService::updateProfileAttributes()` | **No** for these fields. That method only audits practice-setting (`is_clinic_patient` / `is_private_patient`) changes. | Not used on this path. |
| `saveCaseActivities()` → `UpdateCaseReferralBackgroundAction` | **Yes** — event `injury.referral_background_updated`. PHI values go through `LogRedactor::maskSensitiveSubstrings()` in `masked_summary`. | Yes |

`EncryptExistingPatientData` encrypts `note` and `pmh` on `Patient`, not `reffered_by` or `general_health_status`.

---

## 3. Current edit flow (already unified)

```
Pencil (either card)
  → Alpine openEditCaseReferralModal()
  → $wire.openEditCaseReferral()
      authorize via assertCaseOpenForMutation()
      fillCaseReferralFieldsFromPatient()
  → edit-case-referral-modal (both field groups)
  → $wire.saveCaseReferral()
      assertCaseOpenForMutation()
      authorize('update', $patient)   // PatientPolicy — therapist owns patient
      validate(UpdatePhysioPatientProfileRequest::caseDetailReferralRules())
      UpdatePatientProfileDetailsAction::executeAttributes(
          PatientProfileSectionAttributes::onlyAllowed([
              reffered_by, referred_date, note, pmh, general_health_status
          ])
      )
      → PatientService::updateProfileAttributes()
      → PatientRepository::updateProfileDetails()   // $patient->update() — single Eloquent update
      dispatch close-edit-case-referral-modal
      toast "Referral updated."
```

**Not two Actions.** There is no separate "save reason for referral" method.

### Validation (already per-field, already combined)

`UpdatePhysioPatientProfileRequest::caseDetailReferralRules()`:

| Key | Rules |
|---|---|
| `caseReferralEdit_reffered_by` | nullable, string, max:255 |
| `caseReferralEdit_referred_date` | nullable, date, before_or_equal:today |
| `caseReferralEdit_note` | nullable, string, max:5000 |
| `caseReferralEdit_pmh` | nullable, string, max:5000 |
| `caseReferralEdit_general_health_status` | nullable, string, max:5000 |

HTML mirrors: `maxlength="255"` / `5000`, date `max="{{ now()->toDateString() }}"`. No field is required.

`messages()` has no dedicated copy for these `caseReferralEdit_*` keys; Laravel defaults apply.

Closed-case: both pencils hidden; `saveCaseReferral()` short-circuits without persist (`ClosedCaseReadOnlyTest`).

---

## 4. Reuse elsewhere

| Location | Referral / Reason UI? | Persist path | Merge impact |
|---|---|---|---|
| Case Detail (this page) | Yes — two cards, one modal | `saveCaseReferral()` | **In scope** |
| Subjective-info Insurance & Referral tab | **No** CC/PMH/GHS/referred-by UI. Only FH + Referral Diagnosis | `saveInsuranceReferralDetails()` writes `diagnosis` + `family_history` only | **Out of scope.** Test already asserts it does not wipe `reffered_by` / `note` / `pmh` / GHS. |
| `ManagesPatientSubjectiveSections::saveReferral()` | **No Blade caller.** Livewire method still exists | `UpdatePatientProfileDetailsAction` with full `REFERRAL` allow-list (includes diagnosis + FH) | **Out of scope.** Still hit by `PatientProfilePageTest` / `Batch1ValidationFixesTest` as a leftover API. Do not change unless asked. |
| Patient Profile page (`PatientProfile.php`) | No referral fields | — | None |
| Patient portal Case Detail | No referral fields | — | None |
| PDF / therapist exports | Read `patients.reffered_by`, `referred_date`, `note`, `pmh`, `general_health_status` | Read-only | **Out of scope.** Display merge does not change columns. |
| `edit-case-referral-modal` include | Only Case Detail | — | Safe to restyle/title; no other include |

Merging the Case Detail **cards** will not break other screens. Do not retarget subjective-info `saveReferral()` as part of this work.

---

## 5. Eye / view behavior

Shared Alpine preview (`openCaseTextPreview(title, body)` + `case-text-preview-modal`):

- Generic read-only overlay (also used by Notes, Discharge summary, Activities)
- Title + preformatted body; empty-state class is incomplete for referral copy (`is-empty` only checks `'—'`, `'No notes'`, or blank — **not** `'No referral details'` / `'No referral reason details'`). Pre-existing; only worth fixing if the merged empty string is added to that check.

Today:

| Eye | Title | Body |
|---|---|---|
| Referral | `Referral` | referred-by + date, or `'No referral details'` |
| Reason | `Reason for Referral` | CC / PMH / GHS blocks, or `'No referral reason details'` |

**Recommendation:** yes — one eye should show both groups in one preview (same concatenation order as the card body: Referral lines, then Reason blocks). Activities stays on its own eye.

---

## 6. Complications / non-blockers

| Topic | Finding | Phase 2 implication |
|---|---|---|
| Different models? | **No** for Referral vs Reason. Both `patients`. Activities is `injuries`. | UI merge is storage-safe. Do not fold Activities into the referral Action. |
| Different permissions? | **No.** Same `PatientPolicy::update` + closed-case guard. Activities uses case-open guard + page ownership, no extra field-level policy. | Cards can share one edit/view pair. |
| Different visibility? | **No** patient-portal split. Neither card is portal-visible. | Visual merge is OK. |
| Validation mismatch? | Same nullable/string/max family; date has an extra `before_or_equal:today`. | Keep existing rules as-is. |
| Encryption mismatch | `note`/`pmh` encrypted; `reffered_by` and `general_health_status` not. | Do not change casts. |
| Audit gap | Patient referral save writes **no** `AuditLogService` row. Activities does. | **Preserve current behavior** (do not invent a new audit event unless you ask). Adding one would be new product behavior, not a merge requirement. |
| Diagnosis / FH | Still patient-level, edited on subjective-info, not in this modal | Keep them out of the Case Detail form. |
| Duplicate pencils | Two icons, one modal — UX smell, not two backends | Merge cards so there is one pencil. |
| Grid layout | `.pcd-case-notes-grid` is 1 col, 2 cols from `sm`. Three blocks wrap (Referral \| Reason, then Activities). After merge: Referral+Reason \| Activities on one `sm+` row. | Likely an improvement; no CSS change required unless you want a full-width referral card. |
| Dead Option A modal | Unincluded Blade still on disk | Optional delete; default **out of scope**. |
| Tests | Combined save + cross-case share already covered. **No** validation-failure tests for `caseReferralEdit_*`. **No** HTML assertion that cards are separate vs merged. View preview is Alpine-only (hard to assert via Livewire). | See proposed tests. |

---

## 7. Existing tests (affected)

`tests/Feature/Filament/Physio/PatientCaseDetailReferralSaveTest.php`

- `saveCaseReferral` writes all five patient fields and does not touch `injuries` referral/activity columns
- `saveCaseActivities` writes only `injuries.activities_*`
- Same patient-level referral text appears on two cases; activities stay case-specific
- Editing referral on case A shows on case B

`tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php` — `saveCaseReferral` is a blocked mutation.

Gaps vs prompt Phase 2 test list:

- No validation-failure case (e.g. `reffered_by` > 255, future `referred_date`, `note` > 5000)
- No assertion of a single combined card / single edit+view pair (today tests `assertSee` the shared-across-cases hint, which currently lives on the Referral card only)

---

## Proposed Phase 2 approach (needs approval)

**Do not create a new Action.** Persistence is already one transactional Eloquent `update()` of both field groups.

1. **Display:** Replace the two `pcd-case-block`s with **one card**. Suggested title: **Referral** (or **Referral & Reason** if you prefer the longer label). Keep the existing shared-across-cases hint. One pencil (`openEditCaseReferralModal()`) and one eye. Concatenate `$referralDisplay` + `$reasonDisplay` in the card body (preserve current empty copy or use a single `'No referral details'`).
2. **View:** One `openCaseTextPreview(...)` whose body is the same concatenated text as the card. Title should match the card. Optionally add the new empty-state string to the preview's `is-empty` class check.
3. **Edit modal:** Keep `edit-case-referral-modal.blade.php` as-is (already both sections, one save). Optional copy tweak only: title **"Edit Referral"** is already accurate if the card is named Referral.
4. **Persistence:** No change to `saveCaseReferral()`, DTO/Action, allow-list, validation, encryption, or `reffered_by` spelling. No new audit event.
5. **Activities:** No changes.
6. **Other call sites:** Leave subjective-info diagnosis/FH and leftover `saveReferral()` alone.
7. **Dead modal:** Do **not** delete `edit-case-referral-background-modal.blade.php` unless you explicitly include that cleanup.
8. **Tests (affected files only):**
   - Extend `PatientCaseDetailReferralSaveTest` with: validation fail on either group (overlong `reffered_by` and overlong `note`); HTML sees one "Edit referral" control (or no duplicate "Edit reason for referral" button); still sees Activities separately.
   - Keep existing combined-save and cross-case tests.
   - Livewire cannot easily assert the Alpine preview payload; card body `assertSee` of both referred-by and chief complaint in the rendered HTML is the practical stand-in.

### Visual-separate alternative (not recommended)

Keep two cards but one shared pencil — that is **today's** state and is what feels like two forms. There is no permission/visibility reason to keep them visually split.

---

## STOP — Phase 1 gate

No application code was written. Waiting for explicit approval of:

- UI merge into **one card + one eye + existing combined edit modal**
- **No new Action**
- Activities untouched
- No audit-log addition
- Subjective-info / exports / dead Option A modal out of scope
)
