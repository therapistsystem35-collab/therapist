# TheraLink — Database & Migration Reference

> **Last Updated:** Jul 29, 2026
> **Purpose:** Canonical reference for all models, tables, and migrations. Use this in every development decision.
> **Stack:** Laravel 12 · PHP 8.2+ · PostgreSQL 16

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
| `QuotaLimit` | `app/Domains/Therapists/Models/QuotaLimit.php` |

> Storage tracking: `max_storage` (MB, nullable — plan-derived or admin override), `storage_used_bytes` (default 0). Legacy `storage_quota_mb` dropped (Jun 23). Patient cap: `max_patients` (nullable). Subscription window: `subscription_ends_at`. Phone via `$profile->phone` → `users.phone`. Income Statement currency: `currency` (default `USD`); LBP display rate: `lbp_rate` (default `90000`, migration `2026_06_29_000001`).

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
| `ExerciseDocument` | `app/Domains/Exercises/Models/ExerciseDocument.php` |
| `ExerciseImage` | `app/Domains/Exercises/Models/ExerciseImage.php` |

> `exercise.video_url` (nullable, Jul 2026) — external demo video link.
> `exercise_documents` — R2-backed attachments (max 5 per exercise): `file_path`, `file_name`,
> `file_type`, `file_size`, `file_hash`, `category` (`image`|`pdf`|`document`), `uploaded_by`.
> Legacy `exercises_image.image_url` stores R2 object keys; migrated to `exercise_documents` via
> `2026_07_21_000004`.

### Contact Domain
| Model | Path |
|---|---|
| `ContactSubmission` | `app/Domains/Contact/Models/ContactSubmission.php` |

> Public contact form rows: `name`, `email`, `phone`, `subject`, `message`, `enquiry_type`
> (`ContactEnquiryType`), `submitted_at`, `ip_address`, `user_agent`.

### Exports Domain
| Model | Path |
|---|---|
| `TherapistExportRequest` | `app/Domains/Exports/Models/TherapistExportRequest.php` |

> Async admin therapist data export: `therapist_id` → `users`, `requested_by` → `users`,
> `status` (`TherapistExportStatus`), `r2_path`, progress cols (`progress_percent`,
> `current_step`, `patients_processed`, `total_patients`, `export_started_at`), 48h `expires_at`.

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
>
> Reminder state (Jul 22): `reminder_job_id` (nullable string UUID — valid delayed-job token),
> `reminder_sent_at` (nullable timestamp — sticky send marker). Walk-ins never armed.
>
> Location type (Jul 27): `location_type` string, default `clinic`; enum values `clinic` | `private`.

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

> In-app inbox (Jun 25): `notifications.user_id`, `body`, `read_at`, `severity` added; legacy `to_user_id`/`message`/`status` retained for back-compat. System types include `storage_80`, `storage_95`, `storage_full`, `subscription_expiry_7d`, `subscription_expiry_1d`, `subscription_expired`, `subscription_renewal_grace`, `referral_gift_granted`, `account_suspended`, `account_reactivated`, `admin_broadcast`, `backup_failed`. Unread-count indexes (Jul 28): `(user_id, read_at)`, `(to_user_id, read_at)`.

### Subscriptions Domain
| Model | Path |
|---|---|
| `SubscriptionPlan` | `app/Domains/Subscriptions/Models/SubscriptionPlan.php` |
| `DiscountSubscriptionPlan` | `app/Domains/Subscriptions/Models/DiscountSubscriptionPlan.php` |
| `Subscription` | `app/Domains/Subscriptions/Models/Subscription.php` |
| `Payment` | `app/Domains/Subscriptions/Models/Payment.php` |

> Plans: `max_patients`, `max_storage_mb`, billing-period flags (`has_1_month` … `has_12_month`). Discounts: `discount_subscription_plans` table. Subscriptions store `duration`, `plan_json`, `discount_json`, `total_price` — active end date on `therapist_profiles.subscription_ends_at`, not on `subscriptions.end_date` (removed Jun 23).

