# Online Booking T6 Part A manifest (v1.2 cleanup)

Every file Part A created, modified or deleted. Stage by these explicit paths. No other file belongs to Part A.

## Created (1)
- `database/migrations/2026_10_04_000001_booking_v12_schema_delta.php`

## Deleted (1)
- `app/Domains/Booking/Enums/ApprovalMode.php`

## Modified, application code (7)
- `app/Core/Audit/Presentation/ActivityPresenterRegistry.php`
- `app/Domains/Booking/Actions/UpdateBookingSettingsAction.php`
- `app/Domains/Booking/DTO/UpdateBookingSettingsData.php`
- `app/Domains/Booking/Models/BookingRequest.php`
- `app/Domains/Booking/Models/BookingSettings.php`
- `app/Domains/Booking/Repositories/BookingSettingsRepository.php`
- `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php`

## Modified, view (1)
- `resources/views/filament/physio/livewire/physio-settings-booking-tab.blade.php`

## Modified, factories (2)
- `database/factories/BookingRequestFactory.php`
- `database/factories/BookingSettingsFactory.php`

## Modified, tests (4)
- `tests/Feature/Domains/Booking/BookingMigrationSafetyTest.php`
- `tests/Feature/Domains/Booking/BookingRequestEncryptionTest.php`
- `tests/Feature/Domains/Booking/BookingSettingsActionsTest.php`
- `tests/Feature/Domains/Booking/BookingSettingsTabTest.php`

## Modified, docs (7)
- `docs/najdi/specs/online-booking-spec.md` (v1.2.1 text fixes only)
- `docs/najdi/specs/online-booking-t1-manifest.md`
- `docs/najdi/specs/online-booking-t2-manifest.md`
- `docs/najdi/specs/online-booking-t3-manifest.md`
- `docs/najdi/specs/online-booking-t4-manifest.md`
- `docs/najdi/audits/online-booking-t2-recon.md`
- `docs/najdi/specs/online-booking-t6a-manifest.md` (this file, created)

## Not part of Part A
- No analytics migrations were found in this tree, so there is nothing to keep out. The migration is named `2026_10_04_000001` to avoid any collision with them.
- `docs/najdi/audits/online-booking-status-audit.md` and `online-booking-t6-recon.md` are already committed and were not changed in this step.
