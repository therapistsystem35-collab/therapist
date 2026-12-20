# Patient panel parity status (React on work/from-play vs Filament Patient panel on origin/main)

Method: `/home/user/playwright-verify/patient-parity` (README there). The React side is the built app with fixture API answers; the Filament side is a static
rebuild of origin/main's Blade and CSS. 14 screens at 390, 768, 1024 and 1440 (colored, en and ar), plus white and dark at 390 and 1440.
Screenshots, compares and `*-measure.md` live in `docs/najdi/audits/patient-panel-react-screens/<screen>/` (gitignored, temporary).
"Match" means equal document height and no `DIFF` in the computed-style tables for the colored and white themes.

## Shell fixes in this pass (`resources/js/spa/styles/patient-shell.css`)

| Item | Finding | Change |
|---|---|---|
| Nav item font-weight, background | Harness artifact. `data-pt~="nav-item"` also matches the active item, so the first React match was the active one (500, `rgba(31,129,191,.42)`) while Filament's selector takes the first inactive one (400, transparent). Inactive, hover and active were already equal to production (`data-active`, `--sidebar-accent`, font-medium when active, min-height 44px, font-size 1rem). | Harness selector for React narrowed to `[data-active="false"]`. No React change. |
| Nav item and logo line-height | Real. Production sets `text-sm` (line-height calc(1.25/.875)) and then overrides only the font-size to 1rem, so the line height is 22.857px. React inherited 24px. | `line-height: calc(1.25 / 0.875)` on `.pshell-nav` and `.pshell-brand`. |
| Sidebar height | Harness artifact. The harness measured React's outer `.pshell-sidebar` wrapper (full document height) against Filament's `.laralcn-sidebar-panel__inner` (100dvh). | React selector now `.pshell-sidebar__inner`. |
| Sidebar border | `border: 0 solid var(--sidebar-border)` top and bottom, `0 none` left and right (invisible, zero width). | Copied. |
| Page taller than the viewport | Real production behaviour, so copied. `.fi-body:has([data-patient-laralcn-shell]) .fi-layout { min-height: 100svh }` sits below the 68px LaralCN header (the shell is injected by render hooks around Filament's layout), so a short page scrolls by the header height (85px at desktop, 64px on a phone). | `.pshell-body { min-height: 100svh }`. Document heights now equal on every screen and width. |
| Global svg cap | Production `patient-panel.css`: `.fi-panel-patient svg:not(.fc-icon) { max-width: 2em; max-height: 2em }` shrinks the 2rem empty-state icon to 28px. | Same rule on `[data-portal="patient"]`. |

## Other fixes found by the review

| Screen | Difference | Fix |
|---|---|---|
| home-pending | Raw key `patient.home_page.countdown_undefineds`. The harness fixture used the old `countdown` string and not `countdownValue` and `countdownUnit`. | Fixture updated. No React bug. |
| home-guardian-notice | Banner, notices and page need Filament's `.fi-page-content` gap of 2rem. | `.pt-home-top { gap: 2rem; margin-bottom: 2rem }` (`styles/patient/home.css`). |
| case-* | Production ends `.cd-page` with the zero-height modal wrapper (one more flex gap) and `padding-bottom: 1rem`. | `padding-block: 0 1rem` and `::after` (`styles/patient/case-detail.css`). |
| case session cards | "Session N" label was blue. In production the `:is(.cd-session-card__label, .cd-session-card__detail dt)` rule has specificity (0,2,1), so the label stays `--pt-text-secondary`. | Colour override removed. |
| case-exercises-modal | Overlay is `rgba(15,23,42,.55)` with blur(4px). At <=767 the dialog is a full-height sheet (inset .75rem, .5rem at <=480, radius 1rem, footer button full width). The body does not scroll, the inner `.cd-exercises-modal-body` does (stable gutter). | `styles/patient/case-detail.css`. Computed body, padding and card widths now identical at 390 and 1440. |
| profile | Page gap 1.25rem and padding-bottom 1rem (`.pt-page` in treatment-experience.css), React had 1.75rem and 3rem. | `styles/patient/profile.css`. |
| notifications | Between 641 and 1100px the row grid is 44px / 1fr / auto / auto with the sender above the subject. From 768px the search shrinks (flex 1 1 16rem, max 24rem) so search, filter and actions share one row. Filter trigger 40x44 at all widths, action buttons 32px high on touch widths. Controls card 20px above the first section label. Select-all bar 45px (49px at <=1100). | `styles/patient/notifications.css`. |
| notifications-empty | Empty state had no icon tile. | `NotificationsPage.tsx` uses `appearance="physio"` (the production `tl-empty-state` look) for the patient panel only. |
| Arabic | Notification subject, preview and sender (DB text) lost their end punctuation to the wrong side. Blood type "O+" showed as "+O". | `dir="auto"` on the row's from, subject and preview (`NotificationRow.tsx`). Option text wrapped in an LTR isolate (`ProfileScreen.tsx`). |

## Per screen and width

Colored theme, 390 / 768 / 1024 / 1440, English against Filament. All screens: document height equal, shell and page elements without `DIFF`, unless listed.

| Screen | 390 | 768 | 1024 | 1440 |
|---|---|---|---|---|
| home-approved | match | match | match | match |
| home-pending | match | match | match | match |
| home-empty | match | match | match | match |
| home-guardian-notice | match | match | match | match |
| therapist | match | match | match | match |
| therapist-empty | match | match | match | match |
| case-closed | match | match | match | match |
| case-active | match | match (the current page truncates, see 3) | match | match |
| case-empty | match | match | match | match |
| case-exercises-modal | match | match | match | match |
| profile | differs, Appearance card (see 1, 2) | differs, 4px (see 1) | match | differs, 1px (see 1) |
| profile-guardian | differs, 4px (see 1) | differs, 4px (see 1) | differs, 1px (see 1) | differs, 1px (see 1) |
| notifications | match | match | match | match |
| notifications-empty | match | match | match | match |

White theme (390, 1440): same result as colored. Dark theme (390, 1440): layout, heights and colours equal (see the last-pass section); only the zero-width border colours differ.
Arabic (`*-react-ar.png`, all 14 screens, 390 and 1440 reviewed): full RTL, sidebar and rows mirrored, no clipped text, no horizontal scroll.
English remains only for DB or fixture text (names, case titles, notices, notes, exercise names, specialty).

Open differences and why:

1. Profile Appearance card: production's `PatientThemeSelector` Livewire view is not in the extract, so the static reference approximates it with three buttons. The card is 4px taller in the reference, so the pages differ by that amount. Not a React bug.
2. Profile phone: the reference prints the stored digits "71123456", React formats "71 123 456" (shared phone input). Production formats through Alpine, which the static reference does not run; unverified. Flag images are blocked in the harness (blank flag boxes in screenshots).
3. Locale toggle: the React topbar carries a language toggle (needed for Arabic, absent in production). Topbar height is now 69px on both sides at 768, 1024 and 1440 (68 + 1 border; the toggle is the 44px touch height, inside the 12px padding box) and the mobile header 64px. Below 1024px the toggle is icon-only and the breadcrumb is `nowrap`, so the current page truncates with an ellipsis (case-active at 768: breadcrumb 336px against production's 374px) instead of wrapping the bar taller.
4. Notifications height: settled, see the last-pass section.
5. Dark theme text colours: settled, see the last-pass section. Zero-width border colours still differ (invisible).
6. Static-reference limits (README): NotificationBadge approximation, flag images, closed Alpine dropdowns, Filament has no Arabic.
7. `notifications/row` border: Filament draws the 1px divider on the row, React on its wrapper (no visual difference).

## Production inconsistencies copied on purpose

- Dark theme: the "Got it" button on the care team notice is invisible.
- Case page, dark: table header, row hover and exercise cards are unreadable (white text on light surfaces).
- Plurals: "1 connected therapists" is the only deliberate exception; plurals use proper forms in both languages.
- Dates: session and case dates print as `M d, Y` ("Jun 03, 2026") and the API ones as `M j, Y` ("Jun 3, 2026"), mixed as in production.
- Home: the page is titled "Home" in the desktop sidebar and breadcrumb and "Treatment" in the mobile bottom nav.
- The mobile sidebar opens only with Ctrl/Cmd+B; production has no visible opener.
- The notifications page has no visible title (the Filament header is hidden; React keeps an sr-only h1).
- Select-all on notifications selects only the current page.
- Home stats count declined relationships.
- Short pages scroll by the header height (`.fi-layout` min-height 100svh below the header).
- The session label colour (production's blue rule is dead because of the `:is()` specificity).
- Production's own global `svg:not(.fc-icon)` 2em cap.

## Not reproducible

- Livewire `NotificationBadge` markup, `PatientThemeSelector`, flag images, open dropdowns and accordions, Alpine masks (phone formatting), real Filament `.dark` class behaviour, Filament in Arabic.

## Last pass (dark colours, Arabic digits, notifications pagination, page offset)

**Page offset.** A `top` row was added to the measure tables. Every page's content sat 4px lower than production's (title 97 against 93px) and the bottom 4px shorter, so document heights hid it. Production's top padding is fi-page 4 + header-main-ctn 2.4 + page-content 5.6 = 12px (20px on phones), bottom 20px. `--patient-shell-page-pad-top/bottom` are now 0.75rem / 1.25rem (phones 1.25rem / clearance + 0.25rem). All `top` values now equal except where noted below.

**Dark colours.** `PatientPanelProvider` has `darkMode(false)`, so the static reference is faithful. The cause of the harness diffs is `Pages/dark-overrides.css`: `html[data-theme='dark'] .fi-panel-patient :is(h1..h6, p, span, label, strong, b, small, li, dt, dd, th, td, a, button, ...)` forces `color: #fff !important`, and `svg` too, across the whole panel including the shell. So sidebar, nav, logo, account footer, breadcrumb, topbar and mobile nav text are white, not `#e2e8f0`/`#e0f2fe`/muted. Fixes: that blanket rule on the shell (`patient-shell.css`, the language toggle excepted), the active mobile nav label `#8bc5f2 !important`, the "Active" badge white on `#12392f` with border `#28745e !important` (the blanket rule outranks `.badge-active` by `:is()` specificity), the contact list white, the profile section hint `#a8b7cc !important`, the guardian banner icon white, the home Decline ghost button `#1e293b` with border `rgba(255,255,255,.24)`.
The notifications page does not load `dark-overrides.css` (only reports, therapist-detail, case-detail and profile do), so there the shell keeps the token colours and the base text is Filament's gray-950 `#030712` on the dark surface (`.pshell[data-page="notifications"]`, set in `PatientLayout`). Per-page styles are as in production if Livewire navigation keeps already-loaded stylesheets; the static reference loads them per page.
Tools: `tools/shell-dark.mjs` (colour, background, border of every shell element, paired by order), `tools/deep-dark.mjs` (page elements), `tools/dark-rule.mjs` (which production rule sets a property), `tools/dark-chain.mjs`, `tools/chain.mjs` (ancestor tops and paddings). Both sides now have zero colour diffs on all 14 screens at 390 and 1440.
Copied as unreadable in production dark: topbar, breadcrumb and mobile header text on the notifications page (gray-950 on `#0f172a`); the "Got it" button, case table header, row hover and exercise cards (earlier list); the Decline button border, which is white-alpha through the card rule and not the panel border.

**Arabic digits.** Convention: Arabic-Indic digits everywhere, as the physio SPA does (`intlLocale` is `ar-u-nu-arab` in `lib/dates/format.ts`, `formatNumber` in `lib/format.ts` uses it, and the translator turns numeric `:count`/`:name` replacements into Arabic-Indic digits like the PHP `ArabicNumeralConverter`). Dates and "٣ أيام" were already that way; the stragglers were raw numbers in JSX. Now `formatNumber` is used for the home stats, the nav unread badge, the therapist group counts, the case chart's y ticks and tooltip values, and (patient panel only, the shared page is gated on `panel === 'patient'`) the notification tab counts and the delete-confirm count. English output is unchanged (formatNumber matches PHP `number_format`). Left as they are: phone numbers, the native date input and flag-select dial codes (LTR data, per the brief). Not fixable in React: notification row time labels ("9:41AM", "Nov 18") come preformatted from the API, English in the fixtures.

**Notifications pagination.** Production (`filament/shared/pages/notifications.blade.php`) renders `.notif-pagination-wrap` (flex, `padding: 8px 0 4px`) inside `.notif-page__inner` (flex column, gap 1.25rem) whenever `totalFilteredCount > 0`; `x-ui.pagination-footer` itself prints nothing unless there is more than one page, so a single page leaves a 12px strip 20px below the inbox (32px). The reference omitted it; `filament/pages.mjs` now emits the wrapper, and `styles/patient/notifications.css` gives `[data-pt="pagination"]` the same padding, flex and a -4px margin (the shared page's gap is 1.5rem). Heights now match at 390, 768, 1024 and 1440.

**Measure artifacts.** case-exercises-modal tops differ by the scroll offset the open modal leaves (heights equal). Profile 390 `reminders-card`/`switch` tops and profile 768 sidebar height differ by the known 4px Appearance card (open item 1).

## Verification

- `npx vitest run resources/js/spa/pages/patient resources/js/spa/shells/PatientShell.test.tsx resources/js/spa/pages/shared/NotificationsPage.test.tsx resources/js/spa/components/common/NotificationRow.test.tsx`: 9 files, 66 tests pass.
- `npx tsc --noEmit`: no errors in patient files (CaseDetailPage.test.tsx fixtures now carry `dateIso`).
- Screenshots: `docs/najdi/audits/patient-panel-react-screens/` (gitignored).
