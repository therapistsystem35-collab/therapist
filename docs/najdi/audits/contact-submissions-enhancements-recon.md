# Contact Submissions Enhancements — Phase 1 Recon

Date: 2026-07-22  
Scope: read-only recon for the existing Admin Contact Submissions page. No application code or tests were changed or run.

## Executive findings

- The page is still a discovered Filament `Page` with Livewire state and `WithPagination`, rendered by a custom Blade `<table>`. It does **not** use Filament's `Tables\Table` builder.
- The list already follows the intended DDD path: Page -> `ContactSubmissionFilterData` -> `IContactSubmissionAdminService` -> `IContactSubmissionRepository::paginate()` -> model query. Search is SQL-side, case-insensitive, limited to name/email, and paginated 10 rows at a time.
- The canonical enquiry type source is the backed `ContactEnquiryType` enum. It contains seven values: `request_access`, `plans_and_pricing`, `account_help`, `product_question`, `privacy_or_security`, `feedback`, and `other`.
- A long message is not merely discarded today: the row presenter keeps the full message and the Blade table uses native `<details>` for messages longer than 120 characters. However, the summary is just the truncated message, so the expansion affordance can be visually ambiguous and there is no labeled "View Details" row action.
- Admin uses separate pages for rich, editable Patient/Therapist entities, but uses bounded `<x-form-modal>` dialogs for read-only full row records such as subscriptions and discounts. A contact-submission details modal is the closest and best precedent.
- For CSV, the closest exact precedent is `ExportAdminAnalyticsAction`: a dedicated Action creates CSV with `fputcsv()` and returns a streamed download. Maatwebsite Excel is installed, but it is unnecessary for this straightforward CSV. The Admin Patients export adds the more important list-export convention: serialize the page's active filters into the export URL, rebuild the same filter DTO server-side, share one repository query path, and call `->get()` for the export rather than pagination.
- CSV fields must use `SpreadsheetFormulaGuard`, including user-controlled request metadata. The guard explicitly cites CSV injection and protects values beginning with `=`, `+`, `-`, `@`, tab, or carriage return.
- Admin Analytics implements “Pattern C”: immediate period pills plus a custom From/To range that does nothing until both dates are present and Apply is clicked. Invalid/incomplete ranges are rejected rather than silently falling back.
- “Filter in days” is ambiguous. Recommended interaction: support **both** rolling quick presets (`Last 7 days`, `Last 30 days`, `Last 90 days`) and a custom inclusive From/To range with Pattern C Apply/Clear behavior. This retains the Analytics two-mode precedent while making the preset meaning explicit for a chronological inbox.

## 1. Current page architecture

### Filament Page and Blade table

`app/Filament/Admin/Pages/ContactSubmissions.php` is a final Filament `Page` with:

- `WithPagination`;
- a fixed page size of 10;
- Livewire `public string $search` state;
- `updatedSearch()` and `clearSearch()` methods that reset the named `contactSubmissionsPage` paginator;
- service injection through `boot()`;
- a `getViewData()` call into the admin contact-submission service;
- out-of-range-page recovery by resetting and re-querying page 1.

The page points at `resources/views/filament/admin/pages/contact-submissions.blade.php`. That view renders the search input, result summary, empty state, hand-written Blade `<table>`, and Laravel paginator links. There is no `table(Table $table): Table`, no `InteractsWithTable`, and no Filament table column/action/filter configuration. Task C's custom Blade/Livewire pattern is therefore still the exact current architecture.

The current columns are Contact (name/email/phone), Enquiry, Subject, Message, Request metadata (IP/user agent), and Submitted. The presenter formats `submitted_at`, falling back to `created_at`, as `Y-m-d H:i`.

### Existing list query path

The current data flow is:

1. `ContactSubmissions::getViewData()` trims the Livewire search value and creates `ContactSubmissionFilterData(search: ...)`.
2. `IContactSubmissionAdminService::paginate()` / `ContactSubmissionAdminService::paginate()` delegates to the repository.
3. `IContactSubmissionRepository::paginate()` / `ContactSubmissionRepository::paginate()` builds the Eloquent query and returns a `LengthAwarePaginator` with the named paginator.
4. The service maps each model through `ContactSubmissionRowPresenter` without replacing the paginator.

The repository orders by `COALESCE(submitted_at, created_at) DESC`, then `id DESC`. If search is present, it adds one grouped predicate containing case-insensitive name OR email matching. New date/category constraints can be appended to this same builder; because each additional `where` sits outside the grouped search closure, the resulting semantics are naturally:

`(name matches OR email matches) AND effective date matches AND enquiry type matches`.

`ContactSubmissionFilterData` currently contains only `?string $search`, and the repository contract exposes only the paginated read. Phase 2 should extend that DTO and shared repository query path rather than query `ContactSubmission` from the Page, controller, or export Action.

For legacy rows, both `enquiry_type` and `submitted_at` are nullable because Task C added them to an existing table. The existing list deliberately treats the effective submitted timestamp as `COALESCE(submitted_at, created_at)`. Date filtering should use the same expression so an older row does not display under one timestamp but filter under another.

### Canonical enquiry/category values

`app/Domains/Contact/Enums/ContactEnquiryType.php` is the single canonical set:

| Stored value | Display label |
|---|---|
| `request_access` | Request access |
| `plans_and_pricing` | Plans and pricing |
| `account_help` | Account help |
| `product_question` | Product question |
| `privacy_or_security` | Privacy or security |
| `feedback` | Feedback |
| `other` | Other |

The public request validates with `Rule::enum(ContactEnquiryType::class)`, the controller converts using `ContactEnquiryType::from()`, the repository persists the enum's backed value, and `ContactPageData` populates the public dropdown from `ContactEnquiryType::options()`. The Admin category dropdown should use the same `options()` method plus an `All enquiry types` option; it should not duplicate the labels in Blade.

The model casts `enquiry_type` back to `ContactEnquiryType`. Null legacy values are rendered as `—` and will appear only under the unfiltered/all selection.

## 2. View Details precedent and recommendation

### What currently exists for the message

`ContactSubmissionRowPresenter` retains both the complete message and a 120-character preview. In the Blade table:

- messages of 120 characters or fewer are rendered in full;
- longer messages render a native `<details>` element whose `<summary>` is the preview and whose expanded `<p>` is the full message;
- all values use escaped Blade interpolation (`{{ ... }}`), not raw HTML;
- user agent is separately shortened at 70 characters and exposes the complete value only in a `title` attribute.

Thus Task C did build an expandable message affordance, but not an explicit action. The screenshot's “truncated inline with no visible expand action” is consistent with the markup: the disclosure control is the preview itself and carries no “Expand” or “View details” label. It also does not gather the other fields into one complete record view.

### Admin precedents

There are two conventions, selected by record complexity:

- Admin Patients and Therapist rows link to separate `PatientDetail` / `TherapistDetails` pages. Those are substantial entity workspaces with editing, account controls, relationships, subscription/quota operations, breadcrumbs, and multiple sections.
- Read-only full row records use modals. `plan-details.blade.php` has eye-icon “View full subscription details” and “View full discount details” buttons; each opens a bounded shared `<x-form-modal>` partial. The subscription modal shows a field grid plus full notes and only a Close action. The shared notifications page similarly opens a detail modal for a full message.

No slide-over convention was found for this use case.

### Recommendation

Use a clearly labeled/accessible per-row **View Details** action that opens the established bounded `<x-form-modal>` read-only dialog. A separate page would add navigation/routing weight without corresponding edit or workflow behavior, and a slide-over would introduce a new pattern.

The modal should show name, email, phone, enquiry type label, subject, full message, IP address, full user agent, and effective submitted date. Preserve line breaks for the message and allow long message/user-agent content to wrap or scroll inside the bounded modal. Use Blade escaped output for stored values. Do not apply `LogRedactor`: current project use confines it to logs, and Task C already established that authorized Admin UI displays the stored contact content.

