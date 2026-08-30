# Phone Normalization — Phase 2 Implementation Report

Date: 2026-08-29  
Recon: [phone-normalization-phase1-recon-audit.md](/home/user/myproject/phone-normalization-phase1-recon-audit.md:1)

## Delivered

- Centralized Lebanese local-phone correction in `PhoneE164Normalizer`.
- Preserved the scope guard: only local input is padded; `+...` and `961...` input stays on the international path and is never padded.
- Added shared comparable normalization so login, duplicate checks, guardian reuse, and patient search treat `3123456` and `03123456` as the same local number.
- Made submit-time visible correction work in add-patient flows, so a typed `3123456` is corrected to `03123456` before validation/persist.
- Kept incomplete country-prefix placeholder input like `+961` blankable in patient profile saves, so guardian child edits can still clear phone values cleanly.
- Added `theralink:backfill-leading-zero-phone-numbers` for `users.phone` with `--dry-run`, masked console output, masked audit values, and idempotent reruns.
- Updated validation messaging for affected patient contact fields to match the new local-or-international rule.

## Files Changed

- `app/Domains/Patients/Support/PhoneE164Normalizer.php`
- `app/Domains/Patients/Support/PhoneNumberRules.php`
- `app/Domains/Patients/Services/PatientSearchService.php`
- `app/Domains/Patients/Services/AdminPatientService.php`
- `app/Domains/Patients/Services/GuardianService.php`
- `app/Domains/Users/Support/UserCredentialGuard.php`
- `app/Filament/Admin/Pages/Patients.php`
- `app/Filament/Physio/Pages/PatientsList.php`
- `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRequest.php`
- `app/Console/Commands/BackfillLeadingZeroPhoneNumbers.php`
- `tests/Unit/Domains/Patients/Support/PhoneNumberRulesTest.php`
- `tests/Feature/Domains/Patients/AddPatientSearchMatchingTest.php`
- `tests/Feature/Filament/Admin/AdminPatientDetailPageTest.php`
- `tests/Feature/Filament/LebanonPhoneLengthValidationTest.php`
- `tests/Feature/Auth/PhoneLoginTest.php`
- `tests/Feature/Console/BackfillLeadingZeroPhoneNumbersCommandTest.php`

## Verification

Focused task tests passed:

```text
tests/Unit/Domains/Patients/Support/PhoneNumberRulesTest.php
tests/Feature/Domains/Patients/AddPatientSearchMatchingTest.php
tests/Feature/Filament/LebanonPhoneLengthValidationTest.php
tests/Feature/Filament/Admin/AdminPatientDetailPageTest.php
tests/Feature/Auth/PhoneLoginTest.php
tests/Feature/Console/BackfillLeadingZeroPhoneNumbersCommandTest.php
-> 40 passed (173 assertions)
```

Additional patient-profile regression check after the placeholder fix:

```text
tests/Feature/Filament/Patient/PatientProfilePageTest.php
tests/Unit/Domains/Patients/Support/PhoneNumberRulesTest.php
tests/Feature/Auth/PhoneLoginTest.php
tests/Feature/Filament/LebanonPhoneLengthValidationTest.php
-> 36 passed (123 assertions)
```

## Full Suite Status

One full non-parallel run was executed in the app container and did **not** finish baseline-clean because of unrelated existing failures outside the phone-normalization scope:

- `tests/Feature/Filament/Admin/TemplatesBuilderTest.php`
- `tests/Feature/Filament/Patient/PatientProfilePageTest.php`

The `PatientProfilePageTest` regression introduced during this pass was fixed by restoring `+961` placeholder-as-blank behavior, and that file now passes in isolation.

`TemplatesBuilderTest` still fails in isolation with `ModelNotFoundException` after `createTemplate`, which appears unrelated to the phone-normalization changes. Because the first full run was not clean, the required second identical clean full-suite pass was not performed.
