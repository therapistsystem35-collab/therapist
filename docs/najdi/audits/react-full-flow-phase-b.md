# React full flow: Phase B (unblock the leftover CSS)

Branch `work/from-play` @ `0f9f58ceb`, worktree `.worktrees/ff-a2b` (lane A2B). Nothing is committed or staged.
A2 is in the same tree (see `react-full-flow-phase-a.md`). Verification is in section 7, the element checklist in section 8.

## 1. Result in numbers (styling rules, `StylingSourceGuardTest` counter)

| File | HEAD | Now | What happened |
|---|---:|---:|---|
| `components/common/canvas/pain-map/painMap.css` | 16 | file deleted | utilities in `PainMapImage.tsx` |
| `styles/panel-theme.css` | 5 | 0 | utilities + critical layer; var-only blocks stay |
| `components/common/loading/page-loader.css` | 15 | file deleted | `loaderClasses.ts` utilities, keyframes in `app.css` |
| `documents/critical/css-gate.css` | 14 | 13 | dead `--content` rule removed, loader rules moved into the `tl-critical` layer |
| `documents/critical/physio-theme.css` | 6 | 6 | painting rules moved into the `tl-critical` layer (counted as before) |
| `styles/admin.css` | 25 | 0 | Admin kit looks (section 4); variables and `@keyframes` stay |
| `styles/settings-skin.css` | 39 | 12 | 27 rules became descendant utilities (section 5); 12 stay (section 6) |
| `styles/templates-skin.css` | 2 | file deleted | `AlertDialogContent` `overlayClassName` |
| `components/common/canvas/survey/surveyjs-physio.css` | 3 | 0 (allowed by type) | stays CSS: PHP prints its classes (`SurveyJsTemplateMapper.php:479`) |

Styling rules removed: 16 + 5 + 15 + 1 + 25 + 27 + 2 + 3 = 94 (the `css-gate` count is the dead `--content` rule). Every ceiling in `styling-source-ceilings.php` went down; none went up.
Hex literals: `settings-skin.css` 19 to 2, `templates-skin.css` 2 to 0 (they are tokens now).

## 2. painMap.css

- **Test move.** The three `pointer-events: none` assertions left `tests/Unit/Views/PainMapArtworkTest.php` (only those; the artwork-size test stays, and the unused `File` import went with them). They are in `PainMapImage.test.tsx` as one new test on the rendered elements: the `picture`, its `img`, the marker layer (`aria-hidden`) and a marker all carry `pointer-events-none`.
- **Conversion.** `PainMapImage.tsx` has the classes as named constants (`CANVAS`, `MARKER`, `SEVERITY`, `IMAGE`, `MARKER_LAYER`). Exact values: `rounded-[0.5rem]`, `rounded-[50%]`, `w-[100px]` / `upto-767:w-[88px]` (the old `max-width: 767px`), `[html[data-theme=dark][data-portal=physio]_&]:bg-muted` (the old dark Physio thumbnail rule, kept as the same compound selector), markers `size-[10px]` / `size-[6px]` in the thumbnail, severity fill from `bg-severity-*-border`. The read-only canvas is `cursor-default touch-auto`; the editor `cursor-crosshair touch-none`.
- Deleted: `painMap.css`, its `css_imports` ceiling entry, its `PortalTokenGuardTest` basename entry.
- **Existing test assertions changed (same facts, no more class-name hooks):** `PainMapImage.test.tsx` used `pcd-pain-map-*` class names to find things (`.pcd-pain-map-picture`, `.pcd-pain-map-marker--severe`, exact `className` strings). Those classes no longer exist, so the queries use `picture`, `img`, `[aria-hidden]` and the utility that carries the fact (the severity colour class, `cursor-default` / `cursor-crosshair`, `w-[100px]`). Nothing was loosened: the same five facts are asserted (sources and fallback, thumbnail art, marker position and severity, read-only versus editor, hit-testing).
- Left in place (not mine to edit, claimed by another lane): `CssReachabilityGuardTest.php` still lists the `pcd-pain-map-*` names in `CSS_REACH_BUILT_CLASSES`. That list only allows; the entries are dead now and can go with the next pass over that file.

## 3. The critical CSS cascade

