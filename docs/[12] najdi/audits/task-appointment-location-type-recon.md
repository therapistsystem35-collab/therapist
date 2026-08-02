# Recon — Appointment Location Type (Clinic / Private)

**Date:** 2026-07-27
**Author:** Claude (Phase 1 recon, read-only — no code changes made)
**Status:** Awaiting Najdi's approval to proceed to Phase 2

---

## 1. Current Appointments domain structure

`app/Domains/Appointments/` (strict DDD, matches CLAUDE.md conventions elsewhere in the repo):

| Layer | File | Notes |
|---|---|---|
| Enums | `Enums/AppointmentType.php`, `Enums/AppointmentStatus.php` | Backed string enums, `label()`, `values()`, `options()` |
| DTO | `DTO/CreateAppointmentData.php`, `DTO/UpdateAppointmentData.php` | `readonly class`, constructor-promoted properties |
| Model | `Models/AppointmentSchedule.php` | table `appointment_schedules`; casts `type`/`status` to enums |
| Interface | `Interface/Repositories/IAppointmentRepository.php`, `Interface/Services/IAppointmentService.php` | |
| Repository | `Repositories/AppointmentRepository.php` | Pure Eloquent, no business logic |
| Service | `Services/AppointmentService.php` | All business logic — ownership checks, status-transition guards, auto-close scheduling, reminder side-effects |
| Support | `Support/AppointmentFieldGuard.php` | Static validation helpers, throws `InvalidAppointmentDataException` |
| Actions | `Actions/CreateAppointmentAction.php`, `Actions/RescheduleAppointmentAction.php` (+ Cancel/Complete/Delete/MarkNoShow/RescheduleToScheduled/ExportAppointments\*PdfAction/SendAppointmentReminderAction) | Thin — `execute()` delegates straight to the service |

Migrations:
- `2026_04_29_000033_create_appointment_schedules_table.php` — creates the table. `type` and `status` are both plain `string()` columns (no DB-level enum) — **the enum constraint lives entirely in PHP** (the `AppointmentType`/`AppointmentStatus` casts + `values()`/`options()` for validation). This is the pattern to follow for `location_type`: a `string()` column, not a native DB enum.
- `2026_07_22_000001_add_reminder_state_to_appointment_schedules_table.php` — additive column migration, good template for the new `location_type` migration.

## 2. `AppointmentType` enum — pattern reference

`app/Domains/Appointments/Enums/AppointmentType.php`:
```php
enum AppointmentType: string
{
    case Initial = 'initial';
    case FollowUp = 'followup';
    case ReAssessment = 'reassessment';
    case Discharge = 'discharge';

    public function label(): string { /* match() */ }
    public static function values(): array { return array_column(self::cases(), 'value'); }
    public static function options(): array { /* [value => label] */ }
}
```
`AppointmentLocationType` should mirror this exactly: `case Clinic = 'clinic'; case Private = 'private';` with `label()`, `values()`, `options()`.

The `AppointmentSchedule` model casts `type` via `protected function casts(): array` — `location_type` would be added the same way (`'location_type' => AppointmentLocationType::class`).