**Payment model fillable:**
```
subscription_id, amount, currency, payment_provider, transaction_id,
status, paid_at, failed_at, invoice_number, provider_response, notes
```
**Payment model casts:** `amount → float`, `status → PaymentStatus::class`, `paid_at → datetime`, `failed_at → datetime`, `provider_response → array`

### System Loggings Domain
| Model | Path |
|---|---|
| `AuditLog` | `app/Domains/System_Loggings/Models/AuditLog.php` |

> Business audit trail only — `AuditLogService` writes append-only rows to `audit_logs`. Operational
> failures and uncaught exceptions ship to LogBull (`logbull` channel), not to the database. The
> legacy `system_errors` table and `SystemError` model were removed Jul 14, 2026
> (`2026_07_14_000001_drop_system_errors_table`).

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

**Total: 64+ migration files** (squashed base schema in April 29 batch + follow-up alterations through Jul 29, 2026)

### Framework Defaults
| File | Purpose |
|---|---|
| `0001_01_01_000000_create_users_table.php` | Core users table (identity, auth, OTP cols, portal cols) |
| `0001_01_01_000001_create_cache_table.php` | Laravel cache |
| `0001_01_01_000002_create_jobs_table.php` | Laravel queue jobs |

### April 29 — Base Domain Tables
| File | Table Created |
|---|---|
| `2026_04_29_000001_create_therapist_profiles_table.php` | `therapist_profiles` |
| `2026_04_29_000002_create_patients_table.php` | `patients` (identity split, `therapist_id`, portal cols) |
| `2026_04_29_000003_create_patient_therapist_visits_table.php` | `patient_therapist_visits` |
| `2026_04_29_000004_create_notifications_table.php` | `notifications` |
| `2026_04_29_000006`–`000013` | Clinical/history tables |
| `2026_04_29_000016`–`000024` | Sessions, documents, assessments, exercise tables |
| `2026_04_29_000025`–`000033` | `audit_logs`, `system_errors` (dropped Jul 14), `reminders`, subscriptions, payments, forms, `appointment_schedules` |

> ⚠️ Gap in numbering: `000005`, `000014`, `000015` are missing. Do not reuse.

### May — Auth & Admin
| File | Purpose |
|---|---|
| `2026_05_04_131500_create_sessions_table.php` | Laravel sessions |
| `2026_05_05_000001_create_device_fingerprints_table.php` | Device fingerprints |
| `2026_05_10_193000_create_admin_settings_table.php` | `admin_settings` singleton |

### Jun 15–16 — Finance
| File | Purpose |
|---|---|
| `2026_06_15_000001`–`000002` | `transaction_categories`, `transactions` |
| `2026_06_16_000001`–`000003` | Finance category cleanup migrations |

> Guest/walk-in booking (`guest_patient_name`, nullable `patient_id`) is in the squashed `appointment_schedules` base migration.

### Jun 18–29 — Portal, Subscriptions, Notifications, Quotas
| File | Purpose |
|---|---|
| `2026_06_18_000001_create_guardian_patients_table.php` | Guardian pivot |
| `2026_06_20_000001` | Plan billing-period flags + `discount_subscription_plans` |
| `2026_06_20_000002`–`000004` | `account_claimed_at`; drop legacy activation cols |
| `2026_06_20_000005_add_soft_deletes_to_users_table.php` | Soft deletes on `users` |
| `2026_06_20_000005_create_account_activation_tokens_table.php` | Portal activation tokens |
| `2026_06_21_000001_add_care_team_notice_dismissed_at_to_patients_table.php` | Patient portal UX |
| `2026_06_21_000001_restructure_subscriptions_table.php` | Subscription JSON snapshot cols |
| `2026_06_21_000002_add_case_report_columns_to_injuries_table.php` | `report_generated_at` |
| `2026_06_22_000001_add_subscription_ends_at_to_therapist_profiles_table.php` | Active subscription window |
| `2026_06_22_000002_make_subscriptions_plan_id_nullable.php` | Nullable `plan_id` |
| `2026_06_23_000001`–`000006` | Subscription duration, `add_validity_days`, `max_storage`/`max_patients`, drop `storage_quota_mb` |
| `2026_06_25_000001`–`000003` | Drop `is_temporary_password`; `quota_limits` table |
| `2026_06_25_214456_add_missing_columns_to_notifications_table.php` | In-app inbox cols |
| `2026_06_29_000001_add_lbp_rate_to_therapist_profiles_table.php` | LBP display rate |

