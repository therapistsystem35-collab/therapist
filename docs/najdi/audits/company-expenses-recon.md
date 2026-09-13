# Company Expenses — Phase 1 Recon

**Date:** 2026-09-13  
**Scope:** Read-only recon for admin-only, company-level operating expense tracking (`app/Domains/CompanyExpenses`). Separate from the existing Finance domain (`transaction_categories` / `transactions`, scoped to `therapist_profiles.id`).  
**Mode:** Read-only — no application changes.  
**Stop gate:** Await user confirmation before Phase 2 implementation.

---

## Executive summary

| Area | Finding | Phase 2 recommendation |
|------|---------|--------------------------|
| **R2 disk** | Disk name is `'r2'`; accessed via `PatientDocumentStorage::disk()` (`Storage::disk('r2')`). | Use `'r2'` + `PatientDocumentStorage` (or same config) for receipt upload/delete. |
| **File upload UI** | **No** Filament `FileUpload` component anywhere in the codebase. Uploads use Livewire `WithFileUploads` + native `<input type="file" wire:model="…">`. | Match Livewire file input pattern (Admin `ExerciseDetails` or Physio case documents), **not** Filament `Forms\Components\FileUpload`. |
| **Document columns** | Existing tables use `file_path`, `file_name`, `file_type`, `file_size`, `formatted_file_size`, `file_hash`. | Use spec's `receipt_*` column names (same semantics; omit `formatted_file_size` unless desired). |
| **ServiceProvider** | Domain bindings live in `app/Providers/{Name}ServiceProvider.php`, registered in `bootstrap/providers.php`. | Add `CompanyExpensesServiceProvider` under `app/Providers/` (not inside the domain folder). |
| **Repository interfaces** | Convention is `I{Name}Repository` (not `{Name}RepositoryInterface`). Contact / TherapistLeads use `Repositories/Contracts/`; Finance uses `Interface/Repositories/`. | Prefer Contact/TherapistLeads pattern: `Repositories/Contracts/ICompanyExpenseRepository`. |
| **Enums** | PHP 8.2 backed `enum X: string`; DB stores plain `string` + model cast. Rich enums add `label()`, `options()`, `values()`. | `RecurrenceInterval` in `Enums/` with `Weekly` / `Monthly` / `Yearly` cases. |
| **Admin UI** | **Zero** Filament `Resource` classes. Admin uses **Filament Pages** + Blade + Livewire + Alpine `x-form-modal` (Pattern A). | Implement `CompanyExpenses` as a Filament **Page**, not `CompanyExpenseResource`. |
| **CRUD reference** | `Leads` = full CRUD + filters + badges + pagination. `Admins` = simpler CRUD. | Mirror **Leads** for expense ledger; lightweight category CRUD inline or sibling section. |
| **Date / null display** | Tables use `->format('M j, Y')`; nulls render em dash `—` via `__muted` CSS. `#9CA3AF` used in `patient-detail.css`; Leads uses `--color-muted: #6b7280`. | Date: `M j, Y`. Null: `<span class="…__muted">—</span>` with scoped `--color-muted: #9CA3AF` if matching spec literally. |
| **Migrations** | Latest: `2026_09_12_210002`. Duplicate prefix `2026_09_12_000001` already exists (two files). | Start new migrations at `2026_09_13_000001` (or `2026_09_12_220001`). |
| **Finance domain** | Therapist-scoped income/expense ledger under `app/Domains/Finance/`. | **Do not touch or extend.** |

---

## 1. R2 disk and document upload pattern

### 1.1 Disk configuration

**File:** `config/filesystems.php`

| Setting | Value |
|---------|-------|
| Disk name | `'r2'` |
| Driver | `s3` (Cloudflare R2-compatible) |
| Env keys | `CLOUDFLARE_R2_ACCESS_KEY_ID`, `CLOUDFLARE_R2_SECRET_ACCESS_KEY`, `CLOUDFLARE_R2_DEFAULT_REGION` (default `auto`), `CLOUDFLARE_R2_BUCKET` (default `theralink-documents`), `CLOUDFLARE_R2_ENDPOINT` |
| Visibility | `private` |
| `throw` | `true` |

Production sets `FILESYSTEM_DISK=r2` (see `.env.production.example`). Tests use `Storage::fake('r2')`.

### 1.2 Application access helper

**File:** `app/Domains/Storage/Support/PatientDocumentStorage.php`

```php
public const string DISK = 'r2';

public static function disk(): Filesystem
{
    return Storage::disk(self::DISK);
}
```

All clinical document uploads (patient, injury, exercise) resolve storage through this helper, regardless of table name.

