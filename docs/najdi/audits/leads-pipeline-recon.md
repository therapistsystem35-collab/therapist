# Leads Pipeline Recon

Date: 2026-11-15
Scope: Phase 1 read-only recon for the Admin Leads pipeline upgrade and weekly xlsx import. No code changed. An earlier recon of the same feature exists at `docs/najdi/audits/therapist-leads-recon.md`. This document supersedes it for this work.

## Summary

- The feature is named `TherapistLead` / table `therapist_leads` under `app/Domains/PublicIntake/TherapistLeads`. It is a custom Livewire/Blade table, not a Filament Table.
- `phone` and `phone_digits` are both NOT NULL, and `phone_digits` is UNIQUE. Making phone optional means relaxing two NOT NULL constraints. No data changes. (Risk R1)
- The lead statuses do not include "New". The closest value is `not_contacted` ("Not contacted"), which is the column default. (Decision C)
- **The "Library import" feature does not accept uploads.** It reads a fixed server workbook (`public/data/exercises/exercises.xlsx`). So there is no upload, size, row-count or preview pattern to reuse. The parts worth reusing are the reader approach (PhpSpreadsheet, header-name matching) and the async-free row logic. The upload flow will be new. (Decision D)
- `TherapistLeadRepository` is concrete and has no interface binding. Lead actions write nothing to System Activity today.
- Existing bug: the Leads Prev/Next footer does not page. See section 4.

## 1. Current leads feature

### Schema (`therapist_leads`)

From `database/migrations/2026_09_12_000001_create_therapist_leads_table.php:13-30` and `2026_10_12_000003_add_converted_user_id_to_therapist_leads_table.php:13-16`:

| Column | Type | Null | Notes |
|---|---|---|---|
| id | bigint PK | no | |
| name | varchar(255) | no | |
| phone | varchar(255) | no | not indexed |
| phone_digits | varchar(30) | no | **UNIQUE** |
| status | varchar(32) | no | default `not_contacted`, indexed |
| notes | text | yes | |
| follow_up_date | date | yes | indexed |
| last_contacted_at | timestamp | yes | |
| source | varchar(32) | yes | indexed |
| converted_user_id | bigint FK users | yes | `nullOnDelete`, indexed |
| created_at / updated_at | timestamp | yes | created_at indexed |

The table has no soft deletes. Delete is a hard delete.

### Code

| Layer | File | Notes |
|---|---|---|
| Model | `app/Domains/PublicIntake/TherapistLeads/Models/TherapistLead.php` | fillable 13-23. Casts: status and source enums, `follow_up_date` date, `last_contacted_at` immutable_datetime. No relations, scopes or factory |
| Repository | `.../Repositories/TherapistLeadRepository.php` | `final`, **no interface, no binding**. `paginate` (17, pageName `leadsPage`), `find`, `existsByPhoneDigits` (34-47), `create`, `update`, `linkConvertedUserByPhone`, `matchableUnlinkedLeads` (raw Postgres regex), `linkLead`, `delete`, `filteredQuery` (157-196) |
| Services | none | The domain has no `Services/` folder |
| Actions | `CreateTherapistLeadAction.php:23`, `UpdateTherapistLeadAction.php:23` | Normalize the phone, run the duplicate check, stamp `last_contacted_at` when a non-default status is set or the status changes |
| DTOs | `CreateTherapistLeadData`, `UpdateTherapistLeadData`, `TherapistLeadFilterData` | `fromArray` factories |
| Support | `TherapistLeadPhone.php` (`normalize` via `PhoneE164Normalizer::formatOrBlank`, `digits`), `TherapistLeadStatusBadgeVariant.php` | |
| Exceptions | `DuplicateTherapistLeadPhoneException` ("This number is already a lead."), `InvalidTherapistLeadDataException` | |
| Listener | `LinkTherapistLeadOnTherapistCreatedListener.php` | Links leads to a new therapist by phone. Registered at `AppServiceProvider.php:344-345` |
| Policy | `.../Policies/TherapistLeadPolicy.php` | Every ability returns `$user->isAdmin()`. Registered at `AppServiceProvider.php:208-211` |
| Page | `app/Filament/Admin/Pages/Leads.php` | Group People, sort 12, `PER_PAGE = 10` (37). `canAccess` + `mount` authorize `viewAny` (127-137). Create, update and delete authorize per call (233, 288, 364). Rules 446-471 |
| View | `resources/views/filament/admin/pages/leads.blade.php` | One inline Alpine `x-data` (36-171) for three modals. Filter bar 189-261. Table 298-373. `x-ui.pagination-footer` 378-397 |
| Partials | `pages/partials/create-lead-modal`, `edit-lead-modal`, `lead-form-fields`, `lead-edit-form-fields-alpine`, `delete-lead-confirm` | Edit is Alpine `x-model`, create is Livewire `wire:model` |
| CSS | `public/css/filament/Admin/Pages/leads.css` (364 lines, `leads-page__*`) | Media queries only. The table is a horizontal scroll at `min-width: 760px` with no phone card mode. Registered at `AdminStyleRegistry.php:120` |

