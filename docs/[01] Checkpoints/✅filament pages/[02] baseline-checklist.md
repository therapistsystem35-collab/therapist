# Fat Filament pages — Phase 0 baseline checklist

**Date:** 2026-09-12  
**Plan:** `[01] phased-fat-pages-plan.md`  
**Purpose:** Freeze contracts (Livewire methods Blade depends on, cache keys, existing Feature coverage) so Phase 1+ extractions cannot regress silently.

**Status:** Complete (Phase 0)

### Phase 0 verification (2026-09-12)

| Check | Result |
|-------|--------|
| Top-10 baseline checklist | This file |
| Team contract | `[03] team-contract.md` |
| LOC baseline | `[04] loc-baseline.md` |
| New Admin `createNewPatient` Feature tests | Pass (2) |
| `AdminPatientsPageTest` full file | **25 passed** |
| Full Unit+Feature suite | **2205 passed**, 3 skipped, **1 pre-existing fail** (unrelated to Phase 0) |

**Pre-existing fail (not introduced by Phase 0):**  
`ActivationScaffoldingTest` → `NotificationDispatcher` → “it swallows MessageDeliveryException and logs …” — logging/`assertLogged` context matcher (`tests/Pest.php:213`). No Filament fat-page or Admin Patients code was changed for that path. Track outside this plan; do not block Phase 1 on it.

---

## LOC baseline (2026-09-12)