### 1.3 Upload pipeline (not Filament FileUpload)

There are **zero** usages of `Filament\Forms\Components\FileUpload` or `FileUpload::make()` in the project.

**Standard stack:**

1. **Validation:** `DocumentUploadValidator::validate($file)` — max 20 MB; MIME allowlist: PDF, JPEG, PNG, WebP.
2. **Hash:** `hash('sha256', $contents)`.
3. **Path:** `R2PathBuilder::{context}Path(...)` → UUID-based paths under prefixes like `patients/`, `cases/`, `exercises/`.
4. **Store:** `PatientDocumentStorage::disk()->put($path, $contents, 'private')`.
5. **Persist metadata** on domain model via Action + DTO.
6. **Optional:** `IFileUsageRepository::record()` + `UploadGuard` quota (therapist uploads only).

**Admin upload reference (closest to receipt upload):**

`app/Filament/Admin/Pages/ExerciseDetails.php`:

- `use Livewire\WithFileUploads`
- Public property: `public $uploadDocument = null` (`TemporaryUploadedFile`)
- Blade: native file input (see `exercise-upload-image-modal.blade.php` pattern)
- Validation: `'uploadDocument' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480']`
- Delegates to `UploadExerciseDocumentFileAction` with `uploaderIsAdmin: true` (skips therapist quota; uses admin rate limit)

**Physio case documents reference:**

`resources/views/filament/physio/patients/partials/case-documents-section.blade.php`:

```html
<input type="file"
       wire:model="caseUploadFile"
       accept=".pdf,.jpg,.jpeg,.png,.webp"
       class="pcd-input pcd-input--file">
```

Wrapped in `<x-loading.upload-progress>` for upload UX.

### 1.4 Document column shape (existing tables)

| Table | Columns |
|-------|---------|
| `patient_document` | `file_path`, `file_name`, `file_type`, `file_size`, `formatted_file_size`, `file_hash` |
| `injury_documents` | same (+ nullable `file_name`) |
| `exercise_documents` | same |

Phase 2 spec uses `receipt_path`, `receipt_file_name`, `receipt_file_type`, `receipt_file_size`, `receipt_file_hash` — same semantics, different prefix, no `formatted_file_size`.

### 1.5 Download pattern

Signed temporary URLs via R2:

```php
PatientDocumentStorage::disk()->temporaryUrl(
    $path,
    now()->addMinutes(5),
    ['ResponseContentDisposition' => ContentDispositionFilename::attachment($fileName)],
);
```

See `PatientDocumentService::temporaryDownloadUrl()` and `ExerciseDocumentService::temporaryUrl()`.

**Company expense receipts** should follow the same signed-URL download pattern in `CompanyExpenseService` (no public URLs; admin-only authorization).

### 1.6 Recommended R2 path for company receipts

`R2PathBuilder` has no company-expense prefix yet. Suggested addition:

```
company-expenses/{uuid}.{ext}
```

Company receipts should **not** use therapist quota (`UploadGuard::guard`) or `file_usage` tracking unless product explicitly requires it. Admin uploads may use `UploadGuard::assertWithinAdminRateLimit()` (see exercise admin upload path).

---

## 2. DDD ServiceProvider registration

### 2.1 Registration location

**File:** `bootstrap/providers.php` (not `config/app.php`).

Existing domain providers at project root:

```php
App\Providers\FinanceServiceProvider::class,
App\Providers\ContactServiceProvider::class,
App\Providers\TherapistLeadsServiceProvider::class,
// …
```

Two domains use in-domain providers (`AutomationServiceProvider`, `NotificationServiceProvider`) — these are exceptions; **most domains use `app/Providers/`.**

### 2.2 Closest analog: Contact (admin inbox feature)

**File:** `app/Providers/ContactServiceProvider.php`

```php
$this->app->bind(IContactSubmissionRepository::class, ContactSubmissionRepository::class);
$this->app->bind(IContactSubmissionReadStatusRepository::class, ContactSubmissionReadStatusRepository::class);
$this->app->bind(IContactSubmissionAdminService::class, ContactSubmissionAdminService::class);
$this->app->bind(IContactSubmissionService::class, ContactSubmissionService::class);
```

- Interfaces under `Repositories/Contracts/` and `Services/Contracts/`
- Interface prefix: `I` + PascalCase name
- Concrete classes in sibling folders without prefix
- `register()` only (no `boot()` unless rate limiting / events)

### 2.3 Finance analog (repository-heavy, no admin page)

**File:** `app/Providers/FinanceServiceProvider.php`

