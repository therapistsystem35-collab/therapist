# TheraLink — Migrations & Models Reference

> **73 migrations** in `database/migrations/`. **32 Eloquent models** under `app/Domains/` and `app/Core/`.
> Authoritative schema = state after `php artisan migrate`. This document maps migration files, tables, and models.

---

## Model → table mapping

| Model | Path | Table | Notes |
|-------|------|-------|-------|
| `User` | `app/Domains/Users/Models/User.php` | `users` | Authenticatable; identity fields live here |
| `TherapistProfile` | `app/Domains/Therapists/Models/TherapistProfile.php` | `therapist_profiles` | |
| `Patient` | `app/Domains/Patients/Models/Patient.php` | `patients` | Soft deletes; `therapist_id` → `therapist_profiles` |
| `MedicalHistory` | `app/Domains/Patients/Models/MedicalHistory.php` | `medical_history` | Singular table name |
| `MedicationHistory` | `app/Domains/Patients/Models/MedicationHistory.php` | `medication_history` | |
| `SurgicalHistory` | `app/Domains/Patients/Models/SurgicalHistory.php` | `surgical_history` | |
| `PreviousRehabilation` | `app/Domains/Patients/Models/PreviousRehabilation.php` | `previous_rehabilation` | Typo preserved in DB |
| `PatientDocument` | `app/Domains/Patients/Models/PatientDocument.php` | `patient_document` | Singular |
| `AppointmentSchedule` | `app/Domains/Appointments/Models/AppointmentSchedule.php` | `appointment_schedules` | |
| `Injury` | `app/Domains/Injuries/Models/Injury.php` | `injuries` | |
| `InjuryPhysicalAssessment` | `app/Domains/Injuries/Models/InjuryPhysicalAssessment.php` | `injury_physical_assessments` | |
| `InjuryLifestyle` | `app/Domains/Injuries/Models/InjuryLifestyle.php` | `injury_lifestyles` | |
| `InjuryPsychological` | `app/Domains/Injuries/Models/InjuryPsychological.php` | `injury_psychological` | Singular |
| `InjuryDocument` | `app/Domains/Injuries/Models/InjuryDocument.php` | `injury_documents` | |
| `WorkoutSession` | `app/Domains/Sessions/Models/WorkoutSession.php` | `workout_sessions` | |
| `SessionDocument` | `app/Domains/Sessions/Models/SessionDocument.php` | `session_documents` | |
| `SessionExercise` | `app/Domains/Sessions/Models/SessionExercise.php` | `session_exercise` | Singular |
| `Exercise` | `app/Domains/Exercises/Models/Exercise.php` | `exercise` | Singular |
| `ExerciseImage` | `app/Domains/Exercises/Models/ExerciseImage.php` | `exercises_image` | |
| `Template` | `app/Domains/Templates/Models/Template.php` | `templates` | |
| `TemplateField` | `app/Domains/Templates/Models/TemplateField.php` | `template_fields` | |
| `FormEntry` | `app/Domains/Templates/Models/FormEntry.php` | `form_entries` | |
| `FormAnswer` | `app/Domains/Templates/Models/FormAnswer.php` | `form_answers` | |
| `Notification` | `app/Domains/Notifications/Models/Notification.php` | `notifications` | |
| `Reminder` | `app/Domains/Notifications/Models/Reminder.php` | `reminders` | |
| `SubscriptionPlan` | `app/Domains/Subscriptions/Models/SubscriptionPlan.php` | `subscription_plans` | |
| `Subscription` | `app/Domains/Subscriptions/Models/Subscription.php` | `subscriptions` | |
| `Payment` | `app/Domains/Subscriptions/Models/Payment.php` | `payments` | |
| `AuditLog` | `app/Core/Audit/Models/AuditLog.php` | `audit_logs` | Shared kernel (ex-`SystemLoggings`) |
| `SystemError` | `app/Core/Audit/Models/SystemError.php` | `system_errors` | Global exception reporting; shared kernel |
| `AdminSetting` | `app/Domains/Settings/Models/AdminSetting.php` | `admin_settings` | |
| `Session` | `app/Core/Auth/Models/Session.php` | `sessions` | Auth sessions (not workout) |
| `DeviceFingerprint` | `app/Core/Auth/Models/DeviceFingerprint.php` | `device_fingerprints` | Owned by **Core/Auth** (login, revoke, stale cleanup). `Therapists/Devices` reads/maps for Physio Settings list/revoke UX only. |

