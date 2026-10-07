# Admin guardian phone and optional identity — Phase 1 recon

## Scope and branch

Recon was performed on `exercise-edit-bugs`. No application code or data was changed.

## 1. Guardian storage and relationship

There is no separate guardian-phone column. A guardian is a normal `users` row
(`role = patient`) and its phone is stored as the single nullable `users.phone`
string. It is not split into country dial code and subscriber number. The
`x-phone-country-input` component supplies one value and `PhoneE164Normalizer`
normalizes it before relevant saves.

`guardian_patients` is the link table:

- `guardian_user_id` -> `users.id`
- `patient_id` -> `patients.id`
- `relationship`, `revoked_at`, `revoked_by_user_id`, and `revocation_reason`

`GuardianPatient` owns the link and belongs to `guardianUser` (`User`) and
`patient` (`Patient`). `User::dependentLinks()` exposes its guardian links.
Only `users.address` is encrypted (`'address' => 'encrypted'`); the guardian
phone, names, email, and relationship are not encrypted.

Relevant sources: `database/migrations/0001_01_01_000000_create_users_table.php`,
`database/migrations/2026_06_18_000001_create_guardian_patients_table.php`,
`database/migrations/2026_08_25_000002_add_revocation_columns_to_guardian_patients_table.php`,
`app/Domains/Users/Models/User.php`, and
`app/Domains/Patients/Models/GuardianPatient.php`.

## 2. Guardian phone read/write map

| Area | Read | Write |
| --- | --- | --- |
| Admin patient detail | `AdminPatientService::listGuardianLinks()` eager-loads `guardianUser`; the shared `patient-guardian-details-section` displays `guardianUser->phone`. `PatientPortalActivationService::buildContext()` also supplies the activation card’s guardian phone. | No dedicated guardian edit exists. The activation send path can write the guardian `User::phone`. |
| Physio panel | `ManagesSubjectiveOverview` loads active guardian links for the same shared guardian-details section; guardian handoff logic reads the linked guardian and phone. | Add-patient creation passes `guardianPhone` to `PatientService`, then `GuardianService::resolveOrCreateGuardian()` creates/reuses a guardian user with it. The patient portal identity/handoff flow can change which account is the target, but is not a guardian-contact editor. |
| Activation flow | `AccountActivationService::resolveActivationTargetUser()` and `resolveActivationPhoneUser()` select the earliest active guardian when the patient has no phone. `PatientPortalActivationService` builds the card from that user. | `AccountActivationService::recordActivationPhone()` assigns the submitted activation-card value to the resolved phone user (guardian when appropriate), then `sendPatientActivation()` dispatches. |
| WhatsApp dispatch | `PatientPortalAccountCreated` is dispatched after the target phone has been recorded; downstream `NotificationDispatcher::sendActivationMessage()` uses that target destination. | The only phone mutation in this flow is `recordActivationPhone()` above. |
| Patient portal | `PatientPortalRepository` and `PatientPolicy` use active `guardian_patients` links to decide what a guardian may view/edit; profile/reports pages identify the guardian-linked patient. | The portal has guardian transfer/revocation actions, but no guardian-phone editor. |

The main source files are `AccountActivationService`, `PatientPortalActivationService`,
`PatientPortalService`, `GuardianService`, `PatientService`,
`PatientIdentityService`, `ManagesSubjectiveOverview`, and the shared guardian
and portal-activation Blade sections.

## 3. Current activation-card phone behaviour

The card is initialized from `PatientPortalActivationContextData::phone`, which
comes from the resolved patient or guardian user. It is therefore initially
consistent with the stored contact. However, its editable
`activationSendPhone` is sent directly to `sendActivationLink()`.
`AccountActivationService::recordActivationPhone()` persists that submitted
value on whichever user is currently the phone destination. For a phone-less
patient with a guardian, that is the guardian user.

So this is not send-only input: editing and sending does persist the changed
phone. It is nevertheless an unsafe, implicit contact-edit path: the card
does not say it is saving the guardian contact, does not invalidate existing
tokens, does not release the target throttle, and does not add a dedicated
guardian-contact audit record. A dedicated edit flow should become the single
explicit source-of-truth mutation; the activation card should reload and use
that stored value instead of treating a changed send value as a separate edit.

## 4. Existing token and throttle behaviour after a phone change

Tokens belong to `account_activation_tokens.user_id`, not a phone number.
They hash the random token, expire after 48 hours, and are valid until
consumed, expired, or deleted. `invalidatePendingActivationTokens(User)`
exists but no current phone mutation calls it. Thus an already-sent token to a
wrong number remains valid after the guardian phone is changed today.

The per-target fixed-window rate-limit key is
`portal-activation:{targetUserId}:{windowStart}` (one send per 3600 seconds),
and the sender key is `portal-activation-sender:{actorUserId}:{windowStart}`.
Because the guardian user ID does not change when its phone changes, an admin
cannot immediately resend to the corrected number after a prior send: the
target window remains occupied. `releaseActivationSendSlot()` already removes
the legacy and current target keys, but deliberately does not remove the
actor/sender limit.

## 5. Admin Identity & contact validation and schema

