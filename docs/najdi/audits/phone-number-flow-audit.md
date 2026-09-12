# Phone Number Flow Audit (Phase 1 — Read-Only)

**Date:** 2026-09-11  
**Scope:** Every phone-related storage field, read/write path, normalization, validation, notification, display, and known gaps.  
**Method:** Claims verified against current PHP migrations/models/services unless marked **unconfirmed**.

---

## Executive summary

Identity phones live on `users.phone` (plain text, DB-unique) with a derived index column `users.phone_normalized` maintained by `UserObserver` via `PhoneE164Normalizer::comparable()`. Clinical/auxiliary phones live on `patients` (`family_tel`, `work_phone`, `insurance_phone`) with mixed encryption. Outbound messaging is **WhatsApp-only** through `IMessageChannel` → `WhatsAppChannel` (Twilio); no dedicated SMS channel implementation was found in `app/`.

Architecture docs (`TheraLink-DB-Reference.md`, `TheraLink-Patient-Account-and-Portal-Architecture.md`, `TheraLink-Project-Flows.md`) are **partially stale** relative to code (notably `phone_normalized`, encrypted patient contact fields, and `UpdateSharedPatientIdentityAction` build status).

---

## 1. Storage inventory

| Table | Column | Encrypted | Nullable | Unique (DB) | Model cast / notes |
|------|--------|-----------|----------|-------------|-------------------|
| `users` | `phone` | No | Yes | **Yes** (`0001_01_01_000000_create_users_table.php`) | Plain `string`; `User` fillable; not in `$casts` (`app/Domains/Users/Models/User.php`) |
| `users` | `phone_normalized` | No | Yes | No (indexed only) | Not fillable; set in `UserObserver::saving()` (`app/Domains/Users/Observers/UserObserver.php`); migration `2026_09_10_000001_add_phone_normalized_to_users_table.php` |
| `patients` | `family_tel` | **Yes** (`encrypted` cast) | Yes | No | `Patient` model (`app/Domains/Patients/Models/Patient.php`); column `text` in base migration |
| `patients` | `work_phone` | **No** | Yes | No | Plain string; in `$fillable`, **no** cast |
| `patients` | `insurance_phone` | **Yes** | Yes | No | `encrypted` cast; widened to `text` in `2026_07_25_120001_widen_encrypted_patient_contact_columns_to_text.php` |
| `therapist_locations` | `phone` | No | Yes | No | `TherapistLocation` (not on profile table); migration `2026_08_30_000003_create_therapist_locations_table.php` |
| `contact_submissions` | `phone` | No | Yes | No | Plain; migration `2026_07_19_000001_create_contact_submissions_table.php` |
| `contact_submissions` | `phone_digits` | No | Yes | **Partial unique** (waiting-list rows) | Migration `2026_08_22_190000_consolidate_waiting_list_into_contact_submissions.php` |
| `waiting_list_entries` | `phone` | No | No (required) | No (index only) | Legacy table; migration `2026_08_21_160000_create_waiting_list_entries_table.php` — **superseded by contact_submissions** for new flow |
| `waiting_list_entries` | `phone_digits` | No | Yes | **Unique** (when table existed) | Migration `2026_08_21_170000_add_waiting_list_uniqueness.php` |
| `whish_payment_intents` | `payer_phone` | No | Yes | No | Provider payload stored as-is (`WhishCheckoutService` ~L223–225) |

**Therapist “profile phone”:** No column on `therapist_profiles`. Accessor `TherapistProfile::getPhoneAttribute()` → `users.phone` (`app/Domains/Therapists/Models/TherapistProfile.php`).

**Patient portal identity phone:** Always `users.phone` via `Patient::getPhoneAttribute()` → `$this->user?->phone` (`app/Domains/Patients/Models/Patient.php`).

### Cross-check: `TheraLink-DB-Reference.md` §4 Encrypted Fields

