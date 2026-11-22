# V1a verification: admin UI polish (after build)

Build: `i18n:export` then `npx vite build` OK, /login 200. Capture: `admin-uiux-capture.mjs` (phases A_en, A_ar, B, C, plus new phase T), output `docs/najdi/audits/admin-ui-ux-screens/after/` (jpg, plus `_metrics.json`, `_keyboard.json`). 233 English entries (32 pages x 4 widths 375/768/1024/1440, Therapist Details 4 tabs x 4 widths, Analytics tabs, Settings sections, row menu, More sheet, 14 dialogs x 2 widths), 64 Arabic entries (32 pages x 375/1440), 0 capture failures. Script changes (script only, non-GET block kept): OUT defaults to `after`, width 1024 added, axe now at 375 and 1440, whatsapp-messages added, therapist-details `&tab=` phase T, Arabic-context document rewrite. Keyboard script: `/home/user/playwright-verify/admin-uiux-keyboard.mjs`.

Screenshot base path for everything below: `/home/user/myproject/docs/najdi/audits/admin-ui-ux-screens/after/` (`NAME-WIDTH.jpg`).

Important environment finding: the admin panel is now forced to English/LTR. `ApplyLocaleFromCookie` returns the default locale for admins, and the admin boot script sets `locale:"en",dir:"ltr"` on the client (`c==="admin"&&(s.spa={...,locale:"en",dir:"ltr"}`). The `tl_locale=ar` cookie therefore renders English on all 64 ar-pass entries (`lang=en`, `dir=ltr`). The before capture was `ar/rtl` on 62 pages, so it predates that change. Arabic admin UI cannot be reached any more, so (a) is trivially 0.

## Excluded by user: kept as in main
`/admin-dashboard/whatsapp-messages` (images `whatsapp-messages-{375,768,1024,1440}.jpg`). No ui-review findings. Objective checks only:
- Arabic: 4 hits at 1440 (clinic address strings in the table, data not UI copy; element `td>span.flex>span.text-xs`). 0 at 375 in ar pass.
- Raw keys: 0.
- Axe 1440 and 375: 0 violations.

## 1. ui-review (ranked)

Screenshots used: all `NAME-375/768/1440.jpg` for the 31 pages other than WhatsApp, `dialog--*`, `therapists--row-menu-*`, `mobile-nav--more-sheet-375.jpg`, `therapist-details--q-*`.

### Must-fix (8)
1. System errors, 375 (`system-errors-375.jpg`): rows overflow the card. Titles and meta are cut at the right edge and the 36px View and More-actions buttons render off-screen, so the row has no reachable action. Fix: let the row content `min-w-0` with `break-words` (or `truncate` on title), wrap the meta line, and keep actions in a fixed right column as Therapists does.
2. Plan details, 375 (`plan-details-375.jpg`): header collapses. Edit and Delete overlap the title ("Basi") and the description is squeezed into a 100px column. Fix: stack the header at phone width (title and description full width, Edit/Delete in a row below), as Therapist Details does.
3. Leads, 375 and 768 (`leads-375.jpg`, `leads-768.jpg`): phone shows the desktop table. Contact is truncated ("Conta"), Status and Follow-up are off-screen, so phone rows show no status. At 768 the Status select reads "Not conta" and Follow-up/Actions are clipped. Fix: use the card list used by Patients/Therapists below 1024 (name, contact, status badge), and drop the select-plus-badge duplicate in the row (keep the badge, move the select to the edit dialog or the row menu).
4. Dashboard, 375 (`dashboard-375.jpg`): Needs attention cards are two columns too narrow. Badges clip ("Expirec", "Pending a"), body copy clips ("compl"). Fix: single column for Needs attention below 640px, or move the badge under the title.
5. System activity, 768 to 1440 (`system-activity-1440.jpg`, `-768.jpg`): last column squeezed to about 20px ("Abc", "Adr", "Phy"), table scroll width 1298 over 1134 at 1440. "What happened" truncates at 768. Fix: give the actor-detail column a min width (or hide it under 1280), allow the message to wrap to two lines.
6. Clipping at 768 (acceptance criterion "nothing clipped"): tables lose columns or cut values. Therapists loses Subscription and Account (`therapists-768.jpg`), Admins "Sep 12, 20" (`admins-768.jpg`), Blog posts "Oct 17" and header "Upda" (`blog-posts-768.jpg`), Patients Case/Account hidden (`patients-768.jpg`), System errors URL cut and Message missing. Pages with an inner scroll container at 768: admins, blog-posts, leads, patients, system-activity, system-errors, therapists. Fix: hide low-value columns by breakpoint (`hidden lg:table-cell`) and keep status visible, or use the card list up to 1023px.
7. Axe (`subscription-plans-375.jpg`): `scrollable-region-focusable` (serious) on the comparison table `.overflow-x-auto`. Fix: `tabIndex={0}`, `role="region"` and an `aria-label` on that wrapper (apply in shared table wrapper so Leads and Analytics get it too).
8. Unnamed controls: at 768 the sidebar-rail account link (`div.mt-auto > a`, 40x40) has no name on 16 pages; at 375 the phone-code input has no name in 5 dialogs (`dialog--add-lead-375.jpg`, `add-therapist`, `edit-therapist`, `add-patient`, `create-admin`; add-lead also has 2 unnamed `input.sr-only`). Fix: `aria-label={t(...)}` on the avatar link and the country-code control.