| Field | Form validation today | DTO/service/repository handling | Schema |
| --- | --- | --- | --- |
| First name | `PersonNameRules::required()` | `string $firstName`; passed unchanged through service and Eloquent `forceFill()` | `users.first_name` **NOT NULL** |
| Last name | `PersonNameRules::required()` | `string $lastName`; same path | `users.last_name` **NOT NULL** |
| Middle name | `PersonNameRules::optional()` | `?string`; empty becomes `null` in the page | nullable |
| Date of birth | `required`, `date`, `before:today`, `after:1900-01-01` | `string $dateOfBirth`; passed unchanged | nullable |
| Gender | `required`, `in:male,female` | `string $gender`; trimmed/lowercased | nullable |
| Email | `nullable`, `email`, `max:255` | `?string`; trim then blank -> `null`; service checks reservation only when non-null; repository maps DB unique violations | nullable, unique plus lower-case unique index migration |
| Phone | `PhoneNumberRules::optional()` after normalizer | `?string`; trim then blank -> `null`; service checks reservation only when non-null; repository maps DB unique violations | nullable, unique |
| Nationality | `nullable`, `string`, `NationalityHelper::validationRule()` | `?string`; blank -> `null` | nullable |
| Blood type | `nullable`, `string`, `Rule::in(BloodType::values())` | `?string`; blank -> `null` | nullable |
| Address | `nullable`, `string`, `max:500` | `?string`; blank -> `null` | nullable, encrypted Eloquent cast |

The required form rules are first name, last name, DOB, and gender. DTO scalar
types for first/last/DOB/gender also prevent representing an absent value. The
two name database columns are the only non-null identity/contact columns. The
repository has no validation; it uses an Eloquent model `forceFill(...)->save()`.

The password fields are intentionally not included in the requested identity
set: `editPassword` is optional/min 8 and confirmation is required only when a
password is supplied.

## 6. Blank encrypted values

The admin page already converts blank address to `null`; `AdminPatientService`
does the same defensively, and `AdminPatientRepository::updateUserIdentity()`
hydrates the `User` model then calls `forceFill(...)->save()`. Because `address`
is an Eloquent encrypted cast, `null` is persisted as SQL NULL and is not
encrypted/decrypted. It does not use a query-builder `update()`, so this path
avoids the historical blank-address `DecryptException` failure mode.

The proposed optional implementation must keep that exact model-save boundary
and normalize every blank value to `null` before it reaches it. A regression
test should assert raw `users.address` is null and then render/reload the
patient page.

## 7. Email and phone uniqueness

`users.email` and `users.phone` both have database unique constraints; email
also has `users_email_lower_unique` for case-insensitive uniqueness. The
service-side `UserCredentialGuard` checks only non-null normalized values and
the repository translates race-condition unique exceptions to the current
messages. PostgreSQL unique indexes allow multiple NULL values, so the existing
blank-to-null normalization permits multiple patients with blank email and
phone. Empty strings must not be allowed through, because they would collide.

Guardian phone editing must not apply this user-account uniqueness policy: the
requested behaviour permits siblings to share a guardian phone. That requires
a deliberate guardian-contact update boundary rather than reusing the patient
identity uniqueness guard.

## 8. System Activity logging

The current patient identity edit logs `patient.identity_updated` via
`AuditLogService`. Guardian creation/linking logs `patient.guardian_linked`;
activation sends/resent sends are logged by their activation flow. There is no
dedicated guardian-phone-change action, UI path, or audit event today. The
existing activation phone overwrite also does not create a contact-change audit
entry. The Phase 2 action should add one, using the established plain-language
presentation and no raw phone values in metadata/display.

## 9. Existing tests

Most directly relevant coverage:

- `tests/Feature/Filament/Admin/AdminPatientDetailPageTest.php`: admin detail
  render, identity saving, encrypted address-at-rest, phone formatting.
- `tests/Feature/Domains/PatientPortal/PatientActivationConfirmTest.php`,
  `PatientActivationLinkTest.php`, `PatientActivationResendTest.php`, and
  `PatientActivationRateLimitTest.php`: send lifecycle, token handling,
  resend, and fixed-window throttling (including guardian target IDs).
- `tests/Feature/Domains/PatientPortal/GuardianPortalAccessTransferTest.php`
  and `tests/Feature/Domains/Patients/PhaseEGuardianLifecycleTest.php`:
  guardian links/portal lifecycle.
- `tests/Unit/Domains/Patients/GuardianPatientLinkTest.php`: guardian creation,
  linking, and guardian-linked audit records.
- `tests/Feature/Filament/Physio/PatientProfilePageTest.php` and
  `PatientProfileSectionSaveTest.php`: physio identity and guardian handoff.
- `tests/Feature/Filament/Patient/PatientProfilePageTest.php`: guardian portal
  identity visibility/editing; the requested known line-368 failure is in this
  file.

## Phase 2 plan (pending approval)

1. Introduce an admin guardian-contact DTO and action/service/repository
   boundary, with interfaces/bindings where this domain’s existing pattern
   requires them. It will validate and normalize the phone with the shared
   country-phone component/rules, update the guardian `User` model and, when
   selected, the link relationship and guardian name through Eloquent.
2. Add an Edit affordance/modal to the admin linked-guardian card. It will
   preload the linked guardian and relationship, save to the records above,
   and refresh the shared card and activation context. The activation card will
   display the stored destination and no longer implicitly mutate contact data
   while sending.
3. If the guardian phone changes, invalidate pending tokens for that guardian
   and call `releaseActivationSendSlot()` for it. This makes the old URL
   invalid and permits a fresh corrected-number send immediately, while keeping
   the separate per-sender protection. Add a masked/plain-language audit event.
4. Make every requested admin identity field nullable through form validation,
   nullable DTO properties, service normalization, and repository model save.
   Add a non-destructive migration only for `users.first_name` and
   `users.last_name`, the two current NOT NULL columns. Retain conditional
   format/date validation and non-blank uniqueness.
5. Add focused Pest coverage for all nine requested behaviours, including the
   raw NULL encrypted-address assertion and cross-panel guardian reads. Run the
   full suite twice in the Docker app container, report exact outcomes, and
   leave the worktree unstaged.
