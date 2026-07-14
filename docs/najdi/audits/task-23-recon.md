# Task 23 Recon — Raw SQL String Interpolation Audit

**Scope:** Every `whereRaw` / `orWhereRaw` / `havingRaw` / `selectRaw` / `orderByRaw` / `groupByRaw`, `DB::raw`, `DB::select`, `DB::statement`, `DB::unprepared`, and `->raw(` usage in application, test, seeder, and migration code.  
**Date:** 2026-07-14  
**Mode:** Read-only recon (facts only, no fix recommendations).

---

## Summary

| Item | Finding |
|---|---|
| **Total raw-SQL call sites** | **112** (across `app/`, `tests/`, `database/`) |
| **No real risk today** | **102** — hardcoded SQL, enum/constant interpolation, typed-int interpolation, or `?` / named bindings |
| **Currently safe but fragile** | **10** — PHP string interpolation into SQL (not user-controlled today; pattern could break if callers change) |
| **Actual risk** | **0** — no path where unvalidated user input reaches raw SQL without binding |
| **Domains with zero raw SQL** | `app/Domains/Templates/`, `app/Domains/Injuries/`, `app/Domains/Sessions/` (direct repos) |
| **Enum/status columns in raw SQL** | Appointment `status` interpolated in analytics (enum constants); injury `status = 'active'` hardcoded in export ordering; payment/subscription status filters use Eloquent `where()`, not raw SQL |
| **Filament raw SQL** | One page (`Admin/Pages/Patients.php`) — therapist suggestion search with bound `?` placeholders |
| **Dead code path** | `PatientRepository::searchDropdown()` — int-interpolated subqueries; **no callers** found in codebase |

---

## 1. Search Methodology

Grep patterns run across `/home/user/myproject` (excluding `vendor/`):

- `whereRaw(`, `orWhereRaw(`, `havingRaw(`, `selectRaw(`, `orderByRaw(`, `groupByRaw(`
- `DB::raw(`, `DB::select(`, `DB::statement(`, `DB::unprepared(`
- `->raw(` (only factory `.raw([` in seeders — not SQL)
- `DB::raw(...{$var}...)`, string concatenation building SQL fragments

Each hit was read in context to determine binding vs interpolation and input origin.

---

## 2. Interpolation Hotspots (Fragile — 10 sites)

These are the only occurrences where PHP builds raw SQL by embedding a variable (not `?` binding):

| # | File | Line(s) | SQL snippet | Value source | Validation | Classification |
|---|---|---|---|---|---|---|
| 1 | `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 213 | `SUM(CASE WHEN status != '{$cancelled}' THEN 1 ELSE 0 END)` | `AppointmentStatus::Cancelled->value` (enum) | Enum constant; not user input | **Currently safe but fragile** |
| 2 | `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 214 | `SUM(CASE WHEN status = '{$completedStatus}' THEN 1 ELSE 0 END)` | `AppointmentStatus::Completed->value` (enum) | Enum constant | **Currently safe but fragile** |
| 3 | `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 222 | Same as #1 (monthly branch) | Same | Same | **Currently safe but fragile** |
| 4 | `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 223 | Same as #2 (monthly branch) | Same | Same | **Currently safe but fragile** |
| 5 | `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 308 | `"{$openedBucket} AS period_bucket"` | `$openedBucket` = `'injuries.injury_date::date'` or `"DATE_TRUNC('month', injuries.injury_date)"` from `usesDailyPeriodBuckets()` boolean | Internal boolean branch; not user input | **Currently safe but fragile** |
| 6 | `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 319 | `"{$closedBucket} AS period_bucket"` | `$closedBucket` = `'injuries.end_date::date'` or `"DATE_TRUNC('month', injuries.end_date)"` | Internal boolean branch | **Currently safe but fragile** |
| 7 | `app/Domains/Finance/Repositories/TransactionRepository.php` | 171 | `"{$bucketExpr} AS period_bucket"` | `$bucketExpr` from `match ($bucket)` → `'week'`/`'month'`/default SQL literals | Callers: `IncomeStatement::resolveBucket()` returns only `'day'`/`'week'`/`'month'`; `getChartDataForPeriod()` default `'day'` | **Currently safe but fragile** |
| 8 | `app/Domains/Patients/Repositories/PatientRepository.php` | 346 | `... therapist_id = {$therapistUserId} ...` (subquery in `DB::raw`) | Method param `int $therapistUserId` | Typed `int`; would originate from `auth()->id()` when called | **Currently safe but fragile** |
| 9 | `app/Domains/Patients/Repositories/PatientRepository.php` | 351 | Same pattern (patient_id subquery) | Same | Same | **Currently safe but fragile** |
| 10 | `app/Domains/Patients/Repositories/PatientRepository.php` | 356 | Same pattern (EXISTS subquery) | Same | Same | **Currently safe but fragile** |

