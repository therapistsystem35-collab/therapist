# Database tables & columns

**Source:** [`database/migrations`](../../../database/migrations) (full scan, consolidated with all alter migrations)
**Updated:** 2026-06-30
**Total:** 48 tables

This document lists every table and its **final column set** after applying all create + alter migrations (renames, drops, and added columns are already merged). Types reflect the Laravel `Blueprint` calls. `timestamps` = `created_at` + `updated_at`.

---

## Laravel / infrastructure (8)

### `cache`
| Column | Type | Notes |
|--------|------|-------|
| `key` | string | Primary key |
| `value` | mediumText | |
| `expiration` | integer | |

### `cache_locks`
| Column | Type | Notes |
|--------|------|-------|
| `key` | string | Primary key |
| `owner` | string | |
| `expiration` | integer | |

### `jobs`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `queue` | string | Indexed |
| `payload` | longText | |
| `attempts` | unsignedTinyInteger | |
| `reserved_at` | unsignedInteger | Nullable |
| `available_at` | unsignedInteger | |
| `created_at` | unsignedInteger | |

### `job_batches`
| Column | Type | Notes |
|--------|------|-------|
| `id` | string | PK |
| `name` | string | |
| `total_jobs` | integer | |
| `pending_jobs` | integer | |
| `failed_jobs` | integer | |
| `failed_job_ids` | longText | |
| `options` | mediumText | Nullable |
| `cancelled_at` | integer | Nullable |
| `created_at` | integer | |
| `finished_at` | integer | Nullable |

### `failed_jobs`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `uuid` | string | Unique |
| `connection` | text | |
| `queue` | text | |
| `payload` | longText | |
| `exception` | longText | |
| `failed_at` | timestamp | Defaults to current |

### `sessions`
| Column | Type | Notes |
|--------|------|-------|
| `id` | string | PK |
| `user_id` | bigint | Nullable, indexed |
| `ip_address` | string(45) | Nullable |
| `user_agent` | text | Nullable |
| `payload` | longText | |
| `last_activity` | integer | Indexed |

### `password_reset_tokens`
| Column | Type | Notes |
|--------|------|-------|
| `email` | string | Primary key |
| `token` | string | |
| `created_at` | timestamp | Nullable |

### `notifications`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Nullable, cascade on delete (added later) |
| `from_user_id` | FK → users | Cascade on delete |
| `to_user_id` | FK → users | Cascade on delete |
| `title` | string | |
| `body` | text | Nullable (added later) |
| `message` | text | |
| `type` | string | |
| `read_at` | timestamp | Nullable (added later) |
| `severity` | string | Nullable (added later) |
| `status` | string | Default `unread` |
| timestamps | | |

> Indexes: `(to_user_id, status)`, `(from_user_id, to_user_id)`.

---

## Users & security (3)

### `users`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `first_name` | string | |
| `middle_name` | string | Nullable |
| `last_name` | string | |
| `date_of_birth` | date | Nullable |
| `gender` | string | Nullable |
| `nationality` | string | Nullable |
| `blood_type` | string | Nullable |
| `address` | text | Nullable |
| `email` | string | Nullable, unique |
| `phone` | string(20) | Nullable, unique |
| `email_verified_at` | timestamp | Nullable |
| `password` | string | |
| `two_factor_secret` | text | Nullable |
| `two_factor_recovery_codes` | text | Nullable |
| `two_factor_confirmed_at` | timestamp | Nullable |
| `role` | enum(admin, therapist, patient) | Default `therapist` |
| `is_active` | boolean | Default `true` |
| `portal_enabled_at` | timestamp | Nullable |
| `account_claimed_at` | timestamp | Nullable (added later) |
| `otp_code` | string(255) | Nullable |
| `otp_expires_at` | timestamp | Nullable |
| `otp_attempts` | unsignedInteger | Default 0 |
| `login_attempts` | integer | Default 0 |
| `last_login_at` | timestamp | Nullable |
| `locked_until` | timestamp | Nullable |
| `blocked_at` | timestamp | Nullable |
| `remember_token` | string | |
| `deleted_at` | timestamp | Soft deletes (added later) |
| timestamps | | |

