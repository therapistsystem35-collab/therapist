# Therapist ID foreign-key audit

**Source:** full scan of [`database/migrations`](../../../database/migrations)  
**Updated:** 2026-07-02  
**Scope:** columns named `therapist_id` (or therapist ownership) that point at `therapist_profiles.id` instead of `users.id`

---

## Summary

| Status | Count |
|--------|------:|
| `therapist_id` → `therapist_profiles` (should be `users`) | **4** |
| `therapist_id` → `users` (correct) | **8** |
| Legacy `therapist_profile_id` column (FK removed) | **1** |

**Intended model:** `therapist_profiles.user_id` is the link to `users`. Any column that means “which therapist owns this row” should store **`users.id`**, not `therapist_profiles.id`, so auth, subscriptions, quotas, and injuries all use the same identifier.

---

## Tables that reference therapist via `therapist_profiles` (needs refactor)

These migrations define `therapist_id` with `->constrained('therapist_profiles')`:

| Table | Column | Nullable | Migration | Notes |
|-------|--------|----------|-----------|-------|
| ~~`patients`~~ | ~~`therapist_id`~~ | — | — | **Migrated** — now `users.id` via [`2026_07_02_000001_migrate_patients_therapist_id_to_users.php`](../../../database/migrations/2026_07_02_000001_migrate_patients_therapist_id_to_users.php). |
| `patient_therapist_visits` | `therapist_id` | no | [`2026_04_29_000003_create_patient_therapist_visits_table.php`](../../../database/migrations/2026_04_29_000003_create_patient_therapist_visits_table.php) | Unique `(patient_id, therapist_id)`. |
| `appointment_schedules` | `therapist_id` | no | [`2026_04_29_000033_create_appointment_schedules_table.php`](../../../database/migrations/2026_04_29_000033_create_appointment_schedules_table.php) | Partial indexes on `(therapist_id, date)` and `(therapist_id, status)`. |
| `transaction_categories` | `therapist_id` | **yes** | [`2026_06_15_000001_create_transaction_categories_table.php`](../../../database/migrations/2026_06_15_000001_create_transaction_categories_table.php) | `NULL` = global/system category; non-null = per-therapist category. |
| `transactions` | `therapist_id` | no | [`2026_06_15_000002_create_transactions_table.php`](../../../database/migrations/2026_06_15_000002_create_transactions_table.php) | Indexed with `transaction_date` and `type`. |

**Refactor pattern (per table):**

1. Migration: `UPDATE … SET therapist_id = (SELECT user_id FROM therapist_profiles WHERE id = …)` then drop FK and re-add `->constrained('users')`.
2. Update Eloquent `belongsTo` / repositories that resolve profile ↔ user.
3. Rebuild indexes/uniques that include `therapist_id`.

---

## Tables already using `users.id` for `therapist_id` (correct)

| Table | Column | Migration |
|-------|--------|-----------|
| `patients` | `therapist_id` | [`2026_04_29_000002_create_patients_table.php`](../../../database/migrations/2026_04_29_000002_create_patients_table.php) (migrated [`2026_07_02_000001`](../../../database/migrations/2026_07_02_000001_migrate_patients_therapist_id_to_users.php)) |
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

Mixed semantics force extra lookups in application code (`TherapistProfile::where('user_id', …)` vs direct `auth()->id()`), for example:

- Patient count / assign-plan checks use **profile id** from `patients.therapist_id`.
- Subscriptions, quotas, injuries, and `file_usage.uploaded_by` use **user id**.

Aligning the five tables above to `users.id` would let therapist scoping use one identifier everywhere.
