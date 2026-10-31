# Booking settings cleanup — Phase 1 reconnaissance

Date: 2026-10-13  
Branch inspected: `booking-appointment`

This document is reconnaissance only. No application code, schema, or data was changed.

## Executive summary

- The therapist-managed blocked-number feature is larger than the Booking settings card. A number can also be blocked from the booking-request sheet and the patient profile, and the block is enforced at three points spanning public OTP/details/submission and the authenticated patient portal submission path.
- The local `booking_blocklist` migration is applied, the table exists, and it contains **0 rows**. Dropping it locally would delete no records. That does not prove deployed databases are empty; a destructive drop migration could delete real therapist-created block records there.
- The two fake location values are PHP constants passed to the Locations Livewire view and copied into the Alpine create draft by `openCreateLocation()`. They are not loaded from configuration, a seeder, or the database.
- Reminder rendering does not use either fake string as a fallback. Missing reminder address/location renders `Not set` in Settings UI (and the domain reminder resolver has its own neutral location fallback); missing location phone renders `Not set` in Settings UI, while actual sent reminders fall back to the therapist account phone and finally `Contact your clinic`.

## Task A — blocked numbers

### A1. Complete inventory

#### Settings and other therapist UI surfaces

- `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php`
  - Imports `BlockPhoneAction`, `UnblockPhoneAction`, and `IBlocklistRepository`.
  - Public state: `$blockedPhone` and `$blockedNote`.
  - Adds `blocklist` to render data.
  - `addBlockedNumber()` and `removeBlockedNumber()` implement the settings-card operations.
  - Its class comment also names blocked numbers.
- `resources/views/filament/physio/livewire/physio-settings-booking-tab.blade.php`
  - “More options” help copy mentions blocked numbers.
  - Contains the complete “Blocked numbers” card: phone field, note field, “Block a number,” empty state, list, and “Unblock.”
- `app/Filament/Physio/Livewire/BookingRequestsSheet.php` and `resources/views/filament/physio/livewire/booking-requests-sheet.blade.php`
  - Pending-request rows expose “Block this number.”
  - `startBlock()`/`confirmBlock()` collect a note and call `BlockPhoneAction::executeForHash()`.
- `app/Filament/Physio/Livewire/PatientBookingStrikes.php` and `resources/views/filament/physio/livewire/patient-booking-strikes.blade.php`
  - The patient profile’s online-booking card reads current block status and exposes “Block from online booking.”
  - The no-show/strike reset behavior in the same component is independent and should remain unless separately requested.
- `public/css/filament/Physio/Pages/booking-settings.css`
  - Comment at the relevant shared styles says “Time off and blocked numbers.” The selectors in that area are shared/generic, so Phase 2 should remove or rewrite only what becomes unused after the Blade card is removed.

There is no separate Filament resource or standalone blocked-number Livewire component. The Booking settings implementation is part of `PhysioSettingsBookingTab`.

#### Domain model, persistence, actions, and binding

- Model: `app/Domains/Booking/Models/BookingBlocklistEntry.php`
- Factory: `database/factories/BookingBlocklistEntryFactory.php`
- Repository contract: `app/Domains/Booking/Interface/IBlocklistRepository.php`
- Repository implementation: `app/Domains/Booking/Repositories/BlocklistRepository.php`
- Container binding: `app/Domains/Booking/BookingServiceProvider.php`
- Add action: `app/Domains/Booking/Actions/BlockPhoneAction.php`
- Remove action: `app/Domains/Booking/Actions/UnblockPhoneAction.php`
- Original migration: `database/migrations/2026_10_03_000008_create_booking_blocklist_table.php`
- Table name: `booking_blocklist`
  - Columns: `id`, `therapist_id`, `phone_hash`, nullable `note`, nullable `created_by`, nullable `created_at`.
  - Unique index: `booking_blocklist_therapist_phone_unique` on (`therapist_id`, `phone_hash`).
  - The model explicitly sets `$table = 'booking_blocklist'` and disables normal timestamps.

No blocklist seeder exists. The factory is test support only. The demo seeders do not create blocked-number records.

#### Public booking and portal enforcement

There are exactly four runtime `IBlocklistRepository::isBlocked()` callers: three booking-enforcement sites and one therapist UI status read.

1. `app/Domains/Booking/Actions/SubmitBookingDetailsAction.php`
   - Returning public patients are checked after a successful file match.
   - A hit returns `BookingDetailsResult::BLOCKED`.
