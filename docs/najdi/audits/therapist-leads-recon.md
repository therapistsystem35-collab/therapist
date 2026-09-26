# Therapist Leads — Phase 1 Recon

**Date:** 2026-09-12  
**Scope:** Read-only recon for adding an Admin **Leads** feature under the **People** navigation group. Tracks therapists we have talked to or have phone numbers for, to follow up about subscribing. **Standalone entity — not a `users` row, no auth, no FK to `users` or `therapist_profiles`.**  
**Mode:** Read-only — no application changes.  
**Stop gate:** Phase 1 review complete — **Phase 2 approved** (2026-09-12).

---

## Executive summary

| Area | Finding | Recommendation |
|------|---------|----------------|
| **Admin UI pattern** | Zero Filament `Resource` classes exist. People management uses **custom Filament Pages** + Blade + Livewire + Alpine modals. | Implement **Leads as a Filament Page** (`App\Filament\Admin\Pages\Leads`), not a Filament Resource. |
| **People nav group** | Defined in `AdminPanelProvider`; Admins (9), Therapists (10), Patients (11). | Add Leads at **sort 12**, group **People**, label **Leads**. |
| **DDD depth** | Even simple admin CRUD uses Actions (+ Repository/Service for reads). Plain Filament form save is **not** used for writes. | Lightweight Actions + Repository; optional thin Admin Service for listing. |
| **Enums** | Native PHP backed enums (`enum X: string`) with custom `label()` / `options()`. **No** Filament `HasColor` / `HasLabel`. Badge colors via separate Support classes + scoped CSS. | `TherapistLeadStatus`, `TherapistLeadSource` + `TherapistLeadStatusBadgeVariant`. |
| **DB enums** | No native PostgreSQL `CREATE TYPE`. Trend: **`string` column + PHP enum cast** for new status/type fields. | `status` and `source` as `string` columns with enum casts. |
| **Soft deletes** | Used on `users`, `patients`, `therapist_locations`. **Not** on intake/inbox tables (`contact_submissions`). | **No soft deletes** on `therapist_leads`. |
| **Existing lead-like data** | `contact_submissions` (inbound public form + waiting list). No `leads`, `inquiry`, or `outreach` tables. | **New `therapist_leads` table** — different lifecycle and purpose (see §5). |

---

## 1. Filament 4 Admin panel structure

### Registration

**Provider:** `app/Providers/Filament/AdminPanelProvider.php`  
**Bootstrapped in:** `bootstrap/providers.php`

```51:66:app/Providers/Filament/AdminPanelProvider.php
            ->navigationGroups([
                NavigationGroup::make('People')
                    ->label('People')
                    ->collapsed(),
                NavigationGroup::make('Library')
                    ->label('Library')
                    ->collapsed(),
                NavigationGroup::make('Business')
                    ->label('Business')
                    ->collapsed(),
                NavigationGroup::make('System')
                    ->label('System')
                    ->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
```

| Mechanism | Path | Status |
|-----------|------|--------|
| `discoverResources()` | `app/Filament/Resources` → `App\Filament\Resources` | **Unused** — directory does not exist; zero classes extend `Filament\Resources\Resource` |
| `discoverPages()` | `app/Filament/Admin/Pages` → `App\Filament\Admin\Pages` | **Active** — all Admin UI |
| Native Filament sidebar | `->navigation(false)` | Disabled |
| Custom sidebar | LaralCN shell render hooks | Reads `Filament::getNavigation()` from discovered pages |

**Implication:** A new “Resource” would be the **first** Filament Resource in the project and would **not** match existing People pages (Admins, Therapists, Patients). Follow the Page pattern.

### People navigation group — current members

| Page class | File | Nav label | Icon | Sort | Slug / URL |
|------------|------|-----------|------|------|------------|
| `Admins` | `app/Filament/Admin/Pages/Admins.php` | Admins | `heroicon-o-shield-check` | 9 | `admins` |
| `Therapist\Therapists` | `app/Filament/Admin/Pages/Therapist/Therapists.php` | Therapists (from `$title`) | `heroicon-o-user-group` | 10 | `/admin-dashboard/therapists` |
| `Patients` | `app/Filament/Admin/Pages/Patients.php` | Patients | `heroicon-o-heart` | 11 | `/admin-dashboard/patients` |
| `PatientDetail` | `app/Filament/Admin/Pages/PatientDetail.php` | — | — | — | Hidden (`$shouldRegisterNavigation = false`) |

**Naming conventions (Pages, not Resources):**

