# Transactions Table — Standalone Filter — Phase 1 Recon

Date: 2026-07-28  
Status: **STOP GATE** — read-only recon only. No app/test code changed. Awaiting approval before Phase 2.

## Scope

Map how the Income Statement page currently couples the page-level PERIOD toolbar to the transactions table (and to stats/charts), so Phase 2 can add an independent table-only filter without touching cards/charts/Quick Entry/page-level period.

---

## 1. Transactions table query (Livewire)

| Piece | Detail |
|---|---|
| Component | `app/Filament/Physio/Pages/Finance/IncomeStatement.php` |
| View | `resources/views/filament/physio/pages/finance/income-statement.blade.php` |
| Table card | `.is-card.is-table-card` — header currently shows `$periodRangeLabel` from the **page-level** range |
| Page size | `private const PER_PAGE = 20` |

### State (component-only — not URL-tracked)

```php
public string $period = 'monthly';   // page-level
public string $dateFrom = '';         // page-level custom
public string $dateTo = '';           // page-level custom
public ?string $cursor = null;        // table pagination (comment: not URL-tracked)
public int $currentPage = 1;
```

No `#[Url]`, no `queryString` on this page.

### Table query method (distinct from stats/charts load)

```php
public function getTransactionsProperty(): CursorPaginator
{
    // ...
    [$from, $to] = $this->resolveDateRange();   // ← SAME helper as stats/charts
    return $this->transactionService->listTransactions(
        $therapistId, $from, $to, self::PER_PAGE, $cursorObject,
    );
}

public function getTransactionCountProperty(): int
{
    [$from, $to] = $this->resolveDateRange();   // ← same coupling
    return $this->transactionService->countTransactions($therapistId, $from, $to);
}
```

### Stats/charts load (must stay on page-level range)

```php
public function loadStatement(): void
{
    [$from, $to] = $this->resolveDateRange();
    $statCards = $this->transactionService->getCachedStatCardTotals(...);
    $charts    = $this->transactionService->getChartDataForPeriod(...);
}
```

**Coupling today:** table + count + `periodRangeLabel` + `loadStatement()` all call private `resolveDateRange()`, which reads `$period` / `$dateFrom` / `$dateTo` only.

---

## 2. Weekly = Mon–Sun — where it lives

There is **no named week-boundary helper**. Week bounds are inlined inside `resolveDateRange()`:

```php
private function resolveDateRange(): array
{
    // custom dateFrom+dateTo first...
    $now = Carbon::now();
    return match ($this->period) {
        'weekly' => [
            $now->copy()->startOfWeek(Carbon::MONDAY),
            $now->copy()->endOfWeek(Carbon::SUNDAY),
        ],
        // ...
    };
}
```

Feature test confirms: `Carbon::setTestNow('2026-06-10')` (Wed) → week Jun 8–14  
(`IncomeStatementPageTest` — “lists only transactions in the weekly period”).

**Phase 2 implication:** task asks to reuse an existing helper — none exists. Recommended approach (flag for approval): extract the Mon–Sun pair into a small private/shared method (e.g. `currentWeekRange(): array{0: Carbon, 1: Carbon}`) used by both page-level `weekly` and the new table `weekly` pill — do not invent different week edges.

---

## 3. Custom From/To pattern (page-level)

| Concern | Implementation |
|---|---|
| Inputs | `<input type="date" wire:model.live="dateFrom|dateTo">` |
| Apply | `wire:click="applyFilters"` → `applyCustomDateRangeOrNotify(...)` |
| Clear | `clearDateRange()` clears both + `resetCursor()` + `loadStatement()` |
| Enable Apply | `canApplyCustomDateRange()` — both sides non-blank |
| Trait | `App\Filament\Concerns\ValidatesCustomDateRangeApply` |

Validation behavior (`ValidatesCustomDateRangeApply`):

1. Both blank → no-op (return).
2. Incomplete (one blank) → clear both, danger toast “Incomplete date range…”, no apply.
3. `dateFrom > dateTo` (string compare on `Y-m-d`) → clear both, danger toast “Invalid date range…”, no apply.
4. Else → run callback (`resetCursor` + `loadStatement`).

Pill click (`setPeriod`) clears `dateFrom`/`dateTo` and applies immediately (Pattern C: pills immediate; custom needs Apply).

**Surprise for table filter:** the trait is hard-wired to `$this->dateFrom` / `$this->dateTo`. It cannot be reused as-is for `transactionsFilterFrom` / `transactionsFilterTo`. Options for Phase 2 approval:

- **A.** Generalize the trait to accept property names / getters (touches Analytics/Analysis too — broader).
- **B.** Duplicate the same validation rules in table-scoped apply/clear methods (local, mirrors trait behavior).
- Prefer **B** unless product wants a shared refactor in this task.

---

## 4. Cursor pagination reset

```php
public function resetCursor(): void
{
    $this->cursor = null;
    $this->currentPage = 1;
}
```

Already called when page-level period/custom range changes (`setPeriod`, `applyFilters`, `clearDateRange`) and after create/delete transaction.