2. `app/Domains/Booking/Services/BookingOtpService.php`
   - New-patient OTP issuance is stopped before rate limiting/code creation.
   - A hit returns `SendBookingOtpResult::BLOCKED`.
3. `app/Domains/Booking/Actions/CreateBookingRequestAction.php`
   - The final request/direct-confirm transaction path checks after session phone resolution and returning-patient matching.
   - This covers public submissions and `executeForPortal()` authenticated patient submissions.
4. `app/Filament/Physio/Livewire/PatientBookingStrikes.php`
   - This is a UI status read, not a booking rejection, but it is the fourth `isBlocked()` caller and must also be removed.

The first three rejection checks combine blocklist status with the independent no-show strike limit. Removing only the blocklist operand preserves strike-based `BLOCKED` outcomes.

Public presentation of `BLOCKED` is handled by:

- `app/Http/Controllers/PublicSite/BookingPublicController.php` for details and final-submit outcomes.
- `app/Filament/Patient/Pages/BookAppointment.php` for the authenticated patient booking UI.
- `lang/en/booking.php` and `lang/ar/booking.php`, keys `notice.blocked_title` and `notice.blocked_lead`.

Those result constants, controller branches, and translations are **shared with strike-limit blocking**. They are not automatically dead when the therapist blocklist is removed and should remain while strikes remain.

No policy or middleware checks the blocklist. The relevant booking policy (`BookingRequestPolicy`) and public middleware (`BookingPublicPage`) contain no blocked-number logic.

#### Audit integration

- `app/Core/Audit/Support/AuditActionCatalog.php`: registers `booking_blocklist.added` and `.removed`.
- `app/Core/Audit/Support/ActivityLabels.php`: human-readable labels.
- `app/Core/Audit/Presentation/ActivityPresenterRegistry.php`: safe-field declaration and activity sentences.
- `BlockPhoneAction` and `UnblockPhoneAction` write these audit events.

Historical rows already written to the general audit log are real historical data. Removing the feature does not require deleting those rows. Whether their catalog/presentation definitions should remain to keep old activity readable is a Phase 2 scope decision separate from dropping the blocklist table.

#### Other source comments/documentation references

- `config/booking.php` mentions rotating the phone HMAC key invalidating blocklist entries.
- `database/migrations/2026_10_04_000003_make_booking_requests_phone_e164_nullable.php` mentions retained phone hashes being used for strikes and the blocklist.
- `app/Domains/Booking/DTO/CreateBookingRequestResult.php` documents `BLOCKED` as covering both blocklist and strikes.
- `app/Domains/Booking/Support/BookingText.php` mentions blocklist notes, although the helper itself is shared with rejection-note cleaning and is not wholly dead.
- Product/QA/history docs mentioning the feature:
  - `docs/najdi/specs/online-booking-spec.md`
  - `docs/najdi/specs/online-booking-local-qa.md`
  - `docs/najdi/specs/online-booking-staging-qa-checklist.md`
  - `docs/najdi/specs/online-booking-overnight-log.md`
  - `docs/najdi/audits/online-booking-t11-recon.md`

Historical specifications/audits should not be silently rewritten unless approved; current QA checklists/spec claims would otherwise become stale.

#### Pest coverage that directly references the blocklist

- `tests/Feature/Domains/Booking/StrikesAndBlocklistTest.php`
  - Core strike behavior plus block add/remove, validation, scoping, audit, OTP, direct/pending blocking tests. Preserve the strike-only portions when splitting/removing blocklist coverage.
- `tests/Feature/Domains/Booking/StrikesAndBlocklistUiTest.php`
  - Booking settings, request-sheet, and patient-profile block UI plus strike-reset UI. Preserve strike-reset tests.
- `tests/Feature/Domains/Booking/BookingOtpSendTest.php`
- `tests/Feature/Domains/Booking/CreateBookingRequestTest.php`
- `tests/Feature/Domains/Booking/DirectConfirmTest.php`
- `tests/Feature/Domains/Booking/FileNumberFlowTest.php`
- `tests/Feature/Domains/Booking/PatientPortalBookingTest.php`
- `tests/Feature/Domains/Booking/PhoneHasFileTest.php`
- `tests/Feature/Domains/Booking/PublicBookingFlowTest.php`
  - The files above create blocklist entries or assert blocklist-driven rejection. Some also contain independent strike assertions that must remain.
