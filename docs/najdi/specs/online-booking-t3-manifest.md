# Online Booking T3 manifest (availability engine)

Every file T3 created or modified. No file was deleted. Nothing is committed.
SHARED = also changed by uncommitted T2 or Admin Analytics work in the same tree.

## Modified (3)
- `app/Domains/Booking/BookingServiceProvider.php` — **SHARED (T2)**. T3 adds two bindings: `IBookingOccupancyRepository`, `IAvailabilityService`.
- `tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php` — one key, comment "booking T3":
  `Booking|App\Domains\Appointments\Interface\Services\IAppointmentClock|Booking/Services/AvailabilityService.php`
- `tests/Feature/Domains/Booking/BookingMigrationSafetyTest.php` — T1 test, review fix: rolls back the T1 migrations by name instead of `--step`, so newer unrelated migrations cannot break it.

## Created
Booking domain, `app/Domains/Booking/`:
- `Interface/Services/IAvailabilityService.php`
- `Interface/IBookingOccupancyRepository.php`
- `Services/AvailabilityService.php`
- `Repositories/BookingOccupancyRepository.php`
- `DTO/SlotQueryData.php`, `DTO/SlotData.php`
- `Support/AvailabilityContext.php`, `Support/AvailabilityDiagnostics.php`

Console:
- `app/Console/Commands/BookingSlotsCommand.php` (`booking:slots`, refuses production)

Tests, `tests/Feature/Domains/Booking/`:
- `AvailabilityRulesTest.php`, `AvailabilityTimeTest.php`, `AvailabilityContractTest.php`
- `Support/AvailabilityTestHelpers.php`

Docs:
- `docs/najdi/specs/online-booking-t3-manifest.md` (this file)

## Review fixes (after approval)
- `migrate:rollback --step` replaced by a by-name rollback in `BookingMigrationSafetyTest.php` (all three call sites; no other booking test used `--step`).
- `AvailabilityService` skips a candidate whose [start, end + buffer] crosses a DST change (offset at start differs from offset at end). New diagnose reason `dst_transition`.

## Not touched
No T2 file other than the provider. No analytics file. No migration, model or enum.
