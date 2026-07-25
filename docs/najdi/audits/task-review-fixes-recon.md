# Physio Panel Review Fixes — Batch 1 Recon

Date: 2026-07-25
Source: `/code-review` physio-panel skill findings, Batch 1 (items 1, 2, 4, 5, 6, 7 — item 3
Clinical Notes wiring excluded from this task).
Status: recon only — no code changed yet. Awaiting Stop Gate 1 approval.

Prior known baseline: `known-issue-pre-existing-full-suite-failures-2026-07-22.md` lists 27
pre-existing failures as of 2026-07-22, including `ExercisesPageTest`,
`ExerciseDetailsImageUploadTest`, and `AnalysisInactivePatientsTest` — all in domains this
batch touches. That doc is 3 days old; I will re-confirm the current baseline via
stash-and-compare in Phase 2 testing rather than assume it's still accurate, per the task's
bisect instruction.

---

## 1. `AppointmentService::create()` — no transaction

**File:** `app/Domains/Appointments/Services/AppointmentService.php:35-77`

Current code (confirmed, lines 59-76):
```php
$appointment = $this->repository->create([...]);   // line 59-71, commits immediately (autocommit)

$this->scheduleAutoClose($appointment);              // line 73 — dispatches a queued job, no try/catch
$this->reminderService->arm($appointment, 'create', $data->therapistId);  // line 74

return $appointment->refresh();
```
`scheduleAutoClose()` (lines 313-323) dispatches `CloseAppointmentAtEndTimeJob` then calls
`updateCloseJobId()`. No transaction wraps any of this today — the insert commits
independently of the two follow-up steps.

**Fix still applies as described.** Plan: wrap the three steps in `DB::transaction()`.
`DB` facade is not currently imported in this file — will add
`use Illuminate\Support\Facades\DB;`.

**Caveat worth flagging (not blocking, but noting before I write code):** `scheduleAutoClose()`
computes `$delay = $endTime->isPast() ? now() : $endTime`. For the normal case (future
appointment), the job's delay is far enough out that wrapping the dispatch in a transaction
changes nothing observable — the transaction commits in milliseconds, long before the delayed
job is even eligible to run. The only theoretical edge case is a **backdated** appointment
(end time already in the past, `delay = now()`) on a queue driver where a worker could pick up
the job before the outer transaction commits (Redis/SQS-style drivers without
`after_commit` configured). The `database` queue driver is transaction-safe by construction
(the job row is inserted in the same transaction, so it isn't visible to a worker until commit
either way). I'm not planning to add `->afterCommit()` to the job dispatch since the task
scope says no behavior changes beyond restoring the intended rollback safety, and this is a
narrow, pre-existing, low-frequency edge case (manually-backdated appointment creation) that
exists independently of this fix. Flagging so you can tell me if you want `afterCommit()`
added defensively — otherwise I'll proceed with a plain `DB::transaction()` wrap.

---

## 2. `AppointmentService::update()` — ownership guard ordering

**File:** `app/Domains/Appointments/Services/AppointmentService.php:85-119`

Current order (confirmed):
```php
$appointment = $this->repository->findForTherapist(...);   // 89
abort_if($appointment === null, 403);                        // 91

if ($appointment->close_job_id !== null) {                   // 95-97 — DB WRITE
    $this->repository->updateCloseJobId($appointment->id, null);
}

if ($data->injuryId !== null && $data->injuryId !== $appointment->injury_id) {  // 99-109
    ...
    abort_if(! $injuryBelongsToPatient, 403);                 // can abort AFTER the write above
}

$updated = $this->repository->update(...);                   // 112-119
```

**Fix still applies as described.** Plan: move the `close_job_id` nulling block (lines 95-97)
to after the injury-ownership guard block (lines 99-110), so the abort (if it fires) happens
before any write. This is a pure reorder — both blocks are independent of each other's state,
so swapping their sequence doesn't change behavior for the success path.

---

## 3. Clinical Notes wiring — EXCLUDED

Not touched, not investigated further in this task per explicit instruction.

---

## 4. Day-print PDF phone column always blank

**Files:**
- `app/Domains/Appointments/Actions/ExportAppointmentsDayPdfAction.php:24-31`
- `app/Domains/Appointments/Repositories/AppointmentRepository.php:79-97` (`getForDate()`)