- `tests/Feature/Domains/Booking/BookingSettingsTabTest.php` and `BookingPageStatusTest.php`
  - Assert that “Blocked numbers” is shown.
- `tests/Feature/Domains/Booking/BookingSchemaConstraintTest.php`
  - Asserts the per-therapist/phone unique constraint.
- `tests/Feature/Domains/Booking/BookingModelRelationsTest.php`
  - Includes the blocklist model in relation/factory coverage.
- `tests/Feature/Domains/Booking/BookingMigrationSafetyTest.php`
  - Expects both the original migration name and `booking_blocklist` table.
- `tests/Feature/Domains/Booking/AuditPresentationTest.php`
  - Expects the two blocklist audit actions to have presentation coverage.

No browser-test file, policy test, middleware test, or translation-specific test directly implements the blocklist.

### A2. Local row count and table-handling options

Read-only checks were run inside the existing PHP 8.4 application container because the host PHP 8.3.6 cannot load this repository’s Composer dependencies.

- Migration `2026_10_03_000008_create_booking_blocklist_table`: **Ran**, batch 18.
- `Schema::hasTable('booking_blocklist')`: **true**.
- `DB::table('booking_blocklist')->count()`: **0**.

Therefore a drop against this local database would touch no blocklist rows. It is not safe to generalize that result to staging or production. Any rows there were deliberately created by therapists and count as real user data under the instruction not to modify or delete existing real user data.

Options for approval (no choice made here):

1. **Leave the table in place, remove all runtime/UI code.** Safest for preservation and rollback; leaves an intentionally unused table and the original migration/factory history.
2. **Drop now with a new forward migration.** Produces a clean schema but irreversibly deletes any deployed blocklist records unless deployment first proves every target database has zero rows or the data is archived. This conflicts with the no-real-data-deletion constraint if any environment contains rows.
3. **Archive then drop later.** First remove runtime behavior while retaining the table (or copy rows to a durable archive), verify retention requirements, and only drop in a separately approved later migration. This preserves real data while allowing eventual cleanup.

The original migration should never be edited in place on a deployed application. If dropping is approved, it must be a new migration with an explicit data-safety plan.

### A3. Booking behavior after removal

Static call-site tracing confirms the blocklist can reject a phone only through the three booking enforcement sites listed above. Removing the `IBlocklistRepository` dependency and `isBlocked()` operand from all three makes a formerly blocklisted phone proceed through the normal booking path. The phone can still legitimately be stopped by independent rules: no-show strike limit, invalid phone, OTP/rate limits, pending/upcoming limits, availability, link state, file matching, or other ordinary validation.

The authenticated patient portal reaches the same `CreateBookingRequestAction`, so it is covered by removal there; it does not have a separate hidden blocklist middleware or policy.

For Phase 2, “no leftovers” should be verified by a repository-wide search for:

- `BookingBlocklistEntry`, `IBlocklistRepository`, `BlocklistRepository`
- `BlockPhoneAction`, `UnblockPhoneAction`
- `booking_blocklist`, `blocklist`, `blockedPhone`, `blockedNote`
- UI phrases such as “Blocked numbers,” “Block a number,” “Block this number,” and “Block from online booking”

Shared `BLOCKED` result constants and `booking.notice.blocked_*` translations will remain valid for strike-limit rejection unless the approved scope also removes strikes.

## Task B — location create-modal fake values

### B1. Source of the two strings

A whole-repository exact-string search found both strings only in:

- `app/Filament/Physio/Concerns/ManagesPhysioSettingsLocations.php`
  - `LOCATION_FORM_EXAMPLE_ADDRESS = '123 Hamra Street, Beirut'`
  - `LOCATION_FORM_EXAMPLE_PHONE = '+961 70 111 111'`
  - `getLocationsViewData()` exports them as `locationFormExampleAddress` and `locationFormExamplePhone`.
- `resources/views/filament/physio/livewire/physio-settings-locations-tab.blade.php`
  - Alpine receives those two exported values.
  - `openCreateLocation()` starts with `defaultLocationDraft()` and then overwrites `address` and `phone` with the examples. Because those are draft values, the inputs display them as real editable/submittable values and they can be saved.

They do **not** come from a Filament `->default()`, a Livewire `mount()`/`fill()`, configuration, a seeder, reminder fallback, or saved database values. The server-side `$formLocation` initializer and `resetLocationForm()` are already empty; edit mode correctly reads persisted location data.

