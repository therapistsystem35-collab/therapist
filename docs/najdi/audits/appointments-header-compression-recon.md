# Appointments Header Compression Recon

Date: 2026-08-26

Scope: Phase 1 only. Read-only audit of the `/physio-dashboard/appointments` page header (title/subtitle, 3 stat cards, toolbar) ahead of compressing it so the calendar renders above the fold.

## 1. Component locations

- Page class: `App\Filament\Physio\Pages\Appointments` (`app/Filament/Physio/Pages/Appointments.php`)
- View: `resources/views/filament/physio/pages/appointments.blade.php`
- CSS: `public/css/filament/Physio/Pages/appointments.css` (built asset; no separate source `.css` file — this is edited directly, same as other Physio page styles)
- Calendar JS: `public/js/filament/appointments-calendar.bundle.js` (falls back to `resources/js/filament/appointments-calendar.js` via `@vite` if the bundle is missing)

Header markup:

- Title/subtitle block: `appointments.blade.php:233-238` (`.appointments-page__header`, `.appointments-page__title`, `.appointments-page__subtitle`)
- Stat cards: `appointments.blade.php:246-279` (`.stat-grid.appt-stat-grid` wrapping three `.stat-card` divs)
- Toolbar: `appointments.blade.php:282-413` (`.cal-toolbar.appt-toolbar` — Add Appointment, patient search, status/location filters, view legends)

**Stat cards are NOT shared with other pages.** `.stat-card` / `.stat-grid` / `.stat-icon` / `.stat-label` / `.stat-value` are bare (unprefixed) class names, but a codebase-wide grep found their CSS rules defined only once, in `appointments.css:61-92`. Other pages that superficially matched a `stat-card`/`stat-grid` grep (`analysis.blade.php`, admin `billing.blade.php`, `patients.blade.php`, etc.) all use distinct prefixed classes with their own CSS (`analytics-stat-card`, `billing-page__stat-card`, `admin-stat-cards`, `is-stat-card`, `exercise-stat-card`, ...). Editing `.stat-card`/`.stat-grid` in `appointments.css` is isolated to this page — no shared-component risk.

## 2. Stat computation source

All three numbers are computed directly on the page class, cached 30s per therapist, and read via `IAppointmentRepository`:

- **Today's appointments** — `Appointments::getTodayCount()` (`app/Filament/Physio/Pages/Appointments.php:375-387`): all-status count for today via `$repository->countForDate($tid, $today)`.
- **Scheduled remaining** — `Appointments::getRemainingWeekCount()` (`:389-405`): `Scheduled`-status count from today through end of week (Sat) via `$repository->countForRange(...)`.
- **Missed this week** — `Appointments::getMissedWeekCount()` (`:407-423`): `Missed`-status count for the full Sun–Sat week via `$repository->countByStatusForWeek(...)`.

Each is `cache()->remember()`'d under `therapist:{tid}:appt_today_count` / `appt_remaining_week` / `appt_missed_week` (30s TTL), and all three keys are explicitly forgotten in `invalidateCache()` (`:1360-1380`) after any create/update/delete/reschedule. A compact strip can call these same three methods directly from Blade (`$this->getTodayCount()` etc.) — no new queries needed, and cache/invalidation behavior is untouched since the methods themselves aren't changing.

## 3. Default calendar view

**Correction to the task's premise:** the default view is **Day**, not Month.

- `Appointments::$calendarView` defaults to `'day'` (`Appointments.php:90`), with an inline comment explaining the choice: therapists open the page asking "what's next today?" and landing on the month grid forced an extra click.
- `mount()` (`:106-113`) re-resolves the view every load via `PhysioUiPrefs::calendarView('day')` — a stored per-browser preference (cookie/localStorage-backed, `App\Core\Support\PhysioUiPrefs`) overrides the 'day' default if the therapist previously switched views.
- So: a therapist who has never touched the view toggle sees **Day** view, which already has a small number of populated slots, not an empty month grid. Month view is only in play for therapists who explicitly switched to it (and that preference persists).

