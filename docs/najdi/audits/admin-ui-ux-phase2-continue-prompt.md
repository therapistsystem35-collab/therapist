# Admin panel UI/UX polish, Phase 2 (continued): finish parts C and D, verify, report

Branch `work/from-play`. Do not switch branches. This is the brief the user gave on Nov 21, 2026. Multi-agent ownership rules follow at the end.

## 0. Where this stands

1. Phase 1 recon is done: `docs/najdi/audits/admin-ui-ux-recon.md`.
2. Part A (English lock) is done.
3. Part B (building blocks) is done.
4. Therapist Details is done (30 of 30 page tests pass) and is the reference pattern for every other page.
5. Committed since the recon (`b93941a9d`, `1d2b39907`, `f89ebe685`):
   - an admin **WhatsApp messages** page;
   - a **leads pipeline**.

   Re-read the current code. Do not rely on the recon line numbers.

## 1. Read before touching any file

1. **The recon,** `admin-ui-ux-recon.md`, in this order:
   1. §6.0 and §6.1: what is ruled out, and themes T1 to T10.
   2. §3 components, §4 formatters, §5 statuses.
   3. §7 destructive actions, §8 tests that pin copy.
   4. §9 risks and the default answers to Q1 to Q6.
   5. §10 Therapist Details spec.
   6. §6.3 for the full findings of each page. Skip anything §6.0 rules out.
2. **The handoff,** `admin-ui-ux-phase2-handoff.md`.
3. **The Therapist Details code,** `pages/admin/TherapistDetails.tsx` and `pages/admin/therapistDetails/*`. Copy how it uses the Part B blocks. Do not invent a second pattern.
4. **`git status`.** Other sessions edit this tree at the same time.
   - Never touch `pages/physio/**`, `shells/physio/**`, `lang-parts` or `lang/*/portal.php`.
   - Never edit `lib/dates/format.ts`. Admin dates go through `lib/admin/format.ts`.
5. **Re-read before writing.** If a file changed since you last read it, read it again and add your change on top.

## 2. Hard rules

1. **The data inventory does not change.** Every field, column, stat, filter and action keeps the same value and behaviour.
   - Allowed: regroup, reorder inside a page, relabel for clarity, add an icon, change a colour, add a confirm, turn inline text into a stat card that shows the same number.
   - Not allowed: remove, merge two values into one, recalculate, rename a value so it means something else, or hide anything behind an extra click.
   - Moving a visible button into a menu counts as hiding it, unless the action is destructive or rarely used.
   - The only removal allowed is an exact duplicate on the same screen.
   - Every relabel (old and new text) and every removed duplicate goes in the report.
2. **React SPA only.** No Filament, Livewire or Blade.
3. **Backend frozen.** The only PHP you may change is `lang/en/admin.php` and `lang/ar/admin.php`.
   - Add every new key to both files with the same English value.
   - Anything that needs the backend goes in the report as *needs backend*, with the smallest fix.
4. **English and LTR only.** The lock is already in `resources/js/documents/boot.ts`.
5. **No hard-coded strings.** Every label, placeholder, tooltip, `aria-label`, toast and empty state uses an `admin.*` key.
6. **Physio and Patient stay pixel identical.** Change a shared component in one of two ways only:
   - an admin-scoped rule in `styles/admin.css` under `:root[data-portal="admin"]`;
   - a new opt-in prop whose default keeps today's behaviour.

   Never change a default.
7. **Tokens and colours.** Existing tokens and lucide icons only. Primary `#3E6AB3`, success `#4CAF93`, danger `#DC2626`. No new fonts.
   - `#4CAF93` is only 2.7:1 on white. Admin text using `text-success` switches to the success soft-foreground token.
8. **No branch operations.** Never checkout, stash, reset, merge, commit, stage or push.
9. **No real-data actions.** Never run a seed, wipe, import, clear, delete or payment action, from the UI or from tinker.
   - The screenshot scripts block every non-GET request.
   - Open confirm dialogs only to screenshot them, then cancel.
10. **Remove dead code** in the same pass: old variants, unused props, replaced keys, unused CSS.
11. **Stop before staging.**

## 3. Part B blocks (use these; build nothing new)

