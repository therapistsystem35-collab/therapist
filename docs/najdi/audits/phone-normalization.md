# Phone normalization & lookup performance — Phase 1 recon

**Date:** 2026-09-10  
**Scope:** Recon only — no application code changes.  
**Goal:** Map full-table PHP phone matching, normalization contracts, schema, data shapes, and migration risks before adding `users.phone_normalized`.

---

## Executive summary

TheraLink resolves “same phone, different formatting” by loading large user sets into PHP and comparing `PhoneE164Normalizer::comparable()` strings. That pattern appears in **four hot paths** (login fallback, duplicate-phone guard, exact duplicate lookup, and add-patient search over cached or full patient-role lists). The `users.phone` column is **plain text** (not encrypted), with a **unique index on the raw string**, which does **not** guarantee uniqueness in comparable space.

**Recommendation for Phase 2:** Add nullable indexed `users.phone_normalized` populated on write/backfill with **`PhoneE164Normalizer::comparable()`** (the value already used for equality). Treat Phase 2 wording “E.164” as “canonical match key”; storage/display may remain mixed (`+961…`, `03…`, 8-digit local) on `users.phone`. Do **not** add a **unique** index on `phone_normalized` until backfill proves zero comparable collision groups (or policy explicitly handles soft-deleted rows holding numbers).

---

## 1. Call sites — full-table / in-memory phone matching

### 1.1 Primary offenders (load all users or all patient-role users)

| Location | Mechanism | When it runs |
|----------|-----------|--------------|
| `app/Domains/Users/Support/UserCredentialGuard.php:58-64` | `User::withTrashed()->whereNotNull('phone')->get()` then `contains()` with `normalizePhone()` (→ `comparable()`) | Register/update duplicate check: `phoneIsReserved()` |
| `app/Domains/Users/Support/UserCredentialGuard.php:98-103` | After narrow SQL miss: `User::query()->whereNotNull('phone')->get()->first(...)` with `comparable()` | Patient login when raw/`format()` variants do not exact-match `users.phone` |
| `app/Domains/Patients/Services/PatientSearchService.php:218-222` | `User::all()->first(...)` with `comparable()` on each row | `userByNormalizedPhone()` — duplicate detection & search fallback |
| `app/Domains/Patients/Services/AdminPatientService.php:240-242` | `User::query()->where('role', Patient)->get()` then filter/score in PHP with `comparable()` per row | Admin add-patient search (`searchUsersForCreate`) |
| `app/Domains/Patients/Repositories/PatientRepository.php:473-509` | `allUsersWithPatients()` caches `User::query()->where('role', Patient)->get()` (+ orphan merge) | Physio add-patient search primary candidate set (`PatientSearchService::search`) |

**Note:** `PatientSearchService` docblock / `IPatientSearchService` still mention decrypting every row; **`users.phone` is not encrypted** today (only `address` is encrypted on `User`). The cost is still **O(all users)** or **O(all patient-role users)** per call.

### 1.2 Indirect consumers (same expensive helpers)

These do not implement their own scans but **call** the helpers above:

| Caller | Method used |
|--------|-------------|
| `app/Providers/FortifyServiceProvider.php:68-69` | `findAuthenticatableByPhone()` — patient panel login |
| `app/Core/Auth/Services/LoginAttemptService.php:406` | `findAuthenticatableByPhone()` |
| `app/Core/Auth/Services/PasswordRecoveryService.php:128` | `findAuthenticatableByPhone()` |
| `app/Domains/Therapists/Support/TherapistFieldGuard.php:127` | `phoneIsReserved()` |
| `app/Domains/Users/Support/AdminUserFieldGuard.php:96` | `phoneIsReserved()` |
| `app/Domains/Patients/Services/AdminPatientService.php:167` | `phoneIsReserved()` on identity update |
| `app/Domains/Patients/Repositories/PatientRepository.php:662` | `phoneIsReserved()` in `createPatientUser()` after exact `where('phone', $phone)` miss |
| `app/Domains/Patients/Services/PatientIdentityService.php:478` | `userByNormalizedPhone()` in `assertPhoneUnique()` |
| `app/Domains/Patients/Services/GuardianService.php:30` | `userByNormalizedPhone()` before create |
| `app/Filament/Physio/Pages/PatientsList.php:1173-1178` | `phoneIsReserved()` then `userByNormalizedPhone()` in `checkPhoneDuplicate()` |
| `app/Filament/Admin/Pages/Patients.php:934` | `userByNormalizedPhone()` (duplicate check path) |
| `app/Domains/Patients/Services/PatientSearchService.php:155` | `userByNormalizedPhone()` when cached search returns zero matches |
| `app/Domains/Patients/Services/AdminPatientService.php:290` | same fallback in admin search |