**Phase 2:** call the same `resetCursor()` when table filter / table custom range changes — do not invent a second reset. Note: today `setPeriod` also calls `loadStatement()`; table-filter changes must **not** call `loadStatement()` (stats/charts stay put).

Pagination itself is independent of the date filter: cursor only advances via `nextPage` / `previousPage` / `prevPage` mutating `$cursor` + `$currentPage`. `all` needs no special cursor logic once the list query omits the date WHERE.

---

## 5. “Monthly” convention

Default: `$period = 'monthly'`.

In `resolveDateRange()` default branch:

```php
default => [
    $now->copy()->startOfMonth(),
    $now->copy()->endOfMonth(),
],
```

= **current calendar month**, not rolling 30 days.  
New table filter default `transactionsFilter = 'monthly'` matches this and today’s default table contents until the therapist changes the table filter.

---

## 6. Existing “All” / unbounded range?

**None** on Income Statement.

- No pill / period value for `all`.
- `resolveDateRange()` always returns a concrete `[Carbon, Carbon]`.
- Repo always applies `whereBetween('transaction_date', ...)`.

`all` is new behavior for the table path only.

---

## 7. Repository / service signatures (table path)

```php
// ITransactionService
public function listTransactions(
    int $therapistId,
    Carbon $from,
    Carbon $to,
    int $perPage = 20,
    ?Cursor $cursor = null,
): CursorPaginator;

public function countTransactions(int $therapistId, Carbon $from, Carbon $to): int;

// TransactionRepository::listForTherapist / countForTherapistInPeriod
->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()])
```

**Always requires from/to.** Cursor pagination already works for any matching set (20/page).

### Phase 2 signature options (flag)

To support `all` without faking a huge range:

1. **Nullable range** — `?Carbon $from = null, ?Carbon $to = null`; omit `whereBetween` when either/both null (or when a dedicated flag is set).
2. **Overload / second method** — e.g. `listAllForTherapist(...)` without dates — more duplication.

Recommendation: option 1 on `listTransactions` / `countTransactions` / repo counterparts — only the table path passes nulls for `all`; stats/charts keep always-bounded calls. Update `TransactionListPaginationTest` coverage for the unbounded case.

---

## 8. UI placement today

Page-level toolbar (`.is-toolbar`): Period pills Weekly / Monthly / Yearly + Date range Apply + Display currency + Export.

Transactions card (`.is-table-card` → `.is-table-header`): title + `$periodRangeLabel` only — **no local filter yet**. Phase 2 filter row belongs here, not in `.is-toolbar`.

Empty-state copy still says “change the period filter” — may need a light wording tweak when table has its own filter (optional, flag).

---

## 9. Existing tests that assume table = page period

`tests/Feature/Filament/Physio/IncomeStatementPageTest.php`:

- `lists only transactions in the weekly period` — `setPeriod('weekly')` then asserts table count.
- `lists only transactions in the yearly period` — same pattern.
- `resets cursor when period changes` — page-level period → `resetCursor`.
- Default assert `period === 'monthly'`.

After Phase 2, page-level period must **not** change table results; those tests need retargeting to the new table filter APIs (and new independence tests as specified in Phase 3).

`tests/Unit/Domains/Finance/TransactionListPaginationTest.php` — exercises `listForTherapist($from, $to, …)` only; add unbounded case if signature allows nulls.

---

## Surprises summary

1. **Single shared `resolveDateRange()`** feeds table, count, label, and stats/charts — splitting is the core change.
2. **No dedicated week helper** — Mon–Sun is inline; extract for reuse rather than re-coding.
3. **`ValidatesCustomDateRangeApply` is bound to `dateFrom`/`dateTo`** — not drop-in for table properties.
4. **Repo always `whereBetween`** — `all` needs a small signature/query change (nullable range).
5. **No existing `all` path.**
6. **Table header label is page-level** — should switch to table-filter range label (or dual labels) so UI doesn’t lie when ranges diverge.
7. Existing feature tests couple table assertions to `setPeriod` — expect Phase 3 updates.

---

## Recommended Phase 2 shape (for approval)

1. Add `$transactionsFilter` / `$transactionsFilterFrom` / `$transactionsFilterTo` (names as in task — no collision with `$period` / `$dateFrom` / `$dateTo`).
2. Add `resolveTransactionsDateRange(): ?array{0: Carbon, 1: Carbon}` (`null` = all / unbounded).
3. Extract `currentWeekRange()` (or equivalent) for both page weekly and table weekly.
4. `getTransactionsProperty` / `getTransactionCountProperty` use table range only; call `resetCursor()` on table filter changes; **do not** call `loadStatement()`.
5. `loadStatement()` continues to use page-level `resolveDateRange()` unchanged.
6. Nullable from/to (or omit WHERE) on list/count service+repo for `all`.
7. Table custom Apply: mirror `ValidatesCustomDateRangeApply` behavior on the new property names (local methods unless trait generalization is approved).
8. UI: pills + From/To inside `.is-table-header` / table card only.

---

## Stop gate

Phase 1 complete. **No implementation until Najdi approves Phase 2**, including:

- Extract week helper vs duplicate Carbon lines.
- Trait generalization vs local duplicate validation for table custom dates.
- Nullable `from`/`to` on list/count vs a separate “list all” method.