| Doc claim | Code reality | Drift |
|-----------|--------------|-------|
| `Patient`: `family_tel`, `address` only | `Patient` encrypts many fields including `insurance_phone`, `emergency_contact_*`, clinical text fields; **no `address` on `patients`** | **Drift** — doc incomplete; `address` is on `users` (`User` `encrypted` cast) |
| `users.phone` plain, unique | Matches | OK |
| Lists `patients.file_no`, `blood_type` as not encrypted | `blood_type` is on **users** in current `User` fillable, not `patients` | **Drift** (doc table semantics) |

`theralink:encrypt-existing-data` encrypts `family_tel`, `insurance_phone`, etc., but **not** `work_phone` (`app/Console/Commands/EncryptExistingPatientData.php`).

---

## 2. Write paths

### 2.1 Therapist patient creation — `PatientService::createForTherapist()`

- **File:** `app/Domains/Patients/Services/PatientService.php`
- **Contact gate:** `assertPatientContactPresent()` — requires non-empty `$data->phone` **or** complete guardian set (`hasCompleteGuardianSet()`); throws `PatientContactRequiredException` (lines ~600–606). **Skipped** when `$existingUserId !== null` (lines 55–59).
- **New user phone:** `createPatientUser([..., 'phone' => nullableNonEmptyString($data->phone)])` — **no normalizer in service**; value stored as provided (lines 100–111).
- **Guardian:** `linkGuardianForPatient()` → `GuardianService::resolveOrCreateGuardian()` (lines ~647–659).
- **Wrapper:** `CreatePatientAction::execute()` validates phones via `PhoneNumberRules::optional()` then delegates (`app/Domains/Patients/Actions/Patient/CreatePatientAction.php`).

### 2.2 Physio UI normalization before create

- **File:** `app/Filament/Physio/Pages/PatientsList.php`
- `normalizeAddFormPhonesForValidation()` — `PhoneE164Normalizer::formatOrBlank()` (patient), `format()` (guardian) (lines ~1450–1458).
- `buildCreatePatientData()` passes trimmed phone strings into DTO (lines ~1319+).
- Duplicate blocking: `checkPhoneDuplicate()` uses `UserCredentialGuard::phoneIsReserved()` then `IPatientSearchService::userByNormalizedPhone()` (lines ~1167–1226).

### 2.3 Admin patient creation — `AdminCreatePatientAction::execute()`

- **File:** `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php`
- `validatePhones()` — `PhoneNumberRules::optional()` on patient + guardian phones (lines ~315–327).
- Same contact gate + `existingUserId` skip as physio (lines 55–61, 373–379).
- User row via `PatientRepository::createPatientUser()` with `nullableNonEmptyString($data->phone)` (lines ~103–114).
- **UI:** `app/Filament/Admin/Pages/Patients.php` — `normalizeAddFormPhonesForValidation()` equivalent at ~L1146; `checkPhoneDuplicate()` uses **`userByNormalizedPhone()` only** (no `phoneIsReserved` first) (~L927–979).

### 2.4 Guardian creation — `GuardianService::resolveOrCreateGuardian()`

- **File:** `app/Domains/Patients/Services/GuardianService.php`
- Lookup: `PatientSearchService::userByNormalizedPhone($phone)` — on hit, returns existing `userId` with `wasExisting: true` (**phone-only dedup, no name check**) (lines 30–37).
- On miss: `PhoneE164Normalizer::format()` then `PatientRepository::createPatientUser(['phone' => $normalizedPhone, ...])` (lines 40–54).

### 2.5 `PatientRepository::createPatientUser()` (shared insert)

- **File:** `app/Domains/Patients/Repositories/PatientRepository.php` (~L646–716)
- Pre-insert dedup: `phone_normalized` match, backfill scan (`UserPhoneComparableQuery::firstNullComparableMatch`), exact `users.phone` match — **returns existing user without error** if found (~L658–679).
- Then `UserCredentialGuard::phoneIsReserved()` before insert (~L682–684).
- On unique violation, may return winner by exact `phone` (~L701–705).