Current validation (`Leads.php:449-454`, the same for edit):

```php
'createData.name'           => ['required', 'string', 'min:1', 'max:255'],
'createData.phone'          => ['required', 'string', 'regex:'.AdminUserFieldGuard::E164_PATTERN],
'createData.status'         => ['required', 'string', Rule::in(TherapistLeadStatus::values())],
'createData.source'         => ['nullable', 'string', Rule::in(TherapistLeadSource::values())],
'createData.follow_up_date' => ['nullable', 'date'],
'createData.notes'          => ['nullable', 'string', 'max:5000'],
```

Current filter behavior: search uses `name ilike` and `phone_digits like` (digits only). Status and source are exact matches. Overdue means `follow_up_date < today` AND the status is not terminal. Status, source and overdue apply only when **Apply** is clicked. The order is fixed: `follow_up_date ASC NULLS LAST, created_at DESC`.

### Tests touching leads

- `tests/Feature/Domains/PublicIntake/TherapistLeads/TherapistLeadActionsTest.php` covers create defaults, `last_contacted_at` stamping, and the duplicate phone exception.
- `tests/Feature/Domains/Analytics/AdminAnalyticsCaptureTest.php:58-88` covers lead linking on therapist creation and the backfill command.
- `tests/Unit/Domains/Analytics/Admin/AdminAnalyticsSectionsTest.php:204-218` and `AdminAnalyticsFixPassTest.php:109-126` cover the funnel "leads" step.
- `tests/Unit/Architecture/EmptyStateComponentGuardTest.php:64` denylists `leads-page__empty`.
- `tests/Browser/Admin/OpsSmokeTest.php:231-257` is a smoke test. The Browser suite is excluded from the full run.
- No test covers the Livewire page itself: filters, pagination, page validation, or access.

## 2. Status and source values

Both live in enums under `app/Domains/PublicIntake/TherapistLeads/Enums/`, with `values()` and `options()` helpers.

- `TherapistLeadStatus`: `not_contacted` (Not contacted, default), `contacted`, `interested`, `follow_up_later`, `not_interested`, `subscribed`. `isTerminal()` is true for `not_interested` and `subscribed`.
- `TherapistLeadSource`: `referral`, `cold_outreach`, `event`, `inbound`. Nullable, and shown as "Not specified" when empty.
- String literals outside the enums: `'not_contacted'` defaults at `Leads.php:84,105` and `leads.blade.php:51,84,99`. Analytics tests use literals for `not_contacted`, `inbound`, `event`, `referral` and `subscribed`. The plan keeps all of these unchanged.

## 3. File import and spreadsheet packages

