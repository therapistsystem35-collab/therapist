# Admin · Contact submissions

| | |
|---|---|
| Tracker id | A21 |
| URL | `/admin-dashboard/contact-submissions` |
| Page class | `app/Filament/Admin/Pages/ContactSubmissions.php` |
| Main view | `resources/views/filament/admin/pages/contact-submissions.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

While `REACT_PREVIEW` is on and the request is the Filament admin URL, `mount()` redirects to `/next/admin-dashboard/contact-submissions`. The Filament page stays when the preview is off.

## 1. Route and access

- **URL:** `/admin-dashboard/contact-submissions`. Livewire page name is `contactSubmissionsPage` (10 per page). The API uses `page`.
- **Guards:** admin panel middleware. Show authorizes `view` on the submission. Delete authorizes `delete`. Both are admin-only (`ContactSubmissionPolicy`). A therapist receives 403 from `EnsureUserIsAdmin` before the policy.
- **Tenant scoping:** none. Submissions are platform-wide.
- **Title:** "Contact Submissions". Filament heading and subheading are null. The in-page header is the admin page header.
- **API:**
  - `GET /api/admin/contact-submissions`
  - `GET /api/admin/contact-submissions/{submission}` marks the row viewed and returns the detail
  - `DELETE /api/admin/contact-submissions/{submission}`
  - `{submission}` is an EncryptedId. The list never returns the numeric id, email, phone, message, IP, or user agent.
- **Export:** stays the existing web route `POST /admin-dashboard/exports/contact-submissions` (`AdminExportController::contactSubmissions` → `RequestAdminExportAction`). The SPA sends `Accept: application/json` and the CSRF meta token.

## 2. Source files

| Kind | File |
|---|---|
| Page | `ContactSubmissions.php`, `contact-submissions.blade.php`, `partials/view-contact-submission-modal.blade.php` |
| Domain | `ContactSubmissionAdminService`, `ContactSubmissionFilterData`, `ContactSubmissionRowPresenter`, `ContactEnquiryType` |
| Export | `resources/views/components/physio/export-form.blade.php` → existing export route |
| React | `resources/js/spa/pages/admin/ContactSubmissions.tsx` |
| API | `AdminContactSubmissionController` |
| CSS | page `contact-submissions.css`; bundles PCD + form modal (`ContactSubmissions`) |

## 3. Layout

`PageFrame` → `.contact-submissions-page` → admin page header (title, subtitle, Export CSV) → `.contact-submissions-page__panel` (search, enquiry type, submitted preset, custom range when preset is custom, Clear filters when any filter is active, summary line, table or empty state, Livewire Tailwind pagination when there is more than one page) → details `FormModal` (always mounted).

The table columns are Contact, Enquiry, Subject, and a visually hidden Actions header. Email and the message stay off the table.

## 4. Interactive elements

| # | Trigger | Type | Effect | Where it lived |
|---|---|---|---|---|
| I1 | Search | filter | Debounce 300ms, trim, reset to page 1 | `wire:model.live.debounce.300ms="search"` |
| I2 | Enquiry type | filter | Immediate, unknown values become `all`, reset page | `wire:model.live="enquiryType"` |
| I3 | Submitted preset | filter | `all` / `last_7` / `last_30` / `last_90` apply immediately and clear custom dates. Choosing `custom` only reveals the range | `updatedDatePreset` / `setDatePreset` |
| I4 | Apply | filter | Requires both dates. Incomplete range toasts "Incomplete date range" and clears the inputs. From after To toasts "Invalid date range" and clears the inputs. A valid range sets the preset to custom and resets the page | `applyFilters` + `ValidatesCustomDateRangeApply` |
| I5 | Clear dates | filter | Back to All time | `clearDateRange` |
| I6 | Clear filters | filter | Clears search, enquiry type, and dates | `clearFilters`, only when a filter is active |
| I7 | Export CSV | export | Posts the active filters. Pending client toast "Export CSV queued". Already-in-progress uses the JSON title and body | export form |
| I8 | View Details | form modal | Loads the detail, marks it viewed, refreshes the sidebar badge | `viewDetails` |
| I9 | Delete submission | confirm | `confirm('Delete this contact submission permanently?')`, then delete. Busy label "Deleting…". Success toast "Contact submission deleted", modal closes, list and badge refresh. The modal stays open while the request runs | `deleteSubmission` |
| I10 | Close / Esc / overlay | form modal | Blocked while delete is in flight | `closeDetails` |
| I11 | Pagination | pagination | Livewire Tailwind previous / next / page buttons | `$submissions->links()` |

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| Table rows | `ContactSubmissionAdminService::paginate` (10) | Each filter or page change |
| Enquiry options | `ContactEnquiryType::options()` | With the list |
| Detail | `find` + `markAsViewed` + `findPresented` | View Details |
| Unviewed badge | existing `GET /api/admin/contact-submissions/unviewed-count` | After view and delete |

Date presets use the same windows as the service: last 7, 30, and 90 days through today. Custom uses the applied from/to only. A page past the end with rows still present resets to page 1.

## 6. Actions and backend functions

| UI action | Validation | Call | Result |
|---|---|---|---|
| List | `page`, `search` max 254, `date_preset`, `date_from`, `date_to`, `enquiry_type` | `buildFilter` + `paginate` | Rows + meta + enquiry types |
| View | EncryptedId | `authorize('view')`, `markAsViewed`, `findPresented` | Detail JSON. 404 when missing |
| Delete | EncryptedId | `authorize('delete')`, `delete` | `{ data: { deleted: true } }`. Toast on the client |
| Export | Existing export rules | `RequestAdminExportAction` | JSON `queued` or `already_in_progress` |

## 7. Logic flows

**View then delete**
1. View Details loads the detail and marks `viewed_at`.
2. The modal shows contact, enquiry, and technical details.
3. Delete asks for confirmation. Cancel does nothing.
4. Confirm locks the modal, deletes, toasts, closes, and refreshes the list and the sidebar badge.

**Custom range**
1. Choosing Custom shows From, To, Apply, and Clear dates. The list does not filter yet.
2. Apply with one date missing clears both inputs and toasts. The list does not change.
3. Apply with a valid range filters and resets to page 1.

## 8. States

| State | What the page shows |
|---|---|
| Loading | Section overlay "Loading submissions…" until styles and the first response are ready. Later fetches use the table overlay |
| True empty | "No contact submissions yet" / "New public contact enquiries will appear here." |
| Filtered empty | "No submissions match your filters" / "Try adjusting your search or filters." No call to action |
| Delete in flight | Danger button "Deleting…", close paths locked |
| Export | Button label "Queuing…" and the pending client toast |
| Missing id | 404 |

## 9. Realtime and polling

Opening a detail or deleting a row invalidates the unviewed-count query the sidebar badge already polls. This page has no Echo channel and no `wire:poll`.

## 10. Rules and edge cases

- List responses omit the private fields the table hides.
- EncryptedId is not authorization. View and delete still authorize the model.
- Export field set matches the Blade form: search, non-all preset, custom dates only when the preset is custom, and a real enquiry type.
- Upload limits do not apply. There is no tenant id on a submission.

## 11. React mapping

- Page: `ContactSubmissionsPage`.
- Shared: `PageFrame`, `AdminPageHeader`, `EmptyState` (`InboxIcon`), `FormModal`, `BusyButton`, `SectionOverlay`, `TableOverlay`, `Icon` is not used; the export icon is `ArrowDownTrayIcon` (`physio.icon` `download` → `heroicon-o-arrow-down-tray`).
- CSS: `usePageStyles({ page: ['css/filament/Admin/Pages/contact-submissions.css'], bundles: adminBundleStyles('ContactSubmissions') })`.

## 12. Open questions

None. The native `confirm()` on delete stays, because that is what the Blade modal does.
