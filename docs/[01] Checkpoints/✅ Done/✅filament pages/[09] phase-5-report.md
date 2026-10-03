# Phase 5 report — Income statement period report

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 5

---

## What changed

### Domain (new)

| Piece | Path |
|-------|------|
| Report Query | `app/Domains/Finance/Queries/GetIncomeStatementPeriodReportQuery.php` |
| Period criteria / range | `IncomeStatementPeriodCriteria`, `IncomeStatementPeriodRange` |
| Period resolver | `app/Domains/Finance/Support/IncomeStatementPeriodResolver.php` |
| Table filter criteria | `TransactionsTableFilterCriteria` |
| Table date resolver | `app/Domains/Finance/Support/TransactionsTableDateRangeResolver.php` |

Uses existing `IncomeStatementData` + cached `getCachedStatCardTotals` / `getChartDataForPeriod` (same behaviour as the page).

### Policy

- `TransactionPolicy::viewStatement` (physio)
- `loadStatement` calls `$this->authorize('viewStatement', Transaction::class)`
- `persistDisplayCurrency` authorizes `update` on therapist profile

### Page thinned

`IncomeStatement`:

- Statement load → Query + map to `$statementData` + `finance-charts-updated`
- Dual scopes preserved (statement period ≠ table filter)

---

## Behaviour freeze

| Concern | Freeze |
|---------|--------|
| Buckets | weekly→day, monthly→week, yearly→month, custom→day |
| Week | Mon–Sun |
| Chart event | `finance-charts-updated` |
| Table filter | Independent of `$period` |

---

## Tests

| Suite | Result |
|-------|--------|
| `tests/Unit/Finance/IncomeStatementPeriodResolverTest` | ✅ 6 |
| `FinancePoliciesTest` | ✅ 4 |
| `IncomeStatementPageTest` | ✅ 43 |

---

## Exit criteria

- [x] Statement assembly outside Page
- [x] Authorize on load + mutations
- [x] Pest green

**Next:** Phase 6 — Case detail + session panel
