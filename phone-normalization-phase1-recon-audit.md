# Phone Normalization — Phase 1 Recon Audit

> **Status:** UPDATED AFTER LIVE REPO READ — the findings below were confirmed against the
> current checkout. Note: the brief referenced `docs/najdi/audits/phone-normalization-audit.md`,
> but that path does not exist in this repo; this file was updated instead.

## 1. Problem statement

Lebanese local numbers should always normalize to **8 digits** (leading `0` + 7). Today, phone
handling across the app treats `01234567` (8 digits) and `1234567` (7 digits, missing the
leading `0`) as different strings wherever normalization only strips non-digit characters
instead of also correcting length. This causes silent duplicate-patient risk, dedup misses,
login lookup misses, and inconsistent stored values.

**Scope guard (explicit):** this rule applies **only** to local-format Lebanese input (no `+`,
no `961` prefix). A number already in international format (`+961 3 123456`, 7 digits after
the country code) is correct as-is and must **not** get an 8th digit appended. Any fix must
detect and skip international-format input.

## 2. Proposed normalization logic (for Phase 2 — not yet implemented)

```text
raw input
  -> strip all non-digit characters (spaces, dashes, parens)
  -> if starts with "961" and total length > 8        -> international, leave as-is (no padding)
  -> if starts with "+" before stripping               -> international, leave as-is (no padding)
  -> if digit length == 7                              -> prepend "0" (now 8 digits)
  -> if digit length == 8 and starts with "0"          -> valid, no change
  -> if digit length == 8 and does NOT start with "0"  -> ambiguous, do not silently pad - surface as validation error
  -> anything else (too short/long)                    -> validation error, unchanged
```

Key UX requirement from the request: the correction must be **visible** — if a user types
`1844622`, the field should show `01844622` back to them (auto-correct in place, not a silent
backend-only rewrite). This needs a decision in Phase 2 on *where* that correction fires:
on blur, on submit, or live as-you-type (live risks fighting the user mid-entry on an 8-digit
target; blur is the safer default — flag for Najdi decision, not to be assumed).

## 3. Known touchpoints to verify in code (Phase 1 execution)

