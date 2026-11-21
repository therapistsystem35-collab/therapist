# Physio shell parity: Phase 2 status

2026-11-21. Branch `work/from-play`, working tree, not staged.

- Recon and decisions: [physio-shell-parity-recon.md](physio-shell-parity-recon.md).
- Production values are read from source (`origin/main` CSS and Blade). There was no production login.
- React values were measured in Chromium (deviceScaleFactor 1, `getBoundingClientRect` / `getComputedStyle`) on the local app with a seeded therapist, colored theme, English, 1440×900 unless a row says otherwise.

## Measured values

| Item | Production (source) | React measured | |
|---|---|---|---|
| Root / body font | 16px / 14px | 16px / 16px | root equal; body left as is (no page text moves) |
| Sidebar expanded | 256px | 256px | = |
| Sidebar collapsed, card start | 48px, card at 56px | 48px, card at 56px | = |
| Tablet 768–1023, nothing stored | starts collapsed | starts collapsed (screenshot `page-dashboard-768.png`, Vitest) | = |
| Mobile sheet | 288px | 288px | = |
| Sidebar header | 8px + 48px row + 8px | 64px | = |
| Logo | 28px tall, centred in the brand area | 28px tall, centred in the brand area (shares the row with the toggle, as on production) | = |
| Collapsed logo | 28px icon | 28×28 | = |
| Collapse toggle | sidebar header, 28px, ≥768px | sidebar header, 28×28, ≥768px | = |
| Top bar toggle | hidden at every width | shown below 768px only | deliberate (decision 3) |
| Group header | 32px, 12px/500, sentence case, 70% | 32px, 12px/500, none | = |
| Group chevron | 14px, rotates when open | 14px; open points down in LTR and RTL | = |
| Group collapse and state | open by default, current group forced open, `laralcn.navGroup.physio.<md5>` | same (payload key) | = |
| Divider between groups | 1px, `--sidebar-border` 55%, 10px above + 10px padding | 1px `rgba(255,255,255,.099)`, 10px + 10px | = |
| Nav row | 32px, padding 8px, 16px, weight 400, radius 8px, icon 16px, row gap 2px | 32px, 8px, 16px, 400, 8px, 16px, 2px | = |
| Active row weight | 500 | 500 | = |
| Active row look | translucent blue, white text | white pill, brand text | deliberate (decision 7) |
| Hover row | `#2080be` 42%, white text | `#2080be` 42%, white text | = |
| Notifications badge | 20×20, `#dc2626`, white, radius 8px, 12px/500, end 4px | 20×20, `rgb(220,38,38)`, white, 8px, 12px, end 4px | = |
| Sign out | white, 32px, 13px/500, radius 8px, border `--sidebar-border`, muted text | white, 32px, 13px/500, 8px, `rgba(255,255,255,.18)`, `#667085` | = |
| Top bar height | min 68px (search makes it about 69px) | 69px | = |
| Top bar padding | 12px / 24px, 32px from 768px | 12px 32px; 12px 24px at 390 | = |
| Top bar at 1024–1280px | 2 rows | 2 rows, 99px | = |
| Search | 384×44 max, radius 12px, ≥1024px | 384×44, 12px, ≥1024px | = |
| Daily briefing | 32px, 16px glyph, ≥1024px | 32px, ≥1024px | = |
| THEME label | 12px/600, uppercase, hidden ≤960px | 12px/600, uppercase, hidden at 768 | = |
| Theme select | 136×40, radius 12px, 13px/600; ≤640px 36px tall; ≤480px min-width 104px | 136×40, 12px, 13px/600; 104×36 at 390 | = |
| Avatar | 32px, ring 2px `rgba(26,107,158,.28)`; button 44px below 1024px | 32px, ring 2px primary/28%; button 32 at 1440, 44 at 390 | = (photo kept, decision 8) |
| Account menu | Sign out only | Sign out only | = |
| Page card | margin 8px, radius 14px, no border, no shadow | 8px, 14px, 0px, none | = |
| Body background | `#f8fafc` | `rgb(248,250,252)` | = |
| Page padding | 12px top, 16px bottom; 16 / 20 / 24px inline (<768 / 768–1279 / ≥1280) | 12 / 16; 16 at 390, 20 at 768 and 1024, 24 at 1440 | = |
| Max width | none | 1536px | deliberate (decision 9) |
| Bottom nav | 64px, item 55px, icon 22px, label 12px, active `#f1f5f9` / `#1a6b9e` / 700, first item "Home" | 64, 55, 22, 12px, `rgb(241,245,249)` / `rgb(26,107,158)` / 700, "Home" | = |
| Arabic | no RTL on production | the whole shell mirrors: sidebar on the right, badge at the row end, toggle and chevrons mirrored | deliberate (decision 5) |

Screenshots aren't kept in the repo. Their location, the script and the coverage are listed below.

- **Location:** `/tmp/claude-1000/-home-user-myproject/78779443-0adb-458f-b89a-c163dc327842/scratchpad/physio-shell-parity-screens/`, a session folder that may be cleared.
- **Script:** `/home/user/playwright-verify/physio-shell-parity.mjs`; rerun it to regenerate them.
- **Shell states:** 390 / 768 / 1024 / 1440 / 1920, English and Arabic, expanded and collapsed (drawer closed and open at 390).
- **Extras:** the theme menu, the More sheet, and seven pages at 1440.
- **No production shots:** there is no production login.

## Page checks (English, expanded, 390 / 768 / 1024 / 1440 / 1920)

Pages: Dashboard, Patients, case page, Appointments, Exercises, Settings, Notifications.

