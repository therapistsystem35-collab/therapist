# Patient phone entry and validation scope

Date: 2026-09-11  
Scope: read-only Phase 1 recon; no production behavior was changed.

## Executive finding

The listed patient flows do not all have the same behavior. Patient phone persistence is now routed through shared validation in the principal create/edit flows, but the UI is mostly custom Blade/Livewire markup rather than Filament `TextInput` fields. The admin and physio “add patient” phone fields are also used for search; their initial search validation is only a minimum of four digits, although the final create call applies `PhoneNumberRules`. Existing records such as patient 83 can therefore be legacy/pre-rule data, or can have entered through an untraced write path; the current code does not prove that every historical write was protected.

## Listed files

| File | Phone role | Field/UI type | Country selector/mask | Save-time validation | Free text at persistence? |
|---|---|---|---|---|---|
| `app/Filament/Patient/Pages/Profile.php:279-299,493-523` | Patient/guardian edits shared `users.phone` | Livewire property rendered by `resources/views/filament/patient/pages/profile.blade.php:205-210`, custom `<x-phone-country-input>` | Yes, component-level country picker/formatting; no Filament `TextInput` | `PhoneNumberRules::required()` or `optional()` | No on `saveProfile`; the rule rejects invalid values. Normalizer runs before validation. |
| `app/Filament/Admin/Pages/PatientDetail.php:202-252,215-229` | Admin edits shared `users.phone` | Livewire property rendered in the patient-detail Blade view; custom/raw input, not a Filament form field | UI is not a Filament phone field; no verified country selector/mask in this page | `PhoneNumberRules::optional()` | No on this save path. |
| `app/Filament/Admin/Pages/Patients.php:631-723,770-803` | Admin creates a patient, including phone and guardian phone | Livewire add modal inputs; custom phone component in the corresponding Blade view, not `TextInput` | Country component/formatting is present in the add form | Final create validation uses `PhoneNumberRules::optional()`; guardian phone uses `required()` | No on final create. Search phase at `:551-559` is deliberately only `min:4` and is not persistence. |
| `app/Filament/Concerns/ManagesPatientPortalActivation.php:35-78,90-138` | Resends activation; can accept a temporary replacement phone when the stored phone is blank | Livewire activation phone input/modal; not a patient profile editor | No country selector/mask established in this concern | Activation service validates the submitted phone and maps `ValidationException` to an error (`:73-76`, `:132-138`) | Not a direct database entry point; it passes the value to activation service. |
| `app/Filament/Physio/Pages/PatientsList.php:999-1129,1250-1310` | Physio creates a patient | Livewire add modal/custom Blade phone input | Country component/formatting is present | Final create uses required/optional `PhoneNumberRules`; guardian phone also uses shared rules | No on final create. Search phase at `:845-851` is only `min:4`. |
| `app/Filament/Physio/Patients/Pages/PatientAppointmentsChain.php:90-94` | Display only (`$patient->user->phone` in appointment payload) | No input | None | None | N/A |
| `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php:498-670,741-780,1157-1184` | Physio edits patient identity/contact through overview/patient-info forms | Concern supplies Livewire save logic; actual markup is in patient partials. Main phone uses `<x-phone-country-input>`; family/work/insurance telephone fields also exist | Main and auxiliary phone components have country/formatting UI | Main phone uses `userIdentityRules`/`patientInfoRules`; family/work/insurance use `PhoneNumberRules::optional()` in `UpdatePhysioPatientProfileRequest` | No for validated saves. `updated()` normalizes the displayed Livewire values, but validation remains the enforcement point. |

“Phone” in the physio subjective section can mean the patient login phone (`profileForm_phone`) or auxiliary `family_tel`, `work_phone`, and `insurance_phone`; only the first is the shared `users.phone` patient identity field.

## Other creation and write paths

The actual patient persistence services are:

- Admin creation: `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:49-106`, called by `app/Filament/Admin/Pages/Patients.php`.
- Physio creation: `app/Domains/Patients/Actions/Patient/CreatePatientAction.php:24-36`, reached from the physio list flow; the repository writes the patient user at `app/Domains/Patients/Repositories/PatientRepository.php:646-719`.
- Shared identity updates: `app/Domains/Patients/Services/PatientIdentityService.php:44-...` and the admin/physio update actions/services. These are called by the listed Livewire entry points.
- Guardian phone transfer: `app/Domains/Patients/Actions/TransferGuardianPortalAccessAction.php:55-68`; it validates through the activation/identity workflow before saving the new patient phone.

The public marketing forms found (`WaitingListController` and `ContactController`) store waiting-list/contact-submission data, not patient users or patient records. No public patient registration route was found; Fortify registration is disabled (`app/Providers/FortifyServiceProvider.php:103`). Seeder/factory/maintenance commands write phone values directly, but are not production patient intake entry points.

## `phone` and `phone_normalized`

`users.phone` is the raw/display value. `users.phone_normalized` is an indexed comparable key added by `database/migrations/2026_09_10_000001_add_phone_normalized_to_users_table.php:14-15`.

It is populated by `App\Domains\Users\Observers\UserObserver::saving()` (`app/Domains/Users/Observers/UserObserver.php:15-22`), registered in `app/Providers/AppServiceProvider.php:282-283`, whenever `phone` is dirty. The observer calls `UserPhoneNormalized::fromRawPhone()`, which calls `PhoneE164Normalizer::comparable()`.

The normalizer strips non-digits, recognizes Lebanese local/`+961` forms, removes a Lebanese trunk zero, and creates a comparable key. It does not itself reject a foreign or malformed number. Invalid/non-phone-like values can therefore still produce a comparable value; validation is separate. Backfill/migration commands can also populate the normalized column explicitly (`BackfillPhoneNormalizedCommand`, `MigratePhoneToUsers`).

## Validation dependency

No libphonenumber wrapper or comparable phone-validation package is present in `composer.json`/`composer.lock` (no `libphonenumber`, `giggsey`, or `propaganistas` dependency found). The project uses its own `PhoneE164Normalizer` and `PhoneNumberRules` (`app/Domains/Patients/Support/PhoneE164Normalizer.php`, `PhoneNumberRules.php`).

## What an invalid submission does today

- Profile, admin detail, admin final create, physio final create, and physio patient-info/overview saves fail validation and do not persist the invalid patient phone. A blank phone may be accepted where the flow uses `optional()` or where guardian contact is supplied.
- Admin/physio patient searches can accept a clearly invalid string if it has at least four digits; that value is used for lookup only until the user proceeds to final creation.
- Activation resend/transfer does not silently accept an invalid phone: the activation service raises a validation exception and the UI reports it. This protects the send operation, but it is downstream of the stored phone and does not repair invalid historical data.
- Direct model/repository/service writes that bypass the Livewire validation rules are not protected by a model validation hook. The observer normalizes `phone_normalized`, but does not validate `phone`.

## Enforcement recommendation

Use one shared domain-level phone validation policy at the persistence boundary for patient identity writes, while retaining UI rules for usability and required/optional semantics. The existing `PhoneNumberRules` is the natural policy to centralize around, but Phase 2 should verify that every service/repository write—including admin, physio, guardian transfer, imports, and maintenance commands—is routed through it. Search inputs should remain separate, since search accepts partial digits by design.

## Open questions for Phase 2

1. Is the product policy “Lebanon only” or “valid international E.164,” given the current shared rule explicitly permits non-Lebanese E.164 values?
2. Should auxiliary family/work/insurance telephone fields have the same strict policy as the patient login phone?
3. Were patient 83 and the other three records created before the current `PhoneNumberRules` rollout, or is there an undocumented direct-write/import path?
4. Should validation mean syntactic validity only, or also WhatsApp reachability/ownership? The current code can establish format, not reachability.
5. Should invalid legacy phones block unrelated profile edits, or only block phone changes and activation sends?

Stop gate: recon complete. No Phase 2 implementation was made.
