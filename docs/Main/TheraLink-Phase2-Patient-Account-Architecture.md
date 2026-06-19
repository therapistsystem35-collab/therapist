# TheraLink — Phase 2 Patient Account Architecture

> **Session Date:** May 22, 2026 · **Last Updated:** Jun 16, 2026
> **Scope:** Phase 2 patient account model, identity design, data isolation strategy
> **Stack:** Laravel 12 · PHP 8.4 · PostgreSQL · Livewire 3 · Filament 4

> **Scope revision (Jun 16, 2026):** A limited, read-only patient account (login, next appointment, reports-access, password change) was pulled forward into **Phase 1** and is now **implemented** (Jun 19, 2026). See `TheraLink-Phase1-Patient-Portal-Architecture.md` (§8 file flows) and `TheraLink-Project-Flows.md` §15. Full booking, online payment, messaging, and the complete Option B isolation model described in this document remain **Phase 2**.

> **Implementation status (Jun 19, 2026):** Identity split (`users` vs `patients`), `therapist_id` on `patients`, `(user_id, therapist_id)` uniqueness, shared-field columns on `users`, activation columns, `guardian_patients` pivot, existing-user reuse in patient creation, and **Phase 1 patient portal UI** are **implemented**. `user_identity_log`, OTP login flow, and full Option B isolation via `patient_id` on all clinical tables are **not yet implemented**.

---

## Table of Contents

