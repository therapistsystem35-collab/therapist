# Follow-up items — Devices / Phone+Nationality / Save-bug cleanup

Date: 2026-07-25  
Source: dead-code cleanup Phase 1 audit (post Devices, Phone/Nationality, Silent-save-failure threads).  
Status: logged only — **do not treat as fixed** by the cleanup that landed the same day.

---

## 1. PhoneDisplayFormatter gaps (read-back)

`@phoneDisplay` / `PhoneDisplayFormatter` was applied to the main inventory sites, but these still echo raw E.164 (or unformatted presenter values):

| Site | Location |
|---|---|
| Admin patient-detail view mode | `resources/views/filament/admin/pages/patient-detail.blade.php` — `{{ $patient['phone'] ?? '—' }}` |
| Portal activation guardian phone | `resources/views/filament/shared/patient-portal-activation-section.blade.php` — `{{ $portalActivation->guardianPhone }}` |
| Admin add-patient search results | `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` — `{{ $result['phone'] }}` |
| Admin contact submission modal | `resources/views/filament/admin/pages/partials/view-contact-submission-modal.blade.php` — `{{ $viewingSubmission['phone'] }}` |
| Admin patients export | `app/Domains/Patients/Exports/AdminPatientsExport.php` |
| Contact submission row presenter | `app/Domains/Contact/Support/ContactSubmissionRowPresenter.php` |

**Intent:** format Lebanon E.164 for display; keep compact E.164 in storage.

---

## 2. Therapist create form — client Lebanon-8 gap

`public/js/filament/Therapist/therapist-create-form.js` still validates phones with a raw E.164 regex only (`PHONE_PATTERN`). Server-side `PhoneNumberRules` enforces exactly 8 subscriber digits for `+961`. Client can accept invalid Lebanon lengths that the server will reject.

---

## 3. `flag-searchable-select.js` `syncWire()` vs morph-storm fix

During the silent-save fix, `lebanon-phone-input.js` was patched to `wire.set(prop, clean, false)` so Livewire deferred fields were not remorphed away by live phone sync storms.

The replacement widget’s `syncWire()` in `public/js/shared/flag-searchable-select.js` calls `wire.set(model, value)` **without** `live = false`. Scoped tests currently pass, but that does not prove section saves under the new Alpine phone widget are immune to the same morph/deferred-field race.

**Needs:** targeted verification (browser or Livewire feature coverage) that Activities / Clinical Note / Referral / Insurance section saves still persist sibling deferred fields when phone widgets sync.
