# Wave 0 item 3: tsc, Vitest, guards, Pest, budget (tonight)

Run on the final merged tree in `/home/user/myproject` (byte-equal to `.worktrees/s0`), 00:38 to 01:00 on 2026-11-30. Nothing was changed in the repo. Logs: `/home/user/playwright-verify/locks/overnight/w0-tests/`.

## Result

**No new failure.** Every failing test is in the known list. Pest is one test better than the previous final run (see below).

| Check | Previous final | Tonight run 1 | Tonight run 2 |
|---|---|---|---|
| tsc (`tsconfig.json`) | 0 errors | 0 errors | 0 errors |
| tsc (`tsconfig.renderer.json`) | not logged separately | 0 errors | 0 errors |
| Vitest (`CI=true`) | 42 failed / 11 files, 2,452 passed | 42 failed / 11 files, 2,452 passed | 42 failed / 11 files, 2,452 passed |
| Architecture guards (`tests/Unit/Architecture`) | 6 failed / 115 passed | 6 failed / 115 passed | not repeated (the guards also run inside Pest) |
| Pest full (`--parallel --processes=4 --exclude-testsuite=Browser`) | 12 failed / 35 skipped / 5,987 passed (both runs) | 11 failed / 35 skipped / 5,988 passed | 11 failed / 35 skipped / 5,988 passed (identical list) |
| Bundle budget | FAIL (total 7,700.5 KB; 3 portal sheets; `home` CSS 100.1 KB) | FAIL, same 5 reasons (total 7,701.3 KB) | same as run 1 |

Notes:
- The first Vitest run in `final-tests/vitest.log` had 45 failed / 12 files (three `portalSources.test.ts` failures). The second run, `vitest2.log`, had 42 / 11. Tonight's two runs match the second one test for test, so those three are not an issue on this tree.
- tsc and Vitest ran through `run-locked.sh heavy`, Pest through `run-locked.sh pest` in `myproject-app-1`. No OOM (no exit 137). One other lane (w3-pest) held the pest lock for a short time; my runs waited for it and its tests use their own database.
- How the previous runs were invoked was not logged in full. I used: `npx tsc --noEmit -p tsconfig.json`, `CI=true npx vitest run --config vitest.config.ts`, `php artisan test tests/Unit/Architecture` and the full Pest command from the plan.

## Pest: the one difference

`Tests\Unit\Architecture\DesignSystemTokenGuardTest > status badge…` failed in the previous final Pest run and passes tonight. It matches the note in `react-full-flow-final.md` §3: a guard fix after that run took the architecture count from 7 to 6. The tonight Pest total is therefore 11, not 12.

## Pest: failing tests (11, same in both runs, all known)

| Test | Where | Known |
|---|---|---|
| `Tests\Feature\Api\LoginSpaTest` > it hands the login page the main… | `tests/Feature/Api/LoginSpaTest.php:195` | yes, A1 recon (5 Feature tests) |
| `Tests\Feature\Api\PhysioAssignedTemplatesTest` > it rejects a nest… | Feature | yes, A1 recon |
| `Tests\Feature\Api\PhysioSessionExercisesTest` > it can switch the… | `PhysioSessionExercisesTest.php:174` (shared line) | yes, A1 recon |
| `Tests\Feature\Api\PhysioSessionExercisesTest` > it only acc… (Error) | same file | yes, A1 recon |
| `Tests\Feature\Api\PhysioSettingsTest` > it returns the… (Exception) | Feature | yes, A1 recon |
| `Tests\Unit\Architecture\DataDisplayPrimitiveGuardTest` > data display components are built on their shadcn primitives | `:69` | yes, failed at HEAD |
| `Tests\Unit\Architecture\DesignSystemContractGuardTest` > pages and shells use the design system controls | `:404` | yes |
| `Tests\Unit\Architecture\DesignSystemContractGuardTest` > pages do not use tm-, fi-, laralcn-, or page-only prefixes | `:432` | yes |
| `Tests\Unit\Architecture\DesignSystemContractGuardTest` > pages only use layout allowlist classNames | `:460` | yes |
| `Tests\Unit\Architecture\DesignSystemContractGuardTest` > pages size icons through the kit, not on the Heroicon | `:482` | yes |
| `Tests\Unit\Architecture\UiDebtGuardTest` > every ui debt count is 0 | `:230` | yes |

The six architecture ones are exactly the 6 guard failures (the list in `locks/arch-cum.failed`). The list is identical to the previous final run minus the `DesignSystemTokenGuardTest` entry.

## Vitest: failing tests (42 in 11 files, same in both runs, identical to the previous second run)

| File | Failed | Known |
|---|---|---|
| `spa/pages/physio/Subscription.test.tsx` | 24 (history 8, plan 13, tab in the URL 3) | yes |
| `spa/pages/physio/AppointmentsPage.test.tsx` | 7 (calendar feed 2, header and toolbar 2, small-screen agendas 3) | yes |
| `renderer/registry/marketing.test.ts` | 2 (`marketing.home renders its fixture` en, ar) | yes |
| `renderer/registry/print.test.ts` | 2 (`appointments-schedule renders its fixture` en, ar) | yes |
| `spa/lib/i18n/messages.test.ts` | 1 (loadGroups > refuses a group the browser does not ship) | yes |
| `spa/pages/physio/IncomeStatementPage.test.tsx` | 1 (maps a stale analytics tab value to Accounting) | yes |
| `spa/pages/physio/exercises/PhysioExercisesPage.test.tsx` | 1 (puts one pin on an own card, none on a library card, and labels Deactivate) | yes |
| `spa/pages/physio/patients/CaseDetailPage.test.tsx` | 1 (from 1280px: opens another row beside the list…) | yes |
| `spa/pages/physio/patients/case/session/SessionExercisesSection.test.tsx` | 1 (adds an exercise from the library with its dose) | yes |
| `spa/pages/physio/settings/ProfileTab.test.tsx` | 1 (shows one Profile card with the photo block first…) | yes |
| `spa/shells/physio/GlobalPopups.test.tsx` | 1 (opens on demand and shows the day) | yes |

Full per-test names: `grep '^ FAIL' vitest1.log` in the log folder.

## Bundle budget: caveat

`public/build` in the main checkout is a stale build from 2026-11-29 13:35, and building there would change files, so I did not rebuild. I ran the unchanged `scripts/check-build-budget.mjs` from a scratch root whose `public/build` points at the s0 build (`.worktrees/s0/storage/app/css-b0/s0`, built tonight by lane S0a). That is a harness build of the s0 tree, so sizes may differ a little from a plain `npm run build`.

| Item | Previous final | Tonight (s0 build) |
|---|---|---|
| Vite total (limit 6,347.7 KB) | 7,700.5 KB | 7,701.3 KB |
| patient.css (limit 146.5 KB) | 415.3 KB | 421.8 KB |
| physio.css | 419.4 KB | 421.3 KB |
| admin.css | 347.3 KB | 347.9 KB |
| booking.css | 127.0 KB | 125.4 KB |
| auth.css | 100.6 KB | 97.3 KB |
| public.css | 84.9 KB | 81.4 KB |
| site `home` CSS (limit 98.1 KB) | 100.1 KB | 100.1 KB |

The failures are the same five as before (total, three portal sheets, `home` CSS). They are known and the budget numbers are not to be changed tonight. The size shifts are small and most likely brand blue (the previous build was the merged tree without it). The reference build for the baseline-3 run should be treated as the real budget input when a plain Vite build of s0 is available.

## New failures

None.
