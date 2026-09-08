# Patient #29 Profile 500 — Phase 2a Recon (Locate Bypass)

Date: 2026-09-08  
Patient: Israa Adel Madi (User `#29`, file `P-0010`)  
Mode: **Phase 2a read-only — no code, migration, or data changes.**  
Prior doc: [`patient-29-profile-500-recon.md`](./patient-29-profile-500-recon.md) (Phase 1)

---

## 0. Executive summary

| Item | Finding |
|------|---------|
| **Confirmed write event** | `audit_logs.id = 559` — `patient.identity_field_updated`, field `address`, value `tarik matar`, `actor_role: therapist`, `2026-08-26 23:12:02`. Companion event `id = 558` (same second): nationality `Lebanese`. |
| **Confirmed corrupt row** | Production `users.address = 'tarik matar'` (raw plaintext; `NOT LIKE 'eyJ%'`). Decrypt throws `DecryptException: The payload is invalid.` on read. |
| **Actual write path (not Phase 1 hypothesis)** | Therapist **Physio subjective-info** portal identity save → `UpdateSharedPatientIdentityAction` → `PatientIdentityService::updateSharedIdentity()`. **Not** `AdminPatientRepository::updateUserIdentity()` (that logs `patient.identity_updated`). |
| **Write mechanism in current code** | `$user->forceFill([...])->save()` at `PatientIdentityService.php:86–89` — **Eloquent path that should apply the `'address' => 'encrypted'` cast.** Not `User::query()->update()`. |
| **Secondary bypass (still real, different audit action)** | Admin Patient Detail → `AdminPatientService::updateIdentity()` → `AdminPatientRepository::updateUserIdentity()` uses `User::query()->where(...)->update($data)` at lines 89–91 — **bypasses casts**; logs `patient.identity_updated`. Did **not** cause User #29 corruption per audit trail. |
| **Encrypted fields on `users`** | **Only `address`** has `'encrypted'` cast. Nationality/blood_type/etc. are plain strings — therapist fill of those fields is expected plaintext in DB. |
| **Corruption scan** | User `#29` confirmed. **Full-table scan not run from agent session** (VPS SSH key unavailable). SQL + command documented in §9 for Najdi. |
| **Open paradox** | Current `forceFill()->save()` path *should* encrypt; production has plaintext matching audit plaintext exactly. Phase 2b must verify raw DB after therapist save in tests + confirm deployed commit on 2026-08-26. |
| **Status** | **Stopped — awaiting Najdi approval on fix scope before code or data changes.** |

---

## 1. Production evidence (VPS-confirmed)

### 1.1 Raw column

```text
users.address = 'tarik matar'   -- plaintext, fails LIKE 'eyJ%'
```

### 1.2 Stack trace (patient profile)

```text
Illuminate\Contracts\Encryption\DecryptException: The payload is invalid.
  Encrypter->decrypt('tarik matar', false)
  Model->fromEncryptedString('tarik matar')
  Model->castAttribute('address', 'tarik matar')
URL: https://theralink.cloud/patient-dashboard/profile
user_id: 29
```

Admin patient-detail view throws the same underlying `DecryptException` when rendering `$user->address` in the Identity & Contact card.

### 1.3 Audit trail (`entity_id = 29`, identity actions)

| id | action | created_at | new_values |
|----|--------|------------|------------|
| 1380 | `patient.identity_updated` | 2026-09-08 10:11:20 | *(empty)* |
| 558 | `patient.identity_field_updated` | 2026-08-26 23:12:02 | `{"field":"nationality","value":"Lebanese","actor_role":"therapist"}` |
| 559 | `patient.identity_field_updated` | 2026-08-26 23:12:02 | `{"field":"address","value":"tarik matar","actor_role":"therapist"}` |

**Interpretation:** The corrupting write was **2026-08-26** by a therapist filling blank nationality + address on the Physio patient profile. The **2026-09-08** admin event only attempted to load/render identity (including the already-corrupt address) and failed on decrypt — it did not introduce the plaintext.

---

## 2. Audit action emitter — sole source of `patient.identity_field_updated`