### 1.3 Related but **not** full-table comparable scans

| Location | Behavior |
|----------|----------|
| `UserCredentialGuard::findAuthenticatableByPhone()` **lines 86-92** | **SQL first:** `phone = $input`, `phone = format($input)`, `phone = ltrim(comparable, '+')` — avoids scan only when stored value matches one of these literals |
| `PatientRepository::createPatientUser()` **654-656** | Exact `User::where('phone', $phone)->first()` before `phoneIsReserved()` |
| `PatientRepository::searchDropdown()` **560** | `users.phone LIKE %term%` — substring search, not normalization (would benefit from normalized column only if search UX requires it) |
| `PatientSearchService::matches()` / `score()` **241-247, 295-303** | In-memory `comparable()` on **already-loaded** candidate collections (physio cache or admin `get()`) |
| `AdminPatientService::userMatches()` / `userScore()` | Same pattern on admin candidate `get()` |
| `WaitingListPhoneNormalizer` + `contact_submissions.phone_digits` | Separate table; digit canonicalization for waiting-list dedup — **not** `users` lookup |
| `tests/Unit/Domains/Users/UserPhoneTest.php:73-87` | Legacy test uses patient collection + raw `===` on phone (not production auth path) |

### 1.4 Grep coverage

Searched: `normalizePhone`, `comparable(`, `phoneIsReserved`, `findAuthenticatableByPhone`, `userByNormalizedPhone`, `User::all()`, `whereNotNull('phone')->get()`.

**No additional `User::all()` phone loops** beyond `PatientSearchService::userByNormalizedPhone()`.

---

## 2. Normalization logic — `format()` vs `comparable()`

**Single implementation:** `app/Domains/Patients/Support/PhoneE164Normalizer.php`  
**Public entry points used in app:**

- `UserCredentialGuard::normalizePhone()` → `comparable()`
- `PatientSearchService::normalizePhone()` → `comparable()`
- `AdminPatientService` private `normalizePhone()` → `comparable()`
- Writes often use `format()` / `formatOrBlank()` in Filament and domain services

### 2.1 `format()` / `formatOrBlank()` — **storage-oriented**

Produces values persisted to `users.phone` (mixed shapes):

- International with `+`: Lebanon numbers via `normalizeInternationalDigits()` (trunk zero strip, 7-digit local padding edge cases) → often `+961…` or `0` + 7 digits for specific 7-digit NSN cases
- Bare 7-digit local → `0` + 7 digits (e.g. `3123456` → `03123456`)
- Bare 8-digit local → unchanged (e.g. `03123456`, `70333003`)
- Non-Lebanon `+` → `+{digits}`

**Tests (authoritative examples):** `tests/Unit/Domains/Patients/Support/PhoneNumberRulesTest.php`, `tests/Feature/Domains/Patients/Batch1ValidationFixesTest.php`

### 2.2 `comparable()` — **equality key for matching**

Used everywhere duplicate/search/login fallback compares “same number”:

1. Run `formatOrBlank()`; empty → `''`
2. If result starts with `+` and is Lebanon E.164 → extract local NSN; **7-digit local → prefix `0`**; else return local digits (8-digit mobile locals)
3. If result starts with `+` and not Lebanon → `+` + all digits
4. Else → digit string only (no `+`)

**Worked examples (from live `tinker` on normalizer, not DB):**

| Input | `format()` | `comparable()` |
|-------|------------|----------------|
| `+961 3 123456` | `+9613123456` | `03123456` |
| `03123456` | `03123456` | `03123456` |
| `3123456` | `03123456` | `03123456` |
| `+96170333003` | `+96170333003` | `70333003` |
| `96170333003` | `+96170333003` | `70333003` |
| `+96103720545` | `+9613720545` | `03720545` |
| `+9611844622` / `01844622` | `01844622` | `01844622` |
| `+12025551234` | `+12025551234` | `+12025551234` |

### 2.3 Can this “reliably map to E.164” for existing data?

**For matching:** Yes — **`comparable()` is the deliberate canonical equality key**; it aligns formats that humans treat as the same Lebanese local/international variants (see tests above).

**For strict E.164 storage:** **No single E.164 string for all rows.** Lebanon locals are often stored as **8-digit locals** (`70333003`, `03123456`) or **`+961…`**, per `format()` rules. `comparable()` intentionally **does not** always yield `+961…` (it yields local digits for Lebanon mobiles/landlines).