- Installed: `maatwebsite/excel` 3.1.69 (direct), `phpoffice/phpspreadsheet` 1.30.5 (via excel), and `openspout` 4.32 (transitive). libphonenumber is not installed.
- Library import (`app/Filament/Admin/Pages/ExerciseLibraryImport.php`, reader `app/Domains/Exercises/Support/ExerciseXlsxReader.php`):
  - Reads a fixed path with `IOFactory::load()` and then `getActiveSheet()->toArray()` (`ExerciseXlsxReader.php:123-125`).
  - Matches columns by lowercased, trimmed header name, and throws when the required headers are missing (131-148). **The lead import reuses this approach.**
  - Does not reuse: no upload, no limits, no preview, and no transaction. Rows are queued through `Bus::batch`, and nothing is written to System Activity.
- For the lead file, the reader opens the workbook with PhpSpreadsheet in read-data-only mode, loads only the `New leads` sheet by name (`setLoadSheetsOnly`), and reads cell values as text. Formulas are not evaluated, so `toArray(null, false, ...)` is used.
- **Export precedent:** `Excel::raw(new SomeExport($rows), Excel::XLSX)` (`ExportMonthlyNeglectedCasesReportAction.php:19`) plus `ExportResponse::stream()`. `SpreadsheetFormulaGuard::sanitize()` (`app/Core/Export/SpreadsheetFormulaGuard.php:14`) protects against formula injection. The bulk "export selection" uses these as-is.

## 4. Admin table conventions to match

| Concern | Existing pattern | Source |
|---|---|---|
| Pagination | Named page via `WithPagination`, custom numbered window, "Showing X to Y of Z" | `SystemActivity.php:19,86-90`, `system-activity.blade.php:4-13,333-350` |
| Per page | `#[Url(as: 'perPage')]` + select, normalized against allowed values | `SystemActivity.php:22,60-61,392-397`. Options are a class constant there; `config/whatsapp_reminder_log.php:21-23` keeps them in config. Leads will use config (rule 7) |
| Row numbers | `(currentPage - 1) * perPage + $loop->index + 1` in a "No." column | `system-activity.blade.php:291-293` |
| Sorting | **None anywhere on custom admin pages.** It will be new: whitelisted `sort`/`direction` Livewire properties with `#[Url]` | - |
| Bulk actions | **None anywhere.** Selection, select-all and bulk actions will be new | - |
| Stat cards with click-to-filter | `<button>` cards with `wire:click="filterByCard('...')"`, `--active` modifier, `__card-label/value/note` | `whatsapp-messages.blade.php:102-147`, `WhatsAppMessages.php:176-182` |
| Modals | Alpine state in the page `x-data`, `<x-form-modal>` and `<x-confirm-modal>`, server closes via a dispatched browser event | `leads.blade.php:36-171`, `partials/delete-lead-confirm.blade.php` |
| Inline row edits | **None anywhere.** Will be new: a row `<select>` and date input calling a Livewire method with the lead id | - |
| Phone layout | Container query card mode under `@container main (max-width: 52rem)`, `td::before { content: attr(data-label) }` | `system-activity.css:833-920`, container defined at `admin-panel.css:55-56` |
| Access | Panel `EnsureUserIsAdmin` + page `canAccess` with policy | `AdminPanelProvider.php:96-100`, `Leads.php:127-137` |

**Existing bug:** `leads.blade.php:392-393` passes `on-next="gotoPage"` / `on-prev="gotoPage"` to `x-ui.pagination-footer`, which renders `wire:click="gotoPage(<n>)"`. Livewire's `gotoPage($page, $pageName = 'page')` sets the page named `page`, but the paginator reads `leadsPage` (`TherapistLeadRepository.php:24`, `Leads.php:157`). So Prev/Next has no effect. The rewrite replaces this footer with the System Activity numbered pattern, which fixes it.

## 5. Phone normalization