```php
$this->app->bind(ITransactionRepository::class, TransactionRepository::class);
$this->app->bind(ITransactionCategoryRepository::class, TransactionCategoryRepository::class);
$this->app->bind(ITransactionService::class, TransactionService::class);
$this->app->bind(ITransactionCategoryService::class, TransactionCategoryService::class);
```

Uses `Interface/Repositories/` and `Interface/Services/` folders instead of `Contracts/`.

### 2.4 TherapistLeads analog (recent admin CRUD domain)

**File:** `app/Providers/TherapistLeadsServiceProvider.php` — minimal single binding:

```php
$this->app->bind(ITherapistLeadRepository::class, TherapistLeadRepository::class);
```

Actions are resolved directly via container (`CreateTherapistLeadAction`, etc.) without service bindings.

### 2.5 Phase 2 binding recommendation

Register in **`app/Providers/CompanyExpensesServiceProvider.php`**:

```php
$this->app->bind(ICompanyExpenseRepository::class, CompanyExpenseRepository::class);
$this->app->bind(IExpenseCategoryRepository::class, ExpenseCategoryRepository::class);
// CompanyExpenseService binding optional if injected by type-hint only
```

Add to `bootstrap/providers.php` near Contact/TherapistLeads entries.

**Note:** Phase 2 spec names `CompanyExpenseRepositoryInterface` / `EloquentCompanyExpenseRepository` — this **does not match** existing conventions. Align with `ICompanyExpenseRepository` / `CompanyExpenseRepository`.

---

## 3. Enum pattern

### 3.1 Minimal enum (PaymentStatus)

**File:** `app/Domains/Subscriptions/Enums/PaymentStatus.php`

```php
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    // …
}
```

- Location: `app/Domains/{Domain}/Enums/`
- Backed by `string`
- Case names: PascalCase
- Values: snake_case strings
- No Filament `HasLabel` / `HasColor` traits

### 3.2 Rich enum (TherapistLeadStatus — preferred template for UI selects)

**File:** `app/Domains/TherapistLeads/Enums/TherapistLeadStatus.php`

Adds:

- `label(): string` — human-readable label via `match`
- `static values(): array` — list of backed values
- `static options(): array` — `value => label` map for `<select>` elements
- Optional domain helpers (e.g. `isTerminal()`)

Badge colors are **not** on the enum — separate Support class (`TherapistLeadStatusBadgeVariant`) + scoped CSS.

### 3.3 Database storage

No PostgreSQL `CREATE TYPE` enums. Pattern: `$table->string('status', 32)` (or unconstrained `string`) + Eloquent cast:

```php
'recurrence_interval' => RecurrenceInterval::class,
```

Nullable when `is_recurring = false`.

### 3.4 RecurrenceInterval recommendation

```php
enum RecurrenceInterval: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';
}
```

Add `label()` and `options()` like `TherapistLeadStatus` for Filament Page `<select>` binding.

---

## 4. Filament Admin UI scaffolding

### 4.1 No Filament Resources

| Check | Result |
|-------|--------|
| `app/Filament/Resources/` | Does not exist |
| `*Resource.php` under `app/Filament/` | **0 files** |
| `discoverResources()` in `AdminPanelProvider` | **Not present** |
| Admin registration | `->discoverPages(in: app_path('Filament/Admin/Pages'), …)` |

**Implication:** Phase 2 spec's `CompanyExpenseResource` would be the **first** Filament Resource in the project and would **not** match any existing Admin surface. Use a **Filament Page** instead.

### 4.2 Admin panel provider

**File:** `app/Providers/Filament/AdminPanelProvider.php`

- Panel id: `admin`, path: `/admin-dashboard`
- Custom LaralCN sidebar (`->navigation(false)`)
- Navigation groups: **People**, **Library**, **Business**, **System**
- Pages auto-discovered from `App\Filament\Admin\Pages`

### 4.3 Business group — natural home for Company Expenses

| Page | Sort | Notes |
|------|------|-------|
| `Analytics` | 5 | |
| `SubscriptionPlans` | 20 | CRUD + inline addon catalog |
| `Billing` | 21 | Read-only payments table |
| `WhishPay` | 22 | |

**Suggested placement:** `CompanyExpenses` page, group **Business**, sort **23** (after WhishPay).

### 4.4 Closest CRUD references

#### Leads (primary mirror)

**Files:**

- `app/Filament/Admin/Pages/Leads.php`
- `resources/views/filament/admin/pages/leads.blade.php`
- `public/css/filament/Admin/Pages/leads.css`
- Modals: Pattern A (`x-form-modal`) in partials

