# CSS → Tailwind, batch 3: physio Templates (`templates-skin.css`)

Track: [react-css-to-tailwind-recon.md](react-css-to-tailwind-recon.md) (appendix D2, `spa/styles/templates-skin.css`). Branch `work/from-play`, nothing committed or staged. Date: 2026-11-28/29.

## 1. Result in one paragraph

`templates-skin.css` went from 96 styling rules / 42 hex literals to **2 rules / 2 colour literals** (the confirm dialog's overlay, see 4). Every other rule is now a utility on the physio Templates list (`pages/shared/templates/*`) or on its confirm dialog. The admin Templates page renders different markup (`TemplateLibrary` + `LinkedCard`, no `data-templates-skin`, no `#form-action-dialog`), so it never received this skin and its markup is unchanged. Final build `storage/app/css-b0/b3-tpl-2`: full physio portal **814 / 814 screenshots identical** to the locked baseline, admin Templates **40 / 40 identical**, and a computed-style comparison of every element of the page in states the harness does not shoot (hover, focus, the confirm dialog, the loading skeleton, the phone menu, extra card kinds) shows no difference beyond timing noise (section 6).

## 2. What changed (files)

| File | Change |
|---|---|
| `resources/js/spa/styles/templates-skin.css` | 537 → 13 lines. Only the two `[data-slot="alert-dialog-overlay"]:has(+ #form-action-dialog)` rules remain. Import in `physio.css` unchanged. |
| `resources/js/spa/pages/shared/templates/templatesClasses.ts` (new, 151 lines) | All class constants of the page (same pattern as `components/physio/reminders/remindersClasses.ts`): page column, toolbar, search, create, grid, card + skeleton, accent, corner, body, icon, main, badges (+ per-kind colours), title, description, actions, View link, More, confirm dialog. |
| `resources/js/spa/pages/shared/templates/PhysioTemplates.tsx` (new, 150 lines) | The physio page, moved out of `TemplatesPage.tsx` unchanged except for the `className`s (search hook, action copy, toolbar, grid, empty states, `ConfirmModal`). |
| `resources/js/spa/pages/shared/templates/PhysioTemplateCard.tsx` (new, 134 lines) | One card (`<li>`), `KindBadge`, the action label/icon helpers, and the card's loading placeholder. |
| `resources/js/spa/pages/shared/templates/TemplatesPage.tsx` | 420 → 192 lines: admin library only; `panel="physio"` renders `PhysioTemplates`. Unused imports removed. Admin markup and classes untouched. |
| `resources/js/spa/components/common/PageSkeleton.tsx` | `CardSkeleton` removed: its only user was the physio Templates grid. It moved to `PhysioTemplateCard.tsx` as `PhysioTemplateCardSkeleton`, same markup and `data-slot="card-skeleton"`, now with the card's box classes (the old CSS restyled it to the card box anyway). |
| `resources/js/spa/components/common/modal/ConfirmModal.tsx` | New optional `className` prop, merged last into the dialog box (`cn(existing, className)`). Default output is byte-identical (`cn` of the old static string returns it unchanged). |
| `resources/js/spa/styles/tokens.css` | New commented "Physio Templates (batch 3)" `@theme inline` block: 24 colours, 1 radius, 5 shadows (`tpl-*`). Inline so the `color-mix(… var(--primary) …)` steps resolve on the element. |
| `resources/js/spa/lib/cn.ts` | The `tpl-*` names appended to the shadow, radius and colour lists. |
| `tests/Unit/Architecture/styling-source-ceilings.php` | `templates-skin.css`: `styling_rules` 96 → 2, `hex` 42 → 2. |

Markup kept exactly: every `data-part`, `data-kind`, `data-inactive`, `data-danger`, `data-tpl-*`, `data-templates-skin`, `id`, `aria-*`, element order and element types. Tests read `data-tpl-corner-action` and `data-tpl-more-actions`; nothing reads the others, but they stay (rule: same `data-*`).

## 3. How the rules were converted

- Elements the page renders itself (toolbar, grid, card `<li>`, accent, body link, main, badges row, title, description, actions, More): utilities directly on the element, all states of an element together.
- Kit parts without a `className` prop (PageHeader `h1`, SearchInput's input group / addon / control, Badge, IconTile, EmptyState): styled from the wrapper with `[&_…]:` / `[&>…]:` / `*:data-[slot=…]:` selectors (same pattern as `PhysioModalForm.tsx`, `SessionText.tsx`). Their specificity (0,2,0)+ beats the kit's single-class utilities.
- Button / ButtonLink (create, corner, View, More trigger): `className`, so tailwind-merge drops the kit's conflicting classes. Where the kit had a variant the old unlayered rule also beat (`max-lg:min-h-11`, `max-lg:min-w-11`), the same variant is passed so merge drops it (`max-lg:min-h-8.5`, `max-lg:min-w-0`).
- Confirm dialog: the new `ConfirmModal` `className`, with `[&>:first-child]` / `[&>:nth-child(2)]` / `[&>:last-child]` / `has-[>:last-child_[data-variant=destructive]]` selectors that mirror the old `#form-action-dialog > …` selectors one to one.
- `html:not([data-theme="dark"])` → `not-dark:`; there were no colored/white-specific rules. `:hover` → `[&:hover]:` (the old rules had no `(hover: hover)` guard). `translateY(-2px)` stays `[transform:…]` (Tailwind's `translate-y` writes the `translate` property, which the card's `transform` transition would not animate).
- Breakpoints: `max-width: 768px` → `upto-768:`, `480px` → `upto-480:`, `767px` → `upto-767:`, `min-width: 1024px` → `lg:`. Container queries: grid `@xl:` / `@4xl:` / `@7xl:` (= 36 / 56 / 80rem, `width >=` same as `min-width`); card `@container/template-card` + `@max-[25.99rem]/template-card:` (see decision 4).
- `!` is used three times, each because the old unlayered rule beat a kit state variant of higher specificity: the search group's `box-shadow: none` and light border colour (kit `has-[…:focus-visible]:ring-4` / `border-primary/50`), and the dialog's `max-width` (kit `data-[size=default]:sm:max-w-lg` and ConfirmModal's `sm:max-w-lg`).
- Dead rules removed: `[data-templates-skin] > header p` and its light colour rule. The physio page renders `PageHeader` without a subtitle, so no `<p>` ever existed there.

## 4. Left as CSS

| Rule | Why |
|---|---|
| `[data-slot="alert-dialog-overlay"]:has(+ #form-action-dialog)` (slate 55 %, 4px blur) and its dark override | The overlay is drawn by the kit's `AlertDialogContent` (`components/ui/alert-dialog.tsx`, kit agent's file), which takes no class for it, and an element cannot style its previous sibling. Needs an opt-in overlay class prop on the kit; not done. Scope: the `form-action-dialog` id is set only by the physio Templates page (grep of `resources/js` and `app/`), so the rule cannot reach another dialog. |

## 5. Ceilings

| File | styling_rules | hex |
|---|---|---|
| `spa/styles/templates-skin.css` | 96 → 2 | 42 → 2 |

## 6. Verification

### Screenshots (harness, `diff.mjs --subset`, baseline never touched)

| Run | Build | Shots | Result |
|---|---|---:|---|
| physio `templates` (all themes, en/ar, 4 widths, empty + error states) | b3-tpl-1 | 32 | 32 identical, 0 different, 0 size mismatch |
| admin `templates` (unchanged-proof, incl. create modal) | b3-tpl-1 | 40 | 40 identical |
| **physio, whole portal** (all 21 routes incl. `templates-create` and its states) | **b3-tpl-2 (final)** | **814** | **814 identical, 0 different, 0 size mismatch, 0 missing** |
| **admin `templates`** | **b3-tpl-2 (final)** | **40** | **40 identical** |

b3-tpl-2 differs from b3-tpl-1 only by the body link's `[outline:none]` (decision 8). The builds contain other agents' in-progress edits too; every shot was identical, so none of those showed here either. Run folders were deleted after reading.

### Computed styles (states the harness does not shoot)

The harness has only default / empty / error for physio `templates`, its fixture has 4 active cards (no inactive, draft, Delete or chart card), and it never opens the confirm dialog. So a separate Playwright script (scratchpad `b3-templates/tplstyle.mjs`, same fixtures, GET only, run under the shared capture slots) loads the page with the frozen HEAD build (`scratchpad/build-head`) and with the candidate build, with three extra cards added to the fixture response (inactive system chart card with Activate, custom draft Delete card with an empty description and a long name, custom inactive card), and dumps `getComputedStyle` (every property) plus the bounding box of every element under `[data-templates-skin]`, the alert dialog, its overlay and the dropdown menu.

States: default, loading (skeleton grid), empty, error at 390 / 481 / 768 / 769 / 1023 / 1024 / 1440 / 1920 px × colored / white / dark × en / ar; at 390 and 1440 px also hover on an active card, an inactive card, the corner action, the danger corner action, View, Create and the phone More button; keyboard focus on the card link and on the search field; typed search (matching and no match); the confirm dialog (plain and Delete/danger, with hover on the danger confirm and on Cancel); the phone More menu open. 288 states.

- b3-tpl-1 vs HEAD: 275 of 288 states identical after normalising transparent zero-size box-shadow layers (Tailwind's composed `box-shadow` adds `rgba(0,0,0,0) 0 0 0 0` layers and `shadow-none` serialises as one, both draw nothing). The other 13: the skeleton's running `animate-pulse` opacity (time-dependent, ignored), 2 error states where the HEAD run caught the page still loading, 2 loading states where the page loader's `visibility` was mid-transition, a 0.006px difference in Radix's available-height on the phone menu, and one real difference: the card link's `outline-color` on keyboard focus (`outline-none` sets only `outline-style`; the old `outline: none` shorthand also reset the colour). Invisible (style stays `none`), but changed to the exact `[outline:none]` in b3-tpl-2.
- b3-tpl-2 vs HEAD, re-run of the differing states (6 focus, 2 loading, 2 error, 1 phone menu) plus 3 controls (default at 1440, danger dialog at 390, card hover at 1440): **14 of 14 identical** (the 2 skeleton-opacity diffs are ignored as above). Not done: a second full 288-state run on b3-tpl-2. It was queued but both capture slots were held by other agents' final runs for over an hour, so it was cancelled; b3-tpl-2 changes only the one `outline` utility against the fully checked b3-tpl-1.

### Tests and guards

| Check | Before | After |
|---|---|---|
| Vitest (`CI=true`): `TemplatesPage.test.tsx`, `ConfirmModal.test.tsx`, `TemplateEditorPage.test.tsx`, `TemplateResponsesPanel.test.tsx`, `TemplateEditorTrail.test.tsx` | 36 passed (renderer) | 36 passed, plus `portalSources.test.ts` 18 passed (54/54, host) |
| tsc `--noEmit -p .` | 10 errors in the 6 known files | same 10 errors, same files (host run; the renderer run was OOM-killed, exit 137) |
| `StylingSourceGuardTest` | — | templates-skin entry passes at 2 / 2. The test as a whole fails only on `patient/profile.css` (101 / 106 below its ceiling), another agent's file. |
| `CssReachabilityGuardTest` | — | passes |
| `DesignSystemTokenGuardTest` | — | the shadcn-names test fails on `components/common/DataTable.tsx` (pre-existing at HEAD) and `components/patient/profile/profileClasses.ts` (another agent's new file), both `[color-mix(…)]` classes. None from this batch. |

### Built CSS

| Sheet | HEAD (raw / gzip) | b3-tpl-2 (raw / gzip) |
|---|---|---|
| physio | 603,033 / 86,448 | 404,480 / 58,632 |
| admin | 568,145 / 80,681 | 339,836 / 48,330 |

These totals include batch 0's per-portal scoping and the other batches built into the same tree, so they do not isolate this batch. What is this batch's alone: atoms (context, selector, declaration) whose selector names `data-templates-skin` or `form-action-dialog` in the physio sheet went **303 → 4** (the overlay). The admin sheet now also carries the `tpl-*` utilities, because `pages/shared/templates` is in the admin closure (the shared `TemplatesPage` imports `PhysioTemplates`); admin markup never uses them.

## 7. Decisions

1. Kit parts without `className` are restyled from their wrapper with arbitrary descendant variants rather than by adding props to shared `components/common` parts (Badge, IconTile, SearchInput, PageHeader, EmptyState). The pattern already exists in the codebase; it keeps the batch inside its own files.
2. `ConfirmModal` (shared) gets one opt-in `className` prop. Default output unchanged. Needed because the dialog box is portaled out of the page wrapper.
3. `CardSkeleton` moved from `PageSkeleton.tsx` into the templates folder (only user), so it can take the card's classes directly.
4. The card's `@container template-card (max-width: 25.99rem)` became `@max-[25.99rem]/template-card:` (`width < 25.99rem`). An exact `[@container_…(max-width:…)]:` variant compiles too, but Tailwind sorts it after `upto-768:`, which would let it beat the phone rule (the CSS had the phone rule last). `<` vs `<=` only differs at exactly 415.84px; Chrome lays out in 1/64 px units and 415.84 is not one, so the two are the same set of widths in Chrome.
5. All colours are `tpl-*` tokens (no raw hex or `[color-mix(…)]` in classes; `DesignSystemTokenGuardTest` bans the latter). Palette steps reuse `palette.css` variables (`--gray-500`, `--slate-*`, `--red-*`, `--clinical-success*`); colours with no palette step (`#0f172a`, `#e5e7eb`, `#f8fafc`, `#eef2f7`, `#334155`, `#374151`, `#fecaca`, the two red rgba borders) are literals in the `@theme inline` block. `rounded-[0.5rem]` appeared 4 times → `--radius-tpl-button` (named `button`, not `control`: `rounded-*-control` is a banned Phase 9 name).
6. The physio page and card were split out of `TemplatesPage.tsx` (420 lines) so every touched component is under 200 lines.
7. tsc and the final Vitest run were on the WSL host (`node_modules/.bin/…`), not in the renderer: the renderer container is capped at 1 GiB and was OOM-killing tsc (exit 137) while other agents' builds ran.
8. The card link's `outline: none` is the arbitrary property `[outline:none]`, not `outline-none`, so the computed `outline-color` stays the old one (found by the computed-style check).