- Canonical normalizer: `app/Domains/Users/Support/PhoneE164Normalizer.php`, with `formatOrBlank()` (105), `comparable()` (137) and `digits()` (165). Rules are in `PhoneNumberRules.php`, including `isLebanonLandline()` (106-115).
- Leads already use `TherapistLeadPhone::normalize()` (built on `formatOrBlank`) for `phone` and `digits()` for `phone_digits`. The import uses the same class, so imported and hand-entered phones collide on the same `phone_digits` key.
- WhatsApp: `app/Domains/Automation/Support/WhatsAppRecipientNumber::toE164()` (22) returns null for landlines and invalid numbers. There is no shared chat URL builder; `ResolveAppointmentContactLinkAction.php:45` builds `https://wa.me/<digits>` inline. The plan adds a small `TherapistLeadContactLinks` support class using `toE164`, so landline leads get no WhatsApp button.
- URL safety precedent: `ExerciseVideoUrl::isValid()` (http/https only, a host, max 2048) and `ExerciseVideoLink::normalize()`. Nothing parses Instagram handles today.

## 6. System Activity

- `AuditLogService::log(string $action, ?Model $target, ?int $actorId, array $old, array $new, ?string $entityType, ?int $entityId)` (`app/Core/Audit/Services/AuditLogService.php:15-23`).
- Batch precedent: `ExportContactSubmissionsAction.php:50-65` logs `admin.contact_submissions_exported` with a null target and a string entity type.
- Labels are in `ActivityLabels.php` (`ACTION_LABELS`, `ENTITY_LABELS`) and `AuditActionCatalog.php`. Neither has lead entries.
- Proposed actions:
  - `therapist_leads.imported` (null target, entity type `therapist_leads`, new values: file name, batch, created / skipped / invalid counts)
  - `therapist_leads.bulk_updated`
  - `therapist_leads.bulk_deleted`
  - `therapist_leads.exported`

  All four would be added to both label maps. Single-row create, edit and delete stay unlogged, matching today, unless you want them logged as well.

## Decisions needed

### Decision C: what "New" means

The brief says imported rows come in as **New**, and the summary strip has a **New this week** card. There is no `new` status.

- **Recommended:** imported rows get `not_contacted` (the existing default). "New this week" counts leads with `created_at` in the last 7 days, whatever their status. No enum change, and analytics literals stay valid.
- Alternative: rename the `not_contacted` label to "New". This is a label-only change; the stored value stays the same.

The file's own `Status` column is ignored on import.

### Decision D: upload handling (no precedent)

- **Recommended:** Livewire `WithFileUploads` on the Leads page.
  - Validation: `mimes:xlsx`, the size from config, and an admin check.
  - **Preview:** parse into a DTO list and show the new / duplicate / invalid counts with per-row reasons.
  - **Confirm:** re-read the same temporary upload server-side and re-run validation and duplicate checks inside `DB::transaction`. Preview state from the client is never trusted.
  - Runs synchronously. A weekly file is hundreds of rows, under the configured row cap.

### Decision E: what `external_id` means across weeks

If the file's `ID` column restarts each week (1, 2, 3...), then "duplicate if external_id exists" would wrongly skip most of next week's rows.

- **I need to see one real file, or you to confirm, that IDs are globally unique across files.**
- If they are not, I'd match external_id only within the same `import_batch`, or drop it from the duplicate rule.

### Decision F: repository interface

The project rule says interfaces are mandatory, but `TherapistLeadRepository` has none.

- **Recommended:** add `TherapistLeadRepositoryInterface`, bind it in a provider, and switch the existing injections (the page, both actions, the listener and the backfill command) to the interface.
- That touches files outside this feature's core, but only at their type hints.

## Proposed schema change

New migration `2026_11_15_000001_add_pipeline_fields_to_therapist_leads_table.php`:

| Column | Type | Index |
|---|---|---|
| type | varchar(16) null (`clinic`, `independent`), backed by a new `TherapistLeadType` enum | index |
| city | varchar(120) null | - |
| region | varchar(120) null | index |
| instagram_handle | varchar(30) null, lowercase, no `@`, no URL | partial unique `WHERE instagram_handle IS NOT NULL` |
| website | varchar(500) null, http/https only | - |
| followers | unsigned int null | index (sort) |
| found_at | date null | index (sort and "new this week") |
| external_id | varchar(64) null | index (non-unique, see Decision E) |
| import_batch | varchar(64) null (for example `2026-11-15`, from the file name) | index |

Constraint changes in the same migration. These relax constraints only and change no rows:

- `phone` and `phone_digits` become nullable. The unique index on `phone_digits` stays, and Postgres allows multiple NULLs.
- A Postgres CHECK constraint `therapist_leads_phone_or_instagram` requires `phone_digits IS NOT NULL OR instagram_handle IS NOT NULL`. Every existing row has a phone, so it passes.
- `down()` drops the new columns, indexes and the CHECK. It does **not** restore NOT NULL on `phone`, because it would fail once Instagram-only rows exist. I will note that in the migration.

Sources: add `google_maps`, `instagram_search` and `instagram_google` to `TherapistLeadSource`. The file's labels map to them case-insensitively. Existing values stay.

No trigram index for search. `ilike '%term%'` on a few thousand rows is fine. I'll revisit if the table grows.

## Proposed Phase 2 file list

| Action | File | Purpose |
|---|---|---|
| Create | `config/therapist_leads.php` | `import.max_file_kb` (5120), `import.max_rows` (2000), `import.sheet` (`New leads`), `per_page_options` ([25, 50, 100]), `default_per_page` (25), `notes_preview_length` (80) |
| Create | migration above | Columns, indexes, nullability, CHECK |
| Create | `Enums/TherapistLeadType.php` | Clinic, Independent |
| Create | `Contracts/TherapistLeadRepositoryInterface.php` | Decision F |
| Create | `Contracts/TherapistLeadImportReaderInterface.php` + `Support/TherapistLeadXlsxReader.php` | Reads the "New leads" sheet by header name, throws a typed exception listing missing headers |
| Create | `Support/TherapistLeadRowNormalizer.php` | Cell-to-value rules: phone, Instagram handle from link or text, website scheme check, region "Instagram" becomes null, followers as an integer, found date parse, source map, type map |
| Create | `Support/TherapistLeadContactLinks.php` | WhatsApp URL from `WhatsAppRecipientNumber::toE164`, Instagram URL from the handle, safe website URL |
| Create | `DTO/TherapistLeadImportRowData.php`, `DTO/TherapistLeadImportPreviewData.php`, `DTO/TherapistLeadImportResultData.php`, `DTO/TherapistLeadBulkActionData.php` | |
| Create | `Services/TherapistLeadImportService.php` (+ interface) | Builds the preview: new / duplicate / invalid with a reason. Duplicates within the file are caught too |
| Create | `Actions/ImportTherapistLeadsAction.php` | Transaction. Creates new rows. Fills only empty fields on matched leads, and never touches status, notes or follow-up. Audit log |
| Create | `Actions/BulkUpdateTherapistLeadsAction.php`, `Actions/BulkDeleteTherapistLeadsAction.php`, `Actions/ExportTherapistLeadsAction.php` + `Exports/TherapistLeadsExport.php` | Bulk status, follow-up, delete and xlsx export, each with an audit log |
| Create | `Exceptions/TherapistLeadImportException.php` | Bad type, too large, too many rows, missing sheet or headers |
| Create | `resources/views/filament/admin/pages/partials/import-leads-modal.blade.php` | Upload, preview, confirm, summary |
| Create | `partials/leads-stat-cards.blade.php`, `partials/leads-bulk-bar.blade.php` | Keep the main view readable |
| Create | `tests/Feature/Domains/PublicIntake/TherapistLeads/TherapistLeadImportTest.php`, `TherapistLeadsPageTest.php`, `TherapistLeadBulkActionsTest.php` | Items 27-33, built with in-test PhpSpreadsheet fixtures, no binary fixtures |
| Modify | `Models/TherapistLead.php` | New fillable and casts |
| Modify | `Enums/TherapistLeadSource.php` | Three new cases |
| Modify | `Repositories/TherapistLeadRepository.php` | Implements the interface. Adds sorting (whitelist), new filters, stat counts (one grouped query), duplicate lookups in bulk (`whereIn` per key, so no per-row queries), and bulk updates |
| Modify | `DTO/CreateTherapistLeadData.php`, `UpdateTherapistLeadData.php`, `TherapistLeadFilterData.php` | New fields, sort, direction, per page |
| Modify | `Actions/CreateTherapistLeadAction.php`, `UpdateTherapistLeadAction.php` | Phone optional, at least one of phone or Instagram, Instagram duplicate check |
| Modify | `Exceptions/InvalidTherapistLeadDataException.php` | Message for "phone or Instagram required" |
| Modify | `app/Filament/Admin/Pages/Leads.php` | Upload, sort, per page, cards, selection, inline status and follow-up, new rules |
| Modify | `leads.blade.php`, `lead-form-fields.blade.php`, `lead-edit-form-fields-alpine.blade.php`, `create-lead-modal.blade.php`, `edit-lead-modal.blade.php` | New columns and fields. Replaces the broken pagination footer |
| Modify | `public/css/filament/Admin/Pages/leads.css` | Cards, bulk bar, contact links, overdue highlight, container query card mode |
| Modify | `app/Core/Audit/Support/ActivityLabels.php`, `AuditActionCatalog.php` | New action and entity labels |
| Modify | the provider hosting lead bindings (AppServiceProvider or a new `TherapistLeadsServiceProvider`) | Interface bindings |
| Modify | `Listeners/LinkTherapistLeadOnTherapistCreatedListener.php`, backfill command | Type-hint the interface only |
| Modify | `tests/Feature/.../TherapistLeadActionsTest.php` | Phone-optional cases |
| Delete | none expected | The old pagination-footer usage leaves with the view rewrite. `x-ui.pagination-footer` is shared and stays |

