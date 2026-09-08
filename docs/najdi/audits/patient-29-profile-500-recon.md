# Patient #29 Profile 500 — Phase 1 Recon

Date: 2026-09-08  
Patient: Israa Adel Madi (User `#29`, file `P-0010`, therapist Ghenwa Haris)  
Mode: **Phase 1 read-only — no code, migration, or data changes.**  
Failing routes:

- `/patient-dashboard/profile` → `App\Filament\Patient\Pages\Profile`
- `/admin-dashboard/patient-detail?patient={encrypted_id}` → Identity & Contact card on `App\Filament\Admin\Pages\PatientDetail`

---

## 0. Executive summary

| Item | Finding |
|------|---------|
| **Live stack trace** | **Not captured in this environment.** Local `storage/logs/laravel.log` (594k lines, last entry 2026-09-08) contains no hits for `/patient-dashboard/profile`, `/patient-dashboard/patient-detail`, `Profile.php`, `PatientDetail.php`, or `DecryptException`. Docker Desktop / app container / Postgres were not reachable from WSL during recon. The failure is almost certainly on **`therapist_testing` or production**, not the idle local `therapist` DB. |
| **Primary hypothesis (code + timeline)** | **`Illuminate\Contracts\Encryption\DecryptException`** when Eloquent decrypts `users.address` for User `#29`. Both failing pages read `$user->address` on every render. The admin identity save path writes address via **`User::query()->update()`**, bypassing the model’s `'address' => 'encrypted'` cast. The last audit event in the reported sequence — **`Patient Profile Updated` (admin)** — fits this failure mode if address was present in the edit form. |
| **Guardian transition bug?** | **`TransferGuardianPortalAccessAction` does not leave identity fields in a guardian-shaped state** that would uniquely break Profile rendering. It updates phone (via `UpdateSharedPatientIdentityAction`, encrypted correctly), soft-revokes the guardian link, clears guardian activation tokens, revokes guardian sessions, and optionally resends activation. **No address/nationality/blood_type mutation.** The transition itself is unlikely the direct throw site; **subsequent admin identity edit is the stronger suspect.** |
| **Isolation** | Bug is **data-specific to User `#29`**, but the **admin plaintext-address write path affects any patient** whose address is saved through Admin Patient Detail after being encrypted via portal/physio/shared identity actions. |
| **Phase 2** | Confirm with DB + LogBull, then fix admin write path (and optionally repair User `#29` row). **Stopped here pending Najdi approval.** |

---

## 1. Exception capture (logs / LogBull)

### 1.1 Attempts made

| Source | Result |
|--------|--------|
| `storage/logs/laravel.log` | Present (108 MB). Searched for `patient-dashboard/profile`, `patient-detail`, `Profile.php`, `PatientDetail.php`, `DecryptException`, `Israa`, `user_id":29` — **no matches**. Recent entries are scheduler noise (`physio_export_requests` missing locally). |
| Docker `app` container | **Unavailable** — `docker` not in WSL PATH; Docker Desktop pipe not connected. |
| LogBull UI `:4005` | **Not listening** on host. |
| `php artisan tinker` | **Blocked** — host PHP 8.3.6; project requires `>= 8.4.1`. |
| Direct Postgres (`therapist` / `therapist_testing`) | **Blocked** — no `psql` client; Postgres port not published / not running. |

### 1.2 Commands for Najdi to pull the real exception

**Inside app container (preferred):**

```bash
docker compose exec app sh -lc '
  rg -n "patient-dashboard/profile|admin-dashboard/patient-detail|DecryptException|InvalidFormatException" \
    storage/logs/laravel.log | tail -50
'
```

**LogBull** (filter `exception.uncaught`, URL contains `profile` or `patient-detail`, `user_id` = 29):

```text
url:/patient-dashboard/profile OR url:/admin-dashboard/patient-detail
```

**Expected exception if hypothesis holds:**

| Field | Expected value |
|-------|----------------|
| Class | `Illuminate\Contracts\Encryption\DecryptException` |
| Message | `The payload is invalid.` (or similar decrypt failure) |
| File / line | `vendor/laravel/framework/src/Illuminate/Encryption/Encrypter.php` (decrypt) → triggered from `Illuminate\Database\Eloquent\Concerns\HasAttributes` when reading `$user->address` |
| App frames | `Profile::fillFormFromSelection()` → `applyPortalContactToForm(..., $user->address)` **or** `patient-detail.blade.php` rendering `$user?->address` **or** `PatientDetail::startEditIdentity()` loading `$user->address` |

