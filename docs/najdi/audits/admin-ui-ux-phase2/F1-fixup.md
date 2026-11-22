# F1 fix-up

## Files changed
- pages/admin/Leads.tsx: total card back; pipeline cards markup; Leads.test.tsx updated.
- pages/admin/ContactSubmissions.tsx: name column `primary`.
- pages/admin/Storage.tsx: name `primary`; phone row status in the `status` slot.
- pages/admin/Billing.tsx: therapist `primary`; phone row status in the `status` slot.
- pages/admin/WhatsAppMessages.tsx: `to` column `primary`; phone row status in the `status` slot.
- pages/admin/SystemActivity.tsx: `who` column `primary`; SystemActivity.test.tsx updated.
- pages/admin/BlogPosts.tsx: title `primary`; phone row status in the `status` slot.
- pages/admin/BlogCategories.tsx: name_en `primary`; phone row status in the `status` slot.
- pages/admin/Dashboard.tsx: drawer table name `primary`.
- pages/admin/therapistDetails/SubscriptionPanel.tsx: history phone row badge moved from `trailing` to `status`.

## Leads
- Total card: `AdminStatCard` "Leads" = `stats.total` (all leads, not the pager count), first in the grid, no aria-pressed. Reuses key admin.leads.leads, so no lang change.
- Pipeline cards: StatCard's `onClick` has no pressed state, so each card is a `div.relative` holding the AdminStatCard plus a sibling `<button type="button" aria-pressed aria-label={label}>` stretched over it (the same pattern as StatCard's own control). No div inside a button. The selected ring sits on the wrapper. The button is not rendered while loading.
- Admins/Therapists/Patients/Leads already had `primary` and `sticky: 'end'`; Leads has no phone list (no `mobile`), so no status slot there.

## Test changes
Leads.test.tsx (6 failing before, now 13/13 with one new test):
- `params` constant: old `{search,status,source,overdue:0,page:1}`; new adds type/region/batch/contact 'all', new_this_week 0, sort undefined, direction 'asc', per_page 25. Intended (filters added by the pipeline commit).
- Search textbox name: old 'Name or phone…'; new 'Name, phone, Instagram, email…' (current placeholder).
- Create payload: old name/phone/status/source/follow_up_date/notes; new also instagram_handle, email, type, city, region, website, followers, found_at (all null). Intended (form fields).
- Edit Notes field: old `byLabel(dialog, 'Notes')`; new `/^Notes/` (label carries the optional marker).
- Fixture `list()` gained `stats`; new test "shows the all-leads total ... stage cards toggle a filter" (total 57 with a filtered pager of 1, no button for the total, aria-pressed toggles, no div inside the button).
No page bug found.

SystemActivity.test.tsx: line 67, single page: old `byRole('button','Next')` is null; new it is present and disabled. Reason: DataTable admin sets `alwaysShow` for pagination with perPageOptions (G0), so the pager stays on one page.

## Sweep notes
- `last_page > 1` gates: none sit on a pagination that passes perPageOptions (SystemActivity and WhatsAppMessages are ungated). The gates left (Therapists, ContactSubmissions, BlogPosts) have no perPage options.
- TherapistDetails, QuotaPanel, SubscriptionPanel, ActivityPanel tables do not use `appearance="admin"`, so `primary` and `sticky` would do nothing there; not added. Quota's `trailing` is the amount, not a status, so unchanged.
- Dashboard drawer table has no actions column.

## Checks
- tsc: only the 4 known errors (physio exercises.ts x2, booking mobile.test.ts, LocationFormModal).
- oxlint: warnings only, all older (role=status, static-components).
- Vitest: Admins, Therapists, Patients, Leads, ContactSubmissions, SystemActivity, Storage, Billing, BlogPosts, BlogCategories, Dashboard pass. WhatsAppMessages has no test file.
- TherapistDetails.test.tsx: 2 failures I did not cause ("suspends the account" expects no switch in the header; "opens on the profile tab" expects 'Profile details'). TherapistDetails.tsx and its tests are unmodified from HEAD, so these come from uncommitted shared-component changes (G0) or a stale expectation. Needs a look from the owner.