- **Horizontal scroll:** none on the document or the shell body, on any page, at any width. The case page was checked with user 4, who has cases.
- **Clipping:** the scan flagged a `rounded-lg` card on the Dashboard and an input on Settings at 768. Both are `overflow:hidden` boxes with long text. The 768 screenshots show nothing cut off.
- **Calendar.** At ≥1024 it fills its area and ends 17px above the body bottom (the 16px page padding plus 1px). Below 1024 it keeps its non-fill height (`innerHeight − 260`), as before.
- **Edges on the grey `#f8fafc`.** The scan looked for page content placed directly on the grey with either the same fill or white with no border or shadow. It found **none** on the seven pages; every card has a 1px border. No page was restyled.

## 390 top bar with the language slot

The language button from the other session is already in the working tree (`shells/physio/LocaleToggle.tsx`): 51px in English, 59px in Arabic. The header doesn't overflow with it, or with it forced to 32px. With 32px, the page label keeps 90px in English and 51px in Arabic.

## Checks

Other sessions were editing this checkout during the pass (patient panel, locale switch, settings, booking). Every failure below was traced to a file or test this pass did not touch.

- **`npx tsc --noEmit`.** Errors only in `lib/api/physio/exercises.ts` (205, 230), `pages/physio/settings/LocationFormModal.tsx` (182) and `settings/booking/StatusCard.tsx`. None are in this pass's files.
- **`npm run lint`.** The two errors are in `LocationFormModal.tsx` and `PatientBookingModal.tsx`. The only warning in this pass's files is the `Math.random` in `ui/sidebar.tsx:608`, which is already in HEAD.
- **`npm run build`** (i18n export in the container, the rest on the host): passes.
- **`npm run test:spa`.** 2028 tests: 2019 pass, 9 fail. The failures are in `AppointmentsPage.test` (7), `IncomeStatementPage.test` (1) and `ChartJs.test` (1). None of them import shell code. Appointments and Income have other sessions' uncommitted edits; ChartJs and its imports are unchanged. The `shells/` and `components/common/layout` suites (16 files, 79 tests) pass.
- **Pest, first pair.** 5172 passed, 40 failed, 34 skipped, the same in both runs. Four of the guard failures came from this pass and were fixed:
  - `UiLayerImportGuard`: `MobileNav` used `ui/sheet` and `ThemeSelector` used `ui/dropdown-menu`; both now use the common `Drawer` and `DropdownMenu`.
  - `ComponentKitGuard`: `SidebarTrigger` and `SidebarMenuBadge` no longer take `className`.
  - `DesignSystemContractGuard`: the Sign out `Button` no longer gets a `className`, and the raw `<button>` in `AppShell.test` is gone.
- **Pest, after the fixes.** Run 1: 5166 passed, 47 failed, 34 skipped. Run 2: 5167 passed, 46 failed, 34 skipped. The one difference is `TranslationSourceGuardTest > every t() key…`, which failed in run 1 and passed in run 2 while the tree was changing. None of the remaining failures name a file from this pass:
  - patient CSS, patient icons and `patient.css`
  - `GlobalPopups`, `LocaleToggle`, `Button.tsx`
  - `RemindersPreview`, `BookingInfo`, `NotificationRow`, `ToolbarIconButton`
  - pages markup
  - reminder templates, booking OTP, PDF and Blade-free backend tests

## Commit state

Commit `44efd506b` (2026-11-21 00:44, "Add Physio shell parity audit and implement locale toggle functionality") was made from outside this pass. It contains most of this pass, together with the other sessions' work.

Changed after that commit, still uncommitted (this pass's guard fixes):

- `components/common/Drawer.tsx`: `appearance="physio"` for the More sheet.
- `components/common/DropdownMenu.tsx`: `theme` appearance for the top bar theme select.
- `components/common/layout/Sidebar.tsx`: no `className` on `SidebarTrigger` or `SidebarMenuBadge`.
- `shells/shared/MobileNav.tsx`: More sheet through the common `Drawer`.
- `shells/shared/ThemeSelector.tsx`: theme select through the common `DropdownMenu`.
- `shells/shared/SidebarBrandHeader.tsx`: toggle wrapper hides it below 768px.
- `shells/shared/SidebarAccountFooter.tsx`: Sign out styled from a wrapper.
- `shells/shared/NavBadges.tsx`: drops the badge `className`.
- `shells/shared/AppShell.test.tsx`: kit `Button` in the fixture.
- This status doc.

## Left out

- WhatsApp reminders item, plan-lock style and upsell dialog (decision 4).
- Active row look, max width, avatar photo and Arabic mirroring are deliberate differences (decisions 7, 9, 8, 5).
- Production's 44px button around the collapsed logo: the link wraps the 28px icon only.
- Sign out hover border: production `#fecaca`, React `--soft-danger-border`. There is no exact token for `#fecaca`.
- Dark theme body: production `#020617` is darker than any React dark token, so the dark body stays on `--background`.
- Briefs meter: the white and dark themes use the colored-theme padding. This user has the meter off, so it wasn't measured.
- More sheet `max-h` keeps `1.5rem` written inline, since there's no variable for it.
- **Already on this branch, not changed:** on the case page the top bar shows "Physio" and the trail sits inside the page, because the page declares no header crumbs and this pass doesn't change page content. Menu labels, the bottom nav labels (except Home), and the theme names (Colored / White / Dark) are literal English from the payload and stay English in Arabic.
- Admin and Patient shells were not checked in a browser; their Vitest suites pass with their old class strings.
