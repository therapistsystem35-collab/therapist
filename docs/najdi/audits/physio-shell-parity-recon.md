# Physio shell parity recon (sidebar, top bar, content frame)

2026-11-20. Read only. Branch `work/from-play` (working tree) against production.

## 0. Which production source

Production is not local `main`. Local `main` is `be1e0274c` (2026-11-10). `origin/main` is `7ed32dccd` (2026-11-16) and is the only branch with the **WhatsApp reminders** page and the plan-locked nav item ("Epic" pill). This recon reads `origin/main` (extracted with `git archive` to the scratchpad, no checkout).

Between the two, the shell changed only through additions: `sidebar-nav-item.blade.php` (new), `plan-lock-dialog.blade.php` (new), the `tl-nav-plan-lock*` and `tl-plan-lock-dialog*` rules in `laralcn-sidebar.css`, the plan-lock part of `mobile-nav.blade.php`, and `sidebar-store-script.blade.php`. No existing shell size was changed. Every size below holds for both.

Short names. On production:

- `SB` = `public/css/filament/Physio/laralcn-sidebar.css`
- `PP` = `physio-panel.css`
- `TT` = `theme-tokens.css`
- `BRAND` = `shared/dashboard-brand-logo.css`
- `ACCT` = `shared/laralcn-sidebar-account.css`
- `SRCH` = `shared/panel-page-search.css`
- `SHELL` = `resources/views/filament/physio/laralcn/shell-open.blade.php`
- `NAVG` = `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php`

In React, paths are under `resources/js/spa/`.

## 1. Zoom and root font size

| | Production | React |
|---|---|---|
| `html` font-size | not set, so the 16px browser default (no rule in any CSS the panel loads; the only `html{font-size}` is in `public/home.css`, which the panel does not load) | not set, so 16px (no rule in `styles/*.css` or `documents/critical/*.css`) |
| body font | `.fi-panel-physio { font-size: 14px; font-weight: 400 }` (TT, `--tl-type-body-size`) | inherits 16px (`styles/app.css:67-70` sets only colours) |
| family | Manrope (`shared/manrope.css`) | Manrope, then IBM Plex Sans Arabic (`tokens.css:414`) |

- The root font size is equal (16px), so it does not explain the drift and there is nothing to fix first.
- The **body** size differs (14 vs 16). It only affects text that inherits its size; shell components set their own sizes. Phase 2 sets shell text sizes explicitly rather than changing `body`, so no page text moves (hard rule 5).
- Zoom: I can't confirm 100% zoom from source, and I don't have the screenshots. Please confirm. Phase 2 verification measures both at deviceScaleFactor 1.

## 2–3. Values, side by side

Production values are read from CSS and Blade. React values are derived from Tailwind classes (v4 default scale, `--radius` 0.75rem), not measured in a browser. "Colored" is the default theme.

### Sidebar

| Item | Production | React today | Difference |
|---|---|---|---|
| Width expanded | **256px** (`--sidebar-width:16rem`, SB `.physio-laralcn-shell`) | 240px (`components/ui/sidebar.tsx:31` `15rem`) | +16px |
| Width collapsed | 48px panel (`--sidebar-width-icon:3rem`); content inset starts after it plus the 8px gap | 48px icon width, but the inset variant reserves `icon+1rem` = 64px (+2px) (`ui/sidebar.tsx:219-237`) | React rail is 16px wider |
| Mobile sheet | 288px, `max-width:min(18rem,100vw)` | 288px | equal |
| Background | gradient on the whole panel (`--physio-shell-frame-gradient`, `#4eae92` to `#2080be`) | same gradient on the frame (`styles/panel-theme.css:30-35`) | equal (to check in screenshots) |
| Header padding | `p-2` (8px), brand row 48px (`menu-button size=lg`, `h-12`) | `px-2 py-3`, row about 56px (`SidebarBrandHeader.tsx:24`) | React is taller |
| Content top padding | 10px (`[data-sidebar=content]` padding-top 0.625rem) | 4px (`py-1`) | +6px |
| Group padding | `px-2 py-0.5` (8px / 2px) (NAVG) | `p-2` + `py-1` (8px / 4px) | −2px block |
| Space between groups | 8px flex gap + 10px margin + 1px rule + 10px padding | 0 gap + group padding | see divider |

### Logo and toggle