### Should-fix (19)
1. Mobile bottom nav: "More" is filled blue on every page under More (Templates, Library import, Analytics, Billing, Settings, Seeds, ...). It reads as a primary CTA beside the page's own button. Fix: use the same active treatment as Dashboard/Admins (tinted text and icon).
2. Targets under 44 at 375 (see table 3). Row actions are 36x36 on every mobile list. Leads regressed 28 to 77, Dashboard 2 to 6, Whish Pay 3 to 7, Plan details 8 to 10. Fix: `size-11` hit area (or 44px min via padding) on row eye, pencil and kebab in the shared List row at phone width.
3. Button heights off the 32/36/44 scale: 28px on every page at 1440 (one control, likely the header sidebar toggle or locale), 29px tab-like buttons (Therapist Details, Analytics), 18 to 24px icon buttons (Leads 19 at 20px, Settings 4 at 18px), 41/57px on Blog create, 48px x7 on Settings 1440. Danger buttons are outline outside confirms everywhere (Delete on Exercise details, Delete by name, Wipe all, error Delete): pass.
4. Primary action position. Admins, Patients, Leads, Templates, Blog posts, Plans keep it top right (1440) and under the title (375). Therapists puts "Add therapist" in the filter row (`therapists-768.jpg`, `-1440.jpg`) and Exercises shows an orphan kebab under the full-width "Add exercise" at 375 (`exercises-375.jpg`). Fix: move Add therapist into PageHeader actions; put the kebab beside the primary button.
5. Subtitle ellipsis at 375 ("...once t...", "...appear as filters on t..."): Blog posts, Blog categories, Billing, Whish Pay, Notifications, Settings, Seeds, Contact submissions, System activity. Fix: let the subtitle wrap (remove `truncate`).
6. Casing and naming: sentence case is broken in nav and titles: "AI Usage", "AI Brief Limits", "Whish Pay", "Contact Submissions", "System Activity", "Subscription Plans", "Blog Posts", "Blog Categories", "Library Import" style items in the sidebar; stat label "submissions" is lowercase (`contact-submissions-375.jpg`); sidebar "Errors" vs page "System errors". Fix: "AI usage", "AI brief limits", "Subscription plans", etc., "Submissions".
7. Date formats: Therapist Details "Nov 4, 2026 · 2:18 PM", Plan details "Oct 3, 2026, 1:20 PM", Exercise details "Oct 31, 2026 · 22:32" (24h), Errors "Nov 21, 2026, 10:33 PM", Billing "Sep 12, 2026". Pick "MMM d, yyyy · h:mm a" for date-times and "MMM d, yyyy" for dates; remove the 24h one.
8. Stat card styles: Dashboard has two (Needs attention vs Key metrics), AI Usage uses an inline text row instead of cards (`ai-usage-375.jpg`), Contact submissions one full-width card, Dashboard 768 "Active subscriptions" card is a tall empty block next to a 4-line card. Fix: one AdminStatCard for all; AI Usage summary as 6 stat cards; single stat can stay but at half width.
9. Badges and chips: Exercises mixes four chip styles (Active/Default plain, difficulty blue, body part grey, muscle outlined) (`exercises-1440.jpg`); Blog "EN" chip above every title; Templates "Default" grey vs status green. Fix: one StatusBadge for state, plain text for taxonomy.
10. Holes in card grids: Subscription plans at 768 is 2+1 with the third card alone (`subscription-plans-768.jpg`); Templates 768 same with uneven heights. Fix: 3 columns from 768 or `auto-fit minmax(240px,1fr)`; `h-full` on cards.
11. Therapist Details 375 header (`therapist-details-375.jpg`): avatar sits below and left of the name block, and the name is indented 56px with no avatar beside it. Fix: avatar and name on the same row (flex, items-center).
12. Exercises: about 20 of 114 tiles show a blank grey image block (`exercises-375.jpg`, `-1440.jpg`), and 375 is a 7000px page. Fix: icon placeholder (as the Templates icon tile), page size 24 on phone.
13. Storage: Status column is "—" on every row at 768 and 1440 and 375 rows show no status (`storage-1440.jpg`). Fix: Normal / Near limit / At limit badge from the same 80/95 thresholds as the stat cards.
14. Duplicate CTAs: AI Brief Limits and Company expenses empty states repeat the header button on the same screen (`ai-brief-limits-1440.jpg`, `company-expenses-1440.jpg`). Fix: keep one.
15. Blog create 375 (`blog-create-375.jpg`): Markdown toolbar renders as bare text in 3 wrapped rows with no button chrome; native "Choose File" input; the "Before you publish" list shows radio-like circles; "Save draft" is at the very bottom, Publish is a disabled button in a mid-page card. Fix: icon-button toolbar in one scrolling row, styled file field, check icons, sticky save bar.
16. Patients 375: emails wrap mid-token ("demo-analytics-" / "2@example.com") (`patients-375.jpg`). Fix: `break-all` off, `truncate` on the email line.
17. Analytics 375 (`analytics-375.jpg`): the tab strip is cut after "Growth & engagement" with no scroll hint; System activity filter selects are three full-width native-style selects unlike other filters (`system-activity-768.jpg`). Fix: fade edge or 2-row wrap; use the shared FilterSelect.
18. Exercise details 375 (`exercise-details-375.jpg`): description column is about 120px beside Edit/Delete and wraps to 4 lines. Fix: stack actions under the description at phone width.
19. Settings notifications at 1440 triggers a 500 and a CSP inline-script refusal in the console (`settings--notifications-1440.jpg`); the page itself renders. Not a layout problem, but worth a look from the Settings owner.

