# Admin panel parity recon: WhatsApp, Leads, Contact, System, Settings, Blog

**Scope and caveats.** Read-only, nothing edited. Main reference root is `origin/main:`, abbreviated **M**. Branch root is `(repo root)`, abbreviated **B**. Items marked UNVERIFIED were not read or not run. The scratchpad extract has no `database/migrations` or `config/whatsapp_reminder_log.php`, so main's migration history and WhatsApp config values are UNVERIFIED.

## 0. Cross-cutting findings

| Item | Result | Evidence |
|---|---|---|
| `payment_reminder` | **Dead.** Stored, shown, never read by any sender. The only readers are the settings page, the resource and the DTO. Disabled "Coming soon" in main. | M/app/Filament/Admin/Pages/SystemSettings.php:106, :162; M/resources/views/filament/admin/pages/settings.blade.php:343-354 |
| `expiry_reminders` | **Live** (read by `SubscriptionExpiryService`), but **disabled in main's UI**. Branch enables it. | M/app/Domains/Subscriptions/Services/SubscriptionExpiryService.php:69; B/resources/js/spa/pages/admin/SystemSettings.tsx:190-191 |
| `brand_logo_url` | **Does not exist in code** on either tree. Only mentioned in a QA doc, which claims it is fillable on the model. | `grep` across app, config, database and resources, both trees; B/docs/[05] TheraLink-QA-docs/Admin/09-system-settings.md:3 |
| LogBull nav link | **None.** Only `tests/Feature/Core/Logging/LoggingStackIsolationTest.php:8` asserts a `logbull` channel is absent. | Both trees |
| Nav badges on my pages | None, except Contact Submissions unviewed count (`ContactSubmissionBadge`, 15 s cache, 45 s poll constant). | M/app/Livewire/ContactSubmissionBadge.php:14-27 |
| Audit log writes | Leads: delete, bulk delete, bulk update, import, export. Contact export. Settings backup download (`system.backup_manual_downloaded`). **Blog: none. Settings saves: none. Contact delete and view: none.** | M/app/Domains/PublicIntake/TherapistLeads/Support/TherapistLeadAudit.php:13-23 |
| Play vs main, Leads | Play is an older design: Apply-button filters (`draft*` properties), fixed page size 10, no stat cards, no sort, no import/export/bulk, no drawer, no inline status or follow-up. Main adds all of these. | M/app/Filament/Admin/Pages/Leads.php (main) vs origin/play:app/Filament/Admin/Pages/Leads.php (play, method list) |
| Play vs main, System Activity | Play uses cursor pagination (`goToNextActivityPage`, `goToPreviousActivityPage`, `activityRowOffset`). Main uses numbered pages with a total. **The branch React page copies the play (cursor) design.** | play Leads/SystemActivity method lists |
| Play vs main, System Settings | Same 20 method names. Toast strings identical. Body-level diff not performed (UNVERIFIED). | play SystemSettings.php grep |
| Branch-only additions | Admin theme (`PUT /admin/settings/theme`, column `admin_panel_theme`, `PortalTheme`), "Patient" actor in System Activity with `actor_type` scoping, and `Appearance` settings section. None exist in main. | B/app/Http/Controllers/Api/Admin/AdminSystemSettingsController.php:98-107; B/database/migrations/2026_11_09_000001_add_admin_panel_theme_to_users_table.php; M has no `admin_panel_theme` (grep) |

**Dev R2 caution.** Per the user's memory note, the dev `r2` disk points at the shared prod bucket. The blog image writer (`BlogImageService::disk()`, default `r2`) and the queued contact-export job both write to R2. Do not exercise either on dev without checking the bucket target.

---

## 1. WhatsApp Messages (main only)

**Files:** M/app/Filament/Admin/Pages/WhatsAppMessages.php; M/resources/views/filament/admin/pages/whatsapp-messages.blade.php; M/resources/views/filament/admin/pages/partials/whatsapp-message-details-modal.blade.php; M/app/Domains/Automation/Services/WhatsAppMessageAdminService.php; M/app/Domains/Automation/Repositories/OutboundMessageReadRepository.php; M/app/Domains/Appointments/Services/WhatsAppReminderAdminService.php; M/app/Domains/Automation/DTO/WhatsAppMessageFilterData.php; M/app/Core/Support/PeriodPresetRange.php; M/public/css/filament/Admin/Pages/whatsapp-reminders.css

**a. Meta.** Class `WhatsAppMessages` (WhatsAppMessages.php:27). View `filament.admin.pages.whatsapp-messages`. CSS `whatsapp-reminders.css`. Slug `whatsapp-messages` (:71). Group `System` (:62). Label and title "WhatsApp Messages" (:64, :66). Sort 33 (:69), which ties with System Activity; the comment says "right after it". Icon `heroicon-o-chat-bubble-left-right` (:60). Badge: none.

**b. Data inventory.** No cache anywhere in the service or repository.

| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Sent | count `outbound_messages` status ∈ {sent, delivered, read} or failed with `provider_sid` | int | `number_format`; sub-note "Accepted by Meta" | 0 |
| Delivered | count `delivered_at` or `read_at` not null | int | sub "Reached the phone" | 0 |
| Read (reported) | count `read_at` not null | int | "At least N% of delivered" (floor), or "Nothing delivered yet" | 0 |
| Failed | problems = not_sent + failed | int | split lines "Not sent: N" / "Failed after sending: N" | 0 |
| Failure rate | (not_sent+failed)·100 / (sent+not_sent) | float, 1 dp, trailing zeros trimmed | "N%" | "None yet"; sub "Of messages sent or refused" |
| Top failure reason | `problemCodeCounts` top key → `WhatsAppErrorExplanation` label | string | "N messages" | "No failures" / "In this period" |
| Period label | PeriodPresetRange | string | "Today", "Last 7 days", "Last 30 days", "Last 90 days", "All time, since M j, Y", "M j, Y to M j, Y" | n/a |

**c. Table.**
- Columns in order: `#`, Sent (date, time, relative), From (therapist name or "TheraLink"; note "Private" or practice or "Clinic"), To (patient or recipient name; note file no · masked phone; "Guardian" tag), Type, About (appointment label, "Private session" or location), Status (badge plus reason plus "Older record" tag), Last update (or "Not recorded"), View.
- Sort: none. Fixed `created_at DESC, id DESC` (`OutboundMessageReadRepository.php:26-31`). Header text says "Newest first".
- Search: placeholder "Name, file number or phone", `wire:model.live.debounce.300ms`. Matches user name, therapist name, reminder patient name, recipient name or file no, and phone via `recipient_hash` (≥6 digits).
- Filters: Status (8 options: All, Queued, Sent, Delivered, Read, Not sent, Failed after sending, Not sent or failed). Therapist (combobox; up to 500 distinct therapist ids). Type (10 options; labels in `WhatsAppMessages::TYPE_OPTIONS`). Error reason (all distinct failed `error_code`, up to 200, labels from `WhatsAppErrorExplanation`). Source (All, Live, "Recorded from older records").
- Period pills: Today, 7 days, 30 days, 90 days, All, Custom (from/to dates, Apply). Default `7d`.
- Chips: "Search: …", "Status: …", "Therapist: …", "Type: …", "Reason: …", "Source". "Clear filters" button.
- Per page: 50, 100, 200. Default 50 (code fallback; config UNVERIFIED).
- Summary cards are click filters: Sent, Delivered, Read (reported), Failed (→ `problems`), Failure rate (→ `problems`), Top reason (→ `filterByReason`).
- Row action: View only. No bulk actions. No export.
- Pagination: "Showing X to Y of Z messages", Previous, numbered window of 5, Next.
- Empty: "No messages match these filters" with "Try another search, a longer period, or clear the filters.", or "No messages yet" with "WhatsApp messages sent in this period will appear here."