| Need | Use | Rule |
|---|---|---|
| Page title | `PageHeader layout="admin"` | One-line plain subtitle. On phones the primary goes full width under the title |
| Detail header | `DetailHeader`/`EntityHeader layout="identity"` + `MoreActionsMenu` | Avatar, name, one status badge, a facts line, one visible action, then "More actions" |
| Section | `Card stackHeaderActions` | The section's actions sit in its header |
| Summary numbers | `AdminStatCard`, `StatCard variant="compact"` + `emptyText`, `StatGrid columns="auto"` | `delta` always comes with `deltaPeriod`. No row left with holes; 7 cards means regroup |
| Status | `StatusBadge`, `NoneText`, `StatusOrNone`, map in `lib/admin/statusTone.ts` | "None" is muted text, never a pill |
| Table | `DataTable appearance="admin"` | Column options `numeric`, `align: 'end'`, `truncate`, `titleOf`, `sticky: 'end'`. Empty cells show "—" |
| Row actions | `RowActions appearance="admin"` | Most-used action visible, the rest in the menu |
| Icon button | `IconButton`, `IconButtonLink` | `label` is required. 36px visual, 44px hit area. `tone="danger"` for delete |
| Buttons | `Button` | Sizes `sm` 32, `md` 36, `lg` 44 (phones). Kinds `primary`, `secondary`, `ghost`, `danger-outline`. Solid `danger` only inside a confirm |
| Switch, checkbox | `AdminSwitch`, `AdminCheckbox` | Label required. A switch only for a setting that saves itself. A value in a table is a badge |
| Filters | `FilterBar appearance="admin"` + `activeCount` | Search first. On phones: "Filters (n)" and one "Clear all" |
| Pager | `Pagination look="admin"` | "Showing 1 to 10 of 18", rows per page |
| Empty | `EmptyState appearance="admin"` | 16px title, one sentence, one action |
| Destructive confirm | `ConfirmModal` + `impact`; add `requireText` for wipe, clear all and delete | Buttons are named after the action |
| Values | `lib/admin/format.ts` | `formatDate`, `formatDateTime`, `formatRelativeOrDate`, `formatMoney`, `formatMoneyCents`, `formatStorage`, `formatPercent`, `formatCount`, `emptyValue` |
| Phone, email | `Ltr` atom | Every phone and email |

**Status colours (already decided):**
- Danger: suspended, overdue, expired, cancelled.
- Neutral: inactive, disabled, refunded, closed case.
- Info: open case, awaiting first login.
- Warning: pending activation.
- Storage words everywhere: normal, near limit, at limit.

If a status is missing from the map, add it to `lib/admin/statusTone.ts` and list it in the report.

## 5. The loop for every page

1. **Inventory before.** Every field, column, stat, filter, action, dialog and state (loading, empty, error). Use the code plus `docs/najdi/audits/admin-ui-ux-screens/before/<page>-<w>.jpg`.
2. **Swap blocks.**
   - Replace `SummaryStrip` and inline summary text with stat cards that show the same numbers.
   - Replace raw status text with `StatusBadge`.
3. **Format values.**
   - Where the payload has a raw value, use the admin formatter.
   - Where it only has a server label, keep the label and list it as *needs backend*.
4. **Apply the page items** in section 6.
5. **Shell rules.**
   - T1: the name and the actions survive at 768; actions use `sticky: 'end'`.
   - T3: on phones every row shows its status badge.
   - T6: the primary action stays in the same place at every width.
6. **Strings.** Keys in both lang files. Remove keys you made unused.
7. **Inventory after.** Write a parity table: item, before, after, relabel (old to new) or removed duplicate.
8. **Checks.**
   - Run the page's own test file: `npx vitest run --config vitest.config.ts <file>`.
   - Update an assertion only where this polish changed that exact text or control on purpose. Note each change.
9. **Write it down.** Record the page in your group's report file (see ownership below).

## 6. What to change, page by page

### Shell and shared

**29. Sidebar.**
- Same items in the same order. Whish Pay and Seeds move to the end of System, under a small "Developer" label.
- Regroup on the client by route key, not by label text.
- If the route keys are not in the payload, leave the order as it is and list it as *needs backend* (Q6).
- Keep: every item, badge count and active state, the icon rail at 768 to 1023, and the footer `title`.

