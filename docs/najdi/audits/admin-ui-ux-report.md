# Admin panel UI/UX polish: final report

Nov 22, 2026. Branch `work/from-play`. Nothing is staged or committed. Readers: the repo owner (reviews the diff, commits) and future engineers.

Sources: the brief (`admin-ui-ux-phase2-continue-prompt.md`), the Phase 1 recon, the handoff, and the group reports in `admin-ui-ux-phase2/` (G0 to G6, F1 to F3, V1a, V1b, V2, FX1 to FX4, V3-final). Physio reminders work: `physio-reminders-main-parity.md`.

Contents: 1 Summary, 2 Files changed, 3 Parity tables, 4 Relabels, 5 Removed duplicates and layout merges, 6 Components and status map, 7 Test changes, 8 Check results, 9 Needs backend, 10 Skipped, 11 Left for later, 12 Decisions.

---

## 1. Summary

1. The admin pages plus the sidebar, dialogs and notifications now use the Part B blocks (`PageHeader layout="admin"`, `AdminStatCard`, `StatusBadge`, `DataTable appearance="admin"`, admin `FilterBar`, `Pagination look="admin"`, `RowActions`/`IconButton`); no field, column, stat, filter or action was lost (two exact duplicates and one count card were reviewed, see 5).
2. Destructive and live actions got named confirms (therapist suspend, patient account, Whish live charge, seeds, wipes, clear all, deletes); danger buttons are outline outside confirms.
3. The admin panel is English and LTR only: 0 Arabic text and 0 raw keys on every page, 0 axe violations (wcag2a/2aa, 4 widths), 0 unnamed controls, no page-level horizontal scroll; buttons and fields are 44px below 1024; seven tables switch to a card list below 1280.
4. Physio and Patient render pixel-identical to HEAD (64 screens per run, only 2 to 18 px antialiasing noise, same as HEAD against itself). Every shared-component change is an opt-in prop or an admin-scoped rule in `styles/admin.css`.
5. Checks: tsc 4 errors, oxlint 8 errors and 143 warnings, `test:spa` 10 failed and 2165 passed, Pest 21 failed twice with identical lists; all of those failures are the known ones and none is in admin files. Backend frozen: only `lang/{en,ar}/admin.php` changed (plus the user-requested Physio reminders lang parts). 22 *needs backend* items are in section 9.

---

## 2. Files changed

`git diff --stat`: 113 tracked files changed (3,566 insertions, 1,877 deletions), plus 18 new source files. Nothing outside `resources/js/`, `lang/{en,ar}/admin.php`, `resources/lang-parts/*/physio/reminders.php` (user-requested), and `docs/najdi/`. `lang/*/kit.php` is unchanged. No change in `app/`, `bootstrap/`, `pages/physio/**` (except Reminders), `shells/physio/**`, `lib/dates/format.ts`.

### Shared components (`resources/js/spa/components/common/`)

All changes are opt-in props with today's default, or admin-only branches.

| File | Purpose |
|---|---|
| `Button.tsx` | opt-in `hitArea="sm" or "md"` (44px pseudo-element hit area without page classes) |
| `CollapsibleCard.tsx` | opt-in `titleCase="sentence"` (default `upper`); head min 44px in admin |
| `DataTable.tsx` | admin: `primary` column option, sticky column no-wrap, card list below `lg` by default, `mobileBelow="xl"`, focusable named scroll region only while overflowing (`scrollLabel`), `alwaysShow` pager when rows per page exists |
| `DateRangeFilter.tsx` | opt-in `label` |
| `DescriptionList.tsx` | opt-in `inline`, `columns="fit"`; new `DescriptionGroup` |
| `DropdownMenu.tsx` | opt-in `restoreFocus` (focus returns to the trigger after a dialog opened from the menu closes) |
| `ExerciseCoverPlaceholder.tsx` | new `NoImageTile` (neutral tile, icon, "No image") |
| `FileField.tsx` + `FileField.test.tsx` | opt-in `trigger="control"` and `emptyLabel`: secondary "Choose file" button, file name beside it, native input kept hidden |
| `FileList.tsx` | opt-in per-item `removeLabel` (IconButton remove) |
| `FlagSearchableSelect.tsx`, `SearchableSelect.tsx` | opt-in `label` / `ariaLabel` for the phone dial picker; absent = no attribute, as HEAD |
| `PhoneCountryInput.tsx` | opt-in `countryCodeLabel` (admin passes `admin.ui.country_code`; Physio untouched) |
| `IconButton.tsx` | opt-in `busy`; 44px hit area confirmed (36px glyph, `::after` inset) |
| `List.tsx` + `List.test.tsx` | `ListRow` `status` slot: badge on its own line under the meta |
| `Meter.tsx` | new `MeterValue` |
| `Pagination.tsx` | `look="admin"` options: `alwaysShow`, rows per page, "Showing 1 to 10 of 18" |
| `RowActions.tsx` | admin appearance turns on `restoreFocus` on the menu |
| `SectionNav.tsx` | `data-slot="section-nav-item"` hook only |
| `StatCard.tsx` | `variant="compact"` extras: opt-in `to` / `onClick` / `actionLabel` (one stretched control, no button around text), `pressed` (filter toggle), label `data-slot` for the 2-line clamp |
| `StatusDot.tsx` | new `PulseDot` (Users online connecting state) |
| `Tabs.tsx` | `data-slot="tabs-scroll"`; admin-only edge fade while the strip overflows |
| `Text.tsx` | size `inherit`, `as="code"`, props `tabular`, `block`, `spaced`, `breakAll` (replaces page classNames; guard-driven) |
| `admin/AdminControls.tsx` | `AdminSwitch` opt-in `help` line; checkbox 44px hit area in admin.css |
| `admin/AdminStatCard.tsx` | `to`, `onClick`, `actionLabel`, `pressed` passthrough; `delta` always with `deltaPeriod` |
| `admin/MoreActionsMenu.tsx` | `restoreFocus` on |
| `icons/index.ts` | five icons: `BoldIcon`, `ItalicIcon`, `QuoteIcon`, `CodeIcon`, `ListOrderedIcon` (Markdown toolbar) |
| `layout/DetailHeader.tsx` | `layout="identity"` aligns the avatar to the top of the name row below `lg` |
| `layout/PageHeader.tsx` | admin: stable primary placement (title block `flex-1 basis-64`, actions `shrink-0`), subtitle clamps to 2 lines below 1024 |
| `layout/layout.tsx` | kit blocks: `Grid columns="stepped"` and `gap="3"`, `Cluster wide`/`label`, `Inline`, `Clipped`, `Numeric`, `OrderedSection`, `FilterSlot` (filter width), `PhoneLast` (`max-lg:order-last`) |
| `modal/ConfirmModal.tsx` | `data-slot="modal-footer"`, opt-in `restoreFocus` (default on only when `data-portal="admin"`) |
| `modal/FormModal.tsx` | same two hooks |
| `modal/useRestoreFocus.ts` (new) | restores focus to the opener for state-opened modals |
| `ActivityFeed.tsx` (new) | one line per event: type badge, text, meta, time (Dashboard) |
| `AdminNotificationRow.tsx` (new) | admin notification row, checkbox beside the open button (fixes `nested-interactive`) |
| `CodeBlock.tsx`, `Disclosure.tsx` (new) | labelled code block and a details disclosure (System errors, Seeds, Whish detail) |
| `LinkedCard.tsx` (new) | whole-card link with nothing nested inside; `LinkedCardActionSpace` for the outside action (Templates) |

### Shell (`resources/js/spa/shells/`)

| File | Purpose |
|---|---|
| `AdminShell.tsx` | `SkipLink` as first tab stop (focuses `main`) |
| `shared/SidebarNavGroups.tsx` | admin only: "Developer" block (Whish Pay, Seeds) at the end of the last group; nav relabel by route key |
| `shared/MobileNav.tsx` | admin "More" is a stacked muted ghost item, primary colour only when active |
| `shared/SidebarAccountFooter.tsx` | collapsed rail account link gets `aria-label` = user name |

### Lib (`resources/js/spa/lib/`)