This doesn't remove the "calendar below the fold" problem — the 3 full stat cards + subtitle + toolbar push the calendar down regardless of which view renders — but the "Month view compounds this since most cells are empty" framing only applies to the subset of therapists who have opted into Month. Per the task's Phase 2 scope, no default-view change is being made either way; flagging this only so the before/after screenshot verification targets Day view (the actual default) rather than Month.

## 4. Theming: `--tl-panel-*` tokens vs current `--appt-*` tokens

The page does **not** currently consume the panel-wide `--tl-panel-*` three-theme tokens (`public/css/filament/Physio/theme-tokens.css`, which defines `colored` / `white` / `dark` variants scoped to `.fi-panel-physio`).

Instead, `appointments.css:1-58` defines its own **page-local** token set (`--appt-primary`, `--appt-muted`, `--appt-heading`, `--appt-surface`, `--appt-border`, etc.) scoped to `.appointments-page`, with:

- A base block (`:4-32`) that is effectively the "colored"/light look (hardcoded hex values, not derived from `--tl-panel-*`).
- One override block for dark only: `html[data-theme='dark'] .fi-panel-physio .appointments-page { ... }` (`:34-58`).
- **No `white` theme override exists.** Under `data-theme="white"`, the stat cards silently fall back to the base block's values. This happens to look acceptable today (white surface, light-gray border) but is coincidental, not an intentional third state — it's a 2-state fallback (light/dark), not a true 3-theme implementation.

Implication for Phase 2: building the new compact strip on top of the existing `--appt-*` variables would carry this same gap forward. Since the task requires explicit support for all three themes via `--tl-panel-*`, the compact strip should source its colors directly from `--tl-panel-*` tokens (`--tl-panel-text`, `--tl-panel-text-muted`, `--tl-panel-accent`, `--tl-panel-border`, `--tl-panel-surface`, etc.) rather than reusing/extending `--appt-heading` / `--appt-muted` / `--appt-border`. This sidesteps the missing-white-branch gap entirely and matches the token layer the rest of the panel shell is converging on (per `docs/najdi/audits/2026-08-23-physio-panel-theme-system.md`, which is where `--tl-panel-*` originates and which explicitly flagged page-level card CSS, appointments included, as not yet tokenized).

Dark-mode selector convention observed and worth preserving: rules are gated `html[data-theme='dark'] .fi-panel-physio ...`, not a bare `.dark` class — consistent with the rest of the panel.

## 5. Existing pill / inline-stat pattern to reuse

**None found.** Searched all Physio panel CSS for an existing compact "pill row" or "inline stat" component (`.tl-pill`, `.tm-pill`, `inline-stat`, `.stat-strip`, `.stat-pill`) — no matches. The dashboard page (`Pages/dashboard.css`, `.physio-dashboard__stat*`) has its own full-size stat-card pattern (icon + label + value, ~similar footprint to the appointments cards), not a compact variant. `.tl-*`/`.tm-*` prefixed classes do exist elsewhere in the panel (`.tm-settings-page`, `.tm-btn--primary/secondary`, `.tl-loading-spinner`) but nothing resembling an inline stat strip.

**Conclusion:** the compact `Today: 2 · Remaining: 0 · Missed: 0` strip will be new CSS — there's nothing to reuse, only the naming convention to follow. Existing appointments.css scopes its own classes with an `.appt-` / `.stat-` / `.cal-` prefix (not `.tl-`/`.tm-`); Phase 2 should pick one prefix and confirm with the user whether to match the file's existing `.appt-` convention or adopt `.tl-`/`.tm-` — the task description's rule ("`.tl-*`/`.tm-*` scoped prefixes, per existing convention") doesn't have a precedent inside this specific file to follow literally.

## Open items for Phase 2 scope confirmation

1. Stat cards confirmed page-scoped, safe to modify without affecting other pages.
2. Confirm class-naming prefix for the new strip (`.appt-*` to match the file, or `.tl-*`/`.tm-*`).
3. Confirm the compact strip should read from `--tl-panel-*` tokens directly (recommended, closes the missing-white-theme gap) rather than extending the existing `--appt-*` local tokens.
4. Default view is Day, not Month — no action needed, noted only so before/after verification screenshots target the actual default.
