# TheraLink — Database & Migration Reference

> **Last Updated:** Jun 24, 2026
> **Purpose:** Canonical reference for all models, tables, and migrations. Use this in every development decision.
> **Stack:** Laravel 12 · PHP 8.4 · PostgreSQL

---

## Table of Contents

1. [Model Inventory](#1-model-inventory)
2. [Migration Inventory](#2-migration-inventory)
3. [Known Column Typos — Never Fix](#3-known-column-typos--never-fix)
4. [Encrypted Fields Reference](#4-encrypted-fields-reference)
5. [Key Architectural Rules](#5-key-architectural-rules)

---

## 1. Model Inventory

### Users Domain
| Model | Path |
|---|---|
| `User` | `app/Domains/Users/Models/User.php` |

> Identity fields live on `users`: `first_name`, `middle_name`, `last_name`, `date_of_birth`, `gender`, `phone`, `email`. Phone has a DB-level unique constraint (plain text, not encrypted).

### Therapists Domain
| Model | Path |
|---|---|
| `TherapistProfile` | `app/Domains/Therapists/Models/TherapistProfile.php` |

> Storage tracking: `storage_quota_mb` (default 5120), `storage_used_bytes` (default 0). Phone is read via `$profile->phone` → `users.phone`. Display currency for Income Statement: `currency` (default `USD`, migration `2026_06_15_000003`).

### Patient Portal Domain
| Model | Path |
|---|---|
| `AccountActivationToken` | `app/Domains/PatientPortal/Models/AccountActivationToken.php` |

> Portal activation tokens: SHA-256 hash stored in `account_activation_tokens`; plain token only in WhatsApp template variable and `/activate/{token}` URL. Target user resolved via `AccountActivationService::resolveActivationTargetUser()` (patient or guardian-only user). Delivery via `WhatsAppChannel` (Twilio Content Template).

### Patients Domain
| Model | Path |
|---|---|
| `Patient` | `app/Domains/Patients/Models/Patient.php` |
| `GuardianPatient` | `app/Domains/Patients/Models/GuardianPatient.php` |
| `PatientDocument` | `app/Domains/Patients/Models/PatientDocument.php` |
| `MedicalHistory` | `app/Domains/Patients/Models/MedicalHistory.php` |
| `MedicationHistory` | `app/Domains/Patients/Models/MedicationHistory.php` |
| `SurgicalHistory` | `app/Domains/Patients/Models/SurgicalHistory.php` |
| `PreviousRehabilation` | `app/Domains/Patients/Models/PreviousRehabilation.php` |

> ⚠️ Note: `PreviousRehabilation` — one `l` only (typo in original, do not rename).
>
> `Patient` uses SoftDeletes. One row per `(user_id, therapist_id)` — a user may have multiple patient rows (one per therapist). Clinical history tables (`medical_history`, `medication_history`, etc.) are keyed on `user_id`, not `patients.id`.

### Injuries Domain
| Model | Path |
|---|---|
| `Injury` | `app/Domains/Injuries/Models/Injury.php` |
| `InjuryDocument` | `app/Domains/Injuries/Models/InjuryDocument.php` |
| `InjuryPhysicalAssessment` | `app/Domains/Injuries/Models/InjuryPhysicalAssessment.php` |
| `InjuryLifestyle` | `app/Domains/Injuries/Models/InjuryLifestyle.php` |
| `InjuryPsychological` | `app/Domains/Injuries/Models/InjuryPsychological.php` |

> UI always shows "Case" — never "Injury". Model is `Injury`, table is `injuries`.
>
> `injuries.therapist_id` → `users.id` (therapist user), **not** `therapist_profiles.id`.

### Sessions Domain
| Model | Path |
|---|---|
| `WorkoutSession` | `app/Domains/Sessions/Models/WorkoutSession.php` |
| `SessionDocument` | `app/Domains/Sessions/Models/SessionDocument.php` |
| `SessionExercise` | `app/Domains/Sessions/Models/SessionExercise.php` |

> `SessionDocument` intentionally unused in Phase 1. Session doc upload deferred to Phase 2.

### Exercises Domain
| Model | Path |
|---|---|
| `Exercise` | `app/Domains/Exercises/Models/Exercise.php` |
| `ExerciseImage` | `app/Domains/Exercises/Models/ExerciseImage.php` |

### Templates Domain
| Model | Path |
|---|---|
| `Template` | `app/Domains/Templates/Models/Template.php` |
| `TemplateField` | `app/Domains/Templates/Models/TemplateField.php` |
| `FormEntry` | `app/Domains/Templates/Models/FormEntry.php` |
| `FormAnswer` | `app/Domains/Templates/Models/FormAnswer.php` |

### Appointments Domain
| Model | Path |
|---|---|
| `AppointmentSchedule` | `app/Domains/Appointments/Models/AppointmentSchedule.php` |

> `appointment_schedules.therapist_id` → `therapist_profiles.id`. Status values: `scheduled`, `completed`, `cancelled`, `missed`.
>
> `patient_id` nullable (Jun 16) — walk-in / guest bookings store a display name in
> `guest_patient_name` (`varchar(150)`, nullable) instead of linking a patient row. When
> `patient_id` is set, FK uses `nullOnDelete()`.

### Finance Domain
| Model | Path |
|---|---|
| `TransactionCategory` | `app/Domains/Finance/Models/TransactionCategory.php` |
| `Transaction` | `app/Domains/Finance/Models/Transaction.php` |

> `transaction_categories.therapist_id` nullable — `null` = system default category shared by all therapists; non-null = therapist-owned custom category. System expense defaults include **Utilities** (replaces legacy Water / Internet & Phone / Generator-Fuel rows via migration `2026_06_16_000002`). Income defaults: Session Fees, Consultation, Package / Bundle Sales, Insurance Reimbursement, Other Income. Expense defaults: Rent, Electricity, Utilities, Supplies, Equipment, Salaries, Software & Subscriptions, Other Expense. Seeder: `App/Domains/Finance/Database/Seeders/TransactionCategorySeeder`.
>
> `transactions.therapist_id` → `therapist_profiles.id`. `type` is denormalized (`income` | `expense`) for fast period SUM queries. `amount` is `decimal(10,2)`.

### Notifications Domain
| Model | Path |
|---|---|
| `Notification` | `app/Domains/Notifications/Models/Notification.php` |
| `Reminder` | `app/Domains/Notifications/Models/Reminder.php` |

### Subscriptions Domain
| Model | Path |
|---|---|
| `SubscriptionPlan` | `app/Domains/Subscriptions/Models/SubscriptionPlan.php` |
| `Subscription` | `app/Domains/Subscriptions/Models/Subscription.php` |
| `Payment` | `app/Domains/Subscriptions/Models/Payment.php` |

**Payment model fillable:**
```
subscription_id, amount, currency, payment_provider, transaction_id,
status, paid_at, failed_at, invoice_number, provider_response, notes
```
**Payment model casts:** `amount → float`, `status → PaymentStatus::class`, `paid_at → datetime`, `failed_at → datetime`, `provider_response → array`

### System Loggings Domain
| Model | Path |
|---|---|
| `SystemError` | `app/Domains/System_Loggings/Models/SystemError.php` |
| `AuditLog` | `app/Domains/System_Loggings/Models/AuditLog.php` |

### Settings Domain
| Model | Path |
|---|---|
| `AdminSetting` | `app/Domains/Settings/Models/AdminSetting.php` |

> `AdminSetting` always uses `id = 1`. Use explicit `$setting->id = 1` assignment — do NOT rely on `firstOrCreate(['id' => 1])` as `id` is not mass-assignable.

### Core / Auth
| Model | Path |
|---|---|
| `Session` | `app/Core/Auth/Models/Session.php` |
| `DeviceFingerprint` | `app/Core/Auth/Models/DeviceFingerprint.php` |

---

## 2. Migration Inventory

**Total: 88 migration files**
- 3 framework defaults
- 33 base domain tables (April 29 batch)
- 52 follow-up alterations

### Framework Defaults
| File | Purpose |
|---|---|
| `0001_01_01_000000_create_users_table.php` | Core users table |
| `0001_01_01_000001_create_cache_table.php` | Laravel cache |
| `0001_01_01_000002_create_jobs_table.php` | Laravel queue jobs |

### April 29 — Base Domain Tables
| File | Table Created |
|---|---|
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

> ⚠️ Gap in numbering: `000014` and `000015` are missing from the April 29 batch. Do not reuse these numbers.

### Follow-Up Alterations

#### May 4–17 — Auth, encryption, Phase 2 prep
| File | Purpose |
|---|---|
| `2026_05_04_131500_create_sessions_table.php` | Laravel sessions table |
| `2026_05_05_000001_create_device_fingerprints_table.php` | `device_fingerprints` |
| `2026_05_10_193000_create_admin_settings_table.php` | `admin_settings` |
| `2026_05_16_000001_encrypt_patients_sensitive_columns.php` | Widens patient encrypted cols to TEXT |
| `2026_05_16_000002_encrypt_medication_history_sensitive_columns.php` | Widens medication_history encrypted cols to TEXT |
| `2026_05_16_000003_encrypt_medical_history_sensitive_columns.php` | Widens medical_history encrypted cols to TEXT |
| `2026_05_16_000004_encrypt_surgical_history_sensitive_columns.php` | Widens surgical_history encrypted cols to TEXT |
| `2026_05_16_000005_encrypt_previous_rehabilation_sensitive_columns.php` | Widens previous_rehabilation encrypted cols to TEXT |
| `2026_05_16_000006_encrypt_injuries_sensitive_columns.php` | Widens injuries encrypted cols to TEXT |
| `2026_05_16_000007_encrypt_injury_assessments_sensitive_columns.php` | Widens injury assessment encrypted cols to TEXT |
| `2026_05_17_000001_add_phase2_patient_invitation_and_activation_columns.php` | Phase 2 invite/activation on users + `patient_therapist_visits`; soft deletes on `patients` |
| `2026_05_17_100001_consolidate_phone_to_users.php` | Moves phone to `users.phone` (unique); drops from `therapist_profiles` |
| `2026_05_17_100002_drop_phone_from_patients.php` | Drops phone from patients table |
| `2026_05_17_135946_rename_file_url_to_file_path_in_patient_document_table.php` | Renames `file_url` → `file_path` on `patient_document` |
| `2026_05_17_160000_add_file_size_columns_to_patient_document_table.php` | Adds `file_size` (bigint) + `formatted_file_size` (string) to `patient_document` |

#### May 21–22 — Identity split & therapist scoping
| File | Purpose |
|---|---|
| `2026_05_21_000001_rename_dob_to_date_of_birth_on_patients_table.php` | Renames `dob` → `date_of_birth` on `patients` |
| `2026_05_21_000002_rename_dob_to_date_of_birth_on_therapist_profiles_table.php` | Renames `dob` → `date_of_birth` on `therapist_profiles` |
| `2026_05_21_000003_restructure_patient_therapist_visits_foreign_keys.php` | PTV FKs: `patient_id` → `patients`, `therapist_id` → `therapist_profiles` |
| `2026_05_22_000001_add_gender_dob_to_users_table.php` | Adds `gender`, `date_of_birth` to `users` |
| `2026_05_22_000002_backfill_gender_dob_from_patients_to_users.php` | Backfills identity from patients → users |
| `2026_05_22_000003_remove_identity_fields_from_patients_table.php` | Drops `first_name`, `last_name`, `middle_name`, `date_of_birth`, `gender` from `patients` |
| `2026_05_22_000004_add_therapist_id_to_patients_table.php` | Adds `therapist_id` FK → `therapist_profiles`; unique `(user_id, therapist_id)` |
| `2026_05_22_000005_remove_identity_fields_from_therapist_profiles_table.php` | Drops identity cols from `therapist_profiles` |
| `2026_05_22_000006_drop_email_from_patients_table.php` | Drops email from `patients` |
| `2026_05_22_000007_make_email_nullable_on_users_table.php` | Makes `users.email` nullable |
| `2026_05_22_000008_fix_patients_user_id_unique_constraint.php` | Drops single `user_id` unique; enforces `(user_id, therapist_id)` unique |

#### May 23–29 — Patient status, indexes, appointments
| File | Purpose |
|---|---|
| `2026_05_23_000001_move_blood_type_from_medical_history_to_patients.php` | Moves `blood_type` to `patients`; drops from `medical_history` |
| `2026_05_23_000002_add_end_date_to_medication_history_table.php` | Adds `end_date` to `medication_history` |
| `2026_05_23_000003_add_is_active_to_patients_table.php` | Adds indexed `is_active` boolean on `patients` (admin override column) |
| `2026_05_23_000004_add_performance_indexes.php` | Indexes for patient list, name search, active-case lookup |
| `2026_05_26_000001_update_appointment_schedules_table.php` | Restructures appointments: `therapist_id` → profiles, adds `patient_id`, `date`/`time`/`duration`, drops legacy cols |
| `2026_05_28_000001_rename_appointment_statuses.php` | `confirmed` → `scheduled`, `noshow` → `missed` |
| `2026_05_29_000001_add_followup_fields_to_appointment_schedules_table.php` | Adds `needs_followup`, `followup_note` (later dropped) |
| `2026_05_29_000002_drop_followup_fields_from_appointment_schedules_table.php` | Drops followup fields |

#### Jun 2–13 — Profile intake, physical exam, documents, storage
| File | Purpose |
|---|---|
| `2026_06_02_000001_add_patient_profile_intake_fields_to_patients_table.php` | Emergency contact, insurance, PMH, activity fields on `patients` |
| `2026_06_02_000002_add_clinical_note_to_patients_table.php` | Adds `clinical_note` to `patients` |
| `2026_06_02_000002_add_since_to_medical_history_table.php` | Adds `since` date to `medical_history` |
| `2026_06_02_000003_drop_unused_columns_from_medical_history_table.php` | Drops `family_history`, `smoking_status`, `alchohol_use` from `medical_history` |
| `2026_06_02_000004_add_physical_examination_fields_to_injury_physical_assessments_table.php` | Adds inspection, palpation, ROM/strength JSON, etc. |
| `2026_06_02_000005_drop_legacy_columns_from_injury_physical_assessments_table.php` | Drops legacy mobility/ROM/strength/balance/posture/notes cols |
| `2026_06_09_000001_add_storage_columns_to_therapist_profiles.php` | Adds `storage_quota_mb`, `storage_used_bytes` |
| `2026_06_09_000002_standardize_injury_documents_table.php` | Renames `file_url` → `file_path`; adds size/hash cols on `injury_documents` |
| `2026_06_09_000003_add_file_hash_to_patient_document_table.php` | Adds `file_hash` to `patient_document` |
| `2026_06_13_000001_drop_impairments_from_injury_physical_assessments_table.php` | Drops unused `impairments` JSON column |

#### Jun 15 — Finance (Income Statement)
| File | Purpose |
|---|---|
| `2026_06_15_000001_create_transaction_categories_table.php` | `transaction_categories` — system + custom income/expense categories |
| `2026_06_15_000002_create_transactions_table.php` | `transactions` — manual ledger rows per therapist |
| `2026_06_15_000003_add_currency_to_therapist_profiles_table.php` | Adds `currency` (default `USD`) on `therapist_profiles` |

#### Jun 16 — Appointments (guest / walk-in)
| File | Purpose |
|---|---|
| `2026_06_16_000002_add_guest_patient_name_to_appointment_schedules_table.php` | Adds `guest_patient_name` (nullable, 150); makes `patient_id` nullable; FK `nullOnDelete()` |

#### Jun 16 — Finance (Income Statement follow-up)
| File | Purpose |
|---|---|
| `2026_06_16_000001_cleanup_orphaned_income_rent_category.php` | Deletes orphaned therapist custom categories mis-typed as `income` + name `Rent` with zero transactions |
| `2026_06_16_000002_consolidate_utility_expense_categories.php` | Removes unused system utility sub-categories; ensures system **Utilities** expense category exists |
| `2026_06_16_000003_cleanup_orphaned_internet_custom_category.php` | Deletes orphaned therapist custom **Internet** expense categories with zero transactions |

> **Deploy note:** After running Jun 16 migrations, re-run `TransactionCategorySeeder` so new
> environments pick up the consolidated system category list (especially **Utilities**).

#### Jun 20 — Patient portal activation
| File | Purpose |
|---|---|
| `2026_06_20_000002_add_account_claimed_at_to_users_table.php` | Adds nullable `account_claimed_at` on `users` (first portal login marker) |
| `2026_06_20_000003_backfill_account_claimed_at_for_activated_patients.php` | Backfills `account_claimed_at` from legacy `activated_at` |
| `2026_06_20_000005_create_account_activation_tokens_table.php` | `account_activation_tokens` — hashed token, expiry, consumption |

#### Jun 21–22 — Patient portal case reports
| File | Purpose |
|---|---|
| `2026_06_21_000002_add_case_report_columns_to_injuries_table.php` | Adds nullable `report_generated_at` on `injuries` — set on first case close; gates patient-portal case PDF availability (`Injury::hasReport()`) |

> **`account_activation_tokens` schema:** `user_id` FK → `users`, `token_hash` (unique, SHA-256), `expires_at`, `consumed_at` nullable, index on `(user_id, consumed_at)`.

### injury_physical_assessments Table Schema (for reference)
```sql
id
injury_id                    FK → injuries (cascade delete)
pain_level                   nullable tinyint
inspection                   nullable text (encrypted)
palpation                    nullable text (encrypted)
rom_data                     nullable json
strength_data                nullable json
medications_for_problem      nullable text
functional_limitations       nullable text (encrypted)
sensory_motor_reflexes       nullable text
ergo_gait                    nullable text
created_at / updated_at
INDEX: injury_id
```

---

## 3. Known Column Typos — Never Fix

> ⚠️ These typos exist in the live schema. Do NOT correct via migration — it will break existing queries. Always use these exact names in code, tests, and queries.

| Table | Column (as-is in DB) | Intended meaning |
|---|---|---|
| `patients` | `reffered_by` | `referred_by` (double f) |
| `patients` | `family_tel` | `family_phone` |
| `medication_history` | `medicationm_name` | `medication_name` (extra m) |
| `session_exercise` | `eequipment` | `equipment` (double e) |
| `exercise` | `target_munscle` | `target_muscle` |
| `exercise` | `difficulety_klevel` | `difficulty_level` |
| `injuries` | `diagnose` | `diagnosis` (single s) |

---

## 4. Encrypted Fields Reference

> All encrypted columns were widened from VARCHAR to TEXT in the May 16 migration batch. Encrypted values are ~200–400 chars and start with `eyJ`.

| Model | Encrypted Fields |
|---|---|
| `Patient` | `family_tel`, `address` |
| `MedicationHistory` | `medicationm_name`, `dosage` |
| `MedicalHistory` | `chronic_disease`, `notes` |
| `SurgicalHistory` | `surgery_name`, `hospital`, `surgeon`, `notes` |
| `PreviousRehabilation` | `condition`, `clinic`, `notes` |
| `Injury` | `diagnose`, `notes`, `cause` |
| `InjuryPhysicalAssessment` | `inspection`, `palpation`, `functional_limitations` |
| `InjuryPsychological` | `notes`, `mental_barriers` |
| `InjuryLifestyle` | `notes` |

**Implementation:** Laravel `'encrypted'` cast on each model.

**Fields NOT encrypted** (used in WHERE / ORDER / filter):
- `users`: `first_name`, `last_name`, `date_of_birth`, `gender`, `phone`, `email`
- `patients`: `file_no`, `blood_type`, `is_active`, `therapist_id`
- `injuries`: `title`, `body_area`, `severity`, `status`, `injury_date`, `report_generated_at`, `end_date`
- `workout_sessions`: `session_date`, `duration_minutes`, `pain_level_before`, `pain_level_after`

**Phone lives on `users.phone`** — plain text with a DB unique constraint. No PHP-only uniqueness check needed for therapists/admins.

> ⚠️ NEVER run `php artisan key:generate` on production. Use `APP_PREVIOUS_KEYS` for key rotation. All patient clinical data is encrypted with `APP_KEY`.

---

## 5. Key Architectural Rules

### Therapist Scoping
- Primary patient list scoping: `patients.therapist_id` → `therapist_profiles.id`.
- **`patients.therapist_id` lives on `patients` only** — never duplicated on clinical tables (`injuries`, `medication_history`, etc.).
- Clinical tables scope through `user_id` → shared user identity; case scoping adds `injuries.therapist_id` → `users.id`.
- `patient_therapist_visits` still holds invite/unlink pivot rows (`patient_id` + `therapist_id`); ownership checks use `patients.therapist_id`.
- `appointment_schedules.therapist_id` → `therapist_profiles.id` (not `users.id`).

### URL Encryption
- All patient/case/session IDs in URLs use `EncryptedId::encode()` / `EncryptedId::decode()` (AES-256 via APP_KEY).
- Decryption on 404 — never returns null.
- Decryption ≠ authorization — always follow with `patients.therapist_id` ownership check.
- Public Livewire properties store encrypted STRING — never raw integers.

### Patient Creation Transaction
Three-step atomic transaction:
1. Insert `users`
2. Insert `patients` (with `therapist_id`)
3. Insert `patient_therapist_visits`
If any step fails → full rollback.

### Identity Model (Phase 2 — implemented)
- `users` = one row per real human (keyed on `phone`)
- `patients` = one row per therapist relationship (`unique user_id + therapist_id`)
- Shared identity on `users`: `first_name`, `last_name`, `middle_name`, `date_of_birth`, `gender`, `phone`, `email`
- All clinical/profile fields stay on `patients` and related tables keyed by `user_id`
- `patients` uses SoftDeletes; portal columns on `users`: `portal_enabled_at`, `account_claimed_at`, legacy `account_activated` / `activated_at`, OTP fields; activation tokens in `account_activation_tokens`

### Patient Active Status (dual model)
- **Computed accessor** (`Patient::is_active`): derived from open cases — true when ≥1 injury with `status = 'active'` for this patient's therapist scope. Used for UI display and active-patient counts.
- **Column** (`patients.is_active`): admin manual override via `DeactivatePatientAction` / `ReactivatePatientAction`. Indexed for fast dashboard queries. The Eloquent accessor **does not read** this column.
- Never store computed status. Never let therapists manually toggle it in the UI.

### File Number Generation
Always uses highest existing `file_no` + 1 — never count-based or max-id-based.
```sql
-- PostgreSQL syntax:
ORDER BY CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC
```

### Age
Never stored. Always calculated from `users.date_of_birth` using Carbon. No `age` column exists.

### Date Display
Always formatted as `Mon DD, YYYY` (e.g. `Jan 12, 2026`). Never raw `Y-m-d`.

### Null Display
Always render as `—` with gray color `#9CA3AF`.

### Logs
Append-only — `audit_logs` and `system_errors` cannot be deleted by any user including admin.

### AdminSetting
Singleton row with `id = 1`. Always seed via `AdminSettingSeeder` in tests that touch settings. Use explicit `$setting->id = 1; $setting->save()` — not `firstOrCreate(['id' => 1])`.

### Delete Pattern
- Delete Case / Delete Session: requires typing `DELETE` (case-sensitive) in confirmation modal.
- Delete Patient: unlinks from therapist via `patient_therapist_visits` — does NOT hard-delete the `users` or `patients` row (patient may belong to other therapists).

### Document Storage
Both `patient_document` and `injury_documents` use: `file_path`, `file_name`, `file_type`, `file_size`, `formatted_file_size`, `file_hash`, `category`, `uploaded_by`.

---

*TheraLink — DB & Migration Reference · Confidential · Jun 2026*