### Tables without an Eloquent model

| Table | Created by | Usage |
|-------|------------|--------|
| `patient_therapist_visits` | `2026_04_29_000003_create_patient_therapist_visits_table.php` | Therapist–patient link pivot; accessed via `DB::table()` in actions |
| `password_reset_tokens` | `0001_01_01_000000_create_users_table.php` | Laravel auth |
| `cache`, `cache_locks` | `0001_01_01_000001_create_cache_table.php` | Framework cache |
| `jobs`, `job_batches`, `failed_jobs` | `0001_01_01_000002_create_jobs_table.php` | Queue workers |

### Domains without models

The **Analytics** domain (`app/Domains/Analytics/Physio/`) has services and repositories only — no Eloquent models; it reads existing tables via queries.

---

## Models by domain (relationships)

### Users & therapists

- **User** → `therapistProfile` (HasOne), `patient` (HasOne), `patients` (HasMany), notifications, documents, templates, injuries, workout sessions, audit logs, subscriptions, auth `sessions`, `deviceFingerprints`
- **TherapistProfile** → `user` (BelongsTo); phone resolved via `user`

### Patients

- **Patient** → `user`, `therapist` (TherapistProfile), `appointments`, `medicalHistory`, `medicationHistory`, `surgicalHistory`, `previousRehabilation`, `documents`, `injuries`
  - Encrypted casts: `family_tel`, `address`
  - Accessors: `phone`, `is_active`, `age`
- **MedicalHistory**, **MedicationHistory**, **SurgicalHistory**, **PreviousRehabilation** → `user`, `patient`
- **PatientDocument** → `user`, `patient`, `uploader`

### Appointments

- **AppointmentSchedule** → `therapistProfile`, `patient`, `injury`, `workoutSession`
  - Helpers: `endTime()`, `isPast()`, `isTerminal()`

### Injuries

- **Injury** → `patient`, `user`, `therapist`, `template`, `formEntries`, `workoutSessions`, `documents`, `physicalAssessments`, `lifestyles`, `psychologicalRecords`
- **InjuryPhysicalAssessment**, **InjuryLifestyle**, **InjuryPsychological**, **InjuryDocument** → `injury` (+ `uploader` on documents)

### Sessions & exercises

- **WorkoutSession** → `injury`, `therapist`, `documents`, `sessionExercises`, `exercises` (BelongsToMany)
- **SessionExercise** → `session`, `exercise`
- **Exercise** → `createrUser`, `images`, `sessionExercises`, `sessions`
- **ExerciseImage** → `exercise`

### Templates & forms

- **Template** → `user`, `fields`, `injuries`, `formEntries`
- **TemplateField** → `template`, `answers`
- **FormEntry** → `template`, `patient`, `injury`, `session`, `therapist`, `answers`
- **FormAnswer** → `formEntry`, `templateField`

### Subscriptions

- **SubscriptionPlan** → `subscriptions`
- **Subscription** → `therapist`, `plan`, `payments`
- **Payment** → `subscription`

### System & notifications

- **AuditLog**, **SystemError** → `user`
- **Notification** → `fromUser`, `toUser`
- **Reminder** → `user`
- **AdminSetting** — key/value settings (no relations on model)

### Core auth

- **Session**, **DeviceFingerprint** → tied to `User`

---

## Migrations catalog (73 files)

### Laravel framework (3)

| File | Tables |
|------|--------|
| `0001_01_01_000000_create_users_table.php` | `users`, `password_reset_tokens` |
| `0001_01_01_000001_create_cache_table.php` | `cache`, `cache_locks` |
| `0001_01_01_000002_create_jobs_table.php` | `jobs`, `job_batches`, `failed_jobs` |

### Domain — initial creates (`2026_04_29_*`)

