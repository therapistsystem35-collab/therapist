# Risky Test Delta — Appointments SPA Calendar Fix

**Date:** 2026-08-03
**Related work:** Appointments page SPA fix (`resources/js/filament/appointments-calendar.js`,
`resources/views/filament/physio/pages/appointments.blade.php`)
**Status:** Diagnosed and confirmed. Pending: manual browser verification, then commit.

## Summary

The Appointments SPA calendar fix changed the full-suite PHPUnit result from
`2618 passed / 151 risky / 3 skipped / 1 failed` to
`2769 passed / 0 risky / 3 skipped / 1 failed` (2618 + 151 = 2769, confirmed exactly).
This doc records the causal explanation for that delta so it isn't accepted on
assertion alone, per project policy.

## Root cause

The **old** `appointments.blade.php` had a `@script` IIFE (real directive at blade
line 478) that contained the following inside it, as a JavaScript comment:

```js
window.__apptCalendarBoot = initCalendar;
// @script re-runs this IIFE on every SPA navigation when Appointments mounts,
// so initCalendar() is called at the right moment without a livewire:navigated
// listener — which would persist on document after navigating away from this page.
initCalendar();
```

Blade's directive scanner matches on the literal string `@script` regardless of
whether it's inside a comment. It compiled this as a **second** `@script` directive,
generating a second `ob_start()` with no matching `@endscript`/`ob_get_clean()`.

Confirmed against the compiled Docker Blade cache:

```
L716:  $__scriptKey = '0-0';  ob_start();   ← real @script, blade line 478
...
L1036: $__scriptKey = '0-1';  ob_start();   ← false match: JS comment at blade line 795
...
L1062: $__output = ob_get_clean();          ← real @endscript, blade line 818 (closes L1036 only)
L1064: Livewire\store($this)->push(...)
```

The `L716` buffer is never closed. After Livewire's `ExtendedCompilerEngine::evaluatePath()`
returns, the output-buffer nesting level is one higher than PHPUnit's baseline.
PHPUnit's `stopOutputBuffering()` detects this and marks the test `testConsideredRisky`
with reason: **"Test code or tested code did not close its own output buffers."**

## Scope — all 151 tests explained, none unrelated

| Source | Count | Mechanism |
|---|---|---|
| `AppointmentsPageTest.php` | 145 | Every describe block except the 4 export tests (below) renders the page via Livewire, hitting the unbalanced `ob_start()`. |
| `Batch4ValidationFixesTest.php` | 5 | All 5 call `Livewire::test(Appointments::class)` directly. |
| `PageStylesInHeadTest.php` | 1 | Full HTTP request to `/physio-dashboard/appointments`, renders the same Livewire page. |
| **Total** | **151** | |

The 4 export tests in `AppointmentsPageTest.php` (2 `exportWeekSchedule`, 2
`exportMonthSchedule`) stayed clean because they never render
`appointments.blade.php` — they hit a direct export route or render
`filament.physio.appointments.week-print` directly, neither of which touches the
`@script` block.

**No test from Patient, Admin, Finance, Exercises, or any domain unrelated to
Appointments/calendar is in this delta.** All 151 trace to Livewire rendering of the
same page.

## Ruled out

- **`.gitignore` adding `/tmp`** — no effect on test execution or output buffering. Not a factor.
- **Vite manifest rebuild** (`appointments-calendar.js` hash change) — `@vite()` only
  emits a `<script>` tag from the manifest; it cannot open or close output buffers.
  Not the mechanism.

## Why the fix resolves it

The new `@script` block is reduced to ~3 lines calling
`window.__apptCalendarInstall($wire)` — it does not contain the literal string
`@script` anywhere inside it (comment or otherwise). Blade compiles exactly one
`@script`/`@endscript` pair, `ob_start()`/`ob_get_clean()` balance, and the risky
flag disappears suite-wide for every test that renders the page.

## Verification

- Full-suite run 1 (Docker PHP 8.4): `2769 passed, 1 failed, 3 skipped, 15151 assertions` (329.53s)
- Full-suite run 2 (Docker PHP 8.4): `2769 passed, 1 failed, 3 skipped, 15151 assertions` (347.31s)
- Two consecutive clean runs, identical counts — baseline accepted per policy.
- Pre-existing failure unchanged: `ClosedCaseReadOnlyTest` (same as before the fix).
- Pre-fix baseline re-run 2026-08-03 (stash-and-compare): `2618 passed, 151 risky,
  3 skipped, 1 failed` — matches the stated baseline exactly. Independently
  verified, not taken on the Phase 2 agent's assertion alone.

## Open items

- [ ] Manual browser verification: SPA nav away/back, Month/Week/Day view switching,
      Add Appointment create flow, Export/Print output.
- [x] Reconcile this baseline against prior known-issue docs — see
      `known-issue-pre-existing-full-suite-failures-2026-08-03.md` (supersedes the
      2026-07-28 doc, which itself superseded 2026-07-22). Not a contradiction —
      three different points in time as the suite grew and failures were fixed.
      Risky tests were never tracked in prior known-issue docs, so the 151 flips
      here are newly-visible, not newly-fixed, defects.
- [ ] Commit (Najdi's decision): `resources/js/filament/appointments-calendar.js`,
      `resources/views/filament/physio/pages/appointments.blade.php`, optionally the
      `.gitignore` `/tmp` line.