| # | Touchpoint | Source doc | What's currently known | What needs code confirmation |
|---|---|---|---|---|
| 1 | `users.phone` column | DB-Reference §1 | `users.phone` is confirmed as `string(20)->nullable()->unique()` in the base schema and remains plain text, not encrypted. See `database/migrations/0001_01_01_000000_create_users_table.php:14-26`. | There is no single app-wide write rule. Current panel write paths mostly funnel through `PhoneNumberRules` (`app/Domains/Patients/Support/PhoneNumberRules.php:16-50,84-140`) after `PhoneE164Normalizer` (`app/Domains/Patients/Support/PhoneE164Normalizer.php:15-30,36-50`). That means `03123456` is converted to `+03123456` and then rejected as invalid E.164, while `3123456` becomes `+3123456` and passes as a generic non-Lebanon E.164. No path adds the missing leading `0`. |
| 2 | Login credential detection | Patient-Portal-Architecture §15 | Confirmed at `app/Providers/FortifyServiceProvider.php:61-70`: `authenticateUsing()` treats anything matching `/^\+?[\d\s\-]{7,20}$/` as a phone and routes it to phone lookup. | Yes: both `03123456` and `3123456` satisfy that regex and are treated as phone input. There is no local-vs-international distinction in this detection step. |
| 3 | `findUserByPhone()` | Patient-Portal-Architecture §15 | The exact method name from the draft does not exist. The real equivalent is `UserCredentialGuard::findAuthenticatableByPhone()` at `app/Domains/Users/Support/UserCredentialGuard.php:77-108`. | Confirmed login-miss risk: the helper tries raw `phone`, digits-only `phone`, and `'+' . digits`, then falls back to scanning all users and comparing `preg_replace('/\D+/', '', ...)` on both sides (`app/Domains/Users/Support/UserCredentialGuard.php:85-103,105-108`). Stored `03123456` normalizes to `03123456`; input `3123456` normalizes to `3123456`; they do **not** match. |
| 4 | `PatientSearchService::userByNormalizedPhone()` | Project-Flows §5 | Confirmed at `app/Domains/Patients/Services/PatientSearchService.php:199-220,339-341`. The method strips all non-digits and compares the resulting strings exactly. | Direct answer: it treats `03123456` and `3123456` as **different people today**. `03123456` stays `03123456`; `3123456` stays `3123456`; no leading-zero repair exists. The same helper drives therapist duplicate search/fallback (`app/Domains/Patients/Services/PatientSearchService.php:152-170`) and admin duplicate search via `AdminPatientService` (`app/Domains/Patients/Services/AdminPatientService.php:287-296,458-460`). |
| 5 | Quick Add modal — patient phone | PRD §4.5.1 | Confirmed in both physio and admin Livewire pages. Search step only requires `min:4` on the raw field and counts phone once it has at least 4 digits (`app/Filament/Physio/Pages/PatientsList.php:833-907`, `app/Filament/Admin/Pages/Patients.php:543-580`; field-count logic also appears in `app/Domains/Patients/Services/AdminPatientService.php:213-226`). | Creation paths normalize first with `PhoneE164Normalizer` and then validate with `PhoneNumberRules` (`app/Filament/Physio/Pages/PatientsList.php:1013-1026,1237-1268,1429-1437`; `app/Filament/Admin/Pages/Patients.php:643-654,764-803,1140-1148`). Result: `03123456` is searchable but becomes `+03123456` and fails create validation; `3123456` becomes `+3123456`, passes create validation, and can be stored without adding the missing `0`. |
| 6 | Guardian phone (`guardianFirstName`/`guardianPhone`/etc.) | Patient-Portal-Architecture §14 | Confirmed: guardian creation resolves duplicates through `PatientSearchService::userByNormalizedPhone()` and, on miss, stores the trimmed phone as-is (`app/Domains/Patients/Services/GuardianService.php:23-57`). Physio/admin add-patient flows require guardian phone via `PhoneNumberRules::required()` and normalize it through `PhoneE164Normalizer` first (`app/Filament/Physio/Pages/PatientsList.php:1261-1266,1435-1437`; `app/Filament/Admin/Pages/Patients.php:795-800,1146-1148`). | Same underlying risk as row 4. `03123456` becomes `+03123456` and fails validation in the modal path. `3123456` becomes `+3123456`, passes validation as generic E.164, and if no exact digit-only match already exists, `GuardianService` will persist that value unchanged. |
| 7 | `patients.family_tel` (typo column, encrypted) | DB-Reference §3–4 | Confirmed: `family_tel` is an encrypted `patients` field (`app/Domains/Patients/Models/Patient.php:65-85`) and is not part of login or dedup. | It is **not** free text today. Physio profile rules validate it with `PhoneNumberRules::optional()` (`app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php:60-66,118-138`) and the subjective-info save flow normalizes it with `PhoneE164Normalizer` before persistence (`app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:1280-1295`). So `03123456` is rejected after `+03123456`; `3123456` can pass as `+3123456` and then stores encrypted. |
| 8 | Admin identity edit (`AdminPatientService::updateIdentity()`) | Project-Flows §5 | Confirmed at `app/Domains/Patients/Services/AdminPatientService.php:152-189`. The service trims the phone and checks uniqueness via `UserCredentialGuard::phoneIsReserved()`. | The uniqueness check is normalized-digit comparison, not raw-string comparison (`app/Domains/Users/Support/UserCredentialGuard.php:49-64,105-108`), but it still does **not** repair leading-zero length drift. The admin UI pre-normalizes with `PhoneE164Normalizer` and validates with `PhoneNumberRules` before calling the service (`app/Filament/Admin/Pages/PatientDetail.php:202-233`). So `03123456` is blocked at validation; `3123456` becomes `+3123456` and can be saved if not otherwise reserved. |
| 9 | Therapist profile phone | DB-Reference §1 | Confirmed: `TherapistProfile::getPhoneAttribute()` simply returns `$this->user?->phone` at `app/Domains/Therapists/Models/TherapistProfile.php:68-71`. | There is separate therapist write logic, and it diverges from the old raw local-number behaviour: therapist create/update normalizes with `PhoneE164Normalizer` and rejects invalid values via `PhoneNumberRules` (`app/Domains/Therapists/Services/TherapistService.php:59-80,650-658`). So the profile is a passthrough on read, but therapist writes already expect E.164-like input. |
| 10 | WhatsApp delivery (Twilio) | Patient-Portal-Architecture (Appendix A2–A4) | Confirmed activation path: `NotificationDispatcher::resolvePhone()` returns the patient's own trimmed `phone` or the first guardian's trimmed `phone` with no transformation (`app/Domains/Automation/Services/NotificationDispatcher.php:25-29,82-105`). `WhatsAppChannel` only ensures the `whatsapp:` prefix before calling Twilio (`app/Domains/Automation/Channels/WhatsAppChannel.php:24-48`). | No local->E.164 conversion exists in this delivery path. If a non-E.164 local string ever reaches `users.phone`, Twilio send will use it as-is. The same is true for password-reset OTP dispatch, which builds `to: 'whatsapp:' . $phone` from the stored/raw phone (`app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:53-66`). |
| 11 | Password recovery — OTP channel selection | Patient-Portal-Architecture §12 | Confirmed at `app/Core/Auth/Services/PasswordRecoveryService.php:56-73`: input matching `/^\+?[\d\s\-]{7,20}$/` is treated as phone and routed to WhatsApp recovery. | The same 7-vs-8-digit ambiguity applies here. Both `03123456` and `3123456` are considered phone input (`app/Core/Auth/Services/PasswordRecoveryService.php:46-47,66-72`), lookup uses the same digit-strip-only login helper (`app/Core/Auth/Services/PasswordRecoveryService.php:126-129`; `app/Domains/Users/Support/UserCredentialGuard.php:77-108`), and the OTP job sends the stored/raw phone without E.164 repair (`app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:54-66`). |
| 12 | Contact Us public form | Project-Flows (Public Site & Contact) | Confirmed schema: `contact_submissions.phone` exists (`database/migrations/2026_07_19_000001_create_contact_submissions_table.php:13-25`). Public validation is permissive: nullable string, max 30, regex allowing digits/`+`/punctuation, with only whitespace normalization (`app/Http/Requests/PublicSite/ContactSubmissionRequest.php:23-39,90-116`). | For normal contact enquiries, the value is stored as entered and does not feed user matching or dedup (`app/Http/Controllers/PublicSite/ContactController.php:42-84`; `app/Domains/PublicIntake/Submissions/Repositories/ContactSubmissionRepository.php:24-39`). This touchpoint is inert for patient identity. |
| 13 | Newly discovered shared touchpoint: `PhoneE164Normalizer` + waiting-list-specific normalizer | New | There is already partial local-vs-international handling in two shared helpers: `PhoneE164Normalizer` blindly prepends `+` to stripped digits and only strips trunk `0` when the number starts with `+961` (`app/Domains/Patients/Support/PhoneE164Normalizer.php:15-30,36-50`; `app/Domains/Patients/Support/PhoneNumberRules.php:52-79`). Separately, waiting-list submissions default 7-9 bare digits to `+961...` before deriving `phone_digits` (`app/Domains/PublicIntake/Submissions/Support/WaitingListPhoneNormalizer.php:15-44`; `database/migrations/2026_08_22_190000_consolidate_waiting_list_into_contact_submissions.php:18-29`; `app/Domains/PublicIntake/Submissions/Repositories/ContactSubmissionRepository.php:29-32`). | This is the clearest evidence that international-format handling already exists, but only in isolated pipelines. It does **not** solve the core patient/guardian/login identity mismatch, because those paths still rely on exact digit-only comparisons after stripping punctuation. |

