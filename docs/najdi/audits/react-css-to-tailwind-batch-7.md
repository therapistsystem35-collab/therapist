# React CSS → Tailwind: batch 7 (Admin: `admin.css`, `panel-theme.css`)

Branch `work/from-play`, uncommitted. Date: 2026-11-28/29. Track: [recon](react-css-to-tailwind-recon.md), plan row 7.
Nothing is committed or staged.

## 0. Starting point

- `git diff -- resources/js/spa/styles/admin.css` before this batch showed one uncommitted change, from **batch 0**: the
  per-portal `@source not` block (28 folders plus `../test`, `*.test.*`, `docs/`, `tests/`) and its comment. No other conversion
  agent had touched the file. That block stays as it is.
- `panel-theme.css` and the shell components had no uncommitted changes.

## 1. What changed

### 1.1 CSS rules removed

**`admin.css`: 8 of 33 styling rules removed.**

| Rule | Now |
|---|---|
| `[data-portal=admin] [data-sidebar=content]` (min-height 0, overflow-y auto) | `SidebarContent panel="admin"`: `overflow-y-auto group-data-[collapsible=icon]:overflow-y-auto` (the kit already has `min-h-0`; the second class keeps the old override of the kit's collapsed `overflow-hidden`) |
| `[data-portal=admin] [data-sidebar=footer]` (flex-shrink 0) | `SidebarFooter panel="admin"`: `shrink-0` |
| `[data-sidebar=trigger]` + `::after` (36px, 44px hit area) | `SidebarTrigger panel="admin"`: `relative size-9 after:absolute after:-inset-1 after:content-[""]` (tailwind-merge drops the kit `size-7` and the rail's `size-(--shell-toggle-size)`) |
| `[data-slot=skip-link]` + `:focus-visible` | `AdminShell` `SKIP_LINK` constant. Exact properties: `[inset-block-start:0.5rem]`, `start-2`, `[transform:translateY(-200%)]` / `focus-visible:[transform:none]`, `text-[0.875rem]`, `shadow-card` (the `--shadow-card` theme variable exists, so the old fallback was dead) |
| `[data-mobile-more] > button` + `[data-active] > button` | `MobileNav` `ADMIN_MORE` on the wrapper (`[&>button]:…`, the pattern `PHYSIO_MORE` already uses, because the common Button takes no className). `hover:` copies beat the kit ghost hover, which the unlayered rule used to beat. See 1.3 for the min-height quirk |

**`panel-theme.css`: 19 of 24 styling rules removed.**

| Rule | Now |
|---|---|
| `[data-shell]:not(inset)` background | Removed. `SidebarProvider` already has `bg-background`, and the critical `documents/critical/physio-theme.css` paints the same `[data-shell] { background: var(--background, #fff) }` |
| `:is([data-shell-main],[data-shell-header])` background | Removed. Both elements already have `bg-background`, and the critical sheet paints the same |
| `[data-shell-body]` background `var(--shell-body-bg)` | `AppShell`: `bg-(--shell-body-bg)` for both portals (Admin's `--shell-body-bg` is `var(--background)`, the old `bg-background`). The template literal became `cn()` |
| Colored active nav row `box-shadow` | `NAV_ROW` in `components/common/layout/sidebarLooks.ts`: `colored:data-[active=true]:[box-shadow:var(--tl-panel-active-row-shadow)]`. The arbitrary *property* (not `shadow-*`) keeps the old behaviour of replacing the kit focus ring's box-shadow. The value moved to a variable in the colored var block |
| Admin colored active row `font-weight: 600` | `ADMIN_COLORED_NAV_ROW`: `colored:data-[active=true]:font-semibold` |
| Admin colored badges in a nav row (2 rules) | `ADMIN_COLORED_NAV_ROW`: `colored:[&_[data-slot=badge]]:…`, `colored:data-[active=true]:[&_[data-slot=badge]]:…` |
| Physio `[data-sidebar=content] > * + *` group rule + its dark colour | `PHYSIO_CONTENT` on `SidebarContent panel="physio"`: `[&>*+*]:[margin-block-start:…] [padding-block-start:…] [border-block-start:…]`, `dark:[&>*+*]:[border-block-start-color:…]` (logical properties kept, srgb `color-mix` kept) |
| Brief usage meter (10 rules) | `shells/physio/BriefUsageMeter.tsx`: `METER` / `METER_TEXT`; track and fill through `[&_[role=progressbar]]` / `[&_[data-slot=progress-indicator]]` (Meter takes no className) |

The per-theme meter colours are variables in the `[data-portal="physio"]` block (white/dark: the old `color-mix` of
`--sidebar-foreground`) and in the `[data-portal="physio"][data-theme="colored"]` block (the colored theme's 5 hex values).
DesignSystemTokenGuard forbids `[color-mix(…)]` classes, and the colored hex values needed names anyway. Each variable is
declared on the portal root. `--sidebar-foreground` is not redefined below the root, so the resolved colour is the same.

### 1.2 Components touched

- `components/common/layout/Sidebar.tsx`:
  - New `SidebarPanel = 'admin' | 'physio'` type.
  - Opt-in `panel` prop on `SidebarContent`, `SidebarFooter`, `SidebarMenuButton` and `SidebarTrigger`.
  - The file was already 266 lines; it is now 271, not 294, because the class strings went to a sibling file.
- `components/common/layout/sidebarLooks.ts` (new): `ADMIN_CONTENT`, `PHYSIO_CONTENT`, `NAV_ROW`, `ADMIN_COLORED_NAV_ROW`, `ADMIN_TRIGGER`.
- `shells/shared/AppShell.tsx`: passes `panel` to the sidebar parts (undefined for patient); `[data-shell-body]` class via `cn()`.
- `shells/shared/SidebarNavGroups.tsx`, `SidebarBrandHeader.tsx`: pass `panel`.
- `shells/shared/MobileNav.tsx`: `ADMIN_MORE`.
- `shells/AdminShell.tsx`: `SKIP_LINK`.
- `shells/physio/BriefUsageMeter.tsx`: utilities.

Hooks kept: `data-slot="skip-link"`, `data-mobile-more`, `data-active`, `data-brief-usage*`, `data-shell*`. No copy, prop, event,
`aria-*` or focus-order change.

### 1.3 Quirk kept: Admin "More" min-height

The old `[data-mobile-more] > button { min-height: 3.5rem }` (specificity 0,3,1) always lost below 1024px to the admin
"44px controls" rule `[data-slot=button]:not([data-size^=icon])` (0,4,0). The bar is visible only below 768px, so the
effective height was 44px. `ADMIN_MORE` therefore carries `[&>button]:min-h-14 upto-1023:[&>button]:min-h-11`.

- Today the remaining unlayered rule still wins, so the second class changes nothing now.
- It keeps the effective height when the kit agent moves that rule into a layered kit variant. Otherwise the wrapper's
  `min-h-14` would start to win.

### 1.4 Tokens

- `tokens.css`: new "Admin / panel shell (batch 7)" `@theme inline` block naming `brief-meter-card`, `-label`, `-count`,
  `-track` and `-fill`.
- `lib/cn.ts`: the same 5 colour names.
- New raw variables:
  - `--tl-panel-active-row-shadow` (colored block).
  - `--brief-meter-*` (physio blocks).

## 2. Ceilings (`styling-source-ceilings.php`)

| File | styling_rules | hex |
|---|---|---|
| `styles/admin.css` | 33 → **25** | 1 → **0** |
| `styles/panel-theme.css` | 24 → **5** | 6 → **0** |

## 3. Built CSS size

Build `storage/app/css-b0/b7-1`, 2026-11-28 23:29. It contains every agent's in-progress edits at that moment, so the
sheet totals are not batch 7 alone.

| Sheet | batch-0 scoped build (`step2`) raw / gzip | `b7-1` raw / gzip |
|---|---|---|
| admin | 320,266 / 45,323 | 339,804 / 47,885 |
| physio | 400,336 / 57,618 | 404,658 / 58,035 |

Batch 7's own share comes from an atom diff (`cssatoms.cjs`, step2 → b7-1, filtered to batch 7 selectors and classes):

- **Admin sheet:** 75 hand-written atoms removed; about 55 utility atoms and 12 variable atoms added.
- **Physio sheet:** 38 removed; about 60 added.
- **The brief-meter utilities** land only in the Physio sheet, because the Admin sheet does not scan `shells/physio`.
- **The old panel-theme meter rules** used to sit in both sheets.

## 4. Screenshot diffs (against the locked baseline, `--subset`)

Every run: 0 different, 0 size mismatch, 0 missing, 0 extra. The work was done as one pass, then one build. It was not done group by group with a build per group, because the shared
build queue was ~1 h deep at the time.

| Run | Shots | Result |
|---|---:|---|
| `b7-1-admin-dashboard` (default, empty, error, loading, more-sheet) | 40 | 40 identical, PASS |
| `b7-1-admin-leads` (default, empty, error, create-modal, drawer) | 44 | 44 identical, PASS |
| `b7-1-physio-dashboard` (default, daily-briefing, loading, sidebar-sheet) | 36 | 36 identical, PASS |
| `b7-final-admin` (whole admin portal: 34 routes, every theme, locale, width and state) | 1,122 | 1,122 identical, PASS |
| `b7-final-physio` (dashboard + settings, all their states) | 124 | 124 identical, PASS |

### Brief usage meter: not proven by screenshot

The harness fixture has `brief-usage.enabled = false`, so the meter never renders in a baseline shot. An A/B capture with a
fixture override (HEAD build vs b7-1) was prepared, but it was killed with the session. It was not redone, because only the
shared `capture.sh` (no extra states) may be used now.

What was checked instead:

- The built CSS: every removed meter declaration has a utility with the same value.
- Cascade order: the colored track and fill come after the base rules in the built sheet.
- Specificity: the wrapper selectors (0,2,0) beat the Progress kit classes (0,1,0).

The meter in a rendered page, in all three themes, is still **not verified**.

### Built-sheet order checks (b7-1, both sheets)

Each pair is "the earlier rule < the later rule that must win":

- `focus-visible:ring-2` < the colored row `[box-shadow]`.
- `data-[active=true]:font-medium` < `colored:data-[active=true]:font-semibold`.
- kit `has-[>svg]:px-2.5` < `[&>button]:px-1`.
- `[&>button]:min-h-14` < `upto-1023:[&>button]:min-h-11`.
- divider base < `dark:` colour.
- meter fill base < colored fill.
- kit `hover:bg-accent` < `[&>button]:hover:bg-transparent`.
- `overflow-auto` < `overflow-y-auto`, and the same for the `group-data-[collapsible=icon]` pair.

All are in the needed order.

## 5. Tests

| Check | Before | After |
|---|---|---|
| Vitest `CI=true`: `shells/**` (13 files incl. patient/booking shell tests), `components/common/layout/Sidebar.test.tsx`, `styles/portalSources.test.ts` | 98 passed, 1 failed (`GlobalPopups` "opens on demand and shows the day", pre-existing, listed in batch 0) | same: 98 passed, 1 failed (same test) |
| tsc | 10 errors in 6 files | 10 errors in the same 6 files. Run on the WSL host: the container run was OOM-killed twice under load |
| StylingSourceGuard, CssReachability, ShellSidebar, DesignSystemToken, PortalToken, LogicalDirectionClass, InlineStyles | n/a | Batch 7 files clean. Failures that remain are other agents' files: `patient/profile.css` and `reminders-skin.css` ceilings, `DataTable.tsx` (pre-existing) and `profileClasses.ts` `[color-mix(` |

No admin page tests were touched or run: no admin page file changed.

## 6. Left as CSS, and why

### 6.1 `panel-theme.css` (5 rules)

- **The inset frame: `[data-shell][data-shell-variant=inset]` and its colored version.**
  - The critical `documents/critical/physio-theme.css` is inlined unlayered by `documents/boot.ts` and never removed.
  - Its `[data-shell] { background: var(--background, #fff) }` beats any utility.
  - Only these unlayered rules override it today; a first try with utilities would have painted the Physio frame with the
    page colour.
  - **Fix (owner of `documents/critical`):** put the critical rules in a layer, or scope them with `:where()`. Then the
    frame can become `bg-sidebar bg-no-repeat bg-size-[100%_100%] colored:bg-brand-rail colored:bg-(image:--tl-panel-frame-gradient)`
    on `SidebarProvider`.
- **`[data-sidebar=sidebar]` paint, the colored gradient (classic and mobile), and the inset transparent fill.**
  - These style the kit-internal inner div and the mobile `SheetContent`.
  - `ui/sidebar` does not pass `className` to either; on mobile the props go to `<Sheet>`.
  - The critical sheet also paints `[data-sidebar=sidebar]` unlayered.
- **Kept var-only blocks** (not counted): the theme blocks, the colored-rail remap on `[data-sidebar=sidebar]`, and the Physio accent blocks.

### 6.2 `admin.css` (25 rules)

Every remaining rule is a kit override that applies to every Admin use of a kit or shared component. Most are rendered
by `components/ui/**` or `components/common/**`, which other agents own.

### 6.3 Opt-in kit variants needed (for the kit agent)

The Admin would pass these props on every use, or through an admin context or wrapper. Values must stay exact.

| Kit component | Opt-in needed (admin values) | Replaces admin.css rule(s) |
|---|---|---|
| `ui/checkbox` | `hitArea` / admin size: root `relative size-5 rounded-sm after:absolute after:-inset-3 after:content-['']`, indicator svg `size-4` | checkbox, indicator svg, checkbox::after |
| `ui/switch` | `hitArea`: `relative after:absolute after:inset-[-0.8rem_-0.375rem] after:content-['']` | switch, switch::after |
| `ui/button` (`size=icon`, `icon-sm`) | `relative size-9 after:absolute after:-inset-1 after:content-['']`. Note: admin `icon-sm` is 36px, not 32 | icon size + ::after |
| `ui/button` with `aria-haspopup`, not icon | `relative after:absolute after:inset-[-0.25rem_0] after:content-['']` (the Admin "More" button gets this too) | haspopup + ::after |
| `ui/button` not icon, `ui/input` (not checkbox/radio/file), `ui/input-group`, `ui/toggle-group` item, `ui/radio-pill-group` | `upto-1023:min-h-11` (inclusive `max-width: 1023px`) | the big 44px-target rule |
| `ui/input`, `ui/textarea` (and any raw admin input) | `placeholder:text-placeholder placeholder:opacity-100` (`--placeholder` is set per admin theme in admin.css) | `:is(input,textarea)::placeholder` |
| `ui/field` description | `text-label text-muted-foreground` (font-size + line-height from `--text-label`) | field-description |
| `common/modal` FormModal / ConfirmModal footer | footer children (`button`, `alert-dialog-cancel`): `upto-639:flex-[1_1_8rem] upto-639:min-h-11` | modal-footer |
| `ui/native-select` | `upto-1023:min-h-11` | native-select |
| `common/DataTable` clickable row | `focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring` | `tr[data-clickable]:focus-visible` |
| `ui/tabs` | content `focus-visible:outline-2 outline-offset-2 outline-ring`. List and trigger only without `data-appearance`: list `h-auto`; trigger `h-auto min-h-9 upto-1023:min-h-11` | tabs-content, tabs-list, tabs-trigger (×2) |
| `ui/toggle-group` item | `min-h-9` (plus the 44px rule above) | toggle-group-item |
| `common/SectionNav` item | `min-h-9 py-1 upto-1023:min-h-11` | section-nav-item (×2) |
| `common/CollapsibleCard` head button | `min-h-11` | collapsible-card > div > button |
| `common/StatCard` label | 2-line clamp: `[display:-webkit-box] [-webkit-box-orient:vertical] [-webkit-line-clamp:2] overflow-hidden whitespace-normal [text-overflow:clip]` | stat-card-label |
| `common/Tabs` scroll strip | `supports-[animation-timeline:scroll(self_inline)]:` `[animation:admin-tabs-fade_linear_both] [animation-timeline:scroll(self_inline)]`; `@keyframes admin-tabs-fade` stays in CSS (Q3) | tabs-scroll |
| `ui/sidebar` | a `paint` option that puts the panel paint on the inner `[data-sidebar=sidebar]` div and the mobile `SheetContent`: `bg-sidebar text-sidebar-foreground border-sidebar-border`; colored gradient on classic and mobile; transparent on inset. Blocked by the critical sheet too (6.1) | panel-theme `[data-sidebar=sidebar]` rules |

Ordering caveat for whoever converts the 44px rule: it currently beats `ADMIN_MORE`'s `min-h-14` by specificity, and
`ADMIN_MORE` already carries the effective `upto-1023:min-h-11`.

## 7. Decisions

1. **Portal-specific looks are an opt-in `panel` prop on the common Sidebar parts**, chosen in JS from `shell.panel`, like the
   existing `physio` booleans in the shells. No `[[data-portal=…]_&]:` variants, and no change to any default look. Patient
   passes nothing.
2. **The class strings live in a sibling `sidebarLooks.ts`**, so `Sidebar.tsx` (already over 200 lines) barely grows.
3. **The inset frame rules stay CSS** because of the critical sheet (6.1). I did not use `!important` utilities to force past it.
4. **Arbitrary properties where Tailwind's utility emits a different property**: `transform` (not `translate`), `box-shadow`
   on the active row (no ring composition), logical `margin/padding/border-block-start`, `inset-block-start`.
5. **Kept the srgb `color-mix` values**: an opacity modifier mixes in oklab, a different colour. They sit in variables because
   the guard bans `[color-mix(` classes.
6. **`shadow-card` on the skip link**: the theme variable exists, so the CSS fallback never applied.
7. **The admin trigger look applies wherever Admin renders a trigger**: `panel` is passed to every `SidebarTrigger` in `AppShell`,
   matching the old document-wide rule. Admin has no top bar, so only the rail copy renders today.

## 8. Not done or not verified

- The brief usage meter is not verified in a rendered page (section 4).
- No per-rule-group builds; one build covered all groups.
- The 768/1024 px widths of the states are not covered by the harness (batch-0 limitation).
- The kit variants in 6.3 are not implemented (they belong to the kit agent).