| File | Purpose |
|---|---|
| `admin/nav.ts` (new) | `navRouteKey` (last URL segment), `splitDeveloperItems`, `adminNavLabel` (sentence-case labels, server label as fallback) |
| `admin/nav.test.ts` (new) | route key, regroup by key not label, no-op case |
| `admin/statusTone.ts` | seven statuses added: `current`, `highlighted`, `queued`, `sent`, `delivered`, `read`, `not_sent` |
| `api/admin/subscriptionPlans.ts` | type only: optional `months` on `PreviewPeriod` (payload already sends it) |

### Styles

| File | Purpose |
|---|---|
| `styles/admin.css` | all under `:root[data-portal="admin"]`: placeholder token, helper text, dialog footer on phones, 44px minimum below 1024 for buttons, inputs, search groups, toggle items, radio pills and native selects, 44px hit areas for popover triggers and checkboxes, focus rings for clickable rows and tab panels, stat label clamp, More tab, sidebar toggle 36px, tab/section-nav heights, Analytics tab fade |

### Admin pages (`pages/admin/`)

| File | Purpose |
|---|---|
| `Admins.tsx` | visible "Edit" plus menu, avatar and two-line contact on phones, Created on phones |
| `AiUsage.tsx` | six stat cards in both states, compact empty state, range text, plain copy |
| `Analytics.tsx`, `analyticsFormat.ts` | stat cards, deltas with period, refresh note in an info tip, four tables to `DataTable admin`; `tidyChange` helper |
| `Billing.tsx` | stat cards, `formatMoney`, separate "Edit amount" icon, row actions with 44px hit area |
| `BlogCategories.tsx` | status badge, activate/deactivate in menu, labelled move up/down icons |
| `BlogMarkdownEditor.tsx` | nine icon buttons in the toolbar with the existing `md_*` labels |
| `BlogPostForm.tsx` | SEO counters count inherited text, danger zone card, action-named confirms, file control, Publish card last on phones |
| `BlogPosts.tsx` | language badge first, status pill, updated via `formatDate`, phone rows with thumbnail and dates |
| `BroadcastModal.tsx` | confirm names the recipient impact |
| `CaseBriefLimits.tsx`, `CompanyExpenses.tsx` | one count line, compact empty state, date range label |
| `ContactSubmissions.tsx` | stat card, row click opens detail, `Ltr` contact, `primary` name column |
| `Dashboard.tsx` | stat grid, Users online card link, Needs attention muted at 0, activity feed, quick actions row, phone order |
| `ExerciseLibraryImport.tsx` | Import card, Danger zone card, typed confirms, 768 grid fix |
| `LeadDrawer.tsx`, `LeadForm.tsx` | stage badge, Delete `danger-outline`; country-code label |
| `Leads.tsx` | total and pipeline stat cards, stage badges, overdue chip, phone card list |
| `PatientDetail.tsx` | breadcrumb only, `layout="identity"`, labelled account switch with confirm, "View therapist" button |
| `Patients.tsx` | Case and Account columns, stat cards, admin filter bar |
| `PlanDetails.tsx` | Delete `danger-outline`, labelled "View", header stacked on phones |
| `Seeds.tsx` | secondary buttons, description in the confirm only |
| `Storage.tsx` | stat cards, two-letter avatars, "X of Y" usage, status badge in the Usage cell only when not normal |
| `SubscriptionPlans.tsx`, `SubscriptionPlansViewMode.tsx` | neutral cards, "Plan preview", comparison as `DataTable`, card columns by count |
| `SystemActivity.tsx` | six filters, `FilterSlot`, cursor pager with rows per page, "—" for empty About |
| `SystemErrors.tsx` | type badge, message-only list, More actions menu, typed clear all |
| `SystemSettings.tsx` | page title, one card and one Save per section, labelled toggles with consequence, Maintenance card |
| `TherapistAccountFields.tsx` | placeholder and country-code label only |
| `Therapists.tsx` | stat cards, account badge, row-menu Activate/Suspend with confirm, Add therapist in header |
| `WhishPay.tsx` | two-column config list with copy buttons, secondary "Pay $1" with live-charge confirm |
| `WhatsAppMessages.tsx` | admin building blocks only (see decisions, 12) |
| `therapistDetails/ProfilePanel.tsx` | Profile tab rebuilt to the Therapist Details spec (Contact, Account, Professional) |
| `therapistDetails/SubscriptionPanel.tsx` | history phone row badge to the `status` slot |

### Shared pages (`pages/shared/`)

| File | Purpose |
|---|---|
| `NotificationsPage.tsx` | admin-only variant (`panel === 'admin'`), strings via `admin.notifications_page.*`; Physio and Patient paths unchanged |
| `exercises/ExercisesPage.tsx` | admin-only page: stat cards, labelled card actions, two clamped lines, no-image tile, two chip styles |
| `exercises/ExerciseDetailsPage.tsx` | admin only: `danger-outline` Delete with named confirm, usage sentence, `layout="identity"` |
| `exercises/ExerciseAttachments.tsx` | admin only: "Remove attachment <name>" icon button |
| `templates/TemplatesPage.tsx` | admin library only: card is one link to `?template=<id>`, "Edit <name>" icon button, card columns by count |

### Tests

32 files, listed with their assertions in section 7: `FileField.test.tsx`, `List.test.tsx`, `lib/admin/statusTone.test.ts`, `lib/admin/nav.test.ts` (new), 23 files under `pages/admin/` (AiUsage, Analytics, BlogCategories, BlogPostForm, BlogPosts, BroadcastModal, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Dashboard, ExerciseLibraryImport, Leads, PatientDetail, PlanDetails, Seeds, SubscriptionPlans, SubscriptionPlansViewMode, SystemActivity, SystemErrors, SystemSettings, TherapistCreateModal, TherapistDetails, Therapists, WhishPay), `pages/shared/NotificationsPage.test.tsx`, `exercises/ExerciseDetailsPage.test.tsx`, `exercises/ExercisesPage.test.tsx`, `templates/TemplatesPage.test.tsx`.

### Lang

| File | Purpose |
|---|---|
| `lang/en/admin.php` | new and relabelled keys in each page group, `admin.shell.*`, `admin.ui.*` (statuses, `scrollable_table`, `country_code`), new `notifications_page` group; unused keys removed |
| `lang/ar/admin.php` | same keys with the same English values (the admin panel is English only); `php -l` clean |

### Docs

| File | Purpose |
|---|---|
| `docs/najdi/audits/admin-ui-ux-report.md` | this report |
| `docs/najdi/audits/admin-ui-ux-phase2-handoff.md` | status table updated |
| `docs/najdi/audits/admin-ui-ux-phase2/*.md` (new) | 17 group, fix-up and verification reports |
| `docs/najdi/audits/admin-ui-ux-phase2-continue-prompt.md` (new) | the Nov 21 brief |
| `docs/najdi/audits/admin-ui-ux-screens/{before,after,parity}/` | emptied; `.gitignore` kept in each (images are temporary). The parity scripts `shots.mjs` and `cmp.py` were copied to `/home/user/playwright-verify/parity-tools/` first |

### User-requested Physio WhatsApp reminders parity (separate work)

Route `/physio-dashboard/reminders`, matched to main's Filament page. Not part of the admin polish.

| File | Purpose |
|---|---|
| `components/physio/reminders/RemindersView.tsx` (new) | the ported markup and data wiring, kept out of `pages/` so the design-system guards are untouched |
| `components/physio/reminders/remindersFormat.ts` (new) | chip tones, progress segments, step labels, Arabic reprint of server times, page window |
| `pages/physio/RemindersPage.tsx` | now only mounts `RemindersView` (removes the old classless div) |
| `pages/physio/RemindersPage.test.tsx` (new) | 9 tests, all pass |
| `styles/reminders-skin.css` (new), `styles/physio.css` | main's reminders and lock-screen CSS ported; one `@import` line |
| `resources/lang-parts/{en,ar}/physio/reminders.php` | full key set rewritten, real Arabic; `upgrade` key kept for PlanLockDialog |
| `docs/najdi/audits/physio-reminders-main-parity.md`, `physio-reminders-screens/` | parity doc; screenshots kept for the user to look at (gitignored) |

---

## 3. Parity tables

"Same" means the same value and behaviour. Nothing was lost on any page.