**Why a layer, not `:where()`.** Tailwind's utilities live in `@layer utilities`, and an unlayered rule beats any layered rule whatever its specificity. `:where()` only lowers specificity against other unlayered rules, so a utility could never win. The critical rules go in a named layer instead.

**Step 1: `tl-critical` layer (physio-theme.css and css-gate.css).**
- Both files declare the order `@layer theme, base, tl-critical, components, utilities;` first (the Vite sheet repeats Tailwind's own list later, which cannot reorder it: the boot script runs before the sheet is parsed; checked in `bootstrap/ssr/documents/document.html`).
- Between `base` and `components` on purpose: the painting rules still beat the preflight reset (`border-color`), but a utility on the same element now beats them.
- In the layer: `[data-shell]`, `[data-sidebar=sidebar]` (+ colored gradient), `[data-shell-main]`, `[data-shell-header]`; and the first-paint copy of the loader. Left unlayered on purpose: the variable blocks, the `html`/`body` colour-scheme rules, and `html.tl-css-pending #root { visibility: hidden !important }` (an `!important` in a lower layer would win over a higher layer, so it must not be layered).

**Step 2: panel-theme.css (5 rules to 0).** The sheet's inset frame is now `INSET_FRAME` on `SidebarProvider`: `bg-sidebar bg-none bg-size-[100%_100%] bg-no-repeat colored:bg-brand-rail colored:bg-(image:--tl-panel-frame-gradient)`. The three `[data-sidebar=sidebar]` paint rules were the same as the critical layer's, and are gone; the one thing that was not the same is the inset rail, which must drop the colored gradient, so `ui/sidebar.tsx` got `group-data-[variant=inset]:bg-none` next to its existing `bg-transparent` (with the existing `// app:` comment updated). The colored-rail variable remap stays (it is var-only).

**Step 3: page-loader.css (15 rules; the file is deleted).**
- New `components/common/loading/loaderClasses.ts` + `LoaderBody.tsx`. `CssGate` and `ContentLoader` share one `LOADER` string; the gate adds `fixed inset-0 z-[100000]` and the CSS gate frame variants `[html.tl-css-pending_&]:visible/opacity-100/pointer-events-auto`; the route loader adds `absolute inset-0 z-20`.
- Kept as state hooks: `is-active`, `is-leaving` (React sets them; `boot.ts`'s 4 s fallback removes them), with `[&.is-active]:` / `[&.is-leaving]:…!` variants (the old `!important` kept). `tl-page-loader` and the `tl-brand-mark*` names stay on the gate and the brand mark so the first-paint copy in `css-gate.css` still applies before the Vite sheet is there. The route loader has no such hooks.
- Dark loader surface: the old `html[data-theme=dark] .tl-page-loader { --tl-page-loader-bg: #0b1120 }` is `dark:bg-tl-page-loader-dark`; the value is the token `--tl-page-loader-dark` (`tokens.css`), the same hex as the critical copy.
- `@keyframes tl-brand-mark-wipe` moved to `app.css` (the auth, booking and public documents have no critical sheet). `prefers-reduced-motion` is `motion-reduce:` variants (`[transition:none]`, `animate-none`, `[clip-path:inset(0_0_0_0)]`, `before:opacity-0`).
- Dead code removed in the same pass: the `contained` prop of `CssGate` and the `.tl-page-loader--content` rule (no caller passed it), the `.tl-brand-mark--sm/md/lg` size classes (the component always sets the width variable inline), the `tl-page-loader-bg` colour name.

## 4. admin.css (25 rules to 0): the Admin kit looks

**Mechanism.** `lib/kit/adminKit.tsx`: `AdminKitProvider` (mounted once, around `ShellFrame` in `AdminShell.tsx`) and `useAdminKit()`. The kit parts read the flag and add one string from `components/ui/adminLooks.ts`, **last** in their `cn()`, so it beats the part's own classes and a call site's `className`, like the unlayered `[data-portal="admin"]` rule did. With no provider (Physio, Patient, Auth, Booking, tests) every part renders exactly the classes it had: no default output changed. A React context covers dialogs and menus portaled into `<body>`, as the old document-wide selector did.

| Old rule(s) | Part | Admin string (in `adminLooks.ts`) |
|---|---|---|
| checkbox box, indicator svg, `::after` hit area | `ui/checkbox` | `ADMIN_CHECKBOX` `relative size-5 rounded-sm after:absolute after:-inset-3 after:content-['']`; `ADMIN_CHECKBOX_INDICATOR` `[&_svg]:size-4` |
| switch, `::after` | `ui/switch` | `ADMIN_SWITCH` `relative after:absolute after:inset-[-0.8rem_-0.375rem] after:content-['']` |
| icon buttons (`icon`, `icon-sm`) + `::after`; popover trigger buttons + `::after`; the 44px button rule | `ui/button` (`adminButtonLook(size, hasPopup)`) | `ADMIN_ICON_BUTTON` `relative size-9 after:absolute after:-inset-1 …`; `ADMIN_POPUP_BUTTON` `relative after:absolute after:inset-[-0.25rem_0] …`; `ADMIN_TOUCH_HEIGHT` `upto-1023:min-h-11` for every non-icon size (`icon-xs/lg/touch` get nothing, as before) |
| 44px inputs (not checkbox, radio, file), input-group, native select | `ui/input`, `ui/input-group`, `ui/native-select` | `ADMIN_TOUCH_HEIGHT` |
| `:is(input, textarea)::placeholder` | `ui/input`, `ui/textarea` | `ADMIN_PLACEHOLDER` `placeholder:text-placeholder placeholder:opacity-100` (the only raw inputs left are `sr-only`, no placeholder) |
| field description | `ui/field` | `ADMIN_FIELD_DESCRIPTION` `text-label text-muted-foreground` (`cn` drops the kit's `text-sm leading-normal`, checked) |
| modal footer children, below 640px | `common/modal/FormModal`, `ConfirmModal` | `ADMIN_MODAL_FOOTER` (`upto-639:[&>[data-slot=button]]:min-h-11 …flex-[1_1_8rem]`, and the same for `alert-dialog-cancel`) |
| clickable table row focus ring | `common/DataTable` | `ADMIN_ROW_FOCUS` (only rows with `onRowClick`) |
| tab panel focus ring; tab list height; tab trigger heights (+44px below 1024) | `ui/tabs` | `ADMIN_TAB_PANEL_FOCUS`; `ADMIN_TABS_LIST` / `ADMIN_TABS_TRIGGER` as `[[data-slot=tabs]:not([data-appearance])_&]:…` (the same `:not([data-appearance])` condition, and enough specificity to beat the kit's `group-data-[orientation=horizontal]/tabs:h-9`) |
| toggle group item | `ui/toggle-group` | `ADMIN_TOGGLE_ITEM` `min-h-9 upto-1023:min-h-11` |
| radio pill 44px | `ui/radio-pill-group` | nothing: the pill already has `min-h-11` |
| section nav item (+ 44px below 1024) | `common/SectionNav` (default appearance) | `ADMIN_SECTION_NAV_ITEM` `min-h-9 py-1 upto-1023:min-h-11` |
| collapsible card head | `common/CollapsibleCard` | `ADMIN_COLLAPSIBLE_HEAD` `min-h-11` |
| stat card label two-line clamp | `common/StatCard` (all 3 variants) | `ADMIN_STAT_LABEL` (arbitrary properties, `[white-space:normal]` so it beats `truncate`) |
| tab strip scroll fade | `common/Tabs` | `ADMIN_TABS_SCROLL` `supports-[animation-timeline:scroll(self_inline)]:[animation:admin-tabs-fade_linear_both] …`; `@keyframes admin-tabs-fade` stays in `admin.css` (allowed) |

`admin.css` keeps: the `@source not` block, the `--placeholder` and other variable blocks, the type-scale tokens, and the keyframes.

## 5. settings-skin.css (39 rules to 12) and templates-skin.css (deleted)

**Settings.** The skin was `[data-settings-skin] <part>` descendant rules. A React context would reach dialogs portaled into `<body>`, which the CSS never did, so these became **descendant utilities on the same wrapper** (`pages/physio/settings/settingsSkin.ts`, `SETTINGS_SKIN`, applied in `Settings.tsx` on every tab except Booking): `[&_[data-slot=table-head]]:h-auto …`, the light-only ones as `not-dark:[&_…]:…`. No kit file changed for this. 27 rules: section-edit buttons, soft buttons (light), pickers and the phone dial, the either-or pill, tables, the filter button, the password show/hide button and the field hints. The colours are 16 new `sk-*` tokens in `tokens.css` (so `settings-skin.css` went from 19 hex to 2; `cn.ts` knows the names).
- One selector part was dead and was dropped: `[data-slot="button"][data-tone="danger-outline"]` (nothing sets `data-tone` on a `Button`).
- `[role=combobox]` keeps `box-shadow: none` as `[box-shadow:none]` (the `shadow-none` utility would not remove the focus ring, the old rule did).

**Left as CSS (12 rules, listed for Phase C).** The rules that share their selector with `#location-form` (the location modal, a view the harness does not render): fields (7 rules), `native-select-icon`, labels (2), and the phone-width 16px text. Plus the `text-muted-foreground` grey, which stays on purpose.

**Templates.** `AlertDialogContent` has an opt-in `overlayClassName` (with an `// app:` comment), `ConfirmModal` passes it through, and the Physio Templates confirm uses `formActionOverlayClass` = `bg-tpl-overlay backdrop-blur-[4px] dark:bg-tpl-overlay-dark` (two new colour tokens). `templates-skin.css` and its `@import` are gone.

## 6. SurveyJS stays CSS

`surveyjs-physio.css` is the SurveyJS section header: PHP prints `tpl-survey-section*` inside the survey JSON (`SurveyJsTemplateMapper.php:479`), so the frontend cannot give that markup utilities. It is now allowed by type: `StylingSourceGuardTest` treats `.tpl-survey-section*` like the other third-party classes, its ceiling is 0, and the rule text in `.cursor/rules/theralink.mdc` (SPA UI rule 5) names it with the reason.

## 7. Verification

**How the shots were taken.** Host Chromium with the shared harness against `baseline-2` (read-only, untouched). Builds were `vite build --outDir storage/app/css-b0/a2b-<n>` in the worktree (the harness reads the build through `--build`). Docker/WSL interop was down from about 11:02 to the end of this lane, so there was no `i18n:export`, no Pest, and the shared capture slots were busy: some runs waited an hour for a slot.

**Harness gap found, and what I did about it.** Fixture documents carry the baseline's inlined boot script, so a `--build` capture silently keeps the OLD critical CSS (`rewriteDoc` only swaps the CSS and JS links). A critical-CSS change would show 0 px whatever it did. I kept a copy of `lib.mjs` and `capture.mjs` in the scratchpad (`/tmp/claude-1000/-home-user-myproject/bca4a351-e95c-48a0-8e46-33bd4d90d616/scratchpad/h-boot/`, listed in `status.md`) with one flag: `--boot <document.html of the build>` swaps the fixtures' boot script for the build's own. **Every capture of a Phase B build in this report used `--boot`**; the A2-only run (`a2b-1`) did not (it has no critical-CSS change).
- Neutrality, proven first: `--build phase0-head --boot <phase0-head's document.html>`, default views of admin dashboard, physio dashboard, patient home and auth login, both locales, all themes and widths: **72 of 72 identical to baseline-2** (so the flag changes nothing when the boot script is the baseline's).
- Sensitivity, proven: a throwaway copy of `physio-theme.css` with `padding-top: 1px` on `[data-shell-main]`, built into a boot document only (not the repo), captured on Physio dashboard colored en 1440: the diff **caught it** (size 1440x1336 against 1440x1337). The source was never changed; the copy lives in the scratchpad (`breaktest/`).
- Second harness quirk: after the page-loader conversion the main entry has no CSS file any more (`main.css` held only `page-loader.css`). `rewriteDoc` then writes `href="/build/"` and the shared `capture.mjs` dies with EISDIR. The scratchpad `capture.mjs` answers 404 for a directory request. The shared harness needs the same guard.

**The final build is `a2b-8`** (the last code change that affects output). Compared with `baseline-2`, `--subset`:

| Portal | Shots | Identical | Changed |
|---|---:|---:|---:|
| Auth | 72 | 72 | 0 |
| Public | 24 | 24 | 0 |
| Booking | 168 | 168 | 0 |
| Patient | 144 | 144 | 0 |
| Physio | 814 | 608 | 206: all `__ar__`, all A2 (88 listed in `phase-a/a2-changed-shots.txt`, 118 with the same single sidebar band); **0 English shots changed, 0 outside the band** |
| Admin, English | 561 | 561 | 0 |
| Admin, Arabic | 561 | 561 | 0 |
| **Total** | **2,344** | **2,138** | **206** (all Physio Arabic, all explained by A2) |

Admin Arabic is the English page (Admin D2: mirrored English), so it is the same set as the English one; both were captured.

**Defects the diffs found, all fixed before the final build** (so the final numbers above are clean):
1. The Admin context applied the kit looks to every `Button`, but the old `[data-slot="button"]` rules never reached a Button wrapped by a Radix trigger (`asChild` replaces `data-slot`; that is why the therapist-details copy button stayed 32px in the baseline). `ui/button.tsx`, `ButtonLink`, `ButtonAnchor`, `ui/input.tsx` (touch height) and `ui/toggle-group.tsx` now apply the looks only when `data-slot` is not overridden. Found as 36px against 32px, a 4px taller therapist-details page and a longer exercises page.
2. `ButtonLink` / `ButtonAnchor` build their classes with `buttonVariants`, not `Button`, so the Admin Quick actions lost their 44px height below 1024px. They now take `ADMIN_TOUCH_HEIGHT`.
3. The unlayered `.text-muted-foreground:not([data-state])` rule that `settings-skin.css` keeps beats any layered utility, so the grey of the password show/hide icon was darker (Security tab, 6 shots). That one utility is now `!`, with a comment.

**What a screenshot cannot prove, so it was checked another way or is listed.**
- Pseudo-element hit areas (checkbox, switch, icon and popover buttons): transparent, so no screenshot shows them. Checked in the built `admin` sheet: the same declarations (`inset`, `content`, `position`) at the same selectors.
- Not rendered by the harness, left unproven: DataTable row focus ring, tab-panel focus ring, the `focus-visible` and hover states of the Settings parts, the Admin tab-strip scroll fade (needs an overflowing strip), the dark Settings tabs other than Profile, the brief usage meter (still not rendered), the Templates confirm dialog overlay (no harness state opens it; the overlay is `bg-tpl-overlay backdrop-blur-[4px] dark:bg-tpl-overlay-dark`, the old values), and the `#location-form` modal.
- Specificity ordering was checked in the built sheets: the `tabs` variants carry the `[data-slot=tabs]:not([data-appearance])` prefix; `[&.is-leaving]:…!` and the CSS gate frame variants are emitted after the base `opacity-0 invisible`.

**Test numbers (final code).**
- `tsc`: **10 errors in 6 files, the same as HEAD and Phase 0.** (An early draft of my own new test added 2; fixed.)
- Vitest (`CI=true`, host, load average 13 to 50): **14 failed files, 46 failed, 2,445 passed, 1 skipped (2,492)**. Phase 0: 14 failed files, 47 failed, 2,440 passed (2,488). The same 14 files; 46 against 47 is the load-sensitive `clinic scene` test (1 to 2). 4 more tests pass than in Phase 0: my 4 new tests (2 Calendar, 1 localizeShell, 1 PainMapImage).
- Architecture guards and Pest: **not run. Docker is down.** Counted by hand instead: `StylingSourceGuardTest`'s counter was re-implemented in a script that reproduces HEAD's counts for the changed files (css-gate 14/1, physio-theme 6/3, settings-skin 39/19) and was used for the new ceilings: css-gate 13, admin 0, panel-theme 0, settings-skin 12 (hex 2), surveyjs-physio 0; entries removed for the three deleted CSS files and their imports. **Run `php artisan test tests/Unit/Architecture` (pest lock) when Docker is back**; the guards most likely to speak up are `DesignSystemTokenGuardTest` (arbitrary values in `adminLooks.ts`, `settingsSkin.ts`, `loaderClasses.ts`), `ComponentKitGuardTest` and `UiLayerImportGuardTest` (the new `components/ui/adminLooks.ts` is imported only from `components/ui` and `components/common`).
- `oxlint` on the touched folders: only the errors already at HEAD (`LocationFormModal.tsx`, `booking/logic.ts`).

## 8. Element checklist (what each changed element was, what it is now, how it was checked)

| Element | Old | New | Checked |
|---|---|---|---|
| Pain map thumbnail, editor canvas, picture, image, marker layer, markers | `painMap.css` | `PainMapImage.tsx` constants | Vitest on the rendered elements; Physio patient-case shots 0 px; dark thumbnail via the same compound selector (no dark shot of the thumbnail in the harness) |
| Physio/Admin shell frame (inset), sidebar fill, colored gradient, inset rail, mobile sheet | `panel-theme.css` + unlayered critical | `INSET_FRAME`, `ui/sidebar.tsx`, `tl-critical` layer | Admin and Physio, all themes, 4 widths, sidebar-sheet and more-sheet states: 0 px (A2 band aside) |
| CSS gate frame (`html.tl-css-pending`), route loader, brand mark, reduced motion | `page-loader.css` + `css-gate.css` | `loaderClasses.ts`, `LoaderBody.tsx`, `CssGate`, `ContentLoader`, `BrandMark` | `loading` states (route loader) in Admin and Physio: 0 px. The CSS gate frame (`html.tl-css-pending`) is gone before any harness shot, so it was checked in the built sheet (variants emitted after the base) and by `documents.test.ts` (first-paint copy still booted); the Patient and auth gate states are not rendered |
| Admin checkbox, switch, icon buttons, popover buttons, 44px controls, placeholder, field hint, modal footer, tabs, toggle group, section nav, collapsible head, stat labels, tab fade, clickable row ring | `admin.css` | `lib/kit/adminKit.tsx` + `ui/adminLooks.ts` | 1,122 Admin shots 0 px at 4 widths, 3 themes, all states (create modals at 390 cover the footer rule); hit areas and focus rings by built CSS (see above) |
| Settings buttons, soft buttons, pickers, dial, either-or pill, tables, filter button, password button, hints | `settings-skin.css` (27 rules) | `settingsSkin.ts` descendant utilities | All 7 Physio Settings tabs, 4 widths: 0 px (English); the 12 shared-with-modal rules stay CSS |
| Templates confirm overlay | `templates-skin.css` | `AlertDialogContent overlayClassName` + `formActionOverlayClass` | Not rendered by the harness (listed above) |
| SurveyJS section header | `surveyjs-physio.css` | unchanged, allowed by type | n/a |
| Popover / Drawer / FilterBar content class | n/a | opt-in `contentClassName` / `moreContentClassName` (c2-booking request) | default output unchanged by construction; Vitest only |

## 9. Test files changed, and why

| File | Change | Reason |
|---|---|---|
| `tests/Unit/Views/PainMapArtworkTest.php` | removed the 3-case `pointer-events` test and the unused `File` import | approved: the facts moved to `PainMapImage.test.tsx` (rendered elements) |
| `resources/js/spa/components/common/canvas/pain-map/PainMapImage.test.tsx` | queries changed from `pcd-pain-map-*` class names to roles/tags/utilities; one new test for `pointer-events-none` | the hook classes were CSS-only and are gone; same facts asserted |
| `tests/Unit/Architecture/styling-source-ceilings.php`, `StylingSourceGuardTest.php`, `PortalTokenGuardTest.php` | ceilings lowered, three deleted files removed, `.tpl-survey-section*` allowed by type, `painMap.css` basename removed | the track's own rule (lower on conversion, SurveyJS exemption) |
| `Calendar.test.tsx` (A2), `localizeShell.physioNav.test.ts` (A2, new) | new tests | A2 |
| Not changed: `CssReachabilityGuardTest.php` | still lists the dead `pcd-pain-map-*` names | claimed by another lane |

## 10. Left for the user or the next pass

1. Docker: `i18n:export`, `php artisan test tests/Unit/Architecture`, Pest twice (guard numbers above are hand-counted).
2. Settings: 12 rules shared with the `#location-form` modal, and the Settings hover, focus and dark states (needs the harness to render them: Phase C1 added shots for some).
3. The harness: `--boot` (and the directory-request guard) should go into the shared harness.
4. Colours: Phase B changed none. The brand-blue lane's requests in `status.md` (panel-theme.css:105, fullcalendar.css) are refused here for that reason.
5. `Sidebar.tsx` is not split (Phase D).