Passing checks: stat grids have no holes except where noted (item 10, 8); danger buttons outline outside confirms; phone rows show status on Therapists, Patients, Billing, Blog, Categories and Contact submissions (Leads fails, must-fix 3; Storage fails, item 13); copy is plain apart from item 6.

## 2. Measurements

### (a) Arabic letters or Arabic-Indic digits, ar pass (375 and 1440)
Hits: 4, all on `whatsapp-messages@1440` (excluded page, data strings). All other 63 entries: 0, including aria-label, title and placeholder. Caveat above: ar pass renders English because the admin panel is forced to en/ltr. Before: 62 of 62 pages had hits.

### (b) Raw key pattern hits
0 real. 6 regex false positives, all on System activity: the backup filename `theralink-backup-YYYY-MM-DD.sql.gz.gpg` (en 375/768/1024/1440, ar 375/1440).

### (c) Sub-44 targets and unnamed controls at 375 (before to after)
| Page | sub44 | unnamed |
|---|---|---|
| dashboard | 2 to 6 | 0 |
| admins | 8 to 8 | 0 |
| therapists | 30 to 23 | 0 |
| therapist-details | 9 to 8 | 0 |
| patients | 59 to 53 | 0 |
| patient-detail | 7 to 6 | 0 |
| leads | 28 to 77 | 0 |
| templates | 5 to 5 | 0 |
| exercises | 105 to 101 | 0 |
| exercise-details | 9 to 8 | 0 |
| library-import | 11 to 8 | 0 |
| blog-posts | 28 to 24 | 0 |
| blog-create / blog-edit | 27 to 27 / 30 to 30 | 0 |
| blog-categories | 15 to 15 | 0 |
| analytics | 15 to 13 | 0 |
| ai-usage | 7 to 1 | 0 |
| ai-brief-limits | 5 to 4 | 0 |
| subscription-plans | 11 to 9 | 0 |
| plans-view-mode | 5 to 4 | 0 |
| plan-details | 8 to 10 | 0 |
| billing | 27 to 24 | 0 |
| whish-pay | 3 to 7 | 0 |
| company-expenses | 10 to 4 | 0 |
| system-errors | 45 to 42 | 0 |
| storage | 19 to 19 | 0 |
| contact-submissions | 15 to 9 | 0 |
| system-activity | 114 to 102 | 0 |
| whatsapp-messages (new) | 27 | 0 |
| notifications | 15 to 4 | 0 |
| settings | 6 to 7 | 0 |
| seeds | 4 to 4 | 0 |