**28. Dialogs.**
- Primary button at the end with Cancel beside it. The primary is named after the action, never "Confirm" or "OK".
- Placeholders use the lighter token. Create admin hints read "First name" and "name@clinic.com".
- Helper text is one plain sentence.
- Every field has a visible label.
- Keep: every field, validation and default.

### Lists

**2. Admins.**
- A visible "Edit" on each row; everything else goes in the menu.
- Delete stays disabled, with its reason in a tooltip.
- Remove the stray leading "·" in the phone meta line.
- Phones are already in `Ltr`.

**3. Therapists.**
- Stat cards in `StatGrid columns="auto"`.
- "Active" becomes a `StatusBadge` (Active, Suspended, Pending activation, Awaiting first login).
- Activate and Suspend go in the row menu, each with a `ConfirmModal` whose `impact` says what changes.
- No subscription shows as `NoneText`.
- One "Free Trial" pill style.
- Copy email shows "Copied" for 2 seconds, with separate tooltip and name ("Copy email" / "Copied").
- Use `Pagination look="admin"` (Q5).
- The `admin.therapists.*` toast "Therapist deactivated" becomes "Therapist suspended".
- Keep: every column, filter, sort and count.

**4. Patients.**
- Two labelled columns, Case and Account, each a `StatusBadge`.
- Contact shows email and phone on two aligned lines, both in `Ltr`.
- Phone rows show both statuses.
- Do not touch the typed confirms.

**6. Leads.**
- Stage `StatusBadge`; add the stages to the map.
- Empty Follow-up and Notes cells show a muted "—".
- Keep one count only; report the removed one as a duplicate.
- "Overdue only" becomes a labelled chip inside `FilterBar`, counted in `activeCount`.
- The phone meta line shows the source.
- Keep: the pipeline and table layout.

**23. Contact submissions.**
- Show only the columns the payload already has.
- If the received date is in the payload, add it with `formatDateTime`.
  - Sort newest first on the client only if the API returns the full list in one call.
  - Otherwise list the sort as *needs backend*. If the date is missing, that is *needs backend* too.
- A row click opens the detail; keep the explicit View action.

**24. System activity.**
- Filters on one line at 1440, with plain labels.
- `Pagination look="admin"`.
- An empty About cell shows "—".
- The "No" column stays.
- Fix the 44px hit areas: 114 of 117 targets were under 44px before.

**22. Storage.**
- Stat cards.
- Two-letter avatars.
- The usage bar is coloured by status. The status badge shows only when the status is not normal.
- Usage reads "220.2 KB of 5 GB", and "<0.1%" when the percent rounds to 0 but is above 0.

**19. Billing.**
- Stat cards.
- Amount uses `formatMoney`, `numeric`, `align: 'end'`, with a separate `IconButton` "Edit amount".
- Shared date format.
- Emails truncate at the end, with the full value in `title`.
- Phone rows show a status badge and the date.
- Remove "N payments" only if it equals the sum of the stat cards in every state. Report the decision either way.

### Details

**5. Patient detail.**
- One back path, the breadcrumb.
- "Edit" goes in the section header.
- "View therapist" becomes a `secondary` link button.
- The account toggle gets a label and a `ConfirmModal` with `impact`.
- One date format per field type.
- Follow the Therapist Details pattern.

**18. Plan details.**
- Delete becomes `danger-outline`, separate from Edit. When disabled, its reason shows as visible text.
- A labelled "View" on each subscription row.
- Full email on subscription rows.

**9. Exercise details.**
- Delete becomes `danger-outline` with a confirm naming the exercise.
- The attachment remove button is labelled "Remove attachment <name>" and has a confirm.
- Session usage reads as one plain sentence.

### Content

**7. Templates.**
- The whole card is the link: one link element, nothing nested inside it.
- "Edit" becomes an `IconButton` "Edit <name>", outside the card link.
- The meta sits in one aligned row.

**8. Exercises.**
- Stat cards.
- Every card action has a label.
- Names wrap to two lines with an end clamp.
- Plain subtitle: "The exercise library therapists use in their plans."
- A no-image placeholder.
- The footer is pinned to the bottom of the card.
- Fix the 44px hit areas: 105 of 108 targets were under 44px before.
- Keep the header menu label.

**11. Blog posts.**
- The language badge sits before the title.
- "Updated" uses `formatRelativeOrDate`.
- Phone rows get a status pill.
- Placeholders read "All statuses" and "All categories".