**Patterns:**

- `WithPagination`, computed `getLeadsProperty()` → repository `paginate()`
- Draft/applied filters (`applyFilters()`, `clearFilters()`)
- `$createData` / `$editData` arrays + `rules()` on Page
- Writes via Actions (`CreateTherapistLeadAction`, etc.)
- `canAccess()` → Policy `viewAny`
- Table: custom HTML `<table>`, badges, row actions (edit/delete)
- Date column: `$lead->follow_up_date->format('M j, Y')`
- Null: `<span class="leads-page__muted">—</span>`

#### Admins (simpler CRUD)

**File:** `app/Filament/Admin/Pages/Admins.php`

Same modal + Action pattern without filter toolbar complexity.

#### ContactSubmissions (date range filters)

**File:** `app/Filament/Admin/Pages/ContactSubmissions.php`

Uses `ValidatesCustomDateRangeApply` trait for From/To + Apply button (Pattern C). Relevant if expense filters use custom date range on `paid_at`.

### 4.5 Form modals (mandatory for new Admin forms)

**Rule:** `.cursor/rules/theralink-form-modal-pattern.mdc` — Pattern A:

- `<x-form-modal>` + `tm-*` classes
- Alpine owns open/close; Livewire owns `$createData` / validation / submit
- No Filament form schemas for new modals

### 4.6 Table conventions

| Convention | Implementation |
|------------|----------------|
| Date format | `Carbon::format('M j, Y')` → e.g. `Sep 3, 2026` (Mon DD, YYYY; day without leading zero) |
| Alternate | `M d, Y` used in patient detail (zero-padded day) — prefer `M j, Y` for admin tables (Leads, exercise details) |
| Null / empty | Em dash character `—` (U+2014), not hyphen |
| Null color | Spec: `#9CA3AF` — used in `patient-detail.css` (`.patient-detail__muted`). Leads uses `--color-muted: #6b7280`. Use scoped CSS variable for consistency within the new page. |
| Badges | Custom CSS classes (`leads-page__badge--{variant}`), not Filament `BadgeColumn` |
| Default sort | Repository/query: `orderByDesc('paid_at')` |
| Pagination | `WithPagination`, typical `PER_PAGE = 10` (Leads) or 25 (Billing) |

### 4.7 Currency display

**File:** `app/Domains/Finance/Support/CurrencyFormatter.php`

```php
CurrencyFormatter::format($amount, $currency); // default USD → '$1,234.56'
```

Company expenses can reuse this helper (Finance **Support** class, not Finance domain logic). Default currency `USD` per spec.

### 4.8 Expense category lookup UI

No standalone “lookup table Resource” exists. Lightest patterns:

| Option | Reference | Weight |
|--------|-----------|--------|
| **Inline section on same page** | `SubscriptionPlans` addon catalog edit modals | Medium |
| **Secondary modal / tab on Company Expenses page** | Leads-style create/edit for categories | **Lightest** |
| **Separate Filament Page** | `Admins`-sized page | Heavier |

**Recommendation:** Category CRUD as a secondary modal section on the Company Expenses page (or a compact “Manage categories” modal), mirroring Leads simplicity — not a full second navigation item unless desired.

### 4.9 Authorization

**Pattern:** `app/Domains/TherapistLeads/Policies/TherapistLeadPolicy.php` — all methods return `$user->isAdmin()`.

Register in `AppServiceProvider`:

```php
Gate::policy(CompanyExpense::class, CompanyExpensePolicy::class);
Gate::policy(ExpenseCategory::class, ExpenseCategoryPolicy::class);
```

Page `canAccess()` → `$user->can('viewAny', CompanyExpense::class)`.

---

## 5. Migration numbering

### 5.1 Latest migrations (sorted)

| Timestamp | File |
|-----------|------|
| `2026_09_12_210002` | `add_timezone_to_appointment_schedules_table` |
| `2026_09_12_210001` | `add_timezone_to_therapist_profiles_table` |
| `2026_09_12_000002` | `create_system_errors_table` |
| `2026_09_12_000001` | `create_therapist_leads_table` |
| `2026_09_12_000001` | `add_pin_columns_to_patients_table` (**duplicate prefix**) |

### 5.2 Safe next timestamps

Use **`2026_09_13_000001`** and **`2026_09_13_000002`** for:

1. `create_expense_categories_table`
2. `create_company_expenses_table`

Alternatively `2026_09_12_220001` / `220002` if staying on the same calendar date.

### 5.3 Migration style

