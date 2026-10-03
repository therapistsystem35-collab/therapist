# Online Booking T2 recon (Booking tab, Physio Settings)

Date: 2026-10-03. Branch: booking-appointment. Read only findings before the build.

1. `Settings.php` is a thin Filament Page. `settingsTabFromSection()` maps `?section=` to `$activeTab`; unknown values fall back to `profile`. Tabs are a `$tabs` array in `settings.blade.php`, switched client side by Alpine (`activeTab`), each panel a `x-show` div wrapping one `@livewire(...)` component.
2. The "appointment" tab is two Livewire components (`PhysioSettingsRemindersTab`, `PhysioSettingsLocationsTab`), each a `final class` that uses shared concern traits (`ManagesPhysioSettings*`, `InteractsWithPhysioSettingsSupport`) and aborts 403 unless `isPhysioTherapist()`.
3. Save feedback pattern: Filament `Notification::make()->title()->success()/danger()->send()`; validation failures go through `notifySettingsValidationFailure()`. Reminder saves use an Alpine confirm modal before calling the Livewire method.
4. Styling: page CSS file `public/css/filament/Physio/Pages/settings.css` pushed via `@push('styles')`, plus tab-prefixed classes (`tm-settings-*`, `appt-settings-*`). The Booking tab gets its own `bkset-` prefixed CSS file so Settings css is not bloated.
5. `AuditActionCatalog` and `ActivityPresenterRegistry` DO exist on this branch (`app/Core/Audit/...`). A test asserts the registry equals `AuditActionCatalog::all()` and that each headline has no snake_case or ids, so the five booking actions are registered in the catalog, `ActivityLabels` and the headline match.
6. `AuditLogService::log()` already takes `?AuditActorType`, so T1's plumbing is usable as is. `AuditActorType::Therapist` exists.
7. Booking domain has models, enums, factories and an empty `BookingServiceProvider::register()`. No repositories, Actions or DTOs yet. `BookingSettings` has no lazy creation, so `BookingSettingsRepository` owns that.
8. `therapist_locations` keys on `therapist_profile_id` and is soft deleted; booking tables key on `users.id`. Ownership check goes through `user->therapistProfile->locations()` (soft delete scope applies automatically), per spec 5.4.6.
9. `config('booking.enabled')` already exists (env `BOOKING_ENABLED`, default false). `.env` has `BOOKING_ENABLED=false`; it will be set to true locally (`.env` is not committed).
10. Test DB `therapist_testing_booking` exists. Tests run inside `myproject-app-1` via `php artisan test` (see memory: full-suite invocation).
11. Discrepancy, not blocking: the spec and task cite `docs/najdi/audits/online-booking-recon.md` (T0 recon, "section 7.3 / 3"), but that file is not in the repo on this branch. The spec itself carries every rule needed (sections 2, 4, 5, 16, 17, 21), so the build follows the spec. Flagged in the report.
12. Spec section 24 still says work happens on `feature/online-booking`; updated in this task per instructions, with changelog item 15.
13. Untracked `docs/najdi/audits/admin-analytics-page-audit.md` was present before the task and is unrelated; left untouched (user approved continuing).
14. Nothing found contradicts the spec, so the build proceeds.