### 2.6 Existing-user link (`existingUserId`)

- **Physio/Admin:** Reuses `User` row; does **not** run contact validation; does **not** update identity phone from DTO (`PatientService` lines 74–77, 95–96; `AdminCreatePatientAction` lines 98–99).

### 2.7 Patient profile / clinical phones (non-login)

- **File:** `PatientService::updateProfileDetails()` — writes `family_tel`, `work_phone`, `insurance_phone` to `patients`; may update `users.phone` if non-empty in DTO and not `skipUserIdentity` (~L279–351).
- **UI:** `ManagesPatientSubjectiveSections` — `normalizeProfilePhoneFields()` / `updated()` hooks use `PhoneE164Normalizer` + `PhoneNumberRules::isValid()` (`app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` ~L1284–1348).
- **Validation:** `UpdatePhysioPatientProfileRequest` — `PhoneNumberRules::optional()` on `family_tel`, `work_phone`, `insurance_phone`, identity `phone`.

### 2.8 Shared identity edits — `UpdateSharedPatientIdentityAction` (**built**)

- **File:** `app/Domains/Patients/Actions/UpdateSharedPatientIdentityAction.php` → `PatientIdentityService::updateSharedIdentity()`.
- Phone updates: trim only in `buildCandidateUpdates()` (~L372–375); uniqueness via `assertPhoneUnique()` → `userByNormalizedPhone()` (~L466–484).
- Eloquent `forceFill()->save()` — triggers `UserObserver` for `phone_normalized`.
- Callers: patient portal `Profile.php`, physio `ManagesPatientSubjectiveSections`, guardian handoff `TransferGuardianPortalAccessAction`.
- **Note:** `user_identity_log` table / model — **not found** in codebase (grep `user_identity_log` → no matches). Per-field audit uses `patient.identity_field_updated` in `PatientIdentityService`.

### 2.9 Admin patient identity edit (parallel path)

- **File:** `AdminPatientService::updateIdentity()` → `AdminPatientRepository::updateUserIdentity()` (Eloquent save, ~L154–185, ~L83–104).
- **UI:** `PatientDetail::saveIdentity()` — normalizes with `PhoneE164Normalizer::format()` then `PhoneNumberRules::optional()` (~L210–219).
- Duplicate check: `UserCredentialGuard::phoneIsReserved()` only (not `userByNormalizedPhone`).

### 2.10 Therapist / admin staff phones

- **Create/update therapist:** `TherapistService::normalizePhoneOrFail()` → `PhoneE164Normalizer::format()` (`app/Domains/Therapists/Services/TherapistService.php` ~L681+).
- **Validation:** `TherapistValidationRules` — `PhoneNumberRules::validationRule()` + `UserCredentialGuard::uniquePhoneRule()` (~L83–88).
- **Admin users:** `AdminUserFieldGuard::assertPhone()` — regex `^\+[1-9]\d{6,14}$` (stricter than `PhoneNumberRules` for some locals) (`app/Domains/Users/Support/AdminUserFieldGuard.php`).
- **Physio settings profile:** `Settings.php` — `PhoneNumberRules` + unique on `users.phone` (~L900+).
- **Admin system settings profile:** `SystemSettings.php` — `max:20` + `UserCredentialGuard::uniquePhoneRule()` (**no** `PhoneNumberRules`) (~L374).

### 2.11 Therapist location phones

- **Files:** `Settings.php` (physio), `CreateTherapistLocationAction` / `TherapistLocationService`
- Validation: `nullable`, `string`, `max:40` — **no** `PhoneNumberRules` (`Settings.php` ~L931).

### 2.12 Portal activation phone capture

- **File:** `AccountActivationService::recordActivationPhone()` — writes trimmed phone to patient or guardian user row (~L170–186).
- **Validation:** `validateActivationPhone()` uses `PhoneNumberRules::required()` (~L161–166).