System Activity: 102 still under 44 (about 100 row View buttons at 36x36, search 42px). Exercises: 101 still under 44 (View and Edit per tile at 36x36, Add exercise 343x36, search 42px). Unnamed on pages: 0 at 375. Unnamed in dialogs at 375: phone-code input in 5 dialogs (plus 2 `input.sr-only` in Add lead). Unnamed at 768: sidebar account link on 16 pages. 1024 and 1440: 0.

### (d) Horizontal scroll
Page-level horizontal scroll: none at 375, 768, 1024, 1440 (English and Arabic). Inner scroll containers that clip content (see must-fix 6): 375 analytics tabs, leads, subscription-plans; 768 admins, blog-posts, leads, patients, system-activity, system-errors, therapists, whatsapp-messages; 1024 blog-categories, blog-posts, leads, patients, system-activity, system-errors, therapists, whatsapp-messages; 1440 system-activity, whatsapp-messages. Note System errors 375 clips inside the card with no scroll width reported (must-fix 1).

### (e) Axe, wcag2a/2aa, English, 1440 and 375
72 page-states checked (every page, Therapist Details 4 tabs, states). 1 violation: `scrollable-region-focusable`, serious, subscription-plans@375, target `.overflow-x-auto`. Color contrast: 0 pages. Not run at 768 and 1024.

### (f) Keyboard, 5 pages (1440)
Pages: Therapists, Therapist Details, Leads, Settings, Library import.
- Tab order: logical and DOM-ordered, but there is no skip link. 30 Tab presses on Settings and Library import never leave the sidebar (logo, toggle, 8 nav groups, account, sign out come first; main content is 14+ stops away). Should-fix.
- Visible focus: missing on 5 stops. Therapists: 3 `tr[link]` rows with no ring. Leads: 1 `tr[link]`. Therapist Details: the tab panel `div[tabpanel]` is focusable with no ring.
- Escape closes the row menu (Therapists, Therapist Details, Leads) and returns focus to the trigger: pass.
- Escape closes dialogs (Add therapist, Edit therapist, Add lead, Import range or Delete by name): pass, focus trapped inside: pass. Focus does not return to the opener after close on any of the four (it lands on the page body): fail, should-fix.
- Settings has no menu trigger. Not exercised.

### (g) Console errors other than blocked-write 409s
- `settings--notifications@1440`: 500 response and a CSP inline-script refusal. 1 page.
- Environmental, not app: `net::ERR_NETWORK_CHANGED` on 7 entries, `ERR_NAME_NOT_RESOLVED` on notifications@1440 (external resource).
- No other pageerror or console error in 233 English and 64 Arabic entries. (An early 404 on `?tab=` pages was a capture URL bug, fixed in phase T; clean now.)

## 3. Totals
Must-fix 8, should-fix 19 (WhatsApp messages excluded).
