# TheraLink — Patient Account & Portal Architecture

> **Combined document:** Phase 2 identity foundation · Phase 1 patient portal · Phase 1 security pass  
> **Last Updated:** Jul 14, 2026  
> **Verification status:** Phase 1 portal claims verified through Jun 29, 2026. Full-suite baseline: **1417 passed, 0 failed** (8706 assertions).
> **Stack:** Laravel 12 · PHP 8.2+ · PostgreSQL · Livewire 3 · Filament 4

---

## Table of Contents

### Part I — Identity & Account Foundation (Phase 2)

1. [Final Decisions Summary](#part-i--1-final-decisions-summary)
2. [Core Problem — Identity vs Relationship](#part-i--2-core-problem--identity-vs-relationship)
3. [Patient Account Model](#part-i--3-patient-account-model)
4. [Data Architecture — Option B Isolated](#part-i--4-data-architecture--option-b-isolated)
5. [Database Schema Changes](#part-i--5-database-schema-changes)
6. [therapist_id Placement Rule](#part-i--6-therapist_id-placement-rule)
7. [Patient Creation Flow — Phase 2](#part-i--7-patient-creation-flow--phase-2)
8. [Patient Portal UX (Full Phase 2 Vision)](#part-i--8-patient-portal-ux-full-phase-2-vision)
9. [No Approval Gate](#part-i--9-no-approval-gate)
10. [Shared Field Edit Rules](#part-i--10-shared-field-edit-rules)
11. [Children and Guardian Accounts](#part-i--11-children-and-guardian-accounts)
12. [Account Recovery](#part-i--12-account-recovery)

### Part II — Patient Portal (Phase 1 — Implemented)

13. [Identity Model (Portal)](#part-ii--13-identity-model-portal)
14. [Patient Creation — Contact Requirement](#part-ii--14-patient-creation--contact-requirement)
15. [Login & Access](#part-ii--15-login--access)
16. [Reports-Access State Machine](#part-ii--16-reports-access-state-machine)
17. [Patient Portal Pages](#part-ii--17-patient-portal-pages)
18. [Ownership & Security Model](#part-ii--18-ownership--security-model)
19. [Patient Report Generation (Implemented)](#part-ii--19-patient-reports)
    - [19.1 Report Generation (Implemented)](#part-ii--191-patient-report-generation-implemented)
    - [19.2 Known Gaps / Explicitly Deferred](#part-ii--192-known-gaps--explicitly-deferred)
20. [File Flow Reference](#part-ii--20-file-flow-reference)

### Part III — Security Pass (Phase 1)

21. [Guardian-only Login](#part-iii--21-guardian-only-login)
22. [Ownership Check Inventory](#part-iii--22-ownership-check-inventory)
23. [Cross-Guardian Isolation](#part-iii--23-cross-guardian-isolation)
24. [Reports-Access Adversarial Checks](#part-iii--24-reports-access-adversarial-checks)
25. [Password & Activation Security](#part-iii--25-password--activation-security)
26. [Security Pass Summary](#part-iii--26-security-pass-summary)

### Appendices

- [Appendix A — Corrections to Task Brief](#appendix-a--corrections-to-task-brief)
- [Appendix B — Known DB Column Typos](#appendix-b--known-db-column-typos)

---

# Part I — Identity & Account Foundation (Phase 2)

> **Session Date:** May 22, 2026 · **Last Updated:** Jun 16, 2026 (foundation) / Jun 19, 2026 (status notes)  
> **Scope:** Phase 2 patient account model, identity design, data isolation strategy

> **Scope revision (Jun 16, 2026):** A limited, read-only patient portal (login, My Files, reports-access, password change) was pulled forward into **Phase 1** and is now **implemented** (Jun 19, 2026; on-demand case + session PDF reports Jun 22). See [Part II §19–§20](#part-ii--20-file-flow-reference) and `TheraLink-Project-Flows.md` §15. Full booking, online payment, messaging, and the complete Option B isolation model described in this part remain **Phase 2**.

> **Implementation status (Jun 19, 2026):** Identity split (`users` vs `patients`), `therapist_id` on `patients`, `(user_id, therapist_id)` uniqueness, shared-field columns on `users`, activation columns, `guardian_patients` pivot, existing-user reuse in patient creation, and **Phase 1 patient portal UI** are **implemented**. `user_identity_log`, OTP login flow, and full Option B isolation via `patient_id` on all clinical tables are **not yet implemented**.

---

## Part I — 1. Final Decisions Summary

| Decision | Choice | Reason | Status |
|---|---|---|---|
| Patient accounts | One login per phone number | 3 passwords = patients abandon portal | **Phase 1 implemented** — see [Part II](#part-ii--patient-portal-phase-1--implemented) |
| Data isolation | **Option B — fully isolated** | Zero leakage between therapists | **Partial** — see §4 |
| Shared fields | name · DOB · gender · phone · email on `users` | Minimum identity, nothing clinical | **Implemented** |
| `therapist_id` placement | On `patients` only (target) | Clinical tables scope through `patient_id` | **Partial** — see §6 |
| Patient approval gate | None | Therapist verifies in person — stronger than SMS | **Design locked** |
| Login method (Phase 2 full account) | OTP for activation/recovery; password for day-to-day login | Revised Jun 16, 2026 — password-based daily login is needed for the Phase 1 limited account's "change password" feature; OTP is retained for activation and account recovery (still works for elderly, no password needed for those steps) | **Revised** — Phase 1's limited account will implement this model first |
| Children | Guardian account — parent logs in | Child has no login, `patients.user_id` is null | **Phase 1 partial** — guardian login + ward visibility implemented; child `users.phone = null` model live — see [Part II §13](#part-ii--13-identity-model-portal) |

> **Note:** The original "OTP only, no password, ever" decision (May 22, 2026) is revised as of Jun 16, 2026. This table reflects the current decision.

---

## Part I — 2. Core Problem — Identity vs Relationship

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

## Part I — 3. Patient Account Model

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
- Patient logs in once and sees all their therapists as cards (**Phase 1 partial** — dashboard + relationship selector implemented; full record pages planned)
- Tapping a card loads only that `patients` row and its relations (**planned**)
- Therapist A's data must never be visible when viewing Therapist B's card

---

## Part I — 4. Data Architecture — Option B Isolated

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

Activation columns (for future portal): `otp_code`, `otp_expires_at`, `otp_attempts`, `portal_enabled_at`, `account_claimed_at`. Legacy `account_activated`/`activated_at` **dropped** (Jun 20).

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
reports_access_status / pending_since  ← Phase 1 portal columns (see Part II §16)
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

## Part I — 5. Database Schema Changes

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

// Phase 2 activation (portal):
$table->timestamp('portal_enabled_at')->nullable();
$table->timestamp('account_claimed_at')->nullable();
$table->string('otp_code', 255)->nullable();
$table->timestamp('otp_expires_at')->nullable();
$table->unsignedInteger('otp_attempts')->default(0);
// Legacy account_activated/activated_at dropped in 2026_06_20_000004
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

### ✅ Implemented — `guardian_patients` table

See [Part II §13](#part-ii--13-identity-model-portal) for live schema and model paths.

---

## Part I — 6. therapist_id Placement Rule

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

## Part I — 7. Patient Creation Flow — Phase 2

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

## Part I — 8. Patient Portal UX (Full Phase 2 Vision)

> **Status:** Full vision planned. **Phase 1 limited portal implemented** — see [Part II §17](#part-ii--17-patient-portal-pages).

### Authentication

> **Revised Jun 16, 2026:** A limited read-only version of this account moved to Phase 1, which requires day-to-day password login (for the "change password" feature). Updated model: OTP is used for activation and account recovery; password is used for regular login. The bullets below describe the original Phase-2-only design and are partially superseded. The actual Phase 1 flow is documented in [Part II §15](#part-ii--15-login--access).

- ~~OTP only — no password, ever~~ (superseded — see note above)
- Patient enters phone number → receives 6-digit SMS → in (now: activation/recovery step only)
- Works for elderly patients, no password to forget or lose (now: applies to the recovery path)
- Biometric (Face ID / fingerprint) available after first login on mobile
- DB columns ready on `users`: `otp_code`, `otp_expires_at`, `otp_attempts`, `portal_enabled_at`, `account_claimed_at`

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

## Part I — 9. No Approval Gate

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

## Part I — 10. Shared Field Edit Rules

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

## Part I — 11. Children and Guardian Accounts

> **Status:** `guardian_patients` pivot **implemented** (Jun 2026). Live behaviour documented in [Part II §13](#part-ii--13-identity-model-portal) and [Part II §14](#part-ii--14-patient-creation--contact-requirement).

### Children have no login (target model)

- Child's `patients.user_id` is `null` (target)
- No `users` row created for the child (target)
- Parent / guardian logs in and sees the child's record under that therapist

**Current Phase 1 implementation:** Child has a `users` row with `phone = null`; guardian receives activation WhatsApp. See Part II for details.

### Guardian account

- Parent has their own `users` row (phone, DOB, email)
- `guardian_patients` pivot connects parent `user_id` to child `patient_id`
- Parent logs in → sees guardian card → taps child name → sees that therapist's record for the child

### Schema (implemented)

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

## Part I — 12. Account Recovery

> **Status: Planned — no recovery flow built yet.** Guardian-only recovery gap documented in [Part II §19.2](#part-ii--192-known-gaps--explicitly-deferred) and [Part III §21](#part-iii--21-guardian-only-login).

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

# Part II — Patient Portal (Phase 1 — Implemented)

> **Scope:** Guardian model, patient-portal login, WhatsApp activation, reports-access state machine, My Files drill-down pages, ownership model.

---

## Part II — 13. Identity Model (Portal)

### Core tables

| Table | Purpose |
|---|---|
| `users` | One row per real human being. Holds all identity fields (`first_name`, `middle_name`, `last_name`, `date_of_birth`, `gender`, `phone`, `email`) and all auth/portal columns. |
| `patients` | One row per **therapist relationship** — a single user may have multiple `patients` rows, one for each therapist who has treated them. |
| `guardian_patients` | Pivot linking a guardian `users` row to a child `patients` row. |

> `users` and `patients` were separated in the Phase 2 identity split (migration series `2026_05_22_*`). This part covers the Phase 1 portal built on top of that foundation.

### `patients` table (portal-relevant columns)

| Column | Type | Notes |
|---|---|---|
| `user_id` | `bigint FK → users.id` | The patient/child user. May be `null` in a future guardian-child model (child with no direct login), but currently always set. |
| `therapist_id` | `bigint FK → therapist_profiles.id` | Owning therapist relationship. |
| `reports_access_status` | `string` (default `not_applicable`) | Enum: `not_applicable`, `pending`, `approved`, `declined`. See §16. |
| `pending_since` | `timestamp nullable` | Set when status enters `pending`; drives the 24-hour auto-decline job. |

### `guardian_patients` table

| Column | Type | Notes |
|---|---|---|
| `id` | `bigint PK` | |
| `guardian_user_id` | `bigint FK → users.id` | The parent/guardian's `users` row. |
| `patient_id` | `bigint FK → patients.id` | The child's specific therapist-relationship row. |
| `relationship` | `string` | Free-text: "Mother", "Father", etc. |
| `created_at` / `updated_at` | timestamps | |

Unique constraint: `(guardian_user_id, patient_id)`.

Model path: `app/Domains/Patients/Models/GuardianPatient.php`

### Guardian user — no discriminator column (deliberate design decision)

A guardian user has `role = patient` — the same role value as a directly-treated patient. **There is no `is_guardian` flag or any other discriminator column.** A guardian-only user is identified at runtime solely by the fact that they have rows in `guardian_patients` but zero rows in `patients`:

```
guardian-only user  → guardian_patients rows > 0, patients rows = 0
direct patient      → patients rows > 0
guardian + patient  → guardian_patients rows > 0, patients rows > 0 (treated by some therapist independently)
```

This was a deliberate decision to avoid a parallel user type and keep the role enumeration stable.

A child patient's `users` row has `phone = null` because the guardian supplies the contact phone. The guardian has their own separate `users` row with their phone. The guardian user receives the child's activation WhatsApp via a fallback in `NotificationDispatcher::resolvePhone()` (see §15).

### Model relationships

```
User (guardian) ──┐ dependentLinks (HasMany GuardianPatient via guardian_user_id)
                  │
              GuardianPatient ── patient (BelongsTo Patient)
                                 └── user (BelongsTo User — the child)

Patient ── guardianLinks (HasMany GuardianPatient via patient_id)
Patient ── user        (BelongsTo User — the child / direct patient)
```

---

## Part II — 14. Patient Creation — Contact Requirement

### Contact validation rule

`PatientContactRequiredException` (path: `app/Domains/Patients/Exceptions/PatientContactRequiredException.php`) is thrown by both creation paths when a new `users` row is being created and neither of the following is true:

1. **Patient phone is present** — `users.phone` will be non-empty after creation.
2. **Complete guardian set is provided** — all four guardian fields must be non-blank:
   - `guardianFirstName`
   - `guardianLastName`
   - `guardianPhone`
   - `guardianRelationship`

In other words: **every new patient user row must have either a direct phone or a fully-specified guardian**. Partial guardian data (e.g. guardian name only) is not sufficient and does not substitute for the patient's own phone.

This rule is enforced in:

- `PatientService::assertPatientContactPresent()` — therapist creation path
- `AdminCreatePatientAction::assertPatientContactPresent()` — admin creation path

Contact validation is **skipped** when linking to an existing user row (`existingUserId !== null`), because the user already has stored contact information.

### Admin creation — therapist assignment requirement

`AdminCreatePatientAction::execute()` creates the `users` row first, then checks `therapistProfileId`. If no therapist has been assigned (`therapistProfileId <= 0`), the action **returns early**: no `patients` row is created, no guardian is linked, and no activation WhatsApp is sent. Guardian data cannot be persisted without a `patients` row to attach it to. Therefore:

> **Admin patient creation requires a therapist to be assigned before any guardian data, `patients` record, or activation WhatsApp is produced.** Submitting the form with guardian fields filled but without a therapist selection will create a `users` row only, and guardian data will be silently discarded.

### Guardian phone deduplication

When a guardian is provided, `GuardianService::resolveOrCreateGuardian()` (path: `app/Domains/Patients/Services/GuardianService.php`) calls `PatientSearchService::userByNormalizedPhone()` before creating:

- **Phone matches an existing `users` row** → reuses that row silently. No name comparison, no warning UI. The existing user's name is not updated.
- **No match** → creates a new `users` row with `role = patient`, `is_active = true`, and a random unusable password (`Str::password(40)`).

The dedup is phone-only. Name mismatches are not surfaced to the admin.

> **Guardian activation routing:** When a child patient has no phone, the activation WhatsApp is sent to the guardian's phone (via `NotificationDispatcher::resolvePhone()` fallback). The activation **token** is issued on the guardian-only target user via `AccountActivationService::resolveActivationTargetUser()` — the guardian sets their password through `/activate/{token}`. Guardian-only users who **lose the WhatsApp** still have no self-serve recovery path. See [§19.2](#part-ii--192-known-gaps--explicitly-deferred) and [Part III §21](#part-iii--21-guardian-only-login).

---

## Part II — 15. Login & Access

### Single `/login` endpoint — email or phone

All three roles (admin, therapist, patient) use the same `/login` page. `FortifyServiceProvider::authenticateUsing()` (path: `app/Providers/FortifyServiceProvider.php`) detects the credential type:

```
input matches /^\+?[\d\s\-]{7,20}$/   →  phone-based lookup
otherwise                              →  email-based lookup (exact match on users.email)
```

**Phone lookup logic** (method `findUserByPhone`):

1. Try three fast exact-match variants: stored as-typed, digits-only, `+` + digits.
2. If no match, fall back to a full normalised scan: strips all non-digits from every `users.phone` and compares. (Acceptable at clinic scale.)

Normalisation strips all non-digit characters before comparison, so `+961 71 234 567`, `+96171234567`, and `96171234567` all resolve to the same user.

### `users.is_active` — the only access gate

`User::canAccessPanel()` (path: `app/Domains/Users/Models/User.php`):

```php
'patient' => $this->isPatient() && (bool) $this->is_active,
```

`LoginResponse::toResponse()` additionally checks `is_active` immediately after Fortify validates credentials and redirects to `/login` with an error if false.

### Cloudflare Turnstile (Jul 11, 2026)

All three public auth POST endpoints require a valid `cf-turnstile-response` token before proceeding:

| Endpoint | Enforcement |
|---|---|
| `POST /login` | `VerifyTurnstile` middleware in `config/fortify.php` — runs before `throttle:login` |
| `POST /forgot-password` | `PasswordRecoveryController::sendRecovery()` |
| `POST /activate/{token}` | `ActivateAccountController::store()` |

Shared action: `VerifyTurnstileTokenAction` → `TurnstileService::verify()` (HTTP POST to Cloudflare siteverify). Config: `config/services.php` → `turnstile.site_key` / `turnstile.secret_key`. Generic failure message — no credential or account hints. Tests mock `ITurnstileService`; feature tests use `withTurnstile()` helper in `tests/Pest.php`.

**No other column gates portal login.** `portal_enabled_at` is a UI-only timestamp (see [§19.2](#part-ii--192-known-gaps--explicitly-deferred)).

### `users.account_activated` — removed (Jun 20, 2026)

Columns `account_activated` and `activated_at` were **dropped** by migration `2026_06_20_000004`. Portal first-login side effects now use `account_claimed_at` exclusively (stamped in `LoginResponse::claimPortalAccountOnFirstLogin()`). Reports-access auto-flip at creation uses `User::hasClaimedAccount()` (`account_claimed_at !== null`).

### WhatsApp onboarding on new-user creation

Admin and therapist patient-creation flows support **two onboarding paths** (Jun 25, 2026):

| Path | When | WhatsApp | Token row | `portal_enabled_at` | `account_claimed_at` until first login |
|---|---|---|---|---|---|
| **Token path** (default) | Password field left blank on create | Activation template — `/activate/{token}` as variable `1` | Yes (48 h) | Stamped on first send | `null` |
| **Admin-password path** | Admin sets password on create | Login-ready template — `{APP_URL}/login` as variable `1` | **No** | Stamped on create | `null` |

#### Token path — patient

When `PatientService::createForTherapist()` or `AdminCreatePatientAction::execute()` creates a **brand-new** `users` row (i.e. `existingUserId === null` and a `patients` row was created) **and no admin password was supplied**:

1. After the DB transaction commits, the creation path calls `PatientPortalService::sendActivationLink()` with the resolved phone (patient phone, or guardian phone when the guardian set is complete).
2. `SendPatientActivationAction` validates the phone, records it on the WhatsApp destination user, checks rate limit, stamps `portal_enabled_at`, and dispatches `PatientPortalAccountCreated`.
3. `SendActivationMessageListener` calls `AccountActivationService::issueActivationUrl()` — creates a hashed token row in `account_activation_tokens` (48 h expiry) on the **activation target user** and builds the `/activate/{token}` URL.
4. `SendPatientActivationMessageAction` → `NotificationDispatcher::sendActivationMessage()` sends the link via **Twilio WhatsApp Content Template** — token passed as variable `1`; **no plaintext password** in the message.

**This flow fires exactly once per new `users` row** (when contact phone is available). Linking an existing user to a new therapist does not re-trigger it.

#### Admin-password path — patient

When `AdminCreatePatientAction::execute()` receives a non-empty password on create:

1. Password is hashed on the new `users` row; `portal_enabled_at` is stamped immediately.
2. `SendLoginReadyMessageAction` sends the **login-ready** WhatsApp (`config('services.twilio.whatsapp_login_ready_template')`) with variable `{"1": "{APP_URL}/login"}`.
3. **No** `PatientPortalAccountCreated` event, **no** activation token, **no** `sendActivationLink()` call.
4. Audit: `patient.created_with_admin_password`.
5. `account_claimed_at` remains `null` until the user's **first successful login** (`LoginResponse::claimPortalAccountOnFirstLogin()`).

Admin may later change the password from the **Patient Details identity edit form** (optional New password + Confirm fields) via `AdminResetUserPasswordAction` — no WhatsApp; share out of band.

#### Token path — therapist

When `TherapistService::createTherapist()` completes **without** an admin-supplied password, `TherapistAccountCreated::dispatch($user)` fires. `SendTherapistActivationMessageListener` (queued) issues a token via `AccountActivationService::issueActivationUrl()` and sends directly through `IMessageChannel`. Audit: `therapist.activation_message_sent`.

#### Admin-password path — therapist

When `TherapistService::createTherapist()` receives a non-empty password:

1. Password is hashed; `portal_enabled_at` is stamped; **no** `TherapistAccountCreated` event.
2. `SendLoginReadyMessageAction` sends login-ready WhatsApp (same template as patients).
3. Audit: `therapist.created_with_admin_password`.
4. `account_claimed_at` remains `null` until first login.

Admin may later change the password from the **Edit therapist** modal on Therapist Details (optional New password + Confirm fields) via `AdminResetUserPasswordAction` — no WhatsApp; share out of band.

#### Admin password fields (create + edit)

Password is never a separate quick-action modal. Optional fields live in the standard create/edit forms only:

| Surface | UI | Server path | WhatsApp |
|---|---|---|---|
| Therapist create | `AddTherapist.blade.php` | `TherapistService::createTherapist()` — blank password → token path; set → admin-password path | Activation or login-ready |
| Therapist edit | `EditTherapist.blade.php` | `TherapistDetails::updateTherapistData()` → `AdminResetUserPasswordAction` when password filled | None |
| Patient create | `add-patient-modal.blade.php` | `AdminCreatePatientAction` — same branching as therapist | Activation or login-ready |
| Patient edit | `PatientDetail` inline identity edit | `saveIdentity()` → `AdminResetUserPasswordAction` when password filled | None |

Leave password blank on edit to keep the current hash. Audit on admin reset: `therapist.password_reset_by_admin` / `patient.password_reset_by_admin`.

**Phone resolution for WhatsApp** (`NotificationDispatcher::resolvePhone()`):

1. Use `users.phone` if non-empty.
2. Otherwise fall back to the first linked guardian's phone (oldest `guardian_patients` link for this patient).
3. If neither is found, log `notification.skipped_no_phone` to LogBull (`Log::channel('logbull')->warning`) and skip the send silently.

**WhatsApp channel** (`WhatsAppChannel` implements `IMessageChannel`):

- Bound in `AutomationServiceProvider` — `IMessageChannel::class` → `WhatsAppChannel::class`
- Uses Twilio REST API: `messages->create()` with `contentSid` (`config('services.twilio.whatsapp_activation_template')`) and `contentVariables` JSON (`{"1": "<token>"}`)
- From address: `config('services.twilio.whatsapp_from')` (prefixed `whatsapp:`)
- Delivery failures throw `MessageDeliveryException` — caught and logged in `NotificationDispatcher`; never blocks activation orchestration

**Therapist activation** (token path only — not via `NotificationDispatcher`):

See **Token path — therapist** above. Admin-password therapists skip this listener entirely.

**Activation target user** (`AccountActivationService::resolveActivationTargetUser()`):

- Patient with own phone → token on patient user.
- Phone-less child with guardian-only recipient → token on guardian user (when guardian has no own `patients` rows).

### Manual resend (admin + physio)

All manual sends funnel through the same path:

```
ManagesPatientPortalActivation (trait)
  → PatientPortalService::sendActivationLink()
    → SendPatientActivationAction::execute()
      → PatientPortalAccountCreated::dispatch()
        → SendActivationMessageListener → issueActivationUrl()
          → SendPatientActivationMessageAction → NotificationDispatcher::sendActivationMessage()
            → WhatsAppChannel (IMessageChannel)
```

| Entry point | Location | Method |
|---|---|---|
| Admin Patient Portal card | `PatientDetail` (B2 section) | `sendActivationLink()` |
| Physio profile section | `PatientProfile` (B2 section) | `sendActivationLink()` |
| Physio 3-dot overflow menu | `profile.blade.php` | `resendActivationLinkFromMenu()` |

**Claimed-account guard:** `sendActivationLink()` returns `false` when the activation target user has `account_claimed_at` set. The trait shows toast *"This patient has already logged in."* and sends no WhatsApp. The B2 section is also hidden when activation is complete.

**Resend UI guard (Jun 25):** Manual resend controls render only when `User::canReceiveActivationResend()` is true — i.e. the activation target user has **not** claimed their account **and** an **unconsumed** token row exists (`hasPendingActivationToken()`). Admin-password users (`wasProvisionedWithAdminPassword()`: `portal_enabled_at` set, no token rows, not yet claimed) **never** see resend UI — there is no activation link to resend. Detail pages show an **Awaiting first login** badge instead.

`PatientPortalActivationService::buildContext()` returns `showSection: false` for admin-password patients so the B2 activation card is hidden. `ManagesPatientPortalActivation::getCanResendPortalActivationProperty()` delegates to the same `canReceiveActivationResend()` check on the activation target user.

`ResendTherapistActivationAction` rejects admin-password therapists server-side (`!canReceiveActivationResend()`).

**Rate limit:** `AccountActivationService::assertActivationSendAllowed()` — **1 send per activation target user per hour** (`MAX_SENDS_PER_HOUR = 1`, window 3600 s). Key: `portal-activation:{targetUser.id}`. On exceed: `ActivationRateLimitException` with message *"Activation link already sent recently. Please wait before resending."* — surfaced as inline error in the activation section **and** a Filament warning toast on all three entry points.

**Resend audit:** When a prior token existed for the target user, `SendPatientActivationAction` logs `patient.portal_activation_resent`.

### Token activation page

Public routes (`routes/web.php`):

- `GET /activate/{token}` — show set-password form (`ActivateAccountController::show`)
- `POST /activate/{token}` — consume token (`ActivateAccountController::store`)

`ActivateAccountAction` validates password rules, then delegates to `AccountActivationService::activateAccountWithPassword()` (DB transaction: token lock, expiry/consumed checks, password write, token consumption).

### `account_claimed_at` — first-login marker

`account_claimed_at` is stamped on **every role's first successful login** (patient, therapist, admin), inside `LoginResponse::claimPortalAccountOnFirstLogin()`. For admin-password onboarding, it remains `null` from create until that first login — this is intentional.

Patient-only side effects inside the same method (when `User::isPatient()`): audit logs, guardian row removal, and `not_applicable → pending` reports-access flips for non-first `patients` rows.

It is **not an access gate** for day-to-day login. Its purposes:

1. **`not_applicable → pending` flip** — non-first `patients` rows for this user flip to `pending` with `pending_since = now()` (patients only).
2. **Resend guard** — activation WhatsApp cannot be re-sent once the target user has claimed their account (token-path only).
3. **Guardian lifecycle** — when a child claims their account, linked `guardian_patients` rows are removed (Phase E, patients only).
4. **Forgot-password gate** — see `User::canRequestPasswordReset()` below.

> **Legacy column:** `account_activated` / `activated_at` were **dropped** (migration `2026_06_20_000004`); superseded by `account_claimed_at` for portal first-login side effects (Jun 20).

### `User::canRequestPasswordReset()`

Password recovery (`POST /forgot-password`) is gated per role:

| Role | Allowed when |
|---|---|
| Admin | Always |
| Therapist | `account_claimed_at !== null` (completed first login) |
| Patient | `account_claimed_at !== null` **or** a **consumed** activation token exists |

Unactivated token-path accounts must use the original activation WhatsApp (or admin resend), not forgot-password. Admin-password users who have not logged in yet may use forgot-password once they know their admin-set password — after first login, `account_claimed_at` is set and the gate passes normally.

### Password recovery flow (OTP + broker token)

Public routes (`routes/web.php`, guest middleware):

| Step | Route | Handler |
|---|---|---|
| 1 | `GET/POST /forgot-password` | `PasswordRecoveryController` → `PasswordRecoveryService::initiateRecovery()` |
| 2 | `GET/POST /verify-reset-otp` | OTP verify → broker `createToken()` |
| 3 | `GET /reset-password/{token}` | Fortify `NewPasswordController::create` (form view) |
| 4 | `POST /reset-password` | `ResetPasswordController` → `ResetUserPassword` |

**Channel selection:** phone-shaped input → WhatsApp OTP (`WhatsAppChannel`); otherwise email → `ResetPasswordNotification`.

**Rate limits:**

| Stage | Key / mechanism | Limit | Window |
|---|---|---|---|
| OTP send | `password-reset-otp:{user_id}` | 3 | 3600 s |
| OTP verify | `users.otp_attempts` | 5 per OTP | Until OTP cleared |
| Password submit | `password-reset-submit:{sha256(email:ip)}` | 5 | 900 s |

Submit limiter (`PasswordResetSubmitGuard`) runs **before** broker validation; bucket cleared on successful reset. Broker `throttle => 60` in `config/auth.php` applies to token **generation** via `sendResetLink` only — TheraLink issues tokens from OTP verify instead.

**Anti-enumeration (Jul 1):** Unknown, trashed, and unactivated accounts get a silent redirect back (no `status`, no `error`). Successful OTP dispatch redirects to verify page with generic banner: *"If an account exists, a code has been sent."* Email branch with no deliverable email on file: silent + audit `password_recovery.no_email_on_file`. WhatsApp delivery failure: neutral inline `$errors['input']` — *"We couldn't send a verification code right now. Please try again shortly."* (no email/account hints); internal audit `password_recovery.whatsapp_delivery_failed`.

**On successful reset:** `ResetUserPassword` saves password, calls `RevokeUserSessionsAction` (delete all `sessions` rows for user, null linked `device_fingerprints.session_id`, rotate `remember_token`), audit `user.other_sessions_revoked_on_reset`. Guest redirected to `/login` — resetting device is not kept logged in.

**Key classes:** `PasswordRecoveryService`, `PasswordRecoveryController`, `ResetPasswordController`, `PasswordResetSubmitGuard`, `ResetUserPassword`, `RevokeUserSessionsAction`. Tests: `PasswordResetTest.php`, `PasswordRecoveryNoEmailTest.php`, `PasswordResetSubmitGuardTest.php`.

### `is_temporary_password` — removed (Jun 25, 2026)

Column **dropped** by migration `2026_06_25_000001_drop_is_temporary_password_from_users_table.php`. It was never read or written by application logic after the unified lifecycle refactor; therapist forgot-password gating now uses `account_claimed_at`. The patient temp-password banner was removed from `PatientPanelProvider`.

### `portal_enabled_at` — UI audit timestamp

Set on portal onboarding — by `AccountActivationService::markPortalEnabled()` on first activation **send** (token path), or immediately on create (admin-password path). **Not a security gate** — not read by `canAccessPanel()` or login middleware. Used with `wasProvisionedWithAdminPassword()` to distinguish admin-password users from token-path users awaiting activation.

### DDD layer split (Jun 20 refactor)

| Class | Role |
|---|---|
| `SendPatientActivationAction` | Orchestrator — phone prep, rate limit, event dispatch, resend audit |
| `ActivateAccountAction` | Thin orchestrator — password validation at HTTP boundary |
| `AccountActivationService` | Business logic — tokens, phone, rate limit, guardian routing, activation transaction |
| `SendPatientActivationMessageAction` | Thin wrapper — calls `NotificationDispatcher::sendActivationMessage()` |
| `SendActivationMessageListener` | Event listener — issues token URL, sends WhatsApp, audit `patient.portal_activation_sent` |
| `SendTherapistActivationMessageListener` | Queued listener — therapist onboarding WhatsApp via `IMessageChannel` |
| `NotificationDispatcher` | Resolves phone, builds fallback body, sends via `IMessageChannel` |
| `WhatsAppChannel` | Twilio WhatsApp Content Template delivery |
| `PatientPortalActivationService` | UI context only (`buildContext()`, `hasCompletedActivation()`) |
| `ManagesPatientPortalActivation` | Filament/Livewire trait — toasts, inline errors, 3-dot resend |

Constants live on `AccountActivationService`: `MAX_SENDS_PER_HOUR`, `RATE_LIMIT_WINDOW_SECONDS`, `RATE_LIMIT_MESSAGE`.

---

## Part II — 16. Reports-Access State Machine

### States

| Value | Meaning |
|---|---|
| `not_applicable` | Patient has never logged in; no decision needed yet. Default for all non-first relationships at creation time. |
| `pending` | Patient has logged in at least once and must now decide whether to grant this therapist's reports visibility. |
| `approved` | Patient has approved reports access for this relationship. |
| `declined` | Patient has declined (or the 24 h window lapsed). Only reports visibility is blocked — see below. |

Enum: `App\Domains\Patients\Enums\PatientReportsAccessStatus`

### Transition rules

```
[new relationship created]
    → first relationship for this user_id          → approved   (auto)
    → non-first, user has claimed account (account_claimed_at set)  → pending    (auto, pending_since = now())
    → non-first, account not yet claimed                           → not_applicable

[patient's first successful login — account_claimed_at stamped]
    → all non-first relationships still at not_applicable
      → pending  (pending_since = now())
      ("non-first" = patients.id != min(patients.id) for that user_id)

[patient approves on Reports page]    pending → approved
[patient declines on Reports page]    pending → declined
[AutoDeclineStalePendingReportsAccessJob runs]
    pending, pending_since < now() - 24h  → declined
```

No transition exists from `declined` back to any other state (see [§19.2](#part-ii--192-known-gaps--explicitly-deferred)).

### What `declined` blocks — and what it does not

> **Design decision (confirmed, deliberate):** `declined` blocks **only** the reports visibility for that one therapist relationship. It does not affect:
>
> - The patient's dashboard — the therapist card still appears via `visiblePatients`.
> - Next-appointment data — queries run normally for that `patients` row.
> - Account-status display — the `accountStatusLabel` computed property maps `declined` to `"Limited access"`, not a hard block.
>
> This is intentional. A patient who declines reports sharing still needs to see their upcoming appointments and therapist contact. `declined` is a consent decision about data visibility, not a relationship termination.

### `pending_since` and the auto-decline job

- Column: `patients.pending_since` (nullable timestamp, migration `2026_06_19_000004`).
- Set to `now()` whenever a row transitions into `pending` (at creation or at first-login flip).
- Cleared implicitly by the next status transition (approve or decline).

**Scheduler:** `AutoDeclineStalePendingReportsAccessJob` (path: `app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php`)

Scheduled in `routes/console.php`:

```
->everyThirtyMinutes()->withoutOverlapping()
```

The job selects all `patients` rows where `reports_access_status = pending` AND `pending_since < now() - 24 hours`, flips each to `declined`, and writes an audit log row with `user_id = null` (system-triggered).

Maximum latency between a 24-hour expiry and the actual decline flip: **30 minutes**.

---

## Part II — 17. Patient Portal Pages

### Panel registration

| Layer | Path | Role |
|---|---|---|
| Panel provider | `app/Providers/Filament/PatientPanelProvider.php` | Registers `/patient-dashboard`, discovers pages, auth middleware, `authenticatedRoutes()` for inline PDF view GET routes, render hooks |
| Service provider | `app/Providers/PatientPortalServiceProvider.php` | Binds `IPatientPortalService`, `IPatientPortalRepository`, `IPatientReportViewService` |
| Auth middleware | `app/Core/Auth/Middleware/EnsureUserIsPatient.php` | Blocks non-patient roles from the panel |
| Shared styles | `resources/views/filament/patient/styles.blade.php` | Injected via `PanelsRenderHook::STYLES_AFTER` |
| Sidebar footer | `resources/views/filament/patient/sidebar-footer.blade.php` | Panel chrome |
| Panel CSS | `public/css/filament/Patient/patient-panel.css` | Global patient-panel tokens |

### Multi-therapist relationship model

Patient portal pages are built around **visible patients** — all `patients` rows accessible to the authenticated user:

```
own rows:      patients WHERE user_id = auth()->id()
guardian rows: patients WHERE id IN (
                   guardian_patients.patient_id
                   WHERE guardian_user_id = auth()->id()
               )
```

All visible relationships drive hero stats (`visiblePatients`). The **Your therapists** card grid uses `displayablePatients`, which **always excludes `declined`** relationships. Drill-down navigation: **My Files → Therapist Detail → Case Detail**.

### My Files landing (`Reports.php`)

| Layer | Path |
|---|---|
| Page class | `app/Filament/Patient/Pages/Reports.php` |
| Blade view | `resources/views/filament/patient/pages/reports.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/reports.css` |
| Route | `/patient-dashboard` (panel home — `getRoutePath()` = `/`) |

| Computed property | Source | Notes |
|---|---|---|
| `visiblePatients` | `patients` + `guardian_patients` join | Eager-loads `therapist.user` and `user`. Used for hero stats and consent mutations. |
| `displayablePatients` | filtered `visiblePatients` | Excludes `declined` rows from the therapist card grid. |
| `connectedTherapistCount` / `activeTherapistCount` | stats strip | Hero metrics on landing (from `visiblePatients`). |
| `totalFilesCount` | `patient_document` row count | Therapist-uploaded documents for visible clinical user ids — **not** on-demand PDF reports. |
| `isViewingAsGuardian` / `guardedFirstName` | guardian context | Banner when viewing a ward's account. |
| `pendingPatients` / `approvedPatients` / `declinedPatients` | `reports_access_status` slices | Section filters for consent UI. |
| `caseCountForPatient(Patient)` | `injuries` count | Shown on approved therapist cards. |

The page renders therapist cards in a **single grid** (`displayablePatients`). Each card shows status-specific tags and actions:

| Status | Card behaviour |
|---|---|
| `pending` | Countdown + Approve / Decline buttons (disabled when expired). |
| `approved` | Case count + **View files and details** (or **View past record**) → `TherapistDetail`. |
| `not_applicable` | “Waiting for therapist” / **Awaiting access** (disabled). |
| `declined` | Hidden from grid (`displayablePatients` filter). |

**Approve/decline actions:** `approveAccess(int $patientId)` and `declineAccess(int $patientId)` delegate to `IPatientPortalService`, which calls `PatientPortalRepository::userOwnsPatient()` before mutating. Guardians can approve or decline on behalf of a ward.

### Therapist Detail page (Screen 2)

| Layer | Path |
|---|---|
| Page class | `app/Filament/Patient/Pages/TherapistDetail.php` |
| Blade view | `resources/views/filament/patient/pages/therapist-detail.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/therapist-detail.css` |
| Route | `/patient-dashboard/therapist/{patientId}` |
| Navigation | Hidden (`shouldRegisterNavigation = false`) |

Lists all cases (`injuries`) for one therapist–patient relationship. `mount(int $patientId)` loads the row and aborts unless `userOwnsPatient()` and `reports_access_status = approved`. Each case card links to **View case** → `CaseDetail`.

### Case Detail page (Screen 3)

| Layer | Path |
|---|---|
| Page class | `app/Filament/Patient/Pages/CaseDetail.php` |
| Blade view | `resources/views/filament/patient/pages/case-detail.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/case-detail.css` |
| Route | `/patient-dashboard/case/{injuryId}` |
| Navigation | Hidden (`shouldRegisterNavigation = false`) |

Shows case title/status, conditional closed-case report banner (View + Download), and session history table. `mount(int $injuryId)` resolves the matching `patients` row (`user_id` + therapist profile) and aborts unless `userOwnsPatient()` and approved access.

| Livewire method | Purpose | Audit action |
|---|---|---|
| `downloadCaseReport()` | Force-save case PDF (`streamDownload`) | `patient.case_report_downloaded` |
| `downloadSessionReport(int $sessionId)` | Force-save session PDF; session must belong to mounted injury | `patient.session_report_downloaded` |

Inline **View** actions use GET routes (not Livewire) — see [§19.1](#part-ii--191-patient-report-generation-implemented).

### Profile page

| Layer | Path |
|---|---|
| Page class | `app/Filament/Patient/Pages/Profile.php` |
| Blade view | `resources/views/filament/patient/pages/profile.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/profile.css` |
| Route | `/patient-dashboard/profile` |
| Navigation group | `Account` |

Identity editing (scoped to visible `patients.id` rows) and password change live on one page.

**Password change — Livewire wiring:** form submits via `wire:submit.prevent="savePassword"`. Method is `savePassword()` — there is no `changePassword()` on the component.

**Password behaviour:**

1. `savePassword()` validates `currentPassword`, `newPassword` (min 8), and `newPasswordConfirmation`.
2. Verifies current password with `Hash::check()` against `auth()->user()->password`.
3. Updates `users.password`.

Ownership scope for password change: `auth()->user()` only — no `patients.id` parameter. See [Part III §22](#part-iii--22-ownership-check-inventory).

> **Known drift:** password-change logic lives in the Filament page rather than a dedicated Action/service. See [§19.2](#part-ii--192-known-gaps--explicitly-deferred).

### Inline report view routes (Filament panel)

Registered via `PatientPanelProvider::authenticatedRoutes()` — same auth middleware as the panel (`FilamentRedirectToLogin`, `EnsureUserIsPatient`). Thin closures delegate to `IPatientReportViewService`; response uses `Content-Disposition: inline`.

| Route | Route name | Service method |
|---|---|---|
| `GET /patient-dashboard/view/case/{injuryId}` | `filament.patient.report.case.view` | `getCaseReportForViewing()` |
| `GET /patient-dashboard/view/session/{sessionId}` | `filament.patient.report.session.view` | `getSessionReportForViewing()` |

Service: `app/Domains/PatientPortal/Services/PatientReportViewService.php` (interface: `IPatientReportViewService`).

---

## Part II — 18. Ownership & Security Model

### Dual ownership check

Throughout the patient portal, a user may access a `patients` row's data if either condition is true:

1. `patients.user_id = auth()->id()` — direct ownership
2. A row exists in `guardian_patients` where `guardian_user_id = auth()->id()` AND `patient_id = patients.id` — guardian ownership

The canonical implementation of this check lives in `PatientPortalRepository::userOwnsPatient()` (path: `app/Domains/PatientPortal/Repositories/PatientPortalRepository.php`). It is used by `PatientPortalService::approveReportsAccess()` and `declineReportsAccess()`.

The same pattern is applied inline in the `visiblePatients`, `pendingPatients`, `approvedPatients`, and `declinedPatients` computed properties (Eloquent `where` + `orWhereIn`).

### Security pass status (Jun 19, 2026)

All patient-portal entry points were audited in [Part III](#part-iii--security-pass-phase-1). Summary:

| Location | Check applied? | Status |
|---|---|---|
| `Reports::visiblePatients()` / consent sections | ✅ Dual check inline | Safe |
| `Reports::approveAccess()` / `declineAccess()` | ✅ via `userOwnsPatient` in service | Safe |
| `Reports::pendingCountdown(Patient $patient)` | ✅ `userOwnsPatient()` | Fixed in A7 |
| `Reports::dismissCareTeamNotice(int $patientId)` | ✅ ownership guard | Safe |
| `TherapistDetail::mount(int $patientId)` | ✅ `userOwnsPatient()` + approved | Safe |
| `CaseDetail::mount(int $injuryId)` | ✅ relationship resolution + `userOwnsPatient()` + approved | Safe |
| `CaseDetail::downloadCaseReport()` | ✅ closed + `hasReport()` on mounted injury | Safe |
| `CaseDetail::downloadSessionReport(int $sessionId)` | ✅ session belongs to mounted injury | Safe |
| `PatientReportViewService::getCaseReportForViewing()` | ✅ `userOwnsPatient()` + approved + closed + `hasReport()` | Safe |
| `PatientReportViewService::getSessionReportForViewing()` | ✅ `userOwnsPatient()` + approved | Safe |
| `Profile::savePassword()` | ✅ `auth()->user()` only | Safe |
| `PatientPortalService::sendActivationLink()` | ✅ Claimed guard + rate limit in service/action | Admin + physio resend |

**Summary:** Dual ownership is consistently applied on all read and mutate paths. Drill-down pages use route parameters (`patientId`, `injuryId`, `sessionId`) with server-side ownership checks — never trust client state alone.

---

## Part II — 19. Patient Reports

### 19.1 Patient Report Generation (Implemented)

> **Status: ✅ Implemented (Jun 22, 2026).** Replaces the former §19 gap: *"Report generation — hardcoded 0, no schema/trigger/storage decided."* Updated Jun 22: three-screen drill-down UX + inline View routes via `PatientReportViewService`.

#### Schema (`injuries` table)

| Column | Type | Purpose |
|---|---|---|
| `report_generated_at` | nullable timestamp | Set automatically when a case **first** transitions to `closed` status. Permanent availability marker — **not** overwritten on reopen/re-close. |

Backfill migration applied: **851** historical closed cases populated via `COALESCE(end_date, updated_at)`.

`workout_sessions` — **no schema changes** (existing columns sufficient for session reports).

#### Auto-flag on case close

Two close paths exist:

1. `CloseCaseAction` — dedicated close button
2. `UpdateCaseAction` — edit modal status dropdown

Flag-set consolidated in `InjuryRepository` via private `withReportAvailabilityFlag()` helper. Called from both `closeCase()` and `updateCase()` when the resulting status is `'closed'` and `report_generated_at` is currently `null`.

- Synchronous — same DB write as the close
- No queue job, no observer

#### Case report flow (on-demand PDF)

| Layer | Path |
|---|---|
| Render action | `app/Domains/PatientPortal/Actions/RenderPatientCaseReportAction.php` |
| PDF view | `resources/views/exports/patient-case-report.blade.php` |
| Download entry point | `CaseDetail::downloadCaseReport()` (Livewire — `streamDownload`) |
| Inline view entry point | `GET /patient-dashboard/view/case/{injuryId}` → `IPatientReportViewService::getCaseReportForViewing()` |
| Audit actions | `patient.case_report_downloaded` (download), `patient.case_report_viewed` (inline view) |

**Availability gate (all must pass):**

- `reports_access_status = approved` (patient relationship)
- `injury.status = 'closed'` *(current status — if a case reopens, download/view disappears until re-closed)*
- `injury.hasReport() === true` (`report_generated_at IS NOT NULL`)

`Injury::hasReport()` mirrors `User::hasClaimedAccount()` null-check pattern.

**Storage:** Nothing written to R2 or any disk — on-demand DomPDF render. Download uses `response()->streamDownload()`; inline view uses `Content-Disposition: inline` via Filament `authenticatedRoutes()`.

#### Session history + session report (Case Detail)

Session list and per-session reports live on **Case Detail** (`CaseDetail.php`) — the standalone Session Updates page was removed (Jun 22, 2026).

| Layer | Path |
|---|---|
| Page | `app/Filament/Patient/Pages/CaseDetail.php` |
| Session table | `injury.workoutSessions` ordered by `session_date`, eager-loaded with `sessionExercises.exercise` |
| Download entry point | `CaseDetail::downloadSessionReport(int $sessionId)` (Livewire — `streamDownload`) |
| Inline view entry point | `GET /patient-dashboard/view/session/{sessionId}` → `IPatientReportViewService::getSessionReportForViewing()` |
| Render action | `app/Domains/PatientPortal/Actions/RenderPatientSessionReportAction.php` |
| PDF view | `resources/views/exports/patient-session-report.blade.php` |
| View service | `app/Domains/PatientPortal/Services/PatientReportViewService.php` |
| Audit actions | `patient.session_report_downloaded` (download), `patient.session_report_viewed` (inline view) |

**Ownership chain:** `WorkoutSession → Injury → Patient` (matched on `user_id` + `therapist_id`) → `reports_access_status = approved` → `IPatientPortalRepository::userOwnsPatient()`. Download additionally requires `session.injury_id === CaseDetail.injuryId`.

**Storage:** Nothing written to R2 — on-demand render, same pattern as case report.

#### Design decisions

1. **No stored artifacts** — both reports render on demand; storage write cost deferred entirely to the patient's explicit download action.
2. **Case report gated to `status = closed` (current)** — if a case reopens, download disappears from the portal until re-closed. `report_generated_at` is not cleared on reopen.
3. **Session notes visible by default** — "share with patient" toggle was considered and explicitly dropped; all `workout_sessions.notes` are patient-visible.
4. **No medications section in case report** — out of scope by design decision.
5. **No clinic name column in schema** — `therapist_profiles.clinic_address` and therapist full name used as PDF header. Dedicated clinic-name field flagged as a future schema gap if needed.

#### Security pass (Jun 22, 2026)

Unified audit across both flows — no code changes required. See `docs/sweid/tests/[04] 2026-06-22-task-7-security-pass-results.md`.

---

### 19.2 Known Gaps / Explicitly Deferred

| # | Item | Status |
|---|---|---|
| 1 | **WhatsApp channel** — `WhatsAppChannel` implements `IMessageChannel`; bound in `AutomationServiceProvider`. Twilio Content Template delivery with token as variable `1`. Config: `TWILIO_WHATSAPP_FROM`, `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID`. | ✅ Implemented (Jun 23) |
| 2 | **"Change mind after decline"** — no transition from `declined` to any other state exists in the state machine, the service, or the UI. A declined relationship is permanently declined until a future task adds a re-consent flow. | ⏳ Not started |
| 3 | **Guardian-only password recovery** — token-based activation routes guardian WhatsApp to guardian target user. Users who lose the message still have no self-serve recovery path. | 🔶 Partial — activation works; recovery deferred |
| 4 | **Manual activation resend** — admin B2 section, physio B2 section, physio 3-dot menu, and therapist `TherapistDetails` resend call `sendActivationLink()` / `ResendTherapistActivationAction` (rate-limited **1/hour** per activation target user). UI and server reject when `account_claimed_at` is set or when no unconsumed token exists (admin-password users). | ✅ Implemented |
| 5 | **`portal_enabled_at` is not a security gate** — stamped on token-path first send or immediately on admin-password create. Not read by `canAccessPanel()`, `LoginResponse`, or any middleware. | Documented — design decision |
| 6 | **`Profile::savePassword()` business logic in Filament Page** — noted for future cleanup, not urgent. | 🔶 Known drift |
| 7 | **`AdminCreatePatientAction` still writes `patient_therapist_visits`** — inconsistency with `PatientService::createForTherapist()`. | 🔶 Known drift |
| 8 | **Activation section UI** — shared partial `patient-portal-activation-section.blade.php` uses BEM + panel-scoped CSS (Jun 20). Tailwind utilities in shared partials do not compile into Filament panel CSS. | ✅ Fixed Jun 20 |

---

## Part II — 20. File Flow Reference

End-to-end map of every file involved in Phase 1 patient-portal flows. Use this section before adding or changing portal features.

### 20.1 Account onboarding → WhatsApp

```
[Therapist UI] PatientsList / PatientProfile modal
    └─► PatientService::createForTherapist()
            ├─► GuardianService::resolveOrCreateGuardian()   (if guardian fields present)
            ├─► GuardianService::linkGuardianToPatient()
            └─► (after commit) PatientPortalService::sendActivationLink()   [token path only]
                    └─► SendPatientActivationAction → … → WhatsApp activation template

[Admin UI] AdminCreatePatientAction::execute()
    ├─► (password blank)  → sendActivationLink() → token path (as above)
    └─► (password set)    → hash password, portal_enabled_at
                              └─► SendLoginReadyMessageAction → login-ready WhatsApp (/login URL)
                                  audit: patient.created_with_admin_password

[Therapist onboarding] TherapistService::createTherapist()
    ├─► (password blank)  → TherapistAccountCreated → SendTherapistActivationMessageListener
    │                         → issueActivationUrl() → WhatsApp activation template
    └─► (password set)    → hash password, portal_enabled_at
                              └─► SendLoginReadyMessageAction → login-ready WhatsApp
                                  audit: therapist.created_with_admin_password

[Manual resend — token path only] Admin PatientDetail / Physio PatientProfile / TherapistDetails
    └─► canReceiveActivationResend() must be true (unconsumed token, not claimed)
            └─► sendActivationLink() or ResendTherapistActivationAction
                    └─► (same activation template path)

[Patient activates — token path] GET/POST /activate/{token}
    └─► ActivateAccountController → ActivateAccountAction
            └─► AccountActivationService::activateAccountWithPassword()

[First login — all paths] POST /login → LoginResponse::claimPortalAccountOnFirstLogin()
    └─► stamps account_claimed_at (all roles); patient-only side effects when isPatient()
            └─► audit `patient.account_claimed` + `patient.portal_activated` (canonical portal-activation audit — not written on activation send)
```

| Layer | Files |
|---|---|
| Creation actions | `app/Domains/Patients/Services/PatientService.php`, `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` |
| Therapist creation | `app/Domains/Therapists/Services/TherapistService.php`, `SendTherapistActivationMessageListener.php` |
| Login-ready WhatsApp | `app/Core/Auth/Actions/SendLoginReadyMessageAction.php` |
| Admin password (edit) | `app/Filament/Admin/Pages/Therapist/TherapistDetails.php`, `PatientDetail.php` |
| Admin password (create forms) | `AddTherapist.blade.php`, `add-patient-modal.blade.php` |
| Admin password reset action | `app/Core/Auth/Actions/AdminResetUserPasswordAction.php` |
| Password recovery service | `app/Core/Auth/Services/PasswordRecoveryService.php` |
| Password reset submit guard | `app/Core/Auth/Support/PasswordResetSubmitGuard.php` |
| Guest reset controller | `app/Core/Auth/Http/Controllers/ResetPasswordController.php` |
| Session revocation on reset | `app/Core/Auth/Actions/RevokeUserSessionsAction.php` |
| Activation service | `app/Domains/PatientPortal/Services/AccountActivationService.php`, `IAccountActivationService.php` |
| Actions | `SendPatientActivationAction.php`, `SendPatientActivationMessageAction.php`, `ActivateAccountAction.php` |
| UI trait | `app/Filament/Concerns/ManagesPatientPortalActivation.php` |
| Shared partial | `resources/views/filament/shared/patient-portal-activation-section.blade.php` |
| Guardian | `app/Domains/Patients/Services/GuardianService.php`, `GuardianPatient.php` |
| Token model | `app/Domains/PatientPortal/Models/AccountActivationToken.php` |
| Event / listeners | `PatientPortalAccountCreated.php`, `SendActivationMessageListener.php`, `TherapistAccountCreated.php`, `SendTherapistActivationMessageListener.php` |
| WhatsApp dispatch | `NotificationDispatcher.php`, `WhatsAppChannel.php`, `IMessageChannel.php`, `AutomationServiceProvider.php` |
| Public controller | `app/Http/Controllers/Auth/ActivateAccountController.php` |
| Twilio config | `config/services.php` → `twilio.whatsapp_from`, `twilio.whatsapp_activation_template`, `twilio.whatsapp_login_ready_template` |

### 20.2 Login → first-activation flip

```
POST /login
    └─► FortifyServiceProvider::authenticateUsing()   (email or phone lookup)
            └─► LoginResponse::toResponse()
                    ├─► is_active gate (logout + error if false)
                    ├─► claimPortalAccountOnFirstLogin()   (account_claimed_at stamp — all roles)
                    │       └─► patient-only: not_applicable → pending, guardian removal, audits
                    └─► redirect → /patient-dashboard
```

| Layer | Files |
|---|---|
| Auth | `app/Providers/FortifyServiceProvider.php`, `app/Core/Auth/Responses/LoginResponse.php` |
| Panel access | `app/Domains/Users/Models/User.php` (`canAccessPanel()`, `isPatient()`) |
| Middleware | `app/Core/Auth/Middleware/EnsureUserIsPatient.php`, `app/Core/Auth/Middleware/FilamentRedirectToLogin.php` |

### 20.3 Patient portal UI (read paths)

```
GET /patient-dashboard[/*]
    └─► PatientPanelProvider (page discovery + authenticatedRoutes)
            ├─► Reports.php          → reports.blade.php          → reports.css           (panel home — My Files)
            ├─► TherapistDetail.php  → therapist-detail.blade.php → therapist-detail.css (hidden nav)
            ├─► CaseDetail.php       → case-detail.blade.php      → case-detail.css       (hidden nav)
            └─► Profile.php          → profile.blade.php          → profile.css
                    (identity + password change)

GET /patient-dashboard/view/case/{injuryId}     → IPatientReportViewService (inline case PDF)
GET /patient-dashboard/view/session/{sessionId} → IPatientReportViewService (inline session PDF)
```

| Page | Livewire public methods | Delegates to |
|---|---|---|
| `Reports` | `approveAccess()`, `declineAccess()`, `pendingCountdown()`, `dismissCareTeamNotice()`, `caseCountForPatient()` | `IPatientPortalService` |
| `TherapistDetail` | *(read-only)* | Eloquent via `patient()` computed |
| `CaseDetail` | `downloadCaseReport()`, `downloadSessionReport(int $sessionId)` | `RenderPatientCaseReportAction` / `RenderPatientSessionReportAction` |
| `Profile` | `savePassword()`, `saveProfile()`, guardian/identity actions | `auth()->user()` / identity actions |

### 20.4 Reports-access state machine (background)

```
routes/console.php
    └─► Schedule::job(AutoDeclineStalePendingReportsAccessJob)  every 30 min
            └─► pending + pending_since < now()-24h  →  declined + audit log
```

| Layer | Files |
|---|---|
| Service | `app/Domains/PatientPortal/Services/PatientPortalService.php` |
| Repository | `app/Domains/PatientPortal/Repositories/PatientPortalRepository.php` |
| Enum | `app/Domains/Patients/Enums/PatientReportsAccessStatus.php` |
| Job | `app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php` |
| Scheduler | `routes/console.php` |

### 20.5 Admin + physio portal activation (not patient-facing)

```
Admin PatientDetail / Physio PatientProfile
    └─► ManagesPatientPortalActivation::sendActivationLink()
            or resendActivationLinkFromMenu()  (physio header 3-dot menu)
                └─► PatientPortalService::sendActivationLink()
                        └─► SendPatientActivationAction (1/hour rate limit per target user)
```

| Layer | Files |
|---|---|
| Admin UI | `app/Filament/Admin/Pages/PatientDetail.php` |
| Physio UI | `app/Filament/Physio/Patients/Pages/PatientProfile.php`, `profile.blade.php` |
| Trait | `app/Filament/Concerns/ManagesPatientPortalActivation.php` |
| Service / action | `PatientPortalService.php`, `SendPatientActivationAction.php`, `AccountActivationService.php` |
| Rate limit exception | `app/Domains/Automation/Exceptions/ActivationRateLimitException.php` |
| Admin CSS | `public/css/filament/Admin/Pages/patient-detail.css` (`.patient-detail__portal-activation`) |
| Physio CSS | `public/css/filament/Physio/Patient/patientDetails.css` (`.portal-activation`) |

### 20.6 Tests

| Suite | Path | Covers |
|---|---|---|
| Security pass | `tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php` | Guardian login, cross-guardian isolation, ownership, rate limits |
| Activation rate limit | `tests/Feature/Domains/PatientPortal/PatientActivationRateLimitTest.php` | 1/hour limit, target-user key, inline + toast on all entry points |
| Activation resend | `tests/Feature/Domains/PatientPortal/PatientActivationResendTest.php` | 3-dot menu, claimed guard |
| Activation link / token | `tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php` | Token issue, `/activate/{token}`, login after activation |
| Creation auto-send | `tests/Feature/Domains/Patients/PatientCreationActivationMessageTest.php` | WhatsApp at create, guardian routing |
| Activation scaffolding | `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` | End-to-end activation flows |
| Dashboard feature | `tests/Feature/Filament/Patient/PatientDashboardTest.php` | My Files landing, therapist cards, drill-down navigation, guardian banner |
| Case report download | `tests/Feature/Filament/Patient/PatientCaseReportDownloadTest.php` | Closed-case PDF gate on `CaseDetail`, cross-therapist scoping |
| Case/session inline view | `tests/Feature/Filament/Patient/PatientReportViewTest.php` | Inline PDF headers, cross-ownership 403, audit `*_viewed` |
| Session report download | `tests/Feature/Filament/Patient/PatientSessionReportDownloadTest.php` | On-demand session PDF on `CaseDetail`, audit log |
| Phone login | `tests/Feature/Auth/PhoneLoginTest.php` | Patient redirect to `/patient-dashboard` |
| Auto-decline | `tests/Feature/Domains/Patients/AutoDeclineReportsAccessTest.php` | 24h stale-pending job |

### 20.7 Patient report generation (case + session PDFs)

```
[Case closes]
    └─► InjuryRepository::withReportAvailabilityFlag()
            └─► injuries.report_generated_at = now()   (first close only)

[Patient — Case Detail — download]
    └─► CaseDetail::downloadCaseReport()
            ├─► ownership: approved relationship + userOwnsPatient + closed + hasReport()
            ├─► RenderPatientCaseReportAction::execute($injury)
            └─► audit: patient.case_report_downloaded

[Patient — Case Detail — inline view]
    └─► GET /patient-dashboard/view/case/{injuryId}
            ├─► PatientReportViewService::getCaseReportForViewing()
            └─► audit: patient.case_report_viewed

[Patient — Case Detail — session download]
    └─► CaseDetail::downloadSessionReport(int $sessionId)
            ├─► ownership: session.injury_id = mounted injury + approved Patient + userOwnsPatient
            ├─► RenderPatientSessionReportAction::execute($session)
            └─► audit: patient.session_report_downloaded

[Patient — Case Detail — session inline view]
    └─► GET /patient-dashboard/view/session/{sessionId}
            ├─► PatientReportViewService::getSessionReportForViewing()
            └─► audit: patient.session_report_viewed
```

| Layer | Files |
|---|---|
| Schema | `injuries.report_generated_at` (migration + backfill) |
| Auto-flag | `app/Domains/Injuries/Repositories/InjuryRepository.php` (`withReportAvailabilityFlag`) |
| Case render | `RenderPatientCaseReportAction.php`, `exports/patient-case-report.blade.php` |
| Session render | `RenderPatientSessionReportAction.php`, `exports/patient-session-report.blade.php` |
| Inline view service | `PatientReportViewService.php`, `IPatientReportViewService.php` |
| UI | `CaseDetail.php`, `case-detail.blade.php`; routes in `PatientPanelProvider::authenticatedRoutes()` |
| Model helper | `Injury::hasReport()` |
| Tests | `PatientCaseReportDownloadTest.php`, `PatientSessionReportDownloadTest.php`, `PatientReportViewTest.php` |

Nothing is written to R2 or disk — download uses `streamDownload()`; inline view uses `Content-Disposition: inline`.

---

# Part III — Security Pass (Phase 1)

> **Date:** Jun 19, 2026 (initial pass) · **Updated:** Jun 20, 2026 (activation hardening)  
> **Scope:** Adversarial security review of Guardian + Patient Portal  
> **Verification:** `PatientPortalSecurityPassTest` + activation suite  
> **Full suite (Jun 20):** **1316 passed · 0 failed · 8365 assertions**

---

## Part III — 21. Guardian-only Login

### What was tested

Created the exact scenario: child patient with `users.phone = null`, new guardian-only user (zero `patients` rows), full patient-creation path with real WhatsApp dispatch (mocked `IMessageChannel` only), then activation via `/activate/{token}` and `POST /login`.

Test: `PatientPortalSecurityPassTest` → `§1 guardian-only login via /login`.

### What was found (Jun 19 pass)

**Broken before the Jun 19 security pass** — plaintext-password activation targeted the guardian phone but password was hashed on the child user only.

**Current model (Jun 20):** Token-based activation. `AccountActivationService::resolveActivationTargetUser()` issues the token on the guardian-only user; the guardian sets their password via `/activate/{token}`. The Jun 19 `syncSmsRecipientCredentials()` workaround is **removed** — superseded by target-user token routing.

### Historical fix (Jun 19 — superseded Jun 20)

`NotificationDispatcher::syncSmsRecipientCredentials()` copied temporary passwords to guardian-only recipients. Removed when activation moved to token links.

### Test results after fix

| Case | Result |
|---|---|
| Guardian-only user + activation link → set password → `POST /login` | ✅ Authenticates as guardian |
| Guardian-only user after login → `GET /patient-dashboard` | ✅ 200 OK |

### Remaining acceptable gap

Guardian-only users still have **no self-serve password re-send/recovery path** if they lose the WhatsApp message. Documented future item. See [Part II §19.2](#part-ii--192-known-gaps--explicitly-deferred).

---

## Part III — 22. Ownership Check Inventory

### Patient panel pages audited

| File | Public methods accepting ID-like input | Ownership check | Status |
|---|---|---|---|
| `Reports.php` | `approveAccess(int $patientId)`, `declineAccess(int $patientId)`, `dismissCareTeamNotice(int $patientId)` | `PatientPortalService` / `userOwnsPatient()` → 403 | ✅ Safe |
| `Reports.php` | `pendingCountdown(Patient $patient)` | `IPatientPortalRepository::userOwnsPatient()` | ✅ Fixed in A7 |
| `TherapistDetail.php` | `mount(int $patientId)` | `userOwnsPatient()` + approved | ✅ Safe |
| `CaseDetail.php` | `mount(int $injuryId)` | relationship resolution + `userOwnsPatient()` + approved | ✅ Safe |
| `CaseDetail.php` | `downloadSessionReport(int $sessionId)` | session belongs to mounted injury | ✅ Safe |
| `Profile.php` | `savePassword()` | Operates on `auth()->user()` only | ✅ Safe |
| Inline view routes | `injuryId` / `sessionId` URL params | `PatientReportViewService` → `userOwnsPatient()` | ✅ Safe |

Blade wiring: profile password form must call `wire:submit.prevent="savePassword"` (not `changePassword`). Documented in [Part II §17](#part-ii--17-patient-portal-pages).

Patient panel pages under `app/Filament/Patient/Pages/`: `Reports`, `TherapistDetail`, `CaseDetail`, `Profile`.

### Patient-portal route parameters

The patient panel registers discovered pages plus two authenticated GET routes for inline PDF viewing (`/view/case/{injuryId}`, `/view/session/{sessionId}`). Ownership is enforced in `mount()` or `PatientReportViewService` — never trust URL IDs without `userOwnsPatient()`. `EncryptedId::decode()` is not used in the patient panel — N/A.

### Admin Patient Detail portal actions

| Action | Guard | Re-verified |
|---|---|---|
| `PatientDetail` Livewire `sendActivationLink()` | Policy + trait guard; service claimed check | ✅ Admin + physio via trait |

Non-admin direct service calls throw `HttpException 403`. Confirmed.

### GuardianService exposure

`resolveOrCreateGuardian()` and `linkGuardianToPatient()` are **not referenced** from any patient-portal page (static source audit). They are only invoked from `PatientService::createForTherapist()` and `AdminCreatePatientAction::execute()` — both behind authenticated therapist/admin flows.

**Note for future hardening (not a patient-portal HTTP gap):** `IGuardianService` remains callable from PHP/console without an authorization wrapper. No web route exposes it today.

### Fix required in this section

None beyond the guardian login fix in §21 (same root cause).

---

## Part III — 23. Cross-Guardian Isolation

### What was tested

Two unrelated children (`patientA`, `patientB`), each with their own guardian (`guardianA`, `guardianB`). Guardian A's session attempted, with crafted IDs, to:

- Read or mutate another guardian's reports-access state (service layer)
- View another guardian's ward name on My Files HTML

Test: `PatientPortalSecurityPassTest` → `§3 cross-guardian isolation`.

### What was found

All checks passed. Guardian A cannot read or mutate Guardian B's data through any tested patient-portal path.

### Fix required

None.

---

## Part III — 24. Reports-Access Adversarial Checks

### Direct approve/decline on invalid states

| Invocation | Expected | Result |
|---|---|---|
| `approveAccess` on `not_applicable` | No-op, status unchanged | ✅ |
| `approveAccess` on `approved` | No-op, status unchanged | ✅ |
| `declineAccess` on `declined` | No-op, status unchanged | ✅ |
| `approveReportsAccess` cross-guardian (service) | 403 | ✅ |
| `declineReportsAccess` cross-guardian (service) | 403 | ✅ |

### `pending_since` manipulation

Searched all patient-portal pages for writes to `pending_since`. **No client-reachable Livewire method mutates this column.** Only server paths set it: patient creation, first-login flip (`LoginResponse`), and the auto-decline job.

Adversarial test: approve a pending relationship via Livewire — `pending_since` timestamp unchanged (only `reports_access_status` moves to `approved`).

### Fix required

None.

---

## Part III — 25. Password & Activation Security

### Plaintext password / activation secret logging

Grepped all activation paths for persisted logs containing activation URLs or passwords.

| Location | Secret in persisted log? |
|---|---|
| `NotificationDispatcher` → WhatsApp body | Activation URL in transit to Twilio only — not persisted |
| LogBull on WhatsApp skip/failure | `notification.skipped_no_phone` / `notification.delivery_failed` / `whatsapp.send_failed` — message contains `user_id` or redacted exception text — **never the token or password** |
| `AuditLog` (`patient.portal_activation_sent`, `patient.portal_activation_resent`, `therapist.activation_message_sent`, etc.) | **Never includes token or password** |
| `account_activation_tokens` | Stores **SHA-256 hash** only — plain token never persisted |

Security-pass tests assert no LogBull payload or `audit_logs` row contains activation secrets after a full guardian-child creation flow. ✅

### Forgot-password gate (`User::canRequestPasswordReset()`)

Therapists require `account_claimed_at !== null`. Patients additionally pass if a consumed activation token exists. Admins always pass. No Livewire surface exposes a bypass. Covered by `UnifiedActivationLifecycleTest` and `PasswordResetTest`. ✅

### Password recovery rate limits & anti-enumeration (Jul 1, 2026)

| Stage | Enforcement | Limit | UX on exceed |
|---|---|---|---|
| OTP send | `PasswordRecoveryService::assertOtpSendAllowed()` | 3 / hour per user | `session('error')` on forgot form |
| OTP verify | `PasswordRecoveryService::verifyOtp()` — `otp_attempts` | 5 per OTP | `session('error')` on verify form |
| Password submit | `PasswordResetSubmitGuard::check()` in `ResetPasswordController` | 5 / 15 min per email+IP | `$errors['email']` on reset form |

**Enumeration-safe responses:** All non-delivery failure paths for unknown/unactivated identifiers are indistinguishable (silent back). Delivery failures use account-neutral copy only. Internal audits: `password_recovery.no_email_on_file`, `password_recovery.whatsapp_delivery_failed` — never user-visible.

**Session invalidation on reset:** `ResetUserPassword` → `RevokeUserSessionsAction` + `remember_token` rotation + audit `user.other_sessions_revoked_on_reset`. ✅

**Tests:** `PasswordResetTest.php` (feature), `PasswordRecoveryNoEmailTest.php`, `PasswordResetSubmitGuardTest.php` (unit). Full suite baseline after hardening: **1441 passed, 0 failed**.

### Cloudflare Turnstile bot protection (Jul 11, 2026)

| Form | Class / middleware | Runs before |
|---|---|---|
| `POST /login` | `VerifyTurnstile` middleware | Fortify credential check + `throttle:login` lockout |
| `POST /forgot-password` | `PasswordRecoveryController::sendRecovery()` | `InitiatePasswordRecoveryAction` |
| `POST /activate/{token}` | `ActivateAccountController::store()` | `ActivateAccountAction` |

Implementation: `VerifyTurnstileTokenAction` → `ITurnstileService` / `TurnstileService` (siteverify HTTP). Blade: `resources/views/components/turnstile-{scripts,widget}.blade.php`. Env: `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`. Failure UX: `VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE` — no enumeration or credential hints. Login Turnstile failure does **not** increment `LoginAttemptService` counters (middleware ordering).

**Tests:** `TurnstileLoginTest.php` (feature), `TurnstileServiceTest.php` (unit). Auth feature suite uses `withTurnstile()` in `tests/Pest.php`; `TestCase` binds a passing mock `ITurnstileService`. Full suite baseline after Turnstile: **1689 passed, 0 failed** (9941 assertions).

### Resend activation rate limit (1/hour)

Rate-limit enforcement: `AccountActivationService::assertActivationSendAllowed()`.

| Setting | Value |
|---|---|
| Max sends | `MAX_SENDS_PER_HOUR = 1` |
| Window | `3600` seconds |
| Key | `portal-activation:{targetUser.id}` where `targetUser = resolveActivationTargetUser(patientUser)` |
| UX | Inline error in activation section + Filament warning toast on admin B2, physio B2, and physio 3-dot resend |

Test: one successful send → second within the hour throws `ActivationRateLimitException`. Guardian-managed children share the guardian target user's bucket. ✅

### Fix required

None.

---

## Part III — 26. Security Pass Summary

### Full-suite result

**1219 passed · 0 failed · 7987 assertions** (Jun 19 baseline)

**1316 passed · 0 failed · 8365 assertions** (Jun 20 — after activation hardening)

**1417 passed · 0 failed · 8706 assertions** (Jun 29 — prior baseline)

**1441 passed · 0 failed · 8849 assertions** (Jul 1 — password recovery hardening)

**1689 passed · 0 failed · 9941 assertions** (Jul 11 — current baseline; Cloudflare Turnstile on public auth forms)

New/updated test files (Jun 19–20):

- `PatientPortalSecurityPassTest.php`
- `PatientActivationRateLimitTest.php` (Jun 20)
- `PatientActivationResendTest.php` (Jun 20)
- `PatientActivationLinkTest.php`, `PatientActivationConfirmTest.php`
- `PatientCreationActivationMessageTest.php`, `ActivationScaffoldingTest.php`

### Issues found and fixed

| # | Issue | Fix |
|---|---|---|
| 1 | **Guardian-only login broken** (Jun 19) | Superseded Jun 20 — token issued on guardian target user via `AccountActivationService` |
| 2 | **`Reports::pendingCountdown()` ownership gap** (A7) | `userOwnsPatient()` guard — fixed in prior pass, re-verified here |
| 3 | **`ActivationScaffoldingTest` constructor drift** after `NotificationDispatcher` DI change | Tests updated to inject `IPatientSearchService` |
| 4 | **`profile.blade.php` password form method mismatch** — form called `changePassword` but page defines `savePassword()` | Blade updated to `wire:submit.prevent="savePassword"` |

### Checked and confirmed safe

- `Profile::savePassword()` operates only on `auth()->user()` — no ID parameter
- Patient panel has no URL route parameters requiring `EncryptedId` + ownership
- Admin portal actions enforce admin role at service layer (403 for non-admin)
- `GuardianService` not exposed via patient-portal HTTP/Livewire
- Cross-guardian isolation on My Files and drill-down read/mutate paths
- Reports-access approve/decline no-ops on invalid states; cross-guardian blocked at service layer
- No client path to reset `pending_since`
- Plaintext activation password / token never persisted to LogBull or `audit_logs`
- Forgot-password gated by `canRequestPasswordReset()` — not by removed `is_temporary_password` column
- Password recovery anti-enumeration + submit rate limit + session revocation on reset (Jul 1)
- Cloudflare Turnstile on login, forgot-password, and activate — before credential/recovery logic; lockout not incremented on login Turnstile failure (Jul 11)
- Resend activation rate limit keyed per **activation target user** — 1/hour; inline + toast on all entry points (Jun 20)

### Flagged for a future pass (not fixed — no patient-portal HTTP exposure today)

| Item | Notes |
|---|---|
| `IGuardianService::linkGuardianToPatient()` callable from PHP without auth wrapper | No web route; therapist/admin creation paths only today |
| Guardian-only password recovery / admin re-send | No `patients` row to anchor admin resend — documented deferred item |
| Livewire `approveAccess`/`declineAccess` swallows 403 | Service layer blocks the mutation; UI may not surface the error — UX gap, not a data leak |

---

## Appendix A — Corrections to Task Brief

The following items in the task brief differed from the live code. Part II reflects reality, not the brief.

### A1 — `EnablePortalAccessAction` / `enablePortalAccess()` removed

The brief referred to admin "enable portal access" as a separate action. **`PatientPortalService::enablePortalAccess()` and `resendActivation()` were removed.** Portal activation is now exclusively via `sendActivationLink()` (auto on create + manual resend in admin/physio B2 sections and physio 3-dot menu). `portal_enabled_at` is stamped by `AccountActivationService::markPortalEnabled()` on send.

### A2 — WhatsApp is link-based, not plaintext password

Activation WhatsApp uses a Twilio Content Template with the token as variable `1`, plus a fallback plain-text body containing `/activate/{token}` (48 h expiry). The patient/guardian sets their password on the public activation page. No plaintext password is included in the message.

### A3 — WhatsApp fires via event/listener after `SendPatientActivationAction`

The brief describes the messaging flow as firing from `PatientService`/`AdminCreatePatientAction` directly. In reality both paths call `PatientPortalService::sendActivationLink()` after commit, which runs `SendPatientActivationAction` and dispatches `PatientPortalAccountCreated`; `SendActivationMessageListener` issues the token URL and sends WhatsApp via `SendPatientActivationMessageAction` → `NotificationDispatcher::sendActivationMessage()` → `WhatsAppChannel`.

### A4 — Phone fallback to guardian for WhatsApp

The brief does not mention it, but `NotificationDispatcher::resolvePhone()` falls back to the first linked guardian's phone when the patient user has no phone. This is how child-patient (phone = null) activations work: the guardian receives the WhatsApp.

### A5 — `AutoDeclineStalePendingReportsAccessJob` runs every 30 minutes, not hourly

The brief implies an hourly or "24h" schedule. The job is scheduled `->everyThirtyMinutes()` in `routes/console.php`. The **threshold** for stale pending records is 24 hours (set on `pending_since`); the **scheduler frequency** is every 30 minutes. Maximum auto-decline latency is 30 minutes after the 24-hour window expires.

### A6 — Admin creation: user row created even without therapist assignment

The brief states "admin creation additionally requires a therapist to be assigned before guardian data can be submitted". More precisely: the `users` row **is** created even if no therapist is assigned. What requires a therapist is the `patients` row, the guardian link, and the activation WhatsApp. The action returns early after creating the `users` row if `therapistProfileId <= 0`.

### A7 — Documentation-only vs live fixes

This document was originally written as documentation only (no code changes). Subsequent work added:

- Token-based activation + `account_activation_tokens` table (Jun 20)
- WhatsApp channel via Twilio Content Template — `WhatsAppChannel`/`IMessageChannel` (Jun 23)
- `AccountActivationService` DDD refactor — business logic moved out of actions (Jun 20)
- Auto-send on create restored; physio 3-dot resend; claimed-account guard; 1/hour rate limit (Jun 20)
- Activation section BEM/CSS styling fix (Jun 20)
- `NotificationDispatcher::syncSmsRecipientCredentials()` — guardian login fix (Jun 19, **superseded** Jun 20)
- `Reports::pendingCountdown()` ownership guard (A7)
- `profile.blade.php` — `wire:submit.prevent="savePassword"` aligned to `Profile::savePassword()`
- Portal UX drill-down (My Files → Therapist Detail → Case Detail) + inline PDF view routes (Jun 22)
- Cloudflare Turnstile bot protection on public auth forms — login, forgot-password, activate (Jul 11)

See [Part III](#part-iii--security-pass-phase-1) for the full security-pass changelog.

---

## Appendix B — Known DB Column Typos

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

*TheraLink — Patient Account & Portal Architecture · Confidential · Jun 2026*
