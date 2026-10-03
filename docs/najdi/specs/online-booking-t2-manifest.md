# Online Booking T2 manifest

Every file T2 created or modified. No file was deleted. Nothing is committed.
SHARED = a file the Admin Analytics work also changed. Checked against `git status` on 2026-10-03: none of the T2 files overlap, so nothing is marked SHARED.

Not mine, same tree (Admin Analytics, do not stage with T2): everything under `app/Domains/Analytics/`, `app/Filament/Admin/`, `app/Providers/AnalyticsServiceProvider.php`, `routes/console.php`, `app/Console/Commands/CaptureAdminAnalyticsDailySnapshotCommand.php`, `app/Http/Controllers/Exports/AdminExportController.php`, `app/Domains/Exports/Actions/GenerateAdminExportAction.php`, analytics views/CSS/tests, `docs/najdi/audits/admin-analytics-page-audit.md`, and migrations `2026_10_03_000011_create_admin_analytics_daily_snapshots_table.php` and `2026_10_03_000012_add_admin_analytics_step_one_indexes.php`.
Heads-up: that `000011` shares its number with T1's `000011_add_actor_type_to_audit_logs_table.php`. Names differ so it works, but order is by full filename.

## Modified (7)
- `app/Core/Audit/Presentation/ActivityPresenterRegistry.php`
- `app/Core/Audit/Support/ActivityLabels.php`
- `app/Core/Audit/Support/AuditActionCatalog.php`
- `app/Domains/Booking/BookingServiceProvider.php`
- `app/Filament/Physio/Pages/Settings.php`
- `resources/views/filament/physio/pages/settings.blade.php`
- `docs/najdi/specs/online-booking-spec.md` (section 24, changelog 15)

## Created
Booking domain, `app/Domains/Booking/`:
- `Actions/`: UpdateBookingSettingsAction, SaveLocationSettingsAction, SaveWorkingHoursAction, CreateBookingBlockAction, DeleteBookingBlockAction, ChangeBookingSlugAction, ResetBookingLinkAction
- `DTO/`: UpdateBookingSettingsData, CreateBookingBlockData
- `Interface/`: IBookingSettingsRepository, ILocationSettingsRepository, IWorkingHoursRepository, IBookingBlockRepository, IBookingSlugRepository
- `Repositories/`: BookingSettingsRepository, LocationSettingsRepository, WorkingHoursRepository, BookingBlockRepository, BookingSlugRepository
- `Services/`: BookingSlugService, BookingLocationGuard, BookingBlockValidator, BookingBlockImpactService, BookingSetupService
- `Support/`: ResolvesBookingTherapist, WritesBookingAudit, BookingLinkBuilder

UI:
- `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php`
- `resources/views/filament/physio/livewire/physio-settings-booking-tab.blade.php`
- `public/css/filament/Physio/Pages/booking-settings.css`

Tests, `tests/Feature/Domains/Booking/`:
- `BookingSettingsActionsTest.php`, `BookingSlugActionsTest.php`, `BookingHoursAndBlocksTest.php`, `BookingSettingsTabTest.php`
- `Support/BookingSetupTestHelpers.php`

Docs:
- `docs/najdi/audits/online-booking-t2-recon.md`
- `docs/najdi/specs/online-booking-t2-manifest.md` (this file)

Local only, gitignored: `.env` has `BOOKING_ENABLED=true`.