The actual form fields are in `resources/views/filament/physio/pages/partials/location-form-fields-alpine.blade.php`. They already use normal HTML placeholders, currently:

- Clinic phone: `+961 70 123 456`
- Address: `Street, building, floor, city`

To meet the requested wording exactly in Phase 2, the fake phone/address examples can be moved to these `placeholder` attributes, while `openCreateLocation()` uses the untouched empty `defaultLocationDraft()`.

### B2. Reminder preview and sent-message fallbacks

Neither `+961 70 111 111` nor `123 Hamra Street, Beirut` is used by reminder preview or message construction.

Settings preview/UI behavior:

- `ManagesPhysioSettingsLocations::reminderLocationLineForUi()` maps the domain’s generic `Clinic location` result to `Not set`.
- `ManagesPhysioSettingsLocations::reminderPhoneLineForUi()` returns `Not set` when phone is empty.
- `ManagesPhysioSettingsReminders::syncPreviewLocationFormFromSelected()` copies actual selected-location values or empty strings when no location exists.
- Its preview formatters likewise show `Not set` for a missing location line or phone.

Actual reminder-message behavior:

- `AppointmentReminderService::formatClinicLocationVariable()` delegates to `IClinicLocationLinkResolver`; it does not use either fake example.
- `AppointmentReminderService::formatClinicContactPhoneVariable()` uses the selected location phone, then the therapist account phone, then `Contact your clinic`.

No fake-string replacement is needed. The appropriate empty-state display is already neutral: `Not set` in Settings previews; for sent reminders, the existing domain fallback (`Clinic location` where applicable) and phone fallback (`therapist phone`, then `Contact your clinic`).

### B3. Similar fake prefills

A search of the Physio Settings form state, create/open handlers, example constants, and Alpine drafts found no other fields that prefill fake/example values in the same way.

Location create defaults are otherwise:

- `name`, `address`, `phone`, `maps_url`, `latitude`, and `longitude`: empty.
- `is_default`: automatically true only when this is the therapist’s first location. That is behavioral state, not fake display data.

Other Settings examples are placeholders rather than submitted values (for example location name, Maps URL, profile currency amount, and the reminders display-name hint). The reminder display-name placeholder is dynamically derived UI guidance and is not written into the field value.

## Proposed Phase 2 verification (not run in Phase 1)

After the approved implementation:

1. Assert a create-location modal opens with all textual draft fields empty and the requested phone/address strings appear only as grey placeholders.
2. Assert edit-location still loads saved values.
3. Add/adjust booking tests proving a phone that would previously have been blocklisted follows the normal public OTP/details/submission and patient-portal paths, while strike-limit blocking still works.
4. Run the repository-wide leftover searches above.
5. Run the full Pest suite twice consecutively and report exact totals for each run, as requested.

## Phase 2 result

Completed on branch `booking-appointment` without staging, committing, pushing, or switching branches.

### Local database handling

The original `2026_10_03_000008_create_booking_blocklist_table` migration was rolled back by invoking only that migration's `down()` method inside a transaction and deleting only its matching row from `migrations`. Final verification: `Schema::hasTable('booking_blocklist')` is false and the matching migration-row count is 0. The table contained 0 rows before removal; no other table or row was modified.

### Files deleted

- `app/Domains/Booking/Actions/BlockPhoneAction.php`
- `app/Domains/Booking/Actions/UnblockPhoneAction.php`
- `app/Domains/Booking/Interface/IBlocklistRepository.php`
- `app/Domains/Booking/Models/BookingBlocklistEntry.php`
- `app/Domains/Booking/Repositories/BlocklistRepository.php`
- `database/factories/BookingBlocklistEntryFactory.php`
- `database/migrations/2026_10_03_000008_create_booking_blocklist_table.php`

### Files renamed and reduced to strike-only coverage

- `tests/Feature/Domains/Booking/StrikesAndBlocklistTest.php` → `tests/Feature/Domains/Booking/StrikesTest.php`
- `tests/Feature/Domains/Booking/StrikesAndBlocklistUiTest.php` → `tests/Feature/Domains/Booking/StrikesUiTest.php`

### Files created

- `tests/Feature/Domains/Booking/BookingNumberEligibilityTest.php`
- `docs/najdi/audits/booking-settings-cleanup.md` (the Phase 1 audit and this result were untracked at the start of Phase 2)

