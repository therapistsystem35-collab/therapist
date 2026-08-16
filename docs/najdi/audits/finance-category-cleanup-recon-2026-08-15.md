# Finance Category Cleanup Recon

Date: 2026-08-15

Scope: Phase 1 read-only investigation for finance system category cleanup and production category seeding. No production database was touched. The only local database interaction was read-only querying against the running Docker dev database.

## 1. Seeder Contents

Seeder: `app/Domains/Finance/Database/Seeders/TransactionCategorySeeder.php`

Current system category order:

| Order | Type | Name |
| --- | --- | --- |
| 1 | income | Session Fees |
| 2 | income | Consultation |
| 3 | income | Package / Bundle Sales |
| 4 | income | Insurance Reimbursement |
| 5 | income | Other Income |
| 6 | expense | Rent |
| 7 | expense | Electricity |
| 8 | expense | Utilities |
| 9 | expense | Supplies |
| 10 | expense | Equipment |
| 11 | expense | Salaries |
| 12 | expense | Software & Subscriptions |
| 13 | expense | Other Expense |

Evidence:

- `app/Domains/Finance/Database/Seeders/TransactionCategorySeeder.php:14` defines `$defaults`.
- `app/Domains/Finance/Database/Seeders/TransactionCategorySeeder.php:15-19` define the 5 income categories.
- `app/Domains/Finance/Database/Seeders/TransactionCategorySeeder.php:20-27` define the 8 expense categories.
- `app/Domains/Finance/Database/Seeders/TransactionCategorySeeder.php:30-33` uses `TransactionCategory::firstOrCreate(['therapist_id' => null, 'type' => ..., 'name' => ...])`.

Idempotency finding: the seeder is idempotent for preventing duplicate rows with the same `therapist_id + type + name`. It is not a cleanup mechanism: re-running it will not remove retired system rows or update/merge existing rows.

## 2. Existing Data Dependencies

Read-only local/dev DB query against the running Docker app database:

```php
DB::table('transaction_categories')
    ->leftJoin('transactions', 'transactions.transaction_category_id', '=', 'transaction_categories.id')
    ->whereNull('transaction_categories.therapist_id')
    ->whereIn('transaction_categories.name', [
        'Software & Subscriptions',
        'Package / Bundle Sales',
        'Electricity',
    ])
    ->groupBy('transaction_categories.id', 'transaction_categories.name', 'transaction_categories.type')
    ->get([
        'transaction_categories.name',
        'transaction_categories.type',
        DB::raw('COUNT(transactions.id) as transaction_count'),
    ]);
```

Local/dev result:

| Category | Type | Referencing transactions |
| --- | --- | ---: |
| Electricity | expense | 5 |
| Software & Subscriptions | expense | 2 |
| Package / Bundle Sales | income | 0 |

The same local DB currently has 13 system rows total: 5 income and 8 expense.

Phase 2 implication: because local/dev has transactions on `Electricity` and `Software & Subscriptions`, the migration should reassign before removing rows. Proposed targets for sign-off:

- `Electricity` -> `Utilities`
- `Software & Subscriptions` -> `Other Expense`
- `Package / Bundle Sales` -> `Other Income` if any production rows exist; local/dev has none.

## 3. Other Category References

Hardcoded references to removed/merged category names:

| File | Lines | Reference |
| --- | --- | --- |
| `app/Domains/Finance/Database/Seeders/TransactionCategorySeeder.php` | 17, 21, 26 | Defines `Package / Bundle Sales`, `Electricity`, `Software & Subscriptions`. |
| `database/seeders/TransactionTestSeeder.php` | 56, 86, 87, 108, 124, 125, 138 | Demo/test transactions use `Electricity` and `Software & Subscriptions`. |
| `database/seeders/TransactionTestSeeder.php` | 240, 243 | Category lookup list includes `Electricity` and `Software & Subscriptions`. |
| `database/seeders/FullDemoDatasetSeeder.php` | 945 | Demo expense names include `Electricity` and `Software & Subscriptions`. |
| `database/seeders/FullDemoDatasetSeeder.php` | 1251 | Category ensure list includes `Electricity` and `Software & Subscriptions`. |
| `tests/Unit/Domains/Finance/TransactionServiceTest.php` | 365, 389, 405, 423 | Expense breakdown tests seed/assert `Electricity`. |
| `tests/Feature/Filament/Physio/IncomeStatementPageTest.php` | 399 | Page expense breakdown test seeds `Electricity`. |
| `docs/[04] Main/TheraLink-DB-Reference.md` | 140 | DB reference documents old default set including all three retired categories. |

