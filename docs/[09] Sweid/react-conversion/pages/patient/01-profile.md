# Patient · Profile

| | |
|---|---|
| Tracker id | P1 |
| URL | `/patient-dashboard/profile` |
| Page class | `app/Filament/Patient/Pages/Profile.php` |
| Main view | `resources/views/filament/patient/pages/profile.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, `play` @ 7ece837c |

Read the domain note in `03-home-reports.md` first (one `patients` row per therapist relationship; guardians see wards' rows).

---

## 1. Route and access

- **URL:** slug default `profile`. Nav label **Profile**, icon `heroicon-o-user-circle`, sort 5. Also linked from the sidebar account footer and the header dropdown ("Profile & appearance").
- **Guards:** `EnsureUserIsPatient`; `mount()` aborts 403 unless patient.
- **Authorization:**
  - `saveProfile`, `confirmPhoneTransferAccess` → `authorize('update', $patient)` → `PatientPolicy::update` = `view` (owner or active guardian).
  - `savePassword` → `authorize('updatePassword', $user)` → `UserPolicy::updatePassword` (only yourself); also 403 when editing as guardian.
  - `saveReminderPreference` → `SetPatientAppointmentRemindersAction` resolves the actor as patient-owner or active guardian, else `AuthorizationException` → 403.
  - `openPhoneTransferConfirmModal` / `confirmPhoneTransferAccess` → 403 unless an active guardian link exists **and** `canEndGuardianAccess`.
- **State:** `selectedPatientId` (which identity is being edited) defaults to the first visible row.
- **Title:** "Profile". Page header: **"Profile"** / "Manage your identity, contact details, and account password."

## 2. Source files

| Kind | File | Role |
|---|---|---|
| Page class | `app/Filament/Patient/Pages/Profile.php` (629 lines) | form state, 7 actions |
| View | `resources/views/filament/patient/pages/profile.blade.php` (503 lines) | whole page |
| Livewire child | `App\Livewire\PatientThemeSelector` → `resources/views/livewire/patient-theme-selector.blade.php` | theme dropdown |
| Components | `x-filament::page`, `x-ui.admin-page-header`, `x-phone-country-input`, `x-nationality-select`, `x-loading.busy-button` ×3, `x-confirm-modal` | |
| Directives | `x-name-capitalize` (name inputs), `@phoneDisplay` | |
| CSS | `css/filament/Patient/Pages/profile.css`, `css/filament/Patient/Pages/dark-overrides.css` | |

## 3. Layout structure

Root wrapper is an Alpine scope (see §4) inside `.fi-page`.

```
div[x-data: phoneTransferModalOpen (entangled), phoneTransferSubmitting, identityOpen=true, passwordOpen=false]
├ div.pt-prof-guardian-banner   (when editing a ward) person svg + "Editing: {name}’s profile"
├ div.pt-page
│ ├ x-ui.admin-page-header "Profile" / "Manage your identity, contact details, and account password."
│ ├ div.pt-prof-selector-section            (only when >1 distinct identity)
│ │   p.pt-prof-selector-label "Whose profile are you editing?"
│ │   div.pt-prof-selector-grid > button.pt-prof-selector-card[--active] × n
│ │     span.pt-prof-selector-avatar (initials) · span.pt-prof-selector-body > .pt-prof-selector-name + .pt-prof-selector-meta ("Your account" | "Managed profile") · svg.pt-prof-selector-check (selected)
│ └ div.pt-prof-layout > div.pt-prof-main
│     button.pt-prof-card-header.pt-prof-card-header--toggle  (Identity & Contact; icon, title, subtitle, chevron .pt-prof-chevron--open)
│     div#pt-prof-identity-body.pt-prof-collapse[.pt-prof-collapse--open][inert when closed] > .pt-prof-collapse__inner
│       form.pt-prof-form > div.pt-prof-grid > div.pt-field × 10 (+ .pt-field--full for address)
│         label.pt-label · input/select/textarea .pt-input.pt-input--plain[.pt-input--error] · p.pt-field-error
│       div.pt-prof-actions > button.tm-btn.tm-btn--primary (busy "Save changes" / "Saving…")
├ div.pt-prof-password-section#change-password       (hidden when editing as guardian)
│   same collapsible header (icon .pt-prof-header-icon--password, "Change Password")
│   form.pt-prof-form > div.pt-prof-password-grid > 3 × .pt-field > .pt-input-wrap > input.pt-input.pt-input--password + button.pt-eye-btn (eye / eye-slash)
│   div.pt-prof-actions > button.tm-btn.tm-btn--primary (busy "Update password" / "Updating…")
├ section.pt-prof-reminders-card  h2.pt-section-title "Appointment reminders" · p.pt-section-hint "Get a WhatsApp message before each appointment." · button.pt-prof-reminders-switch role=switch aria-checked > span.pt-prof-reminders-switch__knob
├ section.pt-appearance-card  "Appearance" · "Choose a comfortable theme for your account." · PatientThemeSelector
├ div.pt-prof-card.pt-prof-card--danger-zone   (guardian with active link) h3.pt-prof-danger-title "Guardian access" · p.pt-prof-danger-desc · [p.pt-prof-danger-hint] · button.tm-btn.tm-btn--danger "End my access to this profile"
└ x-confirm-modal "Transfer portal login?" (dialog-id phone-transfer-modal; only rendered for guardians)
```

Identity form fields (in order): First name, Last name, Middle name, Date of birth (`type=date`), Gender (select: — Select — / Male / Female), Phone (`x-phone-country-input`, "(optional)" label when guardian), Email (placeholder `you@example.com`), Nationality (`x-nationality-select`), Blood type (select from `BloodType` enum values), Address (textarea rows 3, hint "Town · District / Caza · Street · Building · Floor", placeholder "e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2").
Password fields: Current password, New password, Confirm new password (placeholders "Enter current password", "Enter new password", "Repeat new password").

## 4. Interactive elements

| # | Trigger | Type | What opens or changes | File:line | Alpine / Livewire |
|---|---|---|---|---|---|
| I1 | Identity selector card | toggle group | switches the edited identity, refills form, clears errors | :77 | Livewire `selectPatient(id)` (card dims while loading) |
| I2 | "Identity & Contact" header | accordion | open/close identity form (starts **open**); subtitle switches to "Tap to expand" when closed | :106 | Alpine `identityOpen` |
| I3 | Identity form submit | form | save profile | :131 | Livewire `saveProfile` (fields `wire:model` deferred) |
| I4 | Name inputs blur | input behavior | auto-capitalize words | first/last/middle | Alpine directive `x-name-capitalize` |
| I5 | Phone input | composite input | country + local number → E.164 | `x-phone-country-input` (blur) | Alpine + Livewire model |
| I6 | Nationality | searchable select | | `x-nationality-select` | Alpine + Livewire model |
| I7 | "Change Password" header | accordion | starts **closed** | :287 | Alpine `passwordOpen` |
| I8 | Eye buttons ×3 | toggle | show/hide each password | :329, :356, :383 | Alpine `showCurrent/showNew/showConfirm` |
| I9 | Password form submit | form | update password | :313 | Livewire `savePassword` |
| I10 | Reminders switch | toggle | turn WhatsApp reminders on/off | :423 | Livewire `saveReminderPreference(!current)` |
| I11 | Theme dropdown (child) | dropdown (`role=menu`, `menuitemradio` Colored/White/Dark) | applies theme instantly, saves | `livewire/patient-theme-selector` | Alpine + Livewire `setTheme` |
| I12 | "End my access to this profile" | opens confirm modal | | :456 | Alpine `phoneTransferModalOpen = true` + Livewire `openPhoneTransferConfirmModal()` |
| I13 | Confirm modal Cancel / × / Esc / overlay | close | | :483 | Alpine `closePhoneTransferModal()` → `$wire.cancelPhoneTransferAccess()`; blocked while submitting |
| I14 | Confirm modal "Confirm transfer" | confirm | transfer access | :491 | Alpine `confirmPhoneTransfer()` → `$wire.confirmPhoneTransferAccess()` (busy "Transferring…") |

The confirm modal also opens **automatically** after `saveProfile` when a guardian adds/changes a not-yet-claimed ward's phone (`showPhoneTransferConfirmModal = true`, entangled). Body scroll is locked while it is open (`x-effect`).
Browser event: `patient-theme-save-failed {theme}` (child → selector reverts).

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| visible rows | `PatientPortalService::listVisiblePatientsForViewer(userId)` (same as Home) | mount |
| identity targets | visible rows grouped by `user_id`, first row each | mount |
| form values | selected row's `user`: first/middle/last name, `date_of_birth` (Y-m-d), gender (male/female else empty), phone, email, nationality (`NationalityHelper::normalizeForStorage`, kept only if valid), blood type, address | mount / select / after save |
| guardian link | `PatientPortalService::findActiveGuardianLink(me, patientId)` | when editing a ward |
| `canEndGuardianAccess` | active link + form phone normalizes to `^\+961[0-9]{6,10}$` | render |
| reminders | selected row `appointment_reminders_enabled` (default true) | render |
| theme | `patients.panel_theme` of the logged-in patient (child) | child mount |

## 6. Actions and backend functions

| # | UI action | Method | Validation | DTO | Action / Service | Side effects | Authorization | Result in UI |
|---|---|---|---|---|---|---|---|---|
| A1 | select identity | `selectPatient(int)` | id must be visible (else ignored) | — | — | — | — | form refilled |
| A2 | Save changes | `saveProfile()` | `UpdatePhysioPatientProfileRules::patientPortalIdentityRules(targetUserId, phoneRequired = !guardian)` + `patientPortalContactRules()`: first/last name `PersonNameRules::required`, middle optional, DOB required date before today after 1900-01-01, gender in male,female, phone `PhoneNumberRules::required|optional` (message `PhoneNumberRules::invalidMessage()`), email nullable rfc max 255 unique on users (ignore target), nationality `NationalityHelper::validationRule()`, blood type in `BloodType::values()`, address max 500. Phone normalized with `PhoneE164Normalizer` first | `UpdateSharedPatientIdentityData` with **only changed fields** (others null) | `UpdateSharedPatientIdentityAction::execute(targetUserId, data, actorId, 'patient')` → `PatientIdentityService::updateSharedIdentity()` (transaction; unique phone/email conflicts → `ValidationException` mapped back to fields) | audit `patient.identity_field_updated` per field | policy `update` | no changes → info toast "No changes to save."; success → "Profile updated successfully."; guardian phone transfer needed → phone excluded from the save, confirm modal opens, info toast "Profile updated" / "Confirm the phone transfer to finish moving portal login to the patient." (only if other fields changed) |
| A3 | Update password | `savePassword()` | current required; new required min 8 (`Password::min(8)`); confirmation same as new; current checked with `Hash::check` → error "The current password is incorrect." | `UpdateAuthenticatedUserPasswordDTO` | `UserService::updatePassword($user, dto)` | — | `updatePassword` + not guardian | fields cleared, toast "Password updated successfully." |
| A4 | reminders switch | `saveReminderPreference(bool)` | — | `SetPatientAppointmentRemindersData(patientId, actorId, enabled)` | `SetPatientAppointmentRemindersAction` (transaction, row lock): sets `appointment_reminders_enabled` and `appointment_reminders_disabled_by` (`patient` / `guardian`) | event `PatientAppointmentRemindersChanged` → `ApplyPatientReminderPreferenceListener` (cancels or re-arms pending reminders); audit with counts | actor = owner or active guardian | toast "Appointment reminders are on." / "…are off." |
| A5 | open transfer modal | `openPhoneTransferConfirmModal()` | — | — | — | — | active link + `canEndGuardianAccess` | modal open |
| A6 | cancel transfer | `cancelPhoneTransferAccess()` | — | — | — | — | — | modal closed |
| A7 | Confirm transfer | `confirmPhoneTransferAccess()` | — | `TransferGuardianPortalAccessData(guardianPatientId, actorUserId, patientPhone E.164)` | `TransferGuardianPortalAccessAction`: validates activation phone, updates ward's phone (transaction) via `UpdateSharedPatientIdentityAction`, invalidates guardian activation tokens if activation was on the guardian, `RevokeGuardianAccessAction::executeForLink(... REASON_PHONE_TRANSFER, 'patient.guardian_portal_access_transferred')`, then `sendPatientActivation()` (WhatsApp activation link) unless the ward already activated; rate limit swallowed | audit + WhatsApp | policy `update` + link check | modal closes, selection moves to the first remaining row, toast "Access transferred" / "Portal access has moved to the patient's phone number. They will receive a WhatsApp activation link." |
| A8 | theme option | child `setTheme(string)` | normalized to colored/white/dark | — | saves `patients.panel_theme` on the logged-in patient's row (`$user->patient()`) | — | patient | applied instantly client-side; on failure: danger toast "Theme save failed" / "Something went wrong while saving your theme. Please try again." + revert |

## 7. Logic flows

**Flow 1 — edit own profile:** open page → form prefilled → change fields → Save → validation errors inline (`p.pt-field-error`, input `.pt-input--error`) or toast.
**Flow 2 — guardian adds the ward's phone:** select ward card → enter phone → Save → other changed fields saved, phone held → modal "Transfer portal login?" ("…move portal login to **{new}** and you will no longer be able to log in with **{old}**.") → Confirm → access transferred, guardian loses the ward.
**Flow 3 — guardian ends access from the danger zone:** valid +961 phone in the form → "End my access to this profile" → same modal → Confirm.
**Flow 4 — change password** (own account only).
**Flow 5 — toggle reminders.**

## 8. States

| State | When | What is shown |
|---|---|---|
| Single identity | 1 distinct user | no selector |
| Guardian editing | selected identity ≠ me | banner, phone optional, no password section, danger zone (if active link) |
| Danger zone disabled | phone not a complete +961 number | hint "Add a complete patient phone number (e.g. +96170123456) above to enable this action." + disabled button |
| Validation error | | per-field `p.pt-field-error` |
| Saving | | busy-button labels, buttons disabled |
| Accordion closed | | subtitle "Tap to expand", body `inert` |

## 9. Realtime and polling

None.

## 10. Rules and edge cases

- Only **changed** fields are sent to the identity action (trimmed comparison; DOB compared as Y-m-d).
- Identity is shared across all of the patient's therapist relationships (it lives on `users`).
- Guardian phone transfer only applies when the ward hasn't claimed their account (`requiresGuardianPhoneTransferConfirmation`).
- Lebanon-only check for ending guardian access (`+961`).
- Reminders: a therapist cannot re-enable reminders the patient turned off (`PatientRemindersTurnedOffByPatientException`).

## 11. React mapping

| Method | Path | Request | Response | Calls |
|---|---|---|---|---|
| GET | `/api/patient/profile?patientId=` | — | `{ identities: [{patientId, userId, name, initials, isSelf}], selectedPatientId, form: {...}, isGuardian, guardedName, showPassword, guardianLink: bool, canEndGuardianAccess, remindersEnabled, theme }` | §5 |
| PUT | `/api/patient/profile/{patientId}` | form fields | `{ status: 'saved'|'no_changes'|'needs_phone_transfer', form }` | A2 |
| PUT | `/api/me/password` | `{current_password, password, password_confirmation}` | 204 / 422 | A3 |
| PUT | `/api/patient/profile/{patientId}/reminders` | `{enabled}` | `{enabled}` | A4 |
| POST | `/api/patient/profile/{patientId}/transfer-access` | `{phone}` | 204 | A7 |
| PUT | `/api/patient/theme` | `{theme}` | `{theme}` | A8 |

`canEndGuardianAccess` depends on the phone typed in the form → compute client-side with the same regex too.
Components: `PageFrame`, `AdminPageHeader`, `PhoneCountryInput`, `NationalitySelect`, `BusyLabel`, `ConfirmModal`, `ThemeSelector` (patient variant, classes `patient-theme-selector__*`). New: `ProfileIdentitySelector`, `CollapsibleCard`, `PasswordField`, `ReminderSwitch`.
CSS imports: `Patient/Pages/profile.css`, `Patient/Pages/dark-overrides.css`.

## 12. Open questions

- Theme is saved on the logged-in user's own `patients` row (`$user->patient()`), not the selected ward — keep.