| Item | Production | React today | Difference |
|---|---|---|---|
| Logo size | **28px** tall, `max-width:min(11.5rem,100%)`, `transform:none` (SB `.laralcn-sidebar-brand-button img`) | 32px tall (`h-8`) | −4px |
| Logo position | **centred** (`justify-content:center` on button and mark) | start | centre it |
| Collapsed logo | icon 28px in a 44px button (BRAND) | icon 32px (`size-8`) | −4px |
| Collapse toggle | **in the sidebar header**, beside the brand (`sidebar-header.blade.php`, gap-1), 28px square, 16px icon, colour `--sidebar-foreground`, visible ≥768px only; in collapsed mode the header becomes a column (gap 4px) | in the **top bar** (`AppShell.tsx:168`), 28px, 16px icon, plus a separator | move it |
| Top bar toggle | rendered but `display:none` at every width (BRAND ≥768, SB ≤767) | shown | remove (see 4.3) |
| Edge rail | 16px hit area on the sidebar edge, toggles (`sidebar/rail.blade.php`) | not checked | to check |

### Group headers and dividers

Production renders the **collapsible** branch of NAVG. In Filament v4.11.8 a `NavigationGroup` is collapsible by default, and `PhysioPanelProvider` never turns it off. The screenshot matches: each group has a chevron. That branch's trigger does not carry `data-sidebar="group-label"`, so the uppercase 11px rule in SB does **not** apply to it.

| Item | Production | React today | Difference |
|---|---|---|---|
| Header text | 12px, weight 500, sentence case, no tracking, `--sidebar-foreground` at 70% | 12px, weight 500, 70% (`ui/sidebar.tsx:409`) | equal |
| Header box | `h-8` (32px), `px-2`, radius 8px, hover `sidebar-accent` | `h-8`, `px-2`, no hover | add hover |
| Chevron | 14px (`size-3.5`), at the end (`ml-auto`), `m9 18 6-6-6-6`, rotates 90° when open, 200ms ease-out | none | add |
| Collapse | yes, grid-rows 0fr↔1fr, 200ms ease-out | no: the payload sends `collapsible:false` for physio (`app/Core/Spa/SpaShellBuilder.php:247-249`) | **decision 4.1** |
| State | starts open; the group of the current page is forced open; saved in localStorage `laralcn.navGroup.physio.<md5(label)>` = `'true'`/`'false'` | `SidebarNavGroups` already supports this with the same key format (`persist_key`, `SpaShellBuilder.php:192`) | same once enabled |
| Divider | `[data-sidebar=group] + [data-sidebar=group]`: `margin-top:10px; padding-top:10px; border-top:1px solid color-mix(in srgb, var(--sidebar-border) 55%, transparent)` (dark: 70%) | none | add |
| Row gap in group | 2px | 2px (`gap-0.5`) | equal |

### Nav item

| Item | Production | React today | Difference |
|---|---|---|---|
| Height / padding / gap | 32px / 8px / 8px | 32px / 8px / 8px | equal |
| Font | **16px** (`[data-sidebar=menu-button]{font-size:1rem}`), weight 400, active 500 | 14px (`text-sm`), 400, active 500 (colored: 600) | +2px; colored active weight |
| Icon | 16px | 16px | equal |
| Radius | 8px (`--radius` 0.625rem − 2px) | 10px (`rounded-md` on 0.75rem) | −2px |
| Active and hover (colored) | **same rule for both**: bg `--sidebar-accent` = `color-mix(in srgb,#2080be 42%,transparent)`, text and icon `#ffffff`, no shadow | active: white bg, brand text, 600, shadow `0 1px 2px rgba(15,23,42,.12)` (`panel-theme.css:110-112`); hover `rgba(255,255,255,.12)` | **different look**: translucent blue, not a white pill |
| Collapsed | 32×32, tooltip with the label | 32×32, tooltip | equal |

The screenshots don't show the active and hover difference, but the source does. Please confirm you want it matched (it is a visible change on every page).

### Badge (notifications)