No hardcoded references to `Package / Bundle Sales` were found outside the seeder and documentation line above.

Adjacent `Session Fees` references are expected and should remain:

- `app/Domains/Finance/Actions/RecordSessionPaymentAction.php:18,35`
- `app/Domains/Finance/Services/TransactionService.php:124-125`
- `app/Filament/Physio/Patients/Concerns/RecordsSessionPayment.php:110`
- `resources/views/filament/physio/patients/sessions/partials/add-session-payment-modal.blade.php:59`
- `resources/views/filament/physio/patients/cases/detail.blade.php:628`

## 4. Category Deletion/Merge Safety

Exception:

- `app/Domains/Finance/Exceptions/CategoryHasTransactionsException.php:9-14` stores the transaction count and reports `Category has X transactions.`

Delete path:

- `app/Domains/Finance/Actions/DeleteCustomCategoryAction.php:18-20` delegates to `deleteCustomCategory`.
- `app/Domains/Finance/Services/TransactionCategoryService.php:106-117` resolves an owned custom category, checks transaction counts, throws `CategoryHasTransactionsException` when count is greater than zero, then calls repository delete.
- `app/Domains/Finance/Services/TransactionCategoryService.php:119-134` only authorizes categories whose `therapist_id` equals the current therapist id.
- `app/Domains/Finance/Repositories/TransactionCategoryRepository.php:89-92` calls `$category->delete()`.
- `tests/Unit/Domains/Finance/CustomCategoryManagementTest.php:81-87` asserts deleting a system category through `DeleteCustomCategoryAction` throws `AuthorizationException`.
- `tests/Unit/Domains/Finance/CustomCategoryManagementTest.php:100-118` asserts custom categories with transactions throw `CategoryHasTransactionsException`.

Safety finding: existing delete logic is deliberately for therapist-owned custom categories. System categories (`therapist_id = null`) cannot be deleted through this service/action path because ownership resolution rejects them. Removing retired system rows should be a data migration, not the custom-category delete service.

The previous utility consolidation migration is `database/migrations/2026_06_16_000002_consolidate_utility_expense_categories.php`:

- `database/migrations/2026_06_16_000002_consolidate_utility_expense_categories.php:11-15` lists merged legacy utility names.
- `database/migrations/2026_06_16_000002_consolidate_utility_expense_categories.php:19-30` deletes only orphaned system rows with no transactions.
- `database/migrations/2026_06_16_000002_consolidate_utility_expense_categories.php:32-34` ensures `Utilities` exists with `firstOrCreate`.

That migration did not reassign transactions; it only deleted orphaned legacy rows. Phase 2 needs a stronger migration if any retiring categories have transaction references.

## 5. Production Category State

Confirmed from repo/docs, without touching production:

- `.github/workflows/deploy.yml:18-27` deploys over SSH, rebuilds/recreates services, then runs only `php artisan config:clear` and `php artisan view:clear`.
- `docs/najdi/audits/recon-deploy-pipeline-migrations-2026-08-12.md:46-61` confirms `php artisan migrate --force` is not present in the deploy workflow and the deploy path has no migration step.
- `docs/najdi/audits/recon-deploy-pipeline-migrations-2026-08-12.md:95-99` concludes pending migrations stayed pending because the deploy workflow never runs migrations.
- `database/seeders/DatabaseSeeder.php:25-29` would call `TransactionCategorySeeder` during `php artisan db:seed`, but `.github/workflows/deploy.yml` does not run `db:seed`.
- `docs/[12] najdi/audits/logbull-vs-auditlogs-coverage-recon-2026-07-29.md:86` identifies a session-payment log path for failure because the system category is missing.

