# V3 final verification: admin UI polish

Build: `i18n:export` + `npx vite build` OK, /login 200, admin cookie still valid. Screens: `docs/najdi/audits/admin-ui-ux-screens/after/` (305 shots incl. a re-shoot of Billing and Storage after the last fix, 0 failures). Widths 375, 768, 1024, 1440; EN on every page, state and dialog; ar-cookie pass at 375 and 1440 (still renders English/LTR, the admin panel is locked to en/ltr). Axe now runs at all four widths (script change only; non-GET block kept). Capture script also records `pseudo44` (see 3c).

## Step 0: scope fix (done)
- `phone_country_code` removed from `lang/{en,ar}/kit.php`; `git status` shows neither file changed.
- `PhoneCountryInput`: new opt-in prop `countryCodeLabel?: string`. Absent, it passes `label={undefined}` down to `FlagSearchableSelect`/`SearchableSelect` (`ariaLabel` undefined, no attribute rendered), the same output as HEAD. The label chain on those two components is opt-in and unchanged by default.
- `admin.ui.country_code` = "Country code" added to both admin lang files; passed from all 9 admin usages (Admins, Patients x2, PatientDetail x3, LeadForm, SystemSettings, TherapistAccountFields). Physio usages untouched.
- tsc 4 known errors only; 359 tests in PhoneCountryInput + pages/admin pass; `php -l` clean.

## Fixes made in V3 (inside the rules)
1. Focus return after a dialog closes was still failing on all 4 pages (FX1 fixed only menu triggers). Cause: Radix restores focus to a `Dialog.Trigger` only; these modals are state-opened. Fix: new `components/common/modal/useRestoreFocus.ts`, used by `FormModal` and `ConfirmModal` through `onCloseAutoFocus`, with opt-in prop `restoreFocus` (default: on only when `document.documentElement.dataset.portal === 'admin'`). Physio and Patient behave as before. Keyboard check now: focus returns to "Add therapist", "Edit therapist", "Add lead", "Import range". Modal tests 25 pass.
2. Billing and Storage row actions lacked `appearance="admin"` (32px buttons, no 44px hit area). Added; both pages now report 22 and 17 hit-area-44 targets at 375. Tests 15 pass.

## Step 2: keyboard (5 pages, 1440)
- Skip link: first Tab stop on every page ("Skip to content"), visible ring, moves focus to main. Pass.
- Focus rings: 0 stops without a ring on all 5 pages (V1a: 5).
- Row menu: Escape closes and focus returns to trigger. Pass.
- Dialog: opens, focus trapped, Escape closes, focus returns to the opener. Pass after fix 1 (V1a: fail).
- Sidebar toggle: 36x36 with a pseudo-element hit area of -4px inset (44x44) at 768 and 1440. Confirmed 36, not 28. (At 375 the sidebar trigger selector is absent; the mobile header toggle was not measured separately.)

## Step 3: metrics (after vs before / V1a)
| Check | Result |
|---|---|
| Arabic text, EN pass | 0 on all pages except WhatsApp messages (4 hits, clinic address data, excluded) |
| Arabic text, ar pass | same: only WhatsApp 1440. Before: 62 of 62 pages had hits |
| Raw keys | 0 real. 4 to 6 regex false positives on System activity (backup filename `theralink-backup-...sql.gz.gpg`) |
| Unnamed controls | 0 at all widths, all pages and dialogs (V1a: 16 pages at 768, 5 dialogs at 375) |
| Axe (wcag2a/2aa, 144 page-states, 375/768/1024/1440, EN+ar) | 0 violations, 0 color-contrast (V1a: 1 serious) |
| Page-level horizontal scroll | none at any width |
| Console errors | only blocked-write 409s from the capture's non-GET block. Settings notifications 500 and CSP refusal are gone (it was the build window) |

