# TheraLink — Phase 1 Patient Portal Architecture

> **Last Updated:** Jun 19, 2026
> **Verification status:** All claims verified against live migrations, models, services, actions, listeners, and Filament pages as of Jun 19, 2026. Discrepancies between this document and the task brief are captured in [Appendix A](#appendix-a--corrections-to-task-brief).
> **Scope:** Guardian model, patient-portal login, SMS activation, reports-access state machine, Dashboard and Reports pages, ownership model.
> **Stack:** Laravel 12 · PHP 8.4 · PostgreSQL · Livewire 3 · Filament 4

---

## Table of Contents

1. [Identity Model](#1-identity-model)
2. [Patient Creation — Contact Requirement](#2-patient-creation--contact-requirement)
3. [Login & Access](#3-login--access)
4. [Reports-Access State Machine](#4-reports-access-state-machine)
5. [Patient Portal Pages](#5-patient-portal-pages)
6. [Ownership & Security Model](#6-ownership--security-model)
7. [Known Gaps / Explicitly Deferred](#7-known-gaps--explicitly-deferred)
8. [File Flow Reference](#8-file-flow-reference)

Appendices

- [Appendix A — Corrections to Task Brief](#appendix-a--corrections-to-task-brief)

---

## 1. Identity Model

### Core tables

| Table | Purpose |
|---|---|
| `users` | One row per real human being. Holds all identity fields (`first_name`, `middle_name`, `last_name`, `date_of_birth`, `gender`, `phone`, `email`) and all auth/portal columns. |
| `patients` | One row per **therapist relationship** — a single user may have multiple `patients` rows, one for each therapist who has treated them. |
| `guardian_patients` | Pivot linking a guardian `users` row to a child `patients` row. |

> `users` and `patients` were separated in the Phase 2 identity split (migration series `2026_05_22_*`). This document covers the Phase 1 portal built on top of that foundation.

### `patients` table (portal-relevant columns)

| Column | Type | Notes |
|---|---|---|
| `user_id` | `bigint FK → users.id` | The patient/child user. May be `null` in a future guardian-child model (child with no direct login), but currently always set. |
| `therapist_id` | `bigint FK → therapist_profiles.id` | Owning therapist relationship. |
| `reports_access_status` | `string` (default `not_applicable`) | Enum: `not_applicable`, `pending`, `approved`, `declined`. See §4. |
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

A child patient's `users` row has `phone = null` because the guardian supplies the contact phone. The guardian has their own separate `users` row with their phone. The guardian user receives the child's activation SMS via a fallback in `NotificationDispatcher::resolvePhone()` (see §3).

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

## 2. Patient Creation — Contact Requirement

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

`AdminCreatePatientAction::execute()` creates the `users` row first, then checks `therapistProfileId`. If no therapist has been assigned (`therapistProfileId <= 0`), the action **returns early**: no `patients` row is created, no guardian is linked, and no activation SMS is sent. Guardian data cannot be persisted without a `patients` row to attach it to. Therefore:

> **Admin patient creation requires a therapist to be assigned before any guardian data, `patients` record, or activation SMS is produced.** Submitting the form with guardian fields filled but without a therapist selection will create a `users` row only, and guardian data will be silently discarded.

### Guardian phone deduplication

When a guardian is provided, `GuardianService::resolveOrCreateGuardian()` (path: `app/Domains/Patients/Services/GuardianService.php`) calls `PatientSearchService::userByNormalizedPhone()` before creating:

- **Phone matches an existing `users` row** → reuses that row silently. No name comparison, no warning UI. The existing user's name is not updated.
- **No match** → creates a new `users` row with `role = patient`, `is_active = true`, `account_activated = false`, and a random unusable password (`Str::password(40)`).

The dedup is phone-only. Name mismatches are not surfaced to the admin.

> **Guardian credential sync:** When a child patient is created with a guardian, the activation SMS is sent to the guardian's phone (via `NotificationDispatcher::resolvePhone()` fallback). `NotificationDispatcher::syncSmsRecipientCredentials()` copies the temporary password to the guardian-only `users` row before send, so guardian login works. Guardian-only users who **lose the SMS** still have no self-serve recovery path (no `patients` row → admin `resendActivation` cannot target them). See §7 and `TheraLink-Phase1-Patient-Portal-Security-Pass.md` §1.

---

## 3. Login & Access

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

**No other column gates portal login.** `portal_enabled_at` is a UI-only timestamp (see §7).

### `users.account_activated` — first-login marker only

`account_activated` is a **one-way boolean** that flips from `false` → `true` exactly once: on the patient's first successful login, inside `LoginResponse::activatePatientOnFirstLogin()`.

It is **not an access gate**. Its sole purpose is to drive two side-effects that run at that first-login moment:

1. **`not_applicable → pending` flip** — any `patients` row for this user (beyond the oldest one) that still has `reports_access_status = not_applicable` is flipped to `pending` with `pending_since = now()`. "Oldest" is defined as the row with the lowest `patients.id`.
2. **Session welcome flash** — if `is_temporary_password` is set, a one-time flash banner prompts the user to change their password.

### SMS activation on new-user creation

When `PatientService::createForTherapist()` or `AdminCreatePatientAction::execute()` creates a **brand-new** `users` row (i.e. `existingUserId === null`):

1. `PortalPasswordGenerator::generate()` is called to produce a temporary password.
2. The hashed password is persisted; `is_temporary_password = true` is set on the `users` row.
3. After the DB transaction commits, `PatientPortalAccountCreated` event is dispatched, carrying the `User` model and the **plain-text** password (held only in memory).
4. `SendActivationSmsListener` handles the event: delegates to `SendPatientActivationSmsAction` → `NotificationDispatcher::sendActivationSms()`.
5. SMS is sent with the activation URL, phone number, and plain-text password. The plain-text value is never stored.

**This flow fires exactly once per new `users` row.** Linking an existing user to a new therapist does not re-trigger it.

**Phone resolution for SMS** (`NotificationDispatcher::resolvePhone()`):
1. Use `users.phone` if non-empty.
2. Otherwise fall back to the first linked guardian's phone (oldest `guardian_patients` link for this patient).
3. If neither is found, log a `SystemError` and skip the send silently.

### `PortalPasswordGenerator` — entropy & format

Path: `app/Domains/Automation/Support/PortalPasswordGenerator.php`

- **Alphabet:** 55 unambiguous characters — uppercase A–Z minus I and O (24), lowercase a–z minus i, l, o (23), digits 2–9 (8). Visually confusable characters `0`, `O`, `I`, `l`, `1` are excluded.
- **Length:** 12 characters, output as `XXXX-XXXX-XXXX` (14 characters including dashes).
- **Entropy:** log₂(55¹²) ≈ 69.4 bits — above the 64-bit minimum.
- **Bias elimination:** rejection sampling — bytes ≥ floor(256/55)×55 are discarded, avoiding modulo bias.

### `is_temporary_password` — lifecycle

| Event | Value |
|---|---|
| New user created (new-row path) | `true` |
| Existing user re-linked | unchanged (stays as previously set) |
| `resendActivation()` called by admin | `true` |
| Patient successfully changes password via `ChangePassword` page | `false` |

### `PatientPortalService::enablePortalAccess()` — current (reduced) scope

Path: `app/Domains/PatientPortal/Services/PatientPortalService.php` (method `enablePortalAccess`)

Post–Correction A, this method does exactly two things:

1. **Stamps `users.portal_enabled_at = now()`** — a UI-only timestamp recording when admin acknowledged portal readiness.
2. **Writes an audit log entry** (`patient.portal_access_enabled`).

It does **not** generate a password, send an SMS, or modify `is_active`. It is idempotent: if `account_activated` is already `true` it returns immediately without stamping.

> Note: The admin `PatientDetail` page shows a toast labelled "Activation SMS sent" when `enablePortalAccess()` is called. This label is inaccurate — no SMS is sent by this method. The SMS was already sent automatically at patient-creation time. The toast should read "Portal access recorded" or similar. This is a UI copy inconsistency, not a functional bug.

### `PatientPortalService::resendActivation()` — admin re-trigger

This is the correct method for re-sending an SMS. It:

1. Verifies caller is admin.
2. Refuses if `account_activated` is already `true` (account is live — no re-send needed).
3. Rate-limits to **3 sends per hour** per patient user (Redis/cache key `portal-activation:{user.id}`).
4. Generates a new `PortalPasswordGenerator` password, hashes and persists it, sets `is_temporary_password = true`, stamps `portal_enabled_at`.
5. Sends the activation SMS directly (not via event).

---

## 4. Reports-Access State Machine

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
    → non-first, user.account_activated = true     → pending    (auto, pending_since = now())
    → non-first, user.account_activated = false    → not_applicable

[patient's first successful login]
    → all non-first relationships still at not_applicable
      → pending  (pending_since = now())
      ("non-first" = patients.id != min(patients.id) for that user_id)

[patient approves on Reports page]    pending → approved
[patient declines on Reports page]    pending → declined
[AutoDeclineStalePendingReportsAccessJob runs]
    pending, pending_since < now() - 24h  → declined
```

No transition exists from `declined` back to any other state (see §7).

### What `declined` blocks — and what it does not

> **Design decision (confirmed, deliberate):** `declined` blocks **only** the reports visibility for that one therapist relationship. It does not affect:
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

## 5. Patient Portal Pages

### Panel registration

| Layer | Path | Role |
|---|---|---|
| Panel provider | `app/Providers/Filament/PatientPanelProvider.php` | Registers `/patient-dashboard`, discovers pages, auth middleware, render hooks |
| Service provider | `app/Providers/PatientPortalServiceProvider.php` | Binds `IPatientPortalService` / `IPatientPortalRepository` |
| Auth middleware | `app/Core/Auth/Middleware/EnsureUserIsPatient.php` | Blocks non-patient roles from the panel |
| Shared styles | `resources/views/filament/patient/styles.blade.php` | Injected via `PanelsRenderHook::STYLES_AFTER` |
| Temp-password banner | `resources/views/filament/patient/temp-password-banner.blade.php` | Shown when `users.is_temporary_password = true`; links to Change Password |
| Sidebar footer | `resources/views/filament/patient/sidebar-footer.blade.php` | Panel chrome |
| Panel CSS | `public/css/filament/Patient/patient-panel.css` | Global patient-panel tokens |

### Multi-therapist relationship model

Both pages are built around the concept of **visible patients** — all `patients` rows accessible to the authenticated user:

```
own rows:      patients WHERE user_id = auth()->id()
guardian rows: patients WHERE id IN (
                   guardian_patients.patient_id
                   WHERE guardian_user_id = auth()->id()
               )
```

If only one row is visible, no relationship selector is shown. If more than one row is visible, a card-based selector renders each therapist relationship so the user can scope the page to a single one.

### Dashboard page

| Layer | Path |
|---|---|
| Page class | `app/Filament/Patient/Pages/Dashboard.php` |
| Blade view | `resources/views/filament/patient/pages/dashboard.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/dashboard.css` |
| Route | `/patient-dashboard` (panel home) |

| Computed property | Source | Notes |
|---|---|---|
| `visiblePatients` | `patients` + `guardian_patients` join | Eager-loads `therapist.user` and `user`. |
| `selectedPatient` | `visiblePatients->firstWhere('id', selectedPatientId)` | Defaults to first in collection on mount. |
| `nextAppointment` | `appointment_schedules` for selected patient | Status `scheduled`, date ≥ today, ordered by date+time. |
| `reportsCount` | **Hard-coded `return 0`** | Placeholder. Report generation is not yet built — see §7. |
| `accountStatusLabel` | derived from `reports_access_status` | `pending` → "Pending approval"; `declined` → "Limited access"; all others → "Active". |
| `isViewingAsGuardian` | `selectedPatient->user_id !== auth()->id()` | True when logged-in user is a guardian viewing a ward. |
| `guardedFirstName` | `selectedPatient->user->first_name` | First name of the child being viewed; only meaningful when `isViewingAsGuardian = true`. |

`visiblePatients` applies **no filter on `reports_access_status`**. All relationships appear in the dashboard regardless of reports approval state.

### Reports page

| Layer | Path |
|---|---|
| Page class | `app/Filament/Patient/Pages/Reports.php` |
| Blade view | `resources/views/filament/patient/pages/reports.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/reports.css` |
| Route | `/patient-dashboard/reports` |

The page renders three sections, each backed by its own computed collection:

| Section | Filter | Purpose |
|---|---|---|
| `pendingPatients` | `reports_access_status = pending` | Shows countdown and approve/decline actions. |
| `approvedPatients` | `reports_access_status = approved` | Shows therapist card; actual report content will render here once report generation is built. Currently shows an empty-state card. |
| `declinedPatients` | `reports_access_status = declined` | Shows a dismissed-state row so the patient has a record of the decision. No re-approve action is available. |

Each collection uses the same dual-ownership filter as `visiblePatients`.

**Approve/decline actions:**

`approveAccess(int $patientId)` and `declineAccess(int $patientId)` delegate to `IPatientPortalService` methods, which call `PatientPortalRepository::userOwnsPatient()` before mutating. Guardians can approve or decline on behalf of a ward — ownership includes guardian links.

**`reportsCount` on the Dashboard:** This is always `0` — confirmed in source as an intentional placeholder (`return 0` with a doc comment "Always 0 until report generation is built in a future task"). This is not a bug; the report-generation feature has not been built.

### Change Password page

| Layer | Path |
|---|---|
| Page class | `app/Filament/Patient/Pages/ChangePassword.php` |
| Blade view | `resources/views/filament/patient/pages/change-password.blade.php` |
| Scoped CSS | `public/css/filament/Patient/Pages/change-password.css` |
| Route | `/patient-dashboard/change-password` |
| Navigation group | `Account` |

**Livewire wiring:** the form submits via `wire:submit.prevent="savePassword"`. The page method is `savePassword()` — there is no `changePassword()` method on the component.

**Behaviour:**

1. `mount()` aborts unless `auth()->user()->isPatient()`.
2. `savePassword()` validates `currentPassword`, `newPassword` (min 8 via `Password` rule), and `newPasswordConfirmation` (`same:newPassword`).
3. Verifies current password with `Hash::check()` against `auth()->user()->password`.
4. Updates `users.password` (hashed via model cast) and sets `is_temporary_password = false`.
5. Resets form fields and sends a Filament success notification.

Ownership scope: operates on `auth()->user()` only — no `patients.id` parameter. See `TheraLink-Phase1-Patient-Portal-Security-Pass.md` §2.

> **Known drift:** password-change logic lives directly in the Filament page rather than a dedicated `ChangePasswordAction` or service. Not urgent — see §7.

---

## 6. Ownership & Security Model

### Dual ownership check

Throughout the patient portal, a user may access a `patients` row's data if either condition is true:

1. `patients.user_id = auth()->id()` — direct ownership
2. A row exists in `guardian_patients` where `guardian_user_id = auth()->id()` AND `patient_id = patients.id` — guardian ownership

The canonical implementation of this check lives in `PatientPortalRepository::userOwnsPatient()` (path: `app/Domains/PatientPortal/Repositories/PatientPortalRepository.php`). It is used by `PatientPortalService::approveReportsAccess()` and `declineReportsAccess()`.

The same pattern is applied inline in the `visiblePatients`, `pendingPatients`, `approvedPatients`, and `declinedPatients` computed properties (Eloquent `where` + `orWhereIn`).

### Security pass status (Jun 19, 2026)

All patient-portal entry points were audited in `TheraLink-Phase1-Patient-Portal-Security-Pass.md`. Summary:

| Location | Check applied? | Status |
|---|---|---|
| `Dashboard::visiblePatients()` | ✅ Dual check inline | Safe |
| `Dashboard::nextAppointment()` | ✅ Implicit (uses `selectedPatient` from `visiblePatients`) | Safe |
| `Dashboard::selectPatient()` | ✅ `visiblePatients->contains('id', patientId)` | Safe |
| `Dashboard::nextAppointmentForPatient(int $patientId)` | ✅ `visiblePatients->contains()` | Fixed in A7 |
| `Reports::pendingPatients()` | ✅ Dual check inline | Safe |
| `Reports::approvedPatients()` | ✅ Dual check inline | Safe |
| `Reports::declinedPatients()` | ✅ Dual check inline | Safe |
| `Reports::approveAccess()` / `declineAccess()` | ✅ via `userOwnsPatient` in service | Safe |
| `Reports::pendingCountdown(Patient $patient)` | ✅ `userOwnsPatient()` | Fixed in A7 |
| `ChangePassword::savePassword()` | ✅ `auth()->user()` only | Safe |
| `PatientPortalService::enablePortalAccess()` | ✅ Admin role check | Not patient-facing |
| `PatientPortalService::resendActivation()` | ✅ Admin role check + rate limit | Not patient-facing |

**Summary:** Dual ownership is consistently applied on all read and mutate paths. No URL route parameters carry `patients.id` — all scoping is via Livewire state + server-side checks.

---

## 7. Known Gaps / Explicitly Deferred

| # | Item | Status |
|---|---|---|
| 1 | **Report generation** — schema, generation trigger, storage, and display on the Reports page. `reportsCount` is hard-coded `0` as a placeholder. | ⏳ Not started |
| 2 | **WhatsApp channel** — `WhatsAppChannel.php` exists but `send()` throws `RuntimeException('WhatsApp channel not yet implemented')`. `AutomationServiceProvider` binds `ISmsChannel` to `SmsChannel` only. SMS is the only live notification channel. | ⏳ Not started |
| 3 | **"Change mind after decline"** — no transition from `declined` to any other state exists in the state machine, the service, or the UI. A declined relationship is permanently declined until a future task adds a re-consent flow. | ⏳ Not started |
| 4 | **Guardian-only password recovery** — guardian login works when credentials are synced at child-patient creation (`NotificationDispatcher::syncSmsRecipientCredentials()`). Users with zero `patients` rows still cannot use admin `resendActivation` if they lose the SMS. | 🔶 Partial — login fixed, recovery deferred |
| 5 | **Admin fallback for activation re-trigger** — the admin can call `resendActivation()` (rate-limited, 3/hour) from the `PatientDetail` page for any patient who has a `patients` row and has not yet activated. There is no separate "admin override" concept beyond this. The `resendActivation` method is the intended tool for cases where the patient did not receive the initial SMS. | ✅ Implemented (limited to 3/hour) |
| 6 | **`portal_enabled_at` is not a security gate** — the column records when an admin pressed the "Enable Portal Access" button. It is not read by `canAccessPanel()`, `LoginResponse`, or any middleware. A patient can log in regardless of whether `portal_enabled_at` is set, as long as `is_active = true`. The column name is intentionally not renamed — it is a UI audit timestamp only. | Documented — not a gap, a design decision |
| 7 | **`ChangePassword` business logic in Filament Page** — `ChangePassword::savePassword()` (path: `app/Filament/Patient/Pages/ChangePassword.php`) contains the password-change logic directly in the Livewire page method rather than delegating to a dedicated `ChangePasswordAction` or service. Minor convention drift; noted for future cleanup, not urgent. | 🔶 Known drift |
| 8 | **`AdminCreatePatientAction` still writes `patient_therapist_visits`** — the therapist-side `PatientService::createForTherapist()` no longer writes to the legacy `patient_therapist_visits` pivot, but `AdminCreatePatientAction::execute()` still inserts a row into that table (lines 135–144). This inconsistency between the two creation paths should be reconciled in a future cleanup task. | 🔶 Known drift |
| 9 | **`enablePortalAccess` UI toast is misleading** — the admin `PatientDetail` page displays "Activation SMS sent" after calling `enablePortalAccess()`, but that service method does not send an SMS. The SMS was already sent at patient-creation time. The toast copy should read something like "Portal access recorded". | 🔶 Known drift |

---

## 8. File Flow Reference

End-to-end map of every file involved in Phase 1 patient-portal flows. Use this section before adding or changing portal features.

### 8.1 Patient creation → SMS activation

```
[Therapist UI] PatientsList / PatientProfile modal
    └─► PatientService::createForTherapist()
            ├─► GuardianService::resolveOrCreateGuardian()   (if guardian fields present)
            ├─► GuardianService::linkGuardianToPatient()
            ├─► PortalPasswordGenerator::generate()
            ├─► users row: password hash + is_temporary_password = true
            └─► event(PatientPortalAccountCreated { user, plainTextPassword })
                    └─► SendActivationSmsListener
                            └─► SendPatientActivationSmsAction
                                    └─► NotificationDispatcher::sendActivationSms()
                                            ├─► resolvePhone()          (patient phone → guardian fallback)
                                            ├─► syncSmsRecipientCredentials()  (guardian-only credential sync)
                                            └─► SmsChannel (ISmsChannel)

[Admin UI] PatientDetail / Admin patients create
    └─► AdminCreatePatientAction::execute()
            └─► (same event/listener/SMS path as above)
```

| Layer | Files |
|---|---|
| Creation actions | `app/Domains/Patients/Services/PatientService.php`, `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` |
| Guardian | `app/Domains/Patients/Services/GuardianService.php`, `app/Domains/Patients/Models/GuardianPatient.php`, `app/Domains/Patients/DTO/GuardianResolutionData.php` |
| Password generation | `app/Domains/Automation/Support/PortalPasswordGenerator.php` |
| Event / listener | `app/Domains/PatientPortal/Events/PatientPortalAccountCreated.php`, `app/Domains/PatientPortal/Listeners/SendActivationSmsListener.php` |
| SMS dispatch | `app/Domains/Automation/Actions/SendPatientActivationSmsAction.php`, `app/Domains/Automation/Services/NotificationDispatcher.php`, `app/Domains/Automation/Channels/SmsChannel.php` |
| Provider bindings | `app/Domains/Automation/AutomationServiceProvider.php`, `app/Providers/PatientPortalServiceProvider.php` |

### 8.2 Login → first-activation flip

```
POST /login
    └─► FortifyServiceProvider::authenticateUsing()   (email or phone lookup)
            └─► LoginResponse::toResponse()
                    ├─► is_active gate (logout + error if false)
                    ├─► activatePatientOnFirstLogin()   (account_activated flip)
                    │       ├─► not_applicable → pending for non-first patients rows
                    │       └─► session flash if is_temporary_password
                    └─► redirect → /patient-dashboard
```

| Layer | Files |
|---|---|
| Auth | `app/Providers/FortifyServiceProvider.php`, `app/Core/Auth/Responses/LoginResponse.php` |
| Panel access | `app/Domains/Users/Models/User.php` (`canAccessPanel()`, `isPatient()`) |
| Middleware | `app/Core/Auth/Middleware/EnsureUserIsPatient.php`, `app/Core/Auth/Middleware/FilamentRedirectToLogin.php` |

### 8.3 Patient portal UI (read paths)

```
GET /patient-dashboard[/*]
    └─► PatientPanelProvider (page discovery)
            ├─► Dashboard.php  → dashboard.blade.php  → dashboard.css
            ├─► Reports.php    → reports.blade.php    → reports.css
            └─► ChangePassword.php → change-password.blade.php → change-password.css
                    wire:submit.prevent="savePassword"   ← must match page method name
```

| Page | Livewire public methods | Delegates to |
|---|---|---|
| `Dashboard` | `selectPatient()`, `nextAppointmentForPatient()` | Inline ownership via `visiblePatients` |
| `Reports` | `approveAccess()`, `declineAccess()`, `pendingCountdown()` | `IPatientPortalService` → `PatientPortalRepository::userOwnsPatient()` |
| `ChangePassword` | `savePassword()` | `auth()->user()` only (no service) |

### 8.4 Reports-access state machine (background)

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

### 8.5 Admin portal actions (not patient-facing)

```
Admin PatientDetail page
    ├─► PatientPortalService::enablePortalAccess()   (stamp portal_enabled_at + audit)
    └─► PatientPortalService::resendActivation()     (new password + SMS, 3/hour rate limit)
```

| Layer | Files |
|---|---|
| Admin UI | `app/Filament/Admin/Pages/PatientDetail.php` |
| Service | `app/Domains/PatientPortal/Services/PatientPortalService.php` |
| Rate limit | `app/Domains/Automation/Exceptions/ActivationRateLimitException.php` |

### 8.6 Tests

| Suite | Path | Covers |
|---|---|---|
| Security pass | `tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php` | Guardian login, cross-guardian isolation, ownership, rate limits |
| Activation scaffolding | `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` | SMS dispatch, credential sync, `is_temporary_password` reset |
| Dashboard feature | `tests/Feature/Filament/Patient/PatientDashboardTest.php` | Page access, relationship selector, appointments |
| Phone login | `tests/Feature/Auth/PhoneLoginTest.php` | Patient redirect to `/patient-dashboard` |
| Auto-decline | `tests/Feature/Domains/Patients/AutoDeclineReportsAccessTest.php` | 24h stale-pending job |

---

## Appendix A — Corrections to Task Brief

The following items in the task brief differed from the live code. The document above reflects reality, not the brief.

### A1 — `EnablePortalAccessAction` does not exist as a standalone class

The brief refers to "`EnablePortalAccessAction`'s current (reduced) scope post-Correction A". No class with this name exists. The functionality lives in `PatientPortalService::enablePortalAccess()` (a service method, not a dedicated Action class). This document uses the correct name throughout.

### A2 — `enablePortalAccess` does not send an SMS

The brief implies `enablePortalAccess` previously sent an SMS and was later reduced in scope. In the live code, `enablePortalAccess()` only stamps `portal_enabled_at` and writes an audit log. The SMS fires via the `PatientPortalAccountCreated` event at patient-creation time — a completely separate code path. The admin `PatientDetail` UI toast saying "Activation SMS sent" after calling `enablePortalAccess` is inaccurate; no SMS is sent by that method call.

### A3 — SMS fires via event/listener, not inline

The brief describes the SMS flow as firing from `PatientService`/`AdminCreatePatientAction` directly. In reality both creation paths dispatch `PatientPortalAccountCreated` after the transaction commits, and `SendActivationSmsListener` handles the actual SMS. The event also carries the plain-text password so the listener can include it in the message body without re-generating.

### A4 — Phone fallback to guardian for SMS

The brief does not mention it, but `NotificationDispatcher::resolvePhone()` falls back to the first linked guardian's phone when the patient user has no phone. This is how child-patient (phone = null) activations work: the guardian receives the SMS.

### A5 — `AutoDeclineStalePendingReportsAccessJob` runs every 30 minutes, not hourly

The brief implies an hourly or "24h" schedule. The job is scheduled `->everyThirtyMinutes()` in `routes/console.php`. The **threshold** for stale pending records is 24 hours (set on `pending_since`); the **scheduler frequency** is every 30 minutes. Maximum auto-decline latency is 30 minutes after the 24-hour window expires.

### A6 — Admin creation: user row created even without therapist assignment

The brief states "admin creation additionally requires a therapist to be assigned before guardian data can be submitted". More precisely: the `users` row **is** created even if no therapist is assigned. What requires a therapist is the `patients` row, the guardian link, and the activation SMS. The action returns early after creating the `users` row if `therapistProfileId <= 0`.

### A7 — Documentation-only vs live fixes

This document was originally written as documentation only (no code changes). Subsequent work added:

- `NotificationDispatcher::syncSmsRecipientCredentials()` — guardian-only login fix (Security Pass §1)
- `Dashboard::nextAppointmentForPatient()` and `Reports::pendingCountdown()` ownership guards (A7)
- `change-password.blade.php` — `wire:submit.prevent="savePassword"` aligned to `ChangePassword::savePassword()` (was incorrectly calling `changePassword`)

See `TheraLink-Phase1-Patient-Portal-Security-Pass.md` for the full security-pass changelog.
