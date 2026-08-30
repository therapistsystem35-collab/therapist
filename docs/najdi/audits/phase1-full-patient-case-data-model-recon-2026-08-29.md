# Phase 1 - Full Patient/Case Data Model Recon

Date: 2026-08-29

## Scope and method

This pass was read-only. I traced the patient/chart domain from migrations first, then verified scope and live save/export paths from models, services, Livewire pages, and export actions. Citations below use `file:line`.

## Step 1 - Full table inventory

### Tables confirmed in the patient/case domain

| Table | Migration(s) | Purpose | Scope |
| --- | --- | --- | --- |
| `patients` | `database/migrations/2026_04_29_000002_create_patients_table.php:13`<br>`database/migrations/2026_08_20_000001_add_sleep_pattern_to_patients_table.php:13`<br>`database/migrations/2026_08_07_040001_add_practice_setting_booleans_to_patients_table.php:14` | Patient profile row per therapist relationship; stores referral/background, clinical intake, and relationship-level practice flags. | Patient-scoped |
| `patient_therapist_visits` | `database/migrations/2026_04_29_000003_create_patient_therapist_visits_table.php:13` | Historical patient-therapist relationship/visit pivot. | Patient-scoped |
| `medical_history` | `database/migrations/2026_04_29_000006_create_medical_history_table.php:13` | Patient-level chronic disease/allergy history rows. | Patient-scoped |
| `medication_history` | `database/migrations/2026_04_29_000007_create_medication_history_table.php:13` | Patient-level medication list rows. | Patient-scoped |
| `surgical_history` | `database/migrations/2026_04_29_000008_create_surgical_history_table.php:13` | Patient-level surgery history rows. | Patient-scoped |
| `previous_rehabilation` | `database/migrations/2026_04_29_000009_create_previous_rehabilation_table.php:13` | Patient-level prior rehabilitation history rows. | Patient-scoped |
| `patient_document` | `database/migrations/2026_04_29_000010_create_patient_document_table.php:13` | Patient-level uploaded files/documents. | Patient-scoped |
| `injuries` | `database/migrations/2026_04_29_000013_create_injuries_table.php:13`<br>`database/migrations/2026_08_20_120000_add_referral_background_columns_to_injuries_table.php:13` | Case table; one row per injury/case with diagnosis, case notes, and August referral-background columns. | Case-scoped root |
| `workout_sessions` | `database/migrations/2026_04_29_000016_create_workout_sessions_table.php:14` | Session log rows for a case. | Case-scoped child |
| `session_documents` | `database/migrations/2026_04_29_000017_create_session_documents_table.php:14` | Files attached to a workout session. | Case-scoped child |
| `injury_documents` | `database/migrations/2026_04_29_000018_create_injury_documents_table.php:13` | Files attached directly to a case. | Case-scoped child |
| `injury_lifestyles` | `database/migrations/2026_04_29_000020_create_injury_lifestyles_table.php:14` | Case-level lifestyle assessment rows. | Case-scoped child |
| `injury_psychological` | `database/migrations/2026_04_29_000021_create_injury_psychological_table.php:13` | Case-level psychological assessment rows. | Case-scoped child |
| `session_exercise` | `database/migrations/2026_04_29_000024_create_session_exercise_table.php:14` | Pivot rows for exercises performed in a session, including session-specific notes/metrics. | Case-scoped grandchild |
| `appointment_schedules` | `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:14` | Appointment bookings linked to therapist and optionally patient, case, and resulting session. | Hybrid patient/case-linked |
| `guardian_patients` | `database/migrations/2026_06_18_000001_create_guardian_patients_table.php:13`<br>`database/migrations/2026_08_25_000002_add_revocation_columns_to_guardian_patients_table.php:14` | Guardian access links to a patient record. | Patient-scoped |
| `form_entries` | `database/migrations/2026_04_29_000031_create_form_entries_table.php:13`<br>`database/migrations/2026_07_29_000003_fix_form_entries_assignment_schema.php:14`<br>`database/migrations/2026_07_30_000001_add_is_active_to_form_entries_table.php:13` | Assessment/intake form assignment rows; attached to either a case or a session, while also carrying patient identity. | Mixed case/session-scoped |
| `form_answers` | `database/migrations/2026_04_29_000032_create_form_answers_table.php:13` | Encrypted answer rows belonging to a `form_entries` record. | Inherits parent entry scope |
| `injury_pain_points` | `database/migrations/2026_07_31_000001_create_injury_pain_points_table.php:13`<br>`database/migrations/2026_07_31_000002_drop_view_from_injury_pain_points_table.php:13` | Pain map points for a case. | Case-scoped child |