### Shell: sidebar and dialogs
| Item | Before | After |
|---|---|---|
| Sidebar items, order, badges, active state, icon rail 768 to 1023, footer title | all | same; Whish Pay and Seeds move to the end of System under a small "Developer" label (regrouped by route key = URL tail, never by label) |
| Nav labels | server Title Case | sentence case through `adminNavLabel`; server label is the fallback |
| Dialog footer | Cancel, primary | same order, `data-slot="modal-footer"`; below 640px the buttons share a row at 44px |
| Placeholders, helper text | default grey, long hints | lighter token, 12px muted one-line helper |
| Focus after a dialog closes | lost to body | returns to the opener |

### Admins
| Item | Before | After |
|---|---|---|
| Columns name, email, phone, created | all | same, `DataTable admin` |
| Edit | icon button | visible secondary "Edit" (aria-label "Edit: name" kept) |
| Delete | disabled in menu, reason as title | same |
| Phone row | "email · phone" with a stray dot | avatar, email line, phone line (both `Ltr`), Created |
| Actions column | scrolled away at 768 | `sticky: 'end'` |

### Therapists
| Item | Before | After |
|---|---|---|
| Stats and captions | `StatCard accent` | `AdminStatCard` in `StatGrid columns="auto"` |
| Active column | switch On/Off | `StatusBadge` Active/Suspended, header "Account" |
| Activate and Suspend | the switch, no confirm | row menu item, `ConfirmModal` with `impact` |
| Subscription | server-tone badge | "None" is `NoneText`; Free trial, Expired, Active use the map |
| Copy email | tooltip via title | "Copy email" / "Copied" for 2 s |
| Pager | numbered | admin pager "Showing 1 to 20 of N" |
| Add therapist | in the filter row | `PageHeader` primary |
| Filters, sort, search, delete, row click | all | same, `activeCount` set |

### Patients
| Item | Before | After |
|---|---|---|
| Status | one column, two pills | Case and Account columns, each a `StatusBadge` |
| Contact | email and phone lines | same, both `Ltr` |
| Phone row | contact only | plus both badges |
| Stats, filters, export, typed confirms, add dialog | all | same |

### Leads
| Item | Before | After |
|---|---|---|
| Pipeline | `SummaryStrip` of 6 counts | total card plus 5 clickable stat cards (`pressed`) |
| Stage | select plus badge | select plus `StatusBadge` |
| Empty Follow-up, Notes, Followers | blank or placeholder | muted "—" |
| Overdue only | checkbox | `FilterPill` in `FilterBar`, counted in `activeCount` |
| Bulk and drawer Delete | solid danger | `danger-outline` (confirm stays solid) |
| Phone | desktop table | card list: name, source, `Ltr` contact, stage and overdue badges, bulk checkbox |

### Contact submissions
| Item | Before | After |
|---|---|---|
| Count | `SummaryStrip` | `AdminStatCard` "Submissions" |
| Columns, filters | same | same, `activeCount`, name `primary`, actions sticky |
| Row | View only | row click opens detail; View kept |
| Detail | solid Delete | `danger-outline`; email and phone `Ltr` |
| Received date and sort | not in the list payload | not added (needs backend) |

### System activity
| Item | Before | After |
|---|---|---|
| Filters | 7 controls | 6 controls in `FilterSlot`; Per page moved into the pager (100/200/500) |
| Pager | hand-built "Showing 1 to 2 events" | cursor pager, "Page N", total on the last page |
| About empty, No column | blank, kept | "—", kept |

### Storage
| Item | Before | After |
|---|---|---|
| Summary | `SummaryStrip` | 3 `AdminStatCard`, same two texts as label plus helper |
| Avatar | one letter | two-letter initials |
| Usage | percent plus bar plus Used and Quota columns | "220.2 KB of 5 GB", "N% utilized", bar coloured by status; "<0.1%" when rounded to 0 |
| Status | badge on every row | badge only when near or at limit (in the Usage cell), else bar colour |

### Billing
| Item | Before | After |
|---|---|---|
| Summary | `SummaryStrip` 4 | 4 `AdminStatCard` (failed danger, outstanding warning above 0) |
| Amount | ghost button with server label | `formatMoney`, numeric, end-aligned, separate IconButton "Edit amount for <name>" |
| Date, email, status | server strings | `formatDate`, `Ltr` truncated with title, `StatusBadge` |
| "N payments" | shown | kept (decision: it counts filtered rows including refunded; the cards are global and exclude refunded) |

### WhatsApp messages
Admin building blocks only; the user decided it stays as in main (see 12). Same five stats as `AdminStatCard`, `StatusBadge` with the new delivery statuses, `formatDateTime(sent_iso, last_update_iso)`, rows per page in the pager, phone status as badge instead of meta text.

### Therapist details (Profile tab, F2)
One card "Profile details": Contact (email, phone, clinic address), Account (member since via `formatDate`, last login, password), Professional (specialty, license). Empty and N/A show "—". Patient identity switch is an `AdminSwitch` with label and help line.

### Patient detail
| Item | Before | After |
|---|---|---|
| Back path | header link plus breadcrumb | breadcrumb only |
| Header | default, badge | `layout="identity"`, `StatusBadge` |
| Account toggle | switch saves on press | labelled `AdminSwitch` opens `ConfirmModal` (disable has `impact`) |
| View therapist | text link | secondary link button, same href |
| Dates | server labels | `formatDate` / `dayLabel` reformat; "Today" and relative labels stay |
| Status row in Account | present | kept (not an exact duplicate in placement) |

### Exercise details (admin only)
| Item | Before | After |
|---|---|---|
| Delete | solid danger | `danger-outline`, confirm names the exercise |
| Attachment remove | "Remove <name>" X | "Remove attachment <name>" icon button, 44px, confirm kept |
| Session usage | two stat items plus line | one sentence |
| Header 375 | description squeezed beside Edit/Delete | `layout="identity"`: actions on their own row |

### Exercises
| Item | Before | After |
|---|---|---|
| Stats | `SummaryStrip` with hover captions | 6 `AdminStatCard`, captions visible as helper lines |
| Card actions | 32px unlabelled | "View <name>", "Edit <name>", 36px with 44px hit area |
| Title, footer | one-line truncate | two-line clamp, footer pinned |
| No image | photo placeholder | neutral tile, "No image" |
| Chips | four styles | `StatusBadge` for state, neutral badge for taxonomy |
| Header | menu then primary | menu beside "Add exercise", header menu label kept |

### Templates (admin library)
Card is one link to `/admin-dashboard/templates?template=<id>` with nothing interactive inside; "Edit <name>" icon button sits outside the link; meta (Owner, Type, Applies to, Fields) in one aligned row; grid columns by card count.

### Blog posts
Same seven columns. Language badge before the title; `StatusBadge` Published/Draft; Published via `formatDate`; Updated shows the server relative label inside 24 hours, else `formatDate` with the exact stamp on hover; phone rows show thumbnail, language, title, category, status, dates; filter placeholders "All statuses / languages / categories"; View blog and Write a post in the header.

### Blog form
| Item | Before | After |
|---|---|---|
| Delete this post | solid red in the main column | `danger-outline` in a Danger zone card at the very end |
| Confirms | "Confirm" | "Publish post", "Return to draft", "Delete post" (impact names the post) |
| SEO counters | 0 | count the inherited title or excerpt, with a note (cause: blank fields are filled by the server at save time) |
| Markdown toolbar, file inputs | bare text, native input | icon buttons, "Choose file" control |
| Publish card on phones | mid-page | last, above the sticky save bar |
| R2 images, publish rules, checklist, save intents | same | same |

### Blog categories
Active is a `StatusBadge`; Activate/Deactivate in the row menu (same request); "Move <name> up/down" icon buttons (disabled at the ends, hidden while searching, desktop only as before); Order header aligned; phone rows show slug, "3 posts", status.

### Dashboard
Eight metrics as `AdminStatCard` in a grid with no holes. Users online: whole card is the link, designed connecting state. Revenue shows its period. Needs attention: muted at 0, coloured above 0, badge words from the map. Recent activity: one line per event. Quick actions: compact row. Phone order: Needs attention, Quick actions, metrics, activity. Same numbers and data.

### Analytics
Every card, chart, column, filter and action kept. Deltas show their period; refresh note in an info tip; WhatsApp "N failed" is a danger badge with the same text, the channel "Failed" card gains "of N sent"; four `TableFrame` tables are `DataTable admin`; tab strip scrolls with an edge fade.

