# FX1: shared components, shells, styles

## Fixes (V1a finding -> change)
1. Tables at 768: `DataTable` `mobileBelow` now defaults to `lg` when `appearance="admin"` (was `md`). Pages without a `mobile` render keep the table, scrolling under the fade cue. Physio keeps `md`.
2. Axe scrollable-region: the admin scroll frame (`[data-slot=table-container]`) gets `tabindex=0`, `role=region`, `aria-label` only while it overflows (re-measured on resize, removed otherwise). New opt-in `scrollLabel` prop; default label is new key `admin.ui.scrollable_table` ("Table").
3. Unnamed controls: collapsed sidebar account link `aria-label={user.name}` (icon rail only; expanded keeps its visible text name). Phone dial picker: new `label` prop on `FlagSearchableSelect`, `ariaLabel` on `SearchableSelect`, passed from `PhoneCountryInput` with new kit key `kit.phone_country_code` ("Country code", ar "رمز الدولة"). No pixels.
4. Focus return: `DropdownMenu` opt-in `restoreFocus`. Selecting an item first focuses the trigger, so the dialog it opens records the trigger and returns focus there on close. On for `RowActions appearance="admin"` and `MoreActionsMenu`. No page changes.
5. Focus rings (admin.css): `tr[data-clickable]:focus-visible` and `[data-slot=tabs-content]:focus-visible`, 2px `--ring`.
6. Skip link: `SkipLink` in `AdminShell`, first tab stop, hidden until focused, focuses `main` (sets tabindex -1). Key `admin.shell.skip_to_content` = "Skip to content" in both lang files.
7. Mobile More tab: admin now uses the ghost button always; `data-mobile-more` wrapper plus admin.css makes it a stacked muted nav item (56px min height, 12px label), primary colour only on `data-active` (sheet open or current page inside it). Physio untouched.
8. Heights (admin.css only): sidebar toggle 28 -> 36 (44 hit area); default `Tabs` triggers 29 -> 36 (44 below 1024); `toggle-group-item` min 36 (SegmentedControl 29); SectionNav default items (`data-slot="section-nav-item"` added, no pixels) 48 -> 44; `CollapsibleCard` head min 44 (was 41; the 57 at phone is wrapped content). Unverified without a build: the sidebar toggle measured 28 despite an existing icon rule, so I used a `[data-sidebar=trigger]` rule at higher specificity; check it in the final pass. 16/18/20/24px inline icon buttons were not touched (copy buttons, not shared row controls).
9. PageHeader admin subtitle: `max-sm:line-clamp-2 sm:truncate` (two lines then ellipsis below 640px, one line truncated above).
10. Nav relabel: `adminNavLabel()` in `lib/admin/nav.ts`, used by `SidebarNavGroups` and `MobileNav` for the admin panel only. Server label is the fallback.
11. Hit area: IconButton pseudo-element is `after:-inset-1` (md) / `-inset-1.5` (sm); admin.css also sets `inset:-0.25rem` on the 36px glyph, so both resolve to 44px. No change needed, no visuals enlarged. Bounding-box metrics will still read 36 because the 44 is a pseudo-element.

## Nav mapping (route key -> label; key `admin.shell.nav.<route>`)
exercise-library-import "Library import" (server already same), blog-posts "Blog posts", blog-categories "Blog categories", ai-usage "AI usage", ai-brief-limits "AI brief limits", subscription-plans "Subscription plans", company-expenses "Company expenses", system-errors "System errors" (server "Errors"), contact-submissions "Contact submissions", system-activity "System activity", whatsapp-messages "WhatsApp messages". Unchanged: Dashboard, Admins, Therapists, Patients, Leads, Templates, Exercises, Analytics, Billing, Whish Pay, Storage, Notifications, Settings, Seeds.

## Lang keys added (en and ar identical English, except the kit key)
`admin.shell.skip_to_content`, `admin.shell.nav.*` (11), `admin.ui.scrollable_table`; `kit.phone_country_code` in `lang/en/kit.php` and `lang/ar/kit.php`. `php -l` clean on all four; `i18n:export` wrote 44 files.

## Files
components/common: DataTable, DropdownMenu, RowActions, admin/MoreActionsMenu, FlagSearchableSelect, SearchableSelect, PhoneCountryInput, SectionNav, layout/PageHeader. shells: AdminShell, shared/SidebarAccountFooter, shared/SidebarNavGroups, shared/MobileNav. lib/admin/nav.ts. styles/admin.css. lang: en/ar admin.php and kit.php.

## Checks
- tsc: only the 4 known errors.
- vitest components, shells, lib: 927 pass, 1 fail (known `messages.test` booking).
- Guards: 7 failed / 15 passed on the 4 named classes; all remaining failures are the not-ours ones in F3 (DataTable color-mix, classless_divs 9 vs 7, booking/UiDebt, etc.). Nothing new from these files.
- Not done: vite build, screenshots, tests for the new props (none requested).

## Coordinator items (FX3)
- DataTable `appearance="admin"` defaults to `mobileBelow="lg"`: pages need not set it; any admin page with a `mobile` render shows the list below 1024px. An explicit `mobileBelow="md"` still overrides.
- Stat card labels: the `StatCard` label paragraphs (compact, truncating, and plain variants) carry `data-slot="stat-card-label"`; admin.css clamps them to 2 lines with an ellipsis (admin only; Physio/Patient keep `truncate`).
- AdminCheckbox hit area: admin.css gives `[data-slot=checkbox]` a 20px box with `::after { inset: -0.75rem }`, so 44px at every width including 375. Leads bulk-select relies on this and it holds (read from CSS, not measured).
