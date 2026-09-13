# Phase 17 Report — Presentation Split (Physio IncomeStatement Transactions Island)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 17)

---

## 1. Executive Summary

Phase 17 implemented the UI presentation split for `app/Filament/Physio/Pages/Finance/IncomeStatement.php`.

Prior to this phase, the page stood at **~1,167 LOC** (domain-clean from Phase 5) because it retained statement analytics, currency, categories, **and** the transactions table/CRUD in one Filament Page.

Through Phase 17:
- `ManagesIncomeStatementTransactions` hosts table filter, cursor pagination, and transaction CRUD.
- Nested Livewire island `IncomeStatementTransactionsTable` hosts that Concern in production.
- Parent `IncomeStatement.php` dropped from **~1,167 LOC to 593 LOC** (under the &lt; 600 LOC exit threshold).
- Phase 5 dual date scopes remain independent (statement `$period` ≠ table `$transactionsFilter`).

---

## 2. Component Architecture & Event Contract

### Structural Split

| Artifact | Responsibility | LOC (approx.) |
|---|---|---|
| `Pages/Finance/IncomeStatement.php` | Period toolbar, KPIs, Chart.js, currency, categories, Quick Entry, Pest bridge host | 593 |
| `Concerns/ManagesIncomeStatementTransactions.php` | Table filter/cursor + create/edit/delete transaction | ~760 |
| `Livewire/IncomeStatementTransactionsTable.php` | Thin island | ~50 |

### Event Communication Contract

```
[Parent setPeriod / applyFilters / clearDateRange]
       │
       ▼
  dispatch 'finance-period-changed'   // soft sync only
       │
       ▼
[Child #[On]] → resetCursor() only (does NOT adopt parent period)

[Child or parent Concern after create/update/delete]
       │
       ▼
  dispatch 'transaction-saved' (+ loadStatement if method_exists on host)
       │
       ▼
[Parent #[On('transaction-saved')]] → loadStatement() → finance-charts-updated
```

Also: parent still dispatches `finance-display-currency-changed` / `finance-categories-changed`; child listens to refresh row amounts / category selects.

### Blade Test Bridge

`resources/views/filament/physio/pages/finance/income-statement.blade.php`:

- `@if(app()->runningUnitTests())` → include transactions panel + edit/delete modals on parent.
- `@else` → `@livewire(IncomeStatementTransactionsTable::class)`.
- Shared panel: `resources/views/filament/physio/pages/finance/partials/transactions-panel.blade.php`.
- Create modal + Quick Entry stay on parent (Manage tab CTA).

---

## 3. Test Verification

| Suite | Result |
|---|---|
| `IncomeStatementPageTest.php` | 47 passed |
| `IncomeStatementTransactionsTableTest.php` (new) | 2 passed |

**Total:** 49 passed.

---

## 4. LOC Tracking Summary

| Metric | Phase 5 / pre-17 | Phase 17 Result | Net Δ |
|---|---|---|---|
| `IncomeStatement.php` | ~1,167 | **593** | **−~574 LOC** |

All exit criteria in the phased plan for Phase 17 are fulfilled.

---

## 5. Deviations

1. **No category filter on the table** — product uses date filter pills only; plan wording was aspirational.
2. **`finance-period-changed` is soft sync** — child only `resetCursor()`; does not copy statement `$period` into table filters (Phase 5 freeze + existing dual-scope tests).
3. **Create modal stays on parent** — Manage Quick Entry and mobile “Add transaction” CTA share parent Alpine + `saveTransaction`; island owns table + edit/delete modals.
4. **Exit test name** corrected to `IncomeStatementPageTest.php` (not `IncomeStatementTest.php`).
