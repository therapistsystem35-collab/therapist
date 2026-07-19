# Therapist ID foreign-key audit

**Source:** full scan of [`database/migrations`](../../../database/migrations)  
**Updated:** 2026-07-02  
**Scope:** columns named `therapist_id` (or therapist ownership) that point at `therapist_profiles.id` instead of `users.id`

---

## Summary

| Status | Count |
|--------|------:|
| `therapist_id` → `therapist_profiles` (should be `users`) | **0** |
| `therapist_id` → `users` (correct) | **12** |
| Legacy `therapist_profile_id` column (FK removed) | **1** |

**Intended model:** `therapist_profiles.user_id` is the link to `users`. Any column that means “which therapist owns this row” should store **`users.id`**, not `therapist_profiles.id`, so auth, subscriptions, quotas, and injuries all use the same identifier.

---

## Tables that reference therapist via `therapist_profiles` (needs refactor)

These migrations define `therapist_id` with `->constrained('therapist_profiles')`:

| Table | Column | Nullable | Migration | Notes |
|-------|--------|----------|-----------|-------|
| ~~`patients`~~ | ~~`therapist_id`~~ | — | — | **Migrated** — now `users.id` via [`2026_07_02_000001_migrate_patients_therapist_id_to_users.php`](../../../database/migrations/2026_07_02_000001_migrate_patients_therapist_id_to_users.php). |
| ~~`patient_therapist_visits`~~ | ~~`therapist_id`~~ | — | — | **Migrated** — now `users.id` via [`2026_07_02_000002_migrate_patient_therapist_visits_therapist_id_to_users.php`](../../../database/migrations/2026_07_02_000002_migrate_patient_therapist_visits_therapist_id_to_users.php). |
| ~~`appointment_schedules`~~ | ~~`therapist_id`~~ | — | — | **Migrated** — now `users.id` via [`2026_07_02_000003_migrate_appointment_schedules_therapist_id_to_users.php`](../../../database/migrations/2026_07_02_000003_migrate_appointment_schedules_therapist_id_to_users.php). |
| ~~`transaction_categories`~~ | ~~`therapist_id`~~ | — | — | **Migrated** — now `users.id` via [`2026_07_02_000004_migrate_transaction_categories_therapist_id_to_users.php`](../../../database/migrations/2026_07_02_000004_migrate_transaction_categories_therapist_id_to_users.php). `NULL` remains system category. |
| ~~`transactions`~~ | ~~`therapist_id`~~ | — | — | **Migrated** — now `users.id` via [`2026_07_02_000005_migrate_transactions_therapist_id_to_users.php`](../../../database/migrations/2026_07_02_000005_migrate_transactions_therapist_id_to_users.php). |

_All `therapist_id` ownership columns now reference `users.id`._

**Refactor pattern (per table):**

1. Migration: `UPDATE … SET therapist_id = (SELECT user_id FROM therapist_profiles WHERE id = …)` then drop FK and re-add `->constrained('users')`.
2. Update Eloquent `belongsTo` / repositories that resolve profile ↔ user.
3. Rebuild indexes/uniques that include `therapist_id`.

---

## Tables already using `users.id` for `therapist_id` (correct)