### Expected-list drift / no-longer-exists findings

| Expected item from prompt | Actual status | Evidence |
| --- | --- | --- |
| `patient_documents` | No table by that name exists; the actual table is singular `patient_document`. | `database/migrations/2026_04_29_000010_create_patient_document_table.php:13`, `app/Domains/Patients/Models/PatientDocument.php:17` |
| `injury_lifestyle` | No table by that singular name exists; the actual table is plural `injury_lifestyles`. | `database/migrations/2026_04_29_000020_create_injury_lifestyles_table.php:14`, `app/Domains/Injuries/Models/InjuryLifestyle.php:31` |
| `injury_physical_assessments` | Existed originally, but was explicitly dropped on 2026-07-30 after being replaced by generic form entries/answers. | `database/migrations/2026_04_29_000019_create_injury_physical_assessments_table.php:13`, `database/migrations/2026_07_30_000002_drop_injury_physical_assessments_table.php:12` |
| `notes` | No dedicated `notes` table exists. "Clinical notes" is a folder/export bucket, not a table. | `app/Filament/Physio/Patients/Support/PatientFolderStore.php:15`, `app/Filament/Physio/Patients/Support/PatientFolderStore.php:40`, `app/Domains/Patients/Actions/ExportPatientRecordAction.php:16`, `resources/views/exports/patient-record.blade.php:716` |

### Additional in-scope tables not in the prompt list

| Table | Why it belongs in scope | Evidence |
| --- | --- | --- |
| `appointment_schedules` | The schema carries both `patient_id` and `injury_id`, and patient deletion accounting treats it as patient clinical data. | `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:17`, `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:19`, `app/Domains/Patients/Repositories/PatientRepository.php:926` |
| `form_entries` | Stores per-case or per-session assessment/intake assignment records tied to `patient_user_id`. | `database/migrations/2026_04_29_000031_create_form_entries_table.php:16`, `database/migrations/2026_04_29_000031_create_form_entries_table.php:17`, `database/migrations/2026_04_29_000031_create_form_entries_table.php:18` |
| `form_answers` | Stores the encrypted values for those patient/case/session form entries. | `database/migrations/2026_04_29_000032_create_form_answers_table.php:15`, `app/Domains/Templates/Models/FormAnswer.php:15` |
| `injury_pain_points` | Stores case-level pain map data surfaced in case detail and exports. | `database/migrations/2026_07_31_000001_create_injury_pain_points_table.php:15`, `app/Domains/Injuries/Services/PainMapService.php:24` |

### Explicitly out of scope

- `sessions` is the framework auth-session table, not patient chart data, even though it has a nullable `user_id`. Evidence: `database/migrations/2026_05_04_131500_create_sessions_table.php:17`.
- `templates` and `template_fields` were not inventoried as chart-data tables because they define reusable form structure; the patient-specific stored data lives in `form_entries` and `form_answers`. Evidence: `app/Domains/Templates/Models/FormEntry.php:48`, `app/Domains/Templates/Models/FormAnswer.php:28`.
- `monthly_neglected_cases_report_deliveries` and `account_activation_tokens` touch patients operationally, but they are reporting/access workflow tables rather than chart/case content. Evidence: `database/migrations/2026_07_22_000005_create_monthly_neglected_cases_report_deliveries_table.php:13`, `app/Domains/PatientPortal/Models/AccountActivationToken.php:11`.

## Step 2 - Scope classification with actual keys

