# Appendix A: raw recon notes

Read-only notes collected on 2026-11-20/21. Paths starting with `main:` were read from a `git archive main` copy (never checked out); other paths are this branch (`work/from-play`). Kept verbatim as evidence for [the recon](../patient-panel-react-recon.md).

```text
Read-only recon of the Filament Patient panel from `main` (extract at main:). Nothing was edited.

## 0. File key (tags used below)

Base = main:

- [PROV] Base/app/Providers/Filament/PatientPanelProvider.php
- [STY] Base/resources/views/filament/patient/styles.blade.php
- [BOOT] Base/resources/views/filament/patient/theme-bootstrap.blade.php
- [SOPEN] Base/resources/views/filament/patient/laralcn/shell-open.blade.php
- [SCLOSE] Base/resources/views/filament/patient/laralcn/shell-close.blade.php
- [MNAV] Base/resources/views/filament/patient/laralcn/mobile-nav.blade.php
- [SFOOT-DEAD] Base/resources/views/filament/patient/sidebar-footer.blade.php (not included anywhere)
- [SHDR] Base/resources/views/filament/shared/laralcn/sidebar-header.blade.php
- [SBRAND] Base/resources/views/filament/shared/laralcn/sidebar-brand-button.blade.php
- [SNAV] Base/resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php
- [SACCT] Base/resources/views/filament/shared/laralcn/sidebar-account-footer.blade.php
- [SPROV] Base/resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php
- [SACCT-STY] Base/resources/views/filament/shared/laralcn-sidebar-account-styles.blade.php (includes [SA])
- [DBL-STY] Base/resources/views/filament/shared/dashboard-brand-logo-styles.blade.php (includes [DBL])
- Components (Base/resources/views/components/laralcn/...): [C-index] sidebar/index, [C-mbtn] sidebar/menu-button, [C-hdr] sidebar/header, [C-ftr] sidebar/footer, [C-trg] sidebar/trigger, [C-cnt] sidebar/content, [C-menu] sidebar/menu, [C-mitem] sidebar/menu-item, [C-grp] sidebar/group, [C-rail] sidebar/rail, [C-bc-idx] breadcrumb/index, [C-bc-list] breadcrumb/list, [C-bc-item] breadcrumb/item, [C-bc-page] breadcrumb/page, [C-bc-sep] breadcrumb/separator, [C-avatar] avatar
- Patient CSS (Base/public/css/filament/Patient/...): [PP] patient-panel.css, [LS] laralcn-sidebar.css, [TE] treatment-experience.css, [DO] Pages/dark-overrides.css, [CD] Pages/case-detail.css, [PR] Pages/profile.css, [RP] Pages/reports.css, [TD] Pages/therapist-detail.css
- Shared CSS (Base/public/css/filament/shared/...): [SA] laralcn-sidebar-account.css, [DBL] dashboard-brand-logo.css, [MF] manrope.css, [SB] scrollbar.css, [BC] breadcrumb.css, [PGF] pagination-footer.css, [PPS] panel-page-search.css
- [RCSS] Base/resources/css/filament-panel.css
- Pages: [REP] Base/app/Filament/Patient/Pages/Reports.php, [NOT] .../Pages/Notifications.php, [PRO] .../Pages/Profile.php, [CASE] .../Pages/CaseDetail.php, [THER] .../Pages/TherapistDetail.php, [BNP] Base/app/Filament/Shared/Pages/BaseNotificationsPage.php, [MW] Base/app/Core/Auth/Middleware/EnsureUserIsPatient.php

NOT in the extract (cannot verify): Base/resources/css/laralcn-tokens.css and laralcn-collapsible.css (imported at [RCSS]:10-11, so Tailwind theme tokens such as --radius and the sidebar color mapping are unverifiable), FilamentRedirectToLogin.php ([PROV]:79), public/css/filament/form-modal.css, page-loader.css, loading.css, public/Images/*, public/fonts/*, all Filament vendor CSS.

Tailwind utility classes used in markup (size-4, h-8, p-2, gap-2, text-sm, rounded-md, etc.) are NOT defined in source. Where I give a px value for one, it is the Tailwind v4 default and is labelled as such.

## 1. Provider, fonts, theme, routes, auth

Root font size: no `html`, `:root` or `body` font-size is set anywhere in the extract (patient, shared, resources/css, views). Browser default (16px) is assumed for rem math. Filament core CSS is not in the extract.

Font family:
- [PROV]:45-50 `->font('Manrope', asset('css/filament/shared/manrope.css'), LocalFontProvider::class, [asset('fonts/manrope/manrope-latin-wght-normal.woff2')])`
- [MF]:7-16 @font-face 'Manrope', font-style normal, font-weight 400 700, font-display swap, src url('/fonts/manrope/manrope-latin-wght-normal.woff2') format woff2, latin unicode-range.
- [MF]:19 `--tl-font-sans: "Manrope", "Segoe UI", system-ui, sans-serif;`
- [MF]:84-88 `.fi-panel-patient { font-family: var(--font-family, var(--tl-font-sans)); font-size: var(--tl-type-body-size); font-weight: var(--tl-type-body-weight); }` which resolves to 14px / 400.
- [MF]:28 `--tl-type-body-size: 14px`, [MF]:29 `--tl-type-body-weight: 400`. [MF]:22 `--tl-type-dashboard-size: 28px`, [MF]:23 weight 700.
- `--font-family` is injected by Filament (vendor, not in source; [RCSS]:25-27 comment says so).
- No Google Fonts or other external font link in the extract.

Colour:
- [PROV]:51-54 `->colors(['primary' => '#0EA5E9', 'success' => '#639922'])`. No other colours configured. Shade scale generation is Filament default, not in source.
- [PROV]:56 `->darkMode(false)`. Dark look is driven by `html[data-theme]` (see [BOOT]).

Panel identity and chrome:
- [PROV]:38 `->id('patient')`
- [PROV]:39 `->path('patient-dashboard')` (URLs under /patient-dashboard)
- [PROV]:41 `->brandName('TheraLink · Patient Portal')`
- [PROV]:42 `->brandLogo(asset('Images/Logo-dashboards.webp')?v=filemtime)`; [PROV]:44 `->brandLogoHeight('50px')`. Neither is referenced by the shell markup; the shell renders its own logo ([SOPEN]:98-102). Effectively unused unless Filament renders its own logo.
- [PROV]:43 `->favicon('/favicon.ico?v=...')`; [BOOT]:7-10,16-19,33 swaps favicon to 'Images/black icon.png' (white theme) or 'Images/white icon.png' (colored/dark).
- [PROV]:57 `->topbar(false)`; [PROV]:58 `->navigation(false)`. Filament sidebar and topbar are hidden by [CSS LS]:578-586.
- [PROV]:55 `->defaultAvatarProvider(TheraLinkUiAvatarsProvider::class)`
- [PROV]:115 `->spa()`
- [PROV]:59-62 `->discoverPages(in: app_path('Filament/Patient/Pages'), for: 'App\Filament\Patient\Pages')`
- [PROV]:40 `->login(null)` (no Filament login page).

Theme model:
- [BOOT]:3-5 allowed themes ['colored','white','dark'], default 'colored', from `patient.panel_theme`. [SOPEN]:78-80 does the same for the shell `data-theme`. [BOOT]:54 sets `data-theme` on `<html>`.

Render hooks ([PROV]:119-168):
- HEAD_START (119-130): components.csp-bootstrap, filament.patient.theme-bootstrap, filament.shared.css-gate-critical
- STYLES_AFTER (131-134): filament.patient.styles ([STY])
- BODY_START (135-138): components.loading.css-gate
- LAYOUT_START (139-142): filament.patient.laralcn.shell-open ([SOPEN])
- LAYOUT_END (143-146): filament.patient.laralcn.shell-close ([SCLOSE])
- SCRIPTS_AFTER (147-168): filament.shared.laralcn.collapsed-groups-script (passes Filament::getNavigation()), filament.shared.panel-page-search-scripts, filament.shared.loading-scripts, filament.shared.flag-searchable-select-scripts, filament.shared.filament-realtime-echo

Middleware:
- [PROV]:63-77 (web): EncryptCookies, AddQueuedCookiesToResponse, StartSession, AssignCspNonce, AuthenticateSession, ShareErrorsFromSession, VerifyCsrfToken, SubstituteBindings, DisableBladeIconComponents, DispatchServingFilamentEvent, ApplyContentSecurityPolicy, PreventSensitiveResponseCaching, BlockDuringMaintenance
- [PROV]:78-82 (auth): FilamentRedirectToLogin (not in extract), EnsureUserIsPatient, RecordUserLastSeen
- [PROV]:83-114 authenticatedRoutes: group middleware `throttle:pdf-exports` with GET /view/case/{injuryId} (report.case.view), /view/session/{sessionId} (report.session.view), /exports/case/{injuryId} (exports.case), /exports/session/{sessionId} (exports.session)

Auth:
- [MW]:20-43 non-patient user gets 403; inactive patient (`is_active` false) is logged out and redirected to '/login' with error.

Navigation (what Filament::getNavigation() returns for this panel):

| Item | Label | Icon | Sort | URL | Source |
|---|---|---|---|---|---|
| Reports (Home) | 'Home' (title and nav label) | heroicon-o-home | 1 | /patient-dashboard (slug '' via getRoutePath '/' and getSlug '') | [REP]:23, 27, 29, 31, 48-56 |
| Notifications | 'Notifications' (getNavigationLabel) | heroicon-o-bell | 5 | /patient-dashboard/notifications | [NOT]:13, 15, 17 (navigationGroup null), 19-22; [BNP]:457-460 |
| Profile | 'Profile' | heroicon-o-user-circle | 5 | /patient-dashboard/profile (slug from class name, no override; Filament default) | [PRO]:38, 42, 44, 46 |
| CaseDetail | hidden (shouldRegisterNavigation false) | | | slug 'case/{encryptedInjuryId}' | [CASE]:28-32 |
| TherapistDetail | hidden (shouldRegisterNavigation false) | | | slug 'therapist/{encryptedPatientId}' | [THER]:22-26 |

- Sort ties at 5 (Notifications and Profile); tie order is Filament default, not in source.
- Mobile label for Home is 'Treatment' ([MNAV]:20). Desktop label stays 'Home'.
- Notifications badge is rendered by [SNAV]:99-101 (desktop) and [MNAV]:16-18 (mobile).
- Home is forced active on /patient-dashboard/therapist/* and /patient-dashboard/case/* ([SOPEN]:19-28).

Cookie and state:
- Sidebar state cookie `patient_sidebar_state` ([SOPEN]:73-76, [SPROV]:49 sets max-age=604800 = 7 days, path=/). Desktop localStorage key `patient_sidebar_state_desktop_open` ([SPROV]:11).
- Cmd/Ctrl+B toggles sidebar ([SPROV]:58-63).

## 2. --pt-* custom properties

Columns: Light = base `:root` value. White = `html[data-theme='white'] .fi-panel-patient`. Dark = `html[data-theme='dark'] .fi-panel-patient`.

### 2a. Declared in [PP]

| Token | Light (:root, [PP]:7-40) | Dark ([PP]:54-82 unless noted) |
|---|---|---|
| --pt-primary | #0EA5E9 (8) | #38BDF8 (55) |
| --pt-primary-dark | #0284C7 (9) | #7DD3FC (56) |
| --pt-primary-deeper | #0369A1 (10) | #BAE6FD (57) |
| --pt-primary-soft | #E0F2FE (11) | rgba(56, 189, 248, 0.16) (58) |
| --pt-primary-ring | rgba(14, 165, 233, 0.18) (12) | rgba(56, 189, 248, 0.24) (59) |
| --pt-primary-border | #BAE6FD (13) | rgba(148, 163, 184, 0.24) (60) |
| --pt-surface | #FFFFFF (15) | #0F172A (62) |
| --pt-surface-muted | #F8FAFC (16) | #0B1326 (63) |
| --pt-surface-subtle | #F1F5F9 (17) | #111C34 (64) |
| --pt-border | #E2E8F0 (19) | rgba(148, 163, 184, 0.15) (66) |
| --pt-border-strong | #CBD5E1 (20) | rgba(148, 163, 184, 0.24) (67) |
| --pt-text | #0F172A (22) | #F8FAFC (69) |
| --pt-text-secondary | #475569 (23) | #CBD5E1 (70) |
| --pt-text-muted | #5B6472 (24); overridden to #64748b in [TE]:3 | #94A3B8 (71); overridden to #a8b7cc by [TE]:6 |
| --pt-success | #639922 (26) | #94c748 (73) |
| --pt-success-soft | #eaf3de (27) | rgba(99, 153, 34, 0.18) (74) |
| --pt-success-border | rgba(99, 153, 34, 0.28) (28) | rgba(148, 199, 72, 0.28) (75) |
| --pt-radius-sm | 0.625rem (10px) (30) | none |
| --pt-radius-md | 0.875rem (14px) (31) | none |
| --pt-radius-lg | 1.125rem (18px) (32) | none |
| --pt-radius-xl | 1.5rem (24px) (33) | none |
| --pt-shadow-xs | 0 1px 2px rgba(15,23,42,0.04) (35) | 0 1px 2px rgba(2, 6, 23, 0.28) (77) |
| --pt-shadow-sm | 0 1px 3px rgba(15,23,42,0.06), 0 1px 2px rgba(15,23,42,0.04) (36) | 0 1px 3px rgba(2, 6, 23, 0.34), 0 1px 2px rgba(2, 6, 23, 0.28) (78) |
| --pt-shadow-md | 0 4px 12px rgba(15,23,42,0.08), 0 2px 4px rgba(15,23,42,0.04) (37) | 0 4px 12px rgba(2, 6, 23, 0.38), 0 2px 4px rgba(2, 6, 23, 0.28) (79) |
| --pt-shadow-lg | 0 10px 28px rgba(15,23,42,0.1), 0 4px 8px rgba(15,23,42,0.06) (38) | 0 10px 28px rgba(2, 6, 23, 0.42), 0 4px 8px rgba(2, 6, 23, 0.28) (80) |
| --pt-shadow-primary | 0 4px 14px rgba(14, 165, 233, 0.28) (39) | 0 4px 14px rgba(91, 164, 224, 0.2) (81) |

- White block [PP]:43-51 repeats the light values for primary, primary-dark, primary-deeper, primary-soft, primary-ring, primary-border, success, success-soft, success-border. Effectively no change from light.
- Undefined but referenced: `--pt-text-primary` is used at [RP]:841 with fallback #0F172A. Never declared.
- Declared in [PP]/[TE] but zero references in Patient CSS (grep): --pt-panel-bg, --pt-panel-accent-hover, --pt-primary-deeper, --pt-radius-xl.

### 2b. Shell-scoped --pt-panel-* ([LS])

Base = colored default, [LS]:3-69 (on `.patient-laralcn-shell`).

| Token | Colored (base) | White [LS]:71-93 | Dark [LS]:95-119 |
|---|---|---|---|
| --pt-panel-bg | #f8fafc (4) | not set | not set |
| --pt-panel-surface | #ffffff (5) | #ffffff (72) | #0f172a (96) |
| --pt-panel-surface-alt | #f1f5f9 (6) | #f1f5f9 (73) | #111c34 (97) |
| --pt-panel-text | #0f172a (7) | #0f172a (74) | #f8fafc (98) |
| --pt-panel-text-muted | #6b7280 (8) | #6b7280 (75) | #94a3b8 (99) |
| --pt-panel-border | #e5e7eb (9) | #e5e7eb (76) | rgba(148,163,184,0.15) (100) |
| --pt-panel-accent | #0ea5e9 (10) | #0ea5e9 (77) | #38bdf8 (101) |
| --pt-panel-accent-hover | #0284c7 (11) | #0284c7 (78) | #7dd3fc (102) |
| --pt-panel-accent-soft | rgba(14,165,233,0.12) (12) | same (79) | rgba(56,189,248,0.18) (103) |
| --pt-panel-accent-contrast | #ffffff (13) | not set | #08111f (104) |
| --pt-panel-brand-green | #4eae92 (14) | not set | not set |
| --pt-panel-brand-blue | #2080be (15) | not set | not set |
| --pt-panel-frame-from | var(--pt-panel-brand-blue) = #2080be (16) | #ffffff (80) | #08111f (105) |
| --pt-panel-frame-to | var(--pt-panel-brand-green) = #4eae92 (17) | #f8fafc (81) | #0f2740 (106) |
| --pt-panel-sidebar-bg | var(--pt-panel-frame-from) = #2080be (18) | #f8fafc (82) | #0a1629 (107) |
| --pt-panel-sidebar-text | #ffffff (19) | #0f172a (83) | #e2e8f0 (108) |
| --pt-panel-sidebar-border | rgba(255,255,255,0.18) (20) | #e5e7eb (84) | rgba(148,163,184,0.14) (109) |
| --pt-panel-sidebar-accent | color-mix(in srgb, #2080be 42%, transparent) (21) | #e0f2fe (85) | rgba(56,189,248,0.16) (110) |
| --pt-panel-sidebar-accent-text | #ffffff (22) | #0369a1 (86) | #e0f2fe (111) |
| --pt-panel-sidebar-ring | color-mix(in srgb, #2080be 65%, transparent) (23) | #0ea5e9 (87) | rgba(56,189,248,0.5) (112) |
| --pt-panel-topbar-bg | #ffffff (24) | #ffffff (88) | #0f172a (113) |
| --pt-panel-input-bg | #ffffff (25) | #ffffff (89) | #111c34 (114) |
| --pt-panel-input-border | #d1d5db (26) | #d1d5db (90) | rgba(148,163,184,0.22) (115) |
| --pt-panel-input-ring | rgba(14,165,233,0.25) (27) | same (91) | rgba(56,189,248,0.24) (116) |
| --pt-panel-card-bg-elevated | #ffffff (28) | not set | #111c34 (117) |

Derived shell tokens (same block):
- --patient-shell-frame-from / -to: [LS]:29-30
- --patient-shell-frame-gradient: [LS]:31-36 `linear-gradient(to bottom left, var(--patient-shell-frame-to) 0%, color-mix(in srgb, from 50%, to) 52%, var(--patient-shell-frame-from) 100%)`. Colored resolves to #4eae92 0%, mix 52%, #2080be 100%. White [LS]:92 `linear-gradient(to bottom left, #f8fafc 0%, #ffffff 100%)`. Dark [LS]:118 `linear-gradient(to bottom left, #0f2740 0%, #0b1930 50%, #08111f 100%)`.
- --patient-shell-frame-gap 0.5rem (38); --patient-shell-content-radius 0.875rem (39)
- --sidebar-width 16rem (40), --sidebar-width-icon 3rem (41), --sidebar-width-mobile 18rem (42). [SOPEN]:86 sets 15rem / 3rem / 18rem inline on the provider, which wins for the shell.
- Shadcn-style aliases: --sidebar: var(--pt-panel-sidebar-bg) (44); --sidebar-foreground (45); --sidebar-primary (46) = accent-contrast; --sidebar-primary-foreground (47) = accent; --sidebar-accent (48); --sidebar-accent-foreground (49); --sidebar-border (50); --sidebar-ring (51); --primary (52); --primary-foreground (53); --ring (54); --background (55) = surface; --foreground (56) = text; --border (57) = pt-panel-border; --muted-foreground (58) = text-muted; --accent (59) = surface-alt; --accent-foreground (60) = text.

## 3. Shell

### 3a. Sidebar width and layout
- Desktop expanded: 15rem = 240px ([SOPEN]:86 inline). Overrides the 16rem default at [LS]:40.
- Desktop icon-collapsed: 3rem = 48px ([SOPEN]:86; [LC-index]:12-27 gap and panel width logic).
- Mobile off-canvas sheet: 18rem = 288px, max-width min(18rem, 100vw), height 100dvh ([LS]:696-705). Breakpoint is max-width 767px in JS ([SPROV]:30, 42) and Tailwind `md` (768px) on the desktop wrapper ([C-index]:31).
- Desktop fixed panel: fixed, inset-y 0, height 100dvh ([LS]:657-662), z-index 10 ([C-index]:40).
- Panel: no border on desktop ([LS]:664-672 border-left/right 0 !important; background-image is the gradient). White theme adds inset box-shadow 1px ([LS]:674-677).
- Inset (content card): margin 0.5rem all sides ([LS]:137), background var(--background) ([LS]:134), border-radius 0.875rem ([LS]:138), min-height calc(100svh - 1rem) ([LS]:139).
- Mobile (≤767): frame gap 0 and radius 0 ([TE]:169).
- Sidebar is `hidden md:block` ([C-index]:31); mobile is a sheet that only mounts when isMobile ([C-index]:52).

### 3b. Logo block
- Header wrapper: `flex shrink-0 flex-col gap-2 p-2` ([C-hdr]:5, Tailwind p-2 = 0.5rem, gap-2 = 0.5rem).
- Row: `laralcn-sidebar-header__row flex w-full items-center gap-1` ([SHDR]:12).
- Brand button: size "lg" = `h-12` (3rem = 48px), `text-sm` ([C-mbtn]:21), overridden font-size 1rem and min-height 44px ([LS]:157-161). Brand button content centred ([LS]:234-236).
- Mark: min-height 2rem ([LS]:238-244), overrides [SHDR]/[DBL] 2.5rem ([DBL]:109-113).
- Logo img: height 1.75rem (28px), width auto, max-width min(11.5rem, 100%), transform none ([LS]:246-253). Overrides [DBL]:115-123 (2.5rem with scale 2.25).
- White theme on-light logo: height 2.5rem, max-width min(11.5rem,100%), transform scale(2.25) ([LS]:193-199).
- Logo assets from [SOPEN]:98-102: on-dark 'Images/white-logo-dashbaord.png' (sic), on-light 'Images/Logo-dashboards.webp'. Icon: on-dark 'Images/white icon.png', on-light 'Images/black icon.png'. Icon size 1.75rem ([DBL]:125-130), shown when collapsed ([LS]:218-232, [DBL]:154-156).
- Collapsed brand button 2.75rem = 44px square with padding 0 ([DBL]:138-143; [LS]:736-741).
- Tooltip text default 'TheraLink · Patient' ([SBRAND]:29).
- Sidebar trigger (desktop only): `inline-flex size-7` (Tailwind 1.75rem = 28px), icon size-4 ([C-trg]:5); shown ≥768 via [DBL]:74-76 (!important) and hidden default ([DBL]:53-56).

### 3c. Nav groups and items
- Group wrapper: `p-0 px-2 py-0.5` (padding 0.125rem top/bottom, 0.5rem left/right) ([SNAV]:21).
- Patient groups have no label (navigationGroup null), so the non-collapsible branch renders ([SNAV]:110-114).
- Menu list: `flex w-full min-w-0 flex-col gap-1` (gap 0.25rem) ([C-menu]:5).
- Content wrapper: `flex min-h-0 flex-1 flex-col gap-2 overflow-auto`, plus shell padding-top 0.625rem (10px), overflow-y auto, overscroll contain ([LS]:721-730).
- Item button: height `h-8` (Tailwind 2rem) but min-height 44px wins, so effective 44px ([LS]:157-158). Padding `p-2` (0.5rem). Gap `gap-2` (0.5rem). Radius `rounded-md` (token not in extract, Tailwind v4 default 0.375rem). Font-size 1rem (16px) ([LS]:159), font-weight inherits 400, active `data-[active=true]:font-medium` (500) ([C-mbtn]:11). Label truncates ([C-mbtn]:11 `[&>span:last-child]:truncate`).
- Icon: `<x-filament::icon class="size-4 shrink-0">` = 1rem / 16px ([SNAV]:94, 158; [C-mbtn]:11 `[&>svg]:size-4`).
- Transition: background-color and color 0.15s ease ([LS]:160).
- Collapsed: item 44x44 !important ([LS]:736-741).
- Focus: ring-sidebar-ring, focus-visible:ring-2 ([C-mbtn]:11).

### 3d. Nav active / hover state
- Active and hover both: background var(--sidebar-accent) !important, color var(--sidebar-accent-foreground) !important ([LS]:163-167). SVG colour follows ([LS]:169-172).
- Colored: bg color-mix(#2080be 42%, transparent), text #ffffff.
- White: bg #e0f2fe, text #0369a1.
- Dark: bg rgba(56,189,248,0.16), text #e0f2fe.
- Badge for Notifications: [SNAV]:99-101.

### 3e. Sidebar footer (account block)
- Footer wrapper: `flex shrink-0 flex-col gap-2 p-2` ([C-ftr]:5), class `laralcn-sidebar-account-footer` ([SACCT]:13). Shell sets margin-top auto and background color-mix(sidebar-bg 90%, black 10%) ([LS]:364-367). Shared sets border-top 1px var(--sidebar-border) and padding-top 0.625rem ([SA]:4-7). Note: `p-2` and `padding-top: .625rem` conflict. Shared rule is unlayered, so it probably wins under Tailwind v4 layering, but this must be checked in a browser.
- Row: `.laralcn-sidebar-account` flex, align center, gap 0.5rem, width 100% ([SA]:9-15; [LS]:369-371).
- Identity block (link to Profile, wire:navigate): padding 0.375rem 0.5rem, gap 0.625rem, radius 0.5rem, hover bg var(--sidebar-accent) ([SA]:17-36; [LS]:174-177).
- Avatar: size-8 (2rem), rounded-lg, fallback first letter of userName ([SACCT]:21-25; [C-avatar]:10).
- Name: 0.875rem (14px) / weight 500 / line-height 1.25, colour var(--sidebar-foreground) ([SA]:38-44).
- Email: 0.75rem (12px) / line-height 1.2, margin-top 0.125rem; shell colour color-mix(sidebar-text 75%, transparent) ([SA]:46-51; [LS]:153-155).
- Sign-out button: min-height 44px ([LS]:732-734), min-width 2.5rem, background color-mix(sidebar-bg 72%, white 28%), border var(--pt-panel-sidebar-border), colour var(--pt-panel-sidebar-text) ([LS]:373-378). Shared: padding 0.375rem 0.625rem, gap 0.375rem, radius 0.5rem, font 0.8125rem / weight 500 / line-height 1 ([SA]:57-73). Hover: bg rgba(220,38,38,0.18), border rgba(248,113,113,0.42), colour #ffffff ([LS]:380-384).
- Icon: heroicon-o-arrow-right-on-rectangle size-4 (16px) ([SACCT]:57). Label 'Sign out' hidden when collapsed ([SACCT]:58).
- Collapsed: width 2rem min-width 2rem, padding-inline 0 ([SA]:97-101).
- Dead code: [SFOOT-DEAD] and its `.pt-sidebar-*` rules in [PP]:85-157 (footer 14px 16px, avatar 36px, name 13px/600, role 11px uppercase, logout 32x32) are not included anywhere.

### 3f. Top bar
- Element: [SOPEN]:124, class `relative flex shrink-0 items-center gap-2 border-b border-border`. Background var(--pt-panel-topbar-bg) (#ffffff colored/white, #0f172a dark) ([LS]:142-151). Border-bottom 1px, colour via --border = --pt-panel-border. Top corners radius var(--patient-shell-content-radius) 0.875rem. z-index 30.
- Padding desktop: 0.75rem block, 2rem inline (≥768) ([LS]:147-148, 255-259). Min-height 0 ([LS]:146).
- Padding mobile (≤767): 0.5rem 1rem, min-height 64px, position sticky top 0 ([TE]:170).
- Computed desktop height: 0.75rem + 44px account button + 0.75rem = 68px (derived, not declared).
- Left side desktop: breadcrumb only. Sidebar trigger and separator are hidden ≤767 ([TE]:171) and ≥768 ([DBL]:68-72). Breadcrumb ([SOPEN]:130-147): `breadcrumb/list` text-sm (0.875rem) text-muted-foreground, gap 1.5 / sm:2.5 ([C-bc-list]:5). Current page `font-normal text-foreground` ([C-bc-page]:5). Separator svg size-3.5 ([C-bc-sep]:5). Root crumb label 'Patient' is replaced with 'Your treatment' ([SOPEN]:139, 142). Non-last crumbs hidden below 768 ([LS]:261-269).
- Left side mobile: `.pt-mobile-brand` 'TheraLink' with span 'Your treatment portal' ([SOPEN]:129). Visible ≤767 only ([TE]:155, 172-173). Brand 1.125rem (18px) / weight 750 / accent colour (--pt-panel-accent); span 0.75rem (12px) / weight 400 / --pt-panel-text-muted. Breadcrumb hidden on mobile ([TE]:171).
- Right side: header-end ([LS]:322-331) flex, gap clamp(0.375rem, 1vw, 0.75rem); ≤640 gap 0.4rem ([LS]:552-555).
- Account button: class size-8 (Tailwind 2rem) but min-width/min-height 44px override ([LS]:303-308) → 44x44. Contains avatar size-8 rounded-full ([SOPEN]:155-165).
- Dropdown menu: min-width 11rem, width max-content, border 1px var(--pt-panel-border), radius 0.875rem, background var(--pt-panel-surface-alt), shadow 0 18px 38px rgba(2,6,23,0.28) ([LS]:341-353).
- Menu items: 'Profile & appearance' (.pt-account-link, min-height 44px, padding 0.5rem 0.75rem, font 0.875rem) ([SOPEN]:168; [TE]:154) → settings URL (Profile). Sign out button ([SOPEN]:171-176, Tailwind px-3 py-2 text-sm); min-height 44px only ≤767 ([TE]:190).

### 3g. Content area
- Filament page header hidden (`header.fi-header` display none) ([PP]:164-167).
- `.fi-page` padding (desktop): inline 1rem, top 0.25rem, bottom 1rem ([LS]:615-619); ≥768 inline 1.5rem ([LS]:634-638).
- `.fi-page` padding (mobile ≤767): 0.75rem 1rem calc(88px + safe-area-bottom) ([TE]:174) — the 88px clears the bottom nav.
- `.fi-page-content` and `.patient-page-shell` padding-top var(--patient-content-inset-y) = 0.35rem ([LS]:621-632).
- `.pt-page`: gap 1.75rem, padding 0.25rem 0 3rem, max-width none ([PP]:312-321). Overridden: gap 1.25rem ([TE]:8-11), padding-bottom 1rem ([TE]:10), max-width 1200px margin-inline auto ≥768 ([TE]:165), gap 1rem ≤767 ([TE]:176).
- Page title: .admin-page-header__title 28px / 700 ([MF]:106-111, [PP]:215-222); 1.5rem ≤767 ([TE]:175).
- Notifications page: `.notif-page` max-width none, padding 0 ([PP]:270-276).

### 3h. Mobile bottom nav ([MNAV] + [TE]:178-189, ≤767 only)
- Element: `<nav class="pt-mobile-nav">`, display grid, 3 equal columns, position fixed bottom 0 left 0 right 0, z-index 35, background var(--pt-panel-surface), border-top 1px var(--pt-panel-border), padding 0.375rem top, calc(0.375rem + safe-area-bottom) bottom, max(0.5rem, safe-area) sides, box-shadow 0 -4px 18px rgba(15,23,42,0.05) ([TE]:178-184).
- Items (from navGroups, non-hidden with URL): Treatment (Reports, label 'Treatment'), Notifications (with badge), Profile.
- Link: flex column centred, gap 0.25rem, min-height 56px, radius 12px, colour var(--pt-panel-text-muted), font 0.75rem / weight 600 ([TE]:185).
- Active (aria-current): colour var(--pt-panel-accent), background var(--pt-panel-accent-soft) ([TE]:186). Dark label #8bc5f2 ([DO]:275-277).
- Icon wrapper 24x24 (relative), svg 24x24 ([TE]:187-188). Badge offset right -14px top -4px ([TE]:189).

### 3i. Missing or unverified items
- Mobile sidebar has no visible open control. [TE]:171 hides `.laralcn-shell-header-trigger` ≤767 and the sidebar panel is `hidden md:block`. Only Cmd/Ctrl+B ([SPROV]:58-63) opens the sheet. Worth verifying in a browser.
- `.patient-laralcn-shell__header .panel-page-search*` ([LS]:271-320) and [PPS] show-hide rules are dormant: no panel-page-search markup exists in the patient shell.

## 4. Media and container queries

No `@container` rules exist in any Patient CSS. Conditional at-rules below are listed in full.

### 4a. [PP] patient-panel.css
| Line | Condition | Change |
|---|---|---|
| 177 | (min-width: 768px) | .admin-page-header becomes row, align flex-start, justify space-between, gap 1rem; __actions flex-shrink 0, padding-top 0.15rem |

### 4b. [LS] laralcn-sidebar.css
| Line | Condition | Change |
|---|---|---|
| 255 | (min-width: 768px) | header padding-inline 1.5rem → 2rem |
| 265 | (min-width: 768px) | breadcrumb-collapsible items display block (hidden below) |
| 542 | (max-width: 960px) | theme selector label hidden; trigger min-width 7.75rem |
| 552 | (max-width: 640px) | header-end gap 0.4rem; theme trigger min-width 7rem, height 2.25rem, padding-inline 0.65rem, font 0.75rem |
| 565 | (max-width: 480px) | theme trigger min-width 6.5rem |
| 634 | (min-width: 768px) | .fi-page padding-inline 1rem → 1.5rem |
| 688 | @supports not (height: 100dvh) | sidebar panel height/max-height 100svh |
| 707 | @supports not (height: 100dvh) | mobile panel height/max-height 100svh |
| 768 | (pointer: coarse), (any-pointer: coarse) | background-attachment: scroll on shell, provider, sidebar inner, mobile panel (touch-laptop scroll fix) |

### 4c. [TE] treatment-experience.css
| Line | Condition | Change |
|---|---|---|
| 158 | (max-width: 1199px) | .cd-table-wrap hidden; .cd-session-cards flex column gap 1rem |
| 162 | (min-width: 768px) | .pt-back-link hidden; .pt-desktop-breadcrumb block; .pt-page/.td-page/.cd-page max-width 1200px, margin-inline auto |
| 167 | (max-width: 767px) | Mobile shell: scroll-padding 80px 110px; shell frame gap 0, radius 0; header sticky, padding 0.5rem 1rem, min-height 64px; header trigger/separator/breadcrumb hidden; .pt-mobile-brand shown; .fi-page padding 0.75rem 1rem calc(88px+safe-area); page gap 1rem; inputs font 16px; .pt-mobile-nav shown (3-col fixed bottom) with link rules; header sign-out min-height 44px; card and button stacking for cd/td/pt-file/pt-case-report; theme selector full width; dropdown above trigger |
| 228 | (prefers-reduced-motion: reduce) | transitions/animations/scroll-behavior none for .fi-panel-patient descendants |

### 4d. [DO] Pages/dark-overrides.css
No @media.

### 4e. [CD] Pages/case-detail.css
| Line | Condition | Change |
|---|---|---|
| 236 | (prefers-reduced-motion: reduce) | .cd-payment-badge--unpaid animation none |
| 561 | (max-width: 900px) | .cd-table-wrap hidden; .cd-session-cards flex column gap 0.75rem |
| 574 | (max-width: 640px) | .cd-report-banner column stretch; banner actions .tm-btn full width centred; .cd-cell-action width auto; .cd-session-card__details 1 column |

### 4f. [PR] Pages/profile.css
| Line | Condition | Change |
|---|---|---|
| 221 | (max-width: 1100px) | .pt-prof-grid 2 columns |
| 227 | (max-width: 640px) | .pt-prof-grid 1 column; .pt-input and nationality-select inputs min-height 44px; .pt-eye-btn 44x44 |
| 632 | (max-width: 1100px) | .pt-prof-password-grid 2 columns |
| 638 | (max-width: 640px) | .pt-prof-password-grid 1 column |
| 683 | (max-width: 430px) | phone-country-input stacks column; flag-select full width |
| 784 | (max-width: 640px) | reminders card padding 0.875rem; switch 3.25rem x 2rem; knob 1.625rem; checked knob translateX(1.25rem) |

### 4g. [RP] Pages/reports.css
| Line | Condition | Change |
|---|---|---|
| 17 | (max-width: 640px) | .pt-home-stats 1 column |
| 102 | (max-width: 640px) | .pt-hero-stats and --triple 1 column, gap 0.5rem |
| 333 | (min-width: 640px) | .pt-therapist-grid 2 columns |
| 339 | (min-width: 1024px) | .pt-therapist-grid 3 columns |
| 763 | (max-width: 640px) | .pt-file-card column; aside full width; actions stretch; .pt-file-btn flex 1; primary full width |
| 880 | (max-width: 640px) | .pt-case-report-card column; .tm-btn full width |

### 4h. [TD] Pages/therapist-detail.css
| Line | Condition | Change |
|---|---|---|
| 133 | (max-width: 640px) | .td-case-card column with stretch, gap 0.875rem; card-main full width; meta line-height 1.5; .td-case-btn full width |

Totals: 28 @media blocks (1 PP, 7 LS, 4 TE, 3 CD, 6 PR, 6 RP, 1 TD) plus 2 @supports in LS.

### 4i. Shared sheets loaded by the patient shell (for completeness)
| File | Line | Condition | Change |
|---|---|---|---|
| [BC] breadcrumb.css | 148 | (max-width: 767px) | .tl-breadcrumb__list--truncate current crumb max-width min(100%, 12.5rem) |
| [DBL] dashboard-brand-logo.css | 68 | (min-width: 768px) | header trigger and separator display none !important; sidebar header trigger inline-flex !important |
| [PGF] pagination-footer.css | 72 | (max-width: 640px) | .tl-pagination column; summary full width, ordered first |
| [PGF] pagination-footer.css | 150 | (hover: none) and (pointer: coarse) | pagination buttons min 44x44 |
| [PPS] panel-page-search.css | 130 | (min-width: 1024px) | shortcut inline-flex |
| [PPS] panel-page-search.css | 183 | (max-width: 1023px) | .panel-page-search display none !important (desktop-only search) |

Not loaded by the shell: [SB] scrollbar.css, [SA], [MF], empty-state, filament-toast, laralcn-sidebar-account have no media. notifications.css (1856 lines, many @media) is loaded only by filament/shared/pages/notifications.blade.php:12.

## 5. Load mechanics
- Page-level Pages CSS is loaded from each page view, not globally: case-detail.blade.php:4,8; profile.blade.php:12,16; reports.blade.php:4,8; therapist-detail.blade.php:4,8 (dark-overrides included by each page).
- Global order in [STY] (only the first and last items matter): shared breadcrumb, panel-page-search, nationality-select, [PP], form-modal, pagination-footer, empty-state, @vite RCSS (line 12), [LS] (13), [TE] (14), scrollbar-styles, loading-styles, filament-toast. [SA] and [DBL] are included at the top (lines 1-2).
- [PP]:392-395 caps `.fi-panel-patient svg:not(.fc-icon)` at max-width/height 2em. Applies to all icons in the panel.

## 6. Discrepancies and risks worth knowing
1. Desktop sidebar width: CSS default is 16rem ([LS]:40) but the inline value 15rem ([SOPEN]:86) wins.
2. Mobile has no sidebar trigger ([TE]:171). The mobile nav offers only Treatment, Notifications, Profile. Sidebar items (including Profile) are reachable only from the sheet, which can only be opened with Cmd/Ctrl+B.
3. Home label: 'Home' on desktop ([REP]:29), 'Treatment' on mobile ([MNAV]:20).
4. Brand: brandLogo and brandLogoHeight ([PROV]:42, 44) are not referenced by the shell, so the visible logo comes only from the shell's hard-coded asset list ([SOPEN]:98-102).
5. Footer padding conflict (p-2 vs padding-top .625rem) noted in 3e.
6. Dead markup/CSS: [SFOOT-DEAD] and [PP]:85-157 (.pt-sidebar-*); [LS]:271-320 panel-page-search rules.
7. Tokens not verifiable from the extract: --radius, --color-sidebar-*, text-sidebar-foreground/70 mapping, and the bg-primary tooltip colour, since laralcn-tokens.css is missing.
8. The main-src extract mirrors repo paths. Use [SOPEN], [LS], [PP] etc. with the Base path above.
```