> Removed by later migrations: `account_activated`, `activated_at`, `is_temporary_password`.
> Functional indexes: `LOWER(last_name)`, `LOWER(first_name)`.

### `device_fingerprints`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `fingerprint_hash` | string(64) | |
| `browser_name` | string(100) | Nullable |
| `os_name` | string(100) | Nullable |
| `ip_address` | string(45) | Nullable |
| `session_id` | string(255) | Nullable |
| `last_seen_at` | timestamp | Nullable |
| `created_at` | timestamp | Nullable |
| `updated_at` | timestamp | Nullable |

> Unique `(user_id, fingerprint_hash)`; indexes on `session_id`, `user_id`, `fingerprint_hash`.

### `account_activation_tokens`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `token_hash` | string(64) | Unique |
| `expires_at` | timestamp | |
| `consumed_at` | timestamp | Nullable |
| timestamps | | |

> Index: `(user_id, consumed_at)`.

---

## Therapists (1)

### `therapist_profiles`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Unique, cascade on delete |
| `type` | enum(Physical Therapist) | |
| `license_nb` | string | Nullable |
| `clinic_address` | string | Nullable |
| `storage_used_bytes` | unsignedBigInteger | Default 0 |
| `currency` | string | Default `USD` |
| `subscription_ends_at` | timestamp | Nullable (added later) |
| `max_patients` | unsignedInteger | Nullable (added later) |
| `max_storage` | unsignedInteger | Nullable, MB (added later) |
| timestamps | | |

> Removed by later migration: `storage_quota_mb` (value migrated into `max_storage`).

---

## Patients & relationships (4)

### `patients`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `therapist_id` | FK → therapist_profiles | Cascade on delete |
| `file_no` | string | Unique |
| `mother_name` | string | Nullable |
| `father_name` | string | Nullable |
| `family_tel` | text | Nullable |
| `emergency_contact_name` | string | Nullable |
| `emergency_contact_relation` | string | Nullable |
| `workplace` | string | Nullable |
| `work_phone` | string | Nullable |
| `insurance_provider` | string | Nullable |
| `insurance_holder_name` | string | Nullable |
| `insurance_phone` | string | Nullable |
| `pmh` | text | Nullable |
| `family_history` | text | Nullable |
| `general_health_status` | text | Nullable |
| `activities_personal` | text | Nullable |
| `activities_work` | text | Nullable |
| `activities_devices` | text | Nullable |
| `profession` | string | Nullable |
| `educational_level` | string | Nullable |
| `marital_status` | string | Nullable |
| `nb_children` | unsignedInteger | Nullable |
| `reffered_by` | string | Nullable |
| `referred_date` | date | Nullable |
| `diagnosis` | text | Nullable |
| `first_visit_date` | date | Nullable |
| `note` | text | Nullable |
| `clinical_note` | text | Nullable |
| `is_active` | boolean | Default `true` |
| `reports_access_status` | string | Default `not_applicable` |
| `pending_since` | timestamp | Nullable |
| `care_team_notice_dismissed_at` | timestamp | Nullable (added later) |
| `deleted_at` | timestamp | Soft deletes |
| timestamps | | |

> Unique `(user_id, therapist_id)`; indexes on `therapist_id`, `is_active`, `deleted_at`.

### `patient_therapist_visits`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `patient_id` | FK → patients | Cascade on delete |
| `therapist_id` | FK → therapist_profiles | Cascade on delete |
| `first_visited_at` | timestamp | Nullable |
| `last_visited_at` | timestamp | Nullable |
| `visits_count` | unsignedInteger | Default 1 |
| `is_active` | boolean | Default `true` |
| `invite_status` | string(20) | Nullable |
| `invited_at` | timestamp | Nullable |
| `note` | text | Nullable |
| timestamps | | |