Open question for STOP GATE: repo/docs evidence supports that production deploy does not seed categories and that a missing `Session Fees` category has been observed/logged. It does not prove whether production has exactly zero system categories versus a partial/manual seed state. That needs operator confirmation or a read-only production query before Phase 2 deployment.

## 6. Test Coverage To Update

Files likely to need direct updates for the new final category set:

| File | Lines | Why |
| --- | --- | --- |
| `tests/Unit/Domains/Finance/TransactionCategoryServiceTest.php` | 23-24, 132-154 | Runs the seeder, asserts idempotency, asserts utility category behavior. Add final 4 income / 6 expense assertions and retired-category absence. |
| `tests/Unit/Domains/Finance/TransactionServiceTest.php` | 353-393, 396-426 | Expense breakdown fixtures/assertions use `Electricity`. |
| `tests/Feature/Filament/Physio/IncomeStatementPageTest.php` | 389-430 | Page expense breakdown fixture uses `Electricity`. |
| `database/seeders/TransactionTestSeeder.php` | 56, 86-87, 108, 124-125, 138, 236-249 | Demo/test seed data uses and resolves retired categories. |
| `database/seeders/FullDemoDatasetSeeder.php` | 944-945, 1250-1256 | Full demo seed data uses and ensures retired categories. |

Files that run `TransactionCategorySeeder` but do not assert the removed category list directly:

| File | Lines | Note |
| --- | --- | --- |
| `tests/Unit/Domains/Finance/CustomCategoryManagementTest.php` | 19-20, 41-47, 81-87, 131-152 | Uses seeded `Rent`; no retired category assertions found. |
| `tests/Feature/Filament/Physio/SessionPaymentQuickEntryTest.php` | 50-51, 79-123, 185-219 | Uses `Session Fees`; should remain valid. |
| `tests/Feature/Filament/Physio/IncomeStatementPageTest.php` | 29-49, 185-244, 679-688 | Uses `Session Fees`/`Rent`; should remain valid except breakdown tests above. |
| `tests/Feature/Database/MigrateTransactionCategoriesTherapistIdToUsersTest.php` | 28-37 | Verifies system `Session Fees` remains null-owned. |
| `tests/Feature/Database/MigrateTransactionsTherapistIdToUsersTest.php` | 11-19 | Uses system `Session Fees` to create a transaction. |
| `tests/Unit/Domains/Therapists/Actions/CheckTherapistDeletableActionTest.php` | 88-104 | Uses first seeded income category; should remain valid. |
| `tests/Unit/Domains/Finance/SumSessionPaymentsTest.php` | 47-108 | Uses `Session Fees` and `Consultation`; should remain valid. |
| `tests/Unit/Domains/Finance/TransactionListPaginationTest.php` | 18 | Creates `Session Fees`; should remain valid. |

## Summary Table

| Category name | Type | Referenced by transactions? | Referenced elsewhere in code/docs? |
| --- | --- | --- | --- |
| Software & Subscriptions | expense | Y: 2 local/dev transactions | Y: `TransactionCategorySeeder.php:26`, `TransactionTestSeeder.php:87,125,243`, `FullDemoDatasetSeeder.php:945,1251`, `TheraLink-DB-Reference.md:140` |
| Package / Bundle Sales | income | N: 0 local/dev transactions | Y: `TransactionCategorySeeder.php:17`, `TheraLink-DB-Reference.md:140` |
| Electricity | expense | Y: 5 local/dev transactions | Y: `TransactionCategorySeeder.php:21`, `TransactionTestSeeder.php:56,86,108,124,138,240`, `FullDemoDatasetSeeder.php:945,1251`, `TransactionServiceTest.php:365,389,405,423`, `IncomeStatementPageTest.php:399`, `TheraLink-DB-Reference.md:140` |

## Stop Gate

Do not proceed to Phase 2 until Najdi reviews this recon and explicitly signs off.

Recommended Phase 2 reassignment targets for sign-off:

| Retired category | Type | Reassign to |
| --- | --- | --- |
| Electricity | expense | Utilities |
| Software & Subscriptions | expense | Other Expense |
| Package / Bundle Sales | income | Other Income |