Flow of `type` end-to-end (the exact path `location_type` needs to follow):
1. `CreateAppointmentData` / `UpdateAppointmentData` constructor property, typed as the enum.
2. `AppointmentService::create()` / `update()` passes `$data->type->value` into the repository array.
3. `AppointmentRepository::create()` / `update()` — plain array pass-through, no special handling.
4. Blade: `\App\Domains\Appointments\Enums\AppointmentType::cases()` looped to render the toggle buttons; `wire:click="$set('newType', '{{ $case->value }}')"` (calendar-page modal) / `'bookingType'` (patient-profile modal).
5. Calendar event: `'type' => $appt->type->value` in `extendedProps`, plus a `appt-fc-event-type--{value}` className (currently unused by any CSS rule — grepped, no matches — so it's dead scaffolding today, not a color hook).
6. Detail modal: `$typeClass = match($detail->type) { ... }` computed in the blade `@php` block, rendered as `<span class="d-type-badge {{ $typeClass }}">`.

## 3. Booking modal entry points — both need the field

Two distinct blade partials, confirmed both are live entry points:

- **`resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php`** — calendar page, used for both create (`$isEditing = false`) and edit (`$isEditing = true`). Backing Livewire component: `app/Filament/Physio/Pages/Appointments.php` (properties `newType`, `newDate`, etc.).
- **`resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php`** — patient-profile inline booking (create-only, patient pre-filled). Backing component: `app/Filament/Physio/Patients/Pages/PatientProfile.php` (properties `bookingType`, `bookingDate`, etc.).

Both render an identical `tm-type-grid tm-type-grid--quad` 2×2 button grid for `AppointmentType`, each button `wire:click="$set('newType'|'bookingType', '{value}')"` with `is-selected` class toggling. **Both need the new segmented toggle** — the recon confirms the patient-profile modal is not a stripped-down variant that skips fields like this; it has its own full type selector, so it should get its own `location_type` toggle and its own Livewire property (`bookingLocationType`, mirroring `bookingType`).

Note: the requested UI is a **two-option segmented toggle** (pill/switch, single active state), not the existing 2×2 `tm-type-grid--quad` grid used for the 4-option `type` field. This is a new, smaller component — closer to the existing AM/PM toggle already in both modals (`tm-type-grid` with `grid-template-columns: 1fr 1fr` inside `.tm-time-row`, using `tm-choice-btn`/`is-selected`). That AM/PM toggle is the closer visual precedent for a 2-option segmented control than the 4-option grid is.

## 4. FullCalendar event rendering & color assignment

- JS: `resources/js/filament/appointments-calendar.js` is minimal (17 lines) — it just exposes FullCalendar plugin references on `window.FullCalendarLib` and dispatches a ready event. The actual calendar boot/config (event fetch, `eventClick`, etc.) lives inline in `resources/views/filament/physio/pages/appointments.blade.php` (search `eventClick:` around line 637).
- Server-side event mapping: `App\Filament\Physio\Pages\Appointments::mapAppointmentToCalendarEvent()` (app/Filament/Physio/Pages/Appointments.php:591). Builds `classNames` array:
  ```php
  $classNames = array_values(array_filter([
      'appt-fc-event',
      'appt-fc-event--'.$appt->status->value,      // drives color today
      $overdue ? 'appt-fc-event--overdue' : null,
      'appt-fc-event-type--'.$appt->type->value,    // present but no CSS consumes it yet
  ]));
  ```
  Comment in the code: *"Prefer classNames over FullCalendar `color` — `color` forces white text on pastel fills and breaks contrast. Theme fills/text live in CSS."* — same approach should be used for location: add `'appt-loc-fc-event--'.$appt->location_type->value` (or similar) to this array, and `extendedProps.location_type = $appt->location_type->value` for JS-side access (e.g. a detail popover or data attributes) alongside the existing `status`, `type`, `appointment_id`, `is_guest`, `injury_id`, `overdue` keys.
- **Status currently owns color** via `appt-fc-event--{status}` classes (`scheduled`/`completed`/`missed`/`cancelled`/`overdue`), which set `background-color`, `border-left-color` (3px left border), and `color` (text) with `!important` in CSS. Location coding must **not** repurpose these — the rule in the task ("without breaking existing status-based event styling") is satisfied by adding a **second, independent visual signal** (e.g., a small corner dot/left-edge dual-tone, or a `border-left` split) rather than overriding the existing background/border-left, since those are already claimed by status. Needs a design call in Phase 2 (see open question below) — options: (a) a small colored dot in the event pill, (b) a second thin border segment, (c) a background-image/gradient sliver. Left-border is already used for status, so location can't also use plain `border-left-color` without conflict.

## 5. Appointment detail modal

Lives inline in `resources/views/filament/physio/pages/appointments.blade.php` (not a separate partial), gated by `x-show="showDetail"` (~line 841 onward). Structure per row: icon + `dc-row__content` (label + value). The **Type** row (line 884-890) is the direct template to copy for a **Location** row:
```blade
<div class="dc-row">
    <x-physio.icon name="tag" class="appt-icon appt-icon--md appt-icon--muted" aria-hidden="true" />
    <div class="dc-row__content">
        <span class="dc-row__label">Type</span>
        <span class="d-type-badge {{ $typeClass }}">{{ $detail->type->label() }}</span>
    </div>
</div>
```
A new row (e.g. `<span class="d-location-badge {{ $detail->location_type->value }}">`) would go directly below/beside it — task calls for "small badge," matching `d-type-badge`/`d-status-pill` sizing (11px, `border-radius`, `padding: 2px 8px`).

## 6. Existing scoped CSS — files and prefix collision check

**Important finding: CSS for this page is NOT built via Vite from `resources/`.** It lives directly as static files under `public/css/filament/...`, one file per Filament page/component, hand-edited (no `resources/css/filament/...` source counterpart exists — confirmed via repo-wide search). Relevant files:

- `public/css/filament/Physio/Pages/appointments-fullcalendar.css` — FullCalendar skin, scoped under `.appointments-page .appt-fc-root`. Defines CSS custom properties on `.appointments-page`, including **`--appt-fc-brand-blue: #207fbf`** and **`--appt-fc-brand-teal: #4caf93`** — already-defined brand tokens, currently only used for the "now" indicator line, not any status/type. **These are the natural tokens to reuse for Clinic=blue / Private=teal** rather than inventing new hex values — keeps the palette consistent with what's already on-brand for this page. Dark-mode overrides are already established via `.dark .appointments-page { ... }` blocks — same mechanism to extend.
- `public/css/filament/Physio/Pages/appointments.css` — page layout + detail modal (`d-type-badge`, `d-status-pill`, `.detail-card`, etc.).
- `public/css/filament/form-modal.css` — shared modal chrome, including `.tm-type-grid`, `.tm-choice-btn`, `.tm-type-toggle` (an existing small on/off switch component — closest existing precedent for a 2-state toggle), and the **existing raw `@container tm-modal (min-width: 25rem)` query** — confirms the "no Tailwind responsive utilities, raw `@media`/`@container` only" rule is already the established pattern here, not a new constraint being introduced.

**Prefix collision check:** grepped all of `public/css` and `resources` for `appt-loc-` — zero existing matches. The prefix is free to use.

`.appointments-page` wraps the entire page root (`resources/views/filament/physio/pages/appointments.blade.php:21`, `class="cal-wrap appointments-page"`), and the detail modal (`.detail-card`) renders inside that same root — so CSS custom properties defined once on `.appointments-page` (like the brand-blue/brand-teal tokens) are inheritable by the detail-modal badge without redeclaration.

## 7. `location_type` column: nullable vs `NOT NULL DEFAULT 'clinic'`

Current row count in the connected app-container database: **72 rows** in `appointment_schedules` (queried via `php artisan tinker` in the Docker PHP 8.4 container — this is whatever DB the `app` container's default connection points to, not necessarily production).

Given:
- The existing `type` and `status` columns both follow the `string()` + `->default('...')` pattern (`status` has `->default('scheduled')`; `type` has no default and is always supplied by the caller).
- 72 rows is a small, fully-backfillable number.
- The task's own Phase 2 spec already says `NOT NULL DEFAULT 'clinic'`.

**Recommendation: `NOT NULL DEFAULT 'clinic'`, not nullable.** A nullable column would force every consumer (calendar mapper, detail modal, PDF export, service/repository) to null-guard indefinitely for no benefit, and the enum cast (`AppointmentLocationType::class`) would throw on `null` handling inconsistently with how `type`/`status` are cast today (both are always non-null). `NOT NULL DEFAULT 'clinic'` at the migration level means existing rows backfill automatically with no separate data migration step needed — Laravel/Postgres applies the column default to existing rows when the column is added with `->default()`. This matches the task prompt's own suggested Phase 2 approach; flagging for Najdi to confirm rather than silently deciding.

## 8. Open decisions — NOT implemented, flagged for Najdi only

1. **Toolbar filter** — `Appointments.php` already has a `statusFilter` toolbar property (`public string $statusFilter = 'all'`) wired into `getForRange`/`getForMonth`/calendar events. A `locationFilter` could follow the identical pattern. Not built — Najdi's call whether Clinic/Private needs a filter chip at launch or can wait.
2. **Analytics dimension** — grepped `app/Domains/Analytics` and found zero references to `AppointmentType` today; `type` itself isn't an Analytics breakdown dimension yet, so `location_type` would be a net-new dimension, not "catching up" to an existing pattern. Bigger lift than the filter. Not built.
3. **PDF export column** — `ExportAppointmentsDayPdfAction.php` (and the week/month equivalents) reference `AppointmentStatus` only (to reject cancelled rows) — `type` is not printed anywhere in the PDF output today. Adding `location_type` to PDFs would be new surface area, not a pattern extension. Not built.

## Miscellaneous confirmations

- **Typo columns**: grepped `reffered_by`, `medicationm_name`, `eequipment`, `target_munscle`, `difficulety_klevel`, `alchohol_use`, `family_tel` against the Appointments domain and the `appointment_schedules` migration — zero matches. None of these columns live on this table; the task cannot touch them by construction of scope, but flagging as confirmed per the rule.
- **Audit logging pattern reference**: `AppointmentReminderService` is the existing example of `IAuditLogService` usage inside this domain (`app/Domains/Appointments/Services/AppointmentReminderService.php`) — constructor-injects `IAuditLogService`, calls `$this->auditLogService->log($action, $target, $actorId, $oldValues, $newValues)`. `AppointmentService::create()`/`update()` do **not** currently inject or call it at all (no audit trail exists today for appointment create/update, only for reminder state changes). Phase 2 will need to decide whether to add `IAuditLogService` as a new constructor dependency on `AppointmentService` to log `location_type` changes specifically, or scope logging more narrowly — worth confirming with Najdi during Phase 2 kickoff since it's a new dependency on a service that doesn't have one today, not a call added to existing plumbing.
- **Baseline doc is stale**: the task references `known-issue-pre-existing-full-suite-failures-2026-07-22.md` with "~36 pre-existing failures." A newer doc exists — `known-issue-pre-existing-full-suite-failures-2026-07-26.md` — which supersedes it and documents **37** failures as of a 2026-07-27 bisected re-run (2,426 passed / 3 skipped / 37 failed), with root cause found to be a deterministic calendar-day-dependent fixture bug, not flakiness. **Phase 4 full-suite comparisons should be made against the 37-failure baseline in the `-07-26` doc, not the `-07-22` figure of 36 cited in the task prompt.**

---

## STOP GATE 1

Recon complete. No code was changed. Waiting for explicit approval from Najdi before starting Phase 2 implementation.