Confirmed current code:
```php
// ExportAppointmentsDayPdfAction.php:24-31
$appointments = $this->repository
    ->getForDate(therapistId: $therapistId, date: $date->format('Y-m-d'))
    ->loadMissing('patient.user:id,first_name,last_name,phone')   // no-op: relation already loaded
    ->sortBy('time')
    ->values();
```
```php
// AppointmentRepository.php:85-97 — getForDate()
return AppointmentSchedule::query()
    ->select('appointment_schedules.*')
    ->with([
        'patient.user:id,first_name,last_name',   // phone NOT selected here
        'injury:id,title',
    ])
    ...
```
Confirmed `loadMissing()` is a no-op here because `patient.user` is already eager-loaded (just
missing the `phone` column) — Laravel's `loadMissingRelation()` only checks
`relationLoaded($name)`, not which columns were selected on a prior load.

**Fix still applies as described.** Plan: add `phone` to the column list in `getForDate()`'s
`with(['patient.user:id,first_name,last_name', ...])` (line 88), and remove the now-redundant
`loadMissing()` call in the export action (or leave it — it'll be a true no-op either way once
`phone` is already selected, but cleaner to remove it since it no longer does anything useful).

**Cache/PII check:** `getForDate()` has no `Cache::remember()` wrapper — it's a plain query, not
cached. `phone` is stored on `users.phone` as plaintext (not an encrypted cast, confirmed by
cross-referencing the Patients-domain encrypted-field list from the earlier full review: encrypted
fields are `family_tel`, `diagnosis`, `clinical_note`, `note`, `pmh`, `family_history`, and
insurance/emergency-contact fields — `phone` is not among them). No caching concern, no
additional sensitive column would ride along — `patient.user` only selects
`id,first_name,last_name` today; adding `phone` doesn't pull in anything else.

---

## 5. Analytics "Busiest days" drops Sunday

**Files:**
- `app/Domains/Analytics/Services/AnalyticsService.php:409-442` (`getBusiestDays()`)
- `app/Domains/Analytics/Repositories/AnalyticsRepository.php:531-556` (`getBusiestDays()`)

Confirmed: repository uses `EXTRACT(DOW FROM date)` (line 541), which is Postgres's
day-of-week function returning `0` for Sunday, `1`–`6` for Mon–Sat. The service's `$dayMap`
(lines 417-424) only has keys `1` through `6` — Sunday rows are fetched (`$rows->keyBy('dow')`
at line 415 does include a `0` key if present) but the `foreach ($dayMap as $dow => $label)`
loop (line 429) never iterates key `0`, so Sunday counts are silently dropped from `$labels`/
`$counts`.

**Second location needing the same fix, not previously called out:**
`AnalyticsService::expandWeekdayLabel()` (lines 634-644) is used by `getKeyInsight()` (line 482)
to expand `'Mon'` → `'Monday'` etc. for the "X is your busiest day" sentence. It's also a
`match` with only `Mon`..`Sat` cases and `default => ''`. Even after `$dayMap` gets a
`0 => 'Sun'` entry, if Sunday is genuinely the busiest day, `getBusiestDays()` would correctly
return `'Sun'` as the peak label, but `expandWeekdayLabel('Sun')` would still return `''`
(no matching case), and `getKeyInsight()`'s guard `if ($busiestDay !== '')` (line 483) would
silently skip the sentence. Both maps need the Sunday entry for the fix to be complete.

**Export surfaces checked for a separate day-label map (per task instruction):**
`app/Domains/Analytics/Exports/Sheets/SchedulingSheet.php` and
`app/Domains/Analytics/Exports/AnalyticsExport.php` both consume `$this->busiestDays['labels']`/
`['counts']` directly (grep-confirmed, lines 50-53 and 83 of `SchedulingSheet.php`) — they have
no independent day-of-week mapping of their own. `ExportPhysioAnalyticsPdfAction.php` and
`ExportPhysioAnalyticsExcelAction.php` (not separately grepped for a day map — confirmed via
grep that neither file contains `Mon|Tue|Wed|Thu|Fri|Sat|dayMap|dow`) both source their data
from `AnalyticsService::getBusiestDays()`/`buildExportData()` in `Analysis.php`, which calls
the same service method. **Conclusion: fixing `$dayMap` and `expandWeekdayLabel()` in
`AnalyticsService.php` is sufficient — it propagates to UI, PDF, and Excel automatically since
none of them have their own duplicate mapping.**