| Item | Production | React today | Difference |
|---|---|---|---|
| Position | **absolute**, end 4px (`right-1`), top 6px, sibling of the link (`menu-badge.blade.php`) | inline after the label in the flex row | move to the end |
| Size | 20px tall, min-width 20px, padding 0 4px, 12px weight 500, tabular-nums | about 22px, padding 2px 8px, 12px weight 500, 1px border | smaller |
| Shape | radius 8px (`rounded-md`) | full pill | square-ish |
| Colour | bg `var(--physio-danger)` = `#dc2626` (dark `#f87171`), text `#fff`, all themes, active row too | colored: white bg with brand text; active row: brand bg with white text (`panel-theme.css:120-129`) | red |
| Hidden | count 0, collapsed rail | count 0, collapsed rail | equal |
| Poll | 120s (Livewire) | 120s (`NavBadges.tsx:6`) | equal |

### Plan-locked item (WhatsApp reminders)

Only on `origin/main`. Styles in SB under the `tl-nav-plan-lock` prefix; markup in `sidebar-nav-item.blade.php`.

- Row: bg `color-mix(currentColor 7%)`, `outline:1px dashed color-mix(currentColor 38%)` (hover 13% / 55%).
- The lock icon (16px) replaces the item icon. When collapsed, the item icon comes back with a 10.4px lock badge on it.
- Plan pill at the end: 18.4px tall, padding 0 7.2px, 10px weight 700, radius 999px, bg `#faeeda`, text `#854f0b`. The text is the unlocking plan's name ("Epic" in your screenshot).
- A plain click opens an upsell dialog (400px, lock icon, plan chip, title, body, "Upgrade plan" → Subscription, "Not now"). A new-tab click opens the page's lock screen.

### Sidebar footer

| Item | Production | React today | Difference |
|---|---|---|---|
| Case briefs meter | colored theme: white card, `margin-inline:8px`, padding `0.65rem 0.7rem 0.55rem`, radius `0.65rem`, label 11px, 4px bar | plain block `px-2 pb-2`, `text-label` | style the card |
| Footer | `p-2`, border-top, padding-top 10px | `p-2`, border-top | +2px top |
| Identity row | padding 6px 8px, radius 8px, gap 10px, hover `sidebar-accent` | `px-1 py-1`, gap 8px, radius 10px | sizes |
| Avatar | 32px, `rounded-lg` | 32px, rounded 12px | radius |
| Name / email | 14px/500 / 12px, `rgba(255,255,255,.75)` | 14px/400 / `text-label` (12.48px), muted | weight, colour |
| Sign out | **white button**: min-height 32px, padding 6px 10px, `1px solid var(--sidebar-border)`, radius 8px, bg `#fff`, text `#6b7280` 13px/500, icon `arrow-right-on-rectangle` 16px; hover bg `#fef2f2`, border `#fecaca`, text `#dc2626`; collapsed: 32px square, icon only | ghost button, 32px tall, 14px/500, LogOut icon | restyle |

### Top bar

| Item | Production | React today | Difference |
|---|---|---|---|
| Height | **min 68px** (`--physio-header-height:4.25rem`) | about 61px (12+36+12+1) | +7px |
| Padding | block 12px; inline 24px, **32px at ≥768px** | `px-page-gutter` 16px / 24px at ≥768px, `py-3` | inline +8px |
| Layout | start (`flex:1 1 0`) · search (`0 1 24rem`) · end (`flex:1 1 0`, end-aligned, gap `clamp(6px,1vw,12px)`): search centred. **1024–1280px: wraps to 2 rows** (label full width, then search and end, row-gap 10px) | 3-column grid at ≥768px, search centred, one row | 1024–1280 wrap |
| Background / border | `#fff`, border-bottom `1px #e5e7eb`, sticky, top corners 14px | `#fff`, border-bottom, no radius | radius |
| Start label | page `getBreadcrumbs()`, else `getTitle()`, else "Physio". 14px muted `#6b7280`, links `#155a7f` (hover `#1a6b9e`), current crumb **600, `#0f172a`**, 14px chevrons; ancestors hidden <768px | breadcrumb from page meta, else title, else "Physio"; current crumb `font-normal text-foreground`; ancestors hidden <768px | current weight 600 |
| Search width | `min(24rem,100%)` = **384px** max; 1024–1280: fills the row | 288px (md) / 320px (lg) | +64px |
| Search height | about 44px (input min-height 24px + padding 8.8px ×2 + border ×2); radius 12px; shadow `0 1px 2px rgba(15,23,42,.04)`; input 14px; icon 16px; ⌘K hint hidden | 36px button (`h-9`), radius 10px | +8px, radius |
| Search visible | ≥1024px | ≥1024px | equal |
| Daily briefing | 32×32, radius 8px, sparkles 16px, **≥1024px only** | 32px box, sparkles 20px, always shown | icon size, breakpoint |
| THEME | in the bar, before the avatar. Label "Theme" 12px/600, uppercase, tracking .04em, hidden ≤960px. Trigger 40px tall, min-width 136px, padding `0 12px 0 14px`, `1px #d1d5db`, radius 12px, 13px/600 (≤640px: 36px tall, min-width 112px, 12px; ≤480px: min-width 104px). Menu 176px, radius 12px, items min-height 35px, 13px/600 | inside the account menu as radio items (`ThemeSelector.tsx`) | **decision 4.2** |
| Avatar | button 32px (44px <1024px), avatar 32px circle, ring `2px rgba(26,107,158,.28)`; menu holds only "Sign out" | 32px circle, no ring; menu holds theme and "Sign out" | ring, touch size |
| Other | no bell, no language switch | none | equal |