**12. Blog form.**
- "Delete this post" becomes `danger-outline` at the very end, with a confirm naming the post.
- Every generic "Confirm" becomes action-named.
- Find out why the SEO counters read 0. Fix it on the client, or list it as *needs backend*, and report which.
- Fix the copy that mentions an "inline images card".
- "More Options" becomes "More options".
- Keep: the R2 images and the publish rules.

**13. Blog categories.**
- "Active" becomes a `StatusBadge`; activate and deactivate go in the menu.
- Up and down `IconButton`s labelled "Move <name> up" / "Move <name> down", disabled at the ends.
- Align the Order header.

### Numbers

**1. Dashboard.**
- Grid with no holes.
- "Users online" gets a designed connecting state, and "View" becomes the card link.
- Revenue shows its period.
- Needs attention: muted at 0, coloured above 0, using the map words.
- Recent activity: one line per event with actor and type badge; remove the repeated subtitle.
- Quick actions: a compact row under Needs attention.
- On phones, Needs attention comes before the metrics. Order only.

**14. Analytics.**
- Tabs at the shared size, scrollable on phones.
- Every delta names its period.
- The refresh note goes in an info tooltip; "Compare with previous" gets a label.
- Six cards as 3×2, in one style.
- WhatsApp failures shown as their own value.
- `TableFrame` tables become `DataTable appearance="admin"`.

**15. AI usage.**
- Check that the period control is English.
- Show the range as text.
- When there is no data at all, one `EmptyState`, with the zeros in a compact row above it.
- Plain copy.

**16. AI brief limits and Company expenses.**
- One count in sentence case.
- A compact `EmptyState`.
- Date range: stacked at 375, one line at 768.

**17. Subscription plans.**
- Neutral card border; highlight only the plan the data marks.
- "Current" and "Active" each mean one thing.
- "View mode" becomes "Plan preview".
- The comparison table follows the table rules, with "Included" / "Not included" text.
- A plain add-ons empty state.
- Trace "$360 for 1 month": fix the client label, or list it as *needs backend*. Never change a stored price.

### Risky pages

**10. Library import.**
- One "Import" card.
- A "Danger zone" card at the bottom holds Delete by name, Wipe all and Wipe matching. Use `danger-outline`, `requireText` (for example "WIPE") and `impact` with the count.
- Plain subtitle.
- Fix the overlap and the clipped select at 768.
- Never run these actions.

**21. System errors.**
- A type badge from `errorTypeStatus`.
- The list shows only the message; the JSON goes in the detail.
- Shared date-time format.
- "Clear all errors" goes under "More actions", with a typed confirm and the count.
- Phone rows become stacked cards.
- Every icon button is labelled.

**20. Whish Pay.**
- Configuration becomes a two-column definition list, with copy buttons on the URLs.
- "Pay $1 (test)" becomes `secondary`, and its confirm says it is a live charge. Never click the confirm.
- Plain labels such as "Website URL"; keep every value.

**27. Seeds.**
- `secondary` buttons, each with a confirm that says what will be created.
- Show the description only inside the confirm. The password text goes in *needs backend* (Q1).
- An environment banner, if the data has the environment; otherwise *needs backend*.
- "Idempotent" becomes "Safe to run more than once".
- Never run a seed.

**25. Notifications.**
- An admin variant in English with admin tokens.
- Fix axe `nested-interactive`: never a button inside a link.
- Danger tint only on expired items.
- Physio must not change: add an opt-in prop to `pages/shared/NotificationsPage.tsx`, or wrap it.

**26. Settings.**
- Page title at the shared size.
- Each section is a card with its own label-sized Save, disabled until that section changes.
- Every toggle has a label and a one-line consequence.
- Maintenance mode gets its own card.
- On phones, the section nav becomes a select.
- The Profile phone input gets a visible label.

**New: WhatsApp messages page** (added after the recon). Apply the same building blocks and rules.

## 7. Copy pass (Part D)

- Replace each developer sentence from recon §6.1 T8 with one plain sentence.
- Buttons say what happens.
- Sentence case everywhere. No emojis.
- List every changed string, old and new.

## 8. Tests

- Recon §8 lists the assertions that pin copy.
- Update an assertion only where the change is deliberate. Note each one: file, old, new.