**Fix still applies as described,** plus the `expandWeekdayLabel()` addition. Plan: add
`0 => 'Sun'` to `$dayMap` (need to decide ordering — I'll add it at the **end** of the array,
i.e. `Mon..Sat, Sun`, matching a Mon-first business week display order, since intermediate
consumers iterate `$dayMap` in declaration order to build `labels`/`counts` arrays positionally
— will confirm this ordering choice at the stop gate rather than assume Sun-first), and add
`'Sun' => 'Sunday'` to the `expandWeekdayLabel()` match.

---

## 6. Chart.js listener leak (Billing) / redundant listener (Analysis)

### Billing page
**File:** `resources/views/filament/physio/pages/billing.blade.php:190-341` (`@script` block)

Confirmed: `buildCharts()` is called unconditionally at line 336 (runs every time this
`@script` block executes — i.e., on initial load and on every SPA navigation to Billing, since
Filament SPA mode remounts the page's Livewire component and re-executes `@script` content on
each such mount). Line 337 then also does
`document.addEventListener('livewire:navigated', buildCharts);` with **no removal/de-dup
guard** — confirmed via full read of the script block, no `removeEventListener` or handler
tracking exists anywhere in this file, unlike `analysis.blade.php`. Each SPA navigation to
Billing adds one more permanent listener, so charts get destroyed/rebuilt an extra time per
prior visit, accumulating for the rest of the session.

**Confirmed: `Billing.php` has no interactive Livewire action that mutates usage-trend data
without a full remount** — `getUsageTrendsProperty()` is a plain computed property, and a
grep of the whole page class turned up no `dispatch(...)` call and no wire-actions that touch
usage stats. This changes what "the correct fix" should be:

The task's suggested pattern (mirror `finance-charts-updated`/`analytics-charts-updated` via a
new `$wire.on(...)` + a corresponding `$this->dispatch(...)` added to `Billing.php`) would
require adding new dispatch logic to `Billing.php` that doesn't exist today, for an event this
page has no live trigger for — that's a bigger, more speculative change than the bug currently
calls for, and it would add unused dead-listener surface (a `$wire.on` with nothing ever
dispatching outside of what I'd invent for this fix).

**Proposed minimal fix instead:** simply delete line 337
(`document.addEventListener('livewire:navigated', buildCharts);`). `buildCharts()` is already
invoked on every mount via line 336 (which covers both fresh loads and SPA navigations,
identically to how `analysis.blade.php`'s own `@script` block re-executes on each mount) — so
removing the redundant listener stops the leak with zero loss of coverage, and touches nothing
outside `billing.blade.php`. I'm flagging this as a deviation from the letter of the task's
suggested implementation and want to confirm before proceeding — happy to instead add the
`$wire.on` + `Billing.php` dispatch if you'd rather have that scaffolding in place for future
use, but it's not required to fix the described bug.

### Analysis page
**File:** `resources/views/filament/physio/pages/analysis.blade.php:1085-1096`

Confirmed current code:
```js
if (window.__theralinkAnalyticsNavHandler) {
    document.removeEventListener('livewire:navigated', window.__theralinkAnalyticsNavHandler);
    document.removeEventListener('theralink-analytics-ready', window.__theralinkAnalyticsNavHandler);
}

window.__theralinkAnalyticsNavHandler = scheduleInitCharts;
document.addEventListener('livewire:navigated', window.__theralinkAnalyticsNavHandler);
document.addEventListener('theralink-analytics-ready', window.__theralinkAnalyticsNavHandler);

scheduleInitCharts();

$wire.on('analytics-charts-updated', function () {
    scheduleInitCharts();
});
```
This one binds **two** listeners to the same handler: `livewire:navigated` (the explicitly
banned pattern per the review checklist) and `theralink-analytics-ready` (a custom event,
not `livewire:navigated`/`DOMContentLoaded`, so not itself a banned pattern).

Confirmed via `app/Filament/Physio/Pages/Analysis.php:177-231` (`loadAnalytics()` →
`dispatchChartsReady()`): `mount()` unconditionally calls `loadAnalytics()`, which
unconditionally calls `dispatchChartsReady()` at the end, which does
`$this->dispatch('analytics-charts-updated', ...)`. Since `mount()` runs on every fresh load
**and** on every SPA navigation to this page (a new component instance is mounted each time),
`$wire.on('analytics-charts-updated', ...)` already fires on the exact same triggers the
`livewire:navigated` listener exists for — confirmed genuinely redundant, matching the task's
description.

**Proposed fix:** remove only the `livewire:navigated` listener (its `addEventListener` line
and the corresponding line inside the `removeEventListener` guard above it), and leave the
`theralink-analytics-ready` listener wiring untouched. Reasoning: `theralink-analytics-ready`
isn't the banned pattern, and `dispatchChartsReady()` dispatches it as a **second**,
delayed (`setTimeout(..., 50)`) signal alongside `analytics-charts-updated` — I don't know the
original reason for that 50ms-delayed duplicate signal (possibly a DOM-settle/layout-timing
workaround for the IntersectionObserver-based lazy chart mounting), and removing it isn't
described in the task, so I'm leaving it alone to avoid an undescribed behavior change. Flagging
this distinction so you can correct me if the intent was to strip the whole block.

---

## 7. Non-compiling Tailwind responsive classes

### `resources/views/filament/physio/laralcn/shell-open.blade.php`

Confirmed **three** occurrences (task description listed two; found a third at line 121 with
the same class):
- Line 110: `<header class="physio-laralcn-shell__header ... px-6 py-3 md:px-8">`
- Line 119: `<x-laralcn.breadcrumb.separator class="hidden md:block" />`
- Line 121: `<x-laralcn.breadcrumb.item @class(['hidden md:block' => $index < count($breadcrumbItems) - 1])>`

**Line 110 (`md:px-8`) — already effectively harmless, not a live visual bug.**
`public/css/filament/Physio/laralcn-sidebar.css:48-62` already defines:
```css
.physio-laralcn-shell__header {
    padding-block: 0.75rem;
    padding-inline: 1.5rem;   /* = px-6 */
}
@media (min-width: 768px) {
    .physio-laralcn-shell__header {
        padding-inline: 2rem;   /* = md:px-8 */
    }
}
```
This file is loaded panel-wide (`resources/views/filament/physio/styles.blade.php`, rendered
via the `STYLES_AFTER` render hook on every physio page). So the semantic class
`.physio-laralcn-shell__header` already reproduces `px-6 py-3 md:px-8` exactly — the Tailwind
classes on line 110 are dead weight sitting on top of working CSS, not a rendering bug. Plan:
just delete `px-6 py-3 md:px-8` from the class list (cleanup, zero visual change) rather than
add any CSS — coverage already exists.

**Lines 119/121 (`hidden md:block`) — this one IS a real, currently-live, page-dependent bug.**
Confirmed `hidden` (unprefixed) compiles as a normal base utility, but `md:block` does not —
same finding as the rest of this sweep. Net effect: `display: none` always wins (no override
ever fires), so every breadcrumb item/separator except the last is **permanently hidden**,
even on desktop — not "always visible," the opposite. I then checked whether any page happens
to get incidental coverage: `public/css/filament/Physio/Patient/responsive-utils.css:139`
defines `.md\:block { display: block; }` inside its own `@media (min-width: 768px)` block. That
stylesheet is only pushed onto the page by files under `resources/views/filament/physio/patients/**`
via `_responsive-utils.blade.php`. Since Blade `@push`/`@stack` accumulates across the whole
response regardless of which partial pushed it, **on Patient-subtree pages the shell breadcrumb
happens to expand correctly at desktop width** (borrowing the Patients-only polyfill), while
**on every other physio page** (Dashboard, Exercises, Analysis, Appointments, Billing,
Settings, etc.) intermediate breadcrumb items stay collapsed to just the last item at all
screen widths, all the time. This is a real, inconsistent, currently-observable bug on any
non-Patients page whose breadcrumb trail has 2+ levels.

Plan: replace `hidden md:block` on lines 119 and 121 with a new semantic class, e.g.
`physio-laralcn-shell__breadcrumb-collapsible`, and add to
`public/css/filament/Physio/laralcn-sidebar.css` (already loaded panel-wide):
```css
.physio-laralcn-shell__breadcrumb-collapsible {
    display: none;
}
@media (min-width: 768px) {
    .physio-laralcn-shell__breadcrumb-collapsible {
        display: block;
    }
}
```
This restores the exact original intent (`hidden md:block`) consistently across every physio
page rather than only Patient pages.

### `resources/views/filament/physio/pages/partials/exercise-details-gallery.blade.php:21`

Confirmed: `<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">`. This partial is only
included from `resources/views/filament/physio/pages/exercise-details.blade.php` (grep-confirmed,
only one includer). `exercise-details.css` already has established `@media` breakpoints at
768px/900px/640px for other rules, so adding a new one at the Tailwind-equivalent 640px/1024px
breakpoints is consistent with this file's existing convention (which mixes several
breakpoint values already).

Plan: replace `sm:grid-cols-2 lg:grid-cols-3` with a new class `exercise-details-gallery__grid`
(keep `grid gap-4`, which are non-responsive utilities not in scope here), and add to
`exercise-details.css`:
```css
.exercise-details-gallery__grid {
    grid-template-columns: repeat(1, minmax(0, 1fr));
}
@media (min-width: 640px) {
    .exercise-details-gallery__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (min-width: 1024px) {
    .exercise-details-gallery__grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
```

### `resources/views/filament/physio/pages/exercises.blade.php:36`

Confirmed: button `class="pcd-btn pcd-btn--primary pcd-btn--section-edit w-full! md:w-auto!"`,
sitting inside `<div class="exercises-page__header-row">`. Checked `.pcd-btn` base rule
(`public/css/filament/Physio/Patient/patientCaseDetail.css:215-231`) — it sets no `width`
property, so no `!important` is needed to override it with plain specificity (confirmed by
precedent: `income-statement.css:708-711` and `:1026-1029` both do
`.some-scope .pcd-btn { width: 100%; ... }` without `!important`). Also found
`exercises.css:926-928` already has `.exercises-page__header-row .pcd-btn { flex-shrink: 0; }`
— an existing selector scoped to exactly this button, that I can extend rather than inventing a
new class.

Plan: remove `w-full! md:w-auto!` from line 36's class list (no new class needed on the
element itself), and extend the existing rule in `exercises.css`:
```css
.exercises-page__header-row .pcd-btn {
    flex-shrink: 0;
    width: 100%;
}
@media (min-width: 768px) {
    .exercises-page__header-row .pcd-btn {
        width: auto;
    }
}
```