- Anonymous class extending `Migration`
- `declare(strict_types=1);` on newer migrations (e.g. therapist_leads)
- FK: `foreignId()->constrained()->restrictOnDelete()` for `expense_category_id` per spec
- Enum columns: plain `string` (nullable for `recurrence_interval`)
- No soft deletes (consistent with `therapist_leads`, `contact_submissions`)

### 5.4 Seeder registration

Domain seeders can live under `app/Domains/CompanyExpenses/Database/Seeders/ExpenseCategorySeeder.php` (mirror Finance's `TransactionCategorySeeder` path).

`DatabaseSeeder` calls domain seeders explicitly:

```php
$this->call(\App\Domains\Finance\Database\Seeders\TransactionCategorySeeder::class);
```

Add `ExpenseCategorySeeder` to `DatabaseSeeder` (or document as manual `db:seed --class=…` if intentionally opt-in).

---

## 6. DDD folder layout (Phase 2 alignment)

### 6.1 Spec vs codebase conventions

| Item | Phase 2 spec | Codebase convention | Recommendation |
|------|--------------|----------------------|----------------|
| DTO folder | `DTOs/` | Architecture rule: `DTO/`; TherapistLeads uses `DTOs/` | Use `DTO/` per architecture rules (singular) |
| Repository interface | `CompanyExpenseRepositoryInterface` | `ICompanyExpenseRepository` | `ICompanyExpenseRepository` in `Repositories/Contracts/` |
| Repository impl | `EloquentCompanyExpenseRepository` | `CompanyExpenseRepository` | `CompanyExpenseRepository` |
| ServiceProvider | Inside domain | `app/Providers/CompanyExpensesServiceProvider.php` | Root `app/Providers/` |
| Filament UI | `CompanyExpenseResource` | Filament **Pages** only | `App\Filament\Admin\Pages\CompanyExpenses` |

### 6.2 Write path (consistent with all domains)

```
Filament Page → validate → DTO → Action → CompanyExpenseService → Repository → Model
```

Receipt file handling belongs in **Service** (upload/delete/compute `next_due_at`), not in the Page.

### 6.3 `next_due_at` computation

No existing recurrence helper found. Service should compute on create/update when `is_recurring`:

- `weekly` → `paid_at->addWeek()`
- `monthly` → `paid_at->addMonth()`
- `yearly` → `paid_at->addYear()`

Recalculate when `paid_at` or `recurrence_interval` changes on update.

---

## 7. Finance domain boundary (do not touch)

| | Finance (existing) | Company Expenses (new) |
|--|-------------------|------------------------|
| Scope | Per-therapist income statement | TheraLink company operating costs |
| Tables | `transaction_categories`, `transactions` | `expense_categories`, `company_expenses` |
| FK scope | `therapist_id` on categories/transactions | No therapist FK |
| UI | Physio Income Statement | Admin only |
| Provider | `FinanceServiceProvider` | New `CompanyExpensesServiceProvider` |

---

## 8. Phase 2 checklist (for implementation after approval)

- [ ] Migrations `2026_09_13_000001` / `000002`
- [ ] Models, enums, DTOs, repositories, actions, `CompanyExpenseService`
- [ ] `CompanyExpensesServiceProvider` + `bootstrap/providers.php` entry
- [ ] Policies + `AppServiceProvider` Gate registration
- [ ] `ExpenseCategorySeeder` + `DatabaseSeeder` call
- [ ] `App\Filament\Admin\Pages\CompanyExpenses` (Page, not Resource)
- [ ] Blade view + scoped CSS (`public/css/filament/Admin/Pages/company-expenses.css`)
- [ ] Pattern A modals for create/edit expense + manage categories
- [ ] Livewire file upload for receipts (ExerciseDetails / case-documents pattern)
- [ ] R2 path helper + signed download URL
- [ ] Pest tests; run suite twice with matching counts

---

## 9. Open questions for Phase 2 confirmation

1. **Filament Resource vs Page** — Recon strongly recommends Page. Confirm deviation from spec's `CompanyExpenseResource` is acceptable.
2. **Repository naming** — Confirm `ICompanyExpenseRepository` / `CompanyExpenseRepository` over spec's `*Interface` / `Eloquent*` names.
3. **DTO folder** — Confirm `DTO/` (singular) per architecture rules.
4. **Category UI** — Inline modal on same page vs separate nav item.
5. **Receipt `file_usage` tracking** — Existing documents record usage for therapist quota; company receipts likely should **skip** `file_usage` (no therapist storage quota).
6. **Currency** — Spec allows `currency` string (default USD). Confirm whether only USD is needed initially or multi-currency select like Finance settings.

---

**End of Phase 1 recon. No code changes made.**