**d. Forms/modals.** None. Read-only detail modal:
- Title "Message details"; subtitle "Who it went to, what it was, and everything WhatsApp reported about it."
- Sections: Message (bubble; LTR and RTL halves split on `━━━━━━━━━━`; buttons list), From and to (links to therapist and patient pages), Phone ("Not stored" when absent), Type, Status, Source ("Recorded from older records"), Appointment (When "Not recorded", Where), What went wrong (stage, Meta code, title, message, details, "Meta error reference" link), Not sent, Timeline (per step; "Raw Meta data"; "Raw data removed after N days"), Recipient actions ("No button tap or link open has been reported yet.", "Link preview, not a person", "Tapped …"), Pricing.
- Stored-text note: "The text of this message is not stored. It used the approved X template." / "Message text was not stored for reminders sent before detailed logging."

**e. Actions.** Read-only, so no toasts. Action methods: `setPeriod`, `applyCustomRange` (via `ValidatesCustomDateRangeApply`), `filterByCard`, `filterByReason`, `removeFilter`, `clearFilters`, `goToMessagesPage` (dispatches `whatsapp-messages-scroll-top`), `loadDetails(encryptedId)` (authorises `view` on the outbound row, then merges `WhatsAppReminderAdminService::details`).

**f. States.** Status labels and tones (`WhatsAppMessageAdminService.php:257-269`):
- queued → "Queued" (amber)
- sent → "Sent" (blue)
- delivered → "Delivered" (teal)
- read → "Read" (green)
- failed with `provider_sid` → "Failed" (red)
- failed without → "Not sent" (red)
- other → `ucfirst(status)`

Timeline labels: "Queued", "Accepted by Meta", "Delivered", "Read", "Failed" or "Not sent", "Read: not reported" (with hint). Loading: "Loading message…". Missing: "This message could not be loaded."

**g. Live behaviour.** `wire:model.live.debounce.300ms` on search, `wire:model.live` on selects. Detail fetch is `$wire.loadDetails` through Alpine. No `wire:poll` in the blade. Loading overlay targets listed in the blade (`$loadingTargets`).

**h. Files.** No uploads. No downloads. Phone is decrypted only in the reminder detail path. Row ids are `EncryptedId`.

**i. Logic in the page class.** Mostly presentation. It holds `normalizeFilters` (WhatsAppMessages.php:381-395), chip labels (:264-293), the empty-page-to-page-1 fallback (:333-336), and the detail merge (:230-257). Aggregation lives in the services. Acceptable.

**j. Dead items.** None on this page. Sort tie at 33 is cosmetic.

**k. React status: missing.** No WhatsApp admin route in `B/routes/api.php` or `B/routes/panels.php`. No page under `B/resources/js/spa`. Backing classes missing on branch: `WhatsAppMessageAdminService`, `OutboundMessageReadRepository`, `WhatsAppReminderAdminService`, `WhatsAppErrorExplanation`, `PeriodPresetRange`, `AppointmentReminderMessage` (and its events table), `WhatsAppMessageFilterData`.
- Branch has `OutboundMessage` (`B/app/Domains/Automation/Models/OutboundMessage.php`) and the table (`B/database/migrations/2026_10_12_000006_create_outbound_messages_table.php`). The table is populated by `B/app/Domains/Automation/Repositories/OutboundMessageRepository.php`, so the data exists.
- Branch's table has no `read_at`, `last_status_at`, `error_title`, `error_message`, `error_details`, `button_taps`, `pricing_*`, `context_type`, `context_id`, `recipient_hash` or `backfill_key`. Main's service uses all of them. Main's migrations are UNVERIFIED.
- Branch's `applyReceipt` sets `status=read` and `delivered_at`, but never `read_at` (`OutboundMessageRepository.php:57-70`). A port of main's `read_at IS NOT NULL` logic would show zero reads.

**Smallest endpoint.** `GET /api/admin/whatsapp-messages?period=7d&status=all&q=&page=1&per_page=50` returning rows, summary and options in one call. Backed by `OutboundMessage` plus a port of `OutboundMessageReadRepository::paginate/count/problemCodeCounts` and `WhatsAppMessageAdminService::paginate/summary`. Slice without reminder join: To name from `user_id`, From from `therapist_id`, Type from `template_key`. Read card needs either a `read_at` column with receipt write-through or a status-based count. Detail endpoint (`GET …/{id}`) can follow later; it needs the reminder join and the error-explanation port.

**l. Parity gaps.** Entire page missing (see k). Also: no `per_page` mapping, and no reminder join, so To/About/Appointment blocks cannot match main.

**m. Readability.** N/A.

---

## 2. Leads (People group)

**Files:** M/app/Filament/Admin/Pages/Leads.php; M/resources/views/filament/admin/pages/leads.blade.php; M/resources/views/filament/admin/pages/partials/leads-stat-cards.blade.php; M/resources/views/filament/admin/pages/partials/leads-sort-header.blade.php; M/resources/views/filament/admin/pages/partials/leads-bulk-bar.blade.php; M/resources/views/filament/admin/pages/partials/import-leads-modal.blade.php; M/resources/views/filament/admin/pages/partials/lead-form-fields.blade.php; M/resources/views/filament/admin/pages/partials/lead-details-drawer.blade.php; M/resources/views/filament/admin/pages/partials/create-lead-modal.blade.php; M/resources/views/filament/admin/pages/partials/edit-lead-modal.blade.php; M/resources/views/filament/admin/pages/partials/delete-lead-confirm.blade.php; M/resources/views/filament/admin/pages/partials/bulk-delete-leads-confirm.blade.php; M/app/Domains/PublicIntake/TherapistLeads/Support/TherapistLeadRules.php; M/app/Domains/PublicIntake/TherapistLeads/Repositories/TherapistLeadRepository.php; M/app/Domains/PublicIntake/TherapistLeads/Actions/ExportTherapistLeadsAction.php; M/app/Domains/PublicIntake/TherapistLeads/Exports/TherapistLeadsExport.php; M/config/therapist_leads.php; M/public/css/filament/Admin/Pages/leads.css

**a. Meta.** Class `Leads` (Leads.php:61). View `filament.admin.pages.leads`. CSS `leads.css` and `form-modal.css`. Slug `leads` (:83). Group `People` (:79). Label "Leads" (:81). Sort 12 (:89). Icon `heroicon-o-phone-arrow-up-right` (:77). Access via `TherapistLeadPolicy::viewAny` (:167-172). Badge: none.

**b. Data inventory.** No cache. All computed per request.

| Label | Source | Type | Format | Empty |
|---|---|---|---|---|
| Total leads | `TherapistLeadRepository::stats()` COUNT | int | `number_format`; note "Show all leads" | 0 |
| New this week | created_at ≥ now − `new_this_week_days` (7) | int | note "Added in the last 7 days" | 0 |
| Contacted / Interested / Subscribed | status counts | int | "Status Contacted" etc. | 0 |
| Overdue | follow_up_date < today AND status ∈ open (not_contacted, contacted, interested, follow_up_later) | int | "Follow-up date has passed" | 0 |
| Region options | distinct region | list | — | empty list |
| Import batch options | distinct import_batch, desc | list | — | empty list |
| Row number | page offset + index | int | "#N" | — |
| Table meta | Type · City · Region | string | joined, blanks dropped | line hidden |
| Source meta | "12K followers · Found 3 Jan 2026" | string | `Number::abbreviate` | line hidden |
| Missing list | "Not recorded: type, city, …" | string | — | line hidden |
| Record line | "Imported from batch X · File ID · Added · Updated" | string | — | line hidden |
| Linked account | "Linked to a therapist account (user ID N)" | string | — | line hidden |

Notes preview: `Str::limit` to `therapist_leads.notes_preview_length` (80).