---

## 2. Database recon (queries to run — not executed here)

**Confirm target DB before running:**

```bash
docker compose exec app php artisan tinker --execute="echo config('database.connections.pgsql.database');"
```

Use `therapist_testing` or production as appropriate (local `.env` defaults to `therapist`).

### 2.1 User `#29` — full identity row

```sql
SELECT
  id, role, first_name, middle_name, last_name,
  date_of_birth, gender, nationality, blood_type,
  email, phone,
  length(address) AS address_len,
  left(address, 80) AS address_prefix,
  is_active,
  portal_enabled_at, account_claimed_at,
  last_login_at, created_at, updated_at, deleted_at
FROM users
WHERE id = 29;
```

**Decrypt probe (run in tinker on same APP_KEY as failing env):**

```php
$user = \App\Domains\Users\Models\User::find(29);
try {
    dump([
        'address' => $user->address,
        'nationality' => $user->nationality,
        'blood_type' => $user->blood_type,
        'dob' => $user->date_of_birth?->format('Y-m-d'),
    ]);
} catch (\Throwable $e) {
    dump(get_class($e), $e->getMessage(), $e->getFile(), $e->getLine());
}
```

**Address corruption check** — Laravel encrypted payloads are base64 JSON starting with `eyJ` (JSON `{"iv":...}`):

```sql
SELECT
  id,
  address IS NULL AS address_null,
  address = '' AS address_empty,
  address LIKE 'eyJ%' AS address_looks_encrypted
FROM users
WHERE id = 29;
```

If `address_looks_encrypted = false` and `address` is non-null/non-empty → **plaintext was written** → decrypt will 500.

### 2.2 Patient `P-0010`

```sql
SELECT p.*
FROM patients p
WHERE p.file_no = 'P-0010'
   OR p.user_id = 29;
```

Verify: `user_id = 29`, therapist matches Ghenwa Haris, no unexpected enum/cast columns on `patients` for identity (identity lives on `users`).

### 2.3 `guardian_patients` for this patient

```sql
SELECT gp.*,
       gu.first_name AS guardian_first, gu.last_name AS guardian_last, gu.phone AS guardian_phone
FROM guardian_patients gp
JOIN patients p ON p.id = gp.patient_id
LEFT JOIN users gu ON gu.id = gp.guardian_user_id
WHERE p.user_id = 29
   OR gp.guardian_user_id = 29;
```

**Expected after guardian → normal transition:**

- Row(s) for `patient_id` = P-0010’s `patients.id` should have **`revoked_at` set**, `revocation_reason` in (`phone_transfer`, `account_claimed`).
- User `#29` should **not** appear as `guardian_user_id` on an **active** (`revoked_at IS NULL`) link unless they are also someone else’s guardian.

**Note:** There is **no `account_type` column** on `users`. “Guardian vs normal patient account” is derived from:

- `guardian_patients` active links (`revoked_at IS NULL`)
- `users.account_claimed_at`
- Whether portal login phone is on the patient user vs guardian proxy

### 2.4 Phone / email uniqueness conflicts

```sql
SELECT id, first_name, last_name, phone, email, account_claimed_at
FROM users
WHERE phone = (SELECT phone FROM users WHERE id = 29)
   OR email = (SELECT email FROM users WHERE id = 29 AND email IS NOT NULL);
```

Uniqueness conflicts cause **validation errors on save**, not 500 on read — included for completeness.

### 2.5 Audit trail for User `#29` (correlate with failure)

```sql
SELECT id, action, actor_user_id, created_at, old_values, new_values
FROM audit_logs
WHERE entity_type LIKE '%User%'
  AND entity_id = 29
ORDER BY created_at DESC
LIMIT 30;
```

Look for: `patient.identity_updated` (admin), `patient.identity_field_updated` (portal/shared), `patient.guardian_portal_access_transferred`, `patient.account_claimed`, `patient.guardian_access_ended_on_claim`.

---

## 3. Shared code path (both failing pages)