### 2.13 Public / marketing flows

- **Waiting list:** `JoinWaitingListRequest` — loose regex; `WaitingListPhoneNormalizer::digits()` persisted to `phone_digits` via `ContactSubmissionRepository` (`app/Http/Requests/PublicSite/JoinWaitingListRequest.php`, `app/Domains/Contact/Repositories/ContactSubmissionRepository.php`).
- **Contact form:** plain `phone` string on `ContactSubmission` — **unconfirmed** whether public contact uses same normalizer as waiting list (not traced in this audit beyond repository).

### 2.14 Whish payments

- **File:** `WhishCheckoutService` — stores provider `payerPhoneNumber` on `whish_payment_intents.payer_phone` without TheraLink normalizer (~L213–225).

---

## 3. Read / lookup / matching paths

### 3.1 Login — phone vs email detection

- **File:** `app/Providers/FortifyServiceProvider.php` (~L61–70)
- Regex: `/^\+?[\d\s\-]{7,20}$/` on trimmed `email` field input.
- Lookup: `UserCredentialGuard::findAuthenticatableByPhone($input)`.
- **Mirror:** `LoginAttemptService::resolveUser()` uses same regex + guard (`app/Core/Auth/Services/LoginAttemptService.php` ~L392–407).

### 3.2 Login phone lookup — `UserCredentialGuard::findAuthenticatableByPhone()`

- **File:** `app/Domains/Users/Support/UserCredentialGuard.php` (~L80–109)
- Steps:
  1. `normalizePhone()` → `PhoneE164Normalizer::comparable()`.
  2. Exact SQL match on `users.phone` ∈ `{raw input, format(input), ltrim(comparable, '+')}`.
  3. Exact match on `users.phone_normalized`.
  4. Backfill: `UserPhoneComparableQuery::firstNullComparableMatch()` for rows with `phone_normalized` null.

### 3.3 Dedup / exact identity match — `PatientSearchService::userByNormalizedPhone()`

- **File:** `app/Domains/Patients/Services/PatientSearchService.php` (~L208–226)
- Normalizes input via `PhoneE164Normalizer::comparable()`; requires `strlen >= MIN_PHONE_DIGITS` (4).
- Query: `User::where('phone_normalized', $normalised)->first()`.
- Fallback: `UserPhoneComparableQuery::firstNullComparableMatch()`.

**Doc correction:** `TheraLink-Project-Flows.md` description of `User::all()` scan for this method is **obsolete**; indexed `phone_normalized` is primary.

### 3.4 Add-patient search — partial match

- **Service:** `PatientSearchService::search()` / `searchPhoneOnly()` (~L56–226, ~L379–422)
- Search term normalized: `normalizePhone()` → `comparable()`.
- **Phone-only search:** SQL partial match on `phone_normalized` via `UserPhoneComparableQuery::applyPartialComparableMatch()` (bidirectional `LIKE`).
- **Multi-field cached search:** `matches()` compares stored comparable (from `phone_normalized` or recomputed) with **substring** containment if `hasPhone` (≥4 digit comparable length) (~L231–250).
- **Fallback:** if zero cached matches but exact `userByNormalizedPhone` hit → single-card result (~L161–179, ~L421+).

### 3.5 Physio duplicate UI — `PatientsList::checkPhoneDuplicate()`

- **File:** `app/Filament/Physio/Pages/PatientsList.php` (~L1167–1226)
- Requires `UserCredentialGuard::phoneIsReserved()` **then** `userByNormalizedPhone()`.
- Special case: reserved but normalized lookup null → generic “already registered” (~L1180–1187).

### 3.6 Admin duplicate UI — `Patients::checkPhoneDuplicate()`

- **File:** `app/Filament/Admin/Pages/Patients.php` (~L927–979)
- Uses **`userByNormalizedPhone()` only** (no `phoneIsReserved` gate).