### Content frame

| Item | Production | React today | Difference |
|---|---|---|---|
| Gap around panel | 8px all sides (`--physio-shell-frame-gap`); <768px: 0 | 8px at ≥768px (`md:m-2`); <768px: 0 | equal |
| Radius | **14px** (`--physio-shell-content-radius:0.875rem`); <768px: 0 | 16px (`md:rounded-xl`) | −2px |
| Border / shadow | **none** | `1px --border`, `shadow-sm` | remove |
| Height | `calc(100dvh - 16px)` | flex inside `h-svh` with `m-2` (same result) | equal |
| Panel bg | inset `#fff`, but the body under the top bar is **`#f8fafc`** (`--tl-panel-bg`) | body `--background` `#fff` | body grey (see 4.6) |
| Page padding inline | 16px <768, **20px 768–1279**, 24px ≥1280 (`.fi-page-content`, PP) | 16px <768, 24px ≥768 | 768–1279 −4px |
| Page padding block | top 12px, bottom 16px | top 16px, bottom 16px (fill pages: `lg:pt-3` 12px) | top −4px |
| Max width | **none** (`Width::None`) | 1536px (`max-w-content-wide`) on every physio page except appointments and templates/create | remove the cap (affects 1920) |

## 4. Production behaviour

- **Collapsible groups.** Open by default. The current page's group is forced open. Saved per group in localStorage (`laralcn.navGroup.physio.<md5>`). A second key, `collapsedGroups`, is written by `collapsed-groups-script` but nothing in the LaralCN shell reads it (dead on production; no need to port).
- **Collapsed sidebar.**
  - Width 48px.
  - Shows the 28px icon logo in a 44px button and 16px nav icons in 32×32 buttons.
  - Hides group headers (−32px margin, opacity 0), badges, plan pills, account text, sign-out label and the briefs meter. Tooltips show the label.
  - Stored in cookie `sidebar_state` (path `/`, 7 days) plus localStorage `sidebar_state_desktop_open`, with localStorage winning. React does the same.
  - At **768–1023px production starts collapsed** unless a stored choice exists. React starts open.
  - Ctrl/Cmd+B toggles on both.
- **Mobile drawer (<768px).**
  - 288px sheet, overlay `bg-black/50`, 300ms slide, body scroll locked.
  - On production **nothing visible opens it**: the top bar trigger is `display:none` at every width, and the desktop panel (with the toggle) is hidden. Only Ctrl/Cmd+B opens it. React shows a toggle in the top bar that opens it.
- **Bottom nav (<768px).**
  - Fixed. Min height `64px + safe-area`, padding `4px 8px (4px + safe)`, border-top `#e5e7eb`, bg `#fff`.
  - Items: **Home**, Patients, Appointments, More. Item min height 55px, column, gap 4px, icon 22px, label 12px/1.3. Active: bg `#f1f5f9`, text `#1a6b9e`, weight 700.
  - More sheet: top radius 20px, padding 0 16px, title 20px/600, close 44×44, links min height 48px, padding 12px, gap 12px, 16px. It holds the rest of the items in group order, then Sign out.
  - React: about 50px tall, icon 20px, `text-label`, active is text colour only; first item is labelled "Dashboard"; More drawer `rounded-t-lg`, items `px-3 py-2 text-sm`.