| # | File | LOC |
|---|------|-----|
| 1 | `app/Filament/Physio/Pages/Appointments.php` | 1896 |
| 2 | `app/Filament/Admin/Pages/Therapist/TherapistDetails.php` | 1889 |
| 3 | `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` | 1782 |
| 4 | `app/Filament/Physio/Pages/PatientsList.php` | 1597 |
| 5 | `app/Filament/Physio/Pages/Settings.php` | 1396 |
| 6 | `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` | 1382 |
| 7 | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` | 1327 |
| 8 | `app/Filament/Physio/Pages/Finance/IncomeStatement.php` | 1206 |
| 9 | `app/Filament/Admin/Pages/Patients.php` | 1152 |
| 10 | `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` | 974 |

Also see `[04] loc-baseline.md` for a copy-paste remount note.

---

## Coverage legend

| Tag | Meaning |
|-----|---------|
| **Covered** | Livewire Feature (or strong Action Feature) exercises the extraction-critical path |
| **Partial** | Related coverage; extend before or during the phase that extracts that path |
| **Gap → Phase N** | Explicit ticket: add test in that phase if still missing when work starts |

---

## 1. Physio `PatientsList` (P0 — Phase 1)

| | |
|--|--|
| **Class** | `App\Filament\Physio\Pages\PatientsList` |
| **View** | `resources/views/filament/physio/pages/patients.blade.php` (+ list row/card partials) |
| **Priority** | P0 |

### Blade / Alpine → Livewire methods (critical)

`searchPatient`, `createNewPatient`, `createPatientDirectly`, `resetAddModal`, `applyFilters`, `clearFilters`, `reorderPinned`, `togglePin` (partials), `openAddModal` / `closeAddModal` (page)

### Cache keys

| Key / constant | TTL / notes |
|----------------|-------------|
| `PatientRepository::PATIENT_USER_LIST_KEY` → `system:patients_user_list` | Search user-list cache; forgotten on create/unlink/hard-delete |

### Feature tests (existing)

- `tests/Feature/Filament/Physio/PatientsListPageTest.php` — createNewPatient, createPatientDirectly, addExistingPatient, search states, pins, filters, auth
- `tests/Feature/Domains/Patients/AddPatientSearchMatchingTest.php`
- `tests/Feature/Filament/Physio/PhysioPatientsSplitFilterTest.php`
- `tests/Feature/Domains/Patients/Batch1ValidationFixesTest.php`

### Gap status

| Flow | Status |
|------|--------|
| createNewPatient / createPatientDirectly / addExistingPatient | **Covered** |
| searchPatient state machine | **Covered** |
| `checkPhoneDuplicate` (private) | **Partial** — exercised via create paths; dedicated assertion optional in Phase 1 |

---

## 2. Admin `Patients` (P0 — Phase 1)

| | |
|--|--|
| **Class** | `App\Filament\Admin\Pages\Patients` |
| **View** | `resources/views/filament/admin/pages/patients.blade.php` + `partials/add-patient-modal.blade.php` |
| **Priority** | P0 |

### Blade / Alpine → Livewire methods (critical)

`searchPatient`, `createNewPatient`, `createPatientDirectly`, `resetSearchState`, `resetAddModal`, `closeAddModal`, `applyFilters`, `clearFilters`, `openDeleteModal` / `confirmDelete`, `openHardDeleteModal` / `confirmHardDelete`, `selectAddTherapist`, `selectExistingUser`, `forceCreateState`

### Cache keys

| Key | Notes |
|-----|-------|
| `system:patients_user_list` | Same as Physio; busted on Admin create / hard-delete / unlink |

### Feature tests (existing)

- `tests/Feature/Filament/Admin/AdminPatientsPageTest.php` — createPatientDirectly, guardian, filters, **createNewPatient (added Phase 0)**
- `tests/Feature/Filament/Admin/AdminPatientHardDeleteTest.php`
- `tests/Feature/Filament/Admin/AdminPatientsSplitFilterTest.php`
- `tests/Feature/Domains/Patients/AddPatientSearchMatchingTest.php` (Admin search)
- `tests/Feature/Filament/Admin/AdminPatientSearchRateLimitTest.php`

### Gap status

| Flow | Status |
|------|--------|
| createPatientDirectly | **Covered** |
| createNewPatient (notfound) | **Covered** (Phase 0 added) |
| Link existing via `selectExistingUser` + `createNewPatient` | **Gap → Phase 1** — add Livewire Feature if extraction touches link-existing Admin path |
| Unlink / hard-delete | **Covered** (separate tests) |

---

## 3. `ManagesPatientSubjectiveSections` / `PatientSubjectiveInfo` (P0 — Phase 2)

| | |
|--|--|
| **Concern** | `App\Filament\Physio\Patients\Concerns\ManagesPatientSubjectiveSections` |
| **Page** | `App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo` |
| **View** | `resources/views/filament/physio/patients/folders/subjective-info.blade.php` |
| **Priority** | P0 |

### Blade / Alpine → Livewire methods (critical)

`confirmGuardianHandoffSave`, `cancelGuardianHandoffSave`, `saveOverviewDetails` / `savePortalIdentity` / section saves (`savePatientContact`, `savePatientInfo`, `saveClinicalIntakeDetails`, `saveInsuranceReferralDetails`, `saveReferral`, `saveInsurance`, `saveActivities`, `saveNote`), `cancelPatientInfo`, `resendReportsAccessRequest`, booking panel open (shared booking concern)

### Cache keys

None page-local (identity/handoff are DB + jobs).

### Feature tests (existing)

- `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php` — handoff confirm
- `tests/Feature/Filament/Physio/PatientProfilePageTest.php` — portal locks, `saveOverviewDetails`
- `tests/Feature/Filament/Physio/PatientProfileSectionSaveTest.php`
- `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` / `PatientActivationConfirmTest.php`

### Gap status

| Flow | Status |
|------|--------|
| Guardian handoff confirm / cancel | **Covered** |
| saveOverviewDetails + identity locks | **Covered** |
| Section-by-section saves | **Covered** (section save test) |

---

## 4. Physio `Appointments` (P1 — Phase 3)

| | |
|--|--|
| **Class** | `App\Filament\Physio\Pages\Appointments` |
| **View** | `resources/views/filament/physio/pages/appointments.blade.php` + appointment form/detail partials |
| **Priority** | P1 |

### Blade / Alpine → Livewire methods (critical)

`getCalendarEvents` (JS), `saveAppointmentFromClient`, `submitEditAppointmentFromClient`, `rescheduleFromCalendar`, `resizeFromCalendar`, `changeCalendarView`, `navigatePrev` / `navigateNext` / `goToday`, `openPatientPicker`, toolbar patient select/clear, `deleteAppointment`, detail mutations via concern (`completeAppointment`, `cancelAppointment`, …), `getTodayCount` / week stats (rendered)

### Cache keys (must preserve on extraction)

| Key pattern | TTL | Bust |
|-------------|-----|------|
| `therapist:{tid}:appt_today_count` | 30s | `invalidateCache()` after mutations |
| `therapist:{tid}:appt_remaining_week` | 30s | same |
| `therapist:{tid}:appt_missed_week` | 30s | same |
| `therapist:{tid}:appt_this_week_count` (`AppointmentRepository::thisWeekCountKey`) | repo TTL | same |
| `therapist:{tid}:appt_week_sessions` | forgotten on invalidate | same |
| `therapist:{tid}:appt_week_patients` | forgotten on invalidate | same |
| `therapist:{tid}:appt_week_cancelled` | forgotten on invalidate | same |

### Calendar / UI contracts to freeze

- FullCalendar `extendedProps` shape from `getCalendarEvents` / `mapAppointmentToCalendarEvent`
- Event names used by Alpine for refresh after save/reschedule

### Feature tests (existing)

- `tests/Feature/Filament/Physio/AppointmentsPageTest.php` — save, walk-in resolve, calendar events, reschedule/resize, visit number, stats, location filters (large suite)
- `tests/Feature/Filament/Physio/FormDraftPersistencePhase2Test.php` (saveAppointment)
- `tests/Feature/Domains/Batch4ValidationFixesTest.php`

### Gap status

| Flow | Status |
|------|--------|
| saveAppointment / FromClient | **Covered** |
| getCalendarEvents + reschedule/resize | **Covered** |
| getVisitNumber | **Covered** |
| Stats cache keys exact strings | **Partial** — counts covered; assert key names in Phase 3 when moving to Service |

---

## 5. Admin `TherapistDetails` (P1 — Phase 4)

| | |
|--|--|
| **Class** | `App\Filament\Admin\Pages\Therapist\TherapistDetails` |
| **View** | `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` |
| **Priority** | P1 |

### Blade / Alpine → Livewire methods (critical)

`submitPlanSubscription`, `submitManualDays`, `submitReferralGift`, `submitQuotaLimit` / `removeQuotaLimit`, `updateTherapistData`, `setTherapistActive` / `toggleTherapistActive`, `resendActivationLink`, `confirmExportTherapist`, `refreshExportStatus`, storage quota adjust, WhatsApp period filters (`setWhatsAppPeriod`, `applyWhatsAppDateRange`, `clearWhatsAppDateRange`)

### Cache keys

None page-local for plan assign (export status polled via query).

### Feature tests (existing)

- `tests/Feature/Filament/Admin/TherapistDetailsSubscriptionAssignmentTest.php` — **submitPlanSubscription** happy + unhappy (extra days, limits, custom terms)
- Also: Edit, Toggle, Export, QuotaLimit, Storage, ActivationResend, WhatsAppUsage, Subscriptions list card

### Gap status

| Flow | Status |
|------|--------|
| Plan assign + optional extra days | **Covered** |
| loadTherapist aggregation shape | **Partial** — exercised by mount/assertions across detail tests; dedicated read-model snapshot optional in Phase 4 |

---

## 6. Physio `IncomeStatement` (P2 — Phase 5)

| | |
|--|--|
| **Class** | `App\Filament\Physio\Pages\Finance\IncomeStatement` |
| **View** | `resources/views/filament/physio/pages/finance/income-statement.blade.php` |
| **Priority** | P2 |

### Blade / Alpine → Livewire methods (critical)

`setPeriod`, `applyFilters` / `clearDateRange`, `saveTransaction`, `submitEditTransactionFromClient`, `deleteTransaction`, category CRUD (`saveCategoryForm`, `deleteCustomCategory`, …), `setDisplayCurrency` / `persistDisplayCurrency`, transaction table filters, `loadStatement` (internal)

### Cache keys

None page-local. Chart contract: `finance-charts-updated` / `wire:ignore` canvases.

### Feature tests (existing)

- `tests/Feature/Filament/Physio/IncomeStatementPageTest.php` — extensive (period, create/edit/delete, charts present, dual date scopes, currency)

### Gap status

| Flow | Status |
|------|--------|
| Period report + transactions | **Covered** |

---

## 7. `PatientCaseDetail` (P2 — Phase 6)

| | |
|--|--|
| **Class** | `App\Filament\Physio\Patients\Pages\PatientCaseDetail` |
| **Priority** | P2 |

### Blade / Livewire methods (critical)

`selectSession`, `createSession`, case section saves (`saveCaseInfo`, `saveCaseNotes`, `saveCaseReferral`, `saveCaseActivities`, `saveCaseDischargeSummary`), `closeCase` / `reopenCase` / `deleteCase`, pain map (`savePainMap`, …), `painChartPayload`

### Session panel cache (in-memory Livewire state — not Redis)

| Constant | Value | Behavior |
|----------|-------|----------|
| `SESSION_PREFETCH_RADIUS` | 2 | Prefetch neighbors around selected session |
| `SESSION_CACHE_MAX_PANELS` | 10 | Cap on `$cachedSessionIds` |
| Events | `session-panel-mounted`, `session-deleted`, `session-updated`, `pain-chart-updated`, `session-carousel-scroll-to` | **Do not rename** in Phase 6 |

### Feature tests (existing)

- `PainMapTest`, `PatientCaseDetailReferralSaveTest`, `DischargeSummaryTest`, `ClosedCaseReadOnlyTest`, `PhysicalExamTemplatesFlowTest`, `CaseSessionEmbedTest`, `PatientCaseSessionOrdinalTest`

### Gap status

| Flow | Status |
|------|--------|
| Case section saves / close / pain map | **Covered** (split across files) |
| Prefetch cache eviction | **Partial** — **Gap → Phase 6** if extraction moves cache helpers |

---

## 8. `CaseSessionPanel` (P2 — Phase 6)

| | |
|--|--|
| **Class** | `App\Filament\Physio\Patients\Livewire\CaseSessionPanel` |
| **Priority** | P2 |

### Critical methods

`saveSession`, `saveTreatment`, `deleteSession`, `saveSessionPayment`, exercise CRUD, template assignment hooks

### Feature tests (existing)

- `CaseSessionEmbedTest`, `SessionPaymentQuickEntryTest`, `SessionTemplateFillTest`, `ClosedCaseReadOnlyTest`

### Gap status

| Flow | Status |
|------|--------|
| saveSession / saveTreatment / payment | **Covered** |

---

## 9. `PatientMedicalHistory` (P3 — Phase 7)

| | |
|--|--|
| **Class** | `App\Filament\Physio\Patients\Pages\PatientMedicalHistory` |
| **Priority** | P3 |

### Critical methods

Per-section save/edit/delete/pagination; sleep pattern; documents upload/edit/delete

### Feature tests (existing)

- `PatientMedicalHistoryClinicalSectionsTest`, `PatientMedicalHistoryDocumentsTest`, `PatientMedicalHistorySleepPatternTest`, `PatientMedicalHistoryQueryCountTest`

### Gap status

| Flow | Status |
|------|--------|
| Clinical sections + documents + sleep | **Covered** |

---

## 10. Physio `Settings` (P3 — Phase 8)

| | |
|--|--|
| **Class** | `App\Filament\Physio\Pages\Settings` |
| **Priority** | P3 |

### Critical methods

`saveProfile`, `saveSecurity`, `saveLocation` / `saveLocationFromClient`, `deleteLocation`, `setDefaultLocation`, `saveReminderSettings` / timing / display name, `saveCurrency`, `revokeDevice`

### Feature tests (existing)

- `tests/Feature/Filament/Physio/SettingsPageTest.php`
- Reminder settings also in `AppointmentReminderTest` (Livewire Settings)

### Gap status

| Flow | Status |
|------|--------|
| Profile / location / reminders | **Covered** (SettingsPageTest + reminder Feature) |

---

## P0 / P1 Feature gap summary (Phase 0 decision)

| Priority | Flow | Decision |
|----------|------|----------|
| P0 | Physio create/search/add-existing | Already covered — no new test |
| P0 | Admin createPatientDirectly | Already covered |
| P0 | Admin createNewPatient (notfound) | **Added** in `AdminPatientsPageTest` (Phase 0) |
| P0 | Admin link-existing via createNewPatient | **Ticket → Phase 1** (see plan Phase 1 Tests) |
| P0 | Subjective handoff / overview | Already covered |
| P1 | Appointments save / calendar / visit # | Already covered |
| P1 | TherapistDetails submitPlanSubscription | Already covered |

---

## Related docs in this folder

- `[01] phased-fat-pages-plan.md` — execution phases
- `[03] team-contract.md` — extraction PR rules (plan §1)
- `[04] loc-baseline.md` — LOC snapshot only
