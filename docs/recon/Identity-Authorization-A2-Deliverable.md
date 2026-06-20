# Task A2 — Identity authorization → fill-blanks-then-locked + claim

**Date:** 2026-06-20  
**Scope:** Rewrite therapist identity-edit authorization to `account_claimed_at` + per-field blank rule. Remove 2-hour phone grace and post-creation lock from the identity-edit path.

---

## Task 0 — Recon findings

### 1. Current authorization & callers

**Core service:** `PatientIdentityService::updateSharedIdentity()` → `assertActorAuthorized()` → `therapistCanUpdateFields()`.

| Caller | `actorRole` | `therapistPatientRecordId` (removed in A2) |
|--------|-------------|---------------------------------------------|
| `app/Filament/Patient/Pages/Profile.php` | `UserRole::Patient` | Never passed |
| `app/Filament/Physio/Patients/Pages/PatientProfile.php` → `persistPhone()` | `UserRole::Therapist` | Passed `(int) $patient->id` |
| `AdminPatientService::updateIdentity()` | N/A | **Does not use the action** — writes via repository directly (admin always allowed on that path) |

Unit tests call `UpdateSharedPatientIdentityAction::execute()` via `runSharedIdentityUpdate()` helper.

### 2. Mechanisms to remove (prior build)

| Mechanism | Location | Notes |
|-----------|----------|-------|
| 2-hour phone grace | `PatientIdentityService::PHONE_GRACE_HOURS` (L23), `isWithinTherapistPhoneGraceWindow()` (L125–134), phone branch in `therapistCanUpdateFields()` (L178–198) | **Removed from authorization path.** `isWithinTherapistPhoneGraceWindow()` kept temporarily for physio UI (`PatientProfile::getCanEditPhoneProperty`) — A3 will replace. |
| `therapistPatientRecordId` grace scoping | Action, interface, service signatures; `PatientProfile::persistPhone()` call site; test helper | **Fully removed.** |
| Post-creation lock (9 fields always denied) | `THERAPIST_POST_CREATION_LOCKED_FIELDS` + blanket deny in `therapistCanUpdateFields()` (L201–203) | **Removed.** This was the effective identity gate — **not** a literal `account_activated` column check. No `account_activated` reference existed in `PatientIdentityService`. |
| `therapistOwnsPatientRecord()` | Only used for grace-window phone scoping | **Removed** with grace logic. |

**Unexpected references:** None outside identity-edit path + physio UI grace helpers. `account_activated` elsewhere is portal activation / resend SMS — untouched.

### 3. Field blankness checks

Authorization evaluates **current DB state** via `$user = User::query()->findOrFail($userId)` loaded before auth. Checks run on **actually changed fields** (`resolveChangedFields()` output), not raw DTO presence.

| Field | Blank when |
|-------|------------|
| `first_name`, `last_name`, `middle_name`, `gender`, `phone`, `email`, `nationality`, `blood_type` | `null` or `''` |
| `date_of_birth` | `null` only (Carbon instance = set) |
| `address` | `null` or `''` on decrypted model attribute (`'encrypted'` cast — safe, not ciphertext) |

### 4. Context for rule evaluation

- Target user loaded fresh from DB at start of `updateSharedIdentity()`.
- Authorization moved to run **after** `resolveChangedFields()` so unchanged submissions skip auth and therapists aren't blocked for no-op resubmits of already-set fields.
- Blank check uses `$user->{$field}` on the loaded model — not client-supplied old values.

### 5. Partial vs whole-call behavior (pre-change)

The action already used **whole-call rejection**: `assertActorAuthorized()` runs before any writes; a single denied field → `abort(403)` → zero DB changes. **Preserved.**

---

## Task 1 — Authorization rewrite

**File:** `app/Domains/Patients/Services/PatientIdentityService.php`

New therapist rule in `therapistCanUpdateFields()`:

1. Precondition: `therapistLinkedToUser()` (unchanged).
2. If `account_claimed_at !== null` → deny all fields.
3. For each changed field: must be in `SHARED_IDENTITY_FIELDS` and `fieldIsBlank($user, $field)`.

New helper: `fieldIsBlank()` — per-field emptiness as table above.

Removed from auth path: `PHONE_GRACE_HOURS` usage in therapist checks, `therapistPatientRecordId`, `THERAPIST_POST_CREATION_LOCKED_FIELDS`, `therapistOwnsPatientRecord()`.

Per-field audit logging unchanged (`patient.identity_field_updated`, one row per changed field).

---

## Task 2 — Callers updated

| File | Change |
|------|--------|
| `UpdateSharedPatientIdentityAction.php` | Dropped `$therapistPatientRecordId` param |
| `IPatientIdentityService.php` | Dropped param from `updateSharedIdentity()` |
| `PatientProfile.php` → `persistPhone()` | Dropped named `therapistPatientRecordId` arg |
| `Profile.php` (patient) | No change needed (never passed param) |
| `AdminPatientService` | No change (bypasses action) |

**UI not redesigned (A3):** `PatientProfile` still uses `isWithinTherapistPhoneGraceWindow()` for `canEditPhone` / save guard. Backend now enforces claim + blank rule independently.

**Minimal test fix:** `PatientProfilePageTest` grace-window save test uses `phone => null` so backend fill-blank rule aligns when UI allows save.

---

## Partial vs whole-call decision

**Whole-call rejection** — if any changed field fails therapist authorization, the entire update is denied with HTTP 403 and no fields are written. Verified by mixed-field test (blank `blood_type` + set `first_name` → neither persists).

---

## Task 3 — Tests

**File:** `tests/Unit/Domains/Patients/Actions/UpdateSharedPatientIdentityActionTest.php`

Replaced grace-window tests with:

- therapist + unclaimed + blank field → success + audit
- therapist + unclaimed + set field → 403
- therapist + claimed → 403 even for blank field
- unlinked therapist → 403
- patient (claimed) → success
- guardian → success
- admin → success
- mixed blank + set → whole-call 403, no partial write
- phone/email/address blank-fill cases
- audit behavior preserved

**Grep clean (identity-edit path):**

```
therapistPatientRecordId  → 0 matches (removed)
THERAPIST_POST_CREATION   → 0 matches (removed)
```

Remaining grace references (UI-only, flagged for A3):

- `PatientIdentityService::isWithinTherapistPhoneGraceWindow()` + `PHONE_GRACE_HOURS`
- `PatientProfile::getCanEditPhoneProperty()`
- `PatientProfilePageTest` UI grace assertions

**Full suite:** 1240 passed, 0 failed (8064 assertions).

---

## Deviations

1. **`isWithinTherapistPhoneGraceWindow()` retained** on service/interface for physio UI compilation — not used in authorization. A3 removes UI dependency and can delete the method.
2. **Physio UI still time-gates phone edit** while backend now gates on claim + blank. A patient with a phone already set can see "Edit phone" within grace UI but backend would 403 on change; a patient with null phone outside grace UI cannot save even though backend would allow fill. A3 aligns UI with new rule.
3. **Admin identity edits** continue via `AdminPatientService::updateIdentity()` (repository direct write), not `UpdateSharedPatientIdentityAction`. Admin "always allowed" unchanged.

---

## Related fields (unchanged)

| Field / behavior | Status |
|------------------|--------|
| `account_claimed_at` stamp (A1) | Unchanged |
| `account_activated` first-login flip | Unchanged |
| `is_active` gate | Unchanged |
| Patient/guardian/admin permissions | Always allowed (unchanged) |