1. [Final Decisions Summary](#1-final-decisions-summary)
2. [Core Problem — Identity vs Relationship](#2-core-problem--identity-vs-relationship)
3. [Patient Account Model](#3-patient-account-model)
4. [Data Architecture — Option B Isolated](#4-data-architecture--option-b-isolated)
5. [Database Schema Changes](#5-database-schema-changes)
6. [therapist_id Placement Rule](#6-therapist_id-placement-rule)
7. [Patient Creation Flow — Phase 2](#7-patient-creation-flow--phase-2)
8. [Patient Portal UX](#8-patient-portal-ux)
9. [No Approval Gate](#9-no-approval-gate)
10. [Shared Field Edit Rules](#10-shared-field-edit-rules)
11. [Children and Guardian Accounts](#11-children-and-guardian-accounts)
12. [Account Recovery](#12-account-recovery)

---

## 1. Final Decisions Summary

| Decision | Choice | Reason | Status |
|---|---|---|---|
| Patient accounts | One login per phone number | 3 passwords = patients abandon portal | **Phase 1 implemented** — see `TheraLink-Phase1-Patient-Portal-Architecture.md` |
| Data isolation | **Option B — fully isolated** | Zero leakage between therapists | **Partial** — see §4 |
| Shared fields | name · DOB · gender · phone · email on `users` | Minimum identity, nothing clinical | **Implemented** |
| `therapist_id` placement | On `patients` only (target) | Clinical tables scope through `patient_id` | **Partial** — see §6 |
| Patient approval gate | None | Therapist verifies in person — stronger than SMS | **Design locked** |
| Login method (Phase 2 full account) | OTP for activation/recovery; password for day-to-day login | Revised Jun 16, 2026 — password-based daily login is needed for the Phase 1 limited account's "change password" feature; OTP is retained for activation and account recovery (still works for elderly, no password needed for those steps) | **Revised** — Phase 1's limited account will implement this model first |
| Children | Guardian account — parent logs in | Child has no login, `patients.user_id` is null | **Phase 1 partial** — guardian login + ward visibility implemented; child `users.phone = null` model live |

> **Note:** The original "OTP only, no password, ever" decision (May 22, 2026) is revised as of Jun 16, 2026. This table reflects the current decision.

---

## 2. Core Problem — Identity vs Relationship

### Legacy Phase 1 (pre–May 2026)
Every time a therapist created a patient, the system created:
- 1 row in `users`
- 1 row in `patients`
- 1 row in `patient_therapist_visits`

The same real-world person could end up with multiple `users` rows — one per therapist. That was acceptable in Phase 1 because patients had no login.

### Phase 2 fix (implemented foundation)
Separate identity from clinical relationship:

```
users     = the real human being (one row per phone number)
patients  = the clinical relationship with one therapist (one row per therapist)
```

One `users` row → many `patients` rows (enforced by `unique(user_id, therapist_id)`).

Same phone number = same `users` row = same future login = one portal showing all therapists.

### Current transitional state
- Identity fields live on `users`; profile/clinical fields live on `patients`.
- Physio patient creation (`PatientService`) writes `users` + `patients` only — **no** `patient_therapist_visits` row.
- Admin patient creation (`AdminCreatePatientAction`) still writes all three tables including `patient_therapist_visits`.
- `patient_therapist_visits` remains for invite/unlink legacy flows; primary scoping uses `patients.therapist_id`.

---

## 3. Patient Account Model

### One login, multiple therapist cards

```
Patient logs in once (phone OTP)          ← planned
        ↓
Portal home shows therapist cards
   ┌─────────────────┐  ┌─────────────────┐  ┌─────────────────┐
   │  Dr. Hanna      │  │  Dr. Khoury     │  │  Dr. Saad       │
   │  Physiotherapy  │  │  Nutrition      │  │  Psychology     │
   │  Next: Mon 10am │  │  Last: 2wk ago  │  │  Last: 1mo ago  │
   └─────────────────┘  └─────────────────┘  └─────────────────┘
        ↓ tap card
   Opens that therapist's isolated record page
   Only that therapist's data is visible
```

### Key rules
- One `users` row per real human (keyed on `phone`, DB unique constraint)
- One `patients` row per therapist — profile fields isolated per card
- Patient logs in once and sees all their therapists as cards (**planned**)
- Tapping a card loads only that `patients` row and its relations (**planned**)
- Therapist A's data must never be visible when viewing Therapist B's card

---

## 4. Data Architecture — Option B Isolated

**Decision: Option B — fully isolated** (target architecture).

### What lives on `users` (shared across all therapists) — **implemented**

```
first_name
last_name
middle_name
date_of_birth
gender
phone          ← plain text, DB unique constraint (NOT encrypted)
email          ← nullable
```

These fields represent the person's identity — not their clinical record. Phone must remain queryable for uniqueness checks and OTP delivery.

Activation columns (for future portal): `account_activated`, `activated_at`, `otp_code`, `otp_expires_at`, `otp_attempts`.

### What lives on `patients` (isolated per therapist) — **implemented**

```
user_id
therapist_id       FK → therapist_profiles.id
file_no
mother_name
father_name
nationality
family_tel         ← encrypted (typo: intended family_phone)
address            ← encrypted
profession
educational_level
marital_status
nb_children
reffered_by        ← note: existing typo, do not fix
referred_date
diagnosis
clinical_note
first_visit_date
note
blood_type
emergency_contact_name / emergency_contact_relation
workplace / work_phone
insurance_provider / insurance_holder_name / insurance_phone
pmh / family_history / general_health_status
activities_personal / activities_work / activities_devices
is_active          ← admin override column (see DB Reference)
deleted_at         ← SoftDeletes
```

### Clinical tables — target vs current

**Target (Option B — not yet fully implemented):**

```
injuries / cases     → patient_id
medication_history   → patient_id
medical_history      → patient_id
surgical_history     → patient_id
rehabilitation       → patient_id
documents            → patient_id
workout_sessions     → injury_id → patient_id
```

**Current implementation (Jun 2026):**

| Table | FK | Isolation |
|---|---|---|
| `medical_history` | `user_id` | **Shared** across all therapist cards for same user |
| `medication_history` | `user_id` | **Shared** |
| `surgical_history` | `user_id` | **Shared** |
| `previous_rehabilation` | `user_id` | **Shared** |
| `patient_document` | `user_id` | **Shared** |
| `injuries` | `user_id` + `therapist_id` → `users.id` | **Isolated** per therapist |
| `appointment_schedules` | `patient_id` | **Isolated** per therapist card |
| `workout_sessions` | `injury_id` | **Isolated** via injury chain |

> ⚠️ **Gap:** History/document tables still keyed on `user_id`, not `patient_id`. Migrating these to `patient_id` is required before portal launch to achieve full Option B isolation.

> **Rule (target):** `therapist_id` appears **only on `patients`**. All other tables scope through `patient_id`. See Section 6 for current exceptions.

### Why Option B

- Zero clinical data leakage between therapists
- Matches real Lebanese clinic behavior — every doctor collects their own record
- No conflict over who owns medications, address, diagnosis
- Therapist B re-fills all clinical/personal info themselves — clinically correct, each therapist verifies patient info independently
- Simplest scoping logic — one global scope on `Patient` model covers everything (target)

---

## 5. Database Schema Changes

### ✅ Implemented — `users` table

```php
// Migrations: 2026_05_22_000001, 2026_05_17_100001, 2026_05_22_000007
Schema::table('users', function (Blueprint $table) {
    $table->date('date_of_birth')->nullable();
    $table->string('gender')->nullable();
    $table->string('phone', 20)->nullable()->unique();  // plain text
    // email made nullable
    // first_name, last_name, middle_name already exist
});

// Phase 2 activation (2026_05_17_000001):
$table->boolean('account_activated')->default(false);
$table->timestamp('activated_at')->nullable();
$table->string('otp_code', 255)->nullable();
$table->timestamp('otp_expires_at')->nullable();
$table->unsignedInteger('otp_attempts')->default(0);
// phone_number column was added then replaced by users.phone via consolidate migration
```

### ✅ Implemented — `patients` table

```php
// Migrations: 2026_05_22_000003–000004, 2026_05_22_000008, 2026_05_17_000001
Schema::table('patients', function (Blueprint $table) {
    // Identity cols dropped: first_name, last_name, middle_name, date_of_birth, gender, phone, email
    $table->foreignId('therapist_id')->constrained('therapist_profiles');
    $table->unique(['user_id', 'therapist_id'], 'patients_user_therapist_unique');
    $table->softDeletes();
});
```

### 🔲 Planned — `user_identity_log` table

```php
Schema::create('user_identity_log', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained('users');
    $table->foreignId('changed_by_therapist_id')
          ->nullable()
          ->constrained('therapist_profiles');
    $table->string('field_name');
    $table->text('old_value')->nullable();  // encrypted
    $table->text('new_value')->nullable();  // encrypted
    $table->timestamp('changed_at');
    // append-only — no soft deletes, no updates
});
```

### 🔲 Planned — `guardian_patients` table

See Section 11.

---

## 6. therapist_id Placement Rule

### Target rule: `therapist_id` lives on `patients` only. Never on clinical tables.

**Target — scope through patients:**
```sql
SELECT i.* FROM injuries i
JOIN patients p ON p.id = i.patient_id
WHERE p.therapist_id = :tid
```

### Current implementation

**Patient list scoping** — repository-level, not a global Eloquent scope:

```php
// PatientRepository — all physio queries filter by patients.therapist_id
Patient::query()
    ->where('patients.therapist_id', $therapistProfileId)
    ->whereNull('patients.deleted_at');
```

**Injuries exception (current):** `injuries.therapist_id` → `users.id` (therapist user, not profile). `Patient::injuries()` adds a therapist filter so cases from other therapists are never returned:

```php
// Patient.php — injuries relation scoped to this card's therapist
$relation->where('injuries.therapist_id', $therapistUserId);
```

**Clinical history (current):** scoped via `user_id` on history tables. When accessed through `$patient->medicalHistory()`, the relation matches `patients.user_id` — data is shared across therapist cards until migrated to `patient_id`.

**Appointments (current):** `appointment_schedules.patient_id` → `patients.id` and `therapist_id` → `therapist_profiles.id`.

---

## 7. Patient Creation Flow — Phase 2

### When Therapist B finds an existing patient — **implemented**

```
Step 1 — Search
  Therapist types name or phone
  System queries users table (cached list)
  Shows matches: name + DOB preview

Step 2 — Select existing user
  Pre-fills from users: name · DOB · gender · phone · email
  Everything else: blank (Therapist B fills themselves)

Step 3 — Create
  Reuses existing users.id (identity fields NOT modified by therapist)
  Creates new patients row:
    user_id      = existing users.id
    therapist_id = auth therapist profile id
    file_no      = next in Therapist B's own sequence
    [all other fields null]
  Idempotent: if (user_id, therapist_id) already exists → returns existing row
```

### Service layer — actual implementation

```php
// PatientService::createForTherapist()

public function createForTherapist(
    CreatePatientData $data,
    ?int $therapistId = null,
    ?int $existingUserId = null,
): Patient {
    return DB::transaction(function () use ($data, $therapistId, $existingUserId): Patient {
        if ($existingUserId !== null) {
            // Path 2: reuse existing user — identity untouched
            $patientUser = User::query()->findOrFail($existingUserId);
        } else {
            // Path 1: create fresh users row
            $patientUser = $this->patientRepository->createPatientUser([...]);
        }

        // Idempotent guard on (user_id, therapist_id)
        $alreadyLinked = Patient::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $resolvedTherapistId)
            ->first();

        if ($alreadyLinked !== null) {
            return $this->patientRepository->findWithUser($alreadyLinked->id);
        }

        return $this->patientRepository->createPatientRecord([
            'user_id'      => $patientUser->id,
            'therapist_id' => $resolvedTherapistId,
            'file_no'      => $this->generateFileNo(),
            // remaining profile fields null
        ]);
    });
}
```

> **Note:** Does not use `User::firstOrCreate(['phone' => ...])` — phone duplicate detection is handled in the UI layer before submission. Reuse is explicit via `$existingUserId` from the search dropdown.

### Livewire — existing user selection (Admin panel)

```php
// Patients.php — passes existingUserId when therapist picks from search
app(AdminCreatePatientAction::class)->execute(new AdminCreatePatientData(
    // ...
    existingUserId: $isExisting ? $this->addExistingUserId : null,
));
```

---

## 8. Patient Portal UX

> **Status: Planned — not yet built.**

### Authentication

> **Revised Jun 16, 2026:** A limited read-only version of this account moved to Phase 1, which requires day-to-day password login (for the "change password" feature). Updated model: OTP is used for activation and account recovery; password is used for regular login. The bullets below describe the original Phase-2-only design and are partially superseded. The actual Phase 1 flow will be documented separately once implementation begins — not expanded here.

- ~~OTP only — no password, ever~~ (superseded — see note above)
- Patient enters phone number → receives 6-digit SMS → in (now: activation/recovery step only)
- Works for elderly patients, no password to forget or lose (now: applies to the recovery path)
- Biometric (Face ID / fingerprint) available after first login on mobile
- DB columns ready on `users`: `otp_code`, `otp_expires_at`, `otp_attempts`, `account_activated`

### Home screen — therapist cards
```
Good morning, Sara

┌─────────────────────────────┐
│ Dr. Hanna · Physiotherapy   │
│ Next appointment: Mon 10am  │  → tap → opens Physio record
└─────────────────────────────┘

┌─────────────────────────────┐
│ Dr. Khoury · Nutrition      │
│ Last visit: 2 weeks ago     │  → tap → opens Nutrition record
└─────────────────────────────┘
```

### Record page (per therapist)
Each card opens a completely isolated page showing only that therapist's:
- Active cases
- Session history
- Assigned exercises
- Documents
- Upcoming appointments

### Portal is opt-in
Patients who never claim their portal account are unaffected. The therapist's workflow is identical to Phase 1. The portal is a convenience layer added on top — not a requirement.

---

## 9. No Approval Gate

### Decision: therapist does not need patient approval to create or access a record.

**Why approval gates fail in Lebanese clinics:**
- Elderly patients have no smartphone
- Children cannot approve
- Patient may have no internet in the clinic
- Patient may be in post-surgery recovery
- Therapist creates the record while the patient is physically present

**The verification already happened in person.** The therapist checked the patient's ID card, confirmed their name, took their phone number. Physical verification is stronger than any SMS approval flow.

### How second therapist linking works without approval — **implemented**

```php
// Therapist B creates "Ahmad Khalil, 03-123456"
// System finds users row already exists (Therapist A created it)
// Creates new patients row: user_id = same, therapist_id = B
// Done. No approval. No notification. Therapist B works immediately.
```

If `phone + DOB` match an existing `users` row → silent reuse, high confidence.
If phone matches but DOB differs → warn therapist: *"A patient with this phone exists but with a different date of birth. Create anyway?"*

Patient finds the new therapist card in their portal next time they log in. No action required from them.

---

## 10. Shared Field Edit Rules

> **Status: Planned — `UpdateSharedPatientIdentityAction` and `user_identity_log` not yet built.**

### Who can edit `users` fields (name, DOB, gender, phone, email)

| Actor | Can edit | Notes |
|---|---|---|
| Patient (portal) | Yes | Highest priority — always wins |
| Any linked therapist | Yes | Must be linked via `patients` table |
| Unlinked therapist | No | 403 enforced at service layer |
| Admin | Yes | For corrections only |

### Guard — therapist must be linked (planned)

```php
// UpdateSharedPatientIdentityAction.php — not yet implemented

public function execute(int $userId, array $data, int $therapistId): void
{
    $isLinked = DB::table('patients')
        ->where('user_id', $userId)
        ->where('therapist_id', $therapistId)
        ->exists();

    abort_unless($isLinked, 403);

    $user = User::findOrFail($userId);

    foreach ($data as $field => $newValue) {
        if ($user->$field !== $newValue) {
            DB::table('user_identity_log')->insert([...]);
        }
    }

    $user->update($data);
}
```

### Behavior when Therapist A edits name/phone
- Change applies to `users` table immediately
- Therapist B sees the updated name/phone on their next load
- This is correct — it's the same real person, corrections propagate
- Every change is logged permanently in `user_identity_log`
- Admin can see and revert any change

---

## 11. Children and Guardian Accounts

> **Status: Planned — `guardian_patients` table not yet created.**

### Children have no login
- Child's `patients.user_id` is `null`
- No `users` row created for the child
- Parent / guardian logs in and sees the child's record under that therapist

### Guardian account
- Parent has their own `users` row (phone, DOB, email)
- `guardian_patients` pivot connects parent `user_id` to child `patient_id`
- Parent logs in → sees guardian card → taps child name → sees that therapist's record for the child

### Schema (planned)

```php
Schema::create('guardian_patients', function (Blueprint $table) {
    $table->id();
    $table->foreignId('guardian_user_id')->constrained('users');
    $table->foreignId('patient_id')->constrained('patients');
    $table->string('relationship'); // 'mother', 'father', 'legal guardian'
    $table->timestamps();
    $table->unique(['guardian_user_id', 'patient_id']);
});
```

### Two parents, same child
Both parents have separate `users` rows, both linked to the same `patient_id` via `guardian_patients`. Each logs in independently and sees the same child's records.

### Child turns 18
Patient visits `/claim-account` → enters their name + DOB → sets their own phone + receives OTP → `patients.user_id` is set → all `guardian_patients` links for this patient are revoked. Full clinical history is preserved.

---

## 12. Account Recovery

> **Status: Planned — no recovery flow built yet.**

### Three tiers

**Tier 1 — OTP to current phone** (standard)
Patient still has their registered phone number. OTP sent, 6 digits, expires 10 minutes, max 3 attempts then lockout.

**Tier 2 — Identity challenge** (phone number changed or lost)
Patient enters: full name + Lebanese National ID + DOB + new phone number.
System checks all three match → OTP sent to new number → account updated.
Requires `national_id` (encrypted) stored on `users` at registration time.

**Tier 3 — Therapist vouch** (no ID, elderly, no smartphone)
1. Therapist logs in → navigates to patient → "Initiate recovery"
2. Therapist receives OTP → verifies → opens 24-hour recovery window for patient
3. Patient visits recovery page → enters name + DOB → sets new phone
4. Recovery closes

> Guardian recovery uses the same 3 tiers against the guardian's own `users` row. Recovering the guardian account restores access to all linked children automatically.

---

## Known DB Column Typos — Never Correct

These exist in the current schema and must stay as-is:

| Table | Column (as-is) | Intended |
|---|---|---|
| `patients` | `reffered_by` | `referred_by` |
| `patients` | `family_tel` | `family_phone` |
| `medication_history` | `medicationm_name` | `medication_name` |
| `session_exercise` | `eequipment` | `equipment` |
| `exercise` | `target_munscle` | `target_muscle` |
| `exercise` | `difficulety_klevel` | `difficulty_level` |
| `injuries` | `diagnose` | `diagnosis` |

---

*TheraLink — Phase 2 Architecture · Confidential · Jun 2026*