### 3.7 Appointment booking toolbar — `PatientRepository::searchForTherapist()`

- **File:** `app/Domains/Patients/Repositories/PatientRepository.php` (~L795–834)
- Phone-like term: `strlen(digitTerm) >= 2` and no letters.
- Match: `preg_replace('/\D/', '', stored user phone)` **contains** digit term — **not** `PhoneE164Normalizer::comparable()`.
- **Stale comment** at ~L804–805 claims `users.phone` is encrypted — **incorrect** in current `User` model.

### 3.8 Admin patient list search

- **File:** `AdminPatientRepository` — SQL `LIKE` on plaintext `users.phone` (~L119, ~L192).
- **File:** `AdminPatientService::searchPatients()` — same comparable normalization as physio add-patient search (`normalizePhone()` ~L548–550).

### 3.9 Password recovery lookup

- **File:** `PasswordRecoveryService::initiatePhoneRecovery()` (~L126–128)
- Same phone regex as login; `UserCredentialGuard::findAuthenticatableByPhone()`.
- Sends OTP to **`$user->phone` as stored** (not re-normalized) via WhatsApp job (~L134–175).

### 3.10 Reserved / uniqueness helpers

- **`UserCredentialGuard::phoneIsReserved()`** — comparable + `phone_normalized` exists + backfill scan (~L50–66).
- **DB unique:** `users.phone` unique constraint; Laravel `uniquePhoneRule()` checks **raw `phone` column**, not `phone_normalized` (~L25–33).

---

## 4. Normalization logic

### 4.1 Canonical implementation — `PhoneE164Normalizer`

- **File:** `app/Domains/Patients/Support/PhoneE164Normalizer.php`
- **`digits()`:** strip non-digits.
- **`format()`:** Lebanon-local rules (7-digit pad with `0`, 8-digit bare, international via `+` / 961 prefix handling).
- **`formatOrBlank()`:** returns null for incomplete `+961` dial-only input.
- **`comparable()`:** key for dedup/login index — Lebanon E.164 → local comparable (7-digit → leading `0`); other countries → `+` + digits.

### 4.2 Derived column — `users.phone_normalized`

- **Writer:** `UserObserver::saving()` when `phone` dirty → `UserPhoneNormalized::fromRawPhone()` (`app/Domains/Users/Observers/UserObserver.php`).
- **Backfill:** `theralink:backfill-phone-normalized` (`app/Console/Commands/BackfillPhoneNormalizedCommand.php`); also `BackfillLeadingZeroPhoneNumbers`, `MigratePhoneToUsers`.

### 4.3 Waiting list digits

- **File:** `WaitingListPhoneNormalizer::digits()` — optional default `+961` prefix, then `PhoneE164Normalizer::formatOrBlank()`, then digit strip.

### 4.4 Where normalization differs (summary)

| Path | Algorithm |
|------|-----------|
| Login lookup | `comparable()` + raw/`format()`/`ltrim` exact SQL + `phone_normalized` |
| Dedup / `userByNormalizedPhone` | `comparable()` exact on `phone_normalized` |
| Add-patient search (partial) | `comparable()` + substring on normalized column |
| Appointment toolbar search | Digit-strip only on stored `users.phone` |
| Admin list filter | SQL `LIKE` on raw `users.phone` |
| WhatsApp delivery (most paths) | **Stored string as-is** (trim only) |

### 4.5 False negative / positive risks (behavioral)

- **Leading-zero / format variants:** Largely mitigated for dedup/login **after** `phone_normalized` backfill + `comparable()` Lebanon rules; legacy rows with null `phone_normalized` rely on temporary PHP scans (`UserPhoneComparableQuery`).
- **Appointment search vs dedup:** Toolbar may match digit substrings that `comparable()` would treat differently (e.g. formatting / country code not stripped the same way) — **behavioral gap**.
- **`users.phone` varchar(20):** Long international numbers may truncate or fail insert — **risk** (migration `0001_01_01_000000_create_users_table.php`).
- **Seven-digit bare local:** `PhoneNumberRules::isValid()` rejects unless leading `+` or padded paths — but stored values may be local `0xxxxxxx` after `format()` — login must accept via `comparable()` alignment.