| File | Table |
|------|-------|
| `2026_04_29_000001_create_therapist_profiles_table.php` | `therapist_profiles` |
| `2026_04_29_000002_create_patients_table.php` | `patients` |
| `2026_04_29_000003_create_patient_therapist_visits_table.php` | `patient_therapist_visits` |
| `2026_04_29_000004_create_notifications_table.php` | `notifications` |
| `2026_04_29_000005_create_appointment_schedules_table.php` | `appointment_schedules` |
| `2026_04_29_000006_create_medical_history_table.php` | `medical_history` |
| `2026_04_29_000007_create_medication_history_table.php` | `medication_history` |
| `2026_04_29_000008_create_surgical_history_table.php` | `surgical_history` |
| `2026_04_29_000009_create_previous_rehabilation_table.php` | `previous_rehabilation` |
| `2026_04_29_000010_create_patient_document_table.php` | `patient_document` |
| `2026_04_29_000011_create_templates_table.php` | `templates` |
| `2026_04_29_000012_create_template_fields_table.php` | `template_fields` |
| `2026_04_29_000013_create_injuries_table.php` | `injuries` |
| `2026_04_29_000016_create_workout_sessions_table.php` | `workout_sessions` |
| `2026_04_29_000017_create_session_documents_table.php` | `session_documents` |
| `2026_04_29_000018_create_injury_documents_table.php` | `injury_documents` |
| `2026_04_29_000019_create_injury_physical_assessments_table.php` | `injury_physical_assessments` |
| `2026_04_29_000020_create_injury_lifestyles_table.php` | `injury_lifestyles` |
| `2026_04_29_000021_create_injury_psychological_table.php` | `injury_psychological` |
| `2026_04_29_000022_create_exercise_table.php` | `exercise` |
| `2026_04_29_000023_create_exercises_image_table.php` | `exercises_image` |
| `2026_04_29_000024_create_session_exercise_table.php` | `session_exercise` |
| `2026_04_29_000025_create_audit_logs_table.php` | `audit_logs` |
| `2026_04_29_000026_create_system_errors_table.php` | `system_errors` |
| `2026_04_29_000027_create_reminders_table.php` | `reminders` |
| `2026_04_29_000028_create_subscription_plans_table.php` | `subscription_plans` |
| `2026_04_29_000029_create_subscriptions_table.php` | `subscriptions` |
| `2026_04_29_000030_create_payments_table.php` | `payments` |
| `2026_04_29_000031_create_form_entries_table.php` | `form_entries` |
| `2026_04_29_000032_create_form_answers_table.php` | `form_answers` |

### Auth & admin creates

| File | Table |
|------|-------|
| `2026_05_04_131500_create_sessions_table.php` | `sessions` (auth) |
| `2026_05_05_000001_create_device_fingerprints_table.php` | `device_fingerprints` |
| `2026_05_10_193000_create_admin_settings_table.php` | `admin_settings` |

### Encryption at rest (`2026_05_16_*`, 7 files)

Widen/text columns for encrypted medical fields on:

| File | Tables |
|------|--------|
| `2026_05_16_000001_encrypt_patients_sensitive_columns.php` | `patients` |
| `2026_05_16_000002_encrypt_medication_history_sensitive_columns.php` | `medication_history` |
| `2026_05_16_000003_encrypt_medical_history_sensitive_columns.php` | `medical_history` |
| `2026_05_16_000004_encrypt_surgical_history_sensitive_columns.php` | `surgical_history` |
| `2026_05_16_000005_encrypt_previous_rehabilation_sensitive_columns.php` | `previous_rehabilation` |
| `2026_05_16_000006_encrypt_injuries_sensitive_columns.php` | `injuries` |
| `2026_05_16_000007_encrypt_injury_assessments_sensitive_columns.php` | `injury_physical_assessments`, `injury_psychological` |

### Identity & patient linking (`2026_05_17` – `2026_05_23`)

| File | Purpose |
|------|---------|
| `2026_05_17_000001_add_phase2_patient_invitation_and_activation_columns.php` | Invitation/activation on `users`, `patients`, `patient_therapist_visits` |
| `2026_05_17_100001_consolidate_phone_to_users.php` | Phone → `users` |
| `2026_05_17_100002_drop_phone_from_patients.php` | Drop `phone` from `patients` |
| `2026_05_17_135946_rename_file_url_to_file_path_in_patient_document_table.php` | `file_url` → `file_path` on `patient_document` |
| `2026_05_17_160000_add_file_size_columns_to_patient_document_table.php` | File size columns on `patient_document` |
| `2026_05_21_000001_rename_dob_to_date_of_birth_on_patients_table.php` | `dob` → `date_of_birth` on `patients` |
| `2026_05_21_000002_rename_dob_to_date_of_birth_on_therapist_profiles_table.php` | `dob` → `date_of_birth` on `therapist_profiles` |
| `2026_05_21_000003_restructure_patient_therapist_visits_foreign_keys.php` | `patient_therapist_visits`: user FKs → `patient_id` / `therapist_id` |
| `2026_05_22_000001_add_gender_dob_to_users_table.php` | `gender`, `date_of_birth` on `users` |
| `2026_05_22_000002_backfill_gender_dob_from_patients_to_users.php` | Backfill gender/DOB from patients → users |
| `2026_05_22_000003_remove_identity_fields_from_patients_table.php` | Remove identity fields from `patients` |
| `2026_05_22_000004_add_therapist_id_to_patients_table.php` | `therapist_id` on `patients` (from visits) |
| `2026_05_22_000005_remove_identity_fields_from_therapist_profiles_table.php` | Remove identity from `therapist_profiles` |
| `2026_05_22_000006_drop_email_from_patients_table.php` | Drop `email` from `patients` |
| `2026_05_22_000007_make_email_nullable_on_users_table.php` | Nullable `email` on `users` |
| `2026_05_22_000008_fix_patients_user_id_unique_constraint.php` | Fix `patients.user_id` unique constraint |
| `2026_05_23_000001_move_blood_type_from_medical_history_to_patients.php` | `blood_type` → `patients` from `medical_history` |
| `2026_05_23_000002_add_end_date_to_medication_history_table.php` | `end_date` on `medication_history` |
| `2026_05_23_000003_add_is_active_to_patients_table.php` | `is_active` on `patients` |
| `2026_05_23_000004_add_performance_indexes.php` | Performance indexes on `patients`, `injuries`, etc. |

