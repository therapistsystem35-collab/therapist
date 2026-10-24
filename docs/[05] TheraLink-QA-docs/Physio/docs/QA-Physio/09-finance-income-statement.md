# Physio Panel — Page 9: Finance — Income Statement

`/physio-dashboard/income-statement` — manual income/expense ledger (Accounting / Analytics / Sessions tabs), dual-currency (USD/LBP) display, charts, printable PDF. Category management lives under Settings → Categories.

## 🔒 Security

- Confirm a therapist can't view or manipulate another therapist's transactions or custom categories via a crafted request — this is entirely manual financial data, so scoping bugs here have direct, tangible business-data-leak consequences (a competitor could see another clinic's real revenue).
- Custom category delete — confirm the `CategoryHasTransactionsException` guard is enforced server-side, not just a UI check, so a crafted delete request can't remove a category that's still referenced by transactions and orphan them.
- Confirm system-default categories (`therapist_id = null`) truly cannot be edited or deleted by any therapist via a crafted request, even though they're locked in the UI.
- PDF export — confirm the generated PDF's ownership/date-range parameters are re-validated server-side, not blindly trusting whatever range was requested.

## 🎨 UI

- Dual-currency display — confirm the LBP-equivalent figure is clearly labeled as derived/calculated (not an independently-entered amount), and updates immediately if `lbp_rate` changes in Settings, without requiring a hard page reload.
- Settings → Categories — confirm Accounting tab’s “Manage categories” link opens that section; rename correctly cascades the new label across all historical transactions immediately (list, charts, PDF preview if shown), and delete-blocked state shows a clear, specific reason ("Cannot delete — this category has transactions.").
- Expense breakdown top-4 + Other rollup — confirm the "Other" segment, when clicked/hovered, shows what it's actually composed of (which categories got rolled up), rather than being an opaque unexplained bucket.
- Quick Entry inline custom-category creation — confirm creating a category from within the transaction-entry flow doesn't lose the therapist's already-entered amount/description/date if category creation fails validation.
- Responsive layout across desktop/tablet/phone — confirm the period-scoped Sessions table with cursor pagination remains usable at 375px, and the Settings Categories modals don't clip off-screen on a small viewport.
- Chart re-render after SPA navigation — confirm the confirmed `finance-charts-updated` event pattern actually fires reliably when navigating away and back within the same SPA session, not just on hard reload.

## ⚡ Performance

- Quick Entry Livewire round-trips re-query transactions/categories on every field change (documented, accepted tech debt for Phase 1) — confirm this doesn't degrade into a genuinely sluggish typing experience as a therapist's transaction history grows large over time, since "acceptable at small scale" can quietly become "not acceptable" at real scale.
- Cursor-paginated transaction list — confirm no N+1 per row (e.g. a separate query per transaction to resolve its category name, rather than an eager-loaded join).
- Stat-card-only cache with mutation bust — confirm this cache invalidates correctly on every transaction create/edit/delete without over-invalidating unrelated cached data (e.g. Dashboard's unrelated stat cards) on every single Income Statement edit.
- PDF export for a therapist with years of transaction history and a wide custom date range — confirm generation doesn't time out or load the entire all-time transaction set into memory when only a specific period was requested.

## 🔀 Logic Flow

- Custom category rename after it's been used across many historical transactions, then a new transaction is added using the renamed category the same day — confirm no ambiguity/duplication between "the old name" and "the new name" versions of what should be one single category row.
- Change `lbp_rate` in Settings, then view historical transactions entered under the old rate — confirm historical transactions display using the exchange rate that was in effect at the time they were recorded (if that's the intended design) versus always recalculating with the *current* rate; whichever is correct, verify the actual behavior matches the intended design rather than assuming.
- Amount validation (`must be > 0`) combined with category `type` must match transaction `type` — attempt to submit an income transaction under an expense-only category (or vice versa) via a crafted request, confirm server-side rejection even if the UI's category dropdown already filters by type.
- Period resolution edge cases — a "custom" range that exactly spans a full calendar month, and a "monthly" preset for the current month; confirm these produce identical totals for the same underlying data (a discrepancy here would indicate a period-boundary bug, e.g. an off-by-one on month start/end).
- System default category consolidation history (e.g. the Jun 16 Utilities consolidation from legacy Water/Internet&Phone/Generator-Fuel) — confirm any therapist's pre-existing transactions under the old, now-removed categories were correctly migrated to the new consolidated category, not silently orphaned or left pointing at a category ID that no longer resolves.