> Unique `(patient_id, therapist_id)`; index `(therapist_id, patient_id)`.

### `patient_document`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete (patient owner) |
| `file_path` | string | |
| `file_name` | string | |
| `file_type` | string | |
| `file_size` | unsignedBigInteger | Nullable, bytes |
| `formatted_file_size` | string(32) | Nullable |
| `file_hash` | string(64) | Nullable, SHA-256 |
| `category` | string | Nullable |
| `uploaded_by` | FK → users | Cascade on delete |
| timestamps | | |

> Index: `(user_id, category)`.

### `guardian_patients`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `guardian_user_id` | FK → users | Cascade on delete |
| `patient_id` | FK → patients | Cascade on delete |
| `relationship` | string | |
| timestamps | | |

> Unique `(guardian_user_id, patient_id)`.

---

## Patient medical history (4)

### `medical_history`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `chronic_disease` | text | Nullable |
| `allergies` | text | Nullable |
| `since` | date | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

### `medication_history`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `medicationm_name` | text | (column name as in migration) |
| `dosage` | text | Nullable |
| `frequency` | string | Nullable |
| `start_date` | date | Nullable |
| `end_date` | date | Nullable |
| timestamps | | |

### `surgical_history`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `surgery_name` | text | |
| `surgery_date` | date | Nullable |
| `hospital` | text | Nullable |
| `surgeon` | text | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

### `previous_rehabilation`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `condition` | text | |
| `treatment_type` | string | Nullable |
| `duration` | string | Nullable |
| `clinic` | text | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

---

## Cases / injuries (5)

### `injuries`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete (patient) |
| `therapist_id` | FK → users | Cascade on delete |
| `template_id` | FK → templates | Nullable, null on delete |
| `title` | string | Nullable |
| `diagnose` | text | Nullable |
| `injury_type` | string | Nullable |
| `body_area` | string | Nullable |
| `severity` | string | Nullable |
| `cause` | text | Nullable |
| `injury_date` | date | Nullable |
| `end_date` | date | Nullable |
| `status` | string | Nullable |
| `notes` | text | Nullable |
| `report_generated_at` | timestamp | Nullable (added later) |
| timestamps | | |

> Indexes: `(user_id, therapist_id)`, `(template_id, status)`, `(user_id, status)`.

### `injury_documents`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `injury_id` | FK → injuries | Cascade on delete |
| `file_path` | string | |
| `file_name` | string | Nullable |
| `file_type` | string | |
| `file_size` | unsignedBigInteger | Nullable, bytes |
| `formatted_file_size` | string(32) | Nullable |
| `file_hash` | string(64) | Nullable |
| `category` | string | Nullable |
| `uploaded_by` | FK → users | Cascade on delete |
| timestamps | | |

> Index: `(injury_id, category)`.

### `injury_physical_assessments`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `injury_id` | FK → injuries | Cascade on delete |
| `pain_level` | unsignedTinyInteger | Nullable |
| `inspection` | text | Nullable |
| `palpation` | text | Nullable |
| `rom_data` | json | Nullable |
| `strength_data` | json | Nullable |
| `medications_for_problem` | text | Nullable |
| `functional_limitations` | text | Nullable |
| `sensory_motor_reflexes` | text | Nullable |
| `ergo_gait` | text | Nullable |
| timestamps | | |

### `injury_psychological`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `injury_id` | FK → injuries | Cascade on delete |
| `stress_level` | unsignedTinyInteger | Nullable |
| `motivation_level` | unsignedTinyInteger | Nullable |
| `mental_barriers` | text | Nullable |
| `compliance_level` | text | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

### `injury_lifestyles`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `injury_id` | FK → injuries | Cascade on delete |
| `physical_activities_level` | string | Nullable |
| `work_type` | string | Nullable |
| `sleep_quality` | string | Nullable |
| `diet_quality` | string | Nullable |
| `smoking` | string | Nullable |
| `alcohol` | string | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