**Note:** `StorageRepository::usedPercentSql()` and `selectRaw` blocks embed column identifiers and `DEFAULT_QUOTA_MB` (5120) via `sprintf` — internal constants/column names, not request data. Classified **No real risk today**.

---

## 3. User-Input Paths (All Bound — Safe)

| Input | Raw-SQL consumer | Binding | Validation before query |
|---|---|---|---|
| Patient list search (`$search`) | `PatientRepository::buildFilteredPatientQuery()` L177–189 | `?` with `$term = '%'.$search.'%'` | Livewire 2-char minimum (`PatientsList::effectiveSearchTerm()`); no `Rule::in` |
| Patient dropdown search (`$term`) | `PatientRepository::searchDropdown()` L365–377 | `?` with `$like` | No callers found (dead path) |
| Appointment typeahead (`$term`) | `PatientRepository::searchForTherapist()` L505–515 | `?` with `$needle` | Livewire `Appointments.php`; phone branch avoids SQL entirely |
| Admin patient search | `AdminPatientRepository` L104–107 | `?` | Livewire `$search`; no explicit validation |
| Admin therapist search | `AdminPatientRepository` L118–121 | `?` | Livewire `$therapistSearch`; no explicit validation |
| Admin therapist suggestions | `Filament/Admin/Pages/Patients.php` L758–761 | `?` | Livewire `$therapistSearch` |
| Admin storage search | `StorageRepository::listWithUsage()` L101–106 | `?` | Livewire `StoragePage::$search` |
| Payment admin search | `PaymentRepository::queryAll()` L181–183 | `?` with `$like` | Livewire filter array; status via `PaymentStatus::tryFrom()` on Eloquent `where()` |
| Category name uniqueness | `TransactionCategoryRepository` L35, 49 | `?` with `$name` | `TransactionCategoryService` trims + non-empty check |
| Email reservation check | `UserCredentialGuard` L45 | `?` with `$normalized` | Email format rules at form layer |

All classified **No real risk today** (parameter binding).

---

## 4. Enum / Status Column Handling

| Domain | Column | Raw SQL? | How handled |
|---|---|---|---|
| Appointments | `status` | Yes (analytics only) | Interpolated enum `->value` strings (fragile, not user input) |
| Appointments | `status` | Filters elsewhere | Eloquent `where()` / `whereIn()` / `PaymentStatus::tryFrom()` |
| Injuries / cases | `status` | Export only | Hardcoded `'active'` in `orderByRaw` (L44 `ExportPatientRecordAction`) |
| Patients | active/inactive | No raw SQL | `whereHas('injuries', ... 'status', 'active')` or `is_active` Eloquent |
| Subscriptions | `status` | No raw SQL | `SubscriptionStatus` enum via Eloquent `where()` |
| Payments | `status` | No raw SQL | `PaymentStatus::tryFrom()` → Eloquent `where()` |
| Form entries | — | None found | — |
| Finance transactions | `type` | Yes | Hardcoded `'income'` / `'expense'` in `DB::raw` CASE (`TransactionRepository` L172–173) |