**File:** `app/Domains/Patients/Services/PatientIdentityService.php`  
**Lines:** 107–122 (inside `updateSharedIdentity()`)

```php
foreach ($auditEntries as $entry) {
    $this->auditLogService->log(
        'patient.identity_field_updated',
        $user,
        $actorUserId,
        [ /* old */ ],
        [
            'field' => $entry['field'],
            'value' => $this->serializeAuditValue($entry['new']),
            'actor_role' => $actorRole,
        ],
    );
}
```

**Grep confirmation:** This string appears only in `PatientIdentityService.php` (plus docs/tests referencing it). No other code path emits this audit action.

---

## 3. Therapist entry point — full call chain

### 3.1 UI / page

| Layer | Location |
|-------|----------|
| **Filament page** | `app/Filament/Physio/Patients/Pages/PatientSubjectiveInfo.php` — uses trait `ManagesPatientSubjectiveSections` |
| **View (Overview tab)** | `resources/views/filament/physio/patients/folders/subjective-info.blade.php:313` — `submitMethod: 'saveOverviewDetails'` |
| **Identity fields partial** | `resources/views/filament/physio/patients/_portal-identity-fields.blade.php:196–204` — address textarea `wire:model="profileForm_address"` when `canTherapistEditIdentityField('address')` |

Route pattern: Physio panel → patient subjective info → **Overview → Identity & Contact** → Save (`saveOverviewDetails`).

### 3.2 Livewire save methods

**File:** `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php`

| Method | Lines | Delegates to |
|--------|-------|--------------|
| `saveOverviewDetails()` | 506–508 | `executeOverviewSave()` |
| `savePortalIdentity()` | 498–500 | `executePortalIdentitySave()` |
| `savePhone()` | 493–495 | `savePortalIdentity()` → `executePortalIdentitySave()` |

Both overview and portal-identity saves call `UpdateSharedPatientIdentityAction` when identity fields changed:

- **Overview path:** lines 571–582 (`executeOverviewSave`)
- **Portal-only path:** lines 651–656 (`executePortalIdentitySave`)

Actor role is set at lines 573–575 / 647–649:

```php
$actorRole = auth()->user()?->isAdmin()
    ? UserRole::Admin->value
    : UserRole::Therapist->value;
```

For User #29, audit shows `actor_role: therapist` → therapist saved via overview/portal identity on subjective-info.

### 3.3 Payload construction (therapist fill-blank-only)

**File:** `ManagesPatientSubjectiveSections.php`

| Step | Lines | Behavior |
|------|-------|----------|
| `buildPortalIdentitySaveData()` | 1048–1063 | Builds `UpdateSharedPatientIdentityData`; address from `portalFieldPayload($user, 'address', ...)` |
| `portalFieldPayload()` | 1066–1074 | Returns submitted value only if `canTherapistEditIdentityField()` and field would change |
| `canTherapistEditIdentityField()` (trait) | 342–354 | Delegates to `PatientIdentityService::canTherapistEditIdentityField()` |

**Service rule** (`PatientIdentityService.php:138–152`): therapist may edit a shared identity field **only when blank** (plus special phone/guardian handoff cases). This explains why nationality and address were both writable and logged at the same timestamp — both were null/blank on User #29.

### 3.4 Action → service

| Class | File | Lines |
|-------|------|-------|
| `UpdateSharedPatientIdentityAction` | `app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php` | 18–42 — name-casing + delegate |
| `PatientIdentityService::updateSharedIdentity()` | `app/Domains/Patients/Services/PatientIdentityService.php` | 44–127 |

---

## 4. Write mechanism — exact persistence code

### 4.1 Therapist / shared identity path (actual corrupting path)

**File:** `app/Domains/Patients/Services/PatientIdentityService.php`  
**Lines:** 85–89

```php
DB::transaction(function () use ($user, $changedFields): void {
    $user->forceFill(array_map(
        static fn (array $values): mixed => $values['new'],
        $changedFields,
    ))->save();
});
```