---

## Templates & dynamic forms (4)

### `templates`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Nullable, null on delete |
| `name` | string | |
| `desc` | text | Nullable |
| `is_default` | boolean | Default `false` |
| `type` | enum(system, custom) | Default `custom` |
| `level` | enum(patient, case, session) | Default `case` |
| timestamps | | |

### `template_fields`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `template_id` | FK → templates | Cascade on delete |
| `label` | string | |
| `field_key` | string | |
| `type` | string | |
| `required` | boolean | Default `false` |
| `option_json` | json | Nullable |
| `order_indx` | unsignedInteger | Default 0 |
| timestamps | | |

> Unique `(template_id, field_key)`; index `(template_id, order_indx)`.

### `form_entries`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `template_id` | FK → templates | Nullable, null on delete |
| `patient_user_id` | FK → users | Nullable, null on delete |
| `injury_id` | FK → injuries | Nullable, cascade on delete, unique |
| `session_id` | FK → workout_sessions | Nullable, null on delete |
| `therapist_id` | FK → users | Nullable, null on delete |
| `filled_at` | timestamp | Nullable |
| timestamps | | |

### `form_answers`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `form_entry_id` | FK → form_entries | Cascade on delete |
| `template_field_id` | FK → template_fields | Cascade on delete |
| `value` | longText | Nullable |
| timestamps | | |

> Unique `(form_entry_id, template_field_id)`.

---

## Exercises & workout sessions (5)

### `exercise`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Nullable, null on delete |
| `name` | string | |
| `desc` | text | Nullable |
| `instructions` | text | Nullable |
| `target_munscle` | string | Nullable |
| `body_area` | string | Nullable |
| `difficulety_klevel` | string | Nullable |
| `equipment_needed` | string | Nullable |
| `is_active` | boolean | Default `true` |
| `is_default` | boolean | Default `true` |
| timestamps | | |

> Indexes: `name`, `(body_area, target_munscle)`.

### `exercises_image`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `exercise_id` | FK → exercise | Cascade on delete |
| `image_url` | string | |
| `order_idx` | unsignedInteger | Default 0 |
| timestamps | | |

### `workout_sessions`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `injury_id` | FK → injuries | Cascade on delete |
| `therapist_id` | FK → users | Cascade on delete |
| `session_date` | date | |
| `pain_level_before` | unsignedTinyInteger | Nullable |
| `pain_level_after` | unsignedTinyInteger | Nullable |
| `progression_evaluation` | text | Nullable |
| `duration_minutes` | unsignedInteger | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

> Indexes: `(injury_id, session_date)`, `(therapist_id, session_date)`.

### `session_exercise`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `session_id` | FK → workout_sessions | Cascade on delete |
| `exercise_id` | FK → exercise | Cascade on delete |
| `reps` | unsignedInteger | Nullable |
| `sets` | unsignedInteger | Nullable |
| `weight` | decimal(8,2) | Nullable |
| `duration_seconds` | unsignedInteger | Nullable |
| `eequipment` | string | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

> Unique `(session_id, exercise_id)`.

### `session_documents`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `session_id` | FK → workout_sessions | Cascade on delete |
| `file_url` | string | |
| `file_type` | string | |
| `uploaded_by` | FK → users | Cascade on delete |
| timestamps | | |

> Index: `(session_id, file_type)`.

---

## Appointments (1)

### `appointment_schedules`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `therapist_id` | FK → therapist_profiles | Cascade on delete |
| `patient_id` | FK → patients | Nullable, null on delete |
| `guest_patient_name` | string(150) | Nullable |
| `injury_id` | FK → injuries | Nullable, null on delete |
| `date` | date | |
| `time` | time | |
| `duration` | smallInteger | Default 45 |
| `type` | string | |
| `status` | string | Default `scheduled` |
| `notes` | text | Nullable |
| `workout_session_id` | FK → workout_sessions | Nullable, null on delete |
| `close_job_id` | string | Nullable |
| timestamps | | |