Both pages render **portal identity fields from the `users` row** linked to the clinical `patients` record — not from `patients` clinical columns.

### 3.1 Patient portal — `Profile.php`

| Step | Location | What happens |
|------|----------|--------------|
| Mount | `Profile::mount()` | `visiblePatients()` loads own + active guardian-linked patients; `fillFormFromSelection()` hydrates form. |
| Identity hydrate | `Profile::fillFormFromSelection()` → `fillFormFromUser()` + `applyPortalContactToForm()` | Reads `$user->first_name`, `$user->date_of_birth`, **`$user->address`**, `$user->nationality`, `$user->blood_type`. |
| Render | `resources/views/filament/patient/pages/profile.blade.php` | `<x-nationality-select>` calls `NationalityHelper::options()` + `isoFor($value)` — tolerant of unknown nationality strings. |

**Guardian-specific UI** (`isEditingAsGuardian`, phone transfer modal) only applies when the logged-in user edits **another** user’s profile via an active `guardian_patients` link. After User `#29` claims their own account, they edit **self** — guardian UI should be **off**.

### 3.2 Admin — `PatientDetail.php` Identity & Contact

| Step | Location | What happens |
|------|----------|--------------|
| Mount | `PatientDetail::mount()` | `AdminPatientService::find($patientId)` → `AdminPatientRepository::findWithIdentity()` loads `User` + `patients` relationships. |
| View data | `PatientDetail::getViewData()` | Builds `$patient` display array; loads `$guardianLinks` (includes **revoked** rows — no `active()` scope). |
| Read-only card | `patient-detail.blade.php` ~246–305 | Renders name, DOB, gender, phone, email, nationality (`NationalityPreset::displayFor`), blood type, **`$user?->address`**, `hasKnownPassword()`. |
| Edit mode | `startEditIdentity()` / `saveIdentity()` | Loads/saves all identity fields including address. Save goes to **`AdminPatientService::updateIdentity()`** → **`AdminPatientRepository::updateUserIdentity()`**. |

### 3.3 What both pages share (failure surface)

Fields read on every successful identity render:

```
users.first_name, middle_name, last_name
users.date_of_birth  (date cast)
users.gender, nationality, blood_type, phone, email
users.address        (encrypted cast)  ← highest-risk
```

Pages that **work** for User `#29` (My Files, treatment, notifications) do **not** need to hydrate the full identity form or render the admin Identity card.

---

## 4. Guardian → normal transition review

### 4.1 `TransferGuardianPortalAccessAction` (patient-initiated phone transfer)

File: `app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php`

Sequence:

1. Validate guardian actor owns active `guardian_patients` link.
2. Optionally update patient phone via **`UpdateSharedPatientIdentityAction`** (Eloquent `forceFill()->save()` — **encrypted casts apply**).
3. Delete unconsumed activation tokens on **guardian** user if activation was previously guardian-routed.
4. **`RevokeGuardianAccessAction::executeForLink()`** — soft-revoke link (`revoked_at`, `revoked_by_user_id`, `revocation_reason = phone_transfer`), revoke guardian sessions.
5. Resend activation if patient has not completed activation.

**Does not touch:** address, nationality, blood_type, name, DOB, gender.

### 4.2 First-login claim (`LoginResponse::claimPortalAccountOnFirstLogin`)

On first successful login after activation:

- Sets `users.account_claimed_at`
- **`RevokeGuardianAccessAction::executeForPatientUser()`** with `revocation_reason = account_claimed`
- Promotes reports access

Failures in this block are **caught and logged** — they do **not** block login (by design).

### 4.3 Consistency check: guardian pivot vs claimed account

After a complete transition, expect:

| Field / table | Expected for normal claimed patient |
|---------------|-------------------------------------|
| `users.account_claimed_at` | Non-null |
| `users.phone` | Patient’s own E.164 (non-empty for portal login) |
| `guardian_patients` for this `patients.id` | `revoked_at` populated; no active link |
| Patient portal Profile | `isEditingAsGuardian = false`, single identity target |

**Stale guardian link with `revoked_at` set should not 500** — admin still lists revoked links in the guardian card; patient portal ignores them (`GuardianPatient::active()` scope).

---

## 5. Root-cause analysis — why code throws

### 5.1 Primary: admin identity save bypasses encryption (systemic bug)