### AI usage, AI brief limits, Company expenses
AI usage: six stat cards in both states; no-data shows the zero cards plus one `EmptyState`; range shown as text. Brief limits: one visible live count (merged with the sr-only copy), same usage, status and actions. Company expenses: count line replaces `SummaryStrip`, all columns and filters kept, "Date range" label.

### Subscription plans, Plan preview, Plan details
Plans: neutral cards (no plan is marked by the data), "Plan preview" link, comparison as `DataTable` with "Included" / "Not included", plain add-ons empty state. Preview: same facts minus two duplicate lines (see 5). Plan details: Delete `danger-outline`, labelled "View" per subscription row, full email, header stacked on phones.

### Library import
Import card (Import all, Import range, Attach missing images, progress) and Danger zone card (Delete by name, filters, Wipe all, Wipe matching) with `danger-outline`; wipes need typing WIPE with the count in `impact`; delete by name goes "Review deletion", confirm naming the exercise, type DELETE; select grid 1/2/3 columns.

### System errors
| Item | Before | After |
|---|---|---|
| Columns | When, User, URL, Preview | When, Type (new badge), User, URL, Message |
| List | message plus JSON | message only; JSON in the detail |
| Clear all | visible button | More actions menu, "Clear all errors", type CLEAR, count in `impact` |
| Phone | table | stacked cards with Type badge; long tokens break |

### Whish Pay
Config (Enabled, Credentials ready, Currency, API base URL, Website URL, Public callback base, Example success callback) as a two-column list with copy buttons on URLs; "Pay $1 (test)" is secondary and its confirm says it is a live charge; intents, detail, event log, provider response, Check status kept; status is a badge.

### Seeds
Label and run button per row, secondary; description, confirm title and body appear only in the confirm.

### Notifications
Every control, tab, period, selection, mark read, delete, mark all, detail dialog and broadcast kept; no button inside a link; danger tint only on failed export rows (no expired flag in the data).

### Settings
All 7 sections and every toggle and field kept; each section is a card with its own Save (disabled until changed); toggles have a label plus a consequence line; Maintenance mode has its own card; section nav is a select on phones; phone field has a visible label.

---

## 4. Relabels and copy changes

### Navigation and titles (sentence case, F2 and FX1)
| Where | Old | New |
|---|---|---|
| Sidebar | AI Usage, AI Brief Limits, Subscription Plans, Company Expenses, Contact Submissions, System Activity, Blog Posts, Blog Categories | AI usage, AI brief limits, Subscription plans, Company expenses, Contact submissions, System activity, Blog posts, Blog categories |
| Sidebar | Errors | System errors |
| Titles | Admin Dashboard, Therapist Details, System Errors, General Settings | Admin dashboard, Therapist details, System errors, General settings |
| Billing | Payment Status, Billing Date | Payment status, Billing date |
| Broadcast | All Users, All Therapists, All Patients, Specific User | All users, All therapists, All patients, Specific user |
| Contact submissions | View Details; stat "submissions" | View details; "Submissions" |
| Settings | Phone Number; "General Settings saved successfully"; "WhatsApp Reminders & Activation Messages" | Phone number; "General settings saved successfully"; "WhatsApp reminders & activation messages" |
| Therapists | Total Therapists, Active Therapists, Expiring Soon, Therapist Name, Phone Number | sentence case |
| Add therapist | Physical Therapist | Physical therapist |
| Notifications | All Time, This Month, This Week | All time, This month, This week |
| Kept as proper nouns | Whish Pay, Export Excel, Copy Markdown, Legal Guardian, Raw Meta data | unchanged |

### Per page
| Page | Old | New |
|---|---|---|
| Therapists | toast "Therapist deactivated" | "Therapist suspended" |
| Therapists | column "Active" | "Account" |
| Therapists | (new) | Suspend account, Activate account, "Suspend the account of :name?", "Activate the account of :name?" and impact texts |
| Patients | column "Status" | "Case" and "Account" |
| Patients | filter placeholder "Therapist name, phone, or email..." | "Therapist" |
| Admins | placeholders Jane, Doe, Marie, admin@clinic.com | First name, Last name, Middle name, name@clinic.com |
| Admins and Leads | "E.164, e.g. +96170123456" | "Include the country code, for example +96170123456." |
| Admins | "Add a new administrator account. They can sign in immediately with this password." | "Add an administrator who can sign in right away with this password." |
| Add therapist | placeholders Jane, Doe, doctor@clinic.com | First name, Last name, name@clinic.com |
| Add therapist | "Required: first name, last name, phone, plan, and duration. Everything else is optional." | "First name, last name, phone, plan and duration are required; everything else is optional." |
| Add patient | `add_patient_help` "Search needs any 1 field. Create patient needs the fields marked with * (plus phone or a complete guardian set). Assign a therapist before creating." | "Search needs any one field; creating a patient needs the fields marked * and an assigned therapist, plus a phone or a complete guardian." |
| Add patient | `password_hint` "Leave blank to send an activation link. If set, you must share the password with the patient directly — they will receive a login link instead. Use the key icon to generate one." | "Leave blank to send an activation link, or set a password (the key icon generates one) and share it with the patient yourself." |
| Add patient | guardian "... — a partial set is not enough"; practice setting "Select at least one. Patients can be both clinic and private." | dash clause dropped; "Select at least one; a patient can be both clinic and private." |
| Storage | status Warning, Full | Near limit, At limit |
| Storage | "Total used (Across N therapists)" (and two like it) | label "Total used" plus helper "Across N therapists" |
| Patient detail | portal "Activation pending"; dates "Apr 02, 1990" | "Pending activation"; "Apr 2, 1990" |
| Exercises | subtitle "Platform-wide exercise library. Filters and load-more fetch pages from the server." | "The exercise library therapists use in their plans." |
| Templates | button "Edit template" | "Edit <name>" (dialog title unchanged) |
| Blog posts | filter options "Status", "Language", "Category" | "All statuses", "All languages", "All categories" |
| Blog form | confirm "Confirm" | "Publish post" / "Return to draft" / "Delete post" |
| Blog form | "...from the Inline images card." | "...under More options, in Inline images." |
| Blog categories | "...appear as filters at the top of it."; phone meta "slug · 3" | "Categories group posts and appear as filters on the blog."; "slug", "3 posts" |
| Dashboard | subtitle "Central control center for therapists, patients, billing, storage, and platform health." | "Platform health, billing and what needs attention." |
| Dashboard | badges Urgent, Review, Monitor, New, Action | Expired, Overdue, Near limit, Pending activation, Expiring |
| Dashboard | revenue "vs. $X prior month" as hint; "No prior-month data yet" | moved to the delta period; "This month · No prior-month data yet" |
| Analytics | "Last 30 days · Updated 2 min ago"; delta "↑ +5%", "↓ -100.0%" | "Last 30 days" plus info button "About the refresh time"; "+5%" with "vs previous period", "-100%" |
| AI usage | "OpenAI case-brief requests across all therapists — tokens, status, and spend over time." | "Case-brief requests sent to OpenAI across all therapists, with tokens and status over time." |
| AI usage | "Prompt / input", "Completion / output" | "Sent to the model", "Returned by the model" |
| AI usage | "Case brief OpenAI calls will appear here after a generate."; "Cached for N minutes"; heading "Requests" | "Requests to OpenAI appear here after a brief is generated."; "Refreshes every N minutes"; "Request log" plus a range line |
| Brief limits | subtitle, empty text, "Confirm" | "Choose which therapists can generate case briefs, set a request limit, and turn access on or off."; "Add a therapist to let them generate case briefs. They will see their remaining requests in the sidebar."; "Activate" / "Deactivate" |
| Company expenses | subtitle | "Track operating costs such as hosting, subscriptions and contractors."; new "Date range" label |
| Subscription plans | "View mode"; "No add-ons configured"; "Seed the add-on catalog to manage pricing here."; ticks | "Plan preview"; "No add-ons yet"; "Add-ons you offer alongside plans will appear here."; "Included" / "Not included" |
| Plan preview | title and breadcrumb "View mode"; toggle "1 mo / 12 mo" | "Plan preview"; "1 month / 12 months" |
| Plan details | subscriptions column "Created"; empty discounts text | "Started"; "Add a discount to offer subscribers a lower price." |
| Library import | subtitle "Queue Excel library imports, attach missing covers, or wipe library rows. Progress updates while this page is open." | "Import the exercise library from the Excel file, attach missing images, or remove exercises." |
| Library import | section "Import actions"; submit "Delete exercise" | "Import"; "Review deletion" |
| System errors | column "Preview"; "Clear all"; subtitle "Operational exceptions and failure events persisted in the application database."; "Message & stack trace" | "Message"; "Clear all errors"; "Errors and failures the system has recorded."; "Message and stack trace" |
| Whish Pay | websiteUrl, externalId, "API base", yes/no; subtitle | Website URL, External ID, "API base URL", Yes/No; "Run a live $1 test payment and follow up on failed payments." |
| Seeds | "...Each action is idempotent and requires confirmation." | "...Each one is safe to run more than once and asks you to confirm first." |
| Settings | switch labels On/Off; no page title | the setting name plus a consequence line; "Settings" title, "Platform settings, reminders and your account security." |
| Billing | amount button with server label | `formatMoney` output (same value) |
| Nav | (new) | "Developer", "Skip to content", "Country code", "Table" (scroll region name), "No file chosen", "Choose file" |

