# Known Issue - Pre-existing Full-suite Failures

Recorded: 2026-07-28
Status: Open; current baseline after Batch 1 quick app fixes and Batch 2 test-fixture cleanup.
Supersedes: `known-issue-pre-existing-full-suite-failures-2026-07-26.md` for current baseline tracking. Older files are retained for history.

## Verification

Batch 2 Phase 3 was run in the Docker PHP 8.4 app container, non-parallel. Before each trusted full-suite run, `docker top myproject-app-1 | grep artisan` was checked and no other artisan process was active.

One earlier full-suite attempt during this pass returned 102 failures with widespread schema errors. That run overlapped with external full-suite processes using the same shared `therapist_testing` database and was discarded as contaminated. After those processes cleared, the testing schema was rebuilt with `migrate:fresh` against `therapist_testing`, then the two trusted runs below were executed consecutively.

| Run | Passed | Skipped | Failed | Assertions | Total |
|---|---:|---:|---:|---:|---:|
| Clean run 1 | 2,533 | 3 | 11 | 14,217 | 2,547 |
| Clean run 2 | 2,533 | 3 | 11 | 14,217 | 2,547 |

JUnit comparison:

- `same_sorted=yes`
- `only_run1=0`
- `only_run2=0`

## Known Failing Tests (11)

1. `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients from live data independent of the widget cache`
2. `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it exports inactive patients with the expected headings and full row count`
3. `Tests\Feature\Filament\Physio\AnalysisInactivePatientsTest :: it renders as many inactive patient rows as the flagged count without truncation`
4. `Tests\Feature\Filament\Physio\PatientsListPageTest :: it matches the stored phone when the therapist types a different formatting`
5. `Tests\Feature\Public\HomepageTest :: it escapes admin-entered plan names and descriptions`
6. `Tests\Feature\Public\PoliciesPageTest :: it documents invite-only access and clinical ownership in the terms`
7. `Tests\Feature\Public\PoliciesPageTest :: it exposes the trimmed keyboard-addressable legal document structure`
8. `Tests\Feature\Public\PoliciesPageTest :: it renders the policies page with essential privacy and terms content`
9. `Tests\Feature\Public\PoliciesPageTest :: it states essential privacy boundaries without unsupported legal assurances`
10. `Tests\Feature\Subscriptions\LockedTherapistJobGatingTest :: it mounts ai widget only when addon access is granted`
11. `Tests\Unit\Domains\PatientPortal\PortalAccessBadgeTest :: Portal access badge -> it shows activation pending when guardian logged in but patient has not`

## Notes

- Batch 1 removed six failures from the prior baseline.
- Batch 2 removed 19 test-fixture/test-drift failures from the post-Batch-1 baseline.
- The remaining failures are outside Batch 2 and require later product or architecture decisions, as categorized in `task-all-failures-recon-2026-07-28.md`.
- Do not treat high failure counts with schema errors as this baseline; first check for concurrent `artisan test` processes against the shared database.