**Phase 2 implication:** If the column is named `phone_normalized`, populate it with **`comparable()` output** (or rename to `phone_comparable` in discussion). Using `format()` for the indexed column would **break** login/dedup parity with current behavior unless all call sites switch definition.

### 2.4 Known semantic gaps (document, do not “fix” in Phase 1)

- **`findAuthenticatableByPhone()` SQL branch** tries `format($input)` and digit variants, **not** `comparable()` directly — mismatch is why fallback scan exists.
- **`Rule::unique('users', 'phone')`** (`UserCredentialGuard::uniquePhoneRule()`) enforces **raw string** uniqueness, not comparable uniqueness — two rows could theoretically coexist with different raw strings and same comparable (blocked today only by PHP guards if both are tested).
- **Partial phone search** in add-patient flow uses `str_contains` on comparable strings over cached users — separate from exact duplicate lookup but still CPU on full candidate set.

---

## 3. Distinct raw formats in data

### 3.1 Local Docker database (queried 2026-09-10)

**Environment:** `docker compose` app container → PostgreSQL (development data, **not verified production**).

| Metric | Value |
|--------|------|
| Users with non-null/non-empty `phone` (incl. soft-deleted) | 52 |
| Distinct raw `phone` values | 52 |
| Distinct `comparable()` values | 52 |
| Comparable collision groups (2+ users → same comparable) | **0** |
| Raw pattern breakdown | 52 × `+961` + digits (compact E.164); 0 × 7-digit-only; 0 × 8-digit-local-only; 0 × other |

Sample stored values: `+96170333003`, `+96171110001`, `+9613720545`, etc.

### 3.2 Seed / test factories

- `database/factories/UserFactory.php`: `fake()->unique()->numerify('+961########')`
- Most feature tests use `+961…` or `fake()->unique()->e164PhoneNumber()`

**Production:** No production DB access in this recon. Treat local stats as **lower bound on format diversity**; legacy rows may include 8-digit locals per `BackfillLeadingZeroPhoneNumbers` command (`app/Console/Commands/BackfillLeadingZeroPhoneNumbers.php`).

---

## 4. Schema — `users.phone` constraints and indexes

**Migration:** `database/migrations/0001_01_01_000000_create_users_table.php`

```php
$table->string('phone', 20)->nullable()->unique();
```

- **Unique constraint:** `users_phone_unique` on **raw** `phone` (PostgreSQL unique index).
- **No** separate index on normalized form (column does not exist yet).
- **Soft deletes:** `phoneIsReserved()` uses `withTrashed()` — numbers on soft-deleted users still count as reserved in PHP even though login excludes trashed users (`FortifyServiceProvider`, `SoftDeletedUserCredentialsTest`).
- **Length:** 20 characters — sufficient for compact `+961…` and 8-digit locals; very long formatted strings are rejected earlier by validation on most write paths.

**Related (not `users`):** Waiting list / contact submissions use `phone_digits` with partial unique index for waiting-list dedup (`database/migrations/2026_08_22_190000_consolidate_waiting_list_into_contact_submissions.php`).

---

## 5. Other phone lookups (WhatsApp, reminders, admin UI)

These **read** `users.phone` (or formatted output) but do not use the full-table comparable scan today. They **benefit indirectly** once `phone_normalized` exists for consistent indexing and optional future SQL dedup at send time.

| Area | File / behavior | Normalization today |
|------|-----------------|---------------------|
| Patient login | `FortifyServiceProvider`, `UserCredentialGuard::findAuthenticatableByPhone()` | SQL variants + **full scan fallback** |
| Password recovery | `PasswordRecoveryService` | Same as login |
| WhatsApp login-ready | `SendLoginReadyMessageAction` — reads `$user->phone` trim | None at send |
| Therapist activation / resend | `ResendTherapistActivationAction`, `TherapistService` | Uses stored user phone |
| Appointment reminders | `AppointmentReminderRecipientResolver::validPhone()` | `formatOrBlank()` + E.164 regex before send |
| Portal activation | `AccountActivationService` | Validates with `PhoneNumberRules`, writes trimmed/formatted phone |
| Notification dispatcher | `NotificationDispatcher` — reads patient/guardian `User::phone` | Trim only |
| Admin/physio display & exports | Various Filament pages, `GenerateTherapistExportAction` | Display raw stored value |
| Patient dropdown search | `PatientRepository::searchDropdown()` | SQL `LIKE` on raw `users.phone` |
| Public waiting list / contact | `WaitingListPhoneNormalizer`, `ContactSubmissionRepository` | Digit pipeline on **submissions** table |