## 4. Core finding

**Yes — the core risk is real today.** `PatientSearchService::userByNormalizedPhone()` treats
`03123456` and `3123456` as different values because it only strips non-digits and then compares
exact strings (`app/Domains/Patients/Services/PatientSearchService.php:199-220,339-341`). The
same mismatch also exists in login/forgot-password lookup through
`UserCredentialGuard::findAuthenticatableByPhone()` (`app/Domains/Users/Support/UserCredentialGuard.php:77-108`).

**International-format scope guard is only partially implemented today.** Some newer write paths
do distinguish Lebanon E.164 from other numbers through `PhoneNumberRules` and related helpers
(`app/Domains/Patients/Support/PhoneNumberRules.php:30-50,52-79,84-140`), and the waiting-list
pipeline explicitly treats bare 7-9 digit numbers as Lebanon by prefixing `+961`
(`app/Domains/PublicIntake/Submissions/Support/WaitingListPhoneNormalizer.php:26-44`). But the identity and
lookup paths do not have any equivalent local-vs-international branching: they still reduce
everything to digits and compare the result literally.

## 5. Open questions for Najdi (do not assume, will materially change Phase 2 scope)

1. **Correction timing:** on-blur auto-correct, or only at submit? (affects Livewire wiring)
2. **Ambiguous 8-digit-not-starting-with-0 case:** hard validation error, or attempt best-effort
   normalization? (e.g., a landline area code like `01234567` already starts with `0` — fine —
   but what about a mistyped 8-digit string with a non-zero leading digit — reject, or guess?)
3. Should this normalization also **retroactively re-check** existing `users.phone` values for
   7-digit rows already in the database (a one-time backfill/audit), or forward-only from the
   date it ships?

## 6. Stop gate

This is still Phase 1 only. No app code, migrations, or tests were changed in this pass; only
this audit markdown file was updated. The referenced draft path under `docs/najdi/audits/` was
not present in this checkout, so this file holds the confirmed findings for Najdi review.