### Appointments (`2026_05_26` – `2026_05_29`)

| File | Purpose |
|------|---------|
| `2026_05_26_000001_update_appointment_schedules_table.php` | Re-scope FKs (`therapist_profiles`, `patients`, `injuries`), `time` + `duration`, `type`, `status`, `workout_session_id` |
| `2026_05_28_000001_rename_appointment_statuses.php` | Rename appointment status enum values |
| `2026_05_29_000001_add_followup_fields_to_appointment_schedules_table.php` | Add follow-up fields (later removed) |
| `2026_05_29_000002_drop_followup_fields_from_appointment_schedules_table.php` | Drop follow-up fields |

### Appointments — reminder state (`2026_07_22`)

| File | Purpose |
|------|---------|
| `2026_07_22_000001_add_reminder_state_to_appointment_schedules_table.php` | `reminder_job_id` (nullable UUID token), `reminder_sent_at` (nullable timestamp) |

### Patient intake & assessments (`2026_06_02`)

| File | Purpose |
|------|---------|
| `2026_06_02_000001_add_patient_profile_intake_fields_to_patients_table.php` | Emergency contact, insurance, PMH, activities on `patients` |
| `2026_06_02_000002_add_clinical_note_to_patients_table.php` | `clinical_note` on `patients` |
| `2026_06_02_000002_add_since_to_medical_history_table.php` | `since` on `medical_history` |
| `2026_06_02_000003_drop_unused_columns_from_medical_history_table.php` | Drop unused `medical_history` columns |
| `2026_06_02_000004_add_physical_examination_fields_to_injury_physical_assessments_table.php` | Physical exam fields on `injury_physical_assessments` |
| `2026_06_02_000005_drop_legacy_columns_from_injury_physical_assessments_table.php` | Drop legacy columns from `injury_physical_assessments` |

---

## Notable schema evolution

1. **Identity on `users`** — Names, email, phone, gender, and date of birth were moved off `patients` and `therapist_profiles` (May 2026 migrations).
2. **Primary therapist link** — `patients.therapist_id` references `therapist_profiles`. `patient_therapist_visits` remains for legacy/multi-therapist flows without an Eloquent model.
3. **Encryption** — Sensitive patient/injury/history columns use Laravel `encrypted` casts; paired with `2026_05_16_*` migrations that widen column types.
4. **Singular table names** — Several tables use singular names (`patient_document`, `exercise`, `session_exercise`, `previous_rehabilation`, `injury_psychological`, `medical_history`). Models set `$table` where the name differs from Laravel convention.
5. **Appointments** — `appointment_schedules.therapist_id` now references `therapist_profiles.id` (not `users.id`). Scheduling uses `date`, `time`, and `duration` instead of `start_time` / `end_time` from the original create migration. Reminder delivery state: `reminder_job_id` + `reminder_sent_at` (Jul 2026).
6. **System errors** — Uncaught exceptions are persisted to `system_errors` via the global handler in `bootstrap/app.php` (see workspace architecture rules).

---

## Maintenance

- After adding a migration or model, update this file.
- For column-level detail, read the migration file or run `php artisan schema:dump` / inspect the database.
- Factories live in `database/factories/`; test model behavior in `tests/Unit/Domains/*/Models/`.
