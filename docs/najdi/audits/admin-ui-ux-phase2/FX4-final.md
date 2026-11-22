# FX4: last admin UI polish items

Screens: `docs/najdi/audits/admin-ui-ux-screens/after/` (affected pages re-captured at 375, 768, 1024, 1440; a full EN pass of all pages was run after fix 1, then the affected pages again after the later changes). Build `npx vite build` OK, `i18n:export` OK, `php -l` clean on both lang files.

## What was fixed

1. **44px below 1024** (`styles/admin.css`, `:root[data-portal="admin"]`, `max-width: 1023px`): `[data-slot=button]` that is not icon-sized (sm and md), `[data-slot=input]` (not checkbox, radio or file), `[data-slot=input-group]` (search fields), `toggle-group-item` (segmented options) and `radio-pill` get `min-height: 2.75rem`. Native selects, filter-menu buttons and filter pills already had it. Desktop stays 32/36. IconButtons untouched (44px pseudo hit area).
2. **Blog create at 375.**
   - Markdown toolbar (`BlogMarkdownEditor`): nine `IconButton`s (size sm) with lucide icons and the existing `md_*` labels as tooltip and accessible name. Added `BoldIcon, ItalicIcon, QuoteIcon, CodeIcon, ListOrderedIcon` to `components/common/icons/index.ts`.
   - File input: `FileField` has a new opt-in `trigger="control"` (plus `emptyLabel`): a secondary "Choose file" button, the picked file name beside it, the native input kept (visually hidden, `tabIndex -1`). Default behaviour of `FileField` is unchanged. Used for the cover image and the inline images. The upload code and R2 behaviour are unchanged (same `onChange`, same `File`s). New key `admin.blog_post_form.no_file_chosen` in both lang files. New FileField test.
   - Publish card: new kit layout block `PhoneLast` (`max-lg:order-last`) moves it to the end of the form on phones and tablets, directly above the sticky save bar; `StickySaveBar` now has `aboveMobileNav` so it sits above the bottom nav. Publish rules untouched.
3. **Headers at 375.** `DetailHeader layout="identity"` now aligns the avatar to the top of the name row below `lg` (`items-start lg:items-center`). The shared Exercise details page uses `layout="identity"` for the admin panel only (`panel === 'admin'`), so Edit and Delete go on their own row under the title and description, as on Plan details. Physio keeps `default`.
4. **System activity, Analytics, tables.**
   - System activity filters: new `FilterSlot` (full width in the drawer, 14rem from `sm`). At 768 the four filters are two rows of two instead of stacked full-width selects; no overflow at any width.
   - Analytics tab strip: `Tabs` default appearance got `data-slot="tabs-scroll"`; an admin-only scroll-driven mask fades the edge that has more tabs (only while the strip overflows).
   - Analytics Therapists table (647 over 636 at 768): primary column minimum width `min-w-44` to `min-w-40` in admin `DataTable`. No inner scroll any more.
   - 1024 tables: `DataTable` accepts `mobileBelow="xl"`; the seven pages (Therapists, Patients, Leads, Blog posts, Blog categories, System errors, System activity) use it, so they show their existing card list below 1280 instead of a table that scrolls inside its frame (the table needs 830 to 1010px, the content area at 1024 is 718px). Inner-scroll frames at 1024: 7 before, 0 now (WhatsApp messages excluded as instructed).
5. **Minor.**
   - Blog posts subtitle: admin `PageHeader` subtitle clamps to two lines below 1024 (was below 640); no longer truncated at 768.
   - Settings: section nav items are 36px at desktop (44 below 1024). Measured 36 at 1440 (was 48, then 44, then 40 after the first change).
   - Dashboard "Active subscriptions": the grid already stretches both cards of a row to the same height (checked by screenshot at 375). What differed was the helper type: "Live..." and "Expires in 2-7 days" rendered at 14px beside 12px helpers. They now inherit the helper size.
   - Lint: 3 warnings removed in our files (SystemActivity `static-components` and `role=status` to `<output>`, AiUsage `role=status` to `<output>`). Total 143 warnings (V3 146, V2 140). The remaining ones in our files are `prefer-tag-over-role` and tabindex on scroll regions that are intentional (`role=region` tab stops).
   - Date-time format mix: not touched, stays *needs backend* (server labels).