- **Top bar label per page.** Breadcrumbs when the page defines them (case pages: Patients › name › case), otherwise the page title ("Notifications", "Appointments"…), else "Physio". React follows the same rule.
- **Theme select.**
  - Offers Colored, White, Dark.
  - Saved on the server in `therapist_profiles.panel_theme` (Livewire `setTheme`), not in a cookie or localStorage.
  - Changes `data-theme` on `<html>`, the colour scheme, the favicon, and the frame and sidebar variables, and reverts if the save fails.
  - React already has the same three options and the same column through `PUT /api/physio/panel-theme` (`routes/api.php:278`), with rollback.
- **RTL.** Production has **no RTL**: no `[dir=rtl]` rules, physical `border-r`/`left-0`/`-right-4`, and the sidebar stays on the left. The Filament Blade copy is hard-coded English, so production gives no Arabic reference. React already moves the sidebar to the right for `ar` (`Sidebar.tsx:124-126`). See 4.5.

## 5. Sidebar items

Order is by group, then `navigationSort`. Labels are literal English on both sides.

| # | Group | Label | Icon (heroicon-o-) | Sort | Badge or lock | Route | React |
|---|---|---|---|---|---|---|---|
| 1 | Clinical | Dashboard (mobile: "Home") | home | 10 | — | /physio-dashboard | yes |
| 2 | Clinical | Patients | users | 15 | — | /patients | yes |
| 3 | Clinical | Appointments | calendar-days | 20 | — | /appointments | yes |
| 4 | Clinical | Exercises | play-circle | 40 | — | /exercises | yes |
| 5 | Clinical | Templates | rectangle-stack | 50 | — | /templates | yes |
| 6 | Business | Analytics | chart-bar-square | 60 | — | /analysis | yes |
| 7 | Business | My Income | document-chart-bar | 70 | — | /income-statement | yes |
| 8 | Business | Subscription | credit-card | 80 | always shown | /subscription | yes |
| 9 | **Account** | **WhatsApp reminders** | chat-bubble-left-right | **900** | when the plan lacks `automation_enabled`: lock and plan pill (e.g. "Epic"), click opens the upsell dialog | /reminders | **missing** |
| 10 | Account | Notifications | bell | 910 | red count | /notifications | yes (badge styled differently) |
| 11 | Account | Settings | cog-6-tooth | 920 | shown when subscription-locked | /settings | yes |

**WhatsApp reminders in React.**

- **Page:** none. `router.tsx` has no `reminders` route.
- **List API:** none. `routes/api.php` has only `PUT /api/physio/settings/reminders` (the settings toggle, `:308`) and the patient reminder toggles (`:346`). There is nothing that lists sent reminders, their delivery or read status, or the tracker that `Reminders.php` (386 lines) shows.
- **Plan lock in the payload:** none. The shell payload has no plan-lock data for nav items (no `data-plan-locked`, badge text or tooltip).
- **What exists today:** the Settings → Reminders tab (`settings/RemindersTab.tsx`) covers only the settings part, and only when automation is enabled.

Adding the item needs a new page, a new API and a payload change. The backend is frozen, so per hard rule 8 **it is left out** unless you decide otherwise (4.4).

The "Epic" badge is the unlocking plan's name produced by `LocksBehindPlanFeature::getNavigationBadge()`. It isn't a separate item.

## 6. Avatar

- **Production:** `TheraLinkUiAvatarsProvider` (`origin/main:app/Core/Filament/`) always returns a `ui-avatars.com` URL: initials, white on the panel primary colour. There are **never photos**.
- **React:** `app/Core/Spa/TheraLinkUiAvatarsProvider.php:26-31` returns the therapist's uploaded photo (`TherapistPhotoService::urlFor(id, 128)`) when there is one, otherwise ui-avatars initials on `#1A6B9E`.
- **Origin of the photo:** the `play` branch (`play:app/Core/Filament/TheraLinkUiAvatarsProvider.php:22`). It came into this branch with the `Core/Filament` → `Core/Spa` rename (`4c62fc2ca`, 2026-11-02). `main`, `origin/main` and `dev` don't have it.

See 4.7.

## 7. React code that depends on shell sizes

No page uses the top bar height or sidebar width in a `calc()`. Everything hangs off one flex chain and one scroller, so a taller top bar or a wider sidebar flows through without page edits.

