# Task A3 — Therapist profile UI → align with claim + blank-field rule

**Date:** 2026-06-20  
**Scope:** Align physio `PatientProfile` portal identity UI with A2 authorization. Remove grace-window UI. Per-field editable/read-only state.

---

## Task 0 — Recon findings

### 1. Prior UI rendering (all-or-nothing + phone-only edit)

**File:** `resources/views/filament/physio/patients/profile.blade.php` (Portal identity section)

- Single blanket notice: *"Identity and contact details can only be set at creation…"*
- All 10 fields rendered **read-only** except phone
- Phone alone used Alpine `editingPhone` toggle gated by `$this->canEditPhone` (grace window)
- No per-field editable state for the other 9 fields

**Livewire (removed):**

```php
getCanEditPhoneProperty()      → isWithinTherapistPhoneGraceWindow($patient)
getIsPhoneGraceExpiredProperty() → !canEditPhone
savePhone()                    → grace guard + phone-only persist
```

### 2. Grace window implementation (removed)

| Symbol | Location |
|--------|----------|
| `PHONE_GRACE_HOURS` | `PatientIdentityService` — **deleted** |
| `isWithinTherapistPhoneGraceWindow()` | `PatientIdentityService` + `IPatientIdentityService` — **deleted** |
| `getCanEditPhoneProperty()` | `PatientProfile.php` — **deleted** |

### 3. `account_claimed_at` availability

- `PatientRepository::findForTherapist()` eager-loads `'user'` (includes all user columns).
- `getPatientProperty()` uses same path — **no extra query** per field check.
- `$patient->user->account_claimed_at` available on render and save.

### 4. Other UI surfaces

| Surface | Old concept reference | Action |
|---------|----------------------|--------|
| Physio `profile.blade.php` Portal identity | Blanket creation lock + grace phone notice | **Rewritten** |
| Physio `profile.blade.php` Social section | "Email can only be set at creation…" | **Updated copy** |
| `ActivationScaffoldingTest` | Asserted old creation-lock notice | **Updated** |
| Admin `PatientDetail` | Portal badges use `account_activated` only — not grace/lock | No change |
| Exports | No grace/creation-lock display text | No change |

---

## Task 1 — Per-field editable state

### Shared service API (`PatientIdentityService` / `IPatientIdentityService`)

| Method | Purpose |
|--------|---------|
| `SHARED_IDENTITY_FIELDS` (public const) | Single list of 10 field names |
| `isSharedIdentityFieldBlank(User, field)` | Same blank semantics as A2 auth |
| `canTherapistEditIdentityField(User, field)` | `account_claimed_at IS NULL` + field blank |
| `therapistIdentityFieldLockNotice(User, field)` | Returns notice copy or `null` |

**Deleted:** `PHONE_GRACE_HOURS`, `isWithinTherapistPhoneGraceWindow()`.

### Livewire (`PatientProfile.php`)

| Method | Purpose |
|--------|---------|
| `canTherapistEditIdentityField(string $field)` | Delegates to service via `$patient->user` |
| `therapistIdentityFieldLockNotice(string $field)` | Delegates to service |
| `getHasEditablePortalIdentityFieldsProperty()` | True when any field is editable |
| `savePortalIdentity()` | Saves all changed editable fields via `UpdateSharedPatientIdentityAction` |
| `assertNoLockedPortalIdentitySubmission()` | **403** if form changes a locked field (stale UI / race) |
| `savePhone()` | Alias → `savePortalIdentity()` |

### Blade

**New partial:** `resources/views/filament/physio/patients/_portal-identity-fields.blade.php`

Each of the 10 fields independently:
- **Editable** (blank + unclaimed) → input/select/textarea + section "Save portal identity" button
- **Read-only + set** → display value + *"Already set — only the patient or an admin can change this."*
- **Read-only + claimed** → display value + *"This patient has claimed their account — only they or an admin can update this."*

Removed: blanket creation notice, grace phone notice, Alpine phone-only edit toggle.

---

## Task 2 — Notice copy (locked)

| Condition | Copy |
|-----------|------|
| Field has value, account unclaimed | Already set — only the patient or an admin can change this. |
| Account claimed (`account_claimed_at` set) | This patient has claimed their account — only they or an admin can update this. |
| Field editable (blank + unclaimed) | No notice; normal input |

Section subtitle: *"Blank fields can be filled until the patient claims their account."*

---

## Task 3 — Other UI surfaces

- Social section email helper text updated (removed "at creation" wording).
- No admin/export badge changes required.

---

## UI ↔ backend agreement

| Case | UI | Backend (A2) |
|------|----|--------------|
| Unclaimed + blank field | Input shown | Allowed |
| Unclaimed + set field | Read-only + "Already set…" | 403 on submit |
| Claimed + any field (even blank) | Read-only + "claimed…" | 403 on submit |
| Stale UI (field locked after render) | May still show old input until refresh | `assertNoLockedPortalIdentitySubmission()` → 403 |

---

## Task 4 — Tests

**File:** `tests/Feature/Filament/Physio/PatientProfilePageTest.php`

Replaced grace-window tests with:
- Blank field + unclaimed → editable input + save button
- Set field + unclaimed → read-only + "Already set" notice
- Claimed account → read-only + "claimed" notice for all fields
- Blank phone save outside old grace window → succeeds (no time gate)
- Race: field locked in DB after render → `savePortalIdentity` → 403
- Emergency contact still editable when portal locked

**Grep clean (entire codebase):**

```
isWithinTherapistPhoneGraceWindow  → 0
PHONE_GRACE_HOURS                  → 0
THERAPIST_POST_CREATION_LOCKED     → 0
canEditPhone                       → 0
isPhoneGraceExpired                → 0
```

**Full suite:** 1246 passed, 0 failed (8081 assertions).

---

## Deviations

1. **`savePhone()` retained** as thin alias to `savePortalIdentity()` for any external callers; tests use `savePortalIdentity` directly.
2. **Portal badges** (`Portal active` / `Activation pending`) still keyed on `account_activated` / `portal_enabled_at` — correct for portal lifecycle, separate from identity-edit lock.