| Table | Column | Migration |
|-------|--------|-----------|
| `patients` | `therapist_id` | [`2026_04_29_000002_create_patients_table.php`](../../../database/migrations/2026_04_29_000002_create_patients_table.php) (migrated [`2026_07_02_000001`](../../../database/migrations/2026_07_02_000001_migrate_patients_therapist_id_to_users.php)) |
| `patient_therapist_visits` | `therapist_id` | [`2026_04_29_000003_create_patient_therapist_visits_table.php`](../../../database/migrations/2026_04_29_000003_create_patient_therapist_visits_table.php) (migrated [`2026_07_02_000002`](../../../database/migrations/2026_07_02_000002_migrate_patient_therapist_visits_therapist_id_to_users.php)) |
| `appointment_schedules` | `therapist_id` | [`2026_04_29_000033_create_appointment_schedules_table.php`](../../../database/migrations/2026_04_29_000033_create_appointment_schedules_table.php) (migrated [`2026_07_02_000003`](../../../database/migrations/2026_07_02_000003_migrate_appointment_schedules_therapist_id_to_users.php)) |
| `transaction_categories` | `therapist_id` | [`2026_06_15_000001_create_transaction_categories_table.php`](../../../database/migrations/2026_06_15_000001_create_transaction_categories_table.php) (migrated [`2026_07_02_000004`](../../../database/migrations/2026_07_02_000004_migrate_transaction_categories_therapist_id_to_users.php); nullable = system category) |
| `transactions` | `therapist_id` | [`2026_06_15_000002_create_transactions_table.php`](../../../database/migrations/2026_06_15_000002_create_transactions_table.php) (migrated [`2026_07_02_000005`](../../../database/migrations/2026_07_02_000005_migrate_transactions_therapist_id_to_users.php)) |
| `workout_sessions` | `therapist_id` | [`2026_04_29_000016_create_workout_sessions_table.php`](../../../database/migrations/2026_04_29_000016_create_workout_sessions_table.php) |
| `subscriptions` | `therapist_id` | [`2026_04_29_000029_create_subscriptions_table.php`](../../../database/migrations/2026_04_29_000029_create_subscriptions_table.php) |
| `form_entries` | `therapist_id` | [`2026_04_29_000031_create_form_entries_table.php`](../../../database/migrations/2026_04_29_000031_create_form_entries_table.php) |
| `quota_limits` | `therapist_id` | [`2026_06_25_000002_create_quota_limits_table.php`](../../../database/migrations/2026_06_25_000002_create_quota_limits_table.php) |
| `add_validity_days` | `therapist_id` | [`2026_06_23_000003_create_add_validity_days_table.php`](../../../database/migrations/2026_06_23_000003_create_add_validity_days_table.php) |

---

## Special case: `add_validity_days.therapist_profile_id`

| Table | Column | Current state | Migration |
|-------|--------|---------------|-----------|
| `add_validity_days` | `therapist_profile_id` | Column kept; **FK to `therapist_profiles` dropped** | Created in [`2026_06_23_000003`](../../../database/migrations/2026_06_23_000003_create_add_validity_days_table.php), FK removed in [`2026_06_23_000004_adjust_add_validity_days_table.php`](../../../database/migrations/2026_06_23_000004_adjust_add_validity_days_table.php) |

This table also has `therapist_id` → `users` (correct). The redundant `therapist_profile_id` column still stores profile IDs without a DB constraint — consider dropping it or aligning naming if profile snapshot is no longer needed.

---

## Not in scope (correct by design)

| Table | Column | References | Why |
|-------|--------|------------|-----|
| `therapist_profiles` | `user_id` | `users` | Profile belongs to user — correct direction. |
| `exercise` | `user_id` | `users` | Therapist who created the exercise (nullable); not named `therapist_id`. |
| `patient_document` / `injury_documents` / `session_documents` | `uploaded_by` | `users` | Uploader is a user, not a profile. |

---

## Inconsistency impact

All `therapist_id` ownership columns now store **`users.id`**, so therapist scoping can use `auth()->id()` everywhere without profile lookups. The only remaining legacy column is `add_validity_days.therapist_profile_id` (see special case above).

---

## Admin therapist hard-delete (application layer, Jul 2026)

**Path:** `DeleteTherapistAction` → `CheckTherapistDeletableAction` →
`TherapistDeletionGuardRepository` → `TherapistService::deleteTherapist()` → `User::forceDelete()`.

**Guard blocks** (raw `DB::table` counts; `patients` includes soft-deleted rows):

| Check | Message |
|-------|---------|
| `patients.therapist_id` | Patient relationship records |
| `patients.user_id` | Patient profile linked |
| `injuries.therapist_id` | Clinical injury records |
| `appointment_schedules.therapist_id` | Appointment records |
| `transactions.therapist_id` | Finance transaction records |

**When guard passes:** PostgreSQL `ON DELETE CASCADE` from `users.id` removes therapist-owned
rows (`therapist_profiles`, `subscriptions`, `payments`, `quota_limits`, `transactions`,
`transaction_categories`, etc.). Clinical tables (`patients`, `injuries`, …) are unreachable
because the guard blocks first.

**R2:** FK cascade does not delete Cloudflare R2 objects. The guarded path should not leave
clinical document rows (and thus no clinical R2 paths) — see `Storage & Documents` flow for
explicit blob deletion on document/case delete actions.