### 3c. Targets under 44 at 375 (bounding box), split
Bounding-box `sub44` total 619 across 32 pages; of them 405 are 36px/32px IconButtons whose `::after` hit area is 44x44 (measured from computed pseudo-element insets), leaving 214 real sub-44 targets. The skip link (137x37, off-screen until focused) is counted once per page by the metric and is an artifact.

| Page | sub44 (bbox) | of which pseudo 44 | real | V1a / before |
|---|---|---|---|---|
| dashboard | 6 | 0 | 6 | 6 / 2 |
| admins | 8 | 6 | 2 | 8 / 8 |
| therapists | 23 | 20 | 3 | 23 / 30 |
| therapist-details | 4 | 2 | 2 | 8 / 9 |
| patients | 53 | 50 | 3 | 53 / 59 |
| patient-detail | 6 | 1 | 5 | 6 / 7 |
| leads | 22 | 18 | 4 | 77 / 28 |
| templates | 5 | 3 | 2 | 5 / 5 |
| exercises | 101 | 97 | 4 | 101 / 105 |
| exercise-details | 8 | 1 | 7 | 8 / 9 |
| library-import | 8 | 0 | 8 | 8 / 11 |
| blog-posts | 24 | 20 | 4 | 24 / 28 |
| blog-create / blog-edit | 27 / 30 | 1 / 1 | 26 / 29 | same |
| blog-categories | 15 | 12 | 3 | 15 / 15 |
| analytics | 8 | 0 | 8 | 13 / 15 |
| ai-usage | 1 | 0 | 1 | 1 / 7 |
| ai-brief-limits | 4 | 0 | 4 | 4 / 5 |
| subscription-plans | 9 | 0 | 9 | 9 / 11 |
| plans-view-mode | 4 | 0 | 4 | 4 / 5 |
| plan-details | 3 | 0 | 3 | 10 / 8 |
| billing | 24 | 22 | 2 | 24 / 27 |
| whish-pay | 7 | 4 | 3 | 7 / 3 |
| company-expenses | 4 | 0 | 4 | 4 / 10 |
| system-errors | 42 | 40 | 2 | 42 / 45 |
| storage | 19 | 17 | 2 | 19 / 19 |
| contact-submissions | 9 | 6 | 3 | 9 / 15 |
| system-activity | 102 | 100 | 2 | 102 / 114 |
| notifications | 4 | 0 | 4 | 4 / 15 |
| settings | 7 | 4 | 3 | 7 / 6 |
| seeds | 4 | 0 | 4 | 4 / 4 |
| whatsapp-messages (excluded) | 28 | 19 | 9 | 27 / - |

(Billing and Storage rows are from the re-shoot after fix 2; the "V1a" column for those is pre-fix.) Remaining real targets are 36px default Buttons (header actions, filter buttons, radio chips, "Edit"/"View" 32px in plan cards), the 42px search input, and small text links (breadcrumbs 20px). These are on the 32/36 scale the plan allows; none is a row action.

### 3d. 768 clipping
V1a's 7 clipped pages (admins, blog-posts, leads, patients, system-activity, system-errors, therapists) no longer have an inner scroll container or truncated column at 768: `DataTable` admin defaults to the card list below 1024. Remaining at 768: Analytics Therapists tab table 647 over 636 (11px, inside its own scroll frame, focusable and named) and WhatsApp (excluded). Analytics Usage tab reports `main` scrollWidth 1191 but the full-page screenshot shows nothing clipped (heatmap internals).
At 1024 (not in the criterion), tables still scroll inside their frame on blog-categories, blog-posts, leads, patients, system-activity, system-errors, therapists (same set as V1a).

## ui-review: V1a must-fix (8)
1. System errors 375: fixed (titles break, eye and kebab visible).
2. Plan details 375: fixed (Edit/Delete row under the full-width title and description).
3. Leads 375/768: fixed (card list with name, source, contact, stage badge, checkbox).
4. Dashboard 375: fixed (Needs attention single column, no clipped badges).
5. System activity: fixed (no squeezed column; message wraps; card list at 768).
6. 768 clipping: fixed (see 3d).
7. Axe scrollable-region: fixed (0 axe violations).
8. Unnamed controls: fixed (0).
All 8 resolved.

