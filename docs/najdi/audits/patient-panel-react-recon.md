# Patient panel → React: recon (Phase 1, read-only)

Written 2026-11-21 on `work/from-play`. Nothing in the app was edited. Filament source was read from `main` via `git archive main … | tar -x` into a scratchpad (no checkout). Paths prefixed **MAIN/** are main's files, **BR/** are this branch.

## Summary: the premise has changed

**The Patient panel is already on React on this branch.** Filament is gone from BR: no `app/Filament`, no Patient Blade or CSS. `tests/Unit/Architecture/FilamentRemovedGuardTest.php` fails the build if they come back. BR already has `PatientShell`, the pages Home, TherapistDetail, CaseDetail, Profile, BookAppointment and shared Notifications, JSON endpoints for every Filament action, and API + SPA tests. So Phase 2 is **parity and translation work on existing React pages**, not a fresh port:

1. **Visual parity is far off.** The React pages were built from kit components, not from the Filament CSS. None of the 51 `--pt-*` tokens exist. The primary colour is #0369A1 instead of #0EA5E9 (`patient.css:12` says it was deepened for WCAG AA). There is no root font size of 14px, titles are 20/600 instead of 28/700, controls are 36px instead of 44–48px, the shell is flat with no coloured gradient sidebar, content max width is 1280 instead of 1200, and the card, stat and table structures differ. Per page detail is in §3–§8.
2. **Arabic is effectively absent.** `lang/ar/patient.php` copies English for 194 of 202 keys. Panel locale is hard-wired to `en`/`ltr` on the server. There is no language switch in any panel. Some strings are hard-coded in React and in the backend resources.
3. **Behaviour drift that predates this task:** case and session downloads are now queued instead of streamed, so `patient.case_report_downloaded` / `patient.session_report_downloaded` are no longer written (conflicts with hard rule 5). `on_hold` is shown as its own state in React but as "Closed" on main. Dates are `M j, Y` instead of `M d, Y`. Booking is React-only.
4. **Data: no new endpoints are needed.** Every field and action the Filament pages used is served by an existing `/api/patient/*` or `/api/me/*` endpoint (§11.2).

## 1. Page inventory

| Page | main class / view / CSS | main route | BR route + component | Nav (main) | Differs from main |
|---|---|---|---|---|---|
| Shell | PatientPanelProvider; laralcn/shell-open, shell-close, mobile-nav; patient-panel.css, laralcn-sidebar.css, treatment-experience.css, shared/manrope.css | — | shells/PatientShell.tsx → shared/AppShell | — | yes, §3 |
| My Files | Pages/Reports.php; pages/reports.blade.php; Pages/reports.css | `/patient-dashboard` | `pages/patient/HomePage.tsx` | Home, sort 1 | yes, §4 |
| Therapist detail | Pages/TherapistDetail.php; therapist-detail.blade.php; therapist-detail.css | `/therapist/{enc}` | `TherapistDetailPage.tsx` | hidden | yes, §5.2 |
| Case detail | Pages/CaseDetail.php; case-detail.blade.php; case-detail.css | `/case/{enc}` | `CaseDetailPage.tsx` | hidden | yes, §5.3 |
| Profile | Pages/Profile.php; profile.blade.php; profile.css | `/profile` | `ProfilePage.tsx` | Profile, sort 5 | yes, §6 |
| Notifications (**not in prompt list**) | Pages/Notifications.php → Shared BaseNotificationsPage; shared notifications blade | `/notifications` | `pages/shared/NotificationsPage.tsx` (shared with physio) | Notifications, sort 5 | small, §7 |
| Inline PDFs | closures in PatientPanelProvider.php:85-107 | `/view/case/{id}`, `/view/session/{id}` | PatientReportViewController | — | route name only, §5.4 |
| Downloads | PatientExportController (streams) | `/exports/case|session/{id}` | queued + redirect; new `/exports/{req}/download` | — | **behaviour**, §11.1 |
| Booking (**React-only**) | — | — | `/book-appointment`, `BookAppointmentPage.tsx` | not in nav | **waiting for your decision**, §8 |
| `dark-overrides.css` | Pages/dark-overrides.css (dark theme for all pages) | | none | | |

Element-by-element tables per page are in §3.1 (shell), §4.1, §5.2 / §5.3 (therapist, case), §6.1 (profile).

**Sources not in the main extract that Phase 2 must read first** (via `git show main:`): the `.tm-btn` base CSS, Blade components `x-ui.admin-page-header`, `x-ui.breadcrumb`, `x-ui.empty-state`, `x-form-modal` / `x-confirm-modal` and their CSS (`form-modal.css`, `breadcrumb.css`, `empty-state.css`), Livewire `PatientThemeSelector` + `NotificationBadge`, the `@phoneDisplay` directive, and `public/js/shared/name-capitalize.js`.

---

## 3. Shell

### 3.1 Filament Patient shell (source of truth, main)

| Area | Filament value | Source |
|---|---|---|
| Panel | id `patient`, path `patient-dashboard`, `darkMode(false)`, `topbar(false)`, `navigation(false)` (laralcn shell replaces both) | PatientPanelProvider.php:38-39, 56-58 |
| Primary / success | `#0EA5E9` / `#639922` | PatientPanelProvider.php:52-53 |
| Brand name | "TheraLink · Patient Portal" (brandLogo set but hidden: Filament sidebar/topbar off) | PatientPanelProvider.php:41-44; laralcn-sidebar.css:579-586 |
| Sidebar width expanded | **15rem** (inline style beats the 16rem class default) | shell-open.blade.php:86 |
| Sidebar width icon | **3rem** | shell-open.blade.php:86 |
| Mobile sheet | 18rem, 100dvh | shell-open.blade.php:86; laralcn-sidebar.css:696-705 |
| Desktop sidebar visible | ≥768px (`hidden md:block`) | components/laralcn/sidebar/index.blade.php:31 |
| Collapse persistence | cookie `patient_sidebar_state` (7 d) + localStorage `patient_sidebar_state_desktop_open`; default open; Ctrl/Cmd+B | shell-open.blade.php:73-76; sidebar-provider-data.blade.php:11,49,51,58-63 |
| Logo expanded (colored/dark) | `Images/white-logo-dashbaord.png` 703×497, height **1.75rem (28px)**, max-width min(11.5rem,100%) | shell-open.blade.php:99; laralcn-sidebar.css:246-249 |
| Logo expanded (white theme) | `Images/Logo-dashboards.webp`, height 2.5rem, scale 2.25 | shell-open.blade.php:100; laralcn-sidebar.css:181-198 |
| Logo collapsed | `Images/white icon.png` / `black icon.png`, 1.75rem inside a 44×44 button | shell-open.blade.php:101-102; dashboard-brand-logo.css:125-130 |
| Brand button | menu-button size `lg` = 48px, transparent | sidebar-brand-button.blade.php:37; menu-button.blade.php:21 |
| Nav row | min-height **44px**, font-size **1rem**, weight 500, icon 16px | laralcn-sidebar.css:157-161; sidebar-nav-groups.blade.php:94 |
| Active / hover | bg `--sidebar-accent`, text `--sidebar-accent-foreground` (!important). Colored: color-mix(#2080be 42%) / #FFF; white: #E0F2FE / #0369A1; dark: rgba(56,189,248,.16) / #E0F2FE | laralcn-sidebar.css:21-22,85-86,110-111,163-172 |
| Sidebar footer | identity link → Profile (avatar 32px rounded-lg, name 0.875rem/500, email 0.75rem), then Sign out (heroicon arrow-right-on-rectangle; label hidden collapsed) | sidebar-account-footer.blade.php:13-62; laralcn-sidebar-account.css:38-73 |
| Footer styling | border-top 1px `--sidebar-border`, padding-top 0.625rem, bg color-mix(sidebar-bg 90%, black), logout min-height 44px | laralcn-sidebar-account.css:4-6; laralcn-sidebar.css:364-378,732-734 |
| Top bar height | desktop derived 57px (12 + 32 avatar + 12 + 1 border); mobile **min-height 64px**, sticky | shell-open.blade.php:124; laralcn-sidebar.css:142-151; treatment-experience.css:170 |
| Top bar padding-inline | 1.5rem (<768), 2rem (≥768) | laralcn-sidebar.css:148,255-259 |
| Top bar bg | `--pt-panel-topbar-bg` #FFF / dark #0F172A, z 30 | laralcn-sidebar.css:24,113,143-145 |
| Top bar desktop | trigger + separator hidden ≥768 (trigger lives in sidebar header); breadcrumb ("Patient" → "Your treatment"); account avatar 32px → menu "Profile & appearance", "Sign out" (rows min 44px) | shell-open.blade.php:126-178; dashboard-brand-logo.css:68-72 |
| Top bar mobile | "TheraLink" 1.125rem/750 + "Your treatment portal" 0.75rem/400; trigger, separator, breadcrumb hidden | shell-open.blade.php:129; treatment-experience.css:171-173 |
| Shell frame | inset floating body: margin 0.5rem (0 mobile), radius 0.875rem (0 mobile), gradient colored #2080be→#4eae92; white #f8fafc→#fff; dark #0f2740→#08111f | laralcn-sidebar.css:31-39,118,133-140 |
| Page padding | `.fi-page` inline 1rem (1.5rem ≥768), top 0.25rem, bottom 1rem; `.fi-page-content` top 0.35rem. Mobile: 0.75rem 1rem calc(88px + safe-area) | laralcn-sidebar.css:615-638; treatment-experience.css:174 |
| Max width | `.pt-page`/`.td-page`/`.cd-page` **1200px**, centred (≥768) | treatment-experience.css:162-166 |
| Page gap | 1.25rem + padding-bottom 1rem desktop; 1rem mobile | treatment-experience.css:8-11,176 |
| Mobile nav | `nav.pt-mobile-nav` ≤767px: 3-col grid, fixed bottom, z 35, bg `--pt-panel-surface`, border-top 1px, padding 6px + safe-area; links min-height **56px**, radius 12px, 0.75rem/600, icon **24px**; active = accent text + accent-soft bg; badge right −14px top −4px | mobile-nav.blade.php:2-24; treatment-experience.css:155,167-189 |
| Mobile nav labels | Home shown as "Treatment"; Notifications has NotificationBadge | mobile-nav.blade.php:16-20 |
| Mobile drawer | exists but nothing visible opens it on phones (only Ctrl/Cmd+B) | treatment-experience.css:171; dashboard-brand-logo.css:53-56 |
| **Root font size** | `.fi-panel-patient` font-size **14px** (`--tl-type-body-size`), weight 400; no html/:root rule | MAIN/public/css/filament/shared/manrope.css:28-29,85-88 |
| **Font family** | `var(--font-family, var(--tl-font-sans))`, `--tl-font-sans: "Manrope","Segoe UI",system-ui,sans-serif`; @font-face Manrope 400–700, swap, `/fonts/manrope/manrope-latin-wght-normal.woff2` (Latin only) | manrope.css:7-19,85; PatientPanelProvider.php:45-50 |
| Theme | colored (default) / white / dark, stored `patient.panel_theme`, applied to `html[data-theme]` before paint; chosen on Profile "Appearance" card, not in shell | shell-open.blade.php:78-80; theme-bootstrap.blade.php; profile.blade.php:431-437 |
| Dead file | `filament/patient/sidebar-footer.blade.php` is not included anywhere | — |

Nav (one unlabelled group):

| Label | Icon | Sort | URL | Notes |
|---|---|---|---|---|
| Home (mobile "Treatment") | heroicon-o-home | 1 | /patient-dashboard | also active on therapist/* and case/* |
| Profile | heroicon-o-user-circle | 5 | /patient-dashboard/profile | |
| Notifications | heroicon-o-bell | 5 | /patient-dashboard/notifications | NotificationBadge; tie with Profile at sort 5, order not verifiable without vendor |
| Case, Therapist | — | — | case/{enc}, therapist/{enc} | hidden from nav |

Note: the prompt says "only My Files and Profile appear in the navigation", but main also shows **Notifications** in nav. Recon follows main.

### 3.2 `--pt-*` tokens (main), 51 names

Scope A, `:root` / `.fi-panel-patient` (patient-panel.css; white 42-52, dark 54-82):

| Token | Light | Dark |
|---|---|---|
| --pt-primary | #0EA5E9 | #38BDF8 |
| --pt-primary-dark | #0284C7 | #7DD3FC |
| --pt-primary-deeper | #0369A1 | #BAE6FD |
| --pt-primary-soft | #E0F2FE | rgba(56,189,248,.16) |
| --pt-primary-ring | rgba(14,165,233,.18) | rgba(56,189,248,.24) |
| --pt-primary-border | #BAE6FD | rgba(148,163,184,.24) |
| --pt-surface | #FFFFFF | #0F172A |
| --pt-surface-muted | #F8FAFC | #0B1326 |
| --pt-surface-subtle | #F1F5F9 | #111C34 |
| --pt-border | #E2E8F0 | rgba(148,163,184,.15) |
| --pt-border-strong | #CBD5E1 | rgba(148,163,184,.24) |
| --pt-text | #0F172A | #F8FAFC |
| --pt-text-secondary | #475569 | #CBD5E1 |
| --pt-text-muted | #5B6472 → overridden #64748B under `.fi-panel-patient` (treatment-experience.css:3) | #94A3B8 → #A8B7CC (:6) |
| --pt-success | #639922 | #94C748 |
| --pt-success-soft | #EAF3DE | rgba(99,153,34,.18) |
| --pt-success-border | rgba(99,153,34,.28) | rgba(148,199,72,.28) |
| --pt-radius-sm / md / lg / xl | 0.625 / 0.875 / 1.125 / 1.5rem | — |
| --pt-shadow-xs | 0 1px 2px rgba(15,23,42,.04) | 0 1px 2px rgba(2,6,23,.28) |
| --pt-shadow-sm | 0 1px 3px rgba(15,23,42,.06), 0 1px 2px rgba(15,23,42,.04) | 0 1px 3px rgba(2,6,23,.34), 0 1px 2px rgba(2,6,23,.28) |
| --pt-shadow-md | 0 4px 12px rgba(15,23,42,.08), 0 2px 4px rgba(15,23,42,.04) | 0 4px 12px rgba(2,6,23,.38), 0 2px 4px rgba(2,6,23,.28) |
| --pt-shadow-lg | 0 10px 28px rgba(15,23,42,.1), 0 4px 8px rgba(15,23,42,.06) | 0 10px 28px rgba(2,6,23,.42), 0 4px 8px rgba(2,6,23,.28) |
| --pt-shadow-primary | 0 4px 14px rgba(14,165,233,.28) | 0 4px 14px rgba(91,164,224,.2) |

Scope B, `.patient-laralcn-shell` (laralcn-sidebar.css; colored 4-28, white 71-93, dark 95-119):

| Token | Colored | White | Dark |
|---|---|---|---|
| --pt-panel-bg | #f8fafc | — | — |
| --pt-panel-surface | #ffffff | #ffffff | #0f172a |
| --pt-panel-surface-alt | #f1f5f9 | #f1f5f9 | #111c34 |
| --pt-panel-text | #0f172a | #0f172a | #f8fafc |
| --pt-panel-text-muted | #6b7280 | #6b7280 | #94a3b8 |
| --pt-panel-border | #e5e7eb | #e5e7eb | rgba(148,163,184,.15) |
| --pt-panel-accent / -hover | #0ea5e9 / #0284c7 | same | #38bdf8 / #7dd3fc |
| --pt-panel-accent-soft | rgba(14,165,233,.12) | same | rgba(56,189,248,.18) |
| --pt-panel-accent-contrast | #ffffff | — | #08111f |
| --pt-panel-brand-green / blue | #4eae92 / #2080be | — | — |
| --pt-panel-frame-from / to | #2080be / #4eae92 | #ffffff / #f8fafc | #08111f / #0f2740 |
| --pt-panel-sidebar-bg | #2080be | #f8fafc | #0a1629 |
| --pt-panel-sidebar-text | #ffffff | #0f172a | #e2e8f0 |
| --pt-panel-sidebar-border | rgba(255,255,255,.18) | #e5e7eb | rgba(148,163,184,.14) |
| --pt-panel-sidebar-accent | color-mix(#2080be 42%) | #e0f2fe | rgba(56,189,248,.16) |
| --pt-panel-sidebar-accent-text | #ffffff | #0369a1 | #e0f2fe |
| --pt-panel-sidebar-ring | color-mix(#2080be 65%) | #0ea5e9 | rgba(56,189,248,.5) |
| --pt-panel-topbar-bg | #ffffff | #ffffff | #0f172a |
| --pt-panel-input-bg / border / ring | #fff / #d1d5db / rgba(14,165,233,.25) | same | #111c34 / rgba(148,163,184,.22) / rgba(56,189,248,.24) |
| --pt-panel-card-bg-elevated | #ffffff | — | #111c34 |

**BR has none of the 51 `--pt-*` tokens** (`grep -- --pt-` over BR/resources = 0). `BR/resources/js/spa/styles/patient.css` (17 lines) only sets `--primary` for `[data-portal="patient"]` (`#0369A1` light, `#0a7cbc` dark), which differs from Filament's `--pt-primary` `#0EA5E9` / `#38BDF8`.

### 3.3 Breakpoints and container queries (main Patient CSS)

No `@container` rules.

| file:line | Condition | Change |
|---|---|---|
| patient-panel.css:177 | ≥768 | `.admin-page-header` becomes a row |
| laralcn-sidebar.css:255 | ≥768 | header padding-inline 2rem |
| laralcn-sidebar.css:265 | ≥768 | collapsible breadcrumb items shown |
| laralcn-sidebar.css:542 / 552 / 565 | ≤960 / ≤640 / ≤480 | theme trigger label hidden / shrink (min-width 7.75 / 7 / 6.5rem) |
| laralcn-sidebar.css:634 | ≥768 | `.fi-page` padding-inline 1.5rem |
| laralcn-sidebar.css:768 | pointer: coarse | background-attachment scroll |
| treatment-experience.css:158 | ≤1199 | `.cd-table-wrap` hidden, session cards column |
| treatment-experience.css:162 | ≥768 | back-link hidden, desktop breadcrumb, 1200px max width |
| treatment-experience.css:167 | ≤767 | mobile shell (sticky 64px header, mobile brand, frame gap/radius 0, page padding, inputs 16px, mobile nav grid) |
| treatment-experience.css:228 | reduced motion | no transitions/animations |
| case-detail.css:236 | reduced motion | unpaid badge animation off |
| case-detail.css:561 | ≤900 | table hidden, session cards column gap .75rem (superseded by the ≤1199 rule above) |
| case-detail.css:574 | ≤640 | report banner column, full-width buttons, session details 1 col |
| profile.css:221 / 227 | ≤1100 / ≤640 | `.pt-prof-grid` 2 → 1 col; inputs min-height 44px |
| profile.css:632 / 638 | ≤1100 / ≤640 | password grid 2 → 1 col |
| profile.css:683 | ≤430 | phone-country column, flag select full width |
| profile.css:784 | ≤640 | reminders card padding .875rem, switch 3.25×2rem |
| reports.css:17, 102 | ≤640 | home stats / hero stats 1 col |
| reports.css:333 / 339 | ≥640 / ≥1024 | therapist grid 2 / 3 cols |
| reports.css:763, 880 | ≤640 | file card / case report card column, full-width buttons |
| therapist-detail.css:133 | ≤640 | case card column, gap .875rem |

### 3.4 React shell on BR vs Filament

BR/resources/js/spa/shells/PatientShell.tsx → ShellFrame → shared/AppShell.tsx.

| Area | React | Match | Difference |
|---|---|---|---|
| Sidebar 15rem / 3rem / 18rem, 768 breakpoint, cookie + localStorage names, Ctrl/Cmd+B | ui/sidebar.tsx:31-33,99; use-mobile.ts:3; AppShell.tsx:30 | yes | |
| Shell frame | flat (AppShell.tsx:55) | **no** | no 0.5rem inset, 0.875rem radius or gradient |
| Colored sidebar | white rail; panel-theme.css only covers physio/admin | **no** | Filament #2080be→#4eae92 with white text |
| Dark rail | #111827 (palette.css:26) | partial | Filament #0a1629 |
| Accent | #0369A1 / #0a7cbc | **no** | Filament #0EA5E9 / #38BDF8 |
| Logo expanded | h-8 32px (SidebarBrandHeader.tsx:29) | no | 28px |
| Logo collapsed | size-8, no 44px box | no | 28px in 44×44 |
| Brand row | px-2 py-3 | no | 48px brand button |
| Collapse trigger | top bar, all breakpoints (AppShell.tsx:168) | no | sidebar header, desktop only; phones have no opener |
| Nav labels / URLs / icons / active paths | SpaShellBuilder.php:158-169,330-335 | yes | order Home, Notifications, Profile (Filament tie unverified) |
| Nav row | h-8 32px, 14px (ui/sidebar.tsx:487) | **no** | 44px min, 16px |
| Active style | bg `--sidebar-primary` (12% tint), text `--primary` | **no** | see 3.1 |
| Footer | border `--sidebar-border`, name text-sm, email 0.78rem, links to settings | partial | name 0.875rem/500, email 0.75rem, white 18% border (colored), link to Profile |
| Header height | 57px desktop | yes | mobile Filament min 64px |
| Header padding-inline | 1rem / 1.5rem (px-page-gutter) | partial | 1.5rem / 2rem |
| Mobile brand | "TheraLink" text-sm/500 + muted span (PatientShell.tsx:35) | partial | 1.125rem/750 + 0.75rem/400 |
| Breadcrumb | current crumb shown below md | partial | Filament hides it <768 |
| Account menu | theme radio group + "Profile & appearance" + "Sign out" | partial | Filament has no theme in the menu |
| Theme options | System / Light / Dark / Colored (ThemeSelector.tsx:18-23) | partial | Filament Colored / White / Dark, on Profile |
| Body max width | 80rem = 1280px | **no** | 1200px |
| Body padding | px gutter, py-4 | partial | top .25rem desktop / .75rem mobile |
| Mobile bottom spacing | pb-16 64px | no | calc(88px + safe-area) |
| Mobile nav | flex-col px-1 py-2 text-label, active text only, icon 20px, z-30, badge −end-3 −top-2 (MobileNav.tsx:62-120) | partial | 56px min, radius 12px, 0.75rem/600, active bg accent-soft, icon 24px, z-35 |
| Root font size | none (app.css:67-70) | **no** | 14px on panel root, so rem-based sizes differ unless matched |
| Font | Manrope + IBM Plex Sans Arabic, @font-face 200–800 (tokens.css:414; app.css:2-44) | partial | Latin rendering identical; weight range wider |

### 3.5 Language switch, theme, notifications

| | Filament | React BR |
|---|---|---|
| Language switch | none | none in any panel shell |
| Theme control | Profile "Appearance" card (Livewire PatientThemeSelector, not in extract) | account menu |
| Notifications | sidebar + mobile nav item with badge, no bell in header | same, count pill hidden at 0 |

---

## 4. My Files (Reports, `/patient-dashboard`)

Filament: MAIN/app/Filament/Patient/Pages/Reports.php, MAIN/resources/views/filament/patient/pages/reports.blade.php, Pages/reports.css. React: BR/resources/js/spa/pages/patient/HomePage.tsx, lib/api/patient/home.ts.

**Cascade note.** `treatment-experience.css` (loaded in the panel head) uses `.fi-panel-patient .x` selectors, which beat the single-class rules in `reports.css`. The values below are after those overrides. Examples: `.pt-home-stats` stays at 3 columns on mobile (treatment-experience.css:45-47 beats reports.css:17-21). The therapist grid is `repeat(auto-fit, minmax(min(100%,20rem),1fr))`, not the 2/3 columns in reports.css:333-343. The section label is weight 700. `--pt-text-muted` is #64748B. `.tm-btn` has min-height 48px.

**Not in the extract:** the base `.tm-btn` / `--ghost` / `--cancel` rules (font, radius, padding), the `x-ui.admin-page-header` and `x-ui.empty-state` components, and the `@phoneDisplay` directive. Read them from main before porting (`git show main:resources/views/components/ui/...`, plus the tm-btn CSS).

### 4.1 Elements, top to bottom (light)

| # | Element | Size / weight / lh | Colour | Spacing | Radius / border / shadow | Icon | Copy |
|---|---|---|---|---|---|---|---|
| 1 | Guardian banner (Blade:23-30; reports.css:169-186) | 13px / 600 / 1.4 | #9A3412 | pad .625rem 1rem, gap .625rem | 14px; 1px #FED7AA + left 3px #F97316 (physical left) | person svg 15px stroke 1.5 | `Viewing: {first_name}'s account` |
| 2 | Care-team notices wrapper | — | — | margin 0 auto 1rem, gap .625rem | — | — | role=status aria-live=polite |
| 3 | Notice item | — | bg #F8FAFC | pad .875rem 1rem, gap .875rem | 14px; 1px #E2E8F0 + left 3px #94A3B8 | — | — |
| 4 | Notice title / message | 13px/600 #0F172A; 13px/400/1.45 #475569 | | title mb .25rem | | | data |
| 5 | "Got it" | 12px / 600 | #374151 on #FFF | pad .375rem .75rem | 999px; 1px #D1D5DB; hover #F9FAFB/#CBD5E1 | — | `Got it`, aria `Dismiss notice` |
| 6 | Page title (admin-page-header) | **28px / 700 / 1.3** (1.5rem <768) | #0F172A | header mb .25rem, gap .6rem | — | — | `Your treatment` |
| 7 | Subtitle | **16px** / 400 / 1.5 | #475569 | mt .35rem, max 70ch | — | — | `Follow your care, review your sessions, and find your exercises.` |
| 8 | Stats strip | — | bg #F8FAFC | pad 1rem 0, 3 equal cols always | 14px; 1px #E2E8F0 | — | aria `Care team summary` |
| 9 | Stat cell | — | — | pad 0 .75rem; divider `+cell` 1px #E2E8F0 (physical) | — | — | aria `{n} connected therapists`, `{n} active therapist(s)`, `{n} total files` |
| 10 | Stat value | 24px / 700 / 1, tabular-nums | #0F172A | — | — | — | count |
| 11 | Stat label | 12px / 500 / 1.4 | #475569 | mt .35rem | — | — | `Therapist`/`Therapists`, `With active care`, `Files` |
| 12 | Section label (a `p`, not a heading) | 16px / 700 | #0F172A | gap 8px; section mt 0, gap .875rem | — | users svg 20px | `Your care team` |
| 13 | Therapist grid | — | — | gap 12px, auto-fit min 20rem | — | — | — |
| 14 | Card (approved) | — | bg #FFF | pad 16px, column | 12px; 1px #E2E8F0; no rest shadow; hover 0 4px 14px rgba(15,23,42,.08), border #CBD5E1 | — | — |
| 15 | Card pending / waiting | — | #FFFBEB + border #FCD34D / #FAFAFA + #E2E8F0 | | | | |
| 16 | Therapist name h3 | 17px / 700 / 1.3 | #0F172A | — | — | — | `Str::title(name)` or `Your therapist` |
| 17 | Active / Inactive chip (in title row, gap .5rem) | 12px / 600 / 1.4 | #047857 on #ECFDF5, border #A7F3D0 / #475569 on #F1F5F9, border #E2E8F0 | pad .25rem .625rem | 999px | — | `Active` / `Inactive` |
| 18 | Therapist type | 14px / 400 / 1.4 | #64748B | mt 2px | — | — | type or `Therapist` |
| 19 | Contact `<details>` (collapsed by default) | summary 14px / 600 | #475569 | summary min-h 44px, pad-block .65rem; mt .5rem | — | browser marker | `Contact therapist` |
| 20 | Contact links | 13px / 400 / 1.45, min-h 48px | #475569 | li gap 8px, link gap 6px | — | phone/mail svg 16px stroke 2 | `@phoneDisplay(phone)`, email |
| 21 | Tag row | — | — | mt .5rem, gap 6px | — | — | — |
| 22 | Tags | 11px / 600 / 1.2, pad 5px 10px, 999px | approved #475569/#F1F5F9/#E2E8F0; pending #92400E/#FFFBEB/#FDE68A; countdown #9A3412/#FFF7ED/#FED7AA (expired #B91C1C/#FEF2F2/#FECACA); waiting = pending colours | | | | `Access approved`, `Pending approval`, countdown, `Waiting for therapist` |
| 23 | Case count row (approved) | 13px / 600 | #475569 | pad-block .5rem, mt .75rem, gap 8px | — | folder svg 14px #64748B | `No cases yet` or `{n} case(s) on record` |
| 24 | Actions row | — | — | mt .75rem, gap .5rem; buttons flex 1, min-h 48px | — | — | — |
| 25 | Buttons | tm-btn (base not in extract) | primary #FFF on #0EA5E9 (hover #0284C7) | | | | `View treatment` (aria `View treatment cases with {name}`), `View past record` (cancel style), `Decline` (ghost), `Approve` (primary), `Expired` / `Awaiting access` (disabled ghost) |
| 26 | Compact empty (approved, 0 cases) | title 15px / desc 13px (assumed `.tl-empty-state--compact`) | #111827 / #6B7280 | pad 1.5rem 1rem | | none | `No records yet` / `Cases and shared reports will appear here once your therapist adds them.` |
| 27 | Empty (no therapists) | title 16px/600, desc 14px | #111827 / #6B7280 | pad 4rem 1.25rem | icon wrap 1rem radius, bg #F3F4F6 | heroicon document-text 2rem | `No reports yet` / `Your therapist hasn't shared any reports with you yet. Reports will appear here once they're available.` + badge `Waiting for therapist` (12px/600 #92400E, 6px dot #F59E0B) |

Dark overrides (`dark-overrides.css`, all `!important`): page #0f172a; cards, notices, banner and stat tiles bg #111c34 with border rgba(255,255,255,.28) and hover #182744; text #fff; muted text #a8b7cc; tags #1f3354; active chip #12392f/#6ee7b7; primary button #2563eb with border #60a5fa.

### 4.2 States

| State | Filament | React BR |
|---|---|---|
| Loading | none (server render), buttons `wire:loading` disabled | PageSkeleton + busy "Loading…" |
| No therapists | empty state #27 | same copy; badge without the dot |
| Pending | amber card, tags, Decline + Approve | same copy, **no amber tint** |
| Pending expired | red `Expired` tag + disabled `Expired` | same |
| Declined | filtered out (Reports.php:66-72), so unreachable | filtered server-side, unreachable |
| Waiting (not_applicable) | grey card, disabled `Awaiting access` | same copy, no grey tint |
| Guardian | banner `Viewing: X's account` (straight apostrophe) | Alert `Viewing:` + `X’s account` (curly) |
| Load error | Laravel error page | ErrorState `Couldn’t load this` / `Check your connection and try again.` / `Try again` |
| Approve toast | success `Reports access approved` | same (+ danger `Reports access could not be approved` on failure) |
| Decline toast | warning `Reports access declined` / `Reports from this therapist will not appear in your portal.` | same |
| Dismiss | silent | silent (+ failure toast) |

### 4.3 Interactions (Reports.php)

| Method | Guards | Writes | Audit | Notification |
|---|---|---|---|---|
| `mount()` 33-46 | isPatient else 403; once per session (`patient_portal_promoted_{id}`) | NotApplicable → Pending, `pending_since=now()`, notifies therapist | none | — |
| `approveAccess($patientId)` 232-245 | findOrFail; `authorize('updateReportsAccess')` (PatientPolicy::view); service `userOwnsPatient` else 403; no-op unless Pending | status approved; queues case-report emails for closed injuries with a report not yet emailed | `patient.reports_access_approved` | success `Reports access approved` (shown even on no-op) |
| `declineAccess` 247-261 | same | status declined | `patient.reports_access_declined` | warning, see above |
| `dismissCareTeamNotice` 263-275 | silent return if not visible; then authorize + userOwnsPatient | `care_team_notice_dismissed_at` | none | — |
| `pendingCountdown` 185-218 | read only | — | — | `Expired` after 7 days, else `N minute(s)` / `hour(s)` (<48 h) / `day(s)` + ` remaining to approve` |

Fields read: patient (`id, user_id, therapist_id, reports_access_status, pending_since, care_team_notice_dismissed_at`), therapist user (`first_name, last_name, phone, email, therapistProfile.type`), ward `user.first_name`, `therapist_linked` unread notifications, aggregates (active relationships, injury counts, `patient_document` count).

### 4.4 React HomePage vs Filament: differences

| Area | React | Filament |
|---|---|---|
| Guardian banner | neutral Alert, role=alert, no icon/tint | orange banner + left accent + icon |
| Notices | one bordered List with outline h-8 buttons | separate cards with left accent, 12px pill button |
| Title | 20px / 600 (`text-page-title`) | 28px / 700 / 1.3 |
| Subtitle | 14px #667085, mt 4px | 16px #475569, mt .35rem, max 70ch |
| **Extra header button** | `Book an appointment` when `canBook` | not on main |
| Stats | inline SummaryStrip with `·` separators, aria `Your treatment` | 3 bordered tiles, 24px values, aria `Care team summary` |
| Section heading | `h2` with value `" Your care team"` (**leading space bug**, en/patient.json:112) | `p` 16px/700, 20px icon |
| Grid | 1 col / 2 cols ≥768, gap 16px | auto-fit min 20rem, gap 12px |
| Card | radius 12px, border #E5E7EB, shadow-card at rest, header divider, h2 16px/600 | no rest shadow, no divider, h3 17px/700 |
| Chips/tags | kit Badge tones, status badges placed above contact | Filament chip colours, 11–12px, status chip in title row |
| Pending/waiting card tint | none | #FFFBEB / #FAFAFA |
| Contact | always visible, no `Contact therapist` disclosure | collapsed `<details>` |
| 0 cases | compact empty only; **`No cases yet` text missing** | row + compact empty |
| Case count plural | hard-coded `${n} cases on record` (HomePage.tsx:203) | Str::plural |
| Buttons | h-9 (36px), no `touch` prop, below 44px on phones | min-h 48px, flex 1 |
| Empty state | default EmptyState (24px icon, h3 18px/500) | `EmptyState appearance="physio"` already mirrors Filament but isn't used |
| Page gap / width | gap-6, no max width | 1.25rem / 1rem, max 1200px |
| Primary | #0369A1 (`patient.css:12` says it was chosen for WCAG AA) | #0EA5E9 |
| Direction | no physical classes | Filament uses physical `border-left` (banner, notices, stat divider). The port must use `border-inline-start` |

### 4.5 Endpoint: **exists**, covers every field Filament reads

`GET /api/patient/home` and `POST /api/patient/relationships/{patient}/approve|decline|dismiss-notice` (routes/api.php:448-460, middleware `EnsureUserIsPatient`), in `Api/Patient/PatientHomeController.php`, with `PatientHomeResource`. Checks: viewer must be a patient (PatientRecords::viewer), `EncryptedId::decode` returns 404 on a bad id, `Gate updateReportsAccess` + `userOwnsPatient`, no-op unless Pending. It writes the same audit actions as Filament. `show` also does the once-per-session promotion (a write on GET, same as Filament `mount`). The only extra field is `canBook`.

---

## 5. Therapist detail and Case detail (incl. inline PDF routes)

This is the reader's full table, kept as written. IDs: `M-*` = main extract, `B-*` = this branch (index below). One correction to the prompt: **main has no closed-case report banner**. `.cd-report-banner` CSS exists but no Blade renders it. Case download sits in the pain stats row (or a fallback row), and no UI links the case-level inline View on either side.

### 5.1 Source index (IDs used in tables)

**Main (Filament)**, root `/tmp/claude-1000/-home-user-myproject/33c935e7-7160-4c66-a4af-8237b1bff03b/scratchpad/main-src`:
- `M-TD` = `.../app/Filament/Patient/Pages/TherapistDetail.php`
- `M-CD` = `.../app/Filament/Patient/Pages/CaseDetail.php`
- `M-REPORTS` = `.../app/Filament/Patient/Pages/Reports.php` (`getSlug` returns `''`, so Home is `/patient-dashboard`, lines 53-55)
- `M-TD-BLADE` = `.../resources/views/filament/patient/pages/therapist-detail.blade.php`
- `M-CD-BLADE` = `.../resources/views/filament/patient/pages/case-detail.blade.php`
- `M-CD-CSS` = `.../public/css/filament/Patient/Pages/case-detail.css`
- `M-TD-CSS` = `.../public/css/filament/Patient/Pages/therapist-detail.css`
- `M-PP-CSS` = `.../public/css/filament/Patient/patient-panel.css` (`--pt-*` tokens 7-81; admin-page-header 170-268; section 324-359)
- `M-TX-CSS` = `.../public/css/filament/Patient/treatment-experience.css` (overrides; loaded via `.../resources/views/filament/patient/styles.blade.php:14`)
- `M-DARK-CSS` = `.../public/css/filament/Patient/Pages/dark-overrides.css`
- `M-PANEL` = `.../app/Providers/Filament/PatientPanelProvider.php` (view closures 85-95 and 97-107; export routes 109-112)
- `M-EXPORT` = `.../app/Http/Controllers/Exports/PatientExportController.php`
- `M-MANROPE` = `.../public/css/filament/shared/manrope.css` (dashboard title 28px/700, lines 22-23)

**Branch (React and backend)**:
- `B-TD` = `/home/user/myproject/resources/js/spa/pages/patient/TherapistDetailPage.tsx`
- `B-CD` = `/home/user/myproject/resources/js/spa/pages/patient/CaseDetailPage.tsx`
- `B-CASES-TS` = `/home/user/myproject/resources/js/spa/lib/api/patient/cases.ts`
- `B-HOME-TS` = `/home/user/myproject/resources/js/spa/lib/api/patient/home.ts` (`useTherapistDetail` 69-75)
- `B-ROUTER` = `/home/user/myproject/resources/js/spa/router.tsx` (176-177)
- `B-PANELS` = `/home/user/myproject/routes/panels.php` (111-118, 129-133)
- `B-API` = `/home/user/myproject/routes/api.php` (448-470)
- `B-VIEWCTL` = `/home/user/myproject/app/Http/Controllers/Exports/PatientReportViewController.php`
- `B-EXPCTL` = `/home/user/myproject/app/Http/Controllers/Exports/PatientExportController.php` (GET, queues and redirects)
- `B-APIEXP` = `/home/user/myproject/app/Http/Controllers/Api/Patient/PatientExportsController.php`
- `B-APICASE` = `/home/user/myproject/app/Http/Controllers/Api/Patient/PatientCaseController.php`
- `B-APITHER` = `/home/user/myproject/app/Http/Controllers/Api/Patient/PatientTherapistController.php`
- `B-REC` = `/home/user/myproject/app/Http/Controllers/Api/Patient/Support/PatientRecords.php`
- `B-GUARD` = `/home/user/myproject/app/Domains/PatientPortal/Services/PatientRecordAccessGuard.php`
- `B-VIEWSVC` = `/home/user/myproject/app/Domains/PatientPortal/Services/PatientReportViewService.php`
- `B-RENDER` = `/home/user/myproject/app/Domains/PatientPortal/Actions/RenderPatientCaseReportAction.php` (`execute(): string`, line 27)
- `B-RES-CASE` = `/home/user/myproject/app/Http/Resources/Patient/Cases/PatientCaseDetailResource.php`
- `B-RES-EX` = `/home/user/myproject/app/Http/Resources/Patient/Cases/PatientSessionExercisesResource.php`
- `B-RES-THER` = `/home/user/myproject/app/Http/Resources/Patient/Home/PatientTherapistDetailResource.php`
- `B-DATE` = `/home/user/myproject/app/Core/Support/DisplayDate.php`
- `B-REPO` = `/home/user/myproject/app/Domains/PatientPortal/Repositories/PatientPortalRepository.php`
- `B-REQEXP` = `/home/user/myproject/app/Domains/Exports/Actions/RequestPatientExportAction.php` (audit `patient.export_requested`, line 47)
- `B-DLCTL` = `/home/user/myproject/app/Http/Controllers/Exports/PatientExportDownloadController.php`
- `B-DLENG` = `/home/user/myproject/app/Domains/Exports/Support/ExportDownloadUrlEngine.php` (audit `downloaded`, 52-58)
- `B-TENANT` = `/home/user/myproject/app/Domains/Exports/Support/ExportTenantStrategy.php` (`patient()` prefix, line 74)
- `B-CHART` = `/home/user/myproject/resources/js/spa/styles/chart-palette.css`
- `B-PATCSS` = `/home/user/myproject/resources/js/spa/styles/patient.css` (primary, lines 10-20)
- `B-PALETTE` = `/home/user/myproject/resources/js/spa/styles/palette.css` (`--brand-patient` 11, `--dark-primary-patient` 38)
- `B-TOKENS` = `/home/user/myproject/resources/js/spa/styles/tokens.css` (`--radius` 99, `--text-page-title` 435, `--text-section-title` 437, `--shadow-card` 454)
- `B-BOOT` = `/home/user/myproject/bootstrap/app.php` (83-116: web/api middleware, `ErrorPageResponder`)
- Kit components under `/home/user/myproject/resources/js/spa/components/`: `common/layout/EntityHeader.tsx` (21-39), `common/layout/DetailHeader.tsx` (21-30), `common/Card.tsx` (25-80), `common/Badge.tsx` (34-64), `common/Button.tsx` (87-119), `common/DataTable.tsx` (158-172, 228-396), `common/SummaryStrip.tsx` (21-32), `common/ChartCard.tsx`, `common/EmptyState.tsx`, `common/DescriptionList.tsx` (26-39), `common/modal/FormModal.tsx` (112-123, 140-360), `common/ErrorState.tsx` (35-71), `common/layout/Page.tsx` (4-6), `common/canvas/charts/ChartJs.tsx` (40-89), `common/icons/Icon.tsx` (25-35), `ui/button.tsx` (39-43), `ui/card.tsx`, `ui/badge.tsx` (7), `ui/table.tsx` (70-83)
- `I18N-EN` = `/home/user/myproject/resources/js/generated/i18n/en/patient.json` (case_detail_page 15-71; therapist_detail_page 193-215)
- `I18N-AR` = `/home/user/myproject/resources/js/generated/i18n/ar/patient.json` (same keys)
- Tests: `/home/user/myproject/resources/js/spa/pages/patient/TherapistDetailPage.test.tsx`, `.../CaseDetailPage.test.tsx`, `.../PatientTrail.test.tsx`

---

### 5.2 Therapist detail: `/patient-dashboard/therapist/{encryptedPatientId}`

#### 2.1 Filament (main) element table

Format: element, then type (size / weight / line-height / colour), then box (padding, margin, gap, radius, border, shadow), icon, exact copy, source. Values are the cascade result: `M-TX-CSS` overrides `M-TD-CSS` where both apply.

| # | Element | Type | Box | Icon | Exact copy | Source |
|---|---|---|---|---|---|---|
| 1 | Back link (<768px only) | 14px / 600 / lh normal / `--pt-primary` #0EA5E9; min-h 44px | hidden at >=768px | none | "← Back to your treatment" | M-TD-BLADE:29; M-TX-CSS:147-150, 163 |
| 2 | Breadcrumb (>=768px only) | shared `x-ui.breadcrumb` (not in extract) | n/a | n/a | Home › therapist name (raw trimmed, not Str::title) | M-TD-BLADE:30; M-TX-CSS:156, 164; M-TD:57-79 |
| 3 | Title (h1, via `x-ui.admin-page-header`) | 28px / 700 (`--tl-type-dashboard-*`), 24px / 700 below 768px; lh 1.3; letter-spacing -0.03em; `--pt-text` #0F172A; `overflow-wrap:anywhere` | header is a column <768px (gap 0.6rem), row >=768px (gap 1rem) | none | `Str::title(first last)`; fallback "Your therapist" | M-TD-BLADE:13-17, 32-35; M-PP-CSS:170-222; M-TX-CSS:12-15, 175; M-MANROPE:22-23 |
| 4 | Subtitle | 16px / 400 / lh 1.5 / `--pt-text-secondary` #475569; margin-top .35rem; max-width 70ch | n/a | none | therapist type value (`therapistProfile.type`), fallback "Therapist" | M-TD-BLADE:18, 24; M-PP-CSS:224-230; M-TX-CSS:16-19 |
| 5 | Header badges | 12px / 600 / lh 1.2; padding .25rem .625rem; radius 999px; 1px border; gap .35rem | n/a | none | "Active" (success: bg #ECFDF5, text #047857, border #A7F3D0) or "Inactive" (muted: text `--pt-text-secondary`, bg `--pt-surface-subtle` #F1F5F9, border `--pt-border`); "Access approved" (muted) | M-TD-BLADE:36-45; M-TX-CSS:84-91; M-PP-CSS:246-268 |
| 6 | Contact disclosure `details` | summary 14px / 600; min-h 44px; padding-block .65rem; cursor pointer; text `--pt-text-secondary`; margin-top -.75rem | collapsed by default | none | summary "Contact therapist"; links "Call {formatted phone}" (tel:) and "Email {email}" (mailto:); links min-h 48px, column stack | M-TD-BLADE:48-58; M-TX-CSS:92-99, 33-36 |
| 7 | Section label (p, not a heading) | 16px / 700 / lh normal; `--pt-text`; no uppercase; letter-spacing normal; margin 0; flex gap 6px; folder icon 14x14, stroke 1.5 | margin 0 | folder 14px | "Treatment cases" | M-TD-BLADE:60-66; M-TX-CSS:20-27; M-TD-CSS:25-39 |
| 8 | Group heading (h2) | 15px / 600; `--pt-text`; count span 14px `--pt-text-muted` | margin 1rem 0 .75rem; flex gap .5rem | none | "Active treatment <n>" (if any); "Past treatment <n>" (if any) | M-TD-BLADE:69-74; M-TX-CSS:100-104 |
| 9 | Case list | n/a | flex wrap, gap .75rem; cards `flex: 1 1 16rem`, min-width min(100%,15rem) | none | n/a | M-TD-CSS:41-54 |
| 10 | Case card (article) | n/a | padding 1rem (overridden from .75rem/.875rem); column layout, stretch; radius 12px (.75rem); 1px `--pt-border` #E2E8F0; bg `--pt-surface` #FFF; shadow `--pt-shadow-xs`; hover border #CBD5E1 and shadow 0 4px 14px rgba(15,23,42,.08) | none | n/a | M-TD-BLADE:83; M-TD-CSS:47-66; M-TX-CSS:105 |
| 11 | Case title (h3) | 17px / 600 / lh 1.3; `--pt-text` | n/a | none | `title` or "Untitled case" | M-TD-BLADE:86; M-TD-CSS:80-86; M-TX-CSS:106 |
| 12 | Status badge (same row as title, wraps, gap .375rem .5rem) | 12px / 600 / lh 1.2; letter-spacing .02em; padding .25rem .625rem; radius 999px; 1px border. Active: bg #ECFDF5, text #047857, border #A7F3D0. Closed: bg `--pt-surface-subtle`, text `--pt-text-secondary`, border `--pt-border` | n/a | none | "Active" or "Closed" (`on_hold` also shows "Closed") | M-TD-BLADE:87-93; M-TD-CSS:73-109; M-TX-CSS:84-91 |
| 13 | Meta line | 14px / lh 1.6 / `--pt-text-secondary` | margin-top .25rem | none | active: "Since {M d, Y}"; closed: "Closed {M d, Y}" (or "—"); separator "·" (#CBD5E1, margin 0 .25rem); then "No sessions" or "{n} session(s)" (Str::plural) | M-TD-BLADE:95-107; M-TD-CSS:111-121; M-TX-CSS:107 |
| 14 | Latest session line | same as 13 | n/a | none | "Latest session: {M j, Y}" (note: day not zero-padded) | M-TD-BLADE:108-110 |
| 15 | Case button (link) | min-h 48px (tm-btn); width 100%; 15px / 600 (font-size .9375rem); bg `--pt-primary-soft` #E0F2FE; text `--pt-primary`; border `--pt-primary-border` #BAE6FD; padding 0 .75rem; centred | n/a | none | "View sessions & progress" (ghost style) | M-TD-BLADE:112-117; M-TD-CSS:123-131; M-TX-CSS:33, 108 |
| 16 | Empty state | `x-ui.empty-state` (size not in extract) | n/a | folder | "No cases yet" / "Cases opened by your therapist will appear here." | M-TD-BLADE:122-128 |
| 17 | Page container | gap 1.25rem (1rem <768px); padding-bottom 1rem; max-width 1200px, margin auto at >=768px | n/a | n/a | n/a | M-TX-CSS:8-11, 165, 176; M-TD-CSS:10-18 |
| 18 | Breakpoint note | the Filament case list is a flex row of cards at all widths | n/a | n/a | n/a | M-TD-CSS:41-54 |

#### 2.2 Therapist states

| State | Filament (main) | Source |
|---|---|---|
| Loading | none (server render) | n/a |
| No cases | "No cases yet" + "Cases opened by your therapist will appear here." (folder icon) | M-TD-BLADE:122-128 |
| No closed cases | "Past treatment" group omitted silently (`@continue`). No message. | M-TD-BLADE:69-73 |
| No active cases | "Active treatment" group omitted. Header badge "Inactive". | M-TD-BLADE:19, 39-42 |
| Only `on_hold` cases | `isCaseActive` is false (only `status === 'active'` counts), so header shows "Inactive"; `on_hold` cards go under "Past treatment" with a "Closed" badge | M-TD-BLADE:19, 71, 78, 92 |
| Report not yet available | not applicable to this page | n/a |
| Empty session list | not applicable to this page (only counts) | n/a |
| Non-patient user | 403 | M-TD:37 |
| Patient id unknown or not decodable | 404 | M-TD:41-42; `app/Core/Support/EncryptedId.php:18-21` (decode aborts 404) |
| Not owner of relationship | 403 (`userOwnsPatient`) | M-TD:44-47 |
| Access not approved | 403 | M-TD:49-52 |

#### 2.3 Therapist interactions

| Action | Filament (main) | Checks | Audit | Redirect or response |
|---|---|---|---|---|
| Mount | `auth()->user()->isPatient()` 403, then decode, `findPatientById` 404, `userOwnsPatient` 403, `reports_access_status === Approved` 403 | `M-TD:37-52`; repository `B-REPO` `userOwnsPatient` (ownership via user or active guardian) | none | renders |
| "View sessions & progress" | plain `<a>` to the case page | none beyond case mount | none | GET `/patient-dashboard/case/{enc}` |
| Contact links | `tel:` / `mailto:` | none | none | native |

#### 2.4 React therapist: element table (match and diff)

| # | Element | React (`B-TD`) | Match? | Diff |
|---|---|---|---|---|
| 1 | Back link | `BackLink` (ghost sm, chevron 16px) at top of `EntityHeader`, shown at all widths (`B-TD:59, 68-70`) | Partial | Filament shows it <768px only. Chevron is not mirrored under RTL (`EntityHeader.tsx:24` passes no `mirrored`). |
| 2 | Breadcrumb | `usePageMeta`: Home › `pageTitle` (`B-TD:33-39`), rendered by shell header | Yes (copy) | Filament renders it in body >=768px only |
| 3 | Title h1 | `DetailHeader`: `text-page-title font-semibold` = 20px / 28px / 600 (`B-TOKENS:435-436`) | No | Filament 28px/700 (desktop), 24px/700 mobile |
| 4 | Subtitle (type) | `text-sm text-muted-foreground` (`DetailHeader.tsx:25`) | No | Filament 16px, `--pt-text-secondary` |
| 5 | Badges | "Active"/"Inactive" (success/neutral), "Access approved" (neutral), plus "File number {no}" (neutral) (`B-TD:72-80`) | Partial | File-number badge does not exist in Filament. Badge is `text-xs font-medium px-2 py-0.5` (`ui/badge.tsx:7`), not 600 with .625rem padding. |
| 6 | Contact | `Card` titled "Contact therapist", always open, `DescriptionList` 2 cols with labels Phone / Email; values use `truncate` (`B-TD:46-55, 84-88`; `DescriptionList.tsx:32`); whole card hidden if no contact | No | Filament: collapsed `details`, link text "Call …" / "Email …", `overflow-wrap:anywhere` (no truncation) |
| 7 | "Treatment cases" heading | `<h2>` with no class (`B-TD:91`) | No | Filament 16px/700 `p` with folder icon. React h2 relies on Tailwind preflight (assumed to reset to body size and weight). |
| 8 | Group heading | `<h3>{label} ({n})</h3>`, no class (`B-TD:102-105`) | No | Filament `h2` 15px/600 with count in a span (14px muted), margin 1rem 0 .75rem |
| 9 | Case card | kit `Card` (`B-TD:108-128`): radius `rounded-lg` = `--radius` 0.75rem; border token; shadow `--shadow-card`; header px-4 py-3 border-b; title `text-section-title` 16px/24px semibold as `h2` | Partial | Filament 17px title on a padded (16px) card, no header/body split; React has no hover shadow |
| 10 | Grouping logic | `(status==='closed') === (group==='closed')` (`B-TD:97`): `on_hold` lands in **Active** | No | Filament puts `on_hold` in **Past** (`M-TD-BLADE:71`) |
| 11 | Status badge | body `Badge`: success "Active", neutral "Closed", warning "On hold" (`B-TD:120-122`) | No | Filament: beside title, Active/Closed only (no on_hold badge) |
| 12 | Meta line | `<p>` no class: "{Since|Closed} {date} · {sessionLabel}" (`B-TD:123-125`). `sessionLabel()` returns hard-coded English "No sessions" / "session(s)" (`B-TD:20-25`) | Partial | Dates are `M j, Y` (API `DisplayDate::FORMAT`, `B-RES-THER:58-59`), Filament `M d, Y` (padded) |
| 13 | Latest session | `<p>` "Latest session: {date}" (`B-TD:126`) | Yes (copy) | Non-padded date (`B-RES-THER:61`) |
| 14 | Case action | `Button` secondary (outline, h-9, text-sm) in `CardFooter` (border-top, full row) (`B-TD:111-117`) | No | Filament: ghost link, primary-soft fill, 15px, min-h 48px, full width in body |
| 15 | Empty state | `EmptyState` FolderIcon, same copy (`B-TD:93-94`) | Yes | kit default styling |
| 16 | Layout | `Page` gap-6 (24px), no max width (`Page.tsx:5`) | No | Filament gap 20px (16px mobile), max 1200px at >=768px, padding-bottom 1rem |
| 17 | Case grid | `grid gap-3`, one column (`B-TD:106`) | No | Filament flex-wrap, 2-3 columns (16rem min) |
| 18 | Page title / breadcrumb label | `pageTitle` raw; therapist header uses `therapist.name` (Str::title) (`B-RES-THER:41-43`) | Yes | matches Filament (raw breadcrumb, title-cased header) |

#### 2.5 Therapist endpoints on this branch

| Need | Route (`B-API`) | Controller and resource | Fields present | Coverage |
|---|---|---|---|---|
| Therapist page data | `GET /api/patient/relationships/{patient}` (`B-API:457`) | `PatientTherapistController::show` (`B-APITHER:18-23`), `PatientTherapistDetailResource` | `pageTitle`, `therapist{name,type,phone,phoneDisplay,email}`, `fileNo`, `isActive`, `cases[{encryptedId,title,status,injuryDate,endDate,sessionCount,latestSessionDate}]` | **exists** (semantics differ: `isActive` counts `on_hold`; dates non-padded; `fileNo` extra) |
| Access checks | `PatientRecords::relationship` to `PatientRecordAccessGuard::patient` (`B-REC:35-38`, `B-GUARD:27-34`) | `findPatientById` 404; `userOwnsPatient` 403; approved 403 | n/a | matches main order |

---

### 5.3 Case detail: `/patient-dashboard/case/{injuryId}`

#### 3.1 Filament (main) element table

| # | Element | Type | Box | Icon | Exact copy | Source |
|---|---|---|---|---|---|---|
| 1 | Back link (<768px only) | as therapist #1 | n/a | none | "← Back to treatment cases" | M-CD-BLADE:56; M-TX-CSS:147-150, 163 |
| 2 | Breadcrumb (>=768px) | shared `x-ui.breadcrumb` | n/a | n/a | Home › therapist (raw name, or "Therapist") › case title (or "Case") | M-CD-BLADE:57; M-CD:86-100 |
| 3 | Title h1 | as therapist #3 | as therapist #3 | none | `title` or "Untitled case" | M-CD-BLADE:65-68 |
| 4 | Subtitle | as therapist #4 | as therapist #4 | none | active: "Active since {M d, Y}"; otherwise (incl. `on_hold`): "Closed {M d, Y}" (or "—") | M-CD-BLADE:60-62 (`$isActive = status === 'active'`, line 15) |
| 5 | Header badge | as therapist #5 | as therapist #5 | none | "Active" (success) or "Closed" (muted). `on_hold` shows "Closed". | M-CD-BLADE:70-76 |
| 6 | Treatment summary | `section.pt-treatment-summary` (aria-label "Treatment activity"): grid 1fr 1.3fr, gap 1rem, padding 1rem, radius 14px, bg `--pt-primary-soft`, border `--pt-primary-border`. Second cell padding-left 1rem and border-left 1px `--pt-primary-border`. Value 28px / 700 / lh 1.3 / `--pt-text` (date variant 16px). Label 13px / `--pt-text-secondary`. | see left | none | value "{n}" + "{Session|Sessions} recorded"; "{M j, Y}" or "No sessions yet" + "Latest session" | M-CD-BLADE:80-89; M-TX-CSS:109-117 |
| 7 | Pain stats row (only if `sessionsWithPainData > 0`) | flex wrap, gap .75rem, align center; section gap 1rem | n/a | none | n/a | M-CD-BLADE:94-112; M-CD-CSS:598-610 |
| 7a | Stat tile | padding .625rem 1rem; 1px `--pt-border`; radius 10px; bg `--pt-surface`; shadow 0 1px 2px rgba(15,23,42,.04); min-width 9rem. Value 22px / 700 / lh 1.2, tabular nums. Label 11px / 600 / uppercase (text-transform), letter-spacing .04em, `--pt-text-muted`, lh 1.4 | n/a | none | "{n} {Session|Sessions} with pain data" | M-CD-CSS:647-674 |
| 7b | Download button (closed, in the stats row) | padding 7px 14px; 1px `--pt-border`; radius 8px; bg `--pt-surface`; 13px / 600; text `--pt-primary`; gap .375rem; margin-left auto; nowrap. Hover bg #EBF4FA, border `--pt-primary`, text `--pt-primary-dark`. | n/a | download svg 14x14 stroke 1.5 | "Download case report" (title "Download full case report PDF") | M-CD-BLADE:101-112; M-CD-CSS:613-639 |
| 8 | Pain chart card (only if `hasChart`) | padding 1rem 1.125rem 1.125rem; 1px `--pt-border`; radius 12px; bg `--pt-surface`; shadow 0 1px 3px rgba(15,23,42,.05), 0 1px 2px rgba(15,23,42,.03) | margin-bottom n/a | none | n/a | M-CD-BLADE:115-136; M-CD-CSS:677-695 |
| 8a | Chart head | label 13px / 600 / #334155 "Pain progression"; sub 12px / `--pt-text-muted` "Before and after pain levels across sessions"; head margin-bottom .875rem | n/a | none | as shown | M-CD-BLADE:117-119; M-CD-CSS:697-712 |
| 8b | Canvas wrapper | height 180px, position relative; canvas 100% x 100% | n/a | none | aria-label "Pain levels before and after across your treatment sessions" | M-CD-BLADE:121-127; M-CD-CSS:714-723 |
| 8c | Chart colours (light) | before `#d4846a`, after `#4cae93`, soft 10% alpha, grid rgba(0,0,0,.05), tick #64748b, tick-soft #94a3b8, text-muted #6b7280, tooltip bg #fff, text #0f172a, border #e5e7eb. Dark: `.dark .cd-pain-chart-card` overrides (see Section 5). | n/a | none | n/a | M-CD-CSS:677-688, 725-733 |
| 8d | Chart options | y: max 10, stepSize 1, ticks 11px/500; x: ticks 11px/600, maxTicksLimit 8; legend bottom/start, 12px/500, boxWidth 8, padding 18; tooltip padding 10/12, radius 8, title 12px/600, body 12px/500; `afterBody` "Progression: {x}" | n/a | none | legend "Pain before" / "Pain after" | M-CD-BLADE:571-812 (chart block 665-782) |
| 9 | Fallback download row (closed, no pain data) | flex, justify end; same button as 7b | n/a | as 7b | as 7b | M-CD-BLADE:140-153; M-CD-CSS:642-645 |
| 10 | Section heading "Session history" | `h2.cd-section-label`: 16px / 700 / `--pt-text`, margin 0, flex gap 6px | heading row flex wrap, space-between, gap .5rem, margin-bottom .875rem | calendar 14x14 stroke 1.5 | "Session history" | M-CD-BLADE:155-162; M-TX-CSS:20-27, 118 |
| 11 | Hint (right of heading) | 14px / lh 1.5 / `--pt-text-secondary`; margin .25rem 0 0 | n/a | none | "Newest {shown} of {total}" if capped (total > 100), else "Newest first" | M-CD-BLADE:163-169; M-TX-CSS:119; M-CD:162; `B-PORTAL` `PortalCaseDetailLimits::MAX_SESSIONS=100` |
| 12 | Session table (desktop) | container: radius 12px, 1px `--pt-border`, bg `--pt-surface`, shadow `--pt-shadow-xs`, overflow-x auto. **Visible only >=1200px** (below 1199px it is hidden). | n/a | none | n/a | M-CD-BLADE:172-257; M-CD-CSS:119-125; M-TX-CSS:158-161 |
| 12a | Table text | `table` 13px; thead bg #F8FAFC, border-bottom 1px `--pt-border`; th padding 10px 14px, left-aligned, 11px / 600 / uppercase / letter-spacing .04em / `--pt-text-muted` (no wrap). td padding 12px 14px, colour #334155, border-top 1px #F1F5F9, nowrap; first row no top border; row hover #FAFBFC | n/a | none | headers: "Date", "Duration", "Exercises", "Payment", "Actions" | M-CD-CSS:127-162; M-CD-BLADE:176-182 |
| 12b | Date cell | pain dot 8px circle, margin-right .375rem: red `#EF4444` (>=7), amber `#F59E0B` (>=4), green `#22C55E` (<4), neutral `#CBD5E1` (null). Then block line "Session {n}" (12px / `--pt-text-muted`, margin-bottom .25rem) then date "M d, Y" | n/a | none | "Session {n}" + date (padded) | M-CD-BLADE:191-202; M-CD-CSS:739-753, 144 |
| 12c | Duration cell | nowrap | n/a | none | "{n} min" or "—" | M-CD-BLADE:203 |
| 12d | Exercises cell | normal wrap, max-width 200px, break-word | n/a | none | names joined ", " or "—" | M-CD-BLADE:204; M-CD-CSS:164-168 |
| 12e | Payment cell | pill: 12px / 650 (overridden from .6875rem), letter-spacing .02em, padding .3rem .7rem, radius 999px, 1px border, gap .375rem, 6px dot. **Paid**: bg #ECFDF5, text #047857, border #A7F3D0, dot #10B981. **Not paid**: bg #FEF2F2, text #B91C1C, border #FECACA, dot #EF4444, 2.4s pulse box-shadow (disabled by treatment-experience, `prefers-reduced-motion` also off). | n/a | dot 6px | "Paid" / "Not paid" | M-CD-BLADE:205-214; M-CD-CSS:174-240; M-TX-CSS:120-121; M-DARK-CSS:225-250 |
| 12f | Actions cell | width 148px (overridden to auto); right-aligned (physical `text-align:right`) | n/a | none | n/a | M-CD-BLADE:215-252; M-CD-CSS:242-251; M-TX-CSS:128 |
| 12g | Action buttons (3) | overridden: min-height 48px; padding .625rem .75rem; 14px / 600 / lh 1.4 / `--pt-primary`; bg `--pt-surface`; 1px `--pt-border`; radius 8px; gap .375rem; hover bg #E8F2F8, border #B8D4E8 | flex-wrap, gap 4px, justify end | eye / download / list icons, 16x16, stroke 1.5 | "View report" (link, target _blank, title "View session report"); "Download PDF" (link, title "Download session report"); "Exercises" (button, aria-label "View exercises") | M-CD-BLADE:215-250; M-CD-CSS:253-274; M-TX-CSS:122-127, 33 |
| 13 | Session cards (<1200px) | `article.cd-session-card`: padding 1rem; gap 1rem; radius 16px; 1px `--pt-border`; bg `--pt-surface`; shadow `--pt-shadow-xs` | flex column gap 1rem (container) | none | n/a | M-CD-CSS:281-294; M-TX-CSS:129, 160 |
| 13a | Card head | label 13px / `--pt-primary`, not uppercase, margin-bottom .375rem: dot + "Session {n}" + " · Latest" (first only). Title `p` 18px / 600 / `--pt-text`: date "M d, Y". Payment pill on the right. | n/a | dot | as shown | M-CD-BLADE:276-289; M-CD-CSS:296-320; M-TX-CSS:130-134 |
| 13b | Card details | `dl` flex column, gap .75rem; dt 13px / `--pt-text-secondary`; dd 16px / `--pt-text-secondary`; "Duration" (dt) and "Exercises" (full width) | n/a | none | "Duration", "Exercises" | M-CD-BLADE:291-300; M-TX-CSS:135-137 |
| 13c | Card actions | grid 2 cols, gap .5rem; border-top 1px (colour `--pt-border`); padding-top .75rem. The "Exercises" button is forced to full width in grid row 1, so "View report" and "Download PDF" fall to row 2. | justify end | as 12g | as 12g | M-CD-BLADE:302-339; M-CD-CSS:345-352; M-TX-CSS:138-143 |
| 14 | Empty session list | `x-ui.empty-state` | n/a | calendar-days | "No sessions yet" / "Sessions for this case will appear here once your therapist logs them." | M-CD-BLADE:343-349 |
| 15 | Session exercises modal | `x-form-modal` title "Session exercises"; subtitle "Sets, reps, and attachments for this session."; dialog id `patient-session-exercises`; modal class `cd-exercises-modal` (width not in extract); body padding .625rem 1rem .75rem 1.25rem, overflow-y auto; footer `.tm-footer` padding-block 1rem with "Close" button (cancel style) | n/a | none | as shown | M-CD-BLADE:352-360, 558-566; M-CD-CSS:355-377; M-TX-CSS:194 |

#### 3.2 Closed-case report banner (View / Download)

| Element | Filament (main) | React (branch) |
|---|---|---|
| Banner container | **Not rendered.** `.cd-report-banner` CSS exists (`M-CD-CSS:54-95`, responsive 575-583, `M-TX-CSS:145, 192-193`) but no blade uses it. Dead CSS. | none |
| View (case) | none in any UI. Route exists only at `M-PANEL:85-95` (`filament.patient.report.case.view`). | none (no case-level `viewPath` in API) |
| Download (case) | "Download case report" in the stats row or fallback row (see 7b, 9) | "Download case report" in EntityHeader actions (`B-CD:335-339`), queued via POST |

#### 3.3 Case states

| State | Filament (main) | Source |
|---|---|---|
| Loading | none (server render) | n/a |
| No sessions | summary "No sessions yet"; pain section hidden; session section shows empty state. If closed, the fallback download row still appears. | M-CD-BLADE:86, 140-153, 343-349 |
| No pain data | pain section hidden; closed case gets fallback download row | M-CD-BLADE:94, 140 |
| Active case | no download control anywhere | M-CD-BLADE:101, 140 |
| Closed case | download control shown | M-CD-BLADE:101-112, 140-153 |
| On hold | treated as **closed**: "Closed" badge, "Closed {end_date}", download control shown. The click then returns 403 because the export requires `status === 'closed'`. | M-CD-BLADE:15, 60-76; M-EXPORT:45-48 |
| Capped (>100 sessions) | hint "Newest {shown} of {total}" | M-CD-BLADE:164-165 |
| Exercises: no session selected | "Select a session" / "Choose Exercises on a session row to load details." (compact) | M-CD-BLADE:365-371 |
| Exercises: none recorded | "No exercises yet" / "No exercises recorded for this session." (heart icon) | M-CD-BLADE:546-552 |
| Session notes / feedback / treatment | rendered only if filled | M-CD-BLADE:381-402 |
| Report not yet available | no state (export is synchronous on main) | M-EXPORT:23-57 |
| 403 | non-patient; not owner; access not approved; active case on closed-only route; exports not closed | M-CD:49-72; M-EXPORT:32-48 |
| 404 | bad id; unknown injury; no relationship; session not in this case | M-CD:51-62; M-CD:162-178; M-EXPORT:34-38 |

#### 3.4 Filament interactions and audit

| Action | Route / handler | Checks | Audit action | Response |
|---|---|---|---|---|
| Download case report | GET `/patient-dashboard/exports/case/{id}` → `PatientExportController::caseReport` (`M-EXPORT:23-57`) | isPatient 403; injury 404; relationship 404; `userOwnsPatient` 403; approved 403; `status === 'closed'` 403 | `patient.case_report_downloaded` (subject injury) | streams PDF, filename `case-report-{id}-{Y-m-d}.pdf` (`M-EXPORT:53-56`) |
| Session "View report" | `target=_blank` GET `/patient-dashboard/view/session/{id}` (`M-PANEL:97-107`) → `PatientReportViewService::getSessionReportForViewing` (shared) | session 404; injury 404; relationship 404; owner 403; approved 403 (no closed check) | `patient.session_report_viewed` | inline PDF |
| Session "Download PDF" | GET `/patient-dashboard/exports/session/{id}` → `PatientExportController::sessionReport` (`M-EXPORT:59-92`) | session 404; injury 404; relationship 404; owner 403; approved 403 | `patient.session_report_downloaded` (subject session) | streams `session-report-{id}-{Y-m-d}.pdf` |
| Exercises button | Livewire `openSessionExercises` (`M-CD:162-178`) | isPatient 403; id > 0 else 404; session must be in the listed case (<=100) else 404; `findSessionForPortalExercisesModal` else 404 | none | modal opens after wire call |
| Document (image or file) | Livewire `exerciseDocumentUrl(id, download)` (`M-CD:149-160`) → `ExerciseDocumentService::temporaryUrlForPatient` | isPatient; patient and injury ids passed | none | `window.open(url,'_blank','noopener,noreferrer')` (`M-CD-BLADE:45-51`); download only for non-images |
| Watch video | plain external `<a target=_blank rel="noopener noreferrer">` (`M-CD-BLADE:497-509`) | none | none | new tab |
| Close modal | `closeSessionExercises` (`M-CD:180-183`) | none | none | modal closes |

#### 3.5 React case: element table (match and diff)

| # | Element | React (`B-CD`) | Match? | Diff |
|---|---|---|---|---|
| 1 | Back link | `BackLink` only while loading/error (`B-CD:316`); `EntityHeader.back` otherwise (`B-CD:326-327`) | Partial | Filament <768px only; React all widths; chevron not mirrored |
| 2 | Breadcrumb | `usePageMeta`: Home (`/patient-dashboard`) › therapist name › `pageTitle` (`B-CD:207-214`) | Yes | Shell header vs Filament body (>=768px) |
| 3 | Title | `EntityHeader` h1, 20px / 600 (see therapist #3) | No | 28px/700 desktop, 24px/700 mobile |
| 4 | Subtitle | server text (`B-RES-CASE:58-62`): "Active since {M j, Y}", "On hold · opened {M j, Y}", "Closed {M j, Y}" | No | Filament "Active since {M d, Y}" / "Closed {M d, Y}" (padded). `on_hold` text is English literal in backend. |
| 5 | Badge | Active success; Closed neutral; "On hold" warning (`B-CD:331-333`) | No | Filament: Active success; Closed muted (on_hold also "Closed") |
| 6 | Download case report | `EntityHeader` action: `Button` secondary (outline, h-9), `title`, `busy` label "Generating…", closed only, POST queue (`B-CD:335-339`) | No | Filament: in stats row or fallback row; gated by `!isActive` (so on_hold also gets it, and 403s); 13px/600, 7px 14px padding, 8px radius, 14px icon |
| 7 | Summary | `SummaryStrip` inline `dl` with "·" separators: "{Session|Sessions} recorded", "Latest session", "{Session|Sessions} with pain data" (`B-CD:342-349`) | No | Filament: 2-column bordered tile with 28px numbers. React labels hard-coded English via `plural()` (`B-CD:191-193, 345, 347`). |
| 8 | Pain section | `ChartCard` title "Pain progression" (kit Card title 16px/600); `<p>` description; `ChartJs` canvas (`B-CD:351-358`) | No | No 180px wrapper (canvas height falls to Chart.js default). Colours differ (see §5). |
| 9 | Pain stat | `SummaryStrip` item (`B-CD:347`) | No | Filament tile: 22px value + 11px uppercase label |
| 10 | "Session history" heading | `<h2>` no class, `B-CD:361` | No | Filament h2 16px/700 with calendar icon |
| 11 | Hint | `<p>` under heading, `B-CD:362` ("Newest first" / "Newest {n} of {t}") | Yes (copy) | Filament right-aligned in heading row, 14px muted |
| 12 | Desktop table | `DataTable` in `hidden md:block` (>=768px) (`B-CD:368-370`) | No | Filament table >=1200px (`M-TX-CSS:159-161`) |
| 13 | Table header | DataTable default tone: `h-10 px-2 font-medium`, normal case, bg-muted/40 (`DataTable.tsx:158-164`, `ui/table.tsx:70`) | No | Filament 11px uppercase 600, muted, padding 10px 14px, bg #F8FAFC |
| 14 | Date cell | "Session {n} · {date}" one line (`B-CD:279-281`); no visual dot; sr-only "Pain: {painDot}." | No | Filament: 8px pain dot, block "Session {n}" above padded date. React sr-only text shows raw enum (e.g. "Pain: green.") and is not translated. |
| 15 | Duration | "{n} min" (`B-CD:288`) | Yes (copy) | "min" hard-coded |
| 16 | Exercises | `join(', ')`, cell `whitespace-nowrap` (`ui/table.tsx:83`) (`B-CD:293`) | No | Filament wraps, max-width 200px |
| 17 | Payment | `Badge` success "Paid" / warning "Not paid" (`B-CD:298`) | Partial | Filament red for Not paid (#B91C1C on #FEF2F2), pill with dot, pulse; React amber warning tone |
| 18 | Actions | three `Button` secondary (text only, h-9): "View report" (`window.open(viewPath)`), "Download PDF" (POST queue), "Exercises" (`B-CD:494-496`) | No | Filament: real `<a target=_blank>` for View and GET download for PDF; 16px icons; min-height 48px; `touch` not passed in React (44px below lg only if passed) |
| 19 | Mobile cards (<768px) | `Card` title "Session {n} · Latest" (`t`), subtitle date; `Badge` above `DescriptionList` (Duration, Exercises) (`B-CD:371-396`) | No | Filament <1200px: date is the 18px title; label "Session {n} · Latest" small; payment pill top-right; "Exercises" full width in action grid |
| 20 | Exercises modal | `FormModal` size `wide`, dialogId `patient-session-exercises`, title and subtitle copy match (`B-CD:404-476`; `FormModal.tsx:112-123`) | Partial | Filament width not verifiable. Close is in the body (`B-CD:466-475`), not a footer. |
| 21 | Exercises date | `exercises.date || t('session_2')` (`B-CD:421`) | Partial | Filament `M d, Y` padded in 12px uppercase label; React uses API `M j, Y` |
| 22 | Session notes / feedback / treatment | `DescriptionList` items (`B-CD:423-429`), values truncate to one line (`DescriptionList.tsx:32`) | No | Filament: info block (bg #F8FAFC, 1px #E2E8F0, radius 8px, padding .75rem .875rem), uppercase 11px labels, 14px text, lh 1.55, pre-wrap (multi-line preserved), `overflow-wrap:anywhere` (`M-CD-CSS:759-792`) |
| 23 | Exercise block | `Card` titled with exercise name; `DescriptionList` 2 cols: Sets, Repetitions, Duration (sec), Weight (kg), Equipment, Notes (`B-CD:435-447`) | No | Filament: card padding .875rem, radius 12px, bg #F8FAFC; stat chips with icons (sets/reps/sec/kg units); equipment with icon; notes unlabelled paragraph (`M-CD-CSS:388-498`) |
| 24 | Attachments | "Watch video" plain `<a>`; documents as `Button` secondary (`B-CD:448-458`) | Partial | Filament: 13px/600 links with 16px icons, min-h 48px, image vs file icons |
| 25 | Empty states | "Select a session", "No exercises yet" with copy (`B-CD:417-418, 431-433`) | Yes | |
| 26 | Load failure | `ErrorState` compact (`B-CD:415-416`) | n/a | Filament: no failure UI in component |

#### 3.6 React case: states

| State | React (`B-CD`) | Source |
|---|---|---|
| Loading | `PageSkeleton variant="detail"` plus `BackLink` (`B-CD:316, 322`) | n/a |
| No sessions | `EmptyState` "No sessions yet" / "Sessions for this case will appear here once your therapist logs them." (`B-CD:364-366`) | `I18N-EN` case_detail_page |
| Capped | copy via `newest_shown_sessions_of_total_sessions` (`B-CD:362`) | `I18N-EN` |
| Active case | no download button (`B-CD:335-339`) | n/a |
| On hold | "On hold" badge and no download button (differs from main) | n/a |
| Closed case | download button in header; busy label "Generating…"; success toast from server copy; 409 → warning toast "Export already in progress" (`cases.ts:115-118`); other → danger toast "The PDF could not be prepared" | `B-CASES-TS:108-124` |
| Load error (403/404/500) | `ErrorState` kind `load` ("Couldn’t load this" / "Check your connection and try again.") with Retry; 4xx not retried by query policy but Retry button still shown. No not-found or forbidden copy. | `B-CD:318-320`; `ErrorState.tsx:35-50`; `errorPolicy.ts` |
| Session exercises failure | `ErrorState` compact | `B-CD:415-416` |
| Session exercises for id outside the case | server 404 → same ErrorState path | `B-APICASE:55-68` |

#### 3.7 React case: interactions

| Action | React | Endpoint | Checks | Audit | Response |
|---|---|---|---|---|---|
| Open page | `usePatientCase` (`B-CASES-TS:68-74`) | `GET /api/patient/cases/{injury}` (`B-API:466`) → `PatientCaseController::show` (`B-APICASE:32-53`) | `PatientRecords::case` (viewer 403; injury 404; relationship 404; owner 403; approved 403) | none | JSON |
| Session "View report" | `window.open(viewPath, '_blank', 'noopener,noreferrer')` (`B-CD:494`) | `GET /patient-dashboard/view/session/{enc}` (`B-PANELS:113`) | as Filament view route (shared service `B-VIEWSVC:34-46`) | `patient.session_report_viewed` | inline PDF in new tab |
| Session "Download PDF" | `POST /api/patient/exports/session/{enc}` (`B-APIEXP:34-40`) → queue | `RequestPatientExportAction` (`B-REQEXP:20-56`) | `PatientRecords::session` (owner, approved) | `patient.export_requested` at queue; later `patient.export_downloaded` on R2 link (`B-DLENG:52-58`) | 202 `{queued, title:"Preparing your PDF", message}` → toast; no file |
| Case "Download case report" | `POST /api/patient/exports/case/{enc}` (`B-APIEXP:26-32`) | `records->case(..., closedOnly: true)` | owner, approved, `status === 'closed'` | `patient.export_requested` | 202 toast; 409 if already in progress |
| Exercises button | `GET /api/patient/cases/{injury}/sessions/{session}/exercises` (`B-API:467`) → `PatientCaseController::exercises` (`B-APICASE:55-68`) | `belongs` check on listed case (404), then `findSessionForPortalExercisesModal` (404) | same as main | none | JSON exercises |
| Attachment | `POST /api/patient/cases/{injury}/documents/{document}/url` (`B-API:468`) → `documentUrl` (`B-APICASE:70-89`) | `PatientPortalRules::documentUrl` validation; `temporaryUrlForPatient`; `InvalidArgumentException` → 403 ("not authorized") or 404 | none | `window.open(url, '_blank', 'noopener,noreferrer')` (`B-CD:263-270`); download = `!isImage` |
| Pain chart | client-side Chart.js on server payload (`B-CD:216-240, 351-358`) | n/a | n/a | n/a |

#### 3.8 Case endpoints on this branch

| Need | Route (`B-API` unless noted) | Controller and resource | Fields present | Coverage |
|---|---|---|---|---|
| Case detail | `GET /api/patient/cases/{injury}` (466) | `PatientCaseController::show` → `PatientCaseDetailResource` (`B-RES-CASE`) | `case{title,pageTitle,status,subtitle}`, `therapist{name,encryptedPatientId}`, `totalSessions`, `shownSessions`, `capped`, `latestSession`, `sessions[{encryptedId,ordinal,date,durationMinutes,exercises,paid,painDot,viewPath}]`, `pain{...}` | **exists** (dates non-padded; English literal subtitle and "No sessions yet") |
| Session exercises | `GET /api/patient/cases/{injury}/sessions/{session}/exercises` (467) | `PatientCaseController::exercises` → `PatientSessionExercisesResource` | `date` (`M j, Y`), `notes`, `feedback`, `treatment`, `exercises[{name,sets,reps,durationSeconds,weight,equipment,notes,videoUrl,documents[{id,name,isImage}]}]` | **exists** (date non-padded) |
| Document link | `POST /api/patient/cases/{injury}/documents/{document}/url` (468) | `PatientCaseController::documentUrl` | `url` | **exists** (same service as main) |
| Queue case report | `POST /api/patient/exports/case/{injury}` (469) | `PatientExportsController::caseReport` (`closedOnly`) → 202 / 409 | `queued`, `title`, `message` (English literals, `B-APIEXP:58-61`) | **exists but behaviour differs** (queues instead of streaming PDF) |
| Queue session report | `POST /api/patient/exports/session/{session}` (470) | `PatientExportsController::sessionReport` | same | **exists but behaviour differs** |
| Inline case PDF | `GET /patient-dashboard/view/case/{id}` (`B-PANELS:112`) | `PatientReportViewController::caseReport` → `PatientReportViewService` | n/a (PDF) | **exists** (not linked from any UI on either branch) |
| Inline session PDF | `GET /patient-dashboard/view/session/{id}` (`B-PANELS:113`) | `PatientReportViewController::sessionReport` | n/a (PDF) | **exists** (used by React `viewPath`) |
| Download (legacy GET) | `GET /patient-dashboard/exports/case|session/{id}` (`B-PANELS:115-116`) | `PatientExportController` → queue + `back()` redirect with session flash (`B-EXPCTL:28-52`) | n/a | **exists but different** (redirect, not a file); not used by React |
| Download file | `GET /patient-dashboard/exports/{exportRequest}/download` (`B-PANELS:117`) | `PatientExportDownloadController` → policy `download` (`PatientExportRequestPolicy`), 5-minute R2 link (`B-DLCTL:19-32`) | n/a | **branch only** (no main equivalent) |

---

### 5.4 Inline PDF routes and download routes: main vs branch

| Route (path) | Main (Filament) | Branch | Same path? | Same checks? | Same audit? |
|---|---|---|---|---|---|
| `/patient-dashboard/view/case/{injuryId}` | closure `M-PANEL:85-95`, name `filament.patient.report.case.view`; calls `PatientReportViewService::getCaseReportForViewing` (shared) and returns `$result['pdf']->output()` | `B-PANELS:112` → `PatientReportViewController::caseReport` (`B-VIEWCTL:22-25`) → same service; returns string directly | Yes | Yes: `closedOnly` (`B-GUARD:42-50`), owner 403, approved 403, unknown 404 | `patient.case_report_viewed` (shared `B-VIEWSVC:26`) |
| `/patient-dashboard/view/session/{sessionId}` | closure `M-PANEL:97-107`, name `filament.patient.report.session.view` | `B-PANELS:113` → `PatientReportViewController::sessionReport` | Yes | Yes (`B-GUARD:57-66`) | `patient.session_report_viewed` (`B-VIEWSVC:40`) |
| `/patient-dashboard/exports/case/{injuryId}` | `M-EXPORT:23-57`: streams PDF; checks injury closed; audit `patient.case_report_downloaded` | `B-EXPCTL:28-39` → queues `CaseReportPdf` and `back()` with flash; closed check via `closedOnly` | Yes | Equivalent (same guard) | **differs**: `patient.case_report_downloaded` is not written anywhere on the branch (only in `AuditActionCatalog` and `AdminDashboardActivityPresenter`). Branch writes `patient.export_requested` (queue) and `patient.export_downloaded` (download). |
| `/patient-dashboard/exports/session/{sessionId}` | `M-EXPORT:59-92`: streams PDF; audit `patient.session_report_downloaded` | `B-EXPCTL:41-52` → queues `SessionReportPdf`, `back()` | Yes | Equivalent | differs (as above) |
| `/patient-dashboard/exports/{exportRequest}/download` | none | `B-PANELS:117` → `PatientExportDownloadController` (policy `download`) | branch only | n/a | `patient.export_downloaded` (`B-DLENG:52-58`, `B-TENANT:74`) |
| Route names | `filament.patient.*` | `patient.report.case.view`, `patient.report.session.view`, `patient.exports.case`, `patient.exports.session`, `patient.exports.download` | differs | | |
| Middleware | Filament panel auth + `throttle:pdf-exports` (`M-PANEL:84`) | panel group + `throttle:pdf-exports` (`B-PANELS:111`); web group adds CSP and no-cache (`B-BOOT:89-92`) | same class of protection | | |
| HTML error responses | Filament/Laravel default (not verified) | `ErrorPageResponder` renders React error pages (`B-BOOT:112-116`) | differs | | |

**Possible bug on main (needs confirmation):** `M-PANEL:91` and `:103` call `->output()` on `$result['pdf']`. The shared service returns a string (`B-RENDER:27` `execute(): string`, `PdfRenderer::render(): string`), so that call would throw on main if it runs the same service. The branch controller passes the string directly (`B-VIEWCTL:37-40`).

---

### 5.5 Cross-cutting findings

**5.1 `on_hold` semantics**

| Place | Main | Branch |
|---|---|---|
| Case badge and subtitle | `on_hold` = Closed (`M-CD-BLADE:15, 60-76`) | "On hold" (`B-RES-CASE:58-62`, `B-CD:331-333`) |
| Download control | shown for `on_hold` (`M-CD-BLADE:101, 140`), 403 on click (`M-EXPORT:45-48`) | not shown (`B-CD:335`) |
| Therapist card group | "Past treatment" (`M-TD-BLADE:71`) | "Active treatment" (`B-TD:97`) |
| Therapist header active flag | `on_hold` does not count as active (`M-TD-BLADE:19`) | `on_hold` counts as active (`B-RES-THER:50`, not closed) |

**5.2 Dates.** `DisplayDate::PADDED` (`M d, Y`) exists "for patient-flow screens" (`B-DATE:12-13`), but no patient resource uses it. Patient resources use `FORMAT` (`M j, Y`): `B-RES-CASE:50, 59-61, 71, 79`; `B-RES-THER:58-61`; `B-RES-EX:35`. Main uses `M d, Y` for case subtitle, session dates, and therapist card dates, and `M j, Y` only for "Latest session". Result: "Nov 02, 2026" (main) vs "Nov 2, 2026" (React).

**5.3 Pain-chart colours.** Filament light: before `#d4846a`, after `#4cae93` (`M-CD-CSS:677-688`). React reads `--pain-chart-*` (`B-CD:60-70`), which no file defines. It falls back to `--chart-pain-*`. Patient light has no override in `B-CHART:39-42` (only `[data-portal="physio"]` at 64-69 sets the muted palette), so React uses `#f97316` / `#10b981`. Dark (`B-CHART:107-122`) also keeps the orange/emerald values.

**5.4 Primary colour.** Filament `--pt-primary` #0EA5E9 (light) and #38BDF8 (dark) (`M-PP-CSS:8, 55`). React `--primary` = `--brand-patient` #0369a1 (light) and `--dark-primary-patient` #0a7cbc (dark) (`B-PALETTE:11, 38`; `B-PATCSS:10-20`). The React comment says this is a deliberate AA deepening. Flagged as a parity deviation under the "exact design parity" rule.

**5.5 Breakpoints.** Filament session table visible >=1200px, cards below (`M-TX-CSS:158-161`, cards `M-CD-CSS:561-572`). React table >=768px (`B-CD:368`), cards <768px (`B-CD:371`). Filament therapist cards are always column-stacked (`M-TX-CSS:105`).

**5.6 Hard-coded English (React and backend)**

| Location | Text |
|---|---|
| `B-TD:20-25` | "No sessions", "session(s)" |
| `B-CD:181` | "Progression: " (chart tooltip) |
| `B-CD:191-193, 345, 347` | plural helper "Session(s)", " recorded", " with pain data" |
| `B-CD:288, 390` | "min" |
| `B-CD:375` | " · Latest" passed as i18n value |
| `B-CD:281` | "Pain: " + raw `painDot` enum (neutral/red/amber/green) |
| `B-RES-CASE:55-63, 65, 71` | "Untitled case", "Case", "Active since", "On hold · opened", "Closed", "Therapist", "No sessions yet" |
| `B-RES-THER:41-43` | "Therapist", "Your therapist" |
| `B-APIEXP:60-61` | "Preparing your PDF", "You will get a notification with a download link when it is ready." |
| `B-REQEXP:32` | "An export is already in progress…" (surfaces as 409 body) |

**5.7 Arabic.** Almost all `case_detail_page` and `therapist_detail_page` keys in `I18N-AR` are still English. Only `could_not_open_document`, `export_failed`, and `generating` are translated (checked by reading the file).

**5.8 RTL and logical properties**
- Main is physical: `M-CD-CSS:140` (`text-align:left` on th), `:243` (`text-align:right` on action cell), `:617` (`margin-left:auto`), `:436` / `:456` / `:746` (margin-right / margin-left on icons and dots), `M-TX-CSS:114` (`padding-left` and `border-left` on summary), `M-TX-CSS:138` and `:156` (`text-align` in mobile nav). Main is not RTL-ready.
- React is logical: `DataTable` uses `text-start` / `text-end` (`DataTable.tsx:154-156`); `SummaryStrip` uses `not-first:before:me-3` (`SummaryStrip.tsx:25`); no physical classes in the two page files (grep). Gap: `BackLink`'s chevron is not `mirrored` (`EntityHeader.tsx:24`; `Icon.tsx:16, 32`). The arrow in main's "←" text also does not flip.
- Table RTL: React cells use `whitespace-nowrap` by default (`ui/table.tsx:83`), so long exercise lists overflow the table rather than wrap.

**5.9 Headings**
- Main: therapist uses `p` (section), `h2` (group), `h3` (case title). Case uses `h1`, `h2` (session history); pain chart title is a `p`.
- React: `h2` (section), `h3` (group), `h2` inside each Card title. Case pain chart title is `h2` (via Card). Section headings have no class, so they are unstyled (see §2.4 #7).

**5.10 Tests and fixtures**
- `CaseDetailPage.test.tsx:24` uses `viewPath: '/patient-dashboard/sessions/${id}/view'`. The real path is `/patient-dashboard/view/session/{enc}` (`B-RES-CASE:93`). Test passes against a wrong fixture.
- `CaseDetailPage.test.tsx:91` mocks the 202 copy as "Your PDF is being prepared" / "You will get a notification." The server sends "Preparing your PDF" / "You will get a notification with a download link when it is ready." (`B-APIEXP:60-61`).
- `TherapistDetailPage.test.tsx:26` puts an `on_hold` case under Active. This matches React logic but not main (main puts it under Past).
- `PatientTrail.test.tsx` is misnamed; no `PatientTrail` component exists.

**5.11 Other behaviour gaps**
- React "View report" is a `<button>` calling `window.open`, not a link. It cannot be middle-clicked and has no `href`. Main uses `<a target=_blank>`.
- React chart has no `height` wrapper (main: 180px). React card titles are `h2` inside Card.
- React sessions table has no `caps` header tone (`DataTable` `headerTone` default).
- React Contact section is always open; main is a collapsed `details`.
- React `DescriptionList` truncates long notes; main preserves them (`pre-wrap`).


---

## 6. Profile (`/patient-dashboard/profile`)

Filament: Profile.php, profile.blade.php, Pages/profile.css. React: ProfilePage.tsx, lib/api/patient/profile.ts.

### 6.1 Elements, top to bottom

| # | Element | Size / weight | Colour | Spacing | Radius / border | Icon | Copy |
|---|---|---|---|---|---|---|---|
| 1 | Filament default header | hidden | | | | | |
| 2 | Guardian banner | 13px / 600 | #0369A1 on #E0F2FE | pad .75rem 1rem, gap .5rem, mb 1rem | 14px, 1px #BAE6FD | person 15px | `Editing: {name}’s profile` |
| 3 | `.pt-page` | | | pad .25rem 0 3rem, gap 1.75rem | | | |
| 4 | Title | 28px / 700, lh 1.25, ls −.03em | #0F172A | | | | `Profile` |
| 5 | Subtitle | .93rem (14.88px) / 400 | #5B6472 | mt .35rem, max 70ch | | | `Manage your identity, contact details, and account password.` |
| 6 | Selector label (>1 identity) | 11px / 600 uppercase, ls .08em | #94A3B8 | mb .625rem | | | `Whose profile are you editing?` |
| 7 | Selector grid / card | name 14px/600; meta 12px #64748B | bg #fff | grid auto-fill minmax(220px,1fr) gap .75rem; card pad .875rem 1rem gap .75rem | 14px, 1.5px #E2E8F0; hover #BAE6FD + shadow; active #0369A1, bg #E0F2FE, ring 3px | initials avatar 36px (12px/700, #0369A1 on #E0F2FE, radius .625rem); check 16px | name / `Patient`; meta `Your account` / `Managed profile` |
| 8 | Identity card | | #fff | | 20px, 1px #E2E8F0, shadow 0 1px 4px rgba(15,23,42,.05) | | |
| 9 | Card header (whole row toggles) | title 17px/700 ls −.01em; sub 13px #64748B | hover #F8FAFC | pad 1.25rem 1.5rem, gap 1rem; border-bottom #F1F5F9 | icon tile 44px, radius .75rem, #E0F2FE/#BAE6FD | person 22px; chevron 18px (#94A3B8 → #0369A1, rotate 90°, 200ms) | `Identity & Contact` / `Update your name, contact details, nationality, and address` / closed `Tap to expand` |
| 10 | Form | | | pad 1.5rem, gap 1.25rem; grid **4 cols** (≤1100: 2, ≤640: 1), gap 1rem 1.25rem; field gap 6px | | | |
| 11 | Label | 12.48px / 600 | #374151 | | | | First name, Last name, Middle name, Date of birth, Gender, Phone, Email, Nationality, Blood type, Address; `(optional)` 11px #94A3B8 |
| 12 | Input | 14px | #111827 on #fff, placeholder #94A3B8 | **height 44px**, pad 0 .85rem | 9.6px, 1px #d1d5db; hover #cbd5e1; focus #0EA5E9 + 3px rgba(14,165,233,.16); error #ef4444 + 3px ring | select chevron 16px | Gender `— Select —`/`Male`/`Female`; email placeholder `you@example.com` |
| 13 | Phone / Nationality | as input; flag 24×18; dropdown min(22rem,100vw−2rem), shadow 0 18px 38px rgba(15,23,42,.18) | | | | | |
| 14 | Address textarea | 14px, lh 1.5 | | min-h 88px, pad .65rem, rows 3 | | | placeholder `e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2`; hint `Town · District / Caza · Street · Building · Floor` (11px #94A3B8) |
| 15 | Field error | 12px / 500 | #EF4444 | | | | |
| 16 | Actions | | | justify-end, gap .75rem, pt 1rem, border-top #f1f5f9; button min-w 10rem, min-h 44px | | busy spinner | `Save changes` / `Saving…` |
| 17 | Password card (not for guardians) | same as 8–9 | | | | lock 22px | `Change Password` / `Update your account password`; `Current password` (`Enter current password`), `New password` (`Enter new password`), `Confirm new password` (`Repeat new password`); eye toggle 44×44, aria `Toggle visibility`; `Update password` / `Updating…` |
| 18 | Reminders card | title 15px/700; hint 14px #475569 | bg #fff | pad 1rem (.875 mobile), gap 1rem, mb 1rem | 14px, 1px #E2E8F0 | switch 48×28, knob 22px (mobile 52×32 / 26px), on #0EA5E9, off #cbd5e1 | `Appointment reminders` / `Get a WhatsApp message before each appointment.` (no visible switch label) |
| 19 | Appearance card | same as 18 | | | | Livewire PatientThemeSelector (not in extract) | `Appearance` / `Choose a comfortable theme for your account.` |
| 20 | Guardian danger zone | title 15px/600 #991b1b; body 13px #7f1d1d; hint 12px #b45309 | bg #fef2f2 | mt 1.5rem, pad 1.25rem 1.5rem | 14px, 1px #fecaca | | `Guardian access`; `To end your access to {name}’s account, first enter their phone number in the form above. Portal login will move to that number and they will receive a WhatsApp activation link.`; `Add a complete patient phone number (e.g. +96170123456) above to enable this action.`; `End my access to this profile` |
| 21 | Transfer modal | x-confirm-modal (not read) | | | | | `Transfer portal login?`; `Are you sure you want to add this phone number? This will move portal login to <strong>{new}</strong> and you will no longer be able to log in with <strong>{old}</strong>.`; `Cancel`; `Confirm transfer` / `Transferring…` |

### 6.2 Validation and writes

Filament `saveProfile` and the API `PatientProfileController::update` use the same rules (`UpdatePhysioPatientProfileRules::patientPortalRules`) and the same messages:

| Field | Rules | Messages |
|---|---|---|
| firstName / lastName | required, string, 1–100, PersonNameRules pattern | Laravel defaults ("The first name field is required." … "format is invalid.") |
| middleName | nullable, ≤100, pattern | defaults |
| dateOfBirth | required, date, before today, after 1900-01-01 | defaults |
| gender | required, in male/female | defaults |
| phone | own: required; guardian: nullable; PhoneNumberRules closure | "Phone must be a valid Lebanese number (8 digits, e.g. 03123456 or +96171110001), or a valid international format." / "Lebanese phone numbers must have 7 or 8 digits after +961." |
| email | nullable, rfc, ≤255, unique (ignoring target) | defaults, "The email has already been taken." |
| nationality | NationalityHelper | "Please select a valid nationality." |
| bloodType | in A+…O-, Unknown | default |
| address | ≤500 | default |
| password | Filament inline: current_password required, newPassword min 8, confirmation same. Wrong current: "The current password is incorrect." | **Copy differs:** Filament says "The new password field must be at least 8 characters." / "…confirmation field must match new password.". The API (`/api/me/password`, ChangeOwnPasswordRules) says "The password field…". Fixing it needs `attributes()` on ChangeOwnPasswordRules, a backend-rules change (hard rule 6) |

Pre-existing quirks to copy as they are: `phone.regex` messages can never fire (no regex rule on phone), and `PersonNameRules::messages()` isn't passed to either validator.

| Save | Writes | Audit |
|---|---|---|
| Identity (changed fields only) | users row of the selected target (own or ward), NameCasing | `patient.identity_field_updated` per field |
| No changes | — | — (info toast `No changes to save.`) |
| Guardian enters a new phone on an unclaimed account | other fields saved, modal opens | as above |
| Transfer confirmed | TransferGuardianPortalAccessAction (phone, revoke link, activation) | `patient.guardian_portal_access_transferred` (phones masked) |
| Reminders | `appointment_reminders_enabled` + `_disabled_by` | `patient.appointment_reminders_updated` |
| Password | users.password | **none** (on main either) |

Toasts: `Profile updated successfully.`; `No changes to save.`; `Profile updated` + `Confirm the phone transfer to finish moving portal login to the patient.`; `Access transferred` + `Portal access has moved to the patient's phone number. They will receive a WhatsApp activation link.`; `Appointment reminders are on.` / `…off.`; `Password updated successfully.`

### 6.3 React ProfilePage

Matches: route, the 10 identity fields, change-diff and transfer semantics, server messages (apart from the password wording), section order, toast copy, guardian scoping (`visible()`/`selected()` returns 404 outside the set), and password own-account only.

Differences: title 20px/600 (Filament 28/700); subtitle 14px; **2-column grid** on desktop (Filament 4); inputs **36px** (44); textarea 64px (88); field gap 4px (6); labels weight 500 (600); Card radius 12px with a "Collapse/Expand" ghost button, no icon tile and no whole-row toggle (Filament 20px with an icon tile); reminders and appearance shown as `SettingsSection` rows, not bordered cards; switch 32×18 (48×28) with a visible label "Reminders" (Filament has none); guardian banner is a neutral Alert; danger zone is a Card plus Badge; selector shows " (selected)" text instead of a check icon; `' Managed profile'` has a leading space; eye toggle reads "Show/Hide" (`Toggle visibility`); transfer modal shows raw phones (Filament formats them with `@phoneDisplay`); the guardian "End access" button is enabled by a raw-value regex (Filament normalises first); buttons 36px (44); primary #0369A1 (#0EA5E9). Hard-coded: `'this profile'` (:343), `'?'` (:191).

Endpoints (all **exist**): `GET /api/patient/profile`, `PUT /api/patient/profile/{patient}`, `PUT …/reminders`, `POST …/transfer-access`, `PUT /api/me/password`, `PUT /api/patient/theme`.

---

## 7. Notifications (`/patient-dashboard/notifications`). Not in the prompt's list, but it is on main.

Filament: `Notifications.php` extends `BaseNotificationsPage` (shared view). It is in the patient nav (bell, sort 5), 50 per page. Tabs All / Unread / System / Activity with counts; period Today / This Week / This Month / All Time / Custom (From, To, `Clear range`); search ≥2 chars (`Search notifications…`, hint `Type at least 2 characters to search`); a pinned `Security alerts` group; date groups TODAY / THIS WEEK / EARLIER; opening a row marks it read and shows a detail modal (`M d, Y · g:i A`, `Message`, `No additional message provided.`, `Close`, `Download`); select / select all; `Mark read`; `Mark all as read` (confirm copy); `Delete` (confirm copy); realtime refresh. **On the patient panel the page heading is hidden.**

React: `pages/shared/NotificationsPage.tsx` is routed at `/patient-dashboard/notifications` and uses `/api/me/notifications*` plus `/api/patient/notifications/unread-count`. Features and copy match. Differences: React shows a `Notifications` heading and the subtitle `Your notifications and activity updates.` (Filament hides both on patient), adds a React-only "Currently viewing." note, and the Mark-read button styling differs. This is a **shared** physio/patient component, so a patient-only change needs a prop, not a restyle (hard rule 9).

---

## 8. Booking (`/patient-dashboard/book-appointment`). React-only, **needs your decision**

No equivalent on main. It is reached only from the HomePage header button `Book an appointment` (shown when `canBook` = `booking.enabled` and a bookable therapist exists). Not in nav. Endpoints `/api/patient/booking/{options,days,slots,mine}`, `POST /api/patient/booking`, plus two cancel routes, all behind `EnsureUserIsPatient` + `EnsureBookingEnabled` (404 when disabled). Copy comes from the server (`booking_portal`, which has Arabic, but `/api` always runs in `en`).

Per rule 7 of the prompt, I've listed it here and not touched it. Options: (a) keep it and translate it as part of this work, (b) hide the Home button for parity with main, (c) leave it alone.

---

## 9. Language today

### 9.1 main Filament
- **No lang usage at all.** `grep "__(\|trans("` in MAIN/app/Filament/Patient and MAIN/resources/views/filament/patient returns nothing. Every string is hard-coded English (page titles, nav labels, notifications, validation messages in Profile.php:303,340,363-372,401,421,437, Blade copy throughout).
- main's lang tree has no `patient.php` (only `appointment_links`, `whatsapp`, `public/*`).
- No locale middleware on the panel, no language switch, no Arabic.

### 9.2 BR
- `BR/lang/{en,ar}/patient.php` exists, **202 keys** in groups `book_appointment_page`, `case_detail_page`, `home_page`, `profile_page`, `therapist_detail_page`, `shell_patient_shell`. **Arabic is a copy of English for 194 keys**; only 8 values are Arabic (ar/patient.php:20,21,24,25,26,110,111,112). Header comment: Arabic "mirrors the English until the portals are translated".
- Pipeline: `npm run i18n:build` → `php artisan i18n:export` (I18nExportCommand.php) → `resources/js/generated/i18n/{en,ar}/{group}.json` (git-ignored). Loader `lib/i18n/messages.ts:13-23` lazy-loads `patient` for the patient panel. Memory note: run `i18n:export` in the container, host PHP 8.3 breaks it.
- Hooks: `useT()` (I18nProvider.tsx:73-75), `useLocale()` → `{locale, dir}` (:77-81); module-level `t()` / `tChoice()` (t.ts:15-21). Translator converts numeric replacements to Arabic digits in `ar`, 6 plural forms, missing key returns the key.
- **Patient pages call the module-level `t()`, not `useT()`** (162 calls: Home 36, Case 51, Profile 45, Therapist 21, Book 9).
- **Locale on panels is hard-wired**: `SpaController.php:48-50` sends `lang = app()->getLocale()` (always `en`) and `dir: 'ltr'`; `spaConfig()` (:287-295) has no locale/dir. `ResolvePublicLocale` skips `patient-dashboard*` (:62-72) and is only attached to site/blog routes. No user `locale` column, no session locale, no Accept-Language. `tl_locale` cookie (PublicLocale.php:11-59, 1 yr, path /) is read only by public, booking and login, and is encrypted by EncryptCookies (per physio recon), so client JS can't read it.
- `main.tsx:36-45` reads locale once at boot; I18nProvider groups load once, so a switch needs a full reload of the same URL.

Hard-coded English in BR patient React:

| file:line | String |
|---|---|
| PatientShell.tsx:13 | `brand="TheraLink · Patient Portal"` |
| PatientShell.tsx:19-21 | `'Patient'` → `'Your treatment'` |
| TherapistDetailPage.tsx:20-25 | `'No sessions'`, `'session'/'sessions'` |
| CaseDetailPage.tsx:191,345,347 | English `plural()` helper, "… recorded", "… with pain data" |
| ProfilePage.tsx:343 | fallback `'this profile'` |

Server English that reaches the patient UI:

| Where shown | Source |
|---|---|
| HomePage.tsx:156 countdown ("Expired", "N minutes/hours/days remaining to approve") | BR/app/Domains/PatientPortal/Support/ReportsAccessCountdown.php:15,29,35,40 |
| Sidebar/mobile nav labels Home, Notifications, Profile; panel label "Patient" | BR/app/Core/Spa/SpaShellBuilder.php:20,333-335 |
| Therapist detail dates (pre-formatted English `M d, Y`) | server resource; patient pages don't use `lib/dates/format.ts` |
| BookAppointmentPage statusText + copy | BookingPortalCopy (uses `__('booking_portal.*')`, Arabic exists, but `/api` locale is always `en`) |

## 10. What the SPA already provides

| Need | Exists | Where | Note |
|---|---|---|---|
| Locale bootstrap | yes, but panels fixed to en/ltr | main.tsx:36-45; SpaDocument.php:101-113 | needs server to pass the real locale + dir for panels |
| `useT` / `t` | yes | I18nProvider.tsx; t.ts | |
| i18n build | yes | i18n:export | |
| Language switch | **public site and booking only** | site/components/layout/LocaleSwitcher.tsx:14-42 (full GET to prefixed URL); BookingLayout.tsx:130-141 (`?lang=`) | **none in physio/admin/patient panels**; AccountMenu.tsx:26-39 has no locale item. The prompt assumes a physio switch exists; see the physio language recon (`docs/najdi/audits/physio-language-switch-recon.md`), which is a plan, not shipped code |
| Kit labels | yes | lang/{en,ar}/kit.php:52-54 `locale_menu`, `locale_en`, `locale_ar` | |
| RTL | partly | LogicalDirectionClassGuardTest (bans ml/mr/pl/pr/text-left/right/rounded-l/r in spa .tsx); Sidebar.tsx:124-126 side by dir; Icon.tsx:16 flips directional icons; Tabs/SegmentedChoice use dir | Toaster.tsx:66-67 `top-right` is physical, won't mirror |
| Arabic font | yes | IBM Plex Sans Arabic 400–700, app.css:12-44; tokens.css:414 `--font-sans` | Filament Manrope is Latin-only, so Arabic must use Plex (allowed by rule C.8) |
| Dates | yes | lib/dates/format.ts:27 (`en-US` / `ar-u-nu-arab`) | patient pages don't use it |
| Numbers | en only | lib/format.ts:5 | translator converts replacement digits only |
| Toasts, modals | yes | Toaster.tsx; components/common/modal/{FormModal,ConfirmModal,DetailSheet}.tsx | |

---

## 11. Routes, data endpoints, auth, audit, security, tests

### 11.1 Route table

| Path | main | BR | Same? |
|---|---|---|---|
| `/patient-dashboard` | Filament Reports | SpaController `patient.home` (panels.php:122) | path yes, React |
| `/patient-dashboard/notifications` | Filament Notifications | SpaController (panels.php:124) | yes |
| `/patient-dashboard/profile` | Filament Profile | SpaController (panels.php:123) | yes |
| `/patient-dashboard/therapist/{enc}` | Filament TherapistDetail | SpaController (panels.php:129) | yes |
| `/patient-dashboard/case/{enc}` | Filament CaseDetail | SpaController (panels.php:130) | yes |
| `/patient-dashboard/view/case/{id}` | closure in PatientPanelProvider.php:85-95 → PatientReportViewService | PatientReportViewController@caseReport (panels.php:112), throttle:pdf-exports | path yes, route name `filament.patient.report.case.view` → `patient.report.case.view` |
| `/patient-dashboard/view/session/{id}` | closure :97-107 | PatientReportViewController@sessionReport (panels.php:113) | same |
| `/patient-dashboard/exports/case/{id}` | PatientExportController streams the PDF synchronously | **queues an export and returns `back()` with a flash** (PatientExportController.php:28-39,57-75) | path yes, **behaviour changed** |
| `/patient-dashboard/exports/session/{id}` | synchronous PDF | queued, redirect | **behaviour changed** |
| `/patient-dashboard/exports/{exportRequest}/download` | — | PatientExportDownloadController | new |
| `/patient-dashboard/book-appointment` | — | SpaController + EnsureBookingEnabled | new |
| `/patient-dashboard/{any}` | Filament 404 | SPA catch-all, 200 + React NotFound (`exports/` and `view/` excluded) | soft 404 |
| `POST /patient-dashboard/livewire/update` | Livewire | 405 | gone (stale tabs fail) |

No path that renders a page on main returns 404 on BR. Old WhatsApp, email and bookmark links resolve.

### 11.2 Patient JSON API on BR (routes/api.php:448-479, `auth:sanctum`, `EnsureUserIsPatient`)

| Endpoint | Controller | Ownership | Audit |
|---|---|---|---|
| GET `home` | PatientHomeController@show | visible rows | — (promote-once write) |
| POST `relationships/{p}/approve` · `decline` · `dismiss-notice` | PatientHomeController | Gate `updateReportsAccess` + `userOwnsPatient` (+ Pending only) | `patient.reports_access_approved` / `_declined` / none |
| GET `relationships/{p}` | PatientTherapistController@show | PatientRecordAccessGuard: `userOwnsPatient` **and** Approved | — |
| GET `cases/{injury}` | PatientCaseController@show | guard case (owns + Approved) | — |
| GET `cases/{i}/sessions/{s}/exercises` | @exercises | case guard + session belongs to case (404) | — |
| POST `cases/{i}/documents/{d}/url` | @documentUrl | case guard + `temporaryUrlForPatient` (owns + doc on injury) | — |
| POST `exports/case/{i}` · `exports/session/{s}` | PatientExportsController | case closedOnly / session guard | `patient.export_requested` |
| GET/PUT `profile`, PUT `profile/{p}`, `…/reminders`, POST `…/transfer-access` | PatientProfileController | visible set + Gate update (+ guardian link for transfer) | see §6.2 |
| PUT `theme` | PatientThemeController | own row | — |
| GET `notifications/unread-count`, `shell` | | per user | — |
| `booking/*` (7) | PatientBookingController | phone match / visible patients; **no reports-access filter** | `booking_request.created`, `…cancelled_by_patient`, `appointment.cancelled_by_patient` |
| `/api/me/password`, `/api/me/notifications*` | shared | request user | — |

**Data coverage: every field each Filament page reads is served by an existing endpoint ("exists").** No new endpoint is needed for parity. Any remaining gaps are per page in §4.5, §5, §6.3.

### 11.3 Audit actions, main vs BR

| main action | BR |
|---|---|
| `patient.case_report_downloaded` (PatientExportController.php:51) | **No longer written.** Replaced by `patient.export_requested` (when queued) and `patient.export_downloaded` (when the URL is issued) |
| `patient.session_report_downloaded` (:86) | **No longer written.** Same replacement. `AdminDashboardActivityPresenter.php:147-148` still lists the old names |
| `patient.case_report_viewed` / `patient.session_report_viewed` | written (PatientReportViewService.php:26,40) |
| `patient.reports_access_approved` / `_declined` | written |
| `patient.identity_field_updated`, `patient.appointment_reminders_updated`, `patient.guardian_portal_access_transferred` | written |
| password change, dismiss notice, theme | none on either side |

**Conflict with hard rule 5:** the prompt requires `patient.case_report_downloaded` and `patient.session_report_downloaded` to still be written with the same names, but BR already changed the export flow to queued (this predates this task). Restoring them is a backend change (rule 6). **Needs your decision.**

### 11.4 Auth: how a patient reaches the panel

| Step | main | BR |
|---|---|---|
| Login | no Filament login (`->login(null)`); guests → `/login` (FilamentRedirectToLogin) | React `/login` (SpaController::login); guests → `/login` via PanelRedirectToLogin |
| Activation | `/activate/{token}` Blade | same path; ActivateAccountController + React auth document (state valid/expired/consumed); Turnstile on POST; redirects to `/login` |
| First login flip | stamps `account_claimed_at` | LoginResponse::claimPortalAccountOnFirstLogin (:232-279): stamps the claim, `patient.account_claimed` + `patient.portal_activated`, revokes guardian, promotes NotApplicable |
| Redirect by role | patient → `/patient-dashboard` | LoginResponse::redirectPathForUser (:38-61), same |
| Panel middleware | FilamentRedirectToLogin, EnsureUserIsPatient, RecordUserLastSeen, **BlockDuringMaintenance, AuthenticateSession** | PanelRedirectToLogin:patient, EnsureUserIsPatient, plus the web group (CSP, PreventSensitiveResponseCaching, RejectSoftDeleted, RecordUserLastSeen). **No BlockDuringMaintenance, no AuthenticateSession** |
| SPA mount | — | SpaController::__invoke (panel=patient, title `TheraLink · Patient Portal`, entries `patient.css` + `main.tsx`), router.tsx:165-183, RequirePanel guard |

The SPA is already mounted for the patient role and the auth flow above is unchanged. No mounting work is left.

### 11.5 Security findings (pre-existing on BR, not created by this task)

| # | Severity | Finding |
|---|---|---|
| 1 | Medium | Booking ignores `reports_access_status`: a declined or pending relationship can still be booked (BookingPortalRepository.php:27-35). Needs a spec decision |
| 2 | Medium | Export download is gated by requester only: a revoked or transferred guardian can still mint a URL for an export they requested earlier (PatientExportRequestPolicy.php:22-37) |
| 3 | Medium | No per-request maintenance block on the patient panel or API (main had BlockDuringMaintenance) |
| 4 | Medium | Password change doesn't end other sessions (main had AuthenticateSession). Same for physio |
| 5 | Low | "downloaded" audit names gone (§11.3) |
| 6 | Low | No audit on case reads or attachment URL issue (same on main) |
| 7 | Low | Unknown `/patient-dashboard/*` returns 200 |
| 8 | Info | Profile doesn't require Approved (matches main); session export doesn't require a closed case, case export does (matches main) |

Verified fine: every read and write goes through PatientRecordAccessGuard / PatientPolicy / the visible set. A bad id gives 404 (EncryptedId), someone else's id gives 403. Reminders and transfer actions re-check the relationship. Fixing 1–4 is backend work, outside rule 6. I've listed them and not touched them.

### 11.6 Tests

`PatientPortalSecurityPassTest` **exists on BR** (tests/Feature/Domains/PatientPortal/, 441 lines) and is already rewritten from Livewire to service/API assertions. Main's version (497 lines) uses `Livewire::test(Profile|Reports)` and `assertDontSee`. On BR, §2 has an **empty describe at :215**: main's admin-send guard tests were dropped and not replaced. Several titles still say "via direct Livewire call".

| BR test | Covers | Style |
|---|---|---|
| Feature/Api/PatientHomeTest | guards, declined hidden, approve/decline, refuse others, expiry, dismiss | JSON |
| Feature/Api/PatientProfileTest | visible rows, partial update, no-changes, transfer hold/refuse, reminders, theme, password | JSON (`:155` stale "livewire" title) |
| Feature/Api/PatientTherapistDetailTest | approved / on-hold / refuse | JSON |
| Feature/Api/PatientCaseDetailTest | case, sessions, exercises, doc URL, exports, blocks active | JSON |
| Feature/Api/PatientBookingTest | booking API | JSON |
| Feature/Api/PatientPanelCutoverTest | React served, redirects, booking flag, PDF route | HTML markers |
| Feature/Exports/PatientReportViewTest | inline PDFs + viewed audits + 403s | headers/audit |
| Feature/Exports/PatientSessionReportDownloadTest | queued export, `patient.export_requested` | redirect/audit |
| Feature/Exports/PatientPdfExportThrottleTest | throttle on 4 routes | middleware |
| Feature/Domains/PatientPortal/* (Activation*, CaseClosedReportEmail, GuardianPortalAccessTransfer, PhaseDReportsAccess…, SecurityPass) | service/API; Livewire removed; empty describes at ActivationScaffoldingTest:281,287, PatientActivationConfirmTest:228,230, PatientActivationRateLimitTest:219 | |
| Unit/Architecture/FilamentRemovedGuardTest | **fails the build if app/Filament, app/Providers/Filament or public/css/filament exist** | filesystem |
| Unit/Architecture/LogicalDirectionClassGuardTest | bans physical direction classes in spa .tsx | |
| SPA: pages/patient/*.test.tsx, shells/PatientShell.test.tsx | per page | vitest |

None of the BR tests assert on Livewire or Blade output. main's `PatientActivationResendTest` (Livewire) has no BR replacement.

**Consequence for hard rule 7** ("don't delete the Filament pages"): they are already gone from BR, and FilamentRemovedGuardTest forbids bringing them back. The reference stays readable via `git show main:<path>`.

---

## 12. Proposed order (smallest first)

Each step: change React and CSS only (no PHP unless you approve an item in §13), run that screen's own tests, compare side by side against main before moving on. "Main side" means a temporary checkout of main in a separate worktree/container, which needs your OK because of the no-branch-ops rule. Alternatively, screenshots you take of production.

| # | Step | Size | Why here |
|---|---|---|---|
| 0 | **Locale plumbing + language switch**: pass the real locale/dir to the panel document (`SpaController` / `spaConfig`), read a persisted choice, add the switch to the patient top bar, full reload on the same URL | M, **touches PHP** (§13 Q3) | every later page needs it to verify Arabic |
| 1 | **Tokens + root**: one patient token file with the 51 `--pt-*` values (light/white/dark), 14px root on the patient panel, Manrope 400–700 (+ Plex Arabic for `ar`) | S | every page reads from it |
| 2 | **Shell**: inset frame + gradient, coloured sidebar, nav rows 44px/16px, active colours, brand/logo sizes, footer, top bar paddings, mobile header 64px + brand, mobile nav 56px/24px, trigger placement, 1200px content, page paddings | M | frames every page |
| 3 | **Notifications** (only drop the patient heading + note; shared component gets a prop) | XS | smallest page |
| 4 | **Therapist detail** | S | |
| 5 | **My Files** | M | stats strip, cards, disclosure, tints, tags |
| 6 | **Case detail** | L | summary tile, pain chart, 1200px table/cards switch, exercises modal |
| 7 | **Profile** | L | 4-col grid, collapsible cards, inputs 44px, phone/nationality, reminders switch, appearance card (move theme out of the account menu), guardian zone |
| 8 | **Arabic copy pass** for all `patient` keys + backend strings, full list in the report for your review | M | after the English copy is frozen |

## 13. Risks and open questions (I need your answers)

| # | Question | Default if you don't say |
|---|---|---|
| Q1 | **Primary colour.** Filament #0EA5E9 fails AA for white text on small buttons. BR deliberately uses #0369A1. Exact parity means going back to #0EA5E9. | follow the parity rule: #0EA5E9 |
| Q2 | **Booking page** (React-only, reached from a Home header button not on main): keep and translate / hide the button / leave untouched? | leave untouched, translate only |
| Q3 | **Locale needs PHP, and another session is already building it.** While this recon was running, untracked files appeared in this checkout (not written by me): `app/Http/Middleware/ApplyLocaleFromCookie.php` (panels + /api follow the `tl_locale` cookie), `app/Http/Controllers/LocaleController.php` (writes the encrypted cookie), `resources/js/spa/lib/api/shared/locale.ts`, `resources/js/spa/shells/physio/LocaleToggle.tsx` (+ test). That is the physio switch the prompt says to reuse. Plan: wait for it to land, then mount the same toggle in the patient top bar. Original note:  Panels get `lang=en dir=ltr` from `SpaController.php:48-50`; there is no user locale column, and `tl_locale` is encrypted, so JS can't read it. The smallest change: read `tl_locale` server-side in `SpaController` / `spaConfig` for the patient panel, plus a tiny endpoint or reuse of `SetPublicLocale` to write it. That touches controllers and middleware, not models/Actions/Services. Approve? A "survives logout" choice works with the cookie. Surviving across devices would need a user column (rule 6 says no). | cookie only, no DB column |
| Q4 | **API locale.** Server strings (countdown, nav labels, resource fallbacks like "Untitled case" / "On hold · opened", booking copy, the export 202 message) come from `/api`, which always runs in `en`. Translating them means setting the app locale on `/api` from the same cookie, plus `__()` in a few resources. These are presentation strings only. Approve? | yes, presentation strings only |
| Q5 | **Audit names** `patient.case_report_downloaded` / `session_report_downloaded` stopped when downloads became queued (before this task). Restore them (backend) or accept `export_requested` / `export_downloaded`? | accept current, note it |
| Q6 | **Downloads queue instead of streaming.** Main gives a PDF immediately. BR shows a toast and later a notification link. Keep BR behaviour? | keep (backend change otherwise) |
| Q7 | **`on_hold`**: main shows it as "Closed" (under Past, with a download that 403s). BR shows "On hold" and puts it under Active. Copy main? | copy main |
| Q8 | **Dates**: main `M d, Y` (padded), BR `M j, Y`. Moving to `DisplayDate::PADDED` is a resource change (PHP); the alternative is client formatting with `lib/dates/format.ts`, which also gives Arabic dates. | client formatting, no PHP |
| Q9 | **Theme**: main offers Colored / White / Dark on the Profile page. BR has System / Light / Dark / Colored in the account menu. Copy main? | copy main |
| Q10 | **Extra React elements not on main**: "File number" badge on therapist detail, header "Book an appointment", Notifications heading, "Currently viewing" note, case download in the header. Remove for parity? | remove (except booking, per Q2) |
| Q11 | **Password error wording** ("new password" on main vs "password" via `/api/me/password`). Fixing it needs `attributes()` in `ChangeOwnPasswordRules` (a Request rules file). Approve? | leave, list it |
| Q12 | **Security findings §11.5** (booking ignores declined access, revoked guardian can re-mint export URLs, no maintenance block, no session revocation on password change) are backend issues outside this pass. Should I file them as separate tasks? | list only |
| Q13 | **Side-by-side screenshots** need main running. Allowed: a separate worktree/container of `main` (read-only), or should you supply them? | ask before creating it |
| Q14 | Prompt says only My Files + Profile appear in nav. Main also has **Notifications**. Keep it? | keep (main wins) |

Other risks:
- **Shared components.** HomePage/ProfilePage use kit `Card`, `Button`, `Badge`, `EmptyState` and `PageHeader`. Per rule 9 the parity versions must be patient-scoped components, not restyles of the physio ones. Expect a `components/patient/*` set.
- **Main has bugs to copy as-is** (rule 1): the physical `border-left` / `text-align:right` in main CSS has to become logical (rule 10 wins for direction only). Main's `PatientPanelProvider.php:91,103` call `->output()` on a string (the inline view may have errored on main). Dead `.cd-report-banner` CSS. `phone.regex` messages never fire. `" Your care team"` and `" Managed profile"` have leading spaces in BR lang (BR bugs, will fix since they aren't on main).
- **Wrong test fixtures** in `CaseDetailPage.test.tsx:24,91` (viewPath and 202 copy). `PatientTrail.test.tsx` is misnamed.
- **Tests that pin current non-parity behaviour** (e.g. `TherapistDetailPage.test.tsx:26` on_hold under Active) will change with Q7.