| Table | Actual FK(s) used | Classification | Why |
| --- | --- | --- | --- |
| `patients` | `user_id -> users.id`, `therapist_id -> users.id` | Patient-scoped | One patient-profile row per therapist relationship; neighboring referral fields live here. `Patient` also fans out to patient-level history/document tables by `user_id`. `database/migrations/2026_04_29_000002_create_patients_table.php:15`, `database/migrations/2026_04_29_000002_create_patients_table.php:16`, `app/Domains/Patients/Models/Patient.php:111` |
| `patient_therapist_visits` | `patient_id -> patients.id`, `therapist_id -> users.id` | Patient-scoped | Relationship metadata around the patient row, not around a case. `database/migrations/2026_04_29_000003_create_patient_therapist_visits_table.php:15`, `database/migrations/2026_04_29_000003_create_patient_therapist_visits_table.php:16` |
| `medical_history` | `user_id -> users.id` | Patient-scoped | Tied to the patient's identity user, and modeled back to `Patient` through `user_id`. `database/migrations/2026_04_29_000006_create_medical_history_table.php:15`, `app/Domains/Patients/Models/MedicalHistory.php:47` |
| `medication_history` | `user_id -> users.id` | Patient-scoped | Same patient-identity pattern as the other history tables. `database/migrations/2026_04_29_000007_create_medication_history_table.php:15`, `app/Domains/Patients/Models/MedicationHistory.php:46` |
| `surgical_history` | `user_id -> users.id` | Patient-scoped | Same patient-identity pattern as the other history tables. `database/migrations/2026_04_29_000008_create_surgical_history_table.php:15`, `app/Domains/Patients/Models/SurgicalHistory.php:47` |
| `previous_rehabilation` | `user_id -> users.id` | Patient-scoped | Same patient-identity pattern as the other history tables. `database/migrations/2026_04_29_000009_create_previous_rehabilation_table.php:15`, `app/Domains/Patients/Models/PreviousRehabilation.php:45` |
| `patient_document` | `user_id -> users.id`, `uploaded_by -> users.id` | Patient-scoped | Documents belong to the patient identity user, not a case. `database/migrations/2026_04_29_000010_create_patient_document_table.php:15`, `database/migrations/2026_04_29_000010_create_patient_document_table.php:23`, `app/Domains/Patients/Models/PatientDocument.php:56` |
| `injuries` | `user_id -> users.id`, `therapist_id -> users.id` | Case-scoped root | This is the case table; the row itself is the case, even though patient identity is stored via `user_id` instead of `patient_id`. `database/migrations/2026_04_29_000013_create_injuries_table.php:15`, `app/Domains/Injuries/Models/Injury.php:76` |
| `workout_sessions` | `injury_id -> injuries.id`, `therapist_id -> users.id` | Case-scoped child | Sessions hang directly off a case. `database/migrations/2026_04_29_000016_create_workout_sessions_table.php:16`, `app/Domains/Sessions/Models/WorkoutSession.php:48` |
| `session_documents` | `session_id -> workout_sessions.id`, `uploaded_by -> users.id` | Case-scoped child | Session child, therefore case child through `workout_sessions.injury_id`. `database/migrations/2026_04_29_000017_create_session_documents_table.php:16`, `app/Domains/Sessions/Models/SessionDocument.php:22` |
| `injury_documents` | `injury_id -> injuries.id`, `uploaded_by -> users.id` | Case-scoped child | Documents attach directly to a case. `database/migrations/2026_04_29_000018_create_injury_documents_table.php:15`, `app/Domains/Injuries/Models/InjuryDocument.php:58` |
| `injury_lifestyles` | `injury_id -> injuries.id` | Case-scoped child | Lifestyle rows belong to a case. `database/migrations/2026_04_29_000020_create_injury_lifestyles_table.php:16`, `app/Domains/Injuries/Models/InjuryLifestyle.php:31` |
| `injury_psychological` | `injury_id -> injuries.id` | Case-scoped child | Psychological rows belong to a case. `database/migrations/2026_04_29_000021_create_injury_psychological_table.php:15`, `app/Domains/Injuries/Models/InjuryPsychological.php:34` |
| `session_exercise` | `session_id -> workout_sessions.id`, `exercise_id -> exercise.id` | Case-scoped grandchild | Exercise performance rows belong to a session, which belongs to a case. `database/migrations/2026_04_29_000024_create_session_exercise_table.php:16`, `app/Domains/Sessions/Models/SessionExercise.php:44` |
| `appointment_schedules` | `patient_id -> patients.id` nullable, `injury_id -> injuries.id` nullable, `workout_session_id -> workout_sessions.id` nullable, `therapist_id -> users.id` | Hybrid patient/case-linked | Not purely patient- or case-scoped: a booking can point at a patient, a case, a session, or a guest name. `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:16`, `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:17`, `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:19`, `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:26` |
| `guardian_patients` | `guardian_user_id -> users.id`, `patient_id -> patients.id`, `revoked_by_user_id -> users.id` nullable | Patient-scoped | Access-control metadata around the patient row. `database/migrations/2026_06_18_000001_create_guardian_patients_table.php:15`, `database/migrations/2026_06_18_000001_create_guardian_patients_table.php:16`, `database/migrations/2026_08_25_000002_add_revocation_columns_to_guardian_patients_table.php:16` |
| `form_entries` | `patient_user_id -> users.id` nullable, `injury_id -> injuries.id` nullable, `session_id -> workout_sessions.id` nullable, `therapist_id -> users.id` nullable | Mixed case/session-scoped | The row always carries patient identity, but the actual chart context is either case (`injury_id`) or session (`session_id`). Case and session assignment code sets one or the other, never both. `database/migrations/2026_04_29_000031_create_form_entries_table.php:16`, `database/migrations/2026_04_29_000031_create_form_entries_table.php:17`, `database/migrations/2026_04_29_000031_create_form_entries_table.php:18`, `app/Domains/Templates/Repositories/FormEntryRepository.php:58`, `app/Domains/Templates/Services/FormEntryService.php:78`, `app/Domains/Templates/Services/FormEntryService.php:113` |
| `form_answers` | `form_entry_id -> form_entries.id`, `template_field_id -> template_fields.id` | Inherits parent entry scope | Answers do not establish patient/case scope themselves; they inherit from the parent form entry. `database/migrations/2026_04_29_000032_create_form_answers_table.php:15`, `app/Domains/Templates/Models/FormAnswer.php:28` |
| `injury_pain_points` | `injury_id -> injuries.id` | Case-scoped child | Pain map points attach directly to a case. `database/migrations/2026_07_31_000001_create_injury_pain_points_table.php:15`, `app/Domains/Injuries/Models/PainPoint.php:32` |
| `injury_physical_assessments` | `injury_id -> injuries.id` | Historical case-scoped table, now dropped | It was case-scoped when created, but the live schema dropped it and replaced it with form entries/answers. `database/migrations/2026_04_29_000019_create_injury_physical_assessments_table.php:15`, `database/migrations/2026_07_30_000002_drop_injury_physical_assessments_table.php:12` |

