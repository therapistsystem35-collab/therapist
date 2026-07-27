# Recon — Location indicator redesign (icon-based) + toolbar filter

**Date:** 2026-07-27  
**Author:** Auto (Phase 1 recon)  
**Status:** Phase 1 complete — proceeding to Phase 2 per user direction (“do changes and make report”; tests deferred)

---

## 1. Current location color coding (where it lives)

| Surface | Mechanism | File |
|---|---|---|
| Calendar event pill | `classNames` includes `appt-loc-fc-event--{clinic\|private}`; CSS sets **2px `border-top`** in blue/teal | `Appointments::mapAppointmentToCalendarEvent()` + `public/css/filament/Physio/Pages/appointments-fullcalendar.css` (lines ~188–194) |
| Detail modal | Colored badge `appt-loc-badge appt-loc-badge--{value}` (blue/teal fill + accent text) | `resources/views/filament/physio/pages/appointments.blade.php` (~895) + `appointments.css` (~407–426) |
| Booking toggle | Segmented `appt-loc-toggle__btn--{value}.is-selected` blue/teal — **keep as-is** (transient form context) | `form-modal.css` + both booking/form modal blades |

Tokens `--appt-loc-clinic-accent` / `--appt-loc-private-accent` alias brand blue `#207fbf` and teal `#4caf93` on `.appointments-page`.

`extendedProps.location_type` is already set on calendar events — keep for JS/CSS targeting after redesign.

---

## 2. Existing STATUS / TYPE legend hues (must avoid for location)

**STATUS** (`appointments.css` legend dots + FC left-border accents):

| Status | Hue |
|---|---|
| Scheduled | Blue `#207fbf` |
| Completed | Teal/green `#4caf93` |
| Missed | Red `#dc2626` |
| Cancelled | Gray `#9ca3af` |
| (Overdue, events only) | Yellow `#ca8a04` |

**TYPE** (legend squares; detail badges use related purple/blue/orange/green fills):

| Type | Hue |
|---|---|
| Initial | Purple `#7c3aed` |
| Follow-up | Blue `#207fbf` |
| Re-assessment | Orange `#d97706` |
| Discharge | Green `#059669` |

**Conclusion:** Location must **not** introduce a new chromatic signal. Redesign = monochrome icons using existing muted text token (`--appt-fc-muted` / `--appt-muted` ≈ `#6b7280`).

---

## 3. Icon set in this Filament Physio panel

- Blade uses `<x-physio.icon name="…">` → maps aliases to **Heroicons** (`heroicon-o-*`) via `resources/views/components/physio/icon.blade.php`.
- **Not Tabler.** Names like `building-hospital` are not in the alias map today.
- Heroicons already used in-repo: `heroicon-o-building-office-2` (about page), `heroicon-o-home` (Dashboard nav).
- **Plan:** add physio aliases `building` → `heroicon-o-building-office-2`, `home` → `heroicon-o-home`. Use those in legend + detail modal. Calendar pills cannot use Blade; use the same semantic classNames + CSS mask/`::before` (or `eventDidMount` span) with muted fill — no new hue.

---

## 4. `statusFilter` pattern (exact mirror for `locationFilter`)

**Livewire** (`Appointments.php`):

```php
public string $statusFilter = 'all';

public function updatedStatusFilter(): void
{
    $this->dispatch('appointments-updated');
}
```

**Toolbar:** `<select class="status-select" wire:model.live="statusFilter">` — All Statuses / scheduled / completed / cancelled / missed.

**Query wiring:** every calendar query passes  
`status: $this->statusFilter !== 'all' ? $this->statusFilter : null` into:

- `getCalendarEvents()` → `repository->getForRange(...)`
- legacy `getMonthGrid()` → `getForMonth(...)`
- legacy `getWeekColumnsWithPositions()` → `getForRange(...)`
- `getDayAppointments()` → `getForDate(...)`

**FC refetch:** Blade `@script` listens `$wire.on('appointments-updated', … refetchEvents)`. Pattern D — Livewire owns filters; dispatch on change.

**`wire:key` on calendar config JSON** includes `$statusFilter` (and patient id) — add `$locationFilter` the same way.

**Out of scope for filters (documented existing behavior):** PDF export actions and stat cards do **not** take `statusFilter` — `locationFilter` must stay consistent (no special-casing).

**Repository today:** `getForRange` / `getForMonth` / `getForDate` accept `?string $status`, `?int $patientId` only — need optional `?string $locationType = null` on interface + impl (`where('location_type', …)` when set). Named params keep PDF/Dashboard callers untouched.

---

## 5. Phase 2 approach (approved by task direction)

### A. Icon-based location

1. Keep `appt-loc-fc-event--{value}` classNames for targeting; **remove** border-top CSS; render muted building/home icon inside pill (CSS `::before` mask on `.fc-event-title`).
2. Legend third row: `LOCATION: [icon] Clinic  [icon] Private` — no colored dots.
3. Detail: neutral gray `appt-loc-badge` + icon + label (drop blue/teal fills).
4. Booking toggle colors unchanged.

### B. Toolbar filter

1. `public string $locationFilter = 'all'` + `updatedLocationFilter()` → `appointments-updated`.
2. Select next to status: All Locations / Clinic / Private.
3. Pass `locationType` into getForRange/getForMonth/getForDate from page helpers; repo filters server-side.
4. Same PDF/stat non-application as status.

### C. Tests (code only this session — not executed)

- Feature: location filter alone, `all`, combined with `statusFilter`.
- Adjust calendar/detail assertions if class/markup changes (classNames for icons can remain).

---

## 6. Files expected to change

- `IAppointmentRepository` + `AppointmentRepository`
- `Appointments.php` (property + query args)
- `appointments.blade.php` (toolbar, legend, detail, wire:key)
- `icon.blade.php` (aliases)
- `appointments-fullcalendar.css` / `appointments.css`
- `AppointmentsPageTest.php` (+ optional repo unit tests for `locationType` filter)

**Not touching:** typo columns, booking-toggle colors, PDF/stat queries, commits.