**Write path (admin):**

```83:91:app/Domains/Patients/Repositories/AdminPatientRepository.php
    public function updateUserIdentity(int $userId, array $data): void
    {
        try {
            DB::transaction(function () use ($userId, $data): void {
                User::query()
                    ->where('id', $userId)
                    ->update($data);
            });
```

**Model cast (all reads):**

```84:101:app/Domains/Users/Models/User.php
    protected function casts(): array
    {
        return [
            // ...
            'address' => 'encrypted',
        ];
    }
```

**Read path (patient portal):**

```409:425:app/Filament/Patient/Pages/Profile.php
    private function fillFormFromSelection(): void
    {
        $user = $this->selectedTargetUser;
        // ...
        $this->applyPortalContactToForm(
            $user->nationality,
            $user->blood_type,
            $user->address,
        );
    }
```

**Read path (admin):**

```301:304:resources/views/filament/admin/pages/patient-detail.blade.php
                                    <div class="patient-detail__kv patient-detail__kv--full">
                                        <dt class="patient-detail__kv-label">Address</dt>
                                        <dd class="patient-detail__kv-value">{{ $user?->address ?? '—' }}</dd>
                                    </div>
```

**Contrast — portal/physio/shared path (works correctly):**

```85:89:app/Domains/Patients/Services/PatientIdentityService.php
                DB::transaction(function () use ($user, $changedFields): void {
                    $user->forceFill(array_map(
                        static fn (array $values): mixed => $values['new'],
                        $changedFields,
                    ))->save();
```

When admin saves identity (including unchanged address loaded from a previously encrypted value, or a newly typed address), **`update()` writes plaintext** into `users.address`. The next Eloquent read attempts `decrypt(plaintext)` → **`DecryptException`** → HTTP 500.

**Timeline fit for User `#29`:**

1. Guardian-managed → phone transfer / activation / claim (phone + guardian link handled correctly).
2. Patient uses portal for files/treatment (no full identity hydrate).
3. Admin **`Patient Profile Updated`** runs `saveIdentity()` → corrupts `address` if field was non-empty.
4. Both identity pages 500 immediately afterward.

### 5.2 Secondary hypotheses (lower probability)

| Hypothesis | Why less likely |
|------------|-----------------|
| Invalid `date_of_birth` string | Admin/patient saves validate DOB; would throw `InvalidFormatException` on date cast, not limited to “identity pages” if user is loaded elsewhere with DOB. |
| Invalid `nationality` / `blood_type` | Display helpers normalize or passthrough; no enum cast on `users`. |
| Guardian link inconsistency | Revoked rows are tolerated in UI queries; active link would show guardian UI but shouldn’t throw on mount for self-user. |
| `TransferGuardianPortalAccessAction` incomplete cleanup | Does not write identity fields; phone updates use encrypted save path. |

---

## 6. Isolation and blast radius

| Question | Answer |
|----------|--------|
| Is this only User `#29`? | **Observed: yes** — but only because only this row appears to have triggered the admin save with a non-null address (or the first to be hit after admin edit). |
| Can other guardian → normal patients hit this? | **Yes**, if an admin later saves their identity via Patient Detail and address is included in the payload (always is when edit form is saved). |
| Can portal self-service corrupt address? | **No** — portal uses `UpdateSharedPatientIdentityAction` → Eloquent save with encryption. |
| Test gap | `AdminPatientDetailPageTest` saves identity fields but **never asserts address encryption** (`tests/Unit/Domains/Patients/Encryption/PatientEncryptionTest.php` only covers factory create). |

---

## 7. Recommended Phase 2 verification (before fix)

1. Run §2 SQL + tinker decrypt probe on **`therapist_testing`** (or prod) for User `#29`.
2. Pull LogBull `exception.uncaught` for the failing URLs — confirm `DecryptException` on `$user->address`.
3. Compare raw `users.address` for User `#29` vs a healthy patient (User `#29` should **not** start with `eyJ` if corrupted).
4. Check audit log entry for `patient.identity_updated` immediately before first 500 — confirms admin save trigger.

**Do not apply fixes until Najdi approves Phase 2 scope.**

---

## 8. Phase 2 fix directions (outline only — not implemented)

For Najdi review — **not executed in Phase 1:**