**c. Table.**
- Columns: checkbox "Select all", Lead (name button opens drawer, `#row`, table meta, notes preview), Contact (text plus icons: WhatsApp, Instagram, Email, Website), Source (label plus source meta), Status (inline select, 6 options), Follow-up (inline date input plus "Overdue" tag), Actions (View details, Edit, Delete).
- Sort: header buttons on Lead (`name`), Status (`status`), Follow-up (`follow_up_date`). Toolbar "Sort by": Default, Name, Followers, Found date, Follow-up, Status. Direction toggle. Default order: `follow_up_date ASC NULLS LAST, created_at DESC, id DESC`.
- Search: placeholder "Name, phone, Instagram, email or city", maxlength 120, debounce 300 ms. Matches name, city, email (ILIKE), instagram (LIKE on handle without `@`), phone digits.
- Filters: Status (All + 6), Source (All + 9), Type (All, Clinic, Independent), Region (All + distinct), Import batch (All + distinct), Contact ("Any contact", "Has phone", "Instagram only", "Email only"), "Overdue only" checkbox. "New this week" and "Overdue" via stat cards. Chips: "Search: …", "Status: …", etc. "Clear all".
- Per page: 25, 50, 100. Default 25.
- Row actions: View details (drawer), Edit (modal), Delete (confirm).
- Bulk: Change status (apply), Set date and Clear date, Export to Excel, Delete (confirm).
- Export columns (18, in order): Name, Phone, Instagram, Email, Type, City, Region, Website, Followers, Source, Found, Status, Follow-up date, Last contacted, Notes, Import batch, File ID, Created. File name `theralink-leads-YYYY-MM-DD.xlsx`. Max 1000 ids (`bulk_max_ids`). Synchronous stream, not queued.
- Empty: "No leads match your filters." / "Try adjusting your filters or clear them to see all leads." Or "Nothing here yet" / "Add therapists you have talked to, or import the weekly lead file." with "Add your first lead".
- Pagination: "Showing X to Y of Z leads", Previous, numbered window of 5, Next.

**d. Forms and modals.**

*Add lead* (create) and *Edit lead* (edit). Titles "Add lead" / "Edit lead". Subtitles "Track a therapist you have spoken to or have a phone number for." / "Update contact details, status, and follow-up information." Buttons "Add lead" / "Adding…" and "Save changes" / "Saving…".

Fields in order (`lead-form-fields.blade.php`):
1. Phone. Country input on create. Plain tel input on edit. Hint "E.164, e.g. +96170123456".
2. Instagram. Max 200.
3. Email. Optional. Max 254.
4. Website. Optional. Max 500.
5. Name *. Required, 1–255. Placeholder "Dr. Jane Smith".
6. Type. Default "Not specified".
7. Status *. Default "Not contacted". `wire:model.live`.
8. Source. Default "Not specified".
9. City. Max 120.
10. Region. Max 120.
11. Follow-up date. Date.
12. Found on. Date.
13. Followers. Integer ≥ 0.
14. Notes. Max 5000. Placeholder "Conversation summary, next steps".

Validation (`TherapistLeadRules`): name required "Name is required."; phone `required_without_all` instagram/email → "Enter a phone number, an Instagram handle or an email address."; phone regex → "Phone number must be in E.164 format."; email max → "Email address is not valid."; status required "Status is required."; status in "Please select a valid status."; source in "Please select a valid source."; type in "Please select a valid type."; followers "Followers must be a whole number." / "Followers cannot be negative."; found_at "Found date must be a valid date."; instagram "Instagram handle is not valid."; website "Website must be a link starting with http:// or https://.".

*Import leads.* Title "Import leads". Subtitle "Upload an .xlsx lead file. The New leads sheet is read if present, otherwise the sheet with lead columns." File input `.xlsx`, up to 5120 KB. Messages "Choose an .xlsx file to import." / "The file must be an .xlsx workbook." / "The file is larger than N KB." Preview groups: New ("Will be added as Not contacted."), Duplicates ("Skipped. Empty fields on the existing lead are filled in."), Already a therapist, Invalid, and a warnings group "Imported with a field left out". Result "Import finished" with counts (Created, Existing leads filled in, Skipped duplicates, Skipped already a therapist, Invalid rows). Buttons: Cancel, Choose another file, "Import N new leads" / "Importing…", Done. Max rows 2000 (`max_rows`).

*Delete lead.* Title "Delete lead?", subtitle "Remove this outreach record permanently.", body "Are you sure you want to delete <name>?" plus "This only removes the lead record. It does not affect any therapist account." Buttons "Delete lead" / "Deleting…".

*Delete selected.* Title "Delete selected leads?", body "Permanently delete N leads? This cannot be undone.", button "Delete leads".

*Drawer.* Title = name or "Lead details". Quick actions: WhatsApp, Instagram, Email, Website, Call. Dl: Phone, Instagram, Email, Website, Follow-up (with Overdue tag), Last contacted, Found, Followers. Notes or "No notes yet.". Footer: Close, Edit lead.

*Bulk bar.* "N leads selected" with "Actions" toggle and "Clear". Status select "Change status". Date input with "Set date" and "Clear date". "Export to Excel". "Delete".

**e. Actions.**

| Method | Validation | Writes / Action | Audit | Toast |
|---|---|---|---|---|
| createLead | form rules | CreateTherapistLeadAction | none | "Lead created"; error "Could not create lead" |
| updateLead / submitEditLeadFromClient | form rules | UpdateTherapistLeadAction | none | "Lead updated"; "Could not update lead"; missing → "Lead not found" / "That lead is no longer available." |
| updateLeadStatus | status enum | UpdateTherapistLeadStatusAction | none | "Status updated"; "Could not update status" |
| updateLeadFollowUp | date | UpdateTherapistLeadFollowUpAction | none | "Follow-up date updated"; "Could not update follow-up date" |
| applyBulkStatus | status enum; "Choose a status to apply." | BulkUpdateTherapistLeadsAction | `therapist_leads.bulk_updated` | "N leads updated" |
| applyBulkFollowUp / clearBulkFollowUp | "Choose a follow-up date, or use Clear date." | same | same | same |
| bulkDeleteSelected | authorise deleteAny | BulkDeleteTherapistLeadsAction | `therapist_leads.bulk_deleted` | "N leads deleted" |
| confirmDeleteLead | authorise delete | DeleteTherapistLeadAction | `therapist_leads.deleted` | "Lead deleted" |
| exportSelected | — | ExportTherapistLeadsAction | `therapist_leads.exported` | error "Could not export leads" only |
| confirmImport | file | ImportTherapistLeadsAction | `therapist_leads.imported` | "Leads imported" + "N leads added." |

Redirects: none. Modals close via `window` events.

**f. States.** Status options: Not contacted, Contacted, Interested, Follow up later, Not interested, Subscribed. Sources (9): Referral, Cold outreach, Event, Inbound, Google Maps, Instagram search, Instagram (Google), Instagram hashtag, Instagram, Directory (enum has 10 cases; labels above per `TherapistLeadSource.php`). Types: Clinic, Independent. Badge variants via `TherapistLeadStatusBadgeVariant`. Overdue tag.

**g. Live behaviour.** Search `wire:model.live.debounce.300ms`. Selects and "Overdue only" are `wire:model.live`. Inline status and date use `wire:change`. Alpine modals with `x-trap` on the drawer. Body scroll lock. JSON rows payload (`therapist-leads-rows-payload`) re-synced on `livewire:morph.updated`. No `wire:poll`.

**h. Files.** Import: Livewire temp upload, `.xlsx`, 5120 KB, parsed twice (preview, then confirm from the server copy). Export: xlsx `StreamedResponse` (no R2, no queue).

**i. Logic in the page class.** Substantial. `presentPreview` and `presentRow` (Leads.php:1082-1142). `activeCard` (:382-403). `moreFiltersActiveCount` (:492-498). `fieldForException` mapping (:1144-1154). `dispatchEditErrors` (:1156-1167). Filter normalisation (:968-984). Business rules are in Actions, which is correct.

**j. Dead items.** None on this page.