## ui-review: V1a should-fix (19)
1. More tab fill: fixed (stacked muted item, primary only when active).
2. Targets under 44: fixed for row actions via the 44px pseudo hit area; Billing/Storage fixed in V3. Open: 214 real (see table), mostly 36px buttons.
3. Button heights off scale: partly. Sidebar toggle 36, tabs 36, SectionNav 44 done. Open: Settings 48px buttons at 1440 and the 16 to 24px inline icon buttons (copy buttons) not touched.
4. Primary action position: fixed (Add therapist in header; Exercises kebab now beside Add exercise, though the kebab sits left of the primary button).
5. Subtitle ellipsis: fixed at 375 (two lines). At 768 the Blog posts subtitle still truncates ("once they are publis...").
6. Casing: fixed (nav relabels via `adminNavLabel`, "Submissions").
7. Date formats: not re-audited in detail. Date-times still read "Nov 4, 2026 · 2:18 PM" on Therapist details and "Nov 21, 2026, 11:02 PM" on errors (comma vs dot). Open, minor.
8. Stat cards: fixed for AI usage (6 cards) and Needs attention. Open: Dashboard "Active subscriptions" card still taller than its pair at 375.
9. Badge/chip styles: fixed on Exercises (two styles).
10. Card grid holes: fixed (Plans one column at 375, column count by card count).
11. Therapist details 375 header: still open. Avatar sits left of the contact lines, below the name; name indented.
12. Exercises placeholders: not seen in the first 48 tiles at 375 (images present); placeholder component exists. No 7000px check done.
13. Storage status: fixed (badge in Usage cell when near/at limit).
14. Duplicate CTAs in empty states: not re-checked page by page (not visible in sampled shots).
15. Blog create 375: still open (Markdown toolbar bare text in 3 rows, native "Choose File" input, Publish card mid-page).
16. Patients email wrap: fixed (single truncated lines).
17. Analytics tab strip scroll hint and System activity filter selects: open. System activity still shows three full-width native-style selects at 375/768.
18. Exercise details 375: still open (description column about 120px beside Edit/Delete, wraps to 5 lines).
19. Settings notifications 500/CSP: resolved, environmental.
Result: 19 items: 12 resolved, 7 open or partial (3 partly, 11, 15, 17, 18 open).

## Step 4: Physio and Patient parity
Harness: `parity/tools/shots.mjs` (extended with physio Settings profile, practice and security fixtures; settings page covers PhoneCountryInput, SectionNav rail and the 375 MobileNav "More" bar). Fresh builds from `git archive HEAD` (before) and the working tree via `git ls-files -co` (after), both without `docs/`. 16 screens x 375/1440 x en/ar = 64 PNGs per run; runs: before, before-rerun, after, after-rerun, and after2 (after the V3 modal change).
- Before vs after: 6 differing screens, all 2 to 90 px noise (patient case chart 375 en/ar; physio dashboard 1440 ar 6 px; physio exercises 1440 ar 3 px; physio exercises-new and patients-add 1440 en 2 px logo antialiasing). Each appears identically between two runs of the same build.
- Patient notifications 1440 ar: 65,607 px between the two before runs (before vs before-rerun), not between before and after.
- after2 vs before: physio dashboard (4 shots) differ by 500 to 1200 px in the date line only ("SATURDAY, NOVEMBER 21" vs "SUNDAY, NOVEMBER 22"): the run crossed midnight; clock-driven, not code.
- Settings (profile, practice, security), patients-add (PhoneCountryInput), mobile nav at 375: pixel-identical.
- Real diffs: none. Nothing to fix.
- Note: the working tree includes the user's Physio reminders work; it affects no shot here (not a shot page).