## Numbers

| Check | Before (V3) | After |
|---|---|---|
| Sub-44 targets at 375, bounding box, 32 pages | 619 | 522 |
| of which pseudo-element 44 hit area | 405 | 451 |
| real sub-44 | 214 | 71 |
| Blog create real sub-44 | 26 | 9 (skip link, breadcrumb, switch, radio visuals inside 44px rows, hidden file input) |
| Inner scroll frames at 1024 (excl. WhatsApp) | 7 pages | 0 |
| Analytics Therapists table at 768 | 647 over 636 | fits |
| Settings nav item height at 1440 | 48 | 36 |
| Axe (wcag2a/2aa), 14 affected pages x 4 widths | 0 | 0 violations |
| Page-level horizontal scroll | none | none |
| oxlint | 8 errors, 146 warnings | 8 errors, 143 warnings |

The 71 left are the skip link counted once per page (off screen until focused), breadcrumb and inline text links (20px), a few 32px switches, search inputs measured as the inner input (their 44px group wraps them), and WhatsApp (excluded). They are text links and switches, not buttons or fields.

## Checks
- `npx tsc --noEmit`: 4 known errors only.
- vitest on touched areas (FileField, DataTable, Tabs, layout, all `pages/admin`): 403 + 3 passed, 0 failed (plus Dashboard 7 after its last edit).
- `npm run test:spa`: 10 failed, 2165 passed (2175). The 10 are the known ones: `messages.test` and 9 physio tests (AppointmentsPage x7, IncomeStatementPage x1, physio Patients x1).
- Guard filter (`tests/Unit/Architecture` in the container): 10 failed, 105 passed, the same set as V3 (9 guard tests plus TranslationSourceGuard `kit.save`). My first version added `sm:w-56` and `max-lg:order-last` to pages; the allowlist guard caught it, so they moved into kit components (`FilterSlot`, `PhoneLast` in `components/common/layout/layout.tsx`). No new entry from our files; `DataTable.tsx` `color-mix` is the old HEAD line.
- Pest full suite not re-run (no PHP changed except two lang keys).

## Physio and Patient parity
Harness `parity/tools/shots.mjs`, 64 screens (16 x 375/1440 x en/ar). Builds from `git archive HEAD` and from the working tree (`git ls-files -co`, no `docs/`), each shot twice (head, head2, after, after2).
- HEAD vs after: 5 screens differ by 2 to 6 px (physio exercises 1440 ar and 375 ar, exercises-new 1440 ar, notifications mark-all 1440 ar, patients-add 1440 en), all logo/icon antialiasing.
- HEAD vs HEAD rerun: 6 screens differ by 2 to 18 px, plus patient case 1440 en 6521 px (the case chart animation, the same known noise). So the noise is as large as the diff.
- after vs after rerun: 3 screens differ by 2 to 18 px.
- No real diff. Settings, PhoneCountryInput, SectionNav, mobile nav, modals: pixel-identical.

## Still open
- Date-time format mix ("Nov 4, 2026 · 2:18 PM" vs "Nov 21, 2026, 11:02 PM"): server labels, *needs backend*.
- Tables between 1280 and about 1440 may still scroll inside their frame (not measured, outside the 1024 criterion); the card list now covers up to 1279.
- Analytics Usage heatmap still has wide internals at 375 to 1440 (page itself does not scroll).
- Text links (breadcrumbs 20px, file links) stay inline-size; making them 44px would change body text layout.
- WhatsApp messages left as in main by instruction (its table still scrolls at 768/1024).