| Question | Answer |
|----------|--------|
| Uses `User::query()->update()`? | **No** |
| Uses `DB::table('users')->update()`? | **No** |
| Uses Eloquent `$user->forceFill()->save()`? | **Yes** |
| Should `'address' => 'encrypted'` cast apply? | **Yes** — `User` model cast at `app/Domains/Users/Models/User.php:100`; `address` in `$fillable` (line 69). Laravel `setAttribute()` encrypts before storing in `$this->attributes` (framework `HasAttributes.php:1107–1108`). |

**Git history:** `PatientIdentityService` has used `forceFill()->save()` since introduction in commit `c82ed2df` (2026-06-20), same commit that added `'address' => 'encrypted'` on `User`.

### 4.2 Admin identity path (secondary bypass — not User #29 writer)

**File:** `app/Domains/Patients/Repositories/AdminPatientRepository.php`  
**Lines:** 83–91

```php
public function updateUserIdentity(int $userId, array $data): void
{
    DB::transaction(function () use ($userId, $data): void {
        User::query()
            ->where('id', $userId)
            ->update($data);   // ← bypasses Eloquent casts
    });
}
```

Called from `AdminPatientService::updateIdentity()` (`app/Domains/Patients/Services/AdminPatientService.php:173–184`), which includes `address` in the update array (line 183).

**Admin UI entry:** `app/Filament/Admin/Pages/PatientDetail.php:241` → `$this->service->updateIdentity(...)`.

**Audit action:** `patient.identity_updated` (not `identity_field_updated`).

---

## 5. The encryption paradox (needs Phase 2b resolution)

Production facts:

1. Audit `559` proves `PatientIdentityService::updateSharedIdentity()` ran for address with plaintext `tarik matar`.
2. Audit runs **after** the save (lines 107–122), so the DB write completed.
3. Raw DB column contains that same plaintext — **not** Laravel ciphertext (`eyJ...`).

Current source code uses Eloquent save with encrypted cast — **which should write ciphertext**. Possible explanations to verify in Phase 2b:

| # | Hypothesis | How to verify |
|---|------------|---------------|
| A | **Deploy mismatch** — production on 2026-08-26 ran code without `'address' => 'encrypted'` on `User` (or pre-`c82ed2df` service) while audit action already existed | Check deployed image/git SHA on VPS for Aug 26 window |
| B | **Latent test gap** — therapist/patient shared-identity saves never assert raw-column encryption; bug exists but undetected | Add `assertRawColumnEncrypted('users', …, 'address', …)` to `UpdateSharedPatientIdentityActionTest` + Physio feature test; run on PHP 8.4 |
| C | **Admin bypass re-corrupts on any subsequent admin save** — separate from #29 root cause but same symptom | Admin save with address populated → query update → plaintext overwrite of previously valid ciphertext |

**Note:** Audit logs intentionally store **plaintext** `value` in JSON (`serializeAuditValue()` returns the in-memory value before/at save). Audit plaintext alone does not prove DB plaintext — but in this case DB matches audit exactly.

---

## 6. Encrypted fields on `users` — scope beyond `address`

**File:** `app/Domains/Users/Models/User.php` — `casts()` method

| Column | Cast | Encrypted? |
|--------|------|------------|
| `address` | `'encrypted'` | **Yes — only encrypted column on `users`** |
| `first_name`, `last_name`, `middle_name`, `phone`, `email`, `nationality`, `blood_type`, `gender`, `date_of_birth`, etc. | date / enum / hashed (password only) / none | **No** |

**Implication:** The therapist fill-blank flow can write nationality/blood_type/phone/etc. as plaintext without any encryption concern. **Only `address` in `SHARED_IDENTITY_FIELDS` requires ciphertext at rest.**

Other tables (`patients`, `injuries`, `workout_sessions`, etc.) have many encrypted columns — but those are **not** touched by `PatientIdentityService` / `UpdateSharedPatientIdentityAction`.

---

## 7. Actor roles reaching `UpdateSharedPatientIdentityAction`