---

## 5. Removed duplicates and layout merges

### Removed exact duplicates
| Page | Removed | Reason |
|---|---|---|
| Patient detail back path | header back link | same destination as the breadcrumb |
| Plan preview | "Up to N patients" and "X total storage" lines | same facts as "Max patients: Up to N" and "Storage: X" |
| Plan preview | "N% off" footer tag | same as the "N% off · Valid until" line |
| Plan preview | breadcrumb parent link | second path to the same page as the back link |
| Plan details | "Status: Active" row in General information | same as the badge under the title |
| Brief limits | sr-only count paragraph | merged into the one visible live count |
| WhatsApp messages phone row | status in the meta text | the status badge shows it |
| System activity | "Showing ... events" line | replaced by the pager summary |

### Layout merges (data kept, layout changed)
| Page | Change | Why it loses nothing |
|---|---|---|
| Storage | Used and Quota columns merged into the Usage cell as "220.2 KB of 5 GB" | both values are in that text |
| Storage | Status column moved into the Usage cell; badge only when near or at limit | the bar colour carries "normal"; stat cards and phone rows use the same words |
| Billing | row-menu "Edit amount" removed | the "Edit amount for <name>" icon in the Amount cell does the same |
| System activity | Per page filter moved into the pager | same options (100/200/500) |
| Analytics | meta line "Updated 2 min ago" moved into an info tip | server text kept verbatim |

### Reviewed and kept
- Leads "Leads" total card: removed in G1 (it matched the pager), then restored in F1 on the user's call. It shows `stats.total` (all leads), the pager shows the filtered total, so both stay.
- Billing "N payments": kept (see 3).
- Patient detail Account "Status" row: kept.

Unused lang keys removed with the code that used them: `therapists.on/off`, `patients.status`, `storage.used/quota/status`, `system_activity.showing`, `to_2`, `events`, `more_available`, `showing_0_events`, `activity_pagination`, `previous_page`, `next_page`, `previous`, `next`, `per_page`, `billing.edit_amount`, `blog_categories.up/down/active_name_en`, `blog_post_form.confirm`, `dashboard.no_prior_month_data_yet/action/urgent/review/monitor/new`, `patient_detail` portal and active/disabled keys, `exercise_details` three usage keys, `exercises.platform_wide_exercise_library_filters_and_load_more`, `system_errors.clear_all/preview`, `system_settings.on/off`, `exercise_library_import.queue_excel_library_imports_attach_missing_covers_or`, four `therapist_details` keys.

---

## 6. Component inventory and status map

### Building blocks (one variant each)

| Block | File | Props that matter |
|---|---|---|
| `PageHeader` | `common/layout/PageHeader.tsx` | `layout="admin"` |
| `DetailHeader` / `EntityHeader` | `common/layout/DetailHeader.tsx` | `layout="identity"` |
| `MoreActionsMenu` | `common/admin/MoreActionsMenu.tsx` | `items: RowAction[]`, `label?` |
| `Card` | `common/Card.tsx` | `stackHeaderActions` |
| `AdminStatCard` | `common/admin/AdminStatCard.tsx` | `label`, `value`, `helper`, `tone`, `icon`, `loading`, `emptyText`, `sparkline`, `delta` + `deltaPeriod`, `to` or `onClick` + `actionLabel`, `pressed` |
| `StatCard` | `common/StatCard.tsx` | `variant="compact"`, `emptyText` |
| `StatGrid` | `common/layout/layout.tsx` | `columns="auto"` |
| `StatusBadge`, `NoneText`, `StatusOrNone` | `common/admin/StatusBadge.tsx` | `status`, `label?` |
| `DataTable` | `common/DataTable.tsx` | `appearance="admin"`; column `numeric`, `align:'end'`, `truncate`, `titleOf`, `sticky:'end'`, `primary`; `mobileBelow`, `scrollLabel`, `pagination` |
| `RowActions` | `common/RowActions.tsx` | `appearance="admin"`, `primary`, `more`, `touch` |
| `IconButton`, `IconButtonLink` | `common/IconButton.tsx` | `label` (required), `size`, `tone="danger"`, `busy` |
| `Button` | `common/Button.tsx` | kinds `primary`, `secondary`, `ghost`, `danger-outline`; `hitArea`, `touch`; sizes 32/36, 44 below 1024 |
| `AdminSwitch`, `AdminCheckbox` | `common/admin/AdminControls.tsx` | `label` or `ariaLabel`, `help` (switch) |
| `FilterBar` | `common/FilterBar.tsx` | `appearance="admin"`, `activeCount` |
| `Pagination` | `common/Pagination.tsx` | `look="admin"`, `perPageOptions`, `alwaysShow` |
| `EmptyState` | `common/EmptyState.tsx` | `appearance="admin"` |
| `ConfirmModal` | `common/modal/ConfirmModal.tsx` | `impact`, `requireText`, `confirmLabel` (named after the action), `restoreFocus` |
| `FormModal` | `common/modal/FormModal.tsx` | `restoreFocus`; footer order Cancel then primary |
| `LinkedCard` | `common/LinkedCard.tsx` | `to`, `labelledBy`, `describedBy`, `action` |
| `ActivityFeed` | `common/ActivityFeed.tsx` | `items: {badge, text, meta?, time}[]` |
| `AdminNotificationRow` | `common/AdminNotificationRow.tsx` | `checkbox`, `subject`, `dateLabel`, `failed`, `onOpen` |
| `Disclosure`, `CodeBlock` | `common/Disclosure.tsx`, `CodeBlock.tsx` | `summary`; `label` |
| `FileField` | `common/FileField.tsx` | `trigger="control"`, `emptyLabel` |
| `Tabs`, `SectionNav` | `common/Tabs.tsx`, `SectionNav.tsx` | default appearance, scrollable on phones |
| Formatters | `lib/admin/format.ts` | `formatDate`, `formatDateTime`, `formatRelativeOrDate`, `formatMoney`, `formatMoneyCents`, `formatStorage`, `formatPercent`, `formatCount`, `emptyValue` |
| Nav helpers | `lib/admin/nav.ts` | `navRouteKey`, `splitDeveloperItems`, `adminNavLabel` |
| `Ltr` | `common/Ltr.tsx` | every phone and email |

### Status map (`lib/admin/statusTone.ts`)

Tones: danger = suspended, overdue, expired, cancelled; neutral = inactive, disabled, refunded, closed; info = open, awaiting first login; warning = pending activation.

| Key | Tone | Label |
|---|---|---|
| active | success | Active |
| inactive | neutral | Inactive |
| suspended | danger | Suspended |
| disabled | neutral | Disabled |
| pending_activation | warning | Pending activation |
| awaiting_first_login | info | Awaiting first login |
| not_activated | neutral | Not activated |
| open | info | Open |
| closed | neutral | Closed |
| draft | neutral | Draft |
| published | success | Published |
| paid | success | Paid |
| pending | warning | Pending |
| failed | danger | Failed |
| succeeded | success | Success |
| overdue | danger | Overdue |
| refunded | neutral | Refunded |
| free_trial | info | Free trial |
| expiring | warning | Expiring |
| expired | danger | Expired |
| in_grace | warning | In grace |
| cancelled | danger | Cancelled |
| not_contacted | neutral | Not contacted |
| contacted | info | Contacted |
| interested | success | Interested |
| follow_up_later | warning | Follow up later |
| not_interested | danger | Not interested |
| subscribed | primary | Subscribed |
| storage_normal | success | Normal |
| storage_near_limit | warning | Near limit |
| storage_at_limit | danger | At limit |
| csp_violation | warning | CSP violation |
| uncaught_exception | danger | Uncaught exception |
| job_failed | danger | Failed |
| skipped | neutral | Skipped |
| other_error | neutral | Error |
| current (new) | primary | Current |
| highlighted (new) | primary | Highlighted |
| queued (new) | neutral | Queued |
| sent (new) | info | Sent |
| delivered (new) | success | Delivered |
| read (new) | success | Read |
| not_sent (new) | danger | Not sent |