### Files changed

- `.env.example`
- `app/Core/Audit/Presentation/ActivityPresenterRegistry.php`
- `app/Core/Audit/Support/ActivityLabels.php`
- `app/Core/Audit/Support/AuditActionCatalog.php`
- `app/Domains/Booking/Actions/CreateBookingRequestAction.php`
- `app/Domains/Booking/Actions/SubmitBookingDetailsAction.php`
- `app/Domains/Booking/BookingServiceProvider.php`
- `app/Domains/Booking/DTO/CreateBookingRequestResult.php`
- `app/Domains/Booking/Services/BookingOtpService.php`
- `app/Domains/Booking/Support/BookingText.php`
- `app/Filament/Physio/Concerns/ManagesPhysioSettingsLocations.php`
- `app/Filament/Physio/Livewire/BookingRequestsSheet.php`
- `app/Filament/Physio/Livewire/PatientBookingStrikes.php`
- `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php`
- `config/booking.php`
- `database/migrations/2026_10_04_000003_make_booking_requests_phone_e164_nullable.php`
- `docs/najdi/specs/online-booking-local-qa.md`
- `docs/najdi/specs/online-booking-spec.md`
- `docs/najdi/specs/online-booking-staging-qa-checklist.md`
- `public/css/filament/Physio/Pages/booking-settings.css`
- `resources/views/filament/physio/livewire/booking-requests-sheet.blade.php`
- `resources/views/filament/physio/livewire/patient-booking-strikes.blade.php`
- `resources/views/filament/physio/livewire/physio-settings-booking-tab.blade.php`
- `resources/views/filament/physio/livewire/physio-settings-locations-tab.blade.php`
- `resources/views/filament/physio/pages/partials/location-form-fields-alpine.blade.php`
- `tests/Feature/Domains/Booking/AuditPresentationTest.php`
- `tests/Feature/Domains/Booking/BookingMigrationSafetyTest.php`
- `tests/Feature/Domains/Booking/BookingModelRelationsTest.php`
- `tests/Feature/Domains/Booking/BookingOtpSendTest.php`
- `tests/Feature/Domains/Booking/BookingPageStatusTest.php`
- `tests/Feature/Domains/Booking/BookingSchemaConstraintTest.php`
- `tests/Feature/Domains/Booking/BookingSettingsTabTest.php`
- `tests/Feature/Domains/Booking/CreateBookingRequestTest.php`
- `tests/Feature/Domains/Booking/DirectConfirmTest.php`
- `tests/Feature/Domains/Booking/FileNumberFlowTest.php`
- `tests/Feature/Domains/Booking/PatientPortalBookingTest.php`
- `tests/Feature/Domains/Booking/PhoneHasFileTest.php`
- `tests/Feature/Domains/Booking/PublicBookingFlowTest.php`
- `tests/Feature/Filament/Physio/PhysioSettingsTabIslandsTest.php`

No CSS selector in the affected block became unused: the generic selectors are still used by the time-off UI. Only the section comment was corrected.

### Leftover search

The repo-wide search found no runtime blocklist implementation or enforcement reference. Remaining matches are:

- Historical manifests, resume notes, audits, and `online-booking-overnight-log.md`: retained as historical records, including the two areas the task explicitly forbade editing.
- `BookingSettingsTabTest.php`: intentional `assertDontSee` regression assertions proving the removed controls stay absent.
- This audit: the Phase 1 inventory and Phase 2 removal record.
- `location-form-fields-alpine.blade.php` and its test: the requested `123 Hamra Street, Beirut` placeholder.
- `WaitingListFormTest.php`: an unrelated waiting-list phone fixture using `+961 70 111 111`; it is not a Settings default, saved value, or booking fallback.

The only non-historical stale comment found by the first scan was `.env.example`; it was updated from “strikes and blocklist entries” to “strikes.” A repeat scan after that edit found no additional runtime leftovers.

### Verification

- Targeted booking/settings suite: 151 passed, 0 failed, 0 skipped (702 assertions).
- Full Pest run 1: 2,995 passed, 0 failed, 6 skipped (16,212 assertions), 165.94 seconds.
- Full Pest run 2: 2,995 passed, 0 failed, 6 skipped (16,212 assertions), 171.59 seconds.
- Both full runs used four parallel processes and ran the complete Unit and Feature test suites.

