# Phone display and live input spacing — Phase 1 recon

**Date:** 2026-09-12  
**Scope:** Rendering and typing UX only. No changes to stored values, normalization, validation, or WhatsApp routing addresses.  
**Mode:** Read only. Phase 2 waits on review of this document.

---

## 1. Summary

`PhoneDisplayFormatter` (via `@phoneDisplay`) already spaces **compact Lebanon E.164** (`+961` plus 6–8 subscriber digits) as `+961 XX XXX XXX`. Everything else is trimmed passthrough, including compact international E.164, 8-digit Lebanese local without a plus prefix, and arbitrary contact strings.

The highest impact gap is **patient-facing WhatsApp appointment reminders**: template variables `{{5}}` (private/home) and `{{6}}` (clinic) are filled with **raw stored** location or therapist phone strings in `AppointmentReminderService::formatClinicContactPhoneVariable()`, so patients often read unspaced values such as `+96181995999` inside the message text.

Live inputs share `public/js/shared/flag-searchable-select.js` through `<x-phone-country-input>` and `<x-phone-country-input-static>`. The visible local field keeps **digits only** while typing; Lebanese leading zero is padded on **blur** only. Placeholders suggest spacing (`81 234 567`) but no live grouping runs.

Physio **Settings** mirrors the same raw phone in the location card (“Phone in reminder”), the reminder preview bubble (`previewPhone()`), and the code path that builds real Twilio variables.

---

## 2. Display surface inventory

**Legend:** Spaced = matches Lebanon E.164 spacing when stored as compact `+961…`. Passthrough = shown as stored (often unspaced). Formatter = `PhoneDisplayFormatter` or `@phoneDisplay`.

