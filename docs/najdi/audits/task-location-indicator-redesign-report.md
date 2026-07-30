# Report — Location indicator redesign (icon-based) + toolbar filter

**Date:** 2026-07-27  
**Author:** Auto  
**Recon:** `docs/najdi/audits/task-location-indicator-redesign-recon.md`  
**Tests:** Deferred per Najdi (“dont test now just do changes and make report”) — test code updated, not executed

---

## What changed

### Icon set

Physio panel uses **Heroicons via `<x-physio.icon>`**, not Tabler.

| Alias (Blade) | Heroicon | Used for |
|---|---|---|
| `building` | `heroicon-o-building-office-2` | Clinic (legend, detail modal) |
| `home` | `heroicon-o-home` | Private (legend, detail modal) |

Calendar event pills cannot render Blade components; they keep `appt-loc-fc-event--{clinic\|private}` classNames and show the same building/home glyphs via **CSS `::before` mask-image** filled with `--appt-fc-muted` (monochrome — no new hue).

### A. Color → icon

| Surface | Before | After |
|---|---|---|
| Calendar event | Blue/teal `border-top` via `appt-loc-fc-event--*` | Muted building/home icon before title; chromatic border removed |
| Legend | (none for location) | Third row: `LOCATION: [building] Clinic  [home] Private` |
| Detail modal | Colored `appt-loc-badge--clinic/private` | Neutral gray `appt-loc-badge` + icon + label |
| Booking toggle | Blue/teal selected fill | **Unchanged** (transient form context) |

### B. Toolbar filter

- New Livewire property `locationFilter` default `'all'`, with `updatedLocationFilter()` → `appointments-updated` (same Pattern D as `statusFilter`).
- Toolbar select: All Locations / Clinic / Private, beside All Statuses.
- Server-side filter via new optional `?string $locationType` on `getForRange` / `getForMonth` / `getForDate` (interface + repository).
- Wired in `getCalendarEvents`, legacy month/week/day helpers; PDF exports and stat cards **not** filtered (matches existing `statusFilter` behavior).
- Calendar `wire:key` includes `$locationFilter`.

### Files touched (this task)

| File | Change |
|---|---|
| `docs/najdi/audits/task-location-indicator-redesign-recon.md` | Phase 1 recon |
| `docs/najdi/audits/task-location-indicator-redesign-report.md` | This report |
| `IAppointmentRepository.php` | `locationType` param |
| `AppointmentRepository.php` | `where location_type` when set |
| `Appointments.php` | `locationFilter` + query wiring |
| `appointments.blade.php` | Filter select, LOCATION legend, detail badge, wire:key |
| `icon.blade.php` | `building` / `home` aliases |
| `appointments-fullcalendar.css` | Remove border-top accents; icon masks |
| `appointments.css` | Neutral badge + legend icon styles |
| `AppointmentsPageTest.php` | Detail assertions + location filter describe |
| `AppointmentRepositoryTest.php` | locationType filter unit cases |

---

## Before / after (visual — Najdi should verify in browser)

Cursor cannot see the rendered UI. Expected:

**Before:** Event pills with blue or teal top border; detail Location chip blue (Clinic) or teal (Private); legend only STATUS + TYPE — location hues collided with Scheduled/Follow-up (blue) and Completed/Discharge (teal/green).

**After:** Event pills show a small gray building or home icon next to the patient name; detail Location is a gray chip with the same icon; legend adds a LOCATION row with icons (no colored dots); booking modal Clinic/Private toggle still uses blue/teal when selected.

---

## Tests

### Code updates (not run this session)

- Feature: `location filter` — clinic only, private only, `all`, combined with `statusFilter`, `getCalendarEvents` filtering, `appointments-updated` dispatch.
- Detail panel: assert `appt-loc-badge` (no longer `--clinic` / `--private` color modifiers).
- Unit repo: `locationType` alone and with `status`.
- Existing calendar event tests still expect `appt-loc-fc-event--*` classNames (now icon hooks, not border color).

### Execution

**Skipped** per explicit instruction. No scoped or full-suite counts from this session.

When run later, compare against baseline  
`docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-26.md`  
(37 known failures; two consecutive clean full-suite runs required before accepting).

Suggested scoped commands (Docker PHP 8.4 container):

```bash
# Feature — location filter + related appointment page tests
php artisan test --filter=location

# Or targeted files
php artisan test tests/Feature/Filament/Physio/AppointmentsPageTest.php
php artisan test tests/Unit/Domains/Appointments/Repositories/AppointmentRepositoryTest.php
```

---

## Confirmations

| Check | Status |
|---|---|
| Six intentional typo columns untouched | Yes — no migration/schema edits in this task |
| No commits / no pushes | Yes |
| Booking toggle colors left intact | Yes (`form-modal.css` / modal blades not changed for this redesign) |
| DDD: filter in repository, thin Livewire | Yes |
| No Tailwind responsive utils in panel CSS | Yes — only existing raw CSS under `appt-loc-` / appointments page scopes |