**Out of scope for Phase 2 (per user):** WhatsApp template SIDs, reminder scheduling logic — only ensure lookup/dedup paths use `phone_normalized`.

---

## 6. Migration risk — comparable collisions & uniqueness

### 6.1 Collision types

1. **Same comparable, different raw strings** (e.g. `+96170333003` vs `70333003`)  
   - Allowed by **current DB unique on raw** if both strings differ.  
   - Treated as **one person** by `phoneIsReserved()` / `userByNormalizedPhone()`.  
   - Backfill would assign **same** `phone_normalized` → **unique index on `phone_normalized` would fail** unless one row is merged or phone nulled.

2. **Soft-deleted user retains phone**  
   - `phoneIsReserved(..., withTrashed)` → intentional reservation.  
   - Multiple trashed + active rows with same comparable → collision on normalized unique.

3. **Normalization failure**  
   - `comparable()` returns `''` for invalid/blank-after-format — leave `phone_normalized` NULL; log row id + masked phone.

4. **International / edge locals**  
   - Non-Lebanon numbers comparable to `+{country}{nsn}` — generally stable if `format()` already accepted on write.

### 6.2 Local DB backfill simulation result

On current Docker data: **0 collision groups** → unique index on `phone_normalized` would succeed **for this dataset only**.

### 6.3 Recommended backfill policy (Phase 2)

1. Compute `comparable(raw phone)` for every non-empty `users.phone` (include `withTrashed()`).
2. **Log** (do not abort): normalization empty, collision group membership (list user ids + masked raw phones).
3. Apply **non-unique index** first; promote to **unique** only after product sign-off on soft-delete policy and collision report is empty in target environment.
4. Do **not** silently dedupe or overwrite — explicit ops decision for any collision group.

### 6.4 Existing maintenance command

`php artisan theralink:backfill-leading-zero-phone-numbers` mutates **raw** 7-digit all-numeric `users.phone` via `format()` — orthogonal to `phone_normalized` but should run **before** or be accounted for in backfill ordering on legacy datasets.

---

## 7. Write paths — must set `phone_normalized` in Phase 2

Any code path that sets `users.phone` should also set `phone_normalized = comparable(phone)` (centralize in one place — observer or shared mutator — per DDD preference).

| Path | Normalizes raw phone today? |
|------|----------------------------|
| Physio/admin add patient modals | `PhoneE164Normalizer::formatOrBlank()` / `format()` in `PatientsList`, `Patients` |
| Guardian create | `GuardianService` → `format()` |
| Therapist create/update | `TherapistService::normalizePhoneOrFail()` → `format()` |
| Admin/physio profile settings | `Settings`, `SystemSettings` — `format()` on physio profile |
| Admin therapist edit | `TherapistDetails` — `format()` |
| Patient portal profile | `Profile.php` — `formatOrBlank()` |
| Patient identity / admin identity | `PatientIdentityService`, `AdminPatientService` — often **trim**; UI may pre-normalize (`PatientDetail`) |
| `PatientService` updates | **trim** phone from DTO (relies on upstream validation) |
| `AccountActivationService` | validated phone written with `forceFill` |
| `CreateAdminUserAction` / admin user DTOs | **trim** via DTO; guard uses `phoneIsReserved()` |
| `PatientRepository::createPatientUser()` | uses passed phone as-is after guards |
| `BackfillLeadingZeroPhoneNumbers` | updates raw phone only |
| `MigratePhoneToUsers` (legacy) | copies plain phone from patients |

---

## 8. Phase 2 implementation checklist (for approval)

1. Migration: add `phone_normalized` `string`, nullable, indexed; keep `phone` unchanged.
2. Backfill command: comparable + collision/failure logging; no fail-fast on duplicates.
3. Write path: single source `PhoneE164Normalizer::comparable()` whenever `phone` changes.
4. Replace PHP loops with `where('phone_normalized', $comparable)` (and `withTrashed()` where `phoneIsReserved` requires it); keep optional narrow SQL fallback only if product wants belt-and-suspenders.
5. Update `uniquePhoneRule` / DB uniqueness strategy after collision report (likely unique on `phone_normalized` where not null, or app-level only if shared phones are allowed).
6. Tests: extend `AddPatientSearchMatchingTest`, auth tests, `UserPhoneTest`, collision/backfill cases.

---

## 9. References

- Prior draft notes: `phone-normalization-phase1-recon-audit.md` (repo root)
- Architecture: `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md` (plain-text unique `users.phone`)
- Waiting list digit dedup: `docs/najdi/audits/waiting-list-dedup-recon-2026-08-22.md`

---

**Phase 1 complete.** Awaiting approval before Phase 2 implementation.