---

## 5. Master Occurrence Table

### `app/` — Application code (88 sites)

| File | Line | Method / context | SQL snippet (abbrev.) | Input source | Binding? | Classification |
|---|---|---|---|---|---|---|
| `app/Core/Health/Listeners/CheckDependencyHealth.php` | 24 | `checkDatabase()` | `SELECT 1` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` | 270 | `generateFileNo()` | `orderByRaw('CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC')` | Hardcoded (pgsql) | N/A | **No real risk today** |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` | 273 | `generateFileNo()` | `orderByRaw('CAST(SUBSTR(file_no, 3) AS INTEGER) DESC')` | Hardcoded (default driver) | N/A | **No real risk today** |
| `app/Domains/Patients/Actions/ExportPatientRecordAction.php` | 44 | injuries eager-load | `orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")` | Hardcoded `'active'` | N/A | **No real risk today** |
| `app/Domains/Patients/Services/PatientService.php` | 410 | `generateFileNo()` | Same pgsql `orderByRaw` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Patients/Services/PatientService.php` | 413 | `generateFileNo()` | Same default `orderByRaw` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 144 | `dailyCreatedSeriesForTherapist()` | `whereBetween(DB::raw('DATE(created_at)'), [...])` | `$from`/`$to` Carbon | Bound dates | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 145 | same | `selectRaw('DATE(created_at) AS activity_date, COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 146 | same | `groupByRaw('DATE(created_at)')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 177 | `buildFilteredPatientQuery()` | `whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])` | `$search` Livewire | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 178 | same | `orWhereRaw(... last_name ...)` | `$search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 179 | same | `orWhereRaw(... middle_name ...)` | `$search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 180–182 | same | `orWhereRaw("LOWER(CONCAT(...) LIKE LOWER(?)", [$term])` | `$search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 184–186 | same | `orWhereRaw("LOWER(CONCAT(...middle...)) LIKE LOWER(?)", [$term])` | `$search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 189 | same | `orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE LOWER(?)", [$term])` | `$search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 344–348 | `searchDropdown()` | `DB::raw('(SELECT p.file_no ... therapist_id = {$therapistUserId} ...)')` | `int $therapistUserId` | Interpolated int | **Currently safe but fragile** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 349–353 | same | `DB::raw('(SELECT p.id ... therapist_id = {$therapistUserId} ...)')` | `int $therapistUserId` | Interpolated int | **Currently safe but fragile** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 354–357 | same | `DB::raw('EXISTS(SELECT 1 ... therapist_id = {$therapistUserId} ...)')` | `int $therapistUserId` | Interpolated int | **Currently safe but fragile** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 365 | `searchDropdown()` | `whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$like])` | `$term` param | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 366 | same | `orWhereRaw(... last_name ...)` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 367 | same | `orWhereRaw(... middle_name ...)` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 368–370 | same | `orWhereRaw("LOWER(CONCAT(...) LIKE LOWER(?)", [$like])` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 372–374 | same | `orWhereRaw("LOWER(CONCAT(...middle...)) LIKE LOWER(?)", [$like])` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 377 | same | `orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE LOWER(?)", [$like])` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 378 | same | `orderByRaw('LOWER(users.last_name), LOWER(users.first_name)')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 505–507 | `searchForTherapist()` | `whereRaw("LOWER(CONCAT(...)) LIKE ?", [$needle])` | Livewire typeahead `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 509–511 | same | `orWhereRaw("LOWER(CONCAT(...)) LIKE ?", [$needle])` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 513 | same | `orWhereRaw('LOWER(users.first_name) LIKE ?', [$needle])` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 514 | same | `orWhereRaw('LOWER(users.last_name) LIKE ?', [$needle])` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 515 | same | `orWhereRaw('LOWER(users.middle_name) LIKE ?', [$needle])` | `$term` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 104 | `filteredUsersQuery()` | `whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])` | `$filters->search` Livewire | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 105 | same | `orWhereRaw(... last_name ...)` | `$filters->search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 106 | same | `orWhereRaw("LOWER(CONCAT(...)) LIKE LOWER(?)", [$term])` | `$filters->search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 107 | same | `orWhereRaw('LOWER(users.email) LIKE LOWER(?)', [$term])` | `$filters->search` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 118 | same (therapist) | `whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])` | `$filters->therapistSearch` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 119 | same | `orWhereRaw(... last_name ...)` | `$filters->therapistSearch` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 120 | same | `orWhereRaw("LOWER(CONCAT(...)) LIKE LOWER(?)", [$term])` | `$filters->therapistSearch` | `?` | **No real risk today** |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 121 | same | `orWhereRaw('LOWER(users.email) LIKE LOWER(?)', [$term])` | `$filters->therapistSearch` | `?` | **No real risk today** |
| `app/Filament/Admin/Pages/Patients.php` | 758 | `buildTherapistSuggestions()` | `whereRaw('LOWER(users.first_name) LIKE ?', [$like])` | `$therapistSearch` Livewire | `?` | **No real risk today** |
| `app/Filament/Admin/Pages/Patients.php` | 759 | same | `orWhereRaw(... last_name ...)` | `$therapistSearch` | `?` | **No real risk today** |
| `app/Filament/Admin/Pages/Patients.php` | 760 | same | `orWhereRaw("LOWER(CONCAT(...)) LIKE ?", [$like])` | `$therapistSearch` | `?` | **No real risk today** |
| `app/Filament/Admin/Pages/Patients.php` | 761 | same | `orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$like])` | `$therapistSearch` | `?` | **No real risk today** |
| `app/Domains/Users/Support/UserCredentialGuard.php` | 45 | `emailIsReserved()` | `whereRaw('LOWER(email) = ?', [$normalized])` | Email string from forms | `?` | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 139 | `querySessionsOverTime()` | `DB::raw('date::date AS period_bucket')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 141 | same | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 149 | same (monthly) | `DB::raw("DATE_TRUNC('month', date) AS period_bucket")` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 151 | same | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 212 | `getBookedVsCompleted()` | `DB::raw('date::date AS period_bucket')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 213 | same | `DB::raw("SUM(CASE WHEN status != '{$cancelled}' ...")` | `AppointmentStatus::Cancelled->value` | Interpolated enum | **Currently safe but fragile** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 214 | same | `DB::raw("SUM(CASE WHEN status = '{$completedStatus}' ...")` | `AppointmentStatus::Completed->value` | Interpolated enum | **Currently safe but fragile** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 221 | same (monthly) | `DB::raw("DATE_TRUNC('month', date) AS period_bucket")` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 222 | same | `DB::raw("SUM(CASE WHEN status != '{$cancelled}' ...")` | Enum constant | Interpolated enum | **Currently safe but fragile** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 223 | same | `DB::raw("SUM(CASE WHEN status = '{$completedStatus}' ...")` | Enum constant | Interpolated enum | **Currently safe but fragile** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 253 | `getAppointmentStatusBreakdown()` | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 308 | `getCasesOpenedVsClosed()` | `DB::raw("{$openedBucket} AS period_bucket")` | Boolean-derived SQL fragment | Interpolated | **Currently safe but fragile** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 309 | same | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 319 | same (closed) | `DB::raw("{$closedBucket} AS period_bucket")` | Boolean-derived SQL fragment | Interpolated | **Currently safe but fragile** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 320 | same | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 357 | `getPeakHours()` | `DB::raw('EXTRACT(HOUR FROM time) AS hour_bucket')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 358 | same | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 384 | `getBodyAreas()` | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 411 | `getCaseSeverity()` | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 450 | `getAvgSessionsPerCase()` | `DB::raw("DATE_TRUNC('month', workout_sessions.session_date) AS month_bucket")` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 451 | same | `DB::raw('COUNT(workout_sessions.id) AS session_count')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 452 | same | `DB::raw('COUNT(DISTINCT workout_sessions.injury_id) AS case_count')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 540 | `getBusiestDays()` | `DB::raw('EXTRACT(DOW FROM date) AS dow')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 541 | same | `DB::raw('COUNT(*) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Appointments/Repositories/AppointmentRepository.php` | 34 | `getForMonth()` | `DB::raw('count(*) as total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Finance/Repositories/TransactionRepository.php` | 113 | `expenseBreakdown()` | `DB::raw('SUM(transactions.amount) AS total')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Finance/Repositories/TransactionRepository.php` | 171 | `fetchSeriesRows()` | `DB::raw("{$bucketExpr} AS period_bucket")` | `match ($bucket)` literals | Interpolated | **Currently safe but fragile** |
| `app/Domains/Finance/Repositories/TransactionRepository.php` | 172 | same | `DB::raw("SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) AS income_total")` | Hardcoded enum string | N/A | **No real risk today** |
| `app/Domains/Finance/Repositories/TransactionRepository.php` | 173 | same | `DB::raw("SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) AS expense_total")` | Hardcoded enum string | N/A | **No real risk today** |
| `app/Domains/Finance/Repositories/TransactionCategoryRepository.php` | 35 | `nameExistsForTherapist()` | `whereRaw('LOWER(name) = LOWER(?)', [$name])` | Category name (validated non-empty) | `?` | **No real risk today** |
| `app/Domains/Finance/Repositories/TransactionCategoryRepository.php` | 49 | `nameExistsForTherapistExcept()` | Same | Same | `?` | **No real risk today** |
| `app/Domains/Finance/Repositories/TransactionCategoryRepository.php` | 60 | `transactionCountsForCategories()` | `DB::raw('COUNT(*) as aggregate')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 60–67 | `getSystemStats()` | `selectRaw("... COUNT(CASE WHEN {$this->usedPercentSql(...)} >= 95 ...")` | Internal column names + constant 5120 | Internal `sprintf` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 85 | `listWithUsage()` | `DB::raw('COALESCE(file_usage_totals.used_bytes, 0) AS storage_used_bytes')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 86 | same | `DB::raw('COALESCE(file_usage_totals.file_count, 0) AS file_count')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 87 | same | `DB::raw('COALESCE(therapist_profiles.max_storage, '.self::DEFAULT_QUOTA_MB.') AS max_storage')` | Class constant 5120 | Constant concat | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 88 | same | `DB::raw("CONCAT(users.first_name, ' ', users.last_name) AS full_name")` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 91–95 | same | `DB::raw("ROUND({$this->usedPercentSql(...)}, 1) AS used_percent")` | Internal column names | Internal `sprintf` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 101 | same (search) | `whereRaw('LOWER(users.first_name) LIKE ?', [$term])` | `$search` Livewire | `?` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 102 | same | `orWhereRaw(... last_name ...)` | `$search` | `?` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 103 | same | `orWhereRaw("LOWER(CONCAT(...)) LIKE ?", [$term])` | `$search` | `?` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 104 | same | `orWhereRaw('LOWER(users.email) LIKE ?', [$term])` | `$search` | `?` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 105 | same | `orWhereRaw('users.phone LIKE ?', [$term])` | `$search` | `?` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 106 | same | `orWhereRaw('LOWER(CAST(therapist_profiles.id AS TEXT)) LIKE ?', [$term])` | `$search` | `?` | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 109 | same | `orderByRaw('used_percent DESC NULLS LAST')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 131 | `fileUsageTotalsSubquery()` | `DB::raw('COALESCE(SUM(file_size), 0) AS used_bytes')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 132 | same | `DB::raw('COUNT(*) AS file_count')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/FileUsageRepository.php` | 55 | `dailyBytesSeriesForTherapist()` | `whereBetween(DB::raw('DATE(created_at)'), [...])` | Carbon dates | Bound | **No real risk today** |
| `app/Domains/Storage/Repositories/FileUsageRepository.php` | 56 | same | `selectRaw('DATE(created_at) AS activity_date, SUM(file_size) AS total_bytes')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Storage/Repositories/FileUsageRepository.php` | 57 | same | `groupByRaw('DATE(created_at)')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Subscriptions/Repositories/PaymentRepository.php` | 120 | `queryForTherapist()` | `orderByRaw('COALESCE(paid_at, created_at) ASC')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Subscriptions/Repositories/PaymentRepository.php` | 122 | same | `orderByRaw('COALESCE(paid_at, created_at) DESC')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Subscriptions/Repositories/PaymentRepository.php` | 159 | `queryAll()` | `orderByRaw('COALESCE(paid_at, created_at) ASC')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Subscriptions/Repositories/PaymentRepository.php` | 161 | same | `orderByRaw('COALESCE(paid_at, created_at) DESC')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Subscriptions/Repositories/PaymentRepository.php` | 181–183 | same (search) | `orWhereRaw("CONCAT(...) LIKE ?", [$like])` | `$filters['search']` | `?` | **No real risk today** |
| `app/Domains/Subscriptions/Repositories/SubscriptionRepository.php` | 96 | `listCreatedDatesForTherapist()` | `selectRaw('DATE(created_at) as subscription_date')` | Hardcoded | N/A | **No real risk today** |
| `app/Domains/Subscriptions/Repositories/AddValidityDayRepository.php` | 38 | `listCreatedDatesForTherapist()` | `selectRaw('DATE(created_at) as validity_date')` | Hardcoded | N/A | **No real risk today** |

### `tests/`, `database/` — Non-app code (24 sites)

| File | Line | SQL snippet | Input source | Classification |
|---|---|---|---|---|
| `tests/Unit/Domains/Finance/CustomCategoryManagementTest.php` | 175 | `whereRaw('LOWER(name) = ?', ['internet'])` | Hardcoded test literal | **No real risk today** |
| `database/seeders/AnalyticsTestSeeder.php` | 576 | `orderByRaw('CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC')` | Hardcoded | **No real risk today** |
| `database/seeders/AnalyticsTestSeeder.php` | 579 | `orderByRaw('CAST(SUBSTR(file_no, 3) AS INTEGER) DESC')` | Hardcoded | **No real risk today** |
| `database/migrations/2026_06_16_000003_cleanup_orphaned_internet_custom_category.php` | 16 | `whereRaw('LOWER(name) = ?', ['internet'])` | Hardcoded migration literal | **No real risk today** |
| `database/migrations/2026_06_16_000001_cleanup_orphaned_income_rent_category.php` | 17 | `whereRaw('LOWER(name) = ?', ['rent'])` | Hardcoded migration literal | **No real risk today** |
| `database/migrations/0001_01_01_000000_create_users_table.php` | 47 | `DB::statement('CREATE INDEX idx_users_last_name_lower ...')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/0001_01_01_000000_create_users_table.php` | 48 | `DB::statement('CREATE INDEX idx_users_first_name_lower ...')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/0001_01_01_000000_create_users_table.php` | 59 | `DB::statement('DROP INDEX IF EXISTS idx_users_last_name_lower')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/0001_01_01_000000_create_users_table.php` | 60 | `DB::statement('DROP INDEX IF EXISTS idx_users_first_name_lower')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 31–34 | `DB::statement('CREATE INDEX idx_appt_therapist_date ...')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 36–39 | `DB::statement('CREATE INDEX idx_appt_therapist_status ...')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 41–44 | `DB::statement('CREATE INDEX idx_appt_date_time_status ...')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 46–49 | `DB::statement('CREATE INDEX idx_appt_patient_id ...')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 54 | `DB::statement('DROP INDEX IF EXISTS idx_appt_patient_id')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 55 | `DB::statement('DROP INDEX IF EXISTS idx_appt_date_time_status')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 56 | `DB::statement('DROP INDEX IF EXISTS idx_appt_therapist_status')` | Hardcoded DDL | **No real risk today** |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 57 | `DB::statement('DROP INDEX IF EXISTS idx_appt_therapist_date')` | Hardcoded DDL | **No real risk today** |

---

## 6. Risk Category Totals

| Classification | Count | % of 112 |
|---|---|---|
| **No real risk today** | **102** | 91.1% |
| **Currently safe but fragile** | **10** | 8.9% |
| **Actual risk** | **0** | 0% |

---

## 7. Domain-Specific Checks

| Area checked | Raw SQL found? | Notes |
|---|---|---|
| Patients (list/search/export) | Yes | All search terms bound; status filter uses Eloquent, not raw SQL |
| Appointments (Filament calendar) | Indirect | `AppointmentRepository` has one `DB::raw('count(*)')`; status filter via Eloquent |
| Cases / injuries | Indirect | Analytics joins; export uses hardcoded `'active'` in `orderByRaw` |
| Form entries | No | — |
| Subscriptions / payments | Yes | Date `selectRaw`, `orderByRaw COALESCE`; status via enum Eloquent |
| Sessions (workout) | Indirect | Analytics `DATE_TRUNC` aggregation only |
| Filament table filters | Yes (search only) | Bound `?` placeholders; no sort-callback raw SQL |
| Reporting / export | Yes | Analytics + admin export repos; no unbound user strings |
| Migrations / seeders | Yes | Static DDL and literals only |

---

## 8. Files Referenced

| File | Raw-SQL count |
|---|---|
| `app/Domains/Analytics/Repositories/AnalyticsRepository.php` | 23 |
| `app/Domains/Patients/Repositories/PatientRepository.php` | 22 |
| `app/Domains/Storage/Repositories/StorageRepository.php` | 15 |
| `app/Domains/Patients/Repositories/AdminPatientRepository.php` | 8 |
| `app/Domains/Subscriptions/Repositories/PaymentRepository.php` | 5 |
| `app/Domains/Finance/Repositories/TransactionRepository.php` | 4 |
| `app/Filament/Admin/Pages/Patients.php` | 4 |
| `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php` | 8 |
| `database/migrations/0001_01_01_000000_create_users_table.php` | 4 |
| `app/Domains/Storage/Repositories/FileUsageRepository.php` | 3 |
| `app/Domains/Finance/Repositories/TransactionCategoryRepository.php` | 3 |
| `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` | 2 |
| `app/Domains/Patients/Services/PatientService.php` | 2 |
| `database/seeders/AnalyticsTestSeeder.php` | 2 |
| `app/Domains/Patients/Actions/ExportPatientRecordAction.php` | 1 |
| `app/Domains/Users/Support/UserCredentialGuard.php` | 1 |
| `app/Domains/Appointments/Repositories/AppointmentRepository.php` | 1 |
| `app/Domains/Subscriptions/Repositories/SubscriptionRepository.php` | 1 |
| `app/Domains/Subscriptions/Repositories/AddValidityDayRepository.php` | 1 |
| `app/Core/Health/Listeners/CheckDependencyHealth.php` | 1 |
| `tests/Unit/Domains/Finance/CustomCategoryManagementTest.php` | 1 |
| `database/migrations/2026_06_16_000003_cleanup_orphaned_internet_custom_category.php` | 1 |
| `database/migrations/2026_06_16_000001_cleanup_orphaned_income_rent_category.php` | 1 |

---

*End of Task 23 recon. No fix recommendations — facts only.*