Aliases resolved by `resolveStatus`: trial, grace, activation_pending, normal, warning, near_limit, full, at_limit, success, canceled, `csp.violation`, `exception.uncaught`. `errorTypeStatus` falls back to `job_failed` (type contains "failed" or "failure"), `skipped`, else `other_error`. "No subscription", "None" and "N/A" are `NoneText`, never a pill. `current` and `highlighted` exist but no page uses them yet (no plan is marked by the data).

---

## 7. Test changes

All changes are deliberate (text or control changed on purpose). New tests are listed at the end.

| File | Assertion | Old | New |
|---|---|---|---|
| `Therapists.test` | account switch | press switch, toast "Therapist deactivated" | menu, confirm, toast "Therapist suspended"; new activate test |
| `Therapists.test` | pinned labels | Title Case column and stat labels | sentence case |
| `TherapistCreateModal.test` | subtitle | "Required: first name, last name, phone, plan, and duration. Everything else is optional." | "First name, last name, phone, plan and duration are required; everything else is optional." |
| `TherapistCreateModal.test` | email placeholder | `doctor@clinic.com` | `name@clinic.com` |
| `TherapistDetails.test` | header | expected a switch in the header | asserts no switch inside the page header element |
| `Leads.test` | request params | `{search,status,source,overdue:0,page:1}` | adds type, region, batch, contact 'all', new_this_week 0, sort undefined, direction 'asc', per_page 25 |
| `Leads.test` | search box | 'Name or phone…' | 'Name, phone, Instagram, email…' |
| `Leads.test` | create payload | name, phone, status, source, follow_up_date, notes | adds instagram_handle, email, type, city, region, website, followers, found_at (null) |
| `Leads.test` | Notes field | `byLabel(dialog,'Notes')` | `/^Notes/` |
| `Leads.test` | clear | "Clear" | "Clear all" (two) |
| `Leads.test` | fixture | no `followers`, no `stats` | `followers: null`, `stats` added |
| `SystemActivity.test` | list | `hasText 'Showing 1 to 2 events'`, `Next page` null | two View details buttons, no Next |
| `SystemActivity.test` | cursor paging | 'Showing 1 to 2 events · more available'; 'Next page'; 'Showing 101 to 101 events'; 'Previous page' | 'Page 1'; 'Next'; 'Showing 101 to 101 of 101'; 'Previous' |
| `SystemActivity.test` | restart, empty | 'Next page'; 'Showing 0 events' | 'Next'; removed (pager hidden with 0 rows) |
| `SystemActivity.test` | single page | Next is null | Next is present and disabled (`alwaysShow`) |
| `PatientDetail.test` | dates | "Date of birthApr 02, 1990", "Created onJan 02, 2026", "First visit: Jan 05, 2026" | "Apr 2, 1990", "Jan 2, 2026", "Jan 5, 2026" |
| `PatientDetail.test` | switch | PATCH on press | confirm in the "Disable account" dialog, then PATCH |
| `PatientDetail.test` | back link | header link present | breadcrumb only |
| `ExerciseDetailsPage.test` | usage | "Across 4 patient accounts"; "Across 1 patient account)" | "1 matching record in 1 unique session, across 4 patient accounts."; "across 1 patient account." |
| `ExercisesPage.test` | captions, clear | `[title="All records in the library"]`; "Clear" / "Clear filters" | visible text; "Clear all" |
| `TemplatesPage.test` | edit | button "Edit template" | "Edit Standard intake"; 2 new tests |
| `Dashboard.test` | expiring card | `Expires in 2–7 daysAction` | `...Expiring` |
| `Dashboard.test` | attention | `Expired subscriptionsUrgent2`; `Payment alertsReview1` | `...Expired2`; `...Overdue1` |
| `BlogPostForm.test` | confirm buttons | "Confirm" (x3) | "Publish post", "Return to draft", "Delete post"; new test for SEO counters |
| `BlogCategories.test` | switch | checkbox `/active.*Rehab/` | "More actions for Rehab", menuitem "Deactivate" (same PATCH) |
| `BlogCategories.test` | reorder | "Up" / "Down" | "Move Rehab up", "Move Rehab down", "Move Sport down" |
| `BlogCategories.test`, `BlogPosts.test`, `BroadcastModal.test`, `CompanyExpenses.test`, `ContactSubmissions.test`, `SubscriptionPlans.test`, `SystemErrors.test`, `SystemSettings.test` | pinned titles | Title Case (section 4) | sentence case |
| `Analytics.test` | meta | "Last 30 days · Updated 2 min ago" | "Last 30 days" plus button "About the refresh time"; "Clear" to "Clear all" (x2) |
| `AiUsage.test` | copy | "Cached for 5 minutes"; "No token history yet" shown | "Refreshes every 5 minutes"; "Showing This month"; one "No AI requests yet"; "Clear all" (x2) |
| `CaseBriefLimits.test` | confirm | "Confirm" | "Deactivate" |
| `SubscriptionPlans.test` | links | "View mode" (x2); "No add-ons configured"; "Clear" | "Plan preview"; "No add-ons yet"; "Clear all" |
| `SubscriptionPlansViewMode.test` | breadcrumb, radio | parent link; "12 mo"; two duplicate lines | `[{url:null,label:'Plan preview'}]`; "12 months"; assertions removed with the duplicates |
| `PlanDetails.test` | clear | "Clear" | "Clear all" |
| `SystemErrors.test` | clear all, dates | "Clear all" button; old date text | menu item "Clear all errors" with typed CLEAR; "Jan 5, 2026, 10:00 AM"; new tests for typed word and type badge |
| `Seeds.test` | description | on the page | in the confirm |
| `WhishPay.test` | value, Pay $1 | "Credentials readyyes"; direct charge | "Credentials readyYes"; confirm "Start a live $1 charge?" then "Charge $1 now" (mocked) |
| `ExerciseLibraryImport.test` | wipes, delete | no typed word; direct | typing WIPE; Review deletion, confirm, type DELETE; section test checks Import and Danger zone cards |
| `SystemSettings.test` | switch, sections | "On"/"Off" names; section h2s | named by setting; h2 list General settings and Maintenance mode (sentence case after F2); cancel makes a change first; new tests (Save disabled, toggle help, phone label) |
| `NotificationsPage.test` | admin | none | one new admin test (no nested interactive); Physio tests unchanged |
| `FileField.test` | new | none | `trigger="control"` test |
| `List.test` | new | none | `status` slot test |
| `statusTone.test` | new | none | new statuses |
| `nav.test` (new file) | new | none | route key, regroup by key, no-op |
| `RemindersPage.test` (new, Physio) | new | none | 9 tests |

---

## 8. Check results

From V3-final (last full run) and FX4-final (after the last changes). Pest was not re-run after FX4, which changed no PHP except two lang keys.