The row presenter already carries every complete field needed by the modal, so the view need not add an inline model query. Phase 2 can manage a selected presented row/ID through Page/Livewire state or the established Alpine row-payload modal pattern; either approach must keep data retrieval/presentation out of Blade query logic.

Once the explicit modal exists, the inline `<details>` control may remain as a convenience or the row can stay preview-only. To avoid two competing detail interactions, the cleaner recommendation is preview-only table text plus the single discoverable View Details action.

## 3. CSV export precedent and recommendation

### Established patterns

Two existing Admin exports provide complementary precedents:

1. `ExportAdminAnalyticsAction` is a dedicated domain Action. It builds rows, writes CSV with native `fputcsv()` into `php://temp`, packages an `ExportBinary`, and returns a `response()->streamDownload()` with `text/csv; charset=UTF-8`. `AdminExportController::analytics()` reconstructs date filter data from authenticated route query parameters and delegates to the Action.
2. Admin Patients serializes every applied page filter into its export link. `AdminExportController::patients()` rebuilds `AdminPatientFilterData`, and `AdminPatientsExport` calls `IAdminPatientRepository::listAllWithFilters()`. The repository shares `filteredUsersQuery()` with the paginated list but terminates the export with `->get()`.

Maatwebsite Excel is installed and is used by other spreadsheet-oriented exports, but a flat contact-submission CSV does not need workbook/sheet concerns. Native `fputcsv()` via a dedicated `ExportContactSubmissionsAction` (name indicative only) is both simpler and the closest exact CSV precedent.

### Filter state and query execution

The export should represent the current result set, not only the current page and not the always-unfiltered table. This is explicitly consistent with Admin Patients, whose export URL carries current search/status filters and shows “Exporting filtered results.”

Recommended boundary:

- Page builds an export URL containing only the applied `search`, date preset/custom range, and enquiry-type values.
- The authenticated Admin export route/controller validates/normalizes those scalar parameters and creates the same `ContactSubmissionFilterData` used by the list.
- A dedicated export Action/Service asks the contact admin service/repository for all matching records.
- Repository pagination and export both start from one private/shared filtered query builder; the export terminal is `->get()`, preserving the project's export convention and bypassing list pagination/cursor behavior.
- Contact list data is not currently cached, so this path also naturally bypasses caches. It must not route through the paginated method or export only the visible ten rows.

The exported ordering should remain the list ordering: effective submitted timestamp descending, then ID descending. The requested columns are Name, Email, Phone, Enquiry Type, Subject, Message, IP Address, User Agent, and Submitted At.

### CSV formula-injection safety

CSV needs the same formula guard as XLSX because spreadsheet applications interpret dangerous leading characters when a CSV is opened. `SpreadsheetFormulaGuard` explicitly references CSV injection and prefixes strings beginning with `=`, `+`, `-`, `@`, tab, or carriage return with an apostrophe.

Apply it to every text cell originating from a submission, including name, email, phone, enquiry label/value, subject, message, IP address, and user agent. Request metadata is attacker-controlled input too. Applying `sanitizeRows()` to all nine output columns is the least error-prone approach; headings are static and safe. `fputcsv()` handles CSV quoting/newlines, but quoting alone does not prevent spreadsheet formula execution.

The Analytics action also writes an audit event for its export. Contact submissions currently have no contact-specific audit event policy, and Task C deliberately did not introduce one. A dedicated Action is required here, but adding a new audit taxonomy should not be silently inferred from the CSV mechanics unless approval explicitly includes it.

## 4. Date range and category filter conventions

### Existing date toolbar behavior

Admin Analytics uses `ValidatesCustomDateRangeApply`, documented in code as “Pattern C”:

- period pills apply immediately;
- custom From and To inputs are draft values until Apply;
- Apply is enabled only when both dates are present;
- an incomplete range is cleared and produces an “Incomplete date range” danger notification;
- From after To is cleared and produces an “Invalid date range” notification;
- a valid range is inclusive from start-of-day through end-of-day;
- Clear removes the custom range and reloads the selected preset.

Analytics' existing preset labels are Weekly, Monthly, and Yearly, and its resolver means current calendar week/month/year—not rolling last 7/30/365 days.

### Resolving “filter in days”

The phrase could mean either rolling age presets or an explicit From/To picker. The current Analytics precedent supports both a quick selection and custom dates, but its calendar periods are not naturally phrased as “days.” For a submission inbox, rolling age is generally more useful than “current calendar month” and avoids the surprise that “Weekly” changes meaning at the Monday boundary.

Recommendation: support both:

- `All time` as the default;
- `Last 7 days`, `Last 30 days`, and `Last 90 days` immediate quick presets;
- Custom From/To using the exact Pattern C Apply/Clear and validation behavior.

This adapts the existing two-mode toolbar without inventing a third interaction. Presets should be resolved in the service layer into inclusive timestamps (for example, start of the date N-1 days ago through end of today), and custom ranges should be start-of-day through end-of-day. Selecting a preset should clear custom dates; successfully applying custom dates should visually deactivate the rolling preset. “All time” should clear all date constraints.

If product requires literal visual parity with Analytics rather than rolling semantics, Weekly/Monthly/Yearly can be substituted. That is not the recommendation because it does not clearly satisfy “filter in days.”

### Category filter

Use a simple dropdown with `All enquiry types` plus `ContactEnquiryType::options()`. The applied value should be the enum's backed string, while the UI displays its label. Unknown query-string values should normalize to all/no constraint (or be rejected at the controller boundary); they must never be interpolated into SQL.

### Pagination and combined filters

The contact page currently trims search and resets the named paginator to page 1 on every debounced search update and on Clear Search. Admin Patients likewise resets pagination after Apply/Clear for an AND-combined filter DTO. New contact filter transitions must reset `contactSubmissionsPage` to page 1:

- selecting/clearing an enquiry type;
- selecting All time or a rolling preset;
- successfully applying or clearing a custom date range;
- clearing all filters;
- existing search changes.

Drafting one custom date endpoint should **not** query or reset yet; only successful Apply changes the applied range. The query builder should add search, effective date, and category predicates independently so they combine with AND. The same applied DTO must feed the export link, ensuring list and CSV cannot drift.

## Recommended Phase 2 shape

Subject to approval, the smallest consistent implementation is:

1. Extend `ContactSubmissionFilterData` with normalized applied date/category state.
2. Extract one repository filtered query builder using effective timestamp `COALESCE(submitted_at, created_at)`, then expose paginated and all-for-export terminals; use `paginate()` for the UI and `get()` for export.
3. Extend the admin service contract/implementation so the Page and export Action do not bypass it.
4. Add Livewire filter state and Pattern C custom-range handling; populate category options from `ContactEnquiryType::options()`; reset the named paginator on applied changes.
5. Add a bounded shared modal opened by a View Details row action and display the complete escaped presented row.
6. Add an authenticated Admin export route/controller method and dedicated contact CSV export Action; serialize the current applied filters in the page link and guard all text cells with `SpreadsheetFormulaGuard`.
7. Add only the requested focused page/export/filter tests and run only their path/filter in Phase 2.

## Phase 1 stop gate

Recon is complete. No implementation code was written and no test suite was run. Await explicit approval before Phase 2.

## Post-gate decision

Phase 2 was approved on 2026-07-22. CSV export is audited as `admin.contact_submissions_exported` because it creates a portable copy of sensitive submission data and follows the Admin Analytics export precedent. The event contains only the actor, applied-filter metadata, result count, and format; it never contains search text or submission content. View Details remains unaudited because the same data is already available to the authorized Admin in the table/message affordance, and per-modal audit events would be noisy and incomplete access telemetry.