1. **Code fix:** Route admin identity updates through Eloquent (`$user->fill()->save()`) or `UpdateSharedPatientIdentityAction` / shared repository that respects casts — same as portal path.
2. **Data repair:** Re-encrypt or null out corrupted `users.address` for User `#29` (requires knowing intended plaintext from admin/therapist or accepting data loss for that field).
3. **Regression test:** Admin Patient Detail save should leave `users.address` as valid ciphertext (`assertRawColumnEncrypted` pattern from `PatientEncryptionTest`).

---

## 9. Environment notes (this recon session)

- Workspace `.env`: `DB_DATABASE=therapist`, `DB_HOST=postgres.` (Docker network).
- User brief referenced `therapist_testing` — likely the DB where `#29` / `P-0010` live; not verified here.
- No application files, migrations, or database rows were modified during this recon.

**Phase 1 complete — awaiting Najdi approval before any fix.**

---

## 10. Phase 1.5 verification attempt (2026-09-08)

**Mode:** Read-only — no code, migration, or data changes.  
**Outcome:** **All five verification steps blocked** — Docker Desktop not running; app/postgres containers unreachable from this session.

### Infrastructure status

| Check | Result |
|-------|--------|
| `docker compose exec app …` | **Failed** — `dockerDesktopLinuxEngine` pipe not found (Docker Desktop stopped or WSL integration off). |
| `docker -H npipe:////./pipe/docker_engine ps` | **Failed** — same pipe error. |
| Postgres on `127.0.0.1:5432` / `:15432` | **Not listening** (port probe hung / no response). |
| Host `php artisan tinker` | **Failed** — PHP 8.3.6; project requires `>= 8.4.1`. |
| `storage/logs/laravel.log` re-scan | **No hits** for `/patient-dashboard/profile`, `/admin-dashboard/patient-detail`, `DecryptException`, or `user_id` 29 on profile 500s. |
| LogBull `:4005` | **Not listening**. |

### Verification checklist (not executed — Najdi must run with Docker up)

**1. Target DB**

```bash
docker compose exec app php artisan tinker --execute="echo config('database.connections.pgsql.database');"
```

Expected: `therapist` (app `.env`) or confirm whether `#29` lives in `therapist_testing` (PHPUnit / manual seed DB — see `tests/Pest.php`).

**2. Ciphertext check**

```bash
docker compose exec postgres psql -U therapist -d therapist -c \
  "SELECT id, address IS NULL AS address_null, address LIKE 'eyJ%' AS looks_encrypted FROM users WHERE id = 29;"
```

Repeat against `therapist_testing` if row missing from `therapist`.

**3. Decrypt probe**

```bash
docker compose exec app php artisan tinker --execute="
\$user = \\App\\Domains\\Users\\Models\\User::find(29);
try { dump(\$user->address); }
catch (\\Throwable \$e) { dump(get_class(\$e), \$e->getMessage()); }
"
```

**4. Stack trace**

```bash
docker compose exec app sh -lc \
  'rg -n "patient-dashboard/profile|admin-dashboard/patient-detail|DecryptException" storage/logs/laravel.log | tail -30'
```

Plus LogBull UI: filter `exception.uncaught` where URL contains `profile` or `patient-detail`.

**5. Audit trail**

```bash
docker compose exec postgres psql -U therapist -d therapist -c \
  "SELECT id, action, created_at, new_values FROM audit_logs WHERE entity_id = 29 AND action LIKE '%identity%' ORDER BY created_at DESC LIMIT 10;"
```

### Phase 1.5 results (pending live run)

| Step | Result | Notes |
|------|--------|-------|
| 1. Target DB name | **Not confirmed** | Blocked |
| 2. `looks_encrypted` for User #29 | **Not confirmed** | Blocked |
| 3. Decrypt probe | **Not confirmed** | Blocked |
| 4. Exception class / stack trace | **Not confirmed** | Blocked — local log silent |
| 5. Admin `patient.identity_updated` + address in `new_values` | **Not confirmed** | Blocked |

**Hypothesis status:** Phase 1 code-path analysis **unchanged** — still the leading explanation, but **not empirically verified** until the checklist above runs against the DB that actually contains User `#29` / `P-0010`.

**Phase 1.5 complete (blocked) — re-run checklist when Docker is up; no fixes applied.**