## Step 3 - Other patient-vs-case duplication patterns

This section excludes the already-known patient-level referral vs case-level activities split, and excludes the August `injuries` referral-background columns as requested.

### 1. Free-text note buckets exist at patient, case, and session levels

- Patient-level note fields exist on `patients`: `note` and `clinical_note`. Evidence: `database/migrations/2026_04_29_000002_create_patients_table.php:42`, `database/migrations/2026_04_29_000002_create_patients_table.php:43`, `app/Domains/Patients/Models/Patient.php:44`, `app/Domains/Patients/Models/Patient.php:45`.
- Case-level note field exists on `injuries`: `notes`. Evidence: `database/migrations/2026_04_29_000013_create_injuries_table.php:27`, `app/Domains/Injuries/Models/Injury.php:46`.
- Session-level note field exists on `workout_sessions`: `notes`; session exercise rows also add their own `notes`. Evidence: `database/migrations/2026_04_29_000016_create_workout_sessions_table.php:23`, `database/migrations/2026_04_29_000024_create_session_exercise_table.php:23`, `app/Domains/Sessions/Models/WorkoutSession.php:33`, `app/Domains/Sessions/Models/SessionExercise.php:31`.
- Save paths are split the same way: patient clinical intake persists `clinical_note` on `patients`, case edit persists `notes` on `injuries`, and session edit persists `notes` on `workout_sessions`. Evidence: `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:804`, `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:814`, `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:705`, `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:713`, `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php:463`, `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php:469`.
- The "Clinical notes & assessment forms" export bucket is not a dedicated table; it aggregates patient `note` plus `form_entries`/`form_answers`, while case/session notes appear elsewhere in the case sections. Evidence: `resources/views/exports/patient-record.blade.php:719`, `resources/views/exports/patient-record.blade.php:720`, `resources/views/exports/patient-record.blade.php:726`, `resources/views/exports/patient-record.blade.php:527`, `resources/views/exports/patient-record.blade.php:557`.

Assessment: this is not as exact a duplication as Referral/Activities, but it is another multi-scope note pattern that could create ambiguity about where a therapist should record a free-text observation.

### 2. Sleep/activity context is split between patient profile and case lifestyle rows

- Patient profile stores `sleep_pattern` plus `activities_personal`, `activities_work`, and `activities_devices`. Evidence: `database/migrations/2026_08_20_000001_add_sleep_pattern_to_patients_table.php:14`, `database/migrations/2026_04_29_000002_create_patients_table.php:31`, `database/migrations/2026_04_29_000002_create_patients_table.php:32`, `database/migrations/2026_04_29_000002_create_patients_table.php:33`.
- Case lifestyle rows store `physical_activities_level`, `work_type`, and `sleep_quality`. Evidence: `database/migrations/2026_04_29_000020_create_injury_lifestyles_table.php:17`, `database/migrations/2026_04_29_000020_create_injury_lifestyles_table.php:18`, `database/migrations/2026_04_29_000020_create_injury_lifestyles_table.php:19`.
- Patient-side save paths are live today through `PatientService` and patient-profile section allow-lists. Evidence: `app/Domains/Patients/Support/PatientProfileSectionAttributes.php:16`, `app/Domains/Patients/Services/PatientService.php:311`, `app/Domains/Patients/Services/PatientService.php:312`, `app/Domains/Patients/Services/PatientService.php:313`, `app/Domains/Patients/Services/PatientService.php:439`.
- I did not find a parallel active save path for `injury_lifestyles`; current references are model/export/encryption only. Evidence: `app/Domains/Injuries/Models/InjuryLifestyle.php:13`, `resources/views/exports/patient-record.blade.php:648`, `app/Console/Commands/EncryptExistingPatientData.php:50`.

