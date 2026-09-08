# Patient #29 Profile 500 — Phase 2b Fix

Date: 2026-09-08  
Prior docs: [Phase 1](./patient-29-profile-500-recon.md), [Phase 2a](./patient-29-profile-500-phase2-recon.md)  
Mode: **Fix + regression tests + repair plan. No commit/push.**

---

## 0. Executive summary

| Item | Outcome |
|------|---------|
| **Step 1 — bypass mechanism in shared-identity path** | **No field-key mismatch or cast exclusion found.** Every hop uses literal column key `'address'`; `User::$casts` unconditionally includes `'address' => 'encrypted'`. |
| **Step 2 — reproduction test** | **Tests written; not executed in agent session** (no Docker/Postgres in WSL). Code analysis + `PatientEncryptionTest` precedent indicate **`forceFill()->save()` encrypts correctly** on current `dev`. Production User #29 corruption is **not reproducible from current source** — treat as **isolated / possibly transient** (single row, scan clean, deploy predates incident). |
| **Step 3 — code fix** | **Admin bypass closed:** `AdminPatientRepository::updateUserIdentity()` now uses `findOrFail()->forceFill()->save()`. **No change to `PatientIdentityService`** — shared path already correct. |
| **Step 4 — data repair** | **Not run from agent** (no VPS SSH key). Command documented below for Najdi on production VPS. |
| **Step 5 — regression tests** | Added raw-column encryption assertions in unit + feature tests (see §5). |
| **Full Pest suite** | **Not run** — blocked by missing Postgres/Docker in agent WSL session (see §6). |

---

## 1. Step 1 — Data-flow trace (read-only)

### 1.1 Physio payload → DTO

**`ManagesPatientSubjectiveSections::buildPortalIdentitySaveData()`** (lines 1048–1063):

| UI property | Service field arg | DTO property |
|-------------|-------------------|--------------|
| `profileForm_address` | `'address'` (literal) | `address:` |

**`portalFieldPayload($user, 'address', …)`** (1066–1074): passes through `'address'` unchanged; returns submitted string or `null` if locked/unchanged.

### 1.2 DTO → service array

**`UpdateSharedPatientIdentityData`** (`app/Domains/Patients/DTO/Patient/UpdateSharedPatientIdentityData.php:19`):

```php
public ?string $address = null,
```

**`UpdateSharedPatientIdentityAction::execute()`** (lines 24–35): forwards `$data->address` unchanged into service.

**`PatientIdentityService::buildCandidateUpdates()`** (394–398):

```php
if ($data->address !== null) {
    $trimmed = trim($data->address);
    $updates['address'] = $trimmed !== '' ? $trimmed : null;
}
```

Filtered by `array_intersect_key(..., SHARED_IDENTITY_FIELDS)` — `'address'` is in that list (line 36).

### 1.3 `$changedFields` → `forceFill`

**`resolveChangedFields()`** (417–450): keys are column names from `$candidateUpdates`; for address:

```php
$changed['address'] = ['old' => $oldValue, 'new' => $newValue];
```

**Persist** (85–89):

```php
$user->forceFill(array_map(
    static fn (array $values): mixed => $values['new'],
    $changedFields,
))->save();
```

`forceFill` receives `['address' => 'tarik matar', …]` — key matches `$casts` and `$fillable`.

### 1.4 User model casts

**`User::casts()`** (`app/Domains/Users/Models/User.php:83–101`):

- `'address' => 'encrypted'` — **unconditional**
- No `getCasts()` override, no `Attribute::make()` accessor/mutator on `address`
- No `encryptUsing()` / `withoutEncryption()` anywhere in `app/`

**Conclusion:** Current code has **no key mismatch and no conditional cast stripping**. The Aug-26 therapist save **should** have encrypted via Eloquent. Plaintext in DB is **not explained by present source**; only User #29 affected per production scan.

---

## 2. Step 2 — Reproduction tests (written)

### 2.1 New / updated tests

| Test | File | What it covers |
|------|------|----------------|
| Therapist action raw encryption | `tests/Unit/Domains/Patients/Actions/UpdateSharedPatientIdentityActionTest.php` | `stores therapist-filled address encrypted at rest` — mirrors audit scenario (`tarik matar`) |
| Patient action raw encryption | Same file | `allows a patient to update nationality blood type and address` — adds `assertRawColumnEncrypted` |
| Therapist fill-blank | Same file | `treats encrypted address as blank…` — adds `assertRawColumnEncrypted` |
| Livewire overview save | `tests/Feature/Filament/Physio/PatientProfilePageTest.php` | `stores therapist overview address encrypted at rest` — full `saveOverviewDetails` chain |
| Admin identity save | `tests/Feature/Filament/Admin/AdminPatientDetailPageTest.php` | `stores admin identity address encrypted at rest` — validates repository fix |