- **Appointments calendar.**
  - Chain: `Sidebar.tsx:112` `h-svh` → `ui/sidebar.tsx:314` `md:m-2` → `AppShell.tsx:185-187` (fill: `lg:flex lg:flex-col`, `lg:pt-3`) → `CalendarFrame.tsx:9,11,19` (`lg:flex-1`, grid `lg:min-h-[480px]`) → `Calendar.tsx:161-163` `h-full`, FullCalendar `height="100%"`.
  - Below 1024px it uses `gridHeight = max(600, innerHeight − 260)` (`Calendar.tsx:24`), a fixed offset that assumes the current chrome.
  - Effect of the change: +7px top bar makes the grid 7px shorter at ≥1024px. Below 1024px the 260 offset is approximate on both sides.
- **Case page.**
  - `CasePageParts.tsx:130` `sticky top-0` and publishes `--sticky-header-h`.
  - `Tabs.tsx:45` uses `top-[var(--sticky-header-h)]`.
  - `CaseSessionList.tsx:50` uses `top-[calc(var(--sticky-header-h)+3.75rem+1px)]`, and `:88` uses `max-h-[calc(var(--case-scroller-h,100dvh)-var(--sticky-header-h)-7.25rem-3px)]`, with `--case-scroller-h` measured from the scroller.
  - `SessionSection.tsx:36` `scroll-mt-[…]`.
  - All of these measure the scroller, not the top bar, so they adapt.
- **Sticky bottoms.**
  - `StickySaveBar.tsx:38` `bottom-16 md:bottom-0` assumes a 64px mobile bottom nav. Production's is `64px + safe-area`, so it matches if the nav is set to 64px.
  - `RecordForm.tsx:135`, `ExerciseSelectBar.tsx:39`, `FormBuilder.tsx:123`.
  - Body `pb-16` (`AppShell.tsx:186`) is the bottom nav allowance.
- **Others.**
  - `SectionNav.tsx:84,129` `top-4`.
  - `PageIdentityHeader.tsx:24` `max-lg:sticky top-0`.
  - `AttentionTable.tsx:40` `sticky top-0`.
  - `NotificationsPage.tsx:47` search `h-[2.525rem]`.
- **Max width.** Removing the 1536px cap (to match `Width::None`) changes line length on every physio page at 1920. This is the one frame change likely to need page-level fixes. Each affected page would be listed in Phase 2 per rule 5.
- **Stale.** `components/common/layout/Sidebar.tsx:122` comment says "16rem open". The code is 15rem; the comment becomes true after the change.

## 8. Tests that pin the current shell

Vitest:

- `shells/shared/AppShell.test.tsx`: the header has the "Physio" trail and a **"Toggle sidebar" button in the header**; header and body carry `px-page-gutter`; body `max-w-content` / `max-w-content-wide` / none; exact fill class string `box-border w-full min-w-0 px-page-gutter py-4 lg:flex lg:flex-1 lg:flex-col lg:pt-3`; inset variant; side left, and right for `ar`.
- `shells/PhysioShell.test.tsx`:
  - The **theme radios are in the account menu and not in `[data-shell-header]`**.
  - "Notifications2" text (badge beside the label).
  - `data-shell-variant="inset"`.
  - Header keeps "Search pages…", "Daily briefing", "Account menu".
  - Sign out posts the form.
- `shells/shared/SidebarNavGroups.test.tsx`: collapsible group behaviour (already covers chevron, open and persist for a collapsible group).
- `shells/shared/MobileNav.test.tsx`: More pinning and the sheet listing.
- `shells/shared/ThemeSelector.test.tsx`: selection and save, not placement.
- `components/common/layout/Sidebar.test.tsx`: cookie and localStorage persistence.
- `shells/AdminShell.test.tsx`: admin's toggle is in the sidebar next to the logo, which is the pattern physio would follow.

Pest (source and payload guards):

- `tests/Unit/Architecture/ShellSidebarGuardTest.php`: AppShell uses the common Sidebar; cookie names; the colored `[data-sidebar="sidebar"]` selectors exist.
- `DesignSystemTokenGuardTest.php:372`: `--spacing-page-gutter: var(--page-gutter);`.
- `InlineStylesGuardTest.php:36`: 3 inline styles allowed in `ui/sidebar.tsx`.
- `PortalTokenGuardTest.php:217-260`: sidebar tokens in every dark block.
- `tests/Feature/Api/SpaShellTest.php:51-85`: physio group labels `['Clinical','Business','Account']`, Notifications badge, icons. Collapsible flags aren't asserted.