Assessment: this is a weaker overlap than Referral/Activities because the column shapes differ, but both layers record sleep/activity/work context. It is worth keeping in mind if future intake fields touch lifestyle rather than referral.

### 3. Physical assessment moved from a dedicated case table into generic case/session form tables

- The former dedicated case table `injury_physical_assessments` stored pain level, ROM, strength, medications-for-problem, and other exam fields. Evidence: `database/migrations/2026_04_29_000019_create_injury_physical_assessments_table.php:15`.
- That table was later dropped with an explicit note that it was replaced by seeded system templates rendered through `form_entries` and `form_answers`. Evidence: `database/migrations/2026_07_30_000002_drop_injury_physical_assessments_table.php:12`.
- The live form system can attach entries either to a case or to a session while also carrying `patient_user_id`. Evidence: `app/Domains/Templates/Services/FormEntryService.php:54`, `app/Domains/Templates/Services/FormEntryService.php:89`, `app/Domains/Templates/Repositories/FormEntryRepository.php:16`, `app/Domains/Templates/Repositories/FormEntryRepository.php:27`.

Assessment: this is not a current patient-vs-case duplicate pair, but it is important drift in the assessment area because older documentation that points to `injury_physical_assessments` is stale.

## Step 4 - Recommendation for the new medication field

Recommendation: place the new referral-context medication field on `patients`, not on `injuries`.

Why:

- The neighboring referral fields that the new field is meant to sit beside are still patient-scoped on `patients`: `reffered_by`, `referred_date`, `note` (chief complaint), `pmh`, `family_history`, `general_health_status`, and `diagnosis` all live on `patients`. Evidence: `database/migrations/2026_04_29_000002_create_patients_table.php:28`, `database/migrations/2026_04_29_000002_create_patients_table.php:30`, `database/migrations/2026_04_29_000002_create_patients_table.php:38`, `database/migrations/2026_04_29_000002_create_patients_table.php:39`, `database/migrations/2026_04_29_000002_create_patients_table.php:40`, `database/migrations/2026_04_29_000002_create_patients_table.php:42`.
- The live referral save path in case detail still writes those fields back to `patients`, not to `injuries`. Evidence: `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:813`, `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:816`, `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:821`, `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:822`, `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:995`.
- The patient-profile section allow-list defines referral as a patient-table section. Evidence: `app/Domains/Patients/Support/PatientProfileSectionAttributes.php:41`.
- Exports still present referral/background as patient-level while activities are rendered from the case. Evidence: `resources/views/exports/therapist-export-case-report.blade.php:191`, `resources/views/exports/therapist-export-case-report.blade.php:209`, `resources/views/exports/patient-case-report.blade.php:177`, `resources/views/exports/patient-case-report.blade.php:183`.
- The August `injuries` referral-background columns are real schema but belong to a separate case-level save path (`updateReferralBackground`) and were backfilled from `patients`; that makes them additive drift, not the established home of the current referral card. Evidence: `database/migrations/2026_08_20_120000_add_referral_background_columns_to_injuries_table.php:14`, `app/Domains/Injuries/Services/InjuryService.php:145`, `app/Domains/Injuries/Services/CaseReferralBackfillService.php:142`.
- There is already a dedicated patient-level medication table keyed by `user_id` (`medication_history`), which further reinforces that medication context in this codebase currently lives at patient scope unless there is an explicit case reason otherwise. Evidence: `database/migrations/2026_04_29_000007_create_medication_history_table.php:15`, `app/Domains/Patients/Models/MedicationHistory.php:46`.

Conclusion: if the new field is truly "referral-context medication" and is intended to sit beside `general_health_status` in the current Referral section, the least-surprising and most internally consistent placement is `patients`. Putting it on `injuries` would break from the actual scope of the neighboring fields and would deepen the already-existing patient-vs-case referral split instead of matching the live schema and save path.

## Verification notes

- Every inventoried table above is backed by a cited migration file.
- Every scope callout above is based on the actual foreign key columns in migrations/models, not table-name guesswork.
- This report intentionally stops here; no schema or code changes were made.
- `git status` in this repository was already dirty before this pass, so the repository does not show "only the new report file added" globally. The only file added by this pass is this report.