### Jul 23 — Subscription popups + referral gift
| File | Purpose |
|---|---|
| `2026_07_23_120001_add_expiry_popup_tracking_to_therapist_profiles.php` | `plan_expiry_popup_acknowledged_at` |
| `2026_07_23_180001_add_referral_gift_popup_tracking_to_therapist_profiles.php` | `referral_gift_granted_at`, `referral_gift_popup_acknowledged_at` |

### Jul 14 — Observability
| File | Purpose |
|---|---|
| `2026_07_14_000001_drop_system_errors_table.php` | Drop legacy `system_errors` table — ops errors now in LogBull only |

### Jul 22 — Appointment reminders
| File | Purpose |
|---|---|
| `2026_07_22_000001_add_reminder_state_to_appointment_schedules_table.php` | `reminder_job_id`, `reminder_sent_at` on `appointment_schedules` |

### Jul 19–29 — Contact, exercises, exports, appointments, notifications
| File | Purpose |
|---|---|
| `2026_07_19_000001_create_contact_submissions_table.php` | `contact_submissions` |
| `2026_07_22_000003_add_submission_details_to_contact_submissions_table.php` | `enquiry_type`, `submitted_at` on contact rows |
| `2026_07_21_000002_create_exercise_documents_table.php` | `exercise_documents` |
| `2026_07_21_000004_migrate_exercises_image_to_exercise_documents.php` | Legacy image → document migration |
| `2026_07_26_000001_create_therapist_export_requests_table.php` | `therapist_export_requests` |
| `2026_07_27_000001_add_progress_tracking_to_therapist_export_requests_table.php` | Export progress cols |
| `2026_07_27_000002_add_progress_timing_columns_to_therapist_export_requests_table.php` | `export_started_at` |
| `2026_07_27_000003_add_location_type_to_appointment_schedules_table.php` | `location_type` on appointments |
| `2026_07_28_000001_add_unread_count_indexes_to_notifications_table.php` | Unread badge query indexes |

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

> `medical_history.alchohol_use` was dropped in `2026_06_02_000003_drop_unused_columns_from_medical_history_table.php`.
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
- `patients` uses SoftDeletes; portal columns on `users`: `portal_enabled_at`, `account_claimed_at`, OTP fields; activation tokens in `account_activation_tokens`. Legacy `account_activated`/`activated_at` and `is_temporary_password` **dropped** (Jun 20–25).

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
`audit_logs` is append-only — business audit rows cannot be deleted by any user including admin.
Operational failures and uncaught exceptions are **not** stored in the app database; they ship to
LogBull via `Log::channel('logbull')` when `LOGBULL_PROJECT_ID` is set.

### AdminSetting
Singleton row with `id = 1`. Always seed via `AdminSettingSeeder` in tests that touch settings. Use explicit `$setting->id = 1; $setting->save()` — not `firstOrCreate(['id' => 1])`.

### Delete Pattern
- Delete Case / Delete Session: requires typing `DELETE` (case-sensitive) in confirmation modal.
- Delete Patient: unlinks from therapist via `patient_therapist_visits` — does NOT hard-delete the `users` or `patients` row (patient may belong to other therapists).

### Document Storage
Both `patient_document` and `injury_documents` use: `file_path`, `file_name`, `file_type`, `file_size`, `formatted_file_size`, `file_hash`, `category`, `uploaded_by`.

---

*TheraLink — DB & Migration Reference · Confidential · Jun 2026*