No PHP test pins widths or class names.

## 9. Risks and open questions (decisions needed)

1. **Group collapse needs one backend line.** The physio payload says `collapsible:false` (`app/Core/Spa/SpaShellBuilder.php:247-249`). The React side is ready.
   - (a) Allow flipping those three flags to `true` (one PHP file outside the lang files; `SpaShellTest` stays green). **Recommended.**
   - (b) Force it on the client in `PhysioShell`. That needs an md5 in JS to keep the production persist key, and leaves the payload lying.
   - (c) Leave groups static, with chevrons not added.
2. **Theme select placement.** The API exists, so this is not a backend question. Approve moving `ThemeSelector` from the account menu into the top bar as a labelled select (production look). That leaves the account menu with Sign out only, as on production. It updates the `PhysioShell.test.tsx` assertion.
3. **Mobile drawer opener.** Production has no visible way to open the sidebar on mobile (the trigger is hidden at all widths, which looks like a production bug). Rule 7 (keep React features) and parity conflict.
   - Recommendation: keep a toggle in the mobile top bar only (<768px), and move the desktop toggle into the sidebar header as on production.
4. **WhatsApp reminders.** No React page, no list API, no plan-lock data in the payload. Left out (rule 8) unless you want a separate task for the page and API. The plan-lock item style and upsell dialog would come with it.
5. **Arabic.** Production does not mirror at all, so there is no production reference. Proposal: keep React's mirroring (sidebar on the right, logical properties) and make every new shell rule logical (badge `inset-inline-end`, chevron `rtl:-scale-x-100`, divider, toggle position).
6. **Body background.** Production shows `#f8fafc` under the top bar inside the white inset; React shows `#fff`. Matching it changes the backdrop of every page (cards stand out against grey). It is a frame value, so it is in scope, but it is visible everywhere. Confirm.
7. **Active and hover row style.** Production (colored) uses translucent blue with white text for both active and hover. React uses a white pill with brand text. It isn't in your list of differences but it is in the source. Confirm matching it.
8. **Avatar photo.** Production never shows photos. Showing initials only means either ignoring `avatar_url` on the client when it is not a ui-avatars URL (fragile), or changing `app/Core/Spa/TheraLinkUiAvatarsProvider.php` (backend). Rule 7 also says keep features. Options: keep the photo (recommended, it is a feature this branch has), or approve one of the two.
9. **Max width.** Removing the 1536px cap matches production but widens every page at 1920. Confirm, or keep the cap as a deliberate difference.
10. **Tablet start state.** Production starts collapsed at 768–1023px when nothing is stored. Port it? Recommended yes; it only affects first visits.
11. **Bottom nav label.** Production says "Home", React "Dashboard" for the first item. It is a label from the payload or lang. Confirm "Home".
12. **Working tree.** Uncommitted edits exist in `shells/physio/GlobalPopups.tsx`, `styles/tokens.css` and several pages from earlier work. Phase 2 edits `tokens.css` (shell variables) on top of them; the diff will show both.
13. **Values not measured.** React values here are derived from classes. The Phase 2 verification table is measured in Chromium (getBoundingClientRect / getComputedStyle) on both sides. For production that needs a logged-in session, which I don't have, so production rows stay source-derived unless you can provide one.

## Phase 2 plan (after your decisions)

- Shell variables in `styles/tokens.css`, one block:
  - `--shell-sidebar-w` 16rem
  - `--shell-sidebar-w-icon` 3rem
  - `--shell-sidebar-w-mobile` 18rem
  - `--shell-topbar-h` 4.25rem
  - `--shell-nav-row-h` 2rem
  - `--shell-nav-font` 1rem
  - `--shell-nav-icon` 1rem
  - `--shell-frame-gap` 0.5rem
  - `--shell-panel-radius` 0.875rem
  - page padding per breakpoint
  - badge and logo sizes
- `ui/sidebar.tsx` reads the width variables instead of its constants.
- Edits stay in `shells/shared/*`, `components/common/layout/Sidebar.tsx`, `styles/panel-theme.css`, and the tests listed in section 8.