**Known failures that are not yours.** Do not fix them, and do not let the count grow:
- four `tsc` errors: `lib/api/physio/exercises.ts` (2), `lib/booking/mobile.test.ts`, `pages/physio/settings/LocationFormModal.tsx`;
- `lib/i18n/messages.test.ts`, on the `booking` group.

These may already be fixed by later commits. Check the current state.

## 9. Environment

- **Dev server:** `http://localhost:8080`, built assets.
- **i18n export:** `"/mnt/c/Program Files/Docker/Docker/resources/bin/docker.exe" exec myproject-app-1 php artisan i18n:export`. You may run it so your tests see new keys. It is safe to run at the same time as other agents; if a key still seems missing, run it again.
- **Build:** `npx vite build` on the host. Never `npm run build`.

---

## Multi-agent ownership (added for parallel execution)

Seven coding agents run at once. Each owns the files listed below and edits nothing else. If you need a change in a file you do not own, work around it in your own files, or describe it under "Needs from another group" in your report. Do not edit that file.

| Group | Owns |
|---|---|
| G0 Shell and shared | `resources/js/spa/components/**`, `resources/js/spa/styles/**`, `resources/js/spa/shells/**` (not `shells/physio/**`), `resources/js/spa/lib/admin/**`. Items 29, 28 (shared dialog parts: `FormModal` and `ConfirmModal` admin defaults through opt-in props and `admin.css`), and the T1/T3/T6 support in shared `DataTable`/`PageHeader` |
| G1 Lists A | `pages/admin/Admins*`, `Therapists*`, `TherapistCreateModal*`, `TherapistAccountFields*`, `TherapistPlanFields*`, `Patients*`, `Leads*` (and any leads pipeline files under `pages/admin`). Items 2, 3, 4, 6, plus the item-28 field fixes in those dialogs |
| G2 Lists B | `pages/admin/ContactSubmissions*`, `SystemActivity*`, `Storage*`, `Billing*`, and the new WhatsApp messages page files. Items 23, 24, 22, 19, and WhatsApp messages |
| G3 Details and content A | `pages/admin/PatientDetail*`, `ExerciseDetails*`, `Exercises*`, `Templates*`, `pages/shared/exercises/**`, `pages/shared/templates/**`. Items 5, 9, 8, 7 |
| G4 Content B and Dashboard | `pages/admin/BlogPosts*`, `BlogPostForm*`, `BlogMarkdownEditor*`, `BlogCategories*`, `BlogCategoryForm*`, `Dashboard*`. Items 11, 12, 13, 1 |
| G5 Numbers | `pages/admin/Analytics*`, `analyticsFormat*`, `analyticsCharts*`, `AiUsage*`, `CaseBriefLimits*`, `CompanyExpenses*`, `SubscriptionPlans*`, `PlanDetails*`, `PlanFormFields*`. Items 14, 15, 16, 17, 18 |
| G6 Risky | `pages/admin/ExerciseLibraryImport*`, `SystemErrors*`, `WhishPay*`, `Seeds*`, `SystemSettings*`, `BroadcastModal*`, `pages/shared/NotificationsPage*` (and any admin notifications wrapper). Items 10, 21, 20, 27, 25, 26 |

**Shared rules for every group:**
- **Lang files:** every group appends keys to `lang/en/admin.php` and `lang/ar/admin.php`. Add each key inside your own page's group. Re-read the file right before each edit, because another agent may have just changed it. Never rewrite or reorder other groups. Run `php -l` on the file after editing, in the container: `docker.exe exec myproject-app-1 php -l lang/en/admin.php`.
- **Status map:** `lib/admin/statusTone.ts` belongs to G0. Page groups that need a new status write it under "Needs from another group"; until it lands, they use the nearest existing status key.
- **No builds or screenshots in G0 to G6.** No `npx vite build` and no Playwright. The verification phase does those after all groups finish. Use `npx tsc --noEmit`, `npx oxlint <your files>` and your page tests.
- **Report file:** each group writes `docs/najdi/audits/admin-ui-ux-phase2/<group>.md` (for example `G1-lists-a.md`). It contains:
  - files changed, one line each;
  - a parity table per page;
  - relabels (old and new);
  - removed duplicates with the reason;
  - test changes (file, assertion, old, new);
  - *needs backend*;
  - needs from another group;
  - skipped items with the reason;
  - the final `tsc` and test results for your files.