| # | Surface | File (approx.) | Mechanism | Current behavior |
|---|---------|----------------|-----------|------------------|
| **Admin panel** |
| A1 | Patient list table | `resources/views/filament/admin/pages/patients.blade.php` ~379 | `@phoneDisplay` | Spaced for LB E.164 |
| A2 | Patient list mobile cards | same ~487 | `@phoneDisplay` | Spaced for LB E.164 |
| A3 | Patient detail view mode | `patient-detail.blade.php` ~281 | Raw `{{ $patient['phone'] }}` | Passthrough |
| A4 | Patient detail edit | same ~157 | `<x-phone-country-input>` | Local digits unspaced while editing |
| A5 | Add patient search results | `admin/.../add-patient-modal.blade.php` ~539 | Raw `{{ $result['phone'] }}` | Passthrough |
| A6 | Add patient create summary | same ~612–646 | Raw `$summaryPhone` | Passthrough (often E.164 from hidden field) |
| A7 | Add patient Alpine search rows | same ~199 | `row.phone` in JS | Passthrough |
| A8 | Therapist list | `admin/TherapistPage/therapists.blade.php` ~301 | `@phoneDisplay` | Spaced for LB E.164 |
| A9 | Therapist detail | `therapist-details.blade.php` ~534 | `PhoneDisplayFormatter::format()` | Spaced for LB E.164 |
| A10 | Admin users list | `admin/pages/admins.blade.php` ~183 | Raw `{{ $admin->phone }}` | Passthrough |
| A11 | Admin profile phone (form) | `admin/pages/settings.blade.php` ~198–205 | Plain `type="tel"` `wire:model` | Passthrough while typing/display |
| A12 | Create admin modal | `create-admin-modal.blade.php` ~109–118 | Plain `tel` | Passthrough |
| A13 | Edit admin modal | `admin-edit-form-fields-alpine.blade.php` ~97–107 | Plain `tel` `x-model` | Passthrough |
| A14 | Contact submission detail modal | `view-contact-submission-modal.blade.php` ~36 | Presenter string raw | Passthrough |
| A15 | Contact submissions table | `contact-submissions.blade.php` | Name/enquiry only in table | Phone not shown in list |
| A16 | Broadcast user suggestions | `broadcast-notification-modal.blade.php` ~146 | Raw `$suggestion['phone']` | Passthrough |
| A17 | Whish payer phone | `whish-pay.blade.php` ~148 | Raw (exempt per product decision) | Passthrough |
| A18 | Patients CSV export | `AdminPatientsExport.php` ~131 | Raw `$user->phone` | Passthrough |
| **Physio panel** |
| P1 | Patient list | `physio/pages/patients.blade.php` ~428, ~504 | `@phoneDisplay` | Spaced for LB E.164 |
| P2 | Add patient (same patterns as A5–A7) | `physio/.../add-patient-modal.blade.php` | Raw / summary | Passthrough |
| P3 | Patient summary header phone | `patient-info-summary.blade.php` ~113 | `@phoneDisplay` + compact `tel:` href | Label spaced for LB E.164 |
| P4 | Family tel in emergency row | same ~165 | `@phoneDisplay` | Spaced for LB E.164 |
| P5 | Portal identity readonly | `_portal-identity-fields.blade.php` ~188 | `@phoneDisplay` in readonly input | Spaced for LB E.164 |
| P6 | Portal identity edit | same ~181 | `<x-phone-country-input>` | Local unspaced while typing |
| P7 | Family / insurance / work profile | `_portal-identity-fields`, `subjective-info.blade.php` | `<x-phone-country-input>` | Local unspaced while typing |
| P8 | Guardian section | `patient-guardian-details-section.blade.php` ~58 | `@phoneDisplay` | Spaced for LB E.164 |
| P9 | Portal activation guardian hint | `patient-portal-activation-section.blade.php` ~54 | Raw `$portalActivation->guardianPhone` | Passthrough |
| P10 | Settings profile phone | `physio/pages/settings.blade.php` ~442 | `<x-phone-country-input blur>` | Local unspaced while typing |
| P11 | Location card “Phone in reminder” | same ~746–747 | `reminderPhoneLineForUi()` → raw `$location->phone` | **Passthrough (confirmed gap)** |
| P12 | Location card “Phone” | same ~756 | Raw `$location->phone` | Passthrough |
| P13 | Reminder WhatsApp preview bubble | `appointment-reminder-preview.blade.php` ~36, ~58 + Alpine `previewPhone()` | `$previewReminderPhoneLine` (from same UI helper) | Passthrough (mirrors send text) |
| P14 | Appointment detail modal | `appointment-detail-modal.blade.php` ~94–101 | `phoneDisplay` from payload; `tel:` uses raw `phone` | Label spaced for LB E.164 |
| P15 | Appointment day print | `day-print.blade.php` ~66 | `PhoneDisplayFormatter` | Spaced for LB E.164 |
| P16 | Appointments toolbar dropdown | `appointments.blade.php` ~613–615 | `x-text="result.phone"` | Passthrough |
| P17 | Appointment form patient picker | `appointment-form-modal.blade.php` ~86–88 | `x-text="result.phone"` | Passthrough |
| **Patient portal** |
| R1 | Profile phone input | `patient/pages/profile.blade.php` ~205 | `<x-phone-country-input>` | Local unspaced while typing |
| R2 | Phone transfer confirm | same ~465–467 | `@phoneDisplay` | Spaced for LB E.164 |
| R3 | Therapist detail call link | `therapist-detail.blade.php` ~21–52 | `PhoneDisplayFormatter` for label | Spaced for LB E.164 |
| R4 | Reports therapist phone | `reports.blade.php` ~145 | `@phoneDisplay` | Spaced for LB E.164 |
| **Public site** |
| S1 | Contact form phone | `public/contact.blade.php` | `<x-phone-country-input-static>` | Local unspaced while typing |
| S2 | Waiting list phone | `waiting-list-section.blade.php` | `<x-phone-country-input-static>` | Local unspaced while typing |
| **Shared / exports / mail** |
| E1 | Patient record PDF | `exports/patient-record.blade.php` | `@phoneDisplay` on identity + contact phones | Spaced for LB E.164 only |
| E2 | Case report PDFs | `case-report.blade.php`, `therapist-export-case-report.blade.php` | `@phoneDisplay` on identity | Spaced for LB E.164 only |
| E3 | Contact notification email | `mail/contact-form-received*.blade.php` | `@phoneDisplay` | Spaced for LB E.164 only |
| E4 | Contact CSV export | `ExportContactSubmissionsAction.php` ~40 | Raw submission phone | Passthrough |

**Not phone display (ignore for spacing):** CSS class names like `appt-phone-only`, stat labels “Remaining this week”, encrypted id fields, etc.

**Data feeding display:** Search and appointment pickers expose `(string) $user->phone` from `PatientSearchService::buildResultPayload()` and `Appointments.php` patient arrays without formatting.

---

## 3. Outbound message content inventory (phone as readable text)

This section covers numbers embedded in **message body / template variables**, not the `to` address passed to Twilio.