| Check | Result |
|---|---|
| `npx tsc --noEmit` | 4 errors, all known and not ours: `lib/api/physio/exercises.ts` (205, 230), `lib/booking/mobile.test.ts`, `pages/physio/settings/LocationFormModal.tsx` (FX4, V3) |
| `npx oxlint resources/js/spa` | 8 errors, 143 warnings (V2 140, V3 146, FX4 143). Same 8 errors as V2, none in admin files: `withNodes`, `ProfileScreen` x3, `LocationFormModal`, `FlagSelect`, `usePatientSidebar`, `PatientBookingModal`. Warnings are ARIA role preferences; the extra 3 over V2 are not attributed |
| `npm run test:spa` (FX4) | 10 failed, 2165 passed (2175). The 10: `messages.test` (booking) and 9 Physio tests (AppointmentsPage x7, IncomeStatementPage x1, Physio Patients x1). The 9 also fail on the HEAD tree. V3 before FX4: 10 failed, 2164 passed (2174) |
| `php -l` lang files | no syntax errors |
| Guard tests (`tests/Unit/Architecture`, FX4) | 10 failed, 105 passed. The 10: 9 guards (ComponentKitGuard `Button.tsx`/`Ltr.tsx` className, DataDisplay/Token guard `[color-mix(` at HEAD in `DataTable.tsx`, DesignSystemContract x4 booking and PatientProfilePage, PageMarkupRatchet classless_divs 9 vs 7, UiDebt booking prefixes) plus TranslationSourceGuard `kit.save` in `SubjectiveInfoPage`. None names a file we own. Admin "layout classes" entries fell from about 201 to 0 new (19 left, identical to HEAD, in unmodified therapistDetails files and TemplatesPage) |
| Pest, run 1 and run 2 (V3, `--parallel --processes=4 --exclude-testsuite=Browser`, nothing else running) | both: 21 failed, 35 skipped, 5843 passed, 33,570 assertions; identical failure lists, same as V2. The 21: the 9 guards above, TranslationSourceGuard, ErrorPagesBuildTest x2, LoginSpaTest, PhysioAssignedTemplates, PhysioSessionExercises x2, PhysioSettings, BookingOtpDelivery. None involves admin files or lang keys. `tests/Feature/I18n/*`: no failures |
| Axe wcag2a/2aa | 0 violations, 0 color-contrast: 144 page-states at 375, 768, 1024, 1440, English and Arabic cookie (V3; V1a had 1 serious, `scrollable-region-focusable`). FX4 re-ran 14 affected pages x 4 widths: 0 |
| Arabic text and raw keys | Arabic: 0 on every page except WhatsApp messages (4 hits, clinic address data, excluded); before: 62 of 62 pages had hits. Raw keys: 0 real; 4 to 6 regex false positives on System activity (backup filename `theralink-backup-...sql.gz.gpg`). Caveat: the `tl_locale=ar` pass renders English because the panel is locked to en/ltr |
| Unnamed controls | 0 at all widths, all pages and dialogs (V1a: 16 pages at 768, 5 dialogs at 375) |
| Page-level horizontal scroll | none at 375, 768, 1024, 1440 |
| Console | only the blocked-write 409s from the capture script; the Settings notifications 500 and CSP refusal were a `ViteManifestNotFoundException` during a build window, not a bug |
| Inner scroll frames at 1024 (excluding WhatsApp) | 7 pages before, 0 after FX4 |
| Sub-44 targets at 375, all 32 pages, bounding box | V1a/V3 619, after FX4 522; with a 44px pseudo-element hit area 405 then 451; real 214 then 71 |
| System Activity (before the work: 114 of 117) | V3: 102 bounding-box, 100 with a 44px hit area, 2 real. FX4 did not record this page on its own (the metrics file was deleted with the cleanup) |
| Exercises (before: 105 of 108) | V3: 101 bounding-box, 97 with a 44px hit area, 4 real. FX4 recorded only totals |
| Split, real vs pseudo hit area | the 36px and 32px IconButtons are 44px through `::after`; the 71 real left are the skip link counted once per page (off-screen until focused), 20px breadcrumbs and text links, a few 32px switches, search inputs measured as the inner input (their 44px group wraps them), radio visuals inside 44px rows, and WhatsApp (excluded). Blog create: 26 to 9 |
| Keyboard (5 pages at 1440, V3) | skip link is the first Tab stop on every page; 0 stops without a focus ring (V1a: 5); row menu: Escape closes and focus returns; dialogs: trapped, Escape closes, focus returns to "Add therapist", "Edit therapist", "Add lead", "Import range" (V1a: failed on all four). Sidebar toggle 36px with a 44px hit area. Not measured: the mobile header toggle at 375 |
| Physio and Patient parity (FX4) | 16 screens x 375/1440 x en/ar = 64 PNGs per run, builds from `git archive HEAD` and the working tree, each shot twice. HEAD vs after: 5 screens differ by 2 to 6 px (logo and icon antialiasing); HEAD vs HEAD rerun: 6 screens differ by 2 to 18 px, plus the patient case chart at 1440 en (6,521 px, chart animation). Noise equals the diff; no real diff. Settings, `PhoneCountryInput`, `SectionNav`, mobile nav, modals: pixel-identical. V1b earlier: 52 of 52 pairs match |
| Scope | everything is under `resources/js/`, `lang/{en,ar}/admin.php`, `docs/najdi/`, plus the user-requested Physio reminders files (`resources/lang-parts/*/physio/reminders.php`). `lang/*/kit.php` unchanged (a `phone_country_code` key added in FX1 was removed in V3 step 0 and replaced by `admin.ui.country_code`). No change under `pages/physio/**` or `shells/physio/**` except Reminders |
| ui-review (V1a) | 8 must-fix: all resolved. 19 should-fix: 12 resolved in V3, then FX4 closed Blog create 375, Therapist and Exercise details headers, System activity filters, Analytics tab strip, Subtitle truncation, Dashboard card height, Exercises kebab, Settings 48px buttons. Open: date-time mix (section 11) |

---

## 9. Needs backend

Backend was frozen, so each item below stays as the server sends it. Merged and deduplicated across all reports.

| # | Item | Today | Smallest fix |
|---|---|---|---|
| 1 | Middleware order for the English lock | The recon read `bootstrap/app.php:75-79` as putting `ApplyLocaleFromCookie` before `StartSession`, so `$request->user()` is null on a document request and admins get the cookie locale. V1a then saw `lang=en`, `dir=ltr` with `tl_locale=ar` on all 64 Arabic-cookie entries, and the admin boot script also forces `locale:"en", dir:"ltr"`. So the panel is English now, but this is the client lock; no PHP changed (`app/` and `bootstrap/` are clean), and the report cannot show that the server middleware itself now forces English | Treat as lower risk. To make the server side sure: run `ApplyLocaleFromCookie` after `StartSession` (or resolve the user after auth), plus a test that does not use `actingAs` (`PanelLocaleTest` lines 76-77 skip this path). It also affects Therapist and Patient locale resolution, so it needs its own test |
| 2 | Server-formatted dates | Strings only: Admins "Created", Patient `created_on`, `last_login_at`, `first_visit`, Exercise created/updated ("Nov 3, 2026 · 09:05", 24h), Therapist details last login, Blog form `published_at` and `content_updated_at`, Leads `follow_up_label` and `found_at_label`, System errors date, Whish `at`, Dashboard activity `time`. Causes the date-time format mix (11) | Send the raw ISO value next to each label (`created_at`, `last_login_at` and so on) and format with `lib/admin/format.ts` |
| 3 | Seeds password copy and environment | The seeder `confirm_body` may carry password text; the payload has no environment, so no environment banner | Move the password text out of `confirm_body` (or send it as a separate field); add `environment` to the Seeds payload |
| 4 | Sidebar labels | Server builds Title Case labels and "Errors" (`SpaShellBuilder.php`); the client maps 11 of them by URL tail through `adminNavLabel`; Developer regrouping also keys off the URL tail | Send sentence-case labels; add a stable `key` to each nav item (sturdier than the URL tail) |
| 5 | Plans view-mode price "$360 for 1 month" | Not reproducible: `buildPreviewPayload()` gives period 1 Starter $15 and Basic $30; $180/$153/$360 are the 12-month entries. The label now comes from `period.months`, so it cannot carry another period's name | Nothing proven; if it shows live, capture the raw `/api/admin/subscription-plans/preview` response |
| 6 | Contact submissions received date and sort | `submitted_at` exists only in the detail; the list is paginated, so a client sort is wrong | Add `submitted_at` (ISO) to the list row resource and sort newest first on the server |
| 7 | Therapist `account_status` | Row has only `is_active`, so the badge is Active or Suspended; Pending activation and Awaiting first login cannot show | Add `account_status` to `TherapistRowResource` |
| 8 | System error `type` | Type is read from the leading `[event]` tag in the trace; date is a server string | Add `type` to `SystemErrorRowResource`; add ISO `datetime_full` |
| 9 | Whish raw values | `amount_label`, event `at`, intent `summary` are strings | Send raw amount, currency and ISO time |
| 10 | Notification expired flag | No `expired` flag; the red tint uses `exportFailed`; the `expired` badge is not on rows; toasts use `portal.*` keys in `lib/api/shared/notifications.ts` | Add `expired` to the notification row resource; give admin its own toast keys |
| 11 | Blog `updated_at` ISO | List sends `diffForHumans` and an `M j, Y H:i` string; `formatRelativeOrDate` cannot run | Add `updated_at_iso` to `BlogPostRowResource` (the file is not at `app/Http/Resources/Blog/` in this tree; search for it) |
| 12 | AI usage cost and range | No cost figure; only `period_label`, no exact range for presets | Add cost and `range_from`, `range_to` |
| 13 | Company expenses total | No total for the selected range (not computed client side) | Add the range total to the list meta |
| 14 | Plan `highlighted` flag | No plan is marked, so no card is highlighted and the comparison highlight column was removed | Add `highlighted` to the plan resource (the `highlighted` status is ready) |
| 15 | Create add-on endpoint | No endpoint, so the add-ons empty state has no button | Add an add-on create endpoint |
| 16 | Physio reminders server strings in Arabic | `appointment`, `day_label`, `sends_at` come from `TherapistReminderLogService` in English (shown in `Ltr` under Arabic); `latest_event` and step times are reprinted client-side; sidebar "WhatsApp reminders" stays English in Arabic (shell labels) | Localise those labels in the service, or send ISO values; localise the shell label. Lock screen title and body have no gap |
| 17 | Storage percent | Server rounds to 1 decimal; "<0.1%" is inferred from the used label | Send raw bytes or an unrounded percent |
| 18 | Analytics notes and failure rate | Refresh note ("Charts refresh every 5 to 15"), sessions note and KPI notes are server text; the WhatsApp KPI card only sends "N failed" | Send units as data; add a numeric failure rate on the KPI card |
| 19 | Patients case status | Arrives as a label and maps to Open/Closed by text | Send a status code |
| 20 | Dashboard revenue and activity | `current_label`, `prior_label`, `change_label` are server compact strings; activity has no separate actor field | Send raw amounts and an `actor` field |
| 21 | Leads dates in the drawer | `follow_up_label`, `found_at_label` are labels | Covered by item 2 |
| 22 | Exercise created and updated | labels | Covered by item 2 |