---

## 5. Notification / delivery paths

### 5.1 Channel binding

- **File:** `app/Domains/Automation/AutomationServiceProvider.php` — `IMessageChannel` → **`WhatsAppChannel` only**.
- **SMS:** No `SmsChannel` / Twilio SMS sender found under `app/`. Password reset supports `email` channel via `ResetPasswordNotification` in `DispatchPasswordResetOtpJob` (~L67–68).

### 5.2 Activation WhatsApp — `NotificationDispatcher::sendActivationMessage()`

- **File:** `app/Domains/Automation/Services/NotificationDispatcher.php`
- **Phone resolution (`resolvePhone()` private, ~L82–105):**
  1. Trim `users.phone` on **patient user** passed in.
  2. Else oldest active guardian (`guardian_patients` joined to `patients` on `patients.user_id = patient.id`, `orderBy created_at`) → guardian’s `users.phone`.
  3. Else null → LogBull `notification.skipped_no_phone`.
- **Template variables:** token only (`ActivationWhatsAppVariables::fromToken()`) — **no phone variable**.
- **Target user for token:** separate — `AccountActivationService::resolveActivationTargetUser()` (guardian-only user when child has no phone and guardian has no own patient row) (~L55–84).

### 5.3 Appointment reminders — `AppointmentReminderRecipientResolver::resolve()`

- **File:** `app/Domains/Appointments/Services/AppointmentReminderRecipientResolver.php`
- Scope: **this appointment’s** `patients.id` only (not global guardian search like activation’s join on all patient rows for user).
- Order: patient user phone → guardian links from repository (appointment-scoped).
- **Phone gate:** `PhoneE164Normalizer::formatOrBlank()` then must match E.164 regex `^\+[1-9]\d{6,14}$` (`validPhone()` ~L55–63) — **stricter than** activation `resolvePhone()` (raw trim only).

### 5.4 Other WhatsApp uses (user.phone)

| Flow | File | Phone source |
|------|------|--------------|
| Password reset OTP | `DispatchPasswordResetOtpJob` | Argument or `user.phone`; prefixed `whatsapp:` |
| Account lockout | `DispatchAccountLockoutNotificationJob` | `user.phone` if no email (`NotifyAccountLockoutAction`) |
| Login ready message | `SendLoginReadyMessageAction` | Trim `user.phone` |
| Therapist activation | `SendTherapistActivationMessageAction` | Therapist `user.phone` |
| Subscription expiry | `SubscriptionExpiryWhatsAppSenderService` | Therapist `user.phone` |

All use `WhatsAppChannel::send()` — prepends `whatsapp:` if missing (~L26).

### 5.5 Fallback chain diagram (plain text)

**Activation dispatch (`NotificationDispatcher::resolvePhone`):**

```
patient User.phone (trim)
  → if empty: oldest guardian_user_id for any Patient where patients.user_id = patient.id
      → guardian User.phone (trim)
  → if empty: skip + log notification.skipped_no_phone
```

**Appointment reminder (`AppointmentReminderRecipientResolver`):**

```
appointment.patient_id → Patient.user.phone → validPhone(E164)?
  → else: guardians for THIS patient_id (repo order)
      → guardian.user.phone → validPhone(E164)?
  → if none: null (no send)
```

**Password recovery:**

```
input → findAuthenticatableByPhone → user.phone (stored) → WhatsApp OTP template
```

---

## 6. Validation rules