- Class: plural noun (`Admins`, `Patients`) or namespaced plural (`Therapist\Therapists`)
- Namespace: `App\Filament\Admin\Pages` (subfolder for domain when needed)
- View: `filament.admin.pages.{slug}` or `filament.admin.{Domain}Page.{slug}`
- Scoped CSS: `public/css/filament/Admin/Pages/{slug}.css`
- Navigation: `$navigationGroup = 'People'`, explicit `$navigationLabel` optional, `$navigationSort` integer

### Closest UI references for Leads

| Reference | Why |
|-----------|-----|
| **`Admins`** | Full admin CRUD (create/edit/delete modals, validation on Page, Actions for writes, Repository for list) |
| **`ContactSubmissions`** | Admin-only list of inbound contacts with enum badges, filters, pagination — but **read-only + delete**, no create/edit |
| **`Therapists`** | Rich filter toolbar (Pattern A: draft/applied filters), stats, table |

Leads should combine **Admins-style CRUD** with **ContactSubmissions-style status/source badges and filters**.

---

## 2. DDD pattern for a simple feature

### What the codebase actually does

Write path (consistent across domains):

```
Filament Page → Action → (Service?) → (Repository?) → Eloquent Model
```

Read path (lighter):

```
Filament Page → Admin/List Service → Repository → Model
```

**~179 Action classes** under `app/Domains/**/Actions/`. Filament Pages do **not** call `$model->save()` directly for admin-managed entities (exception: rare patient self-service paths).

### Simple vs complex examples

| Tier | Example | Stack |
|------|---------|-------|
| **Simple delete** | Contact submissions | `DeleteContactSubmissionAction` → `IContactSubmissionRepository` |
| **Simple CRUD** | Finance transactions | `CreateTransactionAction` (3-line delegate) → `ITransactionService` |
| **Simple create** | Admin users | `CreateAdminUserAction` → direct `User::query()->create()` + guards/events |
| **Complex** | Therapist onboarding | `CreateTherapistAction` → `TherapistService` (~696 lines), multi-model transaction, payments |

### Verdict for therapist leads

| Approach | Fit |
|----------|-----|
| Plain Eloquent + Filament Resource form save | **No** — no Resources exist; writes always go through Actions |
| Full Service layer with heavy orchestration | **Overkill** — no cross-domain events, payments, or multi-table transactions |
| **Lightweight Actions + Repository (+ thin Admin Service for list)** | **Yes** — matches Contact domain and Admins pattern |

**Minimum recommended domain layout:**

```
app/Domains/PublicIntake/TherapistLeads/
├── Actions/
│   ├── CreateTherapistLeadAction.php
│   ├── UpdateTherapistLeadAction.php
│   └── DeleteTherapistLeadAction.php
├── DTOs/
│   ├── CreateTherapistLeadData.php
│   ├── UpdateTherapistLeadData.php
│   └── TherapistLeadFilterData.php
├── Enums/
│   ├── TherapistLeadStatus.php
│   └── TherapistLeadSource.php
├── Models/
│   └── TherapistLead.php
├── Policies/
│   └── TherapistLeadPolicy.php
├── Repositories/
│   ├── Contracts/ITherapistLeadRepository.php
│   └── TherapistLeadRepository.php
├── Services/
│   ├── Contracts/ITherapistLeadAdminService.php
│   └── TherapistLeadAdminService.php
└── Support/
    └── TherapistLeadStatusBadgeVariant.php
```

**Separate `UpdateTherapistLeadStatusAction`?** Not warranted initially. Status changes are a field on the same update form (or inline select). **`UpdateTherapistLeadAction`** should own the `last_contacted_at` side effect when `status` changes — one place, no duplicate logic.

**Admin Service vs Repository-only:** Full Repository + Admin Service matches the Contact/Admins pattern. For this single-table CRUD list with no cross-domain reads, **Repository-only is acceptable** if scope needs trimming — Page can call Repository directly for listing (same tier as simple Finance reads). Decide at Phase 2 kickoff; either path is convention-compliant.

---

## 3. Enum implementation

### Pattern observed

- **Native PHP 8.1+ backed enums:** `enum Name: string`
- **Location:** `app/Domains/{Domain}/Enums/`
- **Model casts:** `'status' => TherapistLeadStatus::class`
- **UI helpers:** custom `label()`, `options()` on enum; badge colors in a **Support class** (not Filament contracts)
- **Zero usages** of `Filament\Support\Contracts\HasColor`, `HasLabel`, or `HasIcon`

### Reference implementations

**Rich enum with labels + options** — `app/Domains/PublicIntake/Submissions/Enums/ContactEnquiryType.php`:

```php
enum ContactEnquiryType: string
{
    case WaitingList = 'waiting_list';
    // ...
    public function label(): string { /* match */ }
    public static function options(): array { /* foreach cases */ }
}
```

**Badge variant mapper** — `app/Domains/PublicIntake/Submissions/Support/ContactEnquiryTypeBadgeVariant.php` returns token suffixes (`primary`, `success`, `warning`, …) consumed by scoped CSS in the admin list/detail views.

**Minimal status enum** — `app/Domains/Subscriptions/Enums/SubscriptionStatus.php` (cases only, no helpers).

### Proposed enums for leads

**`TherapistLeadStatus`** (`app/Domains/PublicIntake/TherapistLeads/Enums/TherapistLeadStatus.php`):

| Case | Value | Suggested badge variant |
|------|-------|-------------------------|
| `NotContacted` | `not_contacted` | `muted` |
| `Contacted` | `contacted` | `info` |
| `Interested` | `interested` | `success` |
| `FollowUpLater` | `follow_up_later` | `warning` |
| `NotInterested` | `not_interested` | `danger` |
| `Subscribed` | `subscribed` | `primary` |

**`TherapistLeadSource`** (`app/Domains/PublicIntake/TherapistLeads/Enums/TherapistLeadSource.php`):

| Case | Value |
|------|-------|
| `Referral` | `referral` |
| `ColdOutreach` | `cold_outreach` |
| `Event` | `event` |
| `Inbound` | `inbound` |

Both enums: `label()`, `options()`, and `TherapistLeadStatusBadgeVariant::for(TherapistLeadStatus)` for Blade badges.

---

## 4. Migration conventions

### Naming

Format: `{timestamp}_{action}_{description}.php`

- Domain batch style: `2026_04_29_000001` … sequential suffix
- Feature style: `2026_09_12_000001_create_therapist_leads_table.php`

### Primary keys and FKs

- **Standard PK:** `$table->id()` (bigint) — no UUID primary keys anywhere in the project
- **This feature:** no foreign keys to `users` or `therapist_profiles` (explicit requirement)

### Soft deletes

| Table | SoftDeletes |
|-------|-------------|
| `users`, `patients`, `therapist_locations` | Yes |
| `contact_submissions`, `therapist_profiles` | No |

**Recommendation:** no `deleted_at` on `therapist_leads` (admin CRM row, hard delete like contact submissions).

### Strict types

Newer migrations use `declare(strict_types=1);` — include in the create migration.

### Indexes

Follow `contact_submissions` pattern: index filter/sort columns (`status`, `follow_up_date`, `source`, `created_at`).

---

## 5. Existing lead-like tables — do not reuse

### `contact_submissions` (primary inbound intake)

**Model:** `app/Domains/PublicIntake/Submissions/Models/ContactSubmission.php`  
**Admin page:** `app/Filament/Admin/Pages/ContactSubmissions.php` (System group, sort 32)

**Schema (consolidated):**

| Column | Notes |
|--------|-------|
| `id` | bigint PK |
| `name`, `email`, `phone`, `phone_digits` | Public form data |
| `enquiry_type` | `ContactEnquiryType` — includes `waiting_list` |
| `subject`, `message` | Form content |
| `ip_address`, `user_agent` | Request metadata |
| `submitted_at`, `viewed_at` | Timestamps |
| `created_at`, `updated_at` | |

**Purpose:** inbound website contact / waiting-list signups. Admin **views and deletes**; no status pipeline, no follow-up dates, no manual create.

### `waiting_list_entries` (legacy)

Table and model still exist (`app/Domains/PublicIntake/Submissions/Models/WaitingListEntry.php`), but live HTTP path writes to `contact_submissions` (migration `2026_08_22_190000_consolidate_waiting_list_into_contact_submissions.php`). Domain code appears orphaned.

### Why a new table

| Dimension | `contact_submissions` | `therapist_leads` (proposed) |
|-----------|----------------------|------------------------------|
| Origin | Public web form | Admin-entered / internal outreach |
| Lifecycle | Received → viewed → deleted | Status pipeline + follow-up scheduling |
| CRUD | Read + delete | Full create / edit / delete |
| Auth link | None | None (both standalone) |
| Overlap | Name + phone | Same fields, different semantics |

**Conclusion:** Extend `contact_submissions` would conflate inbound support tickets with outbound sales pipeline. **New `therapist_leads` table is correct.**

**Not related to `users`:** Leads are pre-account prospects. When a lead subscribes, they become a `users` + `therapist_profiles` row through existing therapist creation — no FK required (optional future `converted_user_id` is out of scope unless requested).

---