**k. React status: partial, with a schema gap.**
- Routes exist: `GET /admin/leads`, `POST /admin/leads`, `PUT /admin/leads/{lead}`, `DELETE /admin/leads/{lead}` (B/routes/api.php:234-237). Controller B/app/Http/Controllers/Api/Admin/AdminLeadController.php. Client B/resources/js/spa/lib/api/admin/leads.ts.
- Missing endpoints: stats, region and import-batch options, sort and direction, per page, `new_this_week`, type and contact-method filters, inline status and follow-up, bulk status, bulk follow-up, bulk delete, bulk export, import preview and confirm, single export.
- **Schema.** Branch migration `B/database/migrations/2026_09_12_000001_create_therapist_leads_table.php` has only name, phone, phone_digits, status, notes, follow_up_date, last_contacted_at, source. **No instagram_handle, email, website, type, city, region, followers, found_at, import_batch or external_id.** Branch `TherapistLead` `$fillable` lacks them too (`B/app/Domains/PublicIntake/TherapistLeads/Models/TherapistLead.php:13-23`). Main's form and export need all of them. A migration is the first prerequisite.
- Branch enums: only `TherapistLeadStatus` and `TherapistLeadSource`. No `TherapistLeadType`, `ContactMethod`, `SortColumn`, `TherapistLeadStatsData`, bulk DTOs, import service, export or contact-link classes, `DeleteTherapistLeadAction`, `UpdateTherapistLeadStatusAction`, `UpdateTherapistLeadFollowUpAction`.
- Branch's `AdminLeadController::destroy` calls the repository `delete()` directly (`B/app/Domains/PublicIntake/TherapistLeads/Repositories/TherapistLeadRepository.php:146-155`). **No `therapist_leads.deleted` audit entry.**
- Branch's `TherapistLeadRules::form()` requires phone always (`B/app/Domains/PublicIntake/TherapistLeads/Requests/TherapistLeadRules.php:24`). Main allows phone to be empty if Instagram or email is present.

**l. Parity gaps (most important first).**
1. Data schema: 10 missing columns (see k). Form, drawer, export and contact links cannot match main without a migration.
2. No bulk actions, import or export (select, status, follow-up, delete, Excel).
3. No stat cards; no "New this week" card; only an "Overdue only" checkbox.
4. Fixed 10 per page (`AdminLeadController::PER_PAGE`); no per-page control; main offers 25, 50, 100.
5. No sorting; main has header sorts and a "Sort by" toolbar.
6. No inline status or follow-up editing in the table.
7. No drawer. View details is missing; edit is the only detail path.
8. Missing filters: Type, Region, Import batch, Contact method, New this week.
9. Search covers name and phone only; main also covers city, email, Instagram.
10. Contact icons (WhatsApp, Instagram, Email, Website) missing.
11. Delete writes no audit entry.
12. Form validation messages differ from main's (see d); phone-required rule differs (see k).
13. Overdue badge vs filter mismatch, code reading only (not run). Branch `TherapistLeadRowResource.php:44-46` uses `follow_up_date->isPast()`, which flags today's follow-ups as overdue. Branch `filteredQuery` (`TherapistLeadRepository.php:182-184`) and main use strict `< today`, so today is excluded there. Main uses `lt(today())` (Leads blade :55-57).
14. Search term is not LIKE-escaped on branch (`TherapistLeadRepository.php:166`). `%` and `_` act as wildcards. Main escapes.
15. Default order has no id tie-breaker on branch.

**m. Readability.** `Leads.tsx` is about 300 lines. `LeadForm` is an inline component. `summaryOf` hard-codes English plural logic ("lead" / "leads", "matching"). `initialsOf` is local. Otherwise reasonable.

---

## 3. Contact Submissions (System group)

**Files:** M/app/Filament/Admin/Pages/ContactSubmissions.php; M/resources/views/filament/admin/pages/contact-submissions.blade.php; M/resources/views/filament/admin/pages/partials/view-contact-submission-modal.blade.php; M/app/Domains/PublicIntake/Submissions/Services/ContactSubmissionAdminService.php; M/app/Domains/PublicIntake/Submissions/Repositories/ContactSubmissionRepository.php; M/app/Domains/PublicIntake/Submissions/Support/ContactSubmissionRowPresenter.php; M/app/Domains/PublicIntake/Submissions/Support/ContactUnviewedCountCache.php; M/app/Domains/PublicIntake/Submissions/Actions/ExportContactSubmissionsAction.php; M/app/Http/Controllers/Exports/AdminExportController.php; M/app/Core/Export/SpreadsheetFormulaGuard.php; M/app/Domains/Exports/Support/AdminExportLimits.php; M/app/Livewire/ContactSubmissionBadge.php; M/public/css/filament/Admin/Pages/contact-submissions.css

**a. Meta.** Class `ContactSubmissions` (ContactSubmissions.php:19). View `filament.admin.pages.contact-submissions`. CSS `contact-submissions.css`. Slug not set (Filament default, UNVERIFIED). Group `System` (:28). Label "Contact Submissions" (:30). Sort 32 (:34). Icon `heroicon-o-inbox-stack` (:26). Badge: Livewire `ContactSubmissionBadge` in the sidebar, unviewed count.

**b. Data inventory.** List: 10 per page, no cache. Unviewed count: `ContactUnviewedCountCache` (key `contact_submissions:unviewed_count`, TTL 15 s).

| Label | Source | Format | Empty |
|---|---|---|---|
| Submission count | paginator total | `number_format` + "submission(s)" | 0 |
| Name | `name` | strong | — |
| Enquiry | `enquiry_type` label | badge (variant) | "—" |
| Subject | `subject` | plain | — |
| Phone (modal) | formatted or "—" | — | "—" |
| IP / User agent | raw or "—" | mono | "—" |
| Submitted | `submitted_at` ?? `created_at`, `Y-m-d H:i` | string | "—" |

Date presets: all, last_7 (today−6 to today), last_30, last_90, custom (from, to, inclusive).

**c. Table.** Columns: Contact, Enquiry, Subject, Actions ("View Details"). No sorting. Order `COALESCE(submitted_at, created_at) DESC, id DESC`. Search: name and email (`LOWER LIKE`, unescaped), placeholder "Name or email...", debounce 300 ms. Filters: Enquiry type (All + 8 types), Submitted (All time, Last 7 days, Last 30 days, Last 90 days, Custom range with from, to, Apply, Clear dates). Pagination: Laravel links. Row action: View Details only. Bulk: none.

Export: "Export CSV" button. Queued via `AdminExportController::contactSubmissions` (`POST /admin-dashboard/exports/contact-submissions`). Responses: "Export queued" / "We will notify you when your file is ready."; "Export already in progress". Columns (9): Name, Email, Phone, Enquiry Type, Subject, Message, IP Address, User Agent, Submitted At. File `theralink-contact-submissions-YYYY-MM-DD.csv`. Max 10 000 rows (`AdminExportLimits::MAX_ROWS`, silently truncated by `listAll`). Formula guard on all nine columns. Audit `admin.contact_submissions_exported` with `search_applied`, `date_from`, `date_to`, `enquiry_type`, `result_count`, `format` = csv.

Empty: "No contact submissions yet" / "New public contact enquiries will appear here." Or "No submissions match your filters" / "Try adjusting your search or filters."

**d. Forms and modals.** Details modal "Contact submission details" / "Full information received through the public contact form." Sections: Contact (mailto email, phone), Enquiry (Subject, Message), Technical details (IP address, User agent). Footer: "Delete submission" (native `confirm('Delete this contact submission permanently?')`, busy "Deleting…") and "Close".

**e. Actions.** `viewDetails`: `find` (404), authorise `view`, `markAsViewed` (cache forgotten), dispatch `refresh-sidebar`, open modal. `deleteSubmission`: authorise `delete`, delete, toast "Contact submission deleted". No audit on view or delete.

**f. States.** Badge variants from `ContactEnquiryTypeBadgeVariant`. Enquiry types (8): Request access, Plans and pricing, Account help, Product question, Privacy or security, Feedback, Waiting list, Other (`ContactEnquiryType`).

