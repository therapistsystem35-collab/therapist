# Lane L-guards (Step 4.2): architecture guard entries with no visual or copy change

Worktree: `.worktrees/l-guards` (s0 content). Written 2026-11-30 about 02:00. Nothing committed or staged.

## Patches (in `locks/overnight/`)
Apply in this order: stale-entries first, then comment-reword (comment-reword is written on top of stale-entries; it does not apply on bare s0).

| Patch | Type | Files |
|---|---|---|
| `l-guards-stale-entries.patch` | 1: entries that no longer match anything | `UiDebtGuardTest.php`, `scripts/ui-debt.sh`, `DesignSystemContractGuardTest.php` |
| `l-guards-comment-reword.patch` | 3: comment-only code change, compiled output identical | `UiDebtGuardTest.php`, `scripts/ui-debt.sh`, `PracticeTab.tsx`, `LocationFormModal.tsx`, `CategoriesTab.tsx` |

## What changed
Stale entries removed:
- `UI_DEBT_PARITY_EXEMPT_FILES` (and the mirrored `parity_exempt` in `scripts/ui-debt.sh`): `pages/patient/CaseDetailPage.tsx` and `pages/physio/settings/RemindersPreview.tsx`. Both files hold 0 tm-, fi-, laralcn- and page-prefix tokens. `RemindersPreview` stays in `string_exempt` (still has 11 JSX text matches) and in the other lists.
- `DESIGN_SYSTEM_PARITY_EXEMPT_FILES`: `pages/physio/settings/booking/TimeOffCard.tsx` and `shells/physio/LocaleToggle.tsx`. With them removed, none of the four failing DesignSystemContract tests gets a new entry (failure output is 606 lines before and after).

Comment rewording (rendered output identical), each lets one UiDebt exempt entry go:
- `PracticeTab.tsx` line 139: `(stg-badge)` -> `(its storage badge)`.
- `LocationFormModal.tsx` line 138: `.appt-location-modal .tm-section` -> `location modal section`.
- `CategoriesTab.tsx` line 24: `(pcd-icon-btn--edit / --danger)` -> `(edit and danger variants)`.
- Entries removed from the UiDebt list and the script: those three files.

## Proof
Pest on the worktree in a throwaway container (testing DB `therapist_testing_lguards`, via `run-locked.sh pest`), `tests/Unit/Architecture`:
- Baseline in the worktree = s0: 6 failed, 115 passed (DataDisplayPrimitive 1, DesignSystemContract 4, UiDebt 1).
- After stale-entries: same 6 failed, 115 passed. UiDebt counts unchanged (tm 2, fi 1, page_prefixes 144).
- After both patches: same 6 failed, 115 passed, same counts. `ui debt script prints the same counts` passes.
- Type 3: `esbuild` minified output of each of the 3 .tsx files is byte-identical (sha1 equal) between s0 and the patched file, so the screenshots cannot differ; no capture run needed.
- `git apply --check`: stale-entries on bare s0 OK; comment-reword on top of stale-entries OK.

## Element checklist
No element styling moved. Only comments changed in the 3 .tsx files (compiled output identical, proven above).

## Checked and left alone (nothing removable at zero change)
- `PortalTokenGuardTest` (17 entries), `DesignSystemTokenGuardTest` (3 besides GlobalPopups), `UiLayerImportGuardTest` (2), `SpaIconImportGuardTest` (3): removing any single entry makes its own test fail, so all are still needed.
- `DesignSystemContractGuardTest`: the other entries still hold raw controls, prefixes, layout classNames or icon sizes. `CaseDetailPage.tsx` still has a raw `<button>` (line 117) so it stays there. `BookingTab.tsx` (`@container`) and `WhereWhenCard.tsx` (`text-destructive`) fail the layout allowlist test without their entry.
- `styling-source-ceilings.php`: every ceiling equals the real count (the guard is two-way) and every listed file exists. Not touched (L-case, L-book, L-picker, L-misc own the CSS ones).
- `page-markup-ceilings.php` already at the real counts (37/53/7/6/3); `react-only-ceilings.php` all 0.
- Not done on purpose (visible or DOM change): `exercise-details` id in `ExerciseDetailsModal`, `physio-dashboard-stats-heading` id in `DashboardPage`, `exercise-row` data hook in `CaseExercisesModal`, booking raw controls, `pt-*` rename, `HomeTherapistCard tm-btn` (class and DOM changes, not provably identical tonight).
- `GlobalPopups.tsx` entries (DSC, DesignSystemToken, InlineStyles) and Sidebar guard paths untouched: they wait for the user.