| Entry point | Rules | Empty phone |
|-------------|-------|-------------|
| `PhoneNumberRules::required()` / `optional()` | Custom closure + Lebanon/international E.164 | optional skips; required fails |
| Add patient (physio) | Guardian mode: optional patient phone + required guardian phone (`PatientsList::addPatientCreationValidationRules`) | Allowed if guardian set complete |
| `PatientContactRequiredException` | Non-empty trim phone **OR** all four guardian fields non-empty | Service-level, not regex |
| Therapist create/edit | `PhoneNumberRules::validationRule()` + unique on `users.phone` | N/A (required on create) |
| Admin user create | `AdminUserFieldGuard` E.164 regex | Required |
| Admin `PatientDetail` | `PhoneNumberRules::optional()` after `format()` | Nullable |
| Patient portal profile | `Profile::profileValidationRules()` — phone required/optional varies by guardian handoff | See `PatientIdentityService` |
| Location phone | max 40 chars only | Nullable |
| Waiting list public | regex `[0-9+().\-\s]{3,30}` | Required |
| Activation record | `PhoneNumberRules::required()` | — |

**Malformed input:** Form layers typically reject via `PhoneNumberRules`; service-layer creates may throw `ValidationException` from actions; repository throws `RuntimeException` with `PatientUniqueConstraint` messages on duplicate.

---

## 7. Display / output inventory

| Surface | Mechanism | File(s) |
|---------|-----------|---------|
| Physio patient list / cards | `@phoneDisplay()` Blade directive → `PhoneDisplayFormatter` | `resources/views/filament/physio/pages/patients.blade.php` |
| Admin patient list | `@phoneDisplay($user->phone)` | `resources/views/filament/admin/pages/patients.blade.php` |
| Admin patient detail (read) | Raw `$patient['phone']` in KV | `resources/views/filament/admin/pages/patient-detail.blade.php` |
| Physio patient summary / tel links | `@phoneDisplay` + `tel:` URI | `resources/views/filament/physio/patients/partials/patient-info-summary.blade.php` |
| Portal identity (locked) | `@phoneDisplay` readonly | `resources/views/filament/physio/patients/_portal-identity-fields.blade.php` |
| Guardian section | `@phoneDisplay($guardianUser->phone)` | `resources/views/filament/shared/patient-guardian-details-section.blade.php` |
| Appointment detail modal | `AppointmentDetailPayload` → `phoneDisplay` key | `AppointmentDetailPayload.php`, `appointment-detail-modal.blade.php` |
| Therapist list | `@phoneDisplay($profile->phone)` | `resources/views/filament/admin/TherapistPage/therapists.blade.php` |
| PDF / exports | `@phoneDisplay` on user + patient contact phones | `resources/views/exports/patient-record.blade.php`, case reports |
| Contact email (admin) | `@phoneDisplay($submission->phone)` | `resources/views/mail/contact-form-received*.blade.php` |
| Whish admin UI | Raw `payer_phone` | `resources/views/filament/admin/pages/whish-pay.blade.php` |

**Display formatting:** `PhoneDisplayFormatter` adds spacing for `+961` + 6–8 digits only; other formats passthrough trim (`app/Domains/Patients/Support/PhoneDisplayFormatter.php`).

**Profile form load:** `ManagesPatientSubjectiveSections::normalizedPhoneForDisplay()` uses `format()` + validity check (~L1308–1318).

---

## 8. Gaps and inconsistencies