> Indexes: `(therapist_id, date)`, `(therapist_id, status)`, `(date, time, status)`, `(patient_id)`.

---

## Subscriptions & payments (4)

### `subscription_plans`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `name` | string | Unique |
| `price` | decimal(10,2) | |
| `max_patients` | unsignedInteger | Default 100 |
| `max_storage_mb` | unsignedInteger | Default 1024 |
| `desc` | text | Nullable |
| `is_active` | boolean | Default `true` |
| `has_1_month` | boolean | Default `false` (added later) |
| `has_3_month` | boolean | Default `false` (added later) |
| `has_6_month` | boolean | Default `false` (added later) |
| `has_12_month` | boolean | Default `false` (added later) |
| timestamps | | |

### `discount_subscription_plans`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `subscription_plan_id` | FK → subscription_plans | Cascade on delete |
| `has_1_month` | boolean | Default `false` |
| `has_3_month` | boolean | Default `false` |
| `has_6_month` | boolean | Default `false` |
| `has_12_month` | boolean | Default `false` |
| `is_active` | boolean | Default `true` |
| `expiry_date` | date | Nullable |
| `discount_type` | string | |
| `discount_value` | decimal(10,2) | |
| timestamps | | |

> Indexes: `(subscription_plan_id, is_active)`, `expiry_date`.

### `subscriptions`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `therapist_id` | FK → users | Cascade on delete |
| `plan_id` | FK → subscription_plans | Nullable, null on delete |
| `duration` | unsignedTinyInteger | Nullable, months (1/3/6/12) |
| `plan_json` | json | Nullable, plan snapshot |
| `discount_json` | json | Nullable, discount snapshot |
| `discount_id` | FK → discount_subscription_plans | Nullable, null on delete |
| `total_price` | decimal(10,2) | Default 0 |
| `cancelled_at` | timestamp | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

> Removed by later migrations: `status`, `start_date`, `end_date`, `renewal_date`, `auto_renew`, `trial_ends_at`. Indexes: `therapist_id`.

### `payments`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `subscription_id` | FK → subscriptions | Cascade on delete |
| `amount` | decimal(10,2) | |
| `currency` | string(3) | Default `USD` |
| `payment_provider` | string | |
| `transaction_id` | string | Nullable, unique |
| `status` | enum(pending, paid, failed, overdue, refunded) | Default `pending` |
| `paid_at` | timestamp | Nullable |
| `failed_at` | timestamp | Nullable |
| `invoice_number` | string | Nullable |
| `provider_response` | json | Nullable |
| `notes` | text | Nullable |
| timestamps | | |

> Indexes: `(subscription_id, status)`, `(payment_provider, status)`.

---

## Finance / transactions (2)

### `transaction_categories`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `therapist_id` | FK → therapist_profiles | Nullable, cascade on delete |
| `type` | string | `income` \| `expense` |
| `name` | string | |
| timestamps | | |

> Index: `(therapist_id, type)`.

### `transactions`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `therapist_id` | FK → therapist_profiles | Cascade on delete |
| `transaction_category_id` | FK → transaction_categories | Restrict on delete |
| `type` | string | `income` \| `expense` (denormalized) |
| `description` | string | Nullable |
| `amount` | decimal(10,2) | |
| `transaction_date` | date | |
| timestamps | | |

> Indexes: `(therapist_id, transaction_date)`, `(therapist_id, type)`.

---

## Storage & quotas (3)

### `file_usage`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete (file owner) |
| `uploaded_by` | FK → users | Nullable, null on delete |
| `source_type` | string | Default `patient_document` (e.g. `injury_document`) |
| `source_id` | unsignedBigInteger | Nullable, originating row id |
| `file_name` | string | Nullable |
| `file_size` | unsignedBigInteger | Default 0, bytes |
| `file_path` | string | Nullable |
| timestamps | | |