| Actor | Entry point | File | `actor_role` in audit |
|-------|-------------|------|------------------------|
| **Therapist** | Physio subjective-info overview/portal save | `ManagesPatientSubjectiveSections.php` | `therapist` |
| **Admin (via Physio UI)** | Same subjective-info page when admin impersonates/navigates physio | Same trait; `isAdmin()` → `UserRole::Admin` | `admin` |
| **Patient (self)** | Patient portal profile save | `app/Filament/Patient/Pages/Profile.php:327` | `patient` |
| **Guardian (patient role)** | Same Profile page, ward account | `Profile.php` (guardian authorized in service) | `patient` |
| **Guardian phone transfer** | `TransferGuardianPortalAccessAction` | phone-only via same action | `patient` |

**Therapist restrictions:** May fill **blank** fields only (`PatientIdentityService::therapistCanUpdateFields()`, lines 258–281). Cannot overwrite an existing address.

**Patient / admin restrictions:** Patient (or guardian) may edit own/ward identity freely when authorized. Admin may edit any field at any time (`assertActorAuthorized`, lines 239–240).

---

## 8. Corruption scan — plaintext `users.address` rows

### 8.1 SQL

```sql
SELECT id, address LIKE 'eyJ%' AS looks_encrypted, left(address, 40) AS preview
FROM users
WHERE address IS NOT NULL AND address != '' AND address NOT LIKE 'eyJ%';
```

### 8.2 VPS command

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml \
  exec postgres psql -U therapist -d therapist -c \
  "SELECT id, address LIKE 'eyJ%' AS looks_encrypted, left(address, 40) AS preview FROM users WHERE address IS NOT NULL AND address != '' AND address NOT LIKE 'eyJ%';"
```

### 8.3 Results

| User id | Status | preview |
|---------|--------|---------|
| **29** | **Confirmed corrupt** (plaintext `tarik matar`) | `tarik matar` |
| *others* | **Not scanned in this session** — agent SSH to VPS returned `Permission denied (publickey,password)` | Run command above on VPS |

**Request:** Najdi — please run §8.2 and append full result set before Phase 2b data repair, so we know whether User #29 is isolated or part of a wider backfill gap.

---

## 9. Test coverage gap

| Test | Asserts decrypted `$user->address`? | Asserts raw DB ciphertext? |
|------|--------------------------------------|----------------------------|
| `PatientEncryptionTest` — factory create | Yes | **Yes** (`assertRawColumnEncrypted`) |
| `UpdateSharedPatientIdentityActionTest` — patient updates address | Yes (line 255) | **No** |
| `UpdateSharedPatientIdentityActionTest` — therapist fill blank address | Yes (line 425) | **No** |
| `PatientProfilePageTest` — physio overview save | Checks blood_type only | **No address save assertion** |

This gap allowed a potential encrypt-on-save failure in the shared-identity path to reach production undetected.

---

## 10. Phase 2b fix scope (proposal — NOT implemented)

**Awaiting Najdi approval.** Suggested scope:

1. **Data repair (User #29 + any scan hits):** Re-encrypt or null out corrupt `users.address` values (prefer re-encrypt from known plaintext `tarik matar` if that value is confirmed correct).
2. **Close admin bypass:** Route `AdminPatientService::updateIdentity()` through Eloquent save (or delegate to `UpdateSharedPatientIdentityAction`) so `address` always passes encrypted cast.
3. **Investigate shared-identity path:** Run `assertRawColumnEncrypted` test for therapist + patient address saves; if test passes locally but prod failed, focus on deploy/version mismatch; if test fails, fix `PatientIdentityService` persistence.
4. **Optional backfill:** Run / extend `php artisan encrypt:existing-patient-data` (already includes `User.address` per `EncryptExistingPatientData.php:43`) after code fix.
5. **Regression tests:** Physio `saveOverviewDetails` with address fill + raw column check; admin identity save + raw column check.

---

## 11. Phase 1 correction

Phase 1 hypothesized admin `AdminPatientRepository::updateUserIdentity()` as the **primary** corrupting path for User #29. **Phase 2a audit evidence refutes that for this incident** — the write was therapist `patient.identity_field_updated` via `PatientIdentityService`. The admin query-update bypass remains a **valid secondary bug** for any patient whose address is saved through Admin Patient Detail.

---

**Phase 2a complete — stopped before code or data changes. Awaiting Najdi approval on §10 scope.**