## 6. PostgreSQL enum handling

### Verified approach

- **No native PostgreSQL `CREATE TYPE` enums** in any migration
- **Laravel `$table->enum()`** creates CHECK-constrained varchar (legacy tables: `users.role`, `payments.status`)
- **Dominant newer pattern:** `$table->string('status')` + PHP `BackedEnum` cast on model

Examples of string + cast:

| Table | Column | Enum |
|-------|--------|------|
| `contact_submissions` | `enquiry_type` | `ContactEnquiryType` |
| `subscriptions` | `status` | `SubscriptionStatus` |
| `appointment_schedules` | `status` | `AppointmentStatus` |

### Recommendation for `therapist_leads`

```php
$table->string('status', 32)->default('not_contacted');
$table->string('source', 32)->nullable();
```

Cast in model:

```php
'status' => TherapistLeadStatus::class,
'source' => TherapistLeadSource::class,
'follow_up_date' => 'date',
'last_contacted_at' => 'immutable_datetime',
```

Avoid `$table->enum()` for new tables — string columns are easier to extend without migration churn.

---

## 7. Proposed implementation (Phase 2)

### 7.1 Migration — `therapist_leads`

**File:** `database/migrations/2026_09_12_000001_create_therapist_leads_table.php`

```php
Schema::create('therapist_leads', function (Blueprint $table): void {
    $table->id();
    $table->string('name');
    $table->string('phone');
    $table->string('phone_digits', 30)->nullable(); // optional: search/dedup parity with contact_submissions
    $table->string('status', 32)->default('not_contacted');
    $table->text('notes')->nullable();
    $table->date('follow_up_date')->nullable();
    $table->timestamp('last_contacted_at')->nullable();
    $table->string('source', 32)->nullable();
    $table->timestamps();

    $table->index('status');
    $table->index('follow_up_date');
    $table->index('source');
    $table->index('created_at');

    $table->unique('phone_digits'); // hard dedup — friendly validation in Action, not raw DB error
});
```

**Notes:**

- `phone_digits` **included** — partial-phone search + unique dedup key (review decision).
- Phone normalization on write via `PhoneE164Normalizer::formatOrBlank()` in Actions (consistent with admin user phone handling).
- No `user_id`, no soft deletes.

### 7.2 Model — `TherapistLead`

**File:** `app/Domains/PublicIntake/TherapistLeads/Models/TherapistLead.php`

- `$fillable`: all mutable columns except `last_contacted_at` (set by Action only)
- Casts as in §6
- Relationships: **none**
- Scopes only if needed for repository (e.g. `scopeDueForFollowUp`) — prefer repository query methods

### 7.3 Actions — warranted vs plain save

| Operation | Warranted? | Rationale |
|-----------|------------|-----------|
| `CreateTherapistLeadAction` | **Yes** | Phone normalization, default status, set `last_contacted_at` if create with non-default status |
| `UpdateTherapistLeadAction` | **Yes** | `last_contacted_at` when status changes; phone normalization |
| `DeleteTherapistLeadAction` | **Yes** | Matches every admin entity; enables policy gate |
| Separate status-only Action | **No** (initially) | Side effect lives in update Action |

**Do not** use plain Filament/Livewire `$model->update()` on the Page.

### 7.4 `last_contacted_at` — auto-update strategy

**Requirement:** auto-set when status changes.

| Option | Verdict |
|--------|---------|
| Model `saving` / `updating` event | **Avoid** — DDD rules: no business logic in Models |
| Observer | **Avoid** — same rule; existing Observers are normalization/analytics, not workflow |
| **`UpdateTherapistLeadAction` (+ create Action)** | **Recommended** |

**Rules to implement in Actions:**

1. **On update:** if `status` is dirty and new value ≠ old value → `last_contacted_at = now()` (immutable).
2. **On create:** if `status !== NotContacted` → set `last_contacted_at = now()`; else leave `null`.
3. **Non-status field edits** (notes, follow_up_date, phone, name) → do **not** touch `last_contacted_at`.
4. **Any status change stamps `now()`** — including revert to `not_contacted`. No backward-transition special case (review decision).

### 7.5 Admin UI — Filament Page (not Resource)

**Page class:** `app/Filament/Admin/Pages/Leads.php`  
**View:** `resources/views/filament/admin/pages/leads.blade.php`  
**CSS:** `public/css/filament/Admin/Pages/leads.css`

**Navigation:**

| Property | Value |
|----------|-------|
| `$navigationGroup` | `'People'` |
| `$navigationLabel` | `'Leads'` |
| `$title` | `'Leads'` |
| `$navigationSort` | `12` |
| `$navigationIcon` | `'heroicon-o-phone-arrow-up-right'` |
| `$slug` | `'leads'` |