| ID | Finding | Severity | Evidence |
|----|---------|----------|----------|
| G1 | Guardian dedup is **phone-only**; silently reuses existing `User` | Behavioral (documented intentional) | `GuardianService::resolveOrCreateGuardian()` |
| G2 | `createPatientUser()` returns existing user on phone match without surfacing “reuse” to UI | Behavioral | `PatientRepository::createPatientUser()` ~L678–679 |
| G3 | Admin vs physio duplicate checks differ (`phoneIsReserved` gate) | Behavioral | `PatientsList` vs `Admin/Pages/Patients.php` |
| G4 | Appointment phone search uses digit-substring, not `comparable()` | Behavioral | `PatientRepository::searchForTherapist()` |
| G5 | Activation/reminder use different phone validation (raw vs E.164 gate) | Behavioral / delivery risk | `NotificationDispatcher` vs `AppointmentReminderRecipientResolver::validPhone()` |
| G6 | `phone_normalized` not DB-unique; uniqueness enforced on raw `users.phone` only | Risk | Migrations + `uniquePhoneRule()` on `phone` column |
| G7 | `work_phone` plaintext while `family_tel` / `insurance_phone` encrypted | Risk (PHI consistency) | `Patient` casts |
| G8 | `TheraLink-DB-Reference.md` encrypted patient fields list incomplete | Cosmetic (doc) | §4 vs `Patient` model + encrypt command |
| G9 | `PatientRepository` comment claims encrypted `users.phone` | Cosmetic (stale comment) | ~L804–805 |
| G10 | Architecture doc: `UpdateSharedPatientIdentityAction` “not built” | Cosmetic (doc) | Code exists; `user_identity_log` absent |
| G11 | `syncSmsRecipientCredentials` | N/A — **removed** | PHP grep: references only in `TheraLink-Patient-Account-and-Portal-Architecture.md` |
| G12 | `family_tel` typo column name respected everywhere | OK | Migrations, model, Blade, tests |
| G13 | Admin system settings phone: `max:20` not `PhoneNumberRules` | Behavioral | `SystemSettings.php` |
| G14 | Therapist location phones: no libphonenumber-style validation | Behavioral | `Settings.php` location rules |
| G15 | Temporary backfill scans (`UserPhoneComparableQuery`) still active | Behavioral / perf | Marked “remove after backfill” in multiple files |

---

## 9. Open questions for Najdi

1. **Backfill completion:** When can `UserPhoneComparableQuery` fallbacks and null-`phone_normalized` scans be removed safely in production?
2. **`phone_normalized` constraint:** Should comparable keys be **unique** at DB level to align dedup with login, while keeping display values in `users.phone`?
3. **`users.phone` length:** Should varchar(20) be widened for international E.164 storage (max 15 digits + plus)?
4. **Appointment toolbar:** Should search use `PhoneE164Normalizer::comparable()` (and/or `phone_normalized`) for parity with add-patient dedup?
5. **Delivery normalization:** Should all WhatsApp sends run through `formatOrBlank()` + E.164 validation (as reminders do) before Twilio?
6. **`work_phone`:** Intentionally plaintext for search/export, or encryption oversight?
7. **Admin identity path:** Should `AdminPatientService::updateIdentity()` route through `UpdateSharedPatientIdentityAction` for one audit/validation pipeline?
8. **Whish `payer_phone`:** Any need to normalize or link to `users.phone` for support workflows?

---

## 10. Appendix — key class index

| Concern | Class :: method |
|---------|-----------------|
| E.164 / comparable | `PhoneE164Normalizer` |
| Validation | `PhoneNumberRules` |
| Login lookup | `FortifyServiceProvider` → `UserCredentialGuard::findAuthenticatableByPhone()` |
| Dedup lookup | `PatientSearchService::userByNormalizedPhone()` |
| Reserved check | `UserCredentialGuard::phoneIsReserved()` |
| Index maintenance | `UserObserver::saving()` |
| Activation phone | `NotificationDispatcher::resolvePhone()` (private) |
| Activation token target | `AccountActivationService::resolveActivationTargetUser()` |
| Reminder recipient | `AppointmentReminderRecipientResolver::resolve()` |
| Contact required | `PatientService::assertPatientContactPresent()` / `AdminCreatePatientAction::assertPatientContactPresent()` |
| Shared identity write | `UpdateSharedPatientIdentityAction` → `PatientIdentityService::updateSharedIdentity()` |

---

*End of Phase 1 audit. No code changes performed.*