**g. Live behaviour.** `wire:model.live.debounce.300ms` on search. `wire:model.live` on enquiry and date preset. Alpine `@entangle('showDetailsModal')`. Body overflow lock. Sidebar badge poll 45 s (constant in `ContactSubmissionBadge.php:15`; the view that applies it is UNVERIFIED).

**h. Files.** Export file is generated by a queued job and uploaded to R2 (`GenerateAdminExportAction`, `R2PathBuilder`). Download route `admin.exports.download` (signed-URL details UNVERIFIED).

**i. Logic in the page class.** Date preset helpers (`setDatePreset`, `applyFilters`, `hasActiveDateFilter`) and the delete flow. Date resolution itself is in `ContactSubmissionAdminService::resolveDateRange`. Acceptable.

**j. Dead items.** None.

**k. React status: exists.**
- `GET /api/admin/contact-submissions` (index, `enquiry_types`), `GET …/{submission}` (show, marks viewed), `DELETE …/{submission}`, `GET …/unviewed-count`. Routes B/routes/api.php:138-140, 238-240.
- Same service: `ContactSubmissionAdminService` (B/app/Http/Controllers/Api/Admin/AdminContactSubmissionController.php:11, :34-96).
- Export is the shared web route (B/routes/panels.php:44) and `AdminExportController` (B/app/Http/Controllers/Exports/AdminExportController.php). `ExportContactSubmissionsAction` and `SpreadsheetFormulaGuard` exist on branch.
- Client `B/resources/js/spa/lib/api/admin/contactSubmissions.ts`. Page `B/resources/js/spa/pages/admin/ContactSubmissions.tsx`.