**Table columns:**

| Column | Display |
|--------|---------|
| Name | Text, searchable, sortable |
| Phone | Formatted via `PhoneDisplayFormatter` on read |
| Status | Colored badge via `TherapistLeadStatusBadgeVariant` + scoped CSS |
| Follow-up date | Date; highlight overdue (past date + status not terminal) |
| Last contacted | `->since()` / relative timestamp |
| Actions | Edit, Delete |

**Default sort:** `follow_up_date ASC NULLS LAST`, then `created_at DESC` — surfaces due follow-ups first (PostgreSQL `orderByRaw` pattern already used elsewhere, e.g. `StorageRepository`).

**Filters (Pattern A — draft/applied, per `theralink-filters-pattern.mdc`):**

| Filter | Type |
|--------|------|
| Search | Name or phone (draft debounced) |
| Status | Select — all + enum cases |
| Source | Select — all + enum cases |
| Follow-up overdue | Optional checkbox — `follow_up_date < today` and status in active pipeline |

**Form fields (create/edit modal — tm-* pattern per `theralink-form-modal-pattern.mdc`):**

| Field | Required | Notes |
|-------|----------|-------|
| Name | Yes | Single string (not split first/last — unlike Admins) |
| Phone | Yes | `<x-phone-country-input>` or existing phone widget |
| Status | Yes | Select, default `not_contacted` |
| Source | No | Select, nullable |
| Follow-up date | No | Date input |
| Notes | No | Textarea |

**Authorization:** `TherapistLeadPolicy` — all methods `return $user->isAdmin();`, registered in `AppServiceProvider` like `ContactSubmissionPolicy`.

### 7.6 Repository binding

Register in `AppServiceProvider`:

```php
Gate::policy(TherapistLead::class, TherapistLeadPolicy::class);
$this->app->bind(ITherapistLeadRepository::class, TherapistLeadRepository::class);
$this->app->bind(ITherapistLeadAdminService::class, TherapistLeadAdminService::class);
```

---

## 8. Files to create (Phase 2 checklist)

| Layer | Files |
|-------|-------|
| Migration | `database/migrations/2026_09_12_000001_create_therapist_leads_table.php` |
| Domain | Model, 2 enums, 3 DTOs, 3 Actions, Repository + contract, Admin Service + contract, Policy, BadgeVariant |
| Presentation | `Leads.php` Page, Blade view, partials for modals, scoped CSS |
| Provider | Policy + interface bindings in `AppServiceProvider` |
| Tests (if requested) | Feature tests for Actions (`last_contacted_at` rules), policy, list filters |

---

## 9. Resolved decisions (Phase 1 review, 2026-09-12)

| # | Question | Decision |
|---|----------|----------|
| 1 | **`phone_digits`** | **Include.** Enables partial-phone search as the list grows. |
| 2 | **Status revert to `not_contacted`** | **Stamp `now()` on any status change**, reverts included. No special backward-transition logic. |
| 3 | **Convert lead to therapist** | **Out of scope.** Create Therapist manually when they subscribe; mark lead `subscribed` or delete the row. |
| 4 | **Dedup** | **Unique index on `phone_digits`.** Hard block with friendly validation (“This number is already a lead”) in Action — never surface a raw DB constraint error. |
| 5 | **Icon** | **`heroicon-o-phone-arrow-up-right`** — reads as outreach intent. |
| 6 | **Admin Service layer** | **Build-time choice:** Repository + Admin Service (full pattern) or Repository-only (acceptable for single-table CRUD). |

---

## 10. References

| Artifact | Path |
|----------|------|
| Admin panel provider | `app/Providers/Filament/AdminPanelProvider.php` |
| People — Admins page | `app/Filament/Admin/Pages/Admins.php` |
| People — Therapists page | `app/Filament/Admin/Pages/Therapist/Therapists.php` |
| People — Patients page | `app/Filament/Admin/Pages/Patients.php` |
| Closest analog (inbound contacts) | `app/Filament/Admin/Pages/ContactSubmissions.php` |
| Contact domain | `app/Domains/PublicIntake/Submissions/` |
| Enum + badge pattern | `app/Domains/PublicIntake/Submissions/Enums/ContactEnquiryType.php`, `Support/ContactEnquiryTypeBadgeVariant.php` |
| Filter pattern rule | `.cursor/rules/theralink-filters-pattern.mdc` |
| Form modal pattern rule | `.cursor/rules/theralink-form-modal-pattern.mdc` |