### 2.2 Expected result on `dev`

Based on Laravel `setAttribute` + encrypted cast behavior (same as passing `PatientEncryptionTest`), **all new tests should PASS** on current code **without** `PatientIdentityService` changes.

If they **fail**, that would indicate a reproducible regression — none observed in static analysis.

### 2.3 Agent execution status

**BLOCKED** — WSL session has PHP 8.3.6 (project requires ≥8.4.1) and no Docker/Postgres (`Host: postgres` / `127.0.0.1:5432` unreachable).

---

## 3. Step 3 — Code fix applied

### 3.1 Admin bypass (confirmed secondary bug)

**File:** `app/Domains/Patients/Repositories/AdminPatientRepository.php`

**Before (bypassed casts):**

```php
User::query()->where('id', $userId)->update($data);
```

**After (cast-respecting):**

```php
User::query()->findOrFail($userId)->forceFill($data)->save();
```

This closes the path that logged `patient.identity_updated` (admin Patient Detail) and could write plaintext `address`.

### 3.2 Shared-identity path (`PatientIdentityService`)

**No change.** Trace confirms correct keys and Eloquent save; changing this layer would be unnecessary unless reproduction tests fail on CI/VPS.

---

## 4. Step 4 — Data repair (User #29)

**Production scan:** only User `#29` has non-ciphertext `users.address`.

Run on VPS (after deploying the admin fix):

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml \
  exec app php artisan tinker --execute="
    \$user = \App\Domains\Users\Models\User::find(29);
    \$user->forceFill(['address' => 'tarik matar'])->save();
    \$raw = \Illuminate\Support\Facades\DB::table('users')->where('id', 29)->value('address');
    dump(['raw_prefix' => substr((string) \$raw, 0, 4), 'decrypted' => \$user->fresh()->address]);
  "
```

**Verify:**

- Raw column starts with `eyJ`
- `$user->fresh()->address === 'tarik matar'`
- `/patient-dashboard/profile` and admin patient-detail render without `DecryptException`

**Agent status:** Not executed (SSH permission denied from agent shell). Najdi to run on active VPS session.

---

## 5. Step 5 — Regression tests summary

Uses shared helper `assertRawColumnEncrypted()` from `tests/Unit/Domains/Support/helpers.php`:

```php
expect($raw)->not->toBe($plaintext)->and((string) $raw)->toStartWith('eyJ');
```

Admin feature test inlines the same assertion via `DB::table('users')->value('address')`.

---

## 6. Pest suite execution

**Not run in agent session.**

Reasons:

1. PHP 8.3.6 vs required ≥8.4.1 (`vendor/composer/platform_check.php`)
2. No Docker Desktop WSL integration / no local Postgres

**Commands for Najdi (VPS or local Docker):**

```bash
# Targeted new tests first
docker compose exec app php artisan test \
  tests/Unit/Domains/Patients/Actions/UpdateSharedPatientIdentityActionTest.php \
  tests/Feature/Filament/Physio/PatientProfilePageTest.php \
  tests/Feature/Filament/Admin/AdminPatientDetailPageTest.php

# Full suite — two consecutive identical runs (standing policy)
docker compose exec app php artisan test
docker compose exec app php artisan test
```

Report pass/fail/skip counts from both full runs before merge.

---

## 7. Diff summary

| File | Change |
|------|--------|
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | `update()` → `findOrFail()->forceFill()->save()` |
| `tests/Unit/Domains/Patients/Actions/UpdateSharedPatientIdentityActionTest.php` | +1 test; +2 `assertRawColumnEncrypted` on existing cases |
| `tests/Feature/Filament/Physio/PatientProfilePageTest.php` | +1 Livewire overview address encryption test |
| `tests/Feature/Filament/Admin/AdminPatientDetailPageTest.php` | +1 admin identity address encryption test |

**Not changed:** `PatientIdentityService.php`, production data (pending Najdi repair command).

---

## 8. Recommended merge order

1. Najdi runs targeted + full Pest (×2) on Docker/VPS.
2. Deploy code to production.
3. Run User #29 repair tinker (§4).
4. Smoke-test profile + admin patient-detail for User #29.
5. Najdi commits when satisfied.

---

**Stopped after tests documentation — awaiting Najdi review. No commit or push.**
