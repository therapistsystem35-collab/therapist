# The 6 failing architecture guards (recon only, nothing fixed)

Run: `php artisan test --compact tests/Unit/Architecture` in the app container, 2026-11-30, after S1. Result: 6 failed, 115 passed. The same 6 failed before S1 with the same hit lists.

| # | Guard (test) | Hits | Where |
|---|---|---:|---|
| 1 | `DataDisplayPrimitiveGuardTest` "data display components are built on their shadcn primitives" (line 69) | 2 | `components/common/Pagination.tsx` |
| 2 | `DesignSystemContractGuardTest` "pages and shells use the design system controls" (line 402) | 30 | booking screens, `CaseSessionHistory.tsx`, `HomeTherapistCard.tsx`, `homeClasses.ts` |
| 3 | `DesignSystemContractGuardTest` "pages do not use tm-, fi-, laralcn-, or page-only prefixes" (line 430) | 142 | 135 of them in four patient class-name files under `pages/` |
| 4 | `DesignSystemContractGuardTest` "pages only use layout allowlist classNames" (line 458) | 267 | booking screens (251), patient case and home parts (16) |
| 5 | `DesignSystemContractGuardTest` "pages size icons through the kit" (line 480) | 30 | booking screens (25), `CaseSessionHistory.tsx` (5) |
| 6 | `UiDebtGuardTest` "every ui debt count is 0" (line 225) | tm 2, fi 1, page_prefixes 144 | mostly the same lines as #3 |

## 1. Pagination primitives
- Assertion: `Pagination.tsx` must import `@/components/ui/pagination` and `@/components/ui/button`.
- Cause: the split moved the markup into `FooterPager.tsx`, `NumberedPager.tsx` and `PaginationParts.tsx`. `Pagination.tsx` now only picks a variant. The app is correct; the guard looks at the wrong file.
- Smallest fix (a test edit, needs your OK): in `dataDisplayPrimitiveMap()` replace the `Pagination.tsx` key with `FooterPager.tsx` and `NumberedPager.tsx`, and add both to `dataDisplayRawTagMap()` with the same raw-tag pattern. This checks more than today, not less.

## 2. Raw controls (30)
| File | Hits |
|---|---:|
| `pages/booking/screens/DetailsScreen.tsx` | 5 |
| `pages/booking/screens/parts.tsx` | 5 |
| `pages/patient/components/HomeTherapistCard.tsx` | 5 |
| `booking/screens/CodeScreen.tsx`, `LandingScreen.tsx`, `TakenScreen.tsx`, `TimeScreen.tsx` | 2 each |
| `booking/screens/LocationScreen.tsx`, `ManageScreen.tsx`, `ReviewScreen.tsx` | 1 each |
| `patient/components/CaseSessionHistory.tsx` | 2 |
| `patient/components/homeClasses.ts` (`tm-btn` in two comments, lines 74 and 91) | 2 |

- Smallest fix for `homeClasses.ts`: reword the two comments. Zero visual change. It also clears `tm 2` in #6.
- Smallest honest fix for the rest: kit controls with opt-in look props. This is a real change to the public booking flow and the patient home, and every screen needs a 0 px proof. It is not a one-line job.
- Not recommended: moving the screens to `components/booking/`. The guard only scans `pages/`, so it would pass without the controls changing. Not recommended either: adding files to the exempt list.

## 3. Prefixes (142)
| File | Hits |
|---|---:|
| `patient/components/caseClasses.ts` | 66 |
| `patient/components/homeClasses.ts` | 36 |
| `patient/components/caseModalClasses.ts` | 21 |
| `patient/components/casePainChart.ts` | 12 |
| `HomeTherapistCard.tsx` 4, `CaseSessionHistory.tsx` 2, `booking/screens/parts.tsx` 1 | 7 |

- Cause: nearly all hits are Tailwind token names such as `text-pt-text-muted`. The pattern's look-behind does not exclude `-`, so `pt-text-muted` inside `text-pt-text-muted` matches. They are not legacy page classes.
- Smallest fix with no test edit: move the four class-name files to `components/patient/` and update imports. No output change. Clears 135 of 142.
- Alternative (test edit, needs your OK): add `-` to the look-behind. This would also stop catching a real legacy class written after a hyphen.
- The other 7 are class or hook names in markup. Rename them after checking that no test or harness selector reads them.

## 4. Layout allowlist (267)
- Pages may only write layout classes. The booking screens style text, spacing and size directly: `DetailsScreen` 32, `LandingScreen` 36, `parts` 36, `StatusScreen` 33, `ManageScreen` 31, `DoneScreen` 25, `TakenScreen` 14, `LocationScreen` 14, `TimeScreen` 13, `ReviewScreen` 9, `CodeScreen` 8. Patient: `CaseSessionHistory` 9, `CasePainChartCard` 3, `HomeTherapistCard` 3, `CaseSessionCards` 1.
- Smallest fix: move the presentational blocks into `components/booking/*` and `components/patient/*`, leaving `pages/` as layout. Unlike #2, this is the layering the rule asks for. Zero visual change if class strings move as they are. It is a multi-file refactor.

## 5. Icon sizing (30)
- `className` on a Heroicon in a page: `parts.tsx` 7, `ManageScreen` 5, `CaseSessionHistory` 5, `LandingScreen` 4, `DoneScreen` 3, `DetailsScreen` 2, `LocationScreen` 2, `ReviewScreen` 1, `StatusScreen` 1.
- Smallest fix: the same move as #4 clears these.

## 6. UI debt
- `tm 2`: the two comments in `homeClasses.ts` (see #2).
- `fi 1`: the comment at `homeClasses.ts:53` (`.fi-page-content`). Reword.
- `page_prefixes 144`: the same token names as #3. Moving the four class files out of `pages/` clears most. The guard and `scripts/ui-debt.sh` use their own pattern, so re-count after the move.

## Suggested order
| Step | Clears | Risk |
|---|---|---|
| A. Reword three comments in `homeClasses.ts` | part of #2 and #6 | none |
| B. Guard map for Pagination (your OK) | #1 | none |
| C. Move the four patient class files | most of #3 and #6 | low, import paths only |
| D. Move booking and patient presentational parts into `components/` | #4, #5 | medium, needs full booking and patient 0 px proof |
| E. Kit controls for the raw buttons and inputs | rest of #2 | highest, public booking flow |