| Message type | Delivery `to` | Phone inside patient-readable content? | Source | Current formatting |
|--------------|---------------|----------------------------------------|--------|-------------------|
| Appointment reminder (clinic) | Recipient E.164 | **Yes** — Twilio `{{6}}` | `formatClinicContactPhoneVariable()` → location `phone`, else therapist `users.phone`, else literal fallback | **Raw stored string** |
| Appointment reminder (private/home) | Recipient E.164 | **Yes** — Twilio `{{5}}` | Same helper when `location_type !== Clinic` | **Raw stored string** |
| Physio reminder preview (UI only) | N/A | **Yes** — preview copy | `Settings::reminderPhoneLineForUi()` → `$location->phone` | Raw (matches send intent today) |
| Patient portal activation | Recipient phone | **No** in template — `ActivationWhatsAppVariables` only `{{1}}` token | `NotificationDispatcher` / therapist activation actions | N/A |
| Password reset OTP | WhatsApp address | **No** — `{{1}}` is OTP digits only | `DispatchPasswordResetOtpJob` | N/A |
| Account lockout | WhatsApp address | **No** — static sentence, empty variables | `DispatchAccountLockoutNotificationJob` | N/A |
| Login ready | WhatsApp address | **No** — `{{1}}` is login URL | `SendLoginReadyMessageAction` | N/A |
| Subscription expiry | WhatsApp address | **No** — `{{1}}` therapist display name | `SubscriptionExpiryWhatsAppSenderService` | N/A |

**Implementation references**

* Send path: `app/Domains/Appointments/Services/AppointmentReminderService.php` — `buildReminderVariables()` assigns `formatClinicContactPhoneVariable()` to key `5` (private) or `6` (clinic).
* Helper returns trimmed stored phone with no formatter: lines ~883–901.
* Template layout documented in `resources/views/components/appointment-reminder-preview.blade.php` (English/Arabic “call …” lines use `previewPhone()`).

**Phase 2 note:** Apply `PhoneDisplayFormatter` (or shared helper) only when building content variables `5`/`6` and when populating `reminderPhoneLineForUi` / preview entangle. Do **not** change `$recipient->phone` or `MessageData->to`.

**Risk flag:** If a stored location phone is not parseable as E.164 or Lebanese (free text, extension words), formatter should passthrough trimmed text rather than invent digits. Formatter today is numeric pattern based; exotic strings stay as-is.

---

## 4. Live input inventory

| # | Input | Component | Live grouping while typing | Other formatting |
|---|-------|-----------|----------------------------|------------------|
| I1 | Admin add patient phone / guardian | `<x-phone-country-input>` | **No** — digits only in `onLocalInput` | LB pad leading 0 on blur; hidden E.164 via `e164` getter |
| I2 | Physio add patient phone / guardian | same | **No** | same |
| I3 | Admin patient detail edit phone | same | **No** | same |
| I4 | Admin/physio therapist create/edit | same (edit uses `blur`) | **No** | same |
| I5 | Physio settings profile | same + `blur` | **No** (confirmed gap) | same |
| I6 | Physio profile identity + contact phones | same | **No** | same |
| I7 | Patient portal profile | same | **No** | same |
| I8 | Portal activation send phone | same | **No** | same |
| I9 | Public contact + waiting list | `<x-phone-country-input-static>` | **No** | Static init mirrors Alpine logic in `initStaticPhoneInput` |
| I10 | Admin system settings profile | Plain `tel` ~205 | **No** | maxlength 20 |
| I11 | Admin create / edit admin | Plain `tel` | **No** | HTML `pattern` E.164 |
| I12 | Physio location modal “Clinic phone” | Plain `tel` Alpine `locationDraft.phone` ~23–29 | **No** | maxlength 40; placeholder shows spaced example |

**Shared implementation:** `public/js/shared/flag-searchable-select.js`

* `phoneCountryInput.onLocalInput`: strip non-digits, clamp length, sync hidden E.164.
* `padLebanonLocalDisplay`: runs on blur (and init for LB), not on each keystroke.
* No space insertion functions exist today.

**Submission contract (must stay in Phase 2):** Hidden input / `wire:model` continues to receive compact E.164 from `e164` / `e164For()`; mask affects visible local input only.

---

## 5. Intended grouping patterns (for Phase 2 design)