---

## 10. Skipped items

| Item | Reason |
|---|---|
| Leads phone list in G1 | later built in FX3 as a card list; G1 skipped it because it would hide the inline editors (desktop editors untouched) |
| Typed confirm for blog post delete | brief asks for a confirm that names the post; the impact box does |
| Blog category activate/deactivate confirm | reversible, affects visibility only |
| Blog category reorder on phones | stays desktop only, as before |
| Blog list thumbnail broken-image fallback, publish button promotion, cover preview size | not in the brief |
| Sentence case of "General Settings", "System Errors", "Data export" titles | G6 skipped them because tests pin them; F2 later changed the lang values and the pinned tests together ("General settings", "System errors"); "Data export" was already sentence case |
| Seeds "Developer" nav grouping in G6 | done by G0 |
| Contact submissions date column | needs backend (item 6) |
| Per-card feature list cut on plan cards | would remove data |
| Hiding Type/Status filters on an empty discounts list | ruled out by the brief |
| Sparkline "no data" note for flat zero lines | spark shape not verified |
| Admin `Pagination look="admin"` on the exercise usage table | it is a page-number pager, not footer style |
| `TherapistDetails` panel tables (`QuotaPanel`, `SubscriptionPanel`, `ActivityPanel`) as `appearance="admin"` | `primary` and `sticky` would do nothing there |
| "Phonenumber" run-together label | not reproducible: no CSS rule, a real render shows the space; most likely a downscaled screenshot |
| 16 to 24px inline icon buttons (copy buttons), 20px text links | not shared row controls; larger targets would change body text layout |
| No-confirm guard for a missing `confirmLabel` | `confirmLabel` already overrides the default; admin pages pass the action name |

---

## 11. Left for a later pass

| Item | Detail |
|---|---|
| Date-time format mix | "Nov 4, 2026 · 2:18 PM" (Therapist details) vs "Nov 21, 2026, 11:02 PM" (errors). Server labels, see needs backend 2 |
| Tables between 1280 and about 1440 | may still scroll inside their frame; not measured. The card list covers up to 1279 |
| Analytics Usage heatmap | wide internals at 375 to 1440 (page itself does not scroll) |
| 20px text links | breadcrumbs and inline links stay inline-size; 44px would change body layout |
| WhatsApp messages | kept as in main by the user's decision; its table still scrolls at 768 and 1024 |
| Remaining real sub-44 targets | 71 at 375 (skip link, text links, 32px switches, search inner inputs) |
| Lint | 143 warnings (V2: 140); the 3 extra are not attributed; remaining ones in our files are intentional `role="region"` tab stops and tag-over-role preferences |
| Not verified | mobile header sidebar toggle height at 375; empty, loading and error states in the parity harness; Patient white and dark themes; Physio pages not in the harness (exercise details, template editor, appointments, analysis, income) |
| Arabic admin UI | not reachable (locked to en/ltr); the `ar` lang files mirror English |

### Pre-existing failures that are not ours

| Failure | Where | Why it is not ours |
|---|---|---|
| 9 Physio SPA tests | `AppointmentsPage` x7, `IncomeStatementPage` x1, Physio `Patients` x1 (`GET /physio/recent-patients` unmatched since commit 53cc6b42a) | fail identically on the HEAD tree |
| `lib/i18n/messages.test.ts` | "refuses a group the browser does not ship" (booking group) | known before this work |
| Guard failures in booking files | `BookingLayout` raw button, `tlb-*` prefixes (126), icon sizing (25), UiDebt `page_prefixes` 130 | booking files |
| `classless_divs` 9 vs ceiling 7 | physio Subscription x3, `ExerciseDetailsModal`, `RemindersPreview`, `CategoriesTab`, patient `CaseDetailPage` x3 | the same 9 at HEAD; the 10th (`RemindersPage.tsx:148`) is gone after the Reminders port |
| `DataTable.tsx` `[color-mix(`, `Button.tsx` and `Ltr.tsx` className | ComponentKit, Token and DataDisplay guards | lines exist at HEAD |
| `TranslationSourceGuardTest` | `kit.save` in `SubjectiveInfoPage.tsx` | other session's file |
| Pest failures in other domains | ErrorPagesBuildTest x2, LoginSpaTest, PhysioAssignedTemplates (`SurveyJsTemplateMapper.php:620`), PhysioSessionExercises x2 (ExerciseFactory), PhysioSettings (Mockery final class), BookingOtpDelivery | backend, unrelated to admin |
| 4 tsc errors, 8 oxlint errors | listed in section 8 | not in admin files |

---

## 12. Decisions taken along the way

| Decision | Detail |
|---|---|
| WhatsApp messages | the user decided to keep it as in main: only shared building blocks apply, no ui-review findings, its table still scrolls at 768 and 1024 |
| Physio WhatsApp reminders page | the user asked for a main-parity port; done as a separate piece of work with real Arabic, Latin digits (physio numerals) and `Ltr` for server English; font is the SPA font, not `--tl-font-sans` |
| 44px minimum below 1024 | buttons, inputs, search groups, segmented items, radio pills and native selects get `min-height: 2.75rem` in `admin.css`; desktop stays 32/36; IconButtons use a 44px pseudo-element hit area |
| Card lists below 1280 on seven tables | Therapists, Patients, Leads, Blog posts, Blog categories, System errors, System activity use `mobileBelow="xl"`; every other admin table switches below 1024 |
| Template card | the card links to `/admin-dashboard/templates?template=<id>`; there is no detail route, so the page opens the edit dialog and removes the parameter |
| Leads total card | restored (F1): `stats.total` of all leads, beside the filtered pager total |
| Confirm steps added | therapist suspend and activate; patient account enable and disable; Whish Pay live $1 charge; each seed run (names what is created); wipes (type WIPE, count in impact); clear all errors (type CLEAR); delete by name (type DELETE); blog post and exercise delete (name in impact); brief limits Activate/Deactivate; broadcast (recipient impact) |
| Status colours | per the brief: danger = suspended, overdue, expired, cancelled; neutral = inactive, disabled, refunded, closed; info = open, awaiting first login; warning = pending activation |
| Recon defaults Q1 to Q6 | used as written (backend frozen, report only) |
| Screenshots | gitignored and deleted at the end; the user's Physio reminders screenshots are kept |
