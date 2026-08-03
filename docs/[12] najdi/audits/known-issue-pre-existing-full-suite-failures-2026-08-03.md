# Known Issue - Pre-existing Full-suite Failures

**Recorded:** 2026-08-03
**Status:** Open; current baseline after Appointments SPA calendar fix (risky-test delta resolved).
**Supersedes:** `known-issue-pre-existing-full-suite-failures-2026-07-28.md` (which superseded the 2026-07-22 doc). Older files are retained for history.

## Verification

Two consecutive clean runs in the Docker PHP 8.4 app container, non-parallel.

| Run | Passed | Risky | Skipped | Failed | Assertions | Total |
|---|---:|---:|---:|---:|---:|---:|
| Clean run 1 | 2,769 | 0 | 3 | 1 | 15,151 | 2,773 |
| Clean run 2 | 2,769 | 0 | 3 | 1 | 15,151 | 2,773 |

Run 1: 329.53s. Run 2: 347.31s. Identical counts both runs.

Pre-fix snapshot (2026-08-03 stash-and-compare, before Appointments SPA fix):

| Passed | Risky | Skipped | Failed | Total |
|---:|---:|---:|---:|---:|
| 2,618 | 151 | 3 | 1 | 2,773 |

The +151 passed / −151 risky delta is explained in
`risky-tests-appointments-script-directive-2026-08-03.md` — not newly-fixed failures,
only PHPUnit risky flags cleared.

## Known failing tests (1)

1. `Tests\Feature\Filament\Physio\ClosedCaseReadOnlyTest :: Closed case read-only — case detail → it hides assigned template fill and edit actions on a closed case`
   — fails on `assertSee('Closed case follow-up')` (~line 120).

## History

| Doc | Date | Passed | Failed | Risky | Total |
|---|---|---:|---:|---:|---:|
| known-issue ...2026-07-22 | 2026-07-22 | 2,161 | 27 | not tracked | ~2,191 |
| known-issue ...2026-07-28 | 2026-07-28 | 2,533 | 11 | not tracked | 2,547 |
| **This doc** | **2026-08-03** | **2,769** | **1** | **0** | **2,773** |

These are three different points in time, not a contradiction:

- **Suite grew** — roughly +226 tests between July 28 and Aug 3.
- **Failure count dropped steadily** (27 → 11 → 1) as issues were fixed between
  each snapshot. The July 22 doc listed two `ClosedCaseReadOnlyTest` export-scope
  failures that no longer exist in the file (removed/refactored). The current
  failure is a different test (`it hides assigned template fill and edit actions on
  a closed case`) — likely added or changed since July, not the same defect persisting
  untouched throughout.
- **Risky tests were never tracked** in the July 22 or July 28 docs — they only
  reported passed/failed. 151 tests were silently flagged risky (output-buffer
  imbalance from a false `@script` match — see
  `risky-tests-appointments-script-directive-2026-08-03.md`) and invisible in
  those summaries until the Appointments SPA fix resolved them on 2026-08-03.
  **These 151 are not newly-fixed failures** — they were already passing their
  assertions, just flagged risky by PHPUnit. The single remaining failure
  (`ClosedCaseReadOnlyTest`) is the only true open defect in this baseline.

## Action items

- [ ] Investigate `ClosedCaseReadOnlyTest` as a standalone fix (separate from the
      Appointments SPA work) — confirm whether it is a new regression since July 28
      or drift in assigned-template UI on closed cases.
- [ ] Treat this doc as the current baseline for all future stash-and-compare
      bisects until superseded again.

## Notes

- Do not treat high failure counts with schema errors as this baseline; first check
  for concurrent `artisan test` processes against the shared `therapist_testing`
  database (see July 28 doc).