## Risks

- **R1, constraint relaxation.** Making `phone` nullable is a column alter, not a pure column add. It changes no data, but code that assumes `phone` is a string will now see null. Affected code: `linkConvertedUserByPhone`, `matchableUnlinkedLeads` and the `@phoneDisplay` directive. All three need null guards, and I'll cover them with tests.
- **R2, analytics funnel.** The admin funnel "leads" step counts leads created in the period (`AdminAnalyticsSectionsTest.php:204-218`). A weekly import of a few hundred rows will raise that number sharply. That may be what you want, but it changes what the metric means.
- **R3, external_id semantics.** See Decision E.
- **R4, Instagram handle matching.** Handles are case-insensitive, so they are stored lowercased. Matching against existing leads that came from the same handle is exact after normalization. Inputs like `instagram.com/x/?hl=en` or `@X` all reduce to `x`.
- **R5, inline status changes.** These go through `UpdateTherapistLeadAction`, so `last_contacted_at` stamping stays consistent with the edit form.
- **R6, file content.** Every cell is cast to string, trimmed and length-capped before validation. Formula cells are read as their stored value, not evaluated. Output is escaped with Blade `{{ }}`. Links are built server-side and only emitted when the scheme is http or https, with `rel="noopener noreferrer" target="_blank"`. Export cells go through `SpreadsheetFormulaGuard`.
- **R7, filter apply model.** Today status, source and overdue need Apply. Clicking a stat card applies a filter immediately. I'll make the selects apply on change too, so the two don't behave differently. Tell me if you prefer to keep the Apply button.

## Verification plan

- Run everything inside the app container. Migrations run locally only.
- Targeted run while building: `php artisan test tests/Feature/Domains/PublicIntake/TherapistLeads`.
- Final run, twice in a row: `php artisan test --parallel --exclude-testsuite=Browser`. Report both counts.