> Central data center for all storage uploads. Indexes: `user_id`, `uploaded_by`, `(source_type, source_id)`.

### `quota_limits`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `therapist_id` | FK → users | Cascade on delete |
| `number` | unsignedInteger | Nullable, generic count |
| `type` | string(48) | Default `generic` (e.g. days, files, storage) |
| `note` | text | Nullable |
| timestamps | | |

> Index: `(therapist_id, id)`.

### `add_validity_days`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `therapist_id` | FK → users | Cascade on delete |
| `therapist_profile_id` | bigint | Plain column (FK constraint dropped later) |
| `days` | unsignedSmallInteger | Days added to subscription |
| `notes` | text | Nullable |
| timestamps | | |

> Removed by later migration: `ends_at`. Index: `(therapist_id, id)`.

---

## System & admin (4)

### `admin_settings`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `maintenance_mode` | boolean | Default `false` |
| `payment_reminder` | boolean | Default `true` |
| `expiry_reminders` | boolean | Default `true` |
| timestamps | | |

### `audit_logs`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Nullable, null on delete |
| `action` | string | |
| `entity_type` | string | Nullable |
| `entity_id` | unsignedBigInteger | Nullable |
| `old_values` | json | Nullable |
| `new_values` | json | Nullable |
| `ip_address` | string(45) | Nullable |
| `user_agent` | text | Nullable |
| timestamps | | |

> Indexes: `(entity_type, entity_id)`, `(user_id, action)`.

### `system_errors`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `message_stack_trace` | longText | |
| `url` | string | Nullable |
| `user_id` | FK → users | Nullable, null on delete |
| timestamps | | |

> Index: `user_id`.

### `reminders`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `user_id` | FK → users | Cascade on delete |
| `title` | string | |
| `desc` | text | Nullable |
| `remind_at` | timestamp | |
| `status` | string | Default `pending` |
| timestamps | | |

> Indexes: `(user_id, remind_at)`, `(user_id, status)`.

---

## Data-only migrations (no schema change)

| Migration | Purpose |
|-----------|---------|
| `2026_06_16_000001_cleanup_orphaned_income_rent_category.php` | Remove orphaned `transaction_categories` row |
| `2026_06_16_000002_consolidate_utility_expense_categories.php` | Merge utility expense categories |
| `2026_06_16_000003_cleanup_orphaned_internet_custom_category.php` | Remove orphaned internet category row |
| `2026_06_20_000003_backfill_account_claimed_at_for_activated_patients.php` | Backfill `users.account_claimed_at` |

---

## Alphabetical index (48 tables)

1. `account_activation_tokens`
2. `add_validity_days`
3. `admin_settings`
4. `appointment_schedules`
5. `audit_logs`
6. `cache`
7. `cache_locks`
8. `device_fingerprints`
9. `discount_subscription_plans`
10. `exercise`
11. `exercises_image`
12. `failed_jobs`
13. `file_usage`
14. `form_answers`
15. `form_entries`
16. `guardian_patients`
17. `injuries`
18. `injury_documents`
19. `injury_lifestyles`
20. `injury_physical_assessments`
21. `injury_psychological`
22. `job_batches`
23. `jobs`
24. `medical_history`
25. `medication_history`
26. `notifications`
27. `password_reset_tokens`
28. `patient_document`
29. `patient_therapist_visits`
30. `patients`
31. `payments`
32. `previous_rehabilation`
33. `quota_limits`
34. `reminders`
35. `session_documents`
36. `session_exercise`
37. `sessions`
38. `subscription_plans`
39. `subscriptions`
40. `surgical_history`
41. `system_errors`
42. `template_fields`
43. `templates`
44. `therapist_profiles`
45. `transaction_categories`
46. `transactions`
47. `users`
48. `workout_sessions`