| Shape | Example stored | Recommended display / live local mask |
|-------|----------------|--------------------------------------|
| Lebanon E.164 compact | `+96181995013` | `+961 81 995 013` (2 + 3 + 3 after country code) — **already implemented for display** |
| Lebanon 8-digit local (national) | `03123456` or `81995013` in country picker local field | `03 123 456` or `81 995 013` — **xx xxx xxx** |
| Lebanon 7-digit NSN (after +961, code still supports; production reported 0 legacy rows) | `+9613720545` → national `03 720 545` | **xx xxx xx** or **xx xxxx** (2 + 3 + 2 on subscriber) — align with existing formatter split for 7-digit `+961` subscriber |
| International E.164 | `+447911123456` | **Single universal algorithm** for this pass: keep `+` and country calling code, then group remaining NSN in blocks of 3 from the left, last block 2–4 digits (ITU max 15 digits total). Per-country lib grouping is out of scope unless Phase 2 review asks for it. |

**Display vs dial links:** Keep `href="tel:…"` and Twilio routing on **compact** digits (no spaces). Spacing applies to visible labels, message variables, and typed local fields only.

**Whish / location exempt:** Product decision exempts location and Whish from validation overhaul; this spacing pass should still **display** location phone consistently in UI and reminders, without changing stored `therapist_locations.phone`.

---

## 6. Proposed single behaviors (Phase 2 target)

### 6.1 Display formatter (extend `PhoneDisplayFormatter`)

One method, e.g. `format(?string $phone, string $empty = '')`:

1. Trim; return `$empty` if blank.
2. If compact `+961` + 6–8 digits: existing `+961 XX XXX XXX` logic (covers 7- and 8-digit NSN).
3. If compact `+` international (non-Lebanon): `+CC` + space + 3-3-3… grouping on rest.
4. If 7–8 digit all-numeric local (no leading `+`): apply **xx xxx xxx** (8-digit) or **xx xxx xx** (7-digit) only. **Never invent** a `+` or country code; bare locals stay national grouping. Values stored with `+961…` continue to display as resolved international Lebanon (`+961` + spaced NSN).
5. Else: trimmed passthrough (safety for odd contact strings).

Wire via existing `@phoneDisplay` directive so all Blade call sites pick up behavior without per-page edits beyond sites that bypass the directive today.

**Priority call sites to wire in Phase 2:** §2 rows marked passthrough (especially A3, A5–A7, A10, A14, P9, P11–P13, P16–P17, A18, E4), plus `reminderPhoneLineForUi()` and `formatClinicContactPhoneVariable()` for WhatsApp text.

### 6.2 Live input mask (extend `flag-searchable-select.js`)

One pair of functions used by Livewire and static components:

* `formatLocalDisplay(iso, digits)` — insert spaces while typing.
* `parseLocalDisplay(value)` — strip spaces before digit logic (already mostly `\D` strip).

Apply in `onLocalInput` / static `input` listener after digit extraction, before clamping. On blur, keep existing LB leading-zero pad, then re-run display formatter.

Replace plain `tel` inputs (I10–I12) with `<x-phone-country-input>` **or** call the same JS formatters from a thin wrapper so admin settings and location phone match physio profile behavior.

---

## 7. Surfaces safe to reformat vs flag

| Safe (numeric phone strings) | Flag before formatting |
|------------------------------|-------------------------|
| `users.phone`, patient contact phones, `therapist_locations.phone` when numeric E.164 or LB local | Free-text location phone with extensions (“ext 22”) |
| Twilio reminder variables built from those columns | Whish `payer_phone` (exempt; optional display-only format) |
| Contact submission phone when regex-valid | Malformed public contact strings stored before normalization (future write path) |

---

## 8. Phase 2 verification checklist (from task brief)

When implementing, manually verify spacing on: admin and physio patient lists; patient profile/detail (all panels); physio settings profile + location card + reminder preview; admin settings profile; appointment detail modal; test WhatsApp reminder body text; public contact and waiting list inputs; Lebanese with leading 0 and one international number.

Automated: full Pest suite, two consecutive identical runs.

---

## 9. Stop gate (resolved)

Review complete. Locked for Phase 2:

- International: `+CC` then 3-3-3 on NSN remainder.
- Lebanese 7-digit NSN: **xx xxx xx** (2+3+2).
- Bare local (no `+`): national grouping only — **no invented `+961`**.

---

*Phase 1 recon. Phase 2 display spacing implemented per §6–§8.*