### `resources/views/filament/physio/pages/exercise-details.blade.php:113,123`

Confirmed both buttons already carry dedicated classes:
- Line 111-118: `class="exercise-details-edit-btn pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"`
- Line 121-128: `class="exercise-details-delete-btn pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit w-full! md:w-auto!"`

Plan: remove `w-full! md:w-auto!` from both, add to `exercise-details.css`:
```css
.exercise-details-edit-btn,
.exercise-details-delete-btn {
    width: 100%;
}
@media (min-width: 768px) {
    .exercise-details-edit-btn,
    .exercise-details-delete-btn {
        width: auto;
    }
}
```

---

## Open questions for Stop Gate 1

1. **Item 1 (transaction wrap):** OK to proceed with a plain `DB::transaction()` wrap with no
   `->afterCommit()` on the job dispatch, accepting the narrow backdated-appointment queue-race
   caveat as pre-existing/out of scope? (Recommended: yes, proceed as-is.)
2. **Item 5 (Sunday fix):** OK with appending `Sun` at the end of `$dayMap` (Mon..Sat, Sun
   order) rather than prepending (Sun, Mon..Sat)? Also confirming the `expandWeekdayLabel()`
   companion fix is in scope even though it wasn't named explicitly in the task (it's required
   for the Sunday fix to actually reach the "busiest day" sentence). (Recommended: append at
   end; include the companion fix — without it, item 5 is only half-fixed.)
3. **Item 6 (Billing):** OK with the minimal fix (delete the leaking listener, no new `$wire.on`
   scaffolding), instead of the task's literally-described "mirror finance-charts-updated"
   approach, since Billing has no live data-mutation trigger to hook it to today? (Recommended:
   minimal fix.)
4. **Item 6 (Analysis):** OK with removing only the `livewire:navigated` listener and leaving
   `theralink-analytics-ready` untouched, since only the former is the explicitly banned
   pattern and the latter's purpose isn't fully clear from the code alone? (Recommended: yes.)
5. **Item 7 (shell-open.blade.php):** Confirms scope includes the third occurrence at line 121
   (not named in the task) since it's the same `hidden md:block` pattern as line 119 and part of
   the same real bug — OK to fix both together? (Recommended: yes, fixing only 119 would leave
   the bug half-fixed since both the separator and the item itself need the same class.)

Awaiting approval before Phase 2 implementation.