## Step 5: checks
- `npx tsc --noEmit`: 4 errors, all known (physio/exercises.ts x2, booking/mobile.test.ts, LocationFormModal.tsx).
- `npx oxlint resources/js/spa`: 8 errors (same 8 as V2: withNodes, ProfileScreen x3, LocationFormModal, FlagSelect, usePatientSidebar, PatientBookingModal), 146 warnings (V2: 140).
- `npm run test:spa`: 4 files failed, 10 tests failed, 2164 passed (2174). The 10: messages.test (booking, known), AppointmentsPage x7, IncomeStatementPage x1, physio Patients x1. The 9 physio ones also fail identically on the HEAD tree (checked in the HEAD copy), so they are not ours.
- `php -l lang/en/admin.php`, `lang/ar/admin.php`: no syntax errors.
- Guard filter: 9 failed, 19 passed. None is ours: ComponentKitGuard (Button.tsx, Ltr.tsx, untouched), DataDisplay/Token guard (`[color-mix(` in DataTable.tsx, line exists at HEAD), DesignSystemContract x4 (booking screens, BookingLayout, PatientProfilePage, TemplatesPage `@container`/`contents` present at HEAD, TherapistDetails.tsx and sub-panels unmodified), PageMarkupRatchet (classless_divs 9 vs 7: same 9 at HEAD, per-file count identical; variant ternaries unchanged), UiDebt (booking prefixes). Admin entries in "pages only layout classes" fell from about 122 (V2) to 16, all in unmodified therapistDetails files.
- Pest twice (`--parallel --processes=4 --exclude-testsuite=Browser`, no other suite running, no vite build during): run 1 and run 2 both 21 failed, 35 skipped, 5843 passed (33570 assertions); identical failure lists. Same as V2. The 21: 9 guard tests above, TranslationSourceGuardTest (known `kit.save` in SubjectiveInfoPage), ErrorPagesBuildTest x2 (+ prerender), LoginSpaTest, PhysioAssignedTemplates, PhysioSessionExercises x2, PhysioSettings, BookingOtpDelivery: none involves admin files or lang keys.
- Scope: `git status`: everything is under `resources/js/`, `lang/{en,ar}/admin.php`, `docs/najdi/`, plus the Physio reminders files. `lang/*/kit.php` unchanged. No change in `pages/physio/**` or `shells/physio/**` except the reminders item below.

User-requested Physio reminders parity (separate): `pages/physio/RemindersPage.tsx`, `pages/physio/RemindersPage.test.tsx` (new), `components/physio/` (new), `styles/reminders-skin.css` (new), `styles/physio.css` (one `@import './reminders-skin.css'` line), `resources/lang-parts/{en,ar}/physio/reminders.php`, plus docs `physio-reminders-main-parity.md` and `physio-reminders-screens/`.

## Still open, ranked
1. Blog create 375 (V1a #15): bare Markdown toolbar, native file input, Publish mid-page. Needs a design pass, more than 15 minutes.
2. Therapist details 375 header (V1a #11) and Exercise details 375 header (V1a #18): avatar/name alignment, narrow description beside Edit/Delete.
3. 214 real sub-44 targets at 375 (36px buttons, 32px plan-card buttons, 42px search inputs, text links). Fix would be a 44px mobile min-height on admin Button/Input via admin.css; touches every page, left for a decision.
4. System activity filters are three full-width native-looking selects; Analytics tab strip has no scroll hint (V1a #17).
5. At 1024 tables still scroll inside a frame on 7 pages.
6. Date-time format mix (V1a #7); Blog posts subtitle truncates at 768; Settings 48px buttons at 1440; Dashboard Active subscriptions card height; Exercises kebab left of the primary button.
7. Lint warnings 146 vs 140 at V2 (ARIA-role preferences in new admin files); one new count is not attributed.
8. Not verified: mobile header sidebar toggle height at 375; empty/loading/error states in the parity harness; patient white/dark themes; ar-cookie pass is English because the admin panel is forced to en/ltr.