**l. Parity gaps.**
1. Delete confirm uses the app's `ConfirmModal`; main uses native `confirm()`. Acceptable, but a visible deviation.
2. Pagination is prev/next (`cursor` mode, ContactSubmissions.tsx:207). Main shows numbered links.
3. Main shows a visible summary line ("N submissions matching “q” with active filters"). Branch renders it `sr-only` (:161-165).
4. Search placeholder key `name_or_email` (text UNVERIFIED against main's "Name or email...").
5. Submitted-date format on the modal is UNVERIFIED (branch uses `<time>` of the raw value).
6. Date filter uses `DateRangeFilter`. Main's From/To/Apply/Clear layout is different; pixel parity UNVERIFIED.
7. Open-submission failure toast "Contact submission not found." applies to any error (`contactSubmissions.ts:66`).

**m. Readability.** `ENQUIRY_TYPES` duplicates the server list as a fallback and uses `get label()` getters. Clear enough.

---

## 4. System Activity (System group)

**Files:** M/app/Filament/Admin/Pages/SystemActivity.php; M/resources/views/filament/admin/pages/system-activity.blade.php; M/resources/views/filament/admin/pages/partials/system-activity-details-modal.blade.php; M/resources/views/components/ui/system-activity-actor-filter.blade.php; M/app/Core/Audit/Services/SystemActivityAdminService.php; M/public/css/filament/Admin/Pages/system-activity.css

**a. Meta.** Class `SystemActivity` (SystemActivity.php:16). View `filament.admin.pages.system-activity`. CSS `system-activity.css`. Slug not set (default, UNVERIFIED). Group `System` (:26). Label "System Activity" (:28). Sort 33 (:32). Icon `heroicon-o-clipboard-document-list` (:24). Badge: none.

**b. Data inventory.**
- Feed: `audit_logs`, no cache. Ordered `created_at DESC, id DESC`.
- Actor options: `actorOptions()` cached 60 s (`audit_logs:actors`). Shows "All actors", "System", then users who have audit rows.
- Action options: counts per action, no cache.
- Entity options: counts per entity type, no cache.
- Panels: static (All panels, Admin, Physio, Patient, Auth-shared).
- Time: time-ago plus "M j, g:i A". "Time not recorded" when absent.

**c. Table.**
- Columns: No., Time, Who (name plus role), What happened (sentence plus action label), About (entity link), View details.
- No sorting.
- Search: placeholder "Search action, actor, entity, or email...", debounce 300 ms. Matches action, entity type, user email and name, plus entity resolver search.
- Filters: Panel pills. Actor combobox (search, "No actors match. Try another name."). Action type combobox (search debounced 200 ms, 12 shown). Entity combobox (12 shown). Date pills: All time, 24 hours, 7 days, 30 days, Custom (from, to, Apply, Clear dates). Clear filters.
- Per page: 100, 200, 500. Default 100.
- Pagination: "Showing X to Y of Z events", Previous, numbered window of 5, Next.
- Empty: "No activity matches your filters" / "Try another search or clear your filters to see more events." Or "No activity recorded yet" / "Events will appear here as people use the app and scheduled tasks run."

**d. Forms.** None.

**e. Actions.** None (read-only). Scroll-to-top on per-page change.

**f. States.** "Updating activity…" (`wire:loading.delay`). Actor filter says "No actors match. Try another name."

**g. Live behaviour.** `wire:model.live` on selects and dates. Debounced search. Alpine comboboxes and details. No `wire:poll`.

**h. Files.** None.

**i. Logic in the page class.** `filterOptions` (12-item cap), visible actor top 8 plus selected, hidden actor count, selected labels. Presentation only.

**j. Dead items.** None.

**k. React status: exists, different design.**
- `GET /api/admin/system-activity` (B/routes/api.php:242). Controller B/app/Http/Controllers/Api/Admin/AdminSystemActivityController.php. Client `B/resources/js/spa/lib/api/admin/system.ts`. Page `B/resources/js/spa/pages/admin/SystemActivity.tsx`.
- Branch service `B/app/Core/Audit/Services/SystemActivityAdminService.php` uses a cursor and `actor_type` (:181-189). Branch adds `patient` as an actor value. Main has no equivalent (M service applyFilters, :212-216).
- Cursor response includes `fell_back`, `has_more`, `prev_cursor`, `next_cursor`, `options`, `timezone`.

**l. Parity gaps.**
1. Pagination: prev/next cursor, no total, no page numbers (`SystemActivity.tsx:278-291`). Main has numbered pages and a total. This is the play design, not main.
2. Panel filter is a select (`FilterSelect`); main uses pills.
3. Branch adds a "Patient" actor and `actor_type` scoping. Divergence from main (may be the intended newer behaviour; confirm).
4. Hard-coded English placeholders in comboboxes: "Find an action type…", "Find an entity…", "Search all actors…" (`SystemActivity.tsx:224-225`, `:405`). Main uses "..." and different copy.
5. No visible total count.

**m. Readability.** `SystemActivity.tsx` is about 480 lines. Icon and category classification is in local regex helpers (`iconFor`, `categoryFor`). Main's equivalent lives in the blade components (not read). Consider moving to a shared map.

---

## 5. System Errors (System group)

**Files:** M/app/Filament/Admin/Pages/SystemErrors.php; M/resources/views/filament/admin/pages/system-errors.blade.php; M/resources/views/filament/admin/pages/partials/view-system-error-modal.blade.php; M/app/Core/Audit/Repositories/SystemErrorRepository.php; M/app/Core/Audit/Actions/ClearSystemErrorsAction.php; M/public/css/filament/Admin/Pages/system-errors.css

**a. Meta.** Class `SystemErrors` (SystemErrors.php:20). View `filament.admin.pages.system-errors`. CSS `system-errors.css`. Slug not set (default, UNVERIFIED). Group `System` (:29). Nav label "Errors" (:31), page title "System Errors" (:33). Sort 31 (:35). Icon `heroicon-o-exclamation-triangle` (:27). Badge: none.

**b. Data inventory.** `system_errors` table, no cache. 20 per page. Ordered `created_at DESC, id DESC`.

| Label | Source | Format | Empty |
|---|---|---|---|
| When | `created_at` in `app.timezone` | `Y-m-d H:i:s` | "—" |
| URL | `url` | `Str::limit(…, 48)` in the table; full in modal | "—" |
| User | `user` | name, else email, else "System" | "System" |
| Preview | trace | whitespace collapsed, 120 chars | — |

**c. Table.** Columns: When, User, URL, Preview, Actions (View, Delete). No sort, no filters. Search: `message_stack_trace` or `url` (ILIKE, escaped), placeholder "Search message or URL…", debounce 300 ms. "Clear all" button, disabled when total is 0. Pagination: numbered (Laravel links).

Empty: "No matching system errors" / "Try a different search term." Or "No system errors recorded yet" / "Uncaught exceptions and operational failures will appear here."

**d. Forms and modals.**
- "Error details" / "Full exception message and stack trace for this record." Fields: Date / time, URL, User, Message & stack trace. Footer: Close, Delete.
- "Delete this error?" / "Remove this system error record? This cannot be undone." Buttons "Delete" / "Deleting…".
- "Clear all errors?" / "Delete every system error record? Scheduled prune also removes rows older than the retention window." Buttons "Clear all" / "Clearing…".

**e. Actions.**
- `deleteError`: authorise `delete`, `DeleteSystemErrorAction`, toast "Error deleted.". Audit: UNVERIFIED (action not read).
- `clearAllErrors`: authorise `deleteAny`, `ClearSystemErrorsAction::execute()` (deleteAll), toast "No errors to clear." or "Cleared N error(s)."

**f. States.** Toasts as above.

**g. Live behaviour.** Debounced search. `wire:loading.class` on the table. No `wire:poll`.

**h. Files.** None.

**i. Logic in the page class.** `present()` builds the user label and preview (SystemErrors.php:113-151). Presentation in the page. Move to a presenter.

**j. Dead items.** None.

**k. React status: exists.**
- `GET /api/admin/system-errors`, `POST /api/admin/system-errors/clear`, `DELETE /api/admin/system-errors/{error}` (B/routes/api.php:243-245). Controller B/app/Http/Controllers/Api/Admin/AdminSystemErrorController.php uses the same `DeleteSystemErrorAction`, `ClearSystemErrorsAction` and `SystemErrorRepository`.
- Page `B/resources/js/spa/pages/admin/SystemErrors.tsx`. Client `B/resources/js/spa/lib/api/admin/system.ts`.

**l. Parity gaps.**
1. Clear-all toast: branch "System errors cleared." (`B/lang/en/admin.php:1404`). Main reports the count or "No errors to clear.".
2. Pagination: prev/next cursor-style (`SystemErrors.tsx:103`), not numbered.
3. Branch adds `url_preview` (B's row resource; length UNVERIFIED). Main truncates the URL at 48 characters.
4. Clear-all body text key and wording UNVERIFIED against main's sentence.

**m. Readability.** Clean. Mirrors main's structure.

---

## 6. System Settings

**Files:** M/app/Filament/Admin/Pages/SystemSettings.php; M/resources/views/filament/admin/pages/settings.blade.php; M/app/Core/Backup/Actions/GenerateManualDatabaseBackupAction.php; M/app/Domains/Settings/Services/AdminSettingService.php (not read); M/public/css/filament/Admin/Pages/settings.css

**a. Meta.** Class `SystemSettings` (SystemSettings.php:34, not final). View `filament.admin.pages.settings`. CSS `settings.css` (page uses shared `tm-*` classes). Slug `settings` (:36). Group `System` (:40). Label "Settings" (:44). Sort 35 (:48). Icon `heroicon-o-cog-6-tooth` (:38). Badge: none.

**b. Data inventory.** One `admin_settings` row (`getOrCreate`), no cache. Profile email and phone from the signed-in user. No formatted displays beyond "On" / "Off".

**c. Layout.** One page with cards: General Settings, Profile (with Password inside), Data export, Notifications, Activation limits. No Appearance section.

**d. Forms.**

*General Settings.* Save opens a confirm (`x-settings-save-confirm-modal`, hint "These values will be persisted to the admin settings record. You can change them again at any time."). Toggles:
- Maintenance mode (On/Off)
- Plans purchasing
- Show waiting list on homepage
- WhatsApp Reminders & Activation Messages

Validation: booleans only. Maintenance-mode change triggers `redirect(navigate: true)` so the banner updates (:187-189).

*Profile.* Email * (email, max 255, unique via `UserCredentialGuard::uniqueEmailRule`). Phone Number * (string, max 20, unique via `uniquePhoneRule`). Save confirm.

*Password* (inside Profile). New password * (`Password::default()`, live validation via `updated()`), Confirm password * (same as). Confirm modal before save.

*Data export.* "Download database backup" opens a confirm: "Download database backup?" / "Generate an encrypted database backup and download it to your computer?" / "The file is not stored on the server or uploaded to R2. You will need the backup encryption passphrase to open it." Buttons "Download backup" / "Preparing…".

*Notifications.* Payment reminders (disabled, "Coming soon"). Expiry reminders (disabled, "Coming soon"). Verification updates (disabled, "Coming soon"). Save button disabled. The `saveNotifications` method exists but is unreachable from the UI.

*Activation limits.* Per therapist per hour * (int ≥ 1). Per patient per 15 minutes * (int ≥ 1). Save confirm.

Validation messages: notification "Please fix the invalid fields" with up to 4 messages in the body.

**e. Actions and toasts.**

| Action | Writes | Audit | Toast |
|---|---|---|---|
| saveGeneral | AdminSettingService::updateGeneral | none | "General Settings saved successfully"; failure "Save failed" + "Something went wrong while saving. Please try again." |
| saveProfile | UpdateAdminProfileAction | none | "Profile saved successfully" |
| saveNotifications (unreachable) | updateNotifications | none | "Notifications saved successfully" |
| saveActivationLimits | updateActivationLimits | none | "Activation limits saved successfully" |
| savePassword | UserService::updatePassword | none | "Password changed successfully" + body "Use your new password the next time you sign in."; rate limit "Too many password change attempts" |
| downloadDatabaseBackup | GenerateManualDatabaseBackupAction (streams gz+gpg dump; not stored) | `system.backup_manual_downloaded` (filename, size_bytes, type manual; entity `database_backup`), logged after stream | failure "Database backup failed" with "Could not generate the encrypted backup. Check server logs and try again." or "Something went wrong while generating the backup. Please try again." |

Download filename: `theralink-backup-manual-YYYY-MM-DD_HHMMSS.sql.gz.gpg`.

**f. States.** On / Off labels. "Coming soon" on disabled toggles.

**g. Live behaviour.** `wire:model.live` on toggles. `wire:model.blur` on fields. Password `updated()` validates live. Alpine show/hide password. Confirm modals. Body scroll lock.

**h. Files.** Backup is a `streamDownload`, deleted from disk after streaming. Not stored, not sent to R2.

**i. Logic in the page class.** Substantial: validation rule sets, attribute labels, notification copy, password flow orchestration, maintenance redirect, error logging (SystemSettings.php:92-462). Branch has moved validation to Requests (see k).

**j. Dead items.** `payment_reminder` (dead, see §0). `brand_logo_url` (absent). LogBull (absent). `saveNotifications` unreachable.

**k. React status: exists.**
- Routes: `GET /admin/settings`, `PUT /admin/settings/general`, `PUT …/notifications`, `PUT …/profile`, `PUT …/activation-limits`, `PUT …/theme` (branch only), `PUT …/password`, `POST …/database-backup` (B/routes/api.php:246-253).
- Controller B/app/Http/Controllers/Api/Admin/AdminSystemSettingsController.php uses the same `AdminSettingService`, `UpdateAdminProfileAction`, `UserService`, `PasswordChangeGuard` and `GenerateManualDatabaseBackupAction`. Validation moved to `B/app/Domains/Settings/Requests/`. Backup failures return HTTP 500 with JSON.
- Branch's `updatePassword` aborts 429 on rate limit (:114-118).
- Page `B/resources/js/spa/pages/admin/SystemSettings.tsx`. Client `B/resources/js/spa/lib/api/admin/systemSettings.ts`.

**l. Parity gaps.**
1. **Expiry toggle is enabled on branch** (`SystemSettings.tsx:190-191`). Main disables it. Real behavioural divergence, because this setting drives `SubscriptionExpiryService`.
2. Branch adds an Appearance section (theme) that main does not have.
3. Layout: branch uses a sectioned nav (`?section=`) with 7 entries. Main is one scroll page of cards. Password is its own section on branch, inside Profile on main.
4. Notifications save toast: branch "Notification settings saved successfully" (`B/lang/en/admin.php:1479`). Main "Notifications saved successfully" (unreachable).
5. Password success body "Use your new password the next time you sign in." missing on branch.
6. Maintenance-mode redirect (so the banner refreshes) not replicated on branch (UNVERIFIED whether the shell reads it live).
7. Section labels hard-coded in English (`SECTION_LABEL`, `SystemSettings.tsx:52-57`), so they are not translated.
8. Password min length: client `minLength={8}` (:239); server rule `AdminAccountRules::password()` UNVERIFIED.

**m. Readability.** Good. Hard-coded labels noted above.

---

## 7. Blog posts and categories (Content group)

**Files:** M/app/Filament/Admin/Resources/BlogPostResource.php; M/app/Filament/Admin/Resources/BlogPostResource/Schemas/BlogPostForm.php; M/app/Filament/Admin/Resources/BlogPostResource/Concerns/HandlesBlogPostForm.php; M/app/Filament/Admin/Resources/BlogPostResource/Pages/CreateBlogPost.php; M/app/Filament/Admin/Resources/BlogPostResource/Pages/EditBlogPost.php; M/app/Filament/Admin/Resources/BlogPostResource/Pages/ListBlogPosts.php; M/app/Filament/Admin/Resources/BlogCategoryResource.php; M/resources/views/filament/admin/blog/publish-card.blade.php (and counter, copy-markdown, seo-preview, inline-thumb, featured-existing); M/app/Domains/Blog/Services/BlogImageService.php; M/app/Domains/Blog/Services/BlogPostService.php; M/app/Domains/Blog/Support/BlogPublishChecklist.php; M/app/Domains/Blog/Jobs/DeleteBlogImageObjectsJob.php; M/public/css/filament/Admin/Pages/blog.css

**a. Meta.** Posts: `BlogPostResource` (BlogPostResource.php:26), nav "Blog Posts" (:34), group `Content` (:32), sort 10 (:36), icon `heroicon-o-newspaper` (:30). Categories: `BlogCategoryResource` (:31), nav "Blog Categories" (:39), sort 11 (:41), icon `heroicon-o-tag` (:35). Pages: index, create, edit (`/`, `/create`, `/{record}/edit`). Badge: none. Blade for the publish card and helpers under `resources/views/filament/admin/blog/`.

**b. Data inventory.**
- Posts: no cache. Thumbnail via `BlogContentRenderer::imageUrl(…, 'card')`.
- Dates in `Asia/Beirut` (list and publish card): `M j, Y`; tooltip `M j, Y H:i`.
- Categories options: active plus current, ordered `sort_order`, `name_en`.
- Publish card: badge "Published" / "Draft"; "N min read" (`ceil(words/200)`, min 1); "First published" ("Not published yet"); "Content updated" ("Not changed since publishing" or "—").
- Checklist labels: Title, Body, Category, "Cover image with alt text".
- Locale badge (uppercase).
- Empty placeholders: "Uncategorized", "—".

**c. Tables.**
- *Posts.* Columns: Image (85×48), Title (wrap, locale badge, searchable, sortable), Category (md+, placeholder "Uncategorized"), Status (badge "Published" / "Draft"), Published (lg+, sortable, `M j, Y`, placeholder "—"), Updated (md+, sortable, "since", tooltip). Default sort `updated_at desc`. Search placeholder "Search by title". Filters: Status (Draft, Published), Language (English, Arabic; only when `blog.arabic_enabled`), Category. Row actions: Edit, View on site (published only, new tab), Preview (new tab). Header: "View blog" (new tab), "Write a post". Per-page: Filament default (UNVERIFIED).
- Empty: "No blog posts yet" / "Posts appear on the public blog at /en/blog once they are published." with "Write your first post".
- *Categories.* Columns: Name (English) (searchable, sortable), Name (Arabic) (md+, rtl), Slug (lg+), Posts count, Active (inline toggle), Order (lg+). Reorder by drag (`sort_order`). Default sort `sort_order`. Row actions: Edit, Delete (confirm). Empty: "No categories yet" / "Categories group your posts on the blog, so readers can find related articles." with "Create category".

**d. Forms.**

*Write / edit a post.* Layout: publish card in a desktop sidebar; content column.
1. Title *. Max 255. Live on blur: auto-fills slug (only if not manually set and unpublished) and copies to alt text (unless touched).
2. Cover image card:
   - Existing preview with "Replace" and "Remove".
   - FileUpload: image; JPEG, PNG or WebP; max 8 MB; 16:9 panel. Helper "JPEG, PNG or WebP. Up to 8 MB and 6000 pixels on the longest side. Best at 16:9 (for example 1600 × 900)."
   - Alt text: max 125, counter. Helper "Describe the picture for readers who cannot see it. Required to publish."
3. Body: Markdown editor. Toolbar: bold, italic, link | heading | blockquote, code block, bullet list, ordered list | table | undo, redo. Min height 480 px. Attachments disabled. Helper "Markdown only. Raw HTML and unsafe links are removed when the post is shown."
4. Category: ToggleButtons, required, inline. "+ New category" opens a modal (Name (English) *, Name (Arabic) *, submit "Create category", toast "Category created").
5. More options (collapsible; title "More options · N filled"):
   - Slug: alpha-dash, max 200, unique. Read-only after publish (lock icon). Helper shows the URL preview and "Permanent after the post has been published."
   - Language: EN / AR, visible when Arabic is enabled, default `en`.
   - Translation of: searchable select, disabled when a counterpart exists; placeholder "Not a translation".
   - Excerpt: 3 rows; counter 120 warn / 160 max.
   - Quick answer (label): 4 rows; counter 40–60 words, warning only.
   - FAQ (repeater): question * (max 255), answer * ("Add a question").
   - Inline images card (collapsible; collapsed when none): thumbnail, FileUpload (new only), alt * (max 125), copy-markdown, delete with confirm "Delete this image?". Warning if the uuid is still referenced in the body. "Add an inline image".
   - SEO card: Meta title (max 60, counter, placeholder "Uses the post title"); Meta description (max 320, counter warn 155, placeholder "Uses the post excerpt"); search preview; "Hide from search engines" (noindex) toggle.
   - Medical reviewer (max 255), Reviewer credentials (max 255).
6. Danger zone (edit only): "Delete this post" → "Permanently delete post?" / "This deletes the post and every image. It cannot be undone." Toast "Post deleted".

Header actions: "Import article" (modal: description "Paste Markdown with YAML front matter. This fills the form only; review it before saving."; submit "Fill form"; textarea rows 18, required, max 200 KB, helper "Maximum 200 KB. Images are not imported."); "View on site"; "Preview"; "Create Arabic version" / "Create English version" (edit, when Arabic enabled and no counterpart).

Publish card buttons: "Save draft" (create or draft), "Update" (published), "Publish" (confirm "Publish this post now? It becomes visible on the blog.", disabled until checklist complete), "Unpublish" (confirm "Return this post to draft? Its original publication date will be kept.").

Validation messages (`BlogPostService`, `BlogImageService`, `HandlesBlogPostForm`):
- "Add a title before publishing." / "Add the article body before publishing." / "Choose a category before publishing." / "Add a featured image with alt text before publishing."
- "The slug cannot be changed after a post has been published." / "Locale must be English or Arabic." / "Select a supported robots directive."
- "Add alt text for the featured image."
- Upload: "The image must not exceed 8 MB." / "Only real JPEG, PNG, or WebP images are allowed." / "The uploaded file is not a valid image." / "Image dimensions must not exceed 6000 pixels." / "Alt text is required." / "Alt text must be 125 characters or fewer."

Toasts: "Draft saved", "Post published", "Post updated", "Post returned to draft", "Post deleted", "Category created", "Article added to the form" (body "Filled: …. Nothing has been saved yet.").

*Category form.* Name (English) *, Name (Arabic) (required when Arabic enabled; defaults to English), Active toggle, Order (numeric, min 0, default 0; helper "Lower numbers come first. You can also drag rows in the list.") and an expandable "More options" with descriptions. Slug auto-generated on create only.

Category delete blocked when posts exist: modal "This category is used by N post(s), so it cannot be deleted." Action message "This category is used by %d %s and cannot be deleted. Move or delete those posts first." Toasts "Category deleted" / "Category not deleted" (+ message).

**e. Actions.** Writes through `CreateBlogPostAction`, `UpdateBlogPostAction`, `PublishBlogPostAction`, `UnpublishBlogPostAction`, `DeleteBlogPostAction`, `BlogPostImageSyncService`, `CreateBlogCategoryAction`, `UpdateBlogCategoryAction`, `DeleteBlogCategoryAction`, `BlogArticleImporter`. Transactions wrap create and update. **No audit log on any blog action** (grep of `app/Domains/Blog`, no `AuditLogService`).

**f. States.** Checklist ✓ / ○ with sr-only "done" / "still needed". Hint "Still needed: …." / "Everything is ready to publish.". "Save the draft once to unlock Preview.".

**g. Live behaviour.** Title and slug `live(onBlur)`. Checklist and reading time are Alpine computed from `$wire.data` (no server round trip). Markdown `x-bind:dir` for RTL. `wire:confirm` on publish and unpublish. No `wire:poll` in the views read.

**h. Files.**
- Upload path: `BlogImageService::upload` (BlogImageService.php:28-87). Validates size (8 MB), real MIME via finfo (JPEG, PNG, WebP), decodes and orients, dimension ≤ 6000. Writes two WebP variants, `hero` (1600 px) and `card` (800 px), quality 82, to `config('filesystems.blog_disk', 'r2')` under `blog/{post uuid}/{image uuid}/`. Writes are rolled back on failure. Replacing the featured image deletes the old prefix after commit.
- Delete image: `DeleteBlogImageObjectsJob` (queued, 5 tries) after commit.
- Delete post: `DeleteBlogImageObjectsJob` on `blog/{post uuid}` after commit (BlogPostService.php:73-80).
- Import: Markdown only, 200 KB max, no images imported.
- See the dev R2 caution in §0.

**i. Logic in the page class.** Substantial: `prepareBlogData` (robots mapping, featured alt check, author, defaults; HandlesBlogPostForm.php:49-66), publish and save orchestration with transactions, inline category creation, translation grouping inside form closures (BlogPostForm.php:198-222), and the Markdown importer wiring. The publish checklist is duplicated client-side as a mirror (`BlogPublishChecklist` comment).

**j. Dead items.** None found.

**k. React status: exists, mostly.**
- Categories: `GET /admin/blog-categories`, `POST …/reorder`, `POST …`, `GET …/{category}`, `PUT …/{category}`, `PATCH …/{category}/active`, `DELETE …/{category}` (B/routes/api.php:256-262). Controller `B/app/Http/Controllers/Api/Admin/AdminBlogCategoryController.php`.
- Posts: `GET /admin/blog-posts`, `POST …/import`, `POST …`, `GET …/{post}`, `PUT|POST …/{post}`, `POST …/{post}/unpublish`, `DELETE …/{post}` (B/routes/api.php:263-269). Controller `B/app/Http/Controllers/Api/Admin/AdminBlogPostController.php`. Same Actions and services as main.
- Client `B/resources/js/spa/lib/api/admin/blog.ts`. Pages `B/resources/js/spa/pages/admin/BlogPosts.tsx`, `B/resources/js/spa/pages/admin/BlogPostForm.tsx`, `B/resources/js/spa/pages/admin/BlogCategories.tsx` (list and form both in this file; `BlogCategoryForm.test.tsx` imports from it).
- Branch `BlogPostService.php` messages match main (B/app/Domains/Blog/Services/BlogPostService.php:48-58). Blog domain has no audit calls on either tree.

**l. Parity gaps.**
1. **Body editor.** Plain textarea (`BlogPostForm.tsx:202`). Main has a Markdown toolbar editor with min height 480 px. The page says "no rich-text editor yet".
2. **Slug auto-generation** from title is missing on branch (main :93-100 via `BlogSlug::unique`). Branch slug is a plain input.
3. **Translation UI missing.** No "Translation of" select, no "Create Arabic/English version" action, and `translation_of` is not sent (`blog.ts:275-290`). Branch sends `translation_group_id` only.
4. **Inline category creation missing.** Branch links to the category create page (`BlogPostForm.tsx:342`). Main has a modal.
5. **Inline image delete** has no confirm and no referenced-in-body warning (`BlogPostForm.tsx:278`).
6. **Counters** missing everywhere (excerpt, quick answer, alt, meta title, meta description).
7. **FAQ** rows are not required in the UI; server rules require question and answer (`AdminBlogPostRules.php:40-41`). Empty FAQ rows will 422 and the errors are not shown (`data.faqs` not in the error map; UNVERIFIED).
8. **Medical reviewer and credentials** sit in SEO on branch; main has them under More options.
9. **Blog list** has no sorting; status label is raw lowercase ("published"/"draft") vs main "Published"/"Draft" (`BlogPosts.tsx:68`). Published-date column not hidden on small screens; default sort UNVERIFIED.
10. **Category list:** no sortable headers; reorder uses Up/Down buttons, not drag (`BlogCategories.tsx:86-91`). Name (Arabic) column hidden when Arabic is off (main always shows it).
11. **Category delete:** branch shows the blocked-post count in the modal but leaves Delete enabled; the server message then surfaces as a toast. Main shows the same message in the modal and as a notification.
12. **Upload limits:** size and type enforced server-side only (UNVERIFIED for client `FileField`).
13. **Hint copy:** branch uses translation keys (text UNVERIFIED against main's strings).

**m. Readability.** `BlogPostForm.tsx` (about 400 lines) mixes form, checklist and copy-markdown in one component. The checklist hint is hard-coded English (`BlogPostForm.tsx:117`: "Still needed: …", "Everything is ready to publish."). `BlogCategories.tsx` holds two pages in one file, which conflicts with the test file name.

---

## 8. UNVERIFIED list

- Main migration history (outbound_messages, therapist_leads, admin_settings, system_errors, blog tables).
- `config/whatsapp_reminder_log.php` values (code fallbacks used: 50, [50, 100, 200]).
- Main default Filament slugs for ContactSubmissions, SystemActivity, SystemErrors; default per-page for the blog list.
- Main `SystemActivityDetailsPayload`, `system-activity-event` component, `DeleteSystemErrorAction` audit, `AdminExportDownloadController` (signed URL), `AdminSettingService`, `UserCredentialGuard` rule text, `AdminAccountRules::password()` (branch).
- Branch `SystemActivityRowResource`, `SystemErrorRowResource`, `BlogCategoryRepository::search` fields, `BlogPostFormInput` slug derivation, `BlogCategoryResource` slug generation on create.
- Branch lang strings for several placeholders and hints (checked only where cited).
- Blade components `system-activity-event`, `blog/copy-markdown`, `blog/counter`, `blog/seo-preview`, `blog/inline-thumb`, and the list-level blog blades (not read).
- Whether the sidebar badge poll (45 s) is actually wired in the view.
- Whether the branch's maintenance mode banner reads the setting live.
- Overdue inconsistency on Leads (§2 l.13) is from code reading and was not run.
