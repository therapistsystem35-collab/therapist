# shadcn/ui + lucide-react migration plan

**Date:** 2026-11-03
**Status:** ✅ Done 2026-11-03. Phases 0–9 are complete; see **Progress**. The open questions at the end are product decisions, not migration work.
**Read with:** nothing else. `react-conversion/6-design-system-plan.md` and `7-real-react-ui-plan.md` were retired in `56bc5111` (still in git history); their rules live in section 2.7 and in the guard tests listed under **Progress**.
**Read from (Step 1 audit, before Phase 0):** branch `work/from-play`, working tree of 2026-11-03 morning. Step 1 and the Summary describe that starting point, not today's code. That includes the uncommitted icon work (`components/icons/` added, `ui/Icon.tsx` + `ui/iconPaths.ts` + `shells/shared/RawSvg.tsx` deleted).

## Rules for every agent working on a phase (read first)

**Verification is automated only.** This applies to every phase and every step, and it overrides any wording further down that mentions screenshots, visual checks, clicking through, or checking a page.

**Do not:**

- open Chromium or any other browser (headless included)
- run Playwright, Lighthouse, or any browser-automation tool
- start a dev server (`npm run dev`, the `vite` service) to look at pages
- take screenshots or compare images
- do manual or live testing (clicking through pages, logging in, reloading routes)

**Do, at the end of every step:**

1. `npx tsc --noEmit`
2. `npm run build`
3. `npm run budget`
4. `php artisan test --compact tests/Unit/Architecture` (the guard tests)
5. The full Pest suite on your own test database: `PEST_DB_DATABASE=therapist_testing_<your-name> php artisan test --compact --parallel`

Node is not installed on the host or in the `app` container. Run steps 1–3 in the `vite-build` service:
`docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --no-deps vite-build sh -c "npx tsc --noEmit && npm run build && npm run budget"`.
Run steps 4–5 with `docker compose exec -T app …`.

**Commit your phase when its check is green.** Do not leave a finished phase uncommitted in the shared tree: other agents build on top of it. Stage only your own files.

If `npm run build` fails with `EACCES` on `public/build`, another agent built as root: run the build in the container as root (drop `--user`). If several agents run Pest at once, Postgres can fail with `out of shared memory`; re-run the failing folder without `--parallel` before treating it as a real failure.

A step is done when all five pass. A **Must keep** list in a phase is a code-review list: read the diff for it. Where a behavior can be covered by a Pest test (API, guard, or a source-level check), add that test **before** changing the code.

## Decisions (2026-11-03)

| # | Question | Decision |
|---|---|---|
| Q1 | Control height | **shadcn default.** Controls and buttons use `h-9` (36px). `--spacing-control` / `h-control` are removed, not ported. |
| Q2 | Icon stroke | **Lucide default (2).** No `strokeWidth` override in `Icon`. |
| Q3 | Select | **shadcn `native-select`.** The 31 call sites keep `onChange(event)`. |
| Q4 | Date fields | **shadcn calendar.** Kit `DatePicker` = `ui/calendar` (react-day-picker + date-fns) in a `ui/popover`, month and year dropdowns, Clear on optional fields, values still `yyyy-MM-dd`. All 47 date fields use it; time fields stay native. |
| Q5 | Patient dark mode | **Defined.** `patient.css` `[data-portal="patient"][data-theme="dark"]` uses Physio dark's surface and sidebar values, `color-scheme: dark`, and its own accent `#0a7cbc` (see Q6). "System" resolves to dark or white in the bootstrap script. |
| Q6 | Text on primary | **Darken the accents; text on primary stays white.** Patient `#0ea5e9` → `#0369a1` (5.93:1), Physio dark `#5ba4e0` → `#2a7ac0` (4.52:1), Patient dark `#0a7cbc` (4.54:1). In the dark themes the accent used as text on the page is about 3.9:1: it passes 3:1 for large text and UI, not 4.5 for small text, and no blue reaches 4.5 on both sides. Avatar and panel colors (`SpaShellBuilder`, `TheraLinkUiAvatarsProvider`) follow. `DesignSystemTokenGuardTest` checks the WCAG ratio for every portal and theme. (A first pass, `45420542`, used navy text on the old colors; it was aligned to this answer.) |
| Q7 | Shell | **shadcn `sidebar`, fully** (Phase 8). The hand-built aside and `shellChrome.tsx` are gone; the shell sits on `common/layout/Sidebar`. |
| Q8 | Visual verification | **No screenshots.** Verification is the automated standard check only, as in plan 7. The "Must keep" lists in each phase are what a reviewer reads in the diff. |
| Q9 | Nav icon names | **Keep the mapping.** The backend keeps sending `heroicon-o-*`; `registry.ts` maps them to Lucide, and `SpaIconImportGuardTest` checks every name has a key. |
| Q11 | Modals on phones | **Keep the centered dialog** at every width. |
| Q12 | Linting | **Pest guards only.** No ESLint or Prettier. |

All open questions are answered (2026-11-03).

## Progress

| Phase | Status | Commits |
|---|---|---|
| 0 — Setup | ✅ Done 2026-11-03. Standard check green: `tsc`, build, budget, Architecture guards (52), full Pest 4,965 passed / 7 skipped. | `3e30f73f` visualizer (0.2) · `c45c582b` `@/` alias (0.3) · `4dec6a42` kit move (0.4) · `9a697b06` tokens (0.5) · `44d10dcb` shadcn setup (0.6) · `3eb6edad` guards (0.7) |
| 1 — Route code-splitting | ✅ Done 2026-11-03. `main` 1,558.9 KB → 615.9 KB. | see `git log -- resources/js/spa/router.tsx` |
| 2 — Icons | ✅ Done 2026-11-03. | committed with 3 and 4, see the alignment row |
| 3 — Batch A primitives | ✅ Done 2026-11-03. Notes below. Phase 3's own check: `tsc`, build, budget, Architecture guards (56), full Pest 4,977 passed / 2 skipped. | committed with 2 and 4, see the alignment row |
| 4 — Form controls (Batch B) | ✅ Done 2026-11-03. | committed with 2 and 3, see the alignment row |
| Alignment pass (after 1–4) | ✅ 2026-11-03. Phases 2, 3 and 4 ran in parallel in one working tree and share page files, so they are one commit. Checked each phase against its section below, then fixed what did not line up (notes below). Standard check green: `tsc`, build, budget, Architecture guards (59), full Pest 4,972 passed / 7 skipped. | `917b3ee1` code (Phases 2–4 + alignment) · the next commit updates this plan |
| 5 — Overlays | ✅ Done 2026-11-03. Notes below. Each step checked as HEAD + its own files in a throwaway copy: `tsc` clean, build, budget OK (`main` 777.5 KB with Phase 8). Architecture guards (80) green. Full Pest 4,978 passed / 7 skipped; the 15 failures were 14 Postgres "out of shared memory" (`Core/AgenticAi`) and `PhysioPanelViteCssTest` before its fix. Those folders pass alone (147 tests). No browser checks (rules). | `f3ef09f9` Tooltip + Popover/InfoTip + guard · `94b49b01` DropdownMenu · `10bc64a7` Drawer · `cf2b4f1f` ConfirmModal · `6ad4a48c` FormModal · `5921e294` Toaster · `c2288962` lib/overlay cleanup + budget (also holds Phase 7's Combobox, see notes) · `70628f9c` untrack stray log · `763e1100` toast test |
| 6 — Data display | ✅ Done 2026-11-03 (decision: stock shadcn look everywhere). Notes below. Standard check on the Phase 6 HEAD in an isolated worktree: `tsc` clean, build, budget OK. Architecture guards (78) green. Full Pest 4,990 passed / 7 skipped; 1 failure (`PhysioPanelViteCssTest` wants `.tl-toast` in `tokens.css`) comes from Phase 5's uncommitted sonner work in the shared tree, not from Phase 6. | `b3eb1fc0` primitives · `c11307ff` UploadProgress + guard · `6efa9cc0` + `d18c1905` Collapsible · `ed22692f` Breadcrumb · `7a77491d` List · `025008cb` Tabs · `2870613b` Pagination · `c2d734c7` DataTable / Table |
| 7 — Comboboxes | ✅ Done 2026-11-03. Notes below. Checked as Phase 6 HEAD (`d18c1905`) + only the Phase 7 files in a throwaway worktree: `tsc` clean, build, budget OK once `viteTotalBytes` was raised (Phase 5 raised it), `main` unchanged at 639.6 KB, `cmdk` only in the lazy `PhoneCountryInput` chunk. Architecture guards 65 (isolated) / 80 (on HEAD after Phase 5). Phone, timezone and nationality suites 49 passed. Full Pest 4,995 passed / 2 skipped; the 1 failure was `PhysioPanelViteCssTest` from Phase 5's then-uncommitted sonner work (fixed in `763e1100`). | code in `c2288962` (swept in with Phase 5's lib/overlay cleanup) · the next commit fixes a comment and updates this plan |
| 8 — Shell on shadcn `sidebar` | ✅ Done 2026-11-03 (Q7: full adoption). Notes below. Standard check green: `tsc` (only errors: Phase 5's `ui/sonner.tsx`, whose packages are not installed yet), build, budget, Architecture guards (75), full Pest 4,987 passed / 7 skipped. 2 failures were Postgres "out of shared memory" from parallel agents; both files pass alone (71 tests). | see `git log -- resources/js/spa/components/common/layout/Sidebar.tsx` |
| Alignment pass (after 5–8) | ✅ 2026-11-03. Each of 5–8 was checked alone on a partial tree; this pass checked them together on one HEAD, then fixed what did not line up (notes below). | fixes in `1df5f446` |
| 9 — Cleanup | ✅ Done 2026-11-03. Notes below. Standard check green on the final tree: `tsc` clean, build, budget OK (`main` 779.1 KB), guards and UI suites 105 passed, full Pest 4,994 passed / 7 skipped / 0 failed. | `1df5f446` code · the next commit updates this plan |

What Phase 0 did differently from the plan below, and what later phases need to know:

- **Folder shape:** `components/ui` and `components/form` merged flat into `components/common/`. `Page`, `PageHeader`, `layout.tsx`, `Toolbar`, `DetailHeader` are in `common/layout/`. `Toaster.tsx` is at the `common/` root. Canvases are in `common/canvas/{calendar,charts,survey,pain-map}`. `components/ui/` was created by the first `shadcn add` (Phases 3–4). The built `main` chunk was byte-identical after the move.
- **Tokens:** every `var(--color-*)` read and every `--color-*:` override (portal sheets, Physio themes, Physio colored sidebar, SurveyJS designer, `SurveyForm.tsx`, the Physio Blade theme bootstrap) now uses the raw shadcn name. Reason: under `@theme inline` a utility reads `--primary` directly, so an override of `--color-primary` would silently do nothing. `--color-surface` and `--color-danger` stayed as utility aliases until Phase 9, which removed them.
- **Radius scale:** left unmapped in Phase 0. ✅ Mapped in Phase 3 (see the Phase 3 notes).
- **`--ring` is `var(--primary)`**, so it follows each portal. Physio dark and the other new tokens (`--card`, `--popover`, `--muted`, `--secondary`, `--accent`, `--input`) have dark values in `physio.css`. **Patient still has no dark block (Q5).**
- **`shadcn init` was not run** (it would rewrite `app.css`). `components.json` was written by hand; `shadcn info` and an `add --dry-run` resolve every alias correctly. The dry run listed a dependency called `cn`; it turned out to be a real CLI bug. The fix to apply after every `add` is in the Phase 4 notes.
- **Installed:** `radix-ui` 1.8.1, `class-variance-authority` 0.7.1, `lucide-react` 1.67.0, `tw-animate-css` 1.4.0 (imported in `app.css`), `rollup-plugin-visualizer` 6 (`npm run analyze` → `storage/bundle-stats.html`, git-ignored).
- **New and changed guards:** `UiLayerImportGuardTest` (no `components/ui`, Radix or `lucide-react` outside the kit; no `import * as` from Lucide). `ComponentKitGuardTest` scans `components/common` only. `DesignSystemTokenGuardTest` checks the shadcn token block, the `data-theme` dark variant, and rejects `text-muted` / `--color-*` outside `tokens.css`. `PortalTokenGuardTest` counts stray `--primary:` declarations.
- **Chart.js** was already loading on first use before Phase 1 (`09273e10`).

What Phase 1 did, and what later phases need to know:

- **Result:** `main-*.js` 1,558.9 KB → **615.9 KB**. Every page is a lazy route and is its own chunk (FullCalendar `AppointmentsPage` 270.8 KB, `Analytics` 56.9 KB, `TemplateEditorPage` 1,576 KB, most pages 2–30 KB). Total `/build` 4,329 KB.
- **Shells stay eager** (`AdminShell`, `PhysioShell`, `PatientShell`, `AuthLayout`), so the shell-data request starts at once instead of waiting for a chunk.
- **Fallbacks:** React Router renders a `HydrateFallback` *in place of* its route, so the pages of each panel sit under a pathless route with `HydrateFallback` = `SectionOverlay` (inside the shell's `<Outlet />`). Auth, booking and public routes use a blank fallback (those hosts have no CSS gate). The auth routes now share one pathless `AuthLayout` parent.
- **Navigation:** the location changes only after the chunk loads, so `ContentLoader` also treats `useNavigation().state !== 'idle'` as pending. `main.tsx` checks the pending location for the cross-host reload, so a link out of a panel reloads before downloading the target chunk.
- **Budget:** `viteSingleFileBytes` cannot drop to `main` + 10% while the lazy SurveyJS chunk is 1.58 MB, so `check-build-budget.mjs` has a new `mainEntryJsBytes` limit of 700,000 for `main-*.js` only.
- **Side effect for Phase 2:** each Heroicon used only by pages is now its own ~0.5 KB chunk. Lucide named imports will be split the same way. That is expected, not a regression.
- **Verified:** `tsc` (no errors in Phase 1 files), build, budget, Architecture guards (52), the SPA, views, booking and analytics suites (1,374 passed). A cold `/login` loads only `main` + `LoginPage`; going to Forgot password loads `AuthPages` on demand. Panel deep links were not clicked through (needs a login; Q8).

What Phase 2 did differently from the plan below, and what later phases need to know:

- **Names keep the `Icon` suffix.** Lucide exports every icon as `X`, `XIcon` and `LucideX`. The barrel re-exports the `XIcon` form (`PlusIcon`, `Trash2Icon`, `SearchIcon`), because bare names clash with kit components and DOM globals (`Table`, `Calendar`, `List`, `File`, `Image`). The table in section 2.4 still gives the Lucide name; add `Icon`.
- **Files:** `common/icons/index.ts` (named re-exports only, 81 icons), `registry.ts` (`OUTLINE_ICONS` keyed by the Heroicons names, so `SpaShellBuilder` is unchanged; Q9 still open), `Icon.tsx` (`Icon` with `size` sm/md/lg and an optional `label`, plus `UiIcon name`), `solid.tsx` (`MapPinSolidIcon` and `BookmarkSolidIcon` = the outline glyph with `fill="currentColor"`). The icon component type is `IconComponent` (= `LucideIcon`), exported from the barrel, since only `common/icons` may import `lucide-react`. `EmptyState`, `MetaItem`, and Admin `Dashboard` and `SystemActivity` use it.
- **Deleted:** `UiIcon.tsx` (now `Icon.tsx`), `PhysioIcon.tsx` (no callers; `ComponentKitGuardTest` requires `Icon` instead), `shells/shared/SidebarTabIcon.tsx` (now `PanelLeftIcon`), and `@heroicons/react` (package.json + lock).
- **Inline SVGs:** the modal ✕ (`XIcon size={18}`), the InfoTip, shell chevrons, Subscription feature check/✕, and the sidebar toggle now use Lucide. The 🎉 in the `celebration` ConfirmModal is now `PartyPopperIcon` in `text-primary`. `HeartbeatLoader` is the only `<svg>` left in `.tsx`.
- **Sizes:** Lucide renders `width="24" height="24"` by default, and Heroicons had no size of their own. About 50 call sites render an icon with no class (inside `Button icon`, `StatCard icon`, `ListRow leading`, plain `<a>`/`<h2>`). These now show at 24px instead of filling their box. ✅ Fixed in the alignment pass (see below): `ui/button` sizes its own icons, the kit slots size theirs, and any other icon at Lucide's default follows its text size.
- **Guards:** `SpaIconImportGuardTest` now checks that nothing imports `@heroicons/react` and package.json does not list it, that the barrel has no `export *`, that every `heroicon-o-*` name in `SpaShellBuilder.php` has a `registry.ts` key, that no `.tsx` has an `<svg>` except `HeartbeatLoader` and `common/icons/custom/`, and that `PhysioIcon` and `SidebarTabIcon` stay deleted.
- **Left for Phase 9 (✅ done there):** `app/Core/Spa/HeroiconSvg.php` and the unused `icon_svg` field in `SpaShellBuilder.php`. The `fullcalendar.css` comments still name the Heroicons shapes drawn as CSS masks; those are CSS, not React icons.

What Phase 3 did, and what later phases need to know (read from the code in the alignment pass):

- **Primitives added** (`components/ui/`): `button`, `input`, `textarea`, `label`, `field`, `badge`, `alert`, `card`, `empty`, `avatar`, `separator`, `skeleton`, `spinner`. `// app:` edits: `alert` and `badge` gain `success` and `warning` variants built like `destructive`; `card` is `rounded-lg` (= `--radius`) instead of `rounded-xl`.
- **Wrappers on them:** `Button` (+ `Spinner` for `busy`), `Input`, `Textarea`, `Field`, `Label`, `Badge`, `Alert`, `Card` (dense `px-4 py-3` sections), `EmptyState`, `Avatar`, `Separator`, `Skeleton`. Props unchanged.
- **Kept custom on purpose:** `FormFieldError` stays its own always-mounted `<span>`, because shadcn's `FieldError` unmounts when empty and `aria-describedby` needs a target. `CharLimitHint` is plain text.
- **36px controls (Q1):** `h-control`, `size-control`, `--spacing-control` and `common/control.ts` are gone. `ComponentKitGuardTest` fails if any of them, or `controlClass`, comes back.
- **Radius:** `rounded-sm/md/lg/xl` = `--radius` −4px / −2px / ±0 / +4px. `--radius-control` (= md) and `--radius-card` (= lg) stayed as aliases until Phase 9, which renamed their classes to `rounded-md` / `rounded-lg` and removed them.
- **One focus ring:** `--shadow-focus` is now the same ring as shadcn's `ring-[3px] ring-ring/50`, so kit parts not yet on `ui/` (Drawer, FormModal, ConfirmModal, List, RowButton, …) match the primitives.
- **Base border:** `app.css` sets `border-color: var(--border)` in the base layer (shadcn's default), so a bare `border` uses the token.
- **`cn()` knows the app tokens.** `lib/cn.ts` uses `extendTailwindMerge` with `text: control/label/error`, `radius: control/card`, `shadow: control/card/overlay/focus`. Without it, tailwind-merge reads `text-label` as a *color* and drops `text-foreground` (or the reverse). Add any new app-only theme step there.
- **Outside Batch A, to delete `control.ts`:** `DatePicker` is now `<Input type="date">`; `PhoneCountryInput`'s number field is `Input`; `SearchableSelect`'s trigger is `buttonVariants({ variant: 'outline' })` (the shadcn combobox trigger) and its search box is `ui/input`. Phase 7 replaces both comboboxes anyway. Flag thumbnails went `rounded-sm` → `rounded-xs`, because the mapped `rounded-sm` is 8px.
- **Behavior notes:** `Textarea` adds `field-sizing-fixed`, so `rows` 3/6 still sets the height (shadcn's default grows with content). `Badge` tones are shadcn's solid pills now (neutral = `secondary`), not the old 16% tints. `Alert` stacks the title above the message and wraps the message in one `<div>`, so inline links stay on one line inside the description grid. `Avatar` is Radix, so a broken `src` falls back to the letter.

What Phase 4 did, and what later phases need to know:

- **The `cn` dependency is a real bug.** `shadcn add` (CLI 4.23.0) writes `import { cn } from "cn"` into every primitive and installs the unrelated npm package `cn` 0.4.0. After each `add`: revert `package.json` + `package-lock.json`, delete `node_modules/cn`, and change the import to `@/lib/cn`. `rg 'from "cn"' resources/js/spa` must be empty.
- **Primitives added** (`components/ui/`, stock): `checkbox`, `switch`, `radio-group`, `native-select`, `toggle`, `toggle-group`, `input-group`, plus `button`, `input`, `textarea`, which `input-group` imports. Phase 3 owns those three; tune them there. One `// app:` edit: the `native-select` wrapper is `w-full` instead of `w-fit`, so a select fills its field like `Input`.
- **Checkbox:** the Radix button. `onChange(event)` → `onCheckedChange(checked: boolean)`, applied to all 36 call sites. It also takes `invalid` (as `Field` passes it) and renders its own `<label>` only when `label` is set, so call sites that wrap it in their own `<label>` no longer nest labels. Inside a `<form>`, Radix adds a hidden input, so `name` / `required` still submit; no form reads a checkbox through `FormData` today. `role="switch"` and `onClick` still pass through (Physio settings, Notifications).
- **Unchanged APIs:** Switch (`onChange(bool)`), RadioGroup, Select (`onChange(event)`, native mobile picker), FilterSelect, FilterChips, SegmentedControl, PeriodPicker, SearchInput. FilterChips and SegmentedControl are single `toggle-group`s that ignore deselect (Radix sends `''`), so a value is always selected. Their items are `role="radio"` with roving arrow keys, not `aria-pressed` buttons. SearchInput is named by `aria-label` (the placeholder) instead of a hidden label span.
- **Guard:** `FormControlPrimitiveGuardTest`: each of the 7 files imports its `ui/` primitive, none draws a raw `<input>`, `<select>` or `<button>`, and Checkbox exposes `onCheckedChange`.
- **Pest API tests:** no endpoint or payload changed (each call site still sends the same boolean or string), so no API tests were added.

What the alignment pass found and fixed (after Phases 1–4 ran in parallel):

- **Nothing was committed** for Phases 2–4; the three phases shared one working tree. Committed together after the checks below.
- **Icon sizes:** no kit slot sized its icons, so ~60 icons rendered at Lucide's 24px (Dashboard stat cards and quick links, Patient Home contact lines, Subscription, Booking flow and manage, System Activity, Appointments legend). Fixed: `StatCard`'s icon tile sizes icons to `size-5`, `ListRow`'s `leading` to `size-5`, and `app.css` sizes any Lucide icon still at its default `width="24"` to `1em` (base layer, so every `size-*`, `<Icon size>`, slot rule, or `size={n}` prop still wins).
- **StatCard vs its skeleton:** `StatCard` was a hand-built `<article>` with its own pulse bars, while `StatCardSkeleton` was a shadcn `Card` with an icon on the other side, and `StatGridSkeleton` used fixed 1/2/4 columns instead of `StatGrid`. A tile changed frame and the grid changed layout when data arrived. Now `StatCard` is on `ui/card` + `ui/skeleton`, `StatCardSkeleton` is `StatCard` in its loading state, and `StatGridSkeleton` uses `StatGrid`.
- **`text-white` in the kit** (`Tooltip`, `Pagination`, `RowButton`, `MonthGrid`, `HeartbeatLoader`) → `text-primary-foreground`. Same white today; it follows Q6 when that changes. `text-white` left only in stock `ui/button` and `ui/badge` (destructive variant).
- **Checked and fine:** no `from "cn"`, no `node_modules/cn`, no `@heroicons/react`, every `ui/` primitive is used by a `common/` wrapper, no page imports `ui/` or `lucide-react`, the Phase 0–4 guards all pass.
- **Left for their own phases (not gaps in 1–4):** raw `<button>`s in `Drawer`, `Tabs`, `Pagination`, `Collapsible`, the modals, and the comboboxes (Phases 5–7); hand-made pulse bars in `DataTable` (Phase 6) and `SectionOverlay` (stays custom); `[color-mix(…)]` classes in `Collapsible`, `IconTile`, `RowButton`, `SectionOverlay`, `UploadProgress`, `TableOverlay`, `MonthGrid`, `SearchableSelect` (Phase 9 cleanup).

What Phase 5 did, and what later phases need to know:

- **Primitives added** (`components/ui/`): `tooltip`, `popover`, `dropdown-menu`, `sheet`, `alert-dialog`, `dialog`, `sonner`. `alert-dialog` must be added in a scratch copy (or with `--overwrite` and then `git checkout -- components/ui/button.tsx`): the CLI stops at the `button.tsx` overwrite prompt. Two `// app:` edits:
  - `alert-dialog`: `AlertDialogContent` takes `onOverlayClick`, so the confirm still closes on an overlay click (Radix alert dialogs ignore outside clicks by design).
  - `sonner`: it reads `html[data-theme]` through a `MutationObserver` instead of `next-themes`. `next-themes` is not installed; the guard keeps it out of `package.json`, along with the bogus `cn`.
- **Tooltip:** props unchanged. The stock `tooltip` has no built-in provider, so the kit `Tooltip` wraps its own `TooltipProvider`; no shell edit. The child is the trigger (`asChild`) and must take a ref. Kit `Button`, `PanelLink`, `ShellLink` and `ButtonLink` all spread props, so React 19 passes the ref through.
- **Popover:** `{trigger, children(close), align}` plus optional controlled `open` / `onOpenChange`, `label`, `width` (`auto` / `sm` / `md`) and `id`. `PopoverAnchor` / `PopoverPanel` are deleted; AppointmentsChainPage uses two controlled Popovers and lost its own outside-click effect. `InfoTip` is a Popover behind a ghost icon `Button`.
- **DropdownMenu, the one API change:** no more `children(close)`. Children are kit parts from the same file: `DropdownMenuItem` (`icon`, `tone="danger"`, `disabled`, `title`, `onSelect`), `DropdownMenuLinkItem` (wraps the caller's own `PanelLink` / `ShellLink` with `asChild`, so routing stays the link's), `DropdownMenuRadioGroup` (`label`, `value`, `options`, `onChange`) and `DropdownMenuSeparator`. Selecting an item closes the menu. The root is `modal={false}`, so a dialog opened from an item does not inherit `pointer-events: none` on `<body>`. Call sites: Templates, PatientProfilePage (the "Turned off by" line is a disabled item), Exercises (2), the showcase.
  - **AccountMenu:** Sign out is an item that calls `requestSubmit()` on a `LogoutForm` rendered outside the menu (a menu item cannot be a submit button). `LogoutForm` takes a `ref` and optional children. `before` items get a separator.
  - **Theme:** the Physio header theme picker is a kit `DropdownMenu` with a radio group (swatch as `leading`). The Patient theme choice is a "Theme" radio group inside the account menu (it was a 2×2 button grid). The profile link there is a `DropdownMenuLinkItem`.
- **Drawer:** `ui/sheet`, props unchanged plus an optional `side` (`right`, the default, `max-w-md`, or `bottom`, `max-h-[85vh]`) for Phase 8's MobileNav More panel. The header × is a kit ghost `Button`.
- **ConfirmModal:** `ui/alert-dialog`. Esc, the overlay, ×, and Cancel all go through `requestClose`, which ignores them while `locked` or `busy`. Cancel is the primitive's `AlertDialogCancel` because AlertDialog moves first focus there. Confirm is a kit `Button` and does **not** close the dialog: the caller closes after success, as before. `teleport` is gone.
- **FormModal:** `ui/dialog` with `showCloseButton={false}`. Every close path goes through the same `requestClose` (`locked` / `busy` block it, `beforeClose` can keep it open). `dirtyKey` stays as `data-unsaved-key` on the content; `[data-modal-body]` stays (since Phase 9 FormModal styles its own body; `physio-page-baseline.css` is deleted). `onInteractOutside` ignores clicks inside `[data-sonner-toaster]`; the first Esc closes an open `titleHelp` panel instead of the dialog. Sizes are `sm:max-w-md|lg|4xl`. `teleport` is gone, with its two callers (Physio Appointments, Admin Storage).
  - **Content mounts while open.** The page still always renders `<FormModal>` (Pattern A), but Radix unmounts the body when closed. Every form inside a modal today is controlled by the page, so nothing resets. A future modal must not keep form state *inside* its children.
  - **Nested modals:** Radix layers them, so Esc or an overlay click closes only the top one. Before, a window-level Esc closed a confirm *and* the form modal under it.
- **Toaster:** sonner behind the unchanged `lib/toast` facade: `toast()` (6 s), `clientToast()` (8 s, 2 s dedupe) and `dismissToast()`, with the same signatures. The 51 importing files did not change. The subscribe API and toast types are gone (only the old Toaster used them). Tone borders use `!` utilities, because sonner's injected CSS is unlayered and beats Tailwind's layers. The toaster has `pointer-events-auto` so toasts stay clickable while a modal locks `<body>`. The dead `.tl-toast*` block is deleted from `tokens.css`, and `PhysioPanelViteCssTest` now checks for `ui/sonner` instead. Known limit: while a modal is open, Radix sets `aria-hidden` on `#root`, so a toast shown then is not announced.
- **lib/overlay.ts:** `useFocusTrap` and `useBodyScrollLock` are deleted. `useEscapeKey` / `useClickOutside` stay for NotificationsPage's filter panel, PanelPageSearch and the FormModal help text. Moving those to `Popover` is Phase 9 cleanup. (Phase 9 decided otherwise: all three are inline, not overlays, so they keep the hooks and `UiLayerImportGuardTest` allows `lib/overlay` in exactly those three files.)
- **Budget:** the Radix overlays in the shell (popper, dismissable layer, menu, dialog) and sonner add about 145 KB to `main` (Tooltip ~50, DropdownMenu ~41, Drawer and dialogs ~10, sonner ~39). With Phase 8, `main` is 777.5 KB and `/build` 4,637 KB; `mainEntryJsBytes` is 860,000 and `viteTotalBytes` 5,100,000 (both about +8%). Lazy-loading the shell overlays was not worth it: the shell renders Tooltip, the account menu and the Toaster on every page.
- **Guard:** `OverlayPrimitiveGuardTest` checks that the 7 files import their primitive and none has `createPortal`, `useFocusTrap`, `useBodyScrollLock`, `teleport` or a raw `<button>`. It also checks that `PopoverAnchor` / `PopoverPanel` stay deleted, `DropdownMenu` is `modal={false}` and no page uses a `(close) =>` menu, FormModal keeps `beforeClose`, `data-unsaved-key`, `data-modal-body` and the toaster exemption, no page or shell passes `teleport`, `lib/overlay` has no focus trap or scroll lock, and only `ui/sonner` and `lib/toast/` import `sonner`.
- **Shared-tree lessons** (several agents ran Phases 5–8 at once): build and type-check HEAD plus only your files in a throwaway copy (`git archive HEAD` piped into the `vite-build` container's `/tmp`), because other agents' half-done files break `tsc` and move the budget. Commit with `git commit -- <your paths>`, never a bare `git commit`: the index is shared too. (`git commit -- <path>` commits the path's working-tree content, so it cannot record a `git rm --cached`; for that, check that `git diff --cached` holds only your deletion, then commit plainly.) `c2288962` (the lib/overlay cleanup) also swept in Phase 7's staged Combobox work and `storage/p7-pest.log`; `70628f9c` untracks the log, and the Combobox code in that commit is Phase 7's.

What Phase 6 did, and what later phases need to know:

- **Decision:** stock shadcn look wins everywhere. Tabs are the grey pill bar (not the old underline), the current page is `outline` (not filled primary), and no `ui/` file has an `// app:` edit from Phase 6.
- **Adding `item` and `pagination`:** like `sidebar`, `shadcn add` stops silently at "Updating files." because they depend on existing `separator` / `button`. Run `add item pagination --overwrite`, then `git checkout -- components/ui/button.tsx components/ui/separator.tsx` at once. The `cn` fix applies as usual.
- **Collapsible:** Radix `ui/collapsible`, controlled. The open state comes from `useCollapsiblePersist` (shared with Phase 8's `SidebarCollapsibleGroup`). The content animates with tw-animate-css `animate-collapsible-down/up`. A closed group now unmounts its links, so they leave the tab order (before they were only `aria-hidden`).
- **Breadcrumb:** `ui/breadcrumb` with `BreadcrumbLink asChild` around `PanelLink` and `BreadcrumbPage` for the current crumb. New props `maxVisible` (middle collapses to `BreadcrumbEllipsis`), `currentOnlyBelowMd`, and `truncate` (per-crumb max width, full label in `title`). `HeaderBreadcrumb` is a thin mapper onto it (`maxVisible={4} currentOnlyBelowMd truncate`); in-page trails now use chevron separators instead of `/`.
- **List / ListRow:** `ItemGroup` (role=list) inside a `rounded-lg border bg-card` frame, `ItemSeparator` between rows (Tailwind `divide-y` loses to `Item`'s `border-transparent`). Each row is a `role="listitem"` div around `Item size="sm"`; `onClick` rows are `Item asChild` around a `<button>`. `meta` is `ItemDescription` (wraps to 2 lines instead of truncating to 1).
- **Tabs:** `ui/tabs`. New optional `children` = the active panel, rendered in `TabsContent`, so `aria-controls` points at a real tabpanel. TherapistDetails, Physio Settings, SubjectiveInfo and Physio CaseDetail pass their panels (their own `role="tabpanel"` wrappers are gone). Notifications uses its tabs as a filter and passes none; the dev showcase still passes none (another agent was editing it). `hint` renders as a `Badge`. Arrow keys select (Radix automatic activation). `TabLinks` uses `tabsListVariants()` + `h-9` and a copy of the `TabsTrigger` classes, with `data-state="active"` and `aria-current="page"`.
- **Pagination:** `ui/pagination` structure (`Pagination` > `PaginationContent` > `PaginationItem`, `PaginationEllipsis` when the window is clipped). Page and step controls are `ui/button` `Button`s (`outline` for the current page, `ghost` otherwise) because `PaginationLink` is an `<a>`. Previous/Next show a chevron plus text from `sm` up, with `aria-label` "Go to previous/next page". Both variants keep every prop. System Activity's own cursor pager is page code and was not touched.
- **DataTable / Table:** `ui/table` inside shadcn's data-table frame (`overflow-hidden rounded-md border`). Stock cells (`h-10 px-2`, `p-2`, `whitespace-nowrap`), so wide tables scroll sideways. `text-start` is kept explicitly for RTL. `emphasized` rows are `data-state="selected"` (`bg-muted`). Loading rows are `ui/skeleton`.
- **Budget (Phase 6 alone, measured in a worktree):** the 7 primitives and Collapsible added about 7.8 KB to `main` and about 9.6 KB to each portal sheet, inside Phase 8's raised limits.
- **Guard:** `DataDisplayPrimitiveGuardTest` checks that each of the 8 files imports its primitive, that none draws the markup the primitive owns (`<table>`/`<tr>`/`<td>`, page and tab `<button>`s, `<nav>`/`<ol>`/`<li>`, `<ul>`/`<li>`, `animate-pulse`), that none has `[color-mix(`, and that `HeaderBreadcrumb` renders `common/Breadcrumb` with no `<nav>`/`<ol>`/`<li>` of its own.
- **Left:** raw `<table>` markup inside pages (MedicalHistoryPage). The usage meters were moved onto `ui/progress` in Phase 9 (`common/Meter`); the Analytics bars are chart bars and stay.

What Phase 7 did, and what later phases need to know:

- **One combobox:** `common/Combobox` (generic: `getKey`, `matches`, `isPinned`, `renderValue`, `renderOption`) on `ui/popover` + `ui/command`. `SearchableSelect` keeps its exported props and only supplies the key, the search rule and the flag / dial / timezone renderers. `FlagSearchableSelect`, `TimezoneSelect`, `NationalitySelect`, `PracticeTimezoneInput` and `PhoneCountryInput` are unchanged, and so are the 12 pages.
- **Search is the app's, not cmdk's:** `shouldFilter={false}` plus `optionMatchesQuery` from `lib/phone`, so name, label, meta, `searchText`, and the dial code with or without `+` match exactly as before; cmdk's fuzzy ranking never reorders results. Lebanese stays pinned above a `CommandSeparator` while the search is empty.
- **`<Popover modal>`:** keeps wheel-scrolling inside the list working under the Radix Dialog's scroll lock (FormModal since Phase 5). A click outside closes the list first and does not reach the page underneath (standard Radix modal behavior).
- **Escape:** `onEscapeKeyDown` stops propagation, so window-level listeners (`useEscapeKey`, PanelPageSearch) never act on the Esc that closes the list. Radix layering already keeps FormModal open.
- **Open / close:** the query resets on every open, for both variants (before, only timezone did). Radix focuses the search box on open (the flag variant did not) and returns focus to the trigger on close. The trigger is `role="combobox"` with `aria-expanded`, `aria-haspopup="listbox"` and `aria-invalid`.
- **Layout:** the trigger sits in the same `relative w-full` box the old picker had, so flex rows (PhoneCountryInput's dial + number) size exactly as before. The list is `w-(--radix-popover-trigger-width) min-w-64`, so the narrow dial picker still shows country names.
- **Primitives and deps:** `ui/popover`, `ui/command`, `ui/dialog` (a `command` dependency; Phase 5 had added the same stock popover and dialog minutes earlier, and the Phase 7 copy overwrote them with identical CLI output), and `cmdk` ^1.1.1. The CLI again added the npm package `cn`; it was not installed.
- **Budget:** about +72 KB JS in the lazy `PhoneCountryInput` chunk (cmdk + Radix popover, popper, focus scope, scroll lock) and about +6.4 KB per portal sheet (the popover / command / dialog classes Tailwind emits). `main` is unchanged.
- **Guards:** `ComboboxPrimitiveGuardTest` (Combobox imports `ui/popover` and `ui/command`, uses `shouldFilter={false}` and `onEscapeKeyDown`, draws no raw `<button>` / `<input>`; SearchableSelect goes through Combobox and `optionMatchesQuery` without `lib/overlay`; the presets still route through it). `ComponentKitGuardTest` requires `Combobox`. `UiLayerImportGuardTest` allows `cmdk` only in `components/ui`.
- **API tests:** no endpoint or payload changed (ISO code, nationality name, IANA id, E.164 are produced by the same preset code), so none were added.

What Phase 8 did, and what later phases need to know:

- **Ran in parallel with Phases 5 and 6** in the same working tree. Phase 8 used their `sheet`, `tooltip` and `collapsible` primitives as they landed.
- **`shadcn add sidebar` must not be run as is.** It overwrites the Phase 3 `button`, `input`, `separator` and `skeleton`, and writes 16 CSS variables into `app.css`. It also stops silently at "Updating files." when a file exists. `ui/sidebar.tsx` and `lib/hooks/use-mobile.ts` were taken from `add sidebar --view <path>` and given the usual `cn` fix.
- **`// app:` edits:**
  - `ui/sidebar.tsx` removes the `document.cookie = sidebar_state…` write, which would overwrite Physio's cookie from Admin and Patient.
  - `use-mobile.ts` reads the media query on first render, so phones never paint the desktop rail first.
  - `ShellSidebarGuardTest` fails if the cookie write comes back.
- **Wrapper:** `common/layout/Sidebar.tsx`.
  - `SidebarProvider({ cookieName, theme })` is controlled and persists per panel: cookie `{cookieName}` plus localStorage `{cookieName}_desktop_open`, and localStorage wins on load. The keys are unchanged.
  - The provider renders `[data-shell]` with `data-theme`, and closes the mobile sheet on route change. That last part is new: the old drawer stayed open.
  - It exports `Sidebar` (`collapsible="icon"`, `data-shell-sidebar`), `SidebarHeader`, `SidebarContent`, `SidebarFooter`, `SidebarInset` (`data-shell-main`), `SidebarGroup`, `SidebarGroupLabel`, `SidebarCollapsibleGroup`, `SidebarMenu`, `SidebarMenuItem`, `SidebarMenuButton`, `SidebarMenuBadge` and `SidebarTrigger`.
  - Hooks: `useSidebar`, and `useSidebarCollapsed()`, which is true for the desktop rail only, because shadcn's `state` also reads `collapsed` on phones.
  - Ctrl/Cmd+B, the 768px breakpoint and the scroll lock come from shadcn and Radix, and `shellChrome.tsx` is deleted.
  - The widths match the old shell: 16rem open, 3rem rail, 18rem sheet.
- **Collapsible groups:** `SidebarCollapsibleGroup` and `common/Collapsible` share `useCollapsiblePersist` (`persistKey`, `forceOpen`). On the collapsed rail every group renders as a plain `SidebarGroup`, so every item keeps its icon, as before.
- **Tokens:**
  - `tokens.css` now gives every portal `--sidebar`, `--sidebar-foreground` and `--sidebar-border` (= background / foreground / border).
  - It adds `--sidebar-primary` / `-primary-foreground` for the **active** row, `--sidebar-accent` / `-accent-foreground` for **hover**, and `--sidebar-ring`, all with `@theme inline` aliases.
  - The defaults are today's tints: primary 12% over the background with primary text; the muted-foreground 12% hover.
  - Physio colored: active = `#fff` / `#1a6b9e` (the white pill), hover = white 12%.
  - Physio dark keeps the tinted-primary active row instead of section 2.2's `#1e293b`, as the Phase 8 Must keep list asks.
  - The Blade bootstrap defines them for all three themes. `PortalTokenGuardTest` checks that every dark token block defines every `--sidebar-*` token.
- **Theme CSS retarget:**
  - shadcn paints `bg-sidebar` on the inner `[data-sidebar="sidebar"]` div, and the mobile sheet carries the same attribute but is portaled into `<body>`. So `physio.css` and the Blade `!important` block paint `[data-sidebar="sidebar"]` instead of `[data-shell-sidebar]`.
  - The colored token remap moved with them. The colored `p, button` and `a[aria-current]` overrides are gone; the active pill comes from the tokens, plus one rule for its weight and shadow.
  - `data-shell-sidebar` stays on the shadcn container, which is what animates its width, so Admin Analytics' `transitionend` chart resize still fires.
- **Nav rows:**
  - `SidebarMenuButton asChild` around `ShellLink`, with `isActive` and `tooltip={label}`. The tooltip shows only on the collapsed rail.
  - The label stays in the DOM on the rail, so the link keeps its accessible name.
  - Badges are hidden on the rail as before. Ghost items are `aria-disabled` spans with the "Upgrading" badge.
- **MobileNav's More panel** is Phase 5's sheet `Drawer` with `side="bottom"` (`10bc64a7`): Radix focus trap, Esc, overlay close and focus return. The bottom bar itself stays custom, since shadcn has no equivalent. More still closes on route change and on resize to 768px or wider.
- **Budget:** Tailwind emits CSS for every class in `components/ui`. With the Phase 5–8 primitives the portal sheets went from about 89 KB to about 121 KB, and the sidebar alone is about 13–17 KB. `portalCssBytes` is now 130,000.
- **Guard:** `ShellSidebarGuardTest` checks that:
  - `AppShell` uses the wrapper, with no `<aside>` / `fixed inset-y-0` and no `shellChrome.tsx`
  - `ui/sidebar` has no cookie write
  - the wrapper keeps the three cookie keys and `_desktop_open`
  - the Physio CSS and the Blade bootstrap paint `[data-sidebar="sidebar"]`
  - MobileNav's More panel is the sheet `Drawer`

What the alignment pass found after Phases 5–8 (checked together on one HEAD):

- **Together they are green:** `tsc` clean, build and budget OK (`main` 777.5 KB), guards and UI suites 92 passed, full Pest 4,992 passed / 7 skipped / 1 failed. The failure, `Unit/Domains/Patients/Repositories/PendingFollowUpTest`, is backend-only and passes alone (6 tests); it is flaky under parallel load, not a UI regression.
- **History, not code:** Phase 7 has no commit of its own; its code is in `c2288962` (swept in through the shared index). Its notes and guard are complete.
- **`physio-page-baseline.css` fought Phases 6 and 8.** Its `[role="listitem"]:not([class])` rule drew a second border, padding and background inside every Phase 6 `ListRow` in Physio, and its `nav[aria-label="Patient record…"]` rules turned the Phase 6 `TabLinks` pill row back into the old underline tabs. Its `[data-modal-body]` rules gave modal forms their spacing in Physio only, so the same modals were laid out differently in Admin and Patient. Fixed in Phase 9 (file deleted, modal layout moved into `FormModal`).
- **No body text color.** Nothing set the page text color except that Physio-only file, so outside it text fell back to the browser's black (wrong in Physio dark once the file goes). Phase 9 adds shadcn's base `body { background: var(--background); color: var(--foreground) }`.
- **Five usage meters** were hand-built `role="progressbar"` / `role="meter"` spans with inline widths; the three on Physio Subscription had no styling at all. Phase 9 puts them on `ui/progress`.
- **Not gaps (left on purpose):** five pages build an inline search-suggestion list (`role="listbox"`: shell page search, System Activity actors, Appointments, Broadcast recipients, Analytics person search). They are inline autocompletes, not the `SearchableSelect` pickers Phase 7 covered; moving them to `Combobox` / `command` is a UX change for a later decision. Physio `Subscription.tsx` is still mostly bare markup (180 of 182 tags have no class) from before this plan; Phase 9 only put its usage tiles and meters on the kit.

What Phase 9 did:

- **Aliases removed:** `--color-surface`, `--color-danger`, `--radius-control`, `--radius-card` are gone from `tokens.css`. Classes renamed with the same values: `bg-surface` → `bg-background` (shells, Sidebar, Drawer, the two modals) or `bg-card` (24 in all), `*-danger` → `*-destructive` (9), `rounded-control` → `rounded-md` and `rounded-card` → `rounded-lg` (29). `danger` stays as a `tone` prop value (component API). `lib/cn.ts` no longer lists the radius aliases. The SurveyJS designer's local radius is `--tpl-radius-card`. `--color-muted` stays: since Phase 0 it is shadcn's muted background.
- **Unused tokens removed:** `--shadow-control`, the `.tl-shell-content` padding block, and the duplicate `--font-family` / `--default-font-family` and `html { font-family }` (Tailwind's base already applies `--font-sans`). The shell's content padding is now `p-3 sm:p-4` in `AppShell` (same values); the `contentClassName` prop is gone (nobody passed it).
- **Deleted:** `styles/physio-page-baseline.css` (see the alignment notes), `app/Core/Spa/HeroiconSvg.php` and the `icon_svg` shell field (`SpaShellTest` now checks the field is absent). `control.ts`, `.tl-toast*`, `AnimatedCover` and `Form` were already gone.
- **Added to the kit:** `FormModal` styles its own body (a 1rem column; plain `<form>` / `<fieldset>` stack the same way; a plain `<label>` stacks over its control; a plain `<table>` is a label/value sheet), the same in every portal. `common/Meter` (on `ui/progress`, `value` in percent, optional `valueText`) replaces the meters in Subscription (3), Physio Practice settings, Physio case brief, `BriefUsageMeter` and `UploadZone`. Subscription's two bare usage `<article>`s are kit `Card`s.
- **`[color-mix(…)]` classes → opacity modifiers:** `bg-primary/12` (IconTile, PanelPageSearch), `bg-primary/25` (TableOverlay), `bg-primary/8` (AuthLayout); the two hover tints are `hover:bg-accent` like every shadcn hover. `SectionOverlay`'s skeleton bars are `ui/skeleton`.
- **`lib/overlay` stays for three inline behaviors** (Notifications filter panel, FormModal help text, shell page search). They are not overlays; turning them into popovers would change the UX.
- **Docs:** plans 6 and 7 were deleted in `56bc5111`, so "update `6-design-system-plan.md`" no longer applies. The guard tests that named them as their source now point here (and name the retired file and commit).
- **Guards made strict:** `DesignSystemTokenGuardTest` requires the aliases to be absent and rejects `bg-surface`, `*-danger` utilities, `rounded-control/card`, `--radius-control/card`, `tl-shell-content`, `physio-page-baseline` and `[color-mix(` outside `components/ui`. `UiLayerImportGuardTest` allows `lib/overlay` only in the three files above.
- **Verify line:** `text-muted`, `bg-surface`, `--color-danger` and `@heroicons` appear nowhere in `resources/js/spa`.

What the follow-up round did (after Phase 9, with the open questions answered):

- **Physio Subscription** is on the kit: `Tabs` with the panels as children; the current plan is a `Card` with a status `Badge`, a `DescriptionList`, the term `Meter`, and the old hand-made "Manage" menu as a kit `DropdownMenu`; the usage tiles are `Card`s in a `Grid`; history is a `Toolbar` of `FilterSelect`s and a `DataTable` (status as `Badge`); "Change plan" uses `SegmentedControl` for the billing period and `PricingCard` per plan; confirm and thank-you use `DescriptionList` / `Alert` and the modals' own footers; cancelling is a `ConfirmModal` with `variant="danger"`. Raw tags went from 182 (180 without a class) to 26 (list items and plain wrappers). `PricingCard` gained `priceNote`, `badge`, and `{ label, included: false }` features (✕ lines); its existing callers are unchanged.
- **Search-suggestion lists are on the kit.** `Combobox` gained server search (`matches` optional, `onQueryChange`, `loading`, `valueLabel`), `width` (`full` / `sm` / `md`), `id` / `aria-*`, and a standard two-line `ComboboxOption`. It now serves Appointments' patient search, Analytics' therapist filter, Broadcast recipients (each pick adds one; the list stays below), and System Activity's actor, action type and entity filters (the last two were hand-built `<details>` pickers). The shell page search (Ctrl/Cmd+K) is the new kit `CommandPalette` (shadcn's command dialog, composed from `ui/dialog` + `ui/command` so `shouldFilter={false}` reaches cmdk), opened from a "Search pages…" button. `lib/overlay` is now used by two files only (Notifications filter panel, FormModal help text); `UiLayerImportGuardTest` holds it there.
- **Dates (Q4):** see the Decisions table. `shadcn add calendar` again added the bogus `cn` package (removed) and tried to overwrite `ui/button.tsx` (restored). `DatePicker` with a `name` renders a visually hidden text input, so `FormData` and `reportValidity()` still work; an invalid required date opens the calendar.
- **Bundle:** the calendar is one lazy `DatePicker` chunk (92.2 KB: react-day-picker + date-fns), shared by the pages with date fields. `main` 779.1 → 793.6 KB, because the shell now carries `CommandPalette` (cmdk). Budget OK.
- **Contrast (Q6) and Patient dark (Q5):** see the Decisions table. Another agent's first pass (`45420542`) used navy text on the old colors; this round applied the answer given (deeper accents, white text) and kept its WCAG ratio guard.

---

## Summary

1. **Current state:** Laravel serves a React 19 SPA, with no Inertia, from one Vite entry (`resources/js/spa/main.tsx`). It is TypeScript 7 and Tailwind **v4.1.11**. Tokens live in one `@theme` block (`styles/tokens.css`). There is a hand-built, shadcn-shaped component kit of about 80 files in `components/{ui,form,modal,loading,…}` that pages already use. Guard tests stop pages from styling it.
2. **No other UI library is installed.** There is no MUI, Ant, Bootstrap, or Headless UI, and no Radix. Icons come only from `@heroicons/react` 2.2.0, re-exported through `components/icons/`, plus 8 inline SVGs. Brand marks are image files.
3. **What this changes:** this is not a rewrite. The kit's public APIs already match shadcn's shape. The work is to move the kit to `components/common/`, put shadcn primitives in `components/ui/`, and rebuild each `common/` component on top of them. Pages mostly keep their imports and props.
4. **Biggest risks:** (a) the token names clash with shadcn's. Here `muted` means a text color, `surface` means the background, and `danger` means destructive. (b) The modal behaviors (unsaved-changes guard, lock, teleport) have to be rebuilt on Radix Dialog. (c) The default sizes differ: shadcn uses a 36px control height and 2px icon strokes, while today the app uses 40px and 1.5px.
5. **Recommendation:** do it in 9 small phases. Do the token and folder move first with zero visual change. Then add route code-splitting, because `main.js` is **1.50 MB** with Chart.js, FullCalendar, and SurveyJS all loaded eagerly. Then swap the icons, then migrate components from the most used and simplest to the riskiest (overlays, comboboxes, shell). Remove `@heroicons/react` and the old aliases last.

---

## Step 1 — Audit (what the code actually has)

### 1.1 Architecture

| Item | Finding | Where |
|---|---|---|
| Model | **Separate SPA, not Inertia.** Laravel renders a host Blade view with `<div id="root">`, and React calls `/api/*` through axios plus TanStack Query. | `resources/views/spa.blade.php`, `spa-auth`, `spa-booking`, `spa-public.blade.php` |
| Router | `react-router-dom` 7, one `createBrowserRouter` table for every portal | `resources/js/spa/router.tsx` |
| Entry | `resources/js/spa/main.tsx` (one JS entry for Admin, Physio, Patient, auth, booking, public) | `vite.config.js` `input` |
| Portal CSS | Six separate CSS entries, each `@import './app.css'` then sets `--color-primary` on `[data-portal]`: `styles/{admin,physio,patient,auth,booking,public}.css` | `vite.config.js` |
| Legacy Vite inputs still present | `resources/css/public-exercise-share.css`, `booking-public.css`, `resources/js/booking-public.js`, `resources/js/filament/*.js` (Blade-only pages) | `vite.config.js` |
| Portal / theme switch | `<html data-portal="admin|physio|patient" data-theme="colored|white|dark|…">`. Theme is applied before first paint by `resources/views/spa/partials/{physio,patient}-theme-bootstrap.blade.php` and read by `lib/theme/useTheme.ts` | |
| Real-time | `laravel-echo` + `pusher-js` | `lib/realtime/` |
| CSP | `style-src` includes `'unsafe-inline'`, so Radix's scroll-lock `<style>` injection is allowed | `app/Http/Middleware/ApplyContentSecurityPolicy.php:122` |

### 1.2 Language and tooling

| Item | Finding |
|---|---|
| Language | TypeScript **7.0.2** (the native compiler), `strict`, `noUnusedLocals`, `moduleResolution: bundler`, `jsx: react-jsx`. 224 `.ts/.tsx` files under `resources/js/spa`. |
| Path aliases | **None.** `tsconfig.json` has no `paths`, `vite.config.js` has no `resolve.alias`, and every import is relative (`../../components/ui/Button`). Note: `laravel-vite-plugin` adds a default `@ → /resources/js` alias. That points at the wrong folder for the SPA (see Phase 0). |
| ESLint / Prettier | **None.** There is no config file and neither is in `package.json`. Conventions are enforced by Pest architecture tests in `tests/Unit/Architecture/` instead. |
| Class merge helper | `lib/cn.ts` (`clsx` + `tailwind-merge` 3). This is what shadcn calls `lib/utils`. |
| Checks | `npm run build`, `npm run budget` (`scripts/check-build-budget.mjs`), `scripts/ui-debt.sh`, Pest. Node is not on the host shell PATH (it runs in the container). |

### 1.3 Styling

| Item | Finding |
|---|---|
| Tailwind | **v4.1.11** through `@tailwindcss/vite`, CSS-first (no `tailwind.config.js`). `styles/app.css` does `@import 'tailwindcss'` → `tokens.css` → `chart-palette.css`. |
| Old CSS | `public/css/filament/` is **gone** (Stage 9 of plan 7). There are no SCSS, CSS modules, styled-components, or Bootstrap. |
| Remaining plain CSS | Canvas CSS next to its component: `components/calendar/fullcalendar.css` (799 lines), `components/survey/surveyjs-physio.css` (2,189), `components/pain-map/painMap.css` (237), `components/loading/page-loader.css` (156). Also `styles/physio-page-baseline.css` (114, a "temporary" Physio baseline), the `.tl-toast*` rules in `tokens.css`, and the theme bootstrap `<style>` in the two Blade partials. |
| Inline styles | 50 `style={{…}}` in `.tsx` (mostly dynamic widths and progress bars; `InlineStylesGuardTest` watches them). |
| Arbitrary color math | 39 `[color-mix(…)]` arbitrary classes (hover and tint states in `Button`, `Badge`, and others). shadcn writes these as `bg-primary/90`. |

### 1.4 Global theme

**Where:** `resources/js/spa/styles/tokens.css` (`@theme`) plus a per-portal override in each portal sheet, plus Physio theme overrides in `styles/physio.css`.

| Group | Tokens today (default value) | Consumed as |
|---|---|---|
| Color | `--color-primary` (#3e6ab3), `--color-surface` (#fff), `--color-foreground` (#0f172a), `--color-border` (#e5e7eb), `--color-muted` (#6b7280, **a text color**), `--color-success` (#639922), `--color-danger` (#dc2626), `--color-warning` (#d97706) | `bg-primary`, `text-muted` (104 uses), `bg-surface` (50), `text-foreground` (79), `border-border` (65), `text-danger`, … |
| Portal accent | Admin #3e6ab3 · Patient #0ea5e9 · Physio #1a6b9e (dark #5ba4e0) · auth/booking/public #1a6b9e | `[data-portal="…"] { --color-primary }` |
| Radius | `--radius-control` 0.6rem, `--radius-card` 0.75rem | `rounded-control` (42), `rounded-card` (21) |
| Size | `--spacing-control` 2.5rem (**40px control height**) | `h-control`, `size-control` |
| Type | `--font-sans` Manrope; `--text-control` 0.875rem; `--text-label` 0.78rem; `--text-error` 0.73rem | `text-control` (89), `text-label` (42) |
| Shadow | `--shadow-control`, `--shadow-card`, `--shadow-overlay`, `--shadow-focus` (3px ring, primary at 12%) | `shadow-card`, `shadow-focus` (18) |
| Sidebar | `--sidebar`, `--sidebar-foreground`, `--sidebar-border` (already shadcn names), `--tl-panel-frame-gradient`, `--tl-panel-sidebar-bg` | Physio shell |
| Charts | ~40 `--chart-*` named colors | `styles/chart-palette.css`, read by Chart.js through `lib/theme/cssVar.ts` |
| Dark mode | **Attribute-based:** `html[data-theme="dark"]` swaps surface tokens, and only in `physio.css`. `app.css` declares `@custom-variant dark (&:where(.dark, .dark *))`, but nothing sets `.dark` (there are only 2 `dark:` utilities in the code). **Patient stores `colored|white|dark|system|light`, but `patient.css` defines no dark tokens.** |

A component reads tokens only through Tailwind utilities. `control.ts` holds the shared control class string. Components do not accept `className` or `style`, and `ComponentKitGuardTest` enforces that.

### 1.5 Shared components

"Files" means the number of files that import it (pages, shells, and other components). The current props are the allowed props from `6-design-system-plan.md`, as implemented.

| Component | Path | Main props | Files |
|---|---|---|---|
| Button | `components/ui/Button.tsx` | `variant` primary/secondary/danger/ghost, `size` sm/md, `iconOnly`, `busy`, `busyLabel`, `icon` | 79 |
| Page | `components/ui/Page.tsx` | children | 55 |
| Input | `components/form/Input.tsx` | native input + `invalid` (forwardRef) | 55 |
| PageHeader | `components/ui/PageHeader.tsx` | `title`, `heading`, `subtitle`, `leading`, `meta`, `actions`, `breadcrumb` | 48 |
| EmptyState | `components/ui/EmptyState.tsx` | `title`, `description`, `size`, `icon` (component), `iconSlot`, `action(s)` | 47 |
| Badge | `components/ui/Badge.tsx` | `tone` neutral/success/warning/danger | 41 |
| Field | `components/form/Field.tsx` | `id`, `label`, `required`, `hint`, `error`, `full` | 37 |
| ConfirmModal | `components/modal/ConfirmModal.tsx` | `open`, `onClose`, `onConfirm`, `variant` confirm/danger/alert/celebration, `busy`, `locked`, `teleport`, labels | 36 |
| FormModal | `components/modal/FormModal.tsx` | `open`, `onClose`, `onSubmit`, `busy`, `locked`, `beforeClose`, `dirtyKey`, `size` md/wide/narrow, `teleport`, `titleHelp`, `headerTrailing` | 35 |
| Card | `components/ui/Card.tsx` | `title`, `subtitle`, `actions`, children | 34 |
| Select | `components/form/Select.tsx` | **native** `<select>` + `invalid` | 31 |
| DataTable | `components/ui/DataTable.tsx` | `columns` (`hideBelow`), `rows`, `loading`, `empty`, `onRowClick`, `pagination`, `rowProps`, `emphasized` | 27 |
| Toolbar | `components/ui/Toolbar.tsx` | `search`, `filters`, `actions` | 26 |
| DescriptionList | `components/ui/DescriptionList.tsx` | `items`, `columns` | 21 |
| SearchInput | `components/form/SearchInput.tsx` | `value`, `placeholder`, `onChange`, `onSubmit` | 21 |
| FilterSelect / FilterChips | `components/form/FilterSelect.tsx` | `value`, `options`, `onChange`, `label` (native select / chip row) | 21 |
| Pagination | `components/ui/Pagination.tsx` | `variant` numbered/footer, `currentPage`, `lastPage`, `onPage`, cursor props | 20 |
| Textarea | `components/form/Textarea.tsx` | native + `invalid`, `rows` 3/6 | 20 |
| Checkbox | `components/form/Checkbox.tsx` | native checkbox + `label` | 20 |
| SettingsSection | `components/ui/SettingsSection.tsx` | `title`, `description`, children | 17 |
| Avatar | `components/ui/Avatar.tsx` | `src`, `alt`, `fallback`, `shape` | 17 |
| Alert | `components/ui/Alert.tsx` | `tone`, `title` | 17 |
| StatCard (+ StatGrid) | `components/ui/StatCard.tsx` | `label`, `value`, `delta`, `tone`, `icon`, `loading` | 16 |
| Stack / Grid / Cluster | `components/ui/layout.tsx` | `gap` 2/3/4/6 | 13 |
| PhoneCountryInput | `components/form/PhoneCountryInput.tsx` | `value`, `onChange`, `invalid`, … (country picker + number) | 12 |
| List / ListRow | `components/ui/List.tsx` | `leading`, `title`, `meta`, `trailing`, `unread`, `onClick` | 10 |
| Switch | `components/form/Switch.tsx` | `checked`, `onChange(bool)`, `label` | 9 |
| PeriodPicker | `components/form/PeriodPicker.tsx` | `value`, `options`, `onChange`, `custom` | 9 |
| DetailHeader | `components/ui/DetailHeader.tsx` | `avatar`, `title`, `meta`, `badges`, `actions` | 9 |
| SectionOverlay | `components/loading/SectionOverlay.tsx` | `variant` spinner/pulse/skeleton/text | 9 |
| SegmentedControl | `components/ui/SegmentedControl.tsx` | `value`, `options`, `onChange` | 7 |
| FormFieldError | `components/form/FormFieldError.tsx` | error text | 7 |
| Tabs | `components/ui/Tabs.tsx` | `tabs`, `value`, `onChange` | 6 |
| ChartCard / ChartJs | `components/ui/ChartCard.tsx`, `components/charts/ChartJs.tsx` | `title`, `actions` / Chart.js config | 6 / 6 |
| DropdownMenu | `components/ui/DropdownMenu.tsx` | `trigger`, `align`, render-prop children | 5 |
| RadioGroup | `components/form/RadioGroup.tsx` | `name`, `value`, `options`, `onChange` | 5 |
| Drawer | `components/ui/Drawer.tsx` | `open`, `title`, `onClose` (side panel) | 4 |
| BrandMark | `components/loading/BrandMark.tsx` | `size` (logo image) | 4 |
| SearchableSelect, NationalitySelect, FlagSearchableSelect, TimezoneSelect, PracticeTimezoneInput | `components/form/*` | searchable list with flags / timezones | 3 / 3 / 2 / 2 / 1 |
| PricingCard, MediaCard, FileList, Breadcrumb | `components/ui/*` | | 3 each |
| Tooltip, Skeleton, Separator, Collapsible, Label, Toaster (+ `lib/toast` `toast()`, 235 calls) | `components/ui/*`, `components/toast/Toaster.tsx` | | 2 each |
| Popover, InfoTip, Table, Timeline, TruncatedNotes, UploadZone, CharLimitHint, UploadProgress, TableOverlay, Stat*Skeleton, HeartbeatLoader, LogoLoader, ContentLoader, DatePicker (native `type=date`), Calendar (FullCalendar), PainMapImage, 3 settings/devices confirm modals, DraftRestoredNote | various | | 1 each |
| **Unused:** `ui/AnimatedCover.tsx`, `form/Form.tsx`, `icons/PhysioIcon.tsx` (no caller outside `icons/`) | | | 0 |

### 1.6 Existing UI libraries

| Library | Kind | Where |
|---|---|---|
| (none) | No component kit (MUI, Ant, Bootstrap, Headless UI, Radix) is installed | — |
| `@heroicons/react` 2.2.0 | Icons | only `components/icons/` (enforced by `SpaIconImportGuardTest`) |
| `@fullcalendar/*` 6 | Calendar canvas | `components/calendar/Calendar.tsx` → `pages/physio/AppointmentsPage.tsx` |
| `chart.js` 4.4.1 | Charts | `components/charts/ChartJs.tsx` + `pages/admin/Analytics.tsx` (direct). Used by Admin Analytics, AiUsage, Physio Analysis, IncomeStatement, Patient CaseDetail |
| `survey-core` / `survey-react-ui` 3.0.2 | Forms canvas | `components/survey/SurveyForm.tsx` → Physio `TemplateEditorPage`, Physio `patients/CaseDetailPage` |
| `react-hook-form` + `zod` | Forms | `register(` appears only once in pages. Most forms are controlled state, which makes Radix controls easier to adopt. |

The kit itself started as a port of the old Blade "laralcn" components, which were shadcn copies built on Alpine. That is why the APIs already look like shadcn's.

### 1.7 Icons

| Source | Count | Notes |
|---|---|---|
| `@heroicons/react/24/outline` via `components/icons` | 63 files import it; **77 distinct icons** used directly (top: Plus 14 files, Trash 11, CalendarDays 10, Users 9, PencilSquare 9, Eye 8, MagnifyingGlass 7, CheckCircle 7, ArrowDownTray 7) | `components/icons/index.ts` does `export * from '@heroicons/react/24/outline'` |
| Heroicons solid | 2 (`MapPinSolidIcon`, `BookmarkSolidIcon`) | aliased in `index.ts` |
| **Runtime names** | Shell nav from the backend sends `heroicon-o-*` names (`app/Core/Spa/SpaShellBuilder.php:277-335`, 37 items, 26 distinct names) → `shells/shared/NavIcon.tsx` → `resolveIcon()` over an explicit 82-entry map (`components/icons/registry.ts`). `pages/physio/Templates.tsx:149` switches on `template.icon` from the DB (`'chart-bar'`). `pages/public/ErrorPage.tsx` passes `page.icon` into `EmptyState`. | Good: already an explicit map, not `import *` |
| Inline `<svg>` in `.tsx` | 8 | ✕ close in `FormModal.tsx:145` + `ConfirmModal.tsx:110`; chevron in `SidebarNavGroups.tsx:55` + `HeaderBreadcrumb.tsx:75`; info in `InfoTip.tsx:32`; check/✕ in `pages/physio/Subscription.tsx:421`; panel glyph `shells/shared/SidebarTabIcon.tsx`; heartbeat trace `HeartbeatLoader.tsx` |
| Image files | Logos `Images/Logo-dashboards.svg` / `.webp` (BrandMark, AuthLayout, BookingLayout, ExerciseSharePage), `Images/icon.png` + `Images/white icon.png` (sidebar brand icon from `SpaShellBuilder`), `/loadingspinner.png` (LogoLoader), `Images/pain_image.png` (body diagram), country flags (data) | Brand and domain images, not icons |
| Emoji | 🎉 in the `celebration` ConfirmModal variant | |
| Icon fonts | none | |
| Backend SVG | `app/Core/Spa/HeroiconSvg.php` emits raw Heroicon SVG. It is used in `SpaShellBuilder.php:173` (`icon_svg`, which **no SPA file reads**) and in two Blade components (`system-activity-*`) | Candidate for deletion |

**Custom / brand icons that no library has:** the **HeartbeatLoader trace** (a brand animation on a 632×56 viewBox, not an icon; it stays a component) and the **TheraLink logo mark** (an image; it stays an image). `SidebarTabIcon` looks custom but matches Lucide `PanelLeft`. Everything else has a Lucide equivalent (section 2.4).

### 1.8 Things that will conflict with shadcn / Tailwind

| # | Conflict | Where | Impact |
|---|---|---|---|
| C1 | **`muted` means different things.** Here `--color-muted` is grey **text** (104 × `text-muted`). In shadcn, `muted` is a **background** and `muted-foreground` is the text. | `tokens.css`, everywhere | Adding shadcn's `--muted` without renaming first turns all secondary text into near-white. Rename first. |
| C2 | `surface` vs `background` / `card` / `popover`; `danger` vs `destructive` | `tokens.css`, 50 + 14 uses | Needs aliases, then a rename |
| C3 | No `*-foreground` tokens. Text on primary is hard-coded `text-white` (11 uses) | Button, Tooltip, … | Add `--primary-foreground`. See the contrast problem in Risks. |
| C4 | **Folder name clash.** `components/ui/` already holds the app kit (`Button.tsx`, `Card.tsx`, …). shadcn writes `components/ui/button.tsx`, `card.tsx`. On a case-insensitive file system (macOS, Windows checkouts), `Button.tsx` and `button.tsx` are the same file. | `components/ui/` | Move the kit out **before** the first `shadcn add` |
| C5 | Dark mode is `[data-theme=dark]`, but the Tailwind `dark:` variant is bound to `.dark`, which nothing sets | `styles/app.css` | shadcn's built-in `dark:` classes would never apply. Rebind the variant. |
| C6 | The Physio "colored" theme **remaps `--color-primary`, `--color-foreground`, … inside `[data-shell-sidebar]`** | `styles/physio.css` | Once utilities read `--primary` (`@theme inline`), the remap has to target the new names in the same commit. Radix portals render in `<body>`, outside the sidebar, so a sidebar dropdown will not inherit the remap (probably what you want, but check it). |
| C7 | The **no-`className` guard** (`ComponentKitGuardTest`) fails every shadcn file, because they all take `className` | `tests/Unit/Architecture/` | Scope the guard: `ui/` may take `className`, `common/` may not |
| C8 | Path-specific guards: `SpaIconImportGuardTest`, `DesignSystemContractGuardTest`, `DesignSystemImportGuardTest`, `DesignSystemTokenGuardTest`, `EmptyStateComponentGuardTest`, `UiDebtGuardTest`, `PortalTokenGuardTest` | same | Paths and rules change with the folder move |
| C9 | Size defaults: shadcn `h-9` (36px) controls, `rounded-md`, Card `rounded-xl py-6 gap-6`; Lucide stroke 2. The app uses 40px, 0.6rem, 0.75rem cards, and 1.5 strokes. | — | Visible change unless tuned once in `ui/` |
| C10 | `!important` theme rules in the Blade bootstrap `<style>` (`[data-shell]`, `[data-shell-sidebar]`, `html, body` background) | `resources/views/spa/partials/physio-theme-bootstrap.blade.php:38-70` | They beat any Tailwind class on those elements. Keep them on the shell only. |
| C11 | `physio-page-baseline.css` styles bare `article:not([class])`, `[role=listitem]:not([class])`, and `nav[aria-label="Patient record…"]` | `styles/physio-page-baseline.css` | Safe for shadcn components (they always have classes), but it is leftover debt. Delete it when those pages use `Card` / `Item`. |
| C12 | z-index: toast host `z-80`, the kit's dropdowns and popovers `z-50`; Radix content defaults to `z-50` | `tokens.css` | Toasts over dialogs work. Check that dropdowns inside dialogs stack correctly. |
| C13 | `laravel-vite-plugin` default alias `@ → resources/js` | Vite | `@/components/...` would resolve to the wrong folder unless it is overridden |

---

## Step 2 — The plan

### 2.1 Target folder structure

```
resources/js/spa/
  components/
    ui/                      ← shadcn primitives only (kebab-case, generated). Rarely edited.
      button.tsx  input.tsx  textarea.tsx  label.tsx  field.tsx  badge.tsx  card.tsx  alert.tsx
      avatar.tsx  separator.tsx  skeleton.tsx  empty.tsx  spinner.tsx  item.tsx  progress.tsx
      checkbox.tsx  switch.tsx  radio-group.tsx  native-select.tsx  toggle-group.tsx  input-group.tsx
      tooltip.tsx  popover.tsx  dropdown-menu.tsx  sheet.tsx  dialog.tsx  alert-dialog.tsx  sonner.tsx
      table.tsx  pagination.tsx  tabs.tsx  collapsible.tsx  breadcrumb.tsx  command.tsx  (sidebar.tsx)
    common/                  ← the app kit (today's components), PascalCase. No className/style props.
      Button.tsx  Input.tsx  Field.tsx  Select.tsx  Checkbox.tsx  …          (from components/ui + form)
      modal/      FormModal.tsx  ConfirmModal.tsx  SettingsSaveConfirmModal.tsx  …
      loading/    SectionOverlay.tsx  HeartbeatLoader.tsx  BrandMark.tsx  page-loader.css  …
      layout/     Page.tsx  PageHeader.tsx  Stack/Grid/Cluster (layout.tsx)  Toolbar.tsx  DetailHeader.tsx
      icons/      Icon.tsx  index.ts (curated lucide re-exports)  registry.ts (runtime map)  custom/*.tsx
      canvas/     calendar/  charts/  survey/  pain-map/       (domain canvases + their CSS)
      Toaster.tsx (sonner host) + lib/toast keeps the toast() facade
  lib/cn.ts                  ← shadcn "utils" alias points here
  pages/**, shells/**        ← import from @/components/common/** only
```

Rules:

- `pages/**` and `shells/**` import from `@/components/common/**` and never from `@/components/ui/**` or `lucide-react`. Only `common/**` imports `ui/**`. Only `common/icons/**` imports `lucide-react`.
- Do **not** add an `index.ts` barrel for all of `common/`. A barrel would pull the canvases and their CSS side effects into the main chunk. Pages import one file at a time (`@/components/common/Button`).
- `common/` components keep today's props, so pages do not change, except where a table below says so.

### 2.2 Theme mapping

Follow the Tailwind v4 shadcn layout: raw variables on `:root` / `[data-portal]` / `[data-theme]`, then `@theme inline { --color-x: var(--x) }`. **Keep hex.** OKLCH conversion is optional, because Tailwind v4 opacity modifiers (`bg-primary/90`) work on hex through `color-mix`. During the move, the old names stay as aliases (`--color-surface: var(--background)`, …) so nothing changes on screen.

| shadcn variable | Today's source | Light (default / Admin) | Physio dark | Clean map? |
|---|---|---|---|---|
| `--background` | `--color-surface` | #ffffff | #0f172a | ✅ |
| `--foreground` | `--color-foreground` | #0f172a | #f8fafc | ✅ |
| `--card` / `--card-foreground` | `--color-surface` / `--color-foreground` | #ffffff / #0f172a | #0f172a / #f8fafc | ✅ (same as background today; Physio dark cards might want #111827) |
| `--popover` / `--popover-foreground` | `--color-surface` / `--color-foreground` | #ffffff / #0f172a | #0f172a / #f8fafc | ✅ |
| `--primary` | `--color-primary` per `[data-portal]` | Admin #3e6ab3 · Patient #0ea5e9 · Physio #1a6b9e · auth/booking/public #1a6b9e | #5ba4e0 | ✅ |
| `--primary-foreground` | **none** (`text-white` hard-coded) | #ffffff | **#0f172a recommended** (white on #5ba4e0 is 2.7:1) | ⚠️ New. Patient #0ea5e9 + white is **2.8:1**, which fails WCAG AA (open question Q6) |
| `--secondary` / `--secondary-foreground` | **none.** Secondary button = surface + border + 12% muted hover | #f3f4f6 / #0f172a (derived) | #1e293b / #f8fafc | ⚠️ Derived. The current "secondary" button is really shadcn `outline`. |
| `--muted` | **none** (the app's `muted` is text) | #f3f4f6 | #1e293b | ⚠️ New background token |
| `--muted-foreground` | `--color-muted` | #6b7280 | #94a3b8 | ⚠️ **Rename `text-muted` → `text-muted-foreground` (104 uses) before adding `--muted`** |
| `--accent` / `--accent-foreground` | none. The ghost / menu hover is `color-mix(muted 12%, transparent)` | #f3f4f6 / #0f172a | #1e293b / #f8fafc | ⚠️ Derived |
| `--destructive` | `--color-danger` | #dc2626 | #dc2626 (no dark value today) | ✅ Keep `--color-danger` as an alias; then rename `danger` → `destructive` in classes (14 uses) |
| `--border` | `--color-border` | #e5e7eb | rgba(148,163,184,.15) | ✅ |
| `--input` | `--color-border` (same today) | #e5e7eb | rgba(148,163,184,.15) | ✅ |
| `--ring` | `--color-primary` (`--shadow-focus` = 3px primary at 12%) | var(--primary) | var(--primary) | ⚠️ shadcn draws `ring-[3px] ring-ring/50`, which is stronger than 12%. Set the opacity in `ui/` to match, or accept the stronger ring. |
| `--radius` | `--radius-control` 0.6rem, `--radius-card` 0.75rem | **0.75rem** → `rounded-md` = 0.625rem (≈ control), `rounded-lg` = 0.75rem (card) | same | ⚠️ shadcn Card uses `rounded-xl` (1rem). Change it to `rounded-lg` in `ui/card.tsx`. Keep `--radius-control: var(--radius-md)` and `--radius-card: var(--radius-lg)` as aliases. |
| `--chart-1…5` | `chart-palette.css` | 1 = `--chart-panel-primary`, 2 = `--chart-panel-success`, 3 = `--chart-amber`, 4 = `--chart-slate`, 5 = `--chart-danger` | same | ✅ Add them as aliases. Chart.js keeps reading its named `--chart-*`. |
| `--sidebar`, `--sidebar-foreground`, `--sidebar-border` | already exist (`physio.css`) | #fff / #0f172a / #e5e7eb; colored #2080be / #fff / rgba(255,255,255,.18) | #111827 / #f8fafc / rgba(255,255,255,.08) | ✅ |
| `--sidebar-primary`, `-primary-foreground`, `--sidebar-accent`, `-accent-foreground`, `--sidebar-ring` | none (hard-coded active nav in `physio.css`) | colored: accent #ffffff / accent-fg #1a6b9e | dark: #1e293b / #f8fafc | ⚠️ New. Only needed if the shell moves to shadcn `sidebar`. |

**Tokens that stay app-only** (they have no shadcn equivalent; keep them as extensions with the same `@theme inline` pattern):

| Token | Why it stays |
|---|---|
| `--success` (#639922), `--warning` (#d97706), plus new `-foreground`s | shadcn has no success or warning. Add `success` / `warning` variants to `ui/badge.tsx` and `ui/alert.tsx`. |
| `--text-label` 0.78rem, `--text-error` 0.73rem | Not standard Tailwind steps. `--text-control` = `text-sm`, so drop it. |
| `--shadow-card`, `--shadow-overlay` | shadcn uses `shadow-sm` / `shadow-md` / `shadow-lg`. Keep or map them; the values are close. |
| `--tl-panel-frame-gradient`, `--tl-panel-sidebar-bg` | The Physio colored theme gradient |
| `--chart-*` (named) | The Chart.js palette |

**Dark mode:** change `app.css` to `@custom-variant dark (&:where([data-theme=dark], [data-theme=dark] *));`. Put the dark values on `[data-portal="physio"][data-theme="dark"]` (as today) and **add a Patient dark block** (open question Q5). Patient "system" is already resolved to `dark` or `white` by the bootstrap script.

### 2.3 Component mapping

Effort: **L** = less than half a day, pages unchanged. **M** = about 1 day, or a few call sites change. **H** = several days or behavior risk.

| Current (`common/` name) | Files | Built on (shadcn) | Effort | Notes |
|---|---|---|---|---|
| Button | 79 | `button` + `spinner` | L | primary→`default`, secondary→`outline`, danger→`destructive`, ghost→`ghost`; `iconOnly`→`size="icon"`. Keep shadcn's `h-9` (Q1). `size="sm"` → shadcn `sm`. |
| Input | 55 | `input` | L | `invalid` → `aria-invalid` (shadcn already styles it) |
| Textarea | 20 | `textarea` | L | Keep `rows` 3/6 |
| Field, Label, FormFieldError, CharLimitHint | 37 / 2 / 7 / 1 | `field` (`Field`, `FieldLabel`, `FieldDescription`, `FieldError`) + `label` | L | Same props; `aria-describedby` wiring stays in `Field` |
| Badge | 41 | `badge` | L | Add `success` and `warning` variants |
| Alert | 17 | `alert` | L | Add `success` and `warning` variants |
| Card | 34 | `card` | L | `title`/`subtitle`/`actions` → `CardHeader`/`CardTitle`/`CardDescription`/`CardFooter`. Tune the padding. |
| EmptyState | 47 | `empty` | L | `EmptyStateComponentGuardTest` rules (no CTA while filtered) stay in `common/` |
| Avatar | 17 | `avatar` | L | `shape="rounded"` → a class in the wrapper |
| Separator, Skeleton, StatCardSkeleton, StatGridSkeleton | 2 / 2 / 1 / 1 | `separator`, `skeleton` | L | |
| Switch | 9 | `switch` | L | Already `onChange(bool)` → `onCheckedChange` |
| RadioGroup | 5 | `radio-group` | L | |
| Checkbox | 20 | `checkbox` | M | Radix is a `<button>`, not an `<input>`, so `onChange(event)` becomes `onCheckedChange(bool)`. Check the 20 call sites. Only 1 `register(` call in pages. |
| Select | 31 | **`native-select`** (decided, Q3) | L | Keeps the `onChange(event)` signature and the native mobile pickers. No call-site change. |
| FilterSelect / FilterChips | 21 | `native-select` / `toggle-group` | L | |
| SegmentedControl, PeriodPicker | 7 / 9 | `toggle-group` (type single) | L | |
| SearchInput | 21 | `input-group` + `Search` icon | L | |
| DatePicker | 1 | keep native `type=date` on `input` | L | shadcn date picker = `calendar` (react-day-picker) + `popover`. Heavy; only if Q4 asks for it. |
| Tooltip | 2 | `tooltip` | L | Needs `<TooltipProvider>` once per shell |
| Popover, InfoTip | 1 / 1 | `popover` | L | InfoTip = Popover + `Info` icon |
| DropdownMenu | 5 | `dropdown-menu` | M | The render-prop `children(close)` API → `DropdownMenuItem onSelect`. Changes 5 call sites. |
| Drawer | 4 | `sheet` (side) | M | shadcn `drawer` is the vaul bottom sheet; use `sheet` here |
| ConfirmModal (+ Settings/Devices confirm modals, DraftRestoredNote) | 36 (+4) | `alert-dialog` | M | `variant` alert/celebration = icon in the header (`Ban`, `PartyPopper`). `locked` → block `onOpenChange(false)`. |
| **FormModal** | 35 | `dialog` | **H** | Rebuild `dirtyKey` (unsaved-changes guard), `beforeClose`, `locked` (block Esc, overlay click, and ×) through `onOpenChange`, `onEscapeKeyDown`, `onInteractOutside`. `teleport` goes away (Radix always portals). `size` → max-width. Replaces `lib/overlay.ts` `useFocusTrap`. |
| Toaster + `toast()` | 2 (+235 calls) | `sonner` | M | Keep the `lib/toast` `toast({tone,title,description})` facade so the 235 call sites don't change. Delete `.tl-toast*` from `tokens.css`. |
| Table | 1 | `table` | L | |
| DataTable | 27 | `table` (+ optionally `@tanstack/react-table`) | M | Keep today's API. Add TanStack only if sorting or column visibility is needed later. |
| Pagination | 20 | `pagination` | M | shadcn's version is link-based. The wrapper renders `PaginationLink` as a `<button>` calling `onPage`. Keep both variants. |
| Tabs | 6 | `tabs` | L | The Physio patient-record tabs are route links (`nav[aria-label="Patient record"]`), not Tabs. Keep them as `NavLink` styled like tabs. |
| Collapsible | 2 | `collapsible` | L | Keep `persistKey` (localStorage) in the wrapper |
| Breadcrumb (+ shell `HeaderBreadcrumb`) | 3 | `breadcrumb` | L | |
| List / ListRow | 10 | `item` | L | |
| UploadProgress | 1 | `progress` | L | |
| SearchableSelect, NationalitySelect, FlagSearchableSelect, TimezoneSelect, PracticeTimezoneInput | 3 / 3 / 2 / 2 / 1 | Combobox = `popover` + `command` (cmdk) | H | One generic `Combobox` in `common/`, and the 5 become thin presets. Flags stay images. |
| PhoneCountryInput | 12 | `input-group` + the Combobox above | H | Stays a custom composite; E.164 logic unchanged |
| **Stay custom** (Tailwind only, no shadcn equivalent): Page, PageHeader, Stack/Grid/Cluster, Toolbar, DetailHeader, DescriptionList, SettingsSection, StatCard/StatGrid, ChartCard, PricingCard, MediaCard, Timeline, FileList, UploadZone, TruncatedNotes, SectionOverlay, TableOverlay, HeartbeatLoader, LogoLoader, BrandMark, CssGate, ContentLoader | — | (compose `card`, `badge`, `avatar`, `skeleton` inside) | L | Move only. Swap inner markup for `ui/` parts where it fits. |
| **Domain canvases, stay as they are:** Calendar (FullCalendar), ChartJs (Chart.js; do **not** switch to shadcn `chart`, which is Recharts), SurveyForm / SurveyCreator (SurveyJS), PainMapImage | — | — | — | Only the buttons, fields, and dialogs around them use `common/` |
| Shell: SidebarNavGroups, SidebarAccountFooter, MobileNav, SidebarTabIcon | — | `sidebar` (optional), `sheet` for MobileNav | H | Last and optional (open question Q7) |
| **Delete:** AnimatedCover, Form, PhysioIcon (0 callers) | 0 | — | L | |

### 2.4 Icon plan

**Wrapper:** `components/common/icons/Icon.tsx`

```tsx
import type { LucideIcon, LucideProps } from 'lucide-react';

export type IconSize = 'sm' | 'md' | 'lg';
const SIZE: Record<IconSize, string> = { sm: 'size-4', md: 'size-5', lg: 'size-8' }; // same as today's UiIcon

type IconProps = Omit<LucideProps, 'className' | 'style' | 'size' | 'ref'> & {
  icon: LucideIcon;           // a named import, never a string
  size?: IconSize;
  label?: string;             // set → role="img" + aria-label; unset → aria-hidden
};

export function Icon({ icon: Glyph, size = 'md', label, ...rest }: IconProps) {
  return (
    <Glyph                    // Lucide default stroke (2), decided in Q2
      aria-hidden={label ? undefined : true}
      aria-label={label}
      role={label ? 'img' : undefined}
      className={`shrink-0 ${SIZE[size]}`}
      {...rest}
    />
  );
}
```

Color always comes from `currentColor` (Lucide's default), so an icon takes the text color of its parent. `ui/` shadcn components already size icons with `[&_svg]:size-4`, so icons passed into Button, Badge, or DropdownMenuItem need no wrapper.

**`common/icons/index.ts`** re-exports **by name** only the icons the app uses (`export { Plus, Trash2, … } from 'lucide-react'`), never `export *`. `SpaIconImportGuardTest` becomes "only `common/icons/**` imports `lucide-react`", and it also fails on `import * as`.

**Runtime names** (`NavIcon`, `Templates.tsx`, `ErrorPage`): `common/icons/registry.ts` keeps an explicit `Record<string, LucideIcon>` plus `resolveIcon(name)` with a fallback (`CircleHelp`) and a dev warning, the same shape as today. For the first pass, the keys stay the Heroicons names (`heroicon-o-bell`, `bell`), so the backend (`SpaShellBuilder.php`) does not change. Moving to app keys (`nav.dashboard`) is open question Q9.

**Mapping: every Heroicon in use → Lucide** (SPA imports ∪ `registry.ts` ∪ shell payload). ⚠ = close but not identical; check visually.

| Heroicon | Lucide | | Heroicon | Lucide |
|---|---|---|---|---|
| Plus | `Plus` | | ArrowRightOnRectangle | `LogOut` (check: sign-out) |
| Trash | `Trash2` | | WrenchScrewdriver | `Wrench` ⚠ |
| CalendarDays | `CalendarDays` | | Trophy | `Trophy` |
| Calendar | `Calendar` | | TableCells | `Table` |
| Users | `Users` | | Signal | `Signal` |
| UserGroup | `UsersRound` ⚠ | | Share | `Share2` |
| UserCircle | `CircleUser` | | ReceiptPercent | `ReceiptText` ⚠ |
| User / UserPlus / UserMinus | `User` / `UserPlus` / `UserMinus` | | QuestionMarkCircle | `CircleHelp` |
| PencilSquare | `SquarePen` | | PlayCircle | `CirclePlay` |
| Pencil | `Pencil` | | PhoneArrowUpRight | `PhoneOutgoing` |
| Eye / EyeSlash | `Eye` / `EyeOff` | | Phone / PhoneXMark | `Phone` / `PhoneOff` |
| MagnifyingGlass | `Search` | | PaperClip | `Paperclip` |
| CheckCircle | `CircleCheck` | | PaperAirplane | `Send` |
| Check | `Check` | | Newspaper | `Newspaper` |
| XMark | `X` | | MinusCircle | `CircleMinus` |
| XCircle | `CircleX` | | Megaphone | `Megaphone` |
| ArrowDownTray | `Download` | | MapPin / MapPin (solid) | `MapPin` / `MapPin` + `fill="currentColor"` ⚠ |
| ArrowUpTray | `Upload` | | Bookmark / Bookmark (solid) | `Bookmark` / `Bookmark` + `fill="currentColor"` |
| DocumentText | `FileText` | | Home | `House` |
| Document | `File` | | Envelope | `Mail` |
| DocumentDuplicate | `Copy` | | Cog6Tooth | `Settings` |
| DocumentChartBar | `FileChartColumn` | | Clipboard | `Clipboard` |
| ClipboardDocument | `ClipboardCopy` ⚠ | | ClipboardDocumentCheck | `ClipboardCheck` |
| ClipboardDocumentList | `ClipboardList` | | CircleStack | `Database` |
| Clock | `Clock` | | ServerStack | `Server` |
| Tag | `Tag` | | Bell / BellSlash | `Bell` / `BellOff` |
| RectangleStack | `Layers` ⚠ | | ArrowsUpDown | `ArrowUpDown` |
| Inbox / InboxStack | `Inbox` / `Inbox` ⚠ | | ArrowUpRight / ArrowRight | `ArrowUpRight` / `ArrowRight` |
| ExclamationTriangle | `TriangleAlert` | | ArrowPath | `RefreshCw` |
| ExclamationCircle | `CircleAlert` | | ArchiveBox | `Archive` |
| InformationCircle | `Info` | | AdjustmentsHorizontal | `SlidersHorizontal` |
| ChevronRight / Left / Down | `ChevronRight` / `ChevronLeft` / `ChevronDown` | | Bars3 | `Menu` |
| Banknotes | `Banknote` | | Beaker | `FlaskConical` |
| Sparkles | `Sparkles` | | Bolt | `Zap` |
| LockClosed | `Lock` | | BuildingOffice2 | `Building2` |
| Heart | `Heart` | | ChartBar | `ChartColumn` |
| Funnel | `Funnel` | | ChartBarSquare | `ChartColumnBig` ⚠ |
| ChatBubbleLeftRight | `MessagesSquare` | | ChartPie | `ChartPie` |
| QueueList | `List` ⚠ | | CpuChip | `Cpu` |
| ShieldCheck / ShieldExclamation | `ShieldCheck` / `ShieldAlert` | | CreditCard | `CreditCard` |
| NoSymbol | `Ban` | | Folder / FolderOpen | `Folder` / `FolderOpen` |
| LinkSlash | `Unlink` | | Gift | `Gift` |
| EllipsisVertical / Horizontal | `EllipsisVertical` / `Ellipsis` | | Key | `Key` |
| Photo | `Image` | | Printer | `Printer` |
| Scissors | `Scissors` | | Squares2x2 | `LayoutGrid` |
| ViewColumns | `Columns3` | | | |

**Inline SVGs → Lucide:** modal ✕ → `X`; nav and breadcrumb chevrons → `ChevronRight`; InfoTip → `Info`; Subscription feature check/✕ → `Check` / `X`; `SidebarTabIcon` → `PanelLeft` (identical shape); 🎉 → `PartyPopper`.

**Custom icons:** none need drawing for this migration. If a brand or domain glyph is needed later (logo mark, body region, pushpin variant), it goes in `common/icons/custom/<Name>.tsx` as a React SVG on a **24×24 viewBox**, `fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"`, typed as `LucideIcon`-compatible (`forwardRef<SVGSVGElement, LucideProps>`). Then it goes through `<Icon icon={…}>` like any library icon. `HeartbeatLoader` and the logo images stay components and images, not icons.

**Backend:** after the swap, delete `app/Core/Spa/HeroiconSvg.php` and the unused `icon_svg` field in `SpaShellBuilder.php:173`. Before deleting, move its 2 Blade users (`resources/views/components/ui/system-activity-*.blade.php`) to inline SVG or check whether they are dead.

### 2.5 Phased rollout

Every phase ends with the **standard check** from plan 7 (`npx tsc --noEmit`, `npm run build`, `npm run budget`, `php artisan test --compact tests/Unit/Architecture`, full Pest). That is the only verification: no screenshots, no manual walkthroughs (Q8). Where a phase lists **Must keep**, those are the behaviors the reviewer checks in the diff, and where Pest can cover them (API side, guards), add the test before the change. One phase per PR. One component per commit inside a phase.

#### Phase 0 — Setup, zero visual change ✅

| Step | Files | Risk | Verify |
|---|---|---|---|
| ✅ 0.1 Commit the uncommitted icon work first (the tree has `components/icons/` untracked and `ui/Icon.tsx` staged-deleted). | working tree | Moving files on a dirty tree mixes two changes | `git status` clean |
| ✅ 0.2 Bundle baseline: add `rollup-plugin-visualizer` (dev) to `vite.config.js` behind `ANALYZE=1` (writes `public/build/stats.html`, not served). Record the numbers in section 2.6. | `vite.config.js`, `package.json` | None | `ANALYZE=1 npm run build` |
| ✅ 0.3 Alias: `tsconfig.json` `"paths": { "@/*": ["./resources/js/spa/*"] }` (no `baseUrl`; TS 7 removed it). `vite.config.js` `resolve.alias: { '@': path.resolve(__dirname, 'resources/js/spa') }`, which overrides laravel-vite-plugin's default `@`. | 2 configs | Wrong alias silently resolves to `resources/js` (C13) | `tsc` + build. A test import `@/lib/cn` resolves. |
| ✅ 0.4 **Move the kit:** `components/{ui,form}/*` → `components/common/`, `modal/` → `common/modal/`, `loading/` → `common/loading/`, `icons/` → `common/icons/`, `toast/` → `common/`, `calendar|charts|survey|pain-map` → `common/canvas/*`. Rewrite imports to `@/components/common/...`. Pure move, no code change. | ~80 components + ~140 importing files + the 7 guard tests (C8) + `docs/.../components.md` | Big diff, merge conflicts with open branches | `tsc`, build, Pest. `git diff -M --stat` shows renames plus import lines only. |
| ✅ 0.5 **Tokens:** add the shadcn raw variables and `@theme inline` (section 2.2). Keep `--color-surface`, `--color-danger`, `--radius-control`, … as aliases. Rename `text-muted` → `text-muted-foreground` (104) in the same commit as `--muted` is added. Update the Physio sidebar remap (C6). Rebind `dark:` to `[data-theme=dark]` (C5). | `styles/tokens.css`, `app.css`, `physio.css`, ~60 `.tsx` | C1 and C6: a missed rename shows as wrong colors | `PortalTokenGuardTest` green. `grep -rn "text-muted\b" resources/js/spa` returns nothing. Every dark block defines every new token (add this check to `PortalTokenGuardTest`). |
| ✅ 0.6 `npx shadcn@latest init` with `components.json` (`style: new-york`, `tsx: true`, `rsc: false`, `tailwind.css: resources/js/spa/styles/app.css`, `tailwind.config: ""`, `iconLibrary: lucide`, aliases `components: @/components`, `ui: @/components/ui`, `utils: @/lib/cn`, `lib: @/lib`, `hooks: @/lib/hooks`). Adds `radix-ui`, `class-variance-authority`, `tw-animate-css`, `lucide-react`. **Review the CSS diff the CLI writes into `app.css` and keep only what section 2.2 says.** | `components.json`, `package.json`, `app.css` | The CLI overwrites the token block with its defaults | The `app.css` diff only adds lines; build green |
| ✅ 0.7 Guards: add `UiLayerImportGuardTest` (pages and shells must not import `components/ui/**` or `lucide-react`). Scope `ComponentKitGuardTest`'s no-`className` rule to `common/**` (C7). Retarget `SpaIconImportGuardTest` paths. | `tests/Unit/Architecture/*` | — | Architecture suite green |

#### Phase 1 — Route code-splitting (performance, independent of shadcn) ✅

| Step | Files | Risk | Verify |
|---|---|---|---|
| ✅ Convert the router's eager page imports to `lazy: async () => ({ Component: (await import(...)).X })`. Today **only 2 of ~70 routes** are lazy (`TemplateEditorPage`, `_components`). Priority: `physio/AppointmentsPage` (FullCalendar), `physio/patients/CaseDetailPage` (SurveyJS), `admin/Analytics`, `admin/AiUsage`, `physio/AnalysisPage`, `physio/IncomeStatementPage`, `patient/CaseDetailPage` (Chart.js). Then the rest of each portal, so a patient does not download Admin pages. | `router.tsx` | Loading flash on navigation. Use the existing `ContentLoader` / `SectionOverlay` as the route `HydrateFallback`. | `main-*.js` drops well below 1.50 MB. Record per-chunk sizes. Click through one route of each kind; deep-link reload works. |

#### Phase 2 — Icons ✅

| Step | Files | Risk | Verify |
|---|---|---|---|
| ✅ Build `Icon`, the curated `index.ts`, and the Lucide `registry.ts` (section 2.4). Replace Heroicons in the 63 importing files (`PlusIcon` → `Plus` …). Replace the 8 inline SVGs. Update `NavIcon` and `EmptyState`'s `icon` prop type to `LucideIcon`. Remove `@heroicons/react` and delete `PhysioIcon`. | `common/icons/*`, 63 files, `shells/shared/*`, `package.json` | Icons get heavier (stroke 2, accepted in Q2). ⚠ rows in the mapping may read differently. | `SpaIconImportGuardTest` green. A new Pest check reads every `heroicon-o-*` name in `SpaShellBuilder.php` and fails if one is missing from `registry.ts`, so no nav item falls back to `CircleHelp`. |

#### Phase 3 — Batch A: most used, simplest (L effort) ✅

Button, Input, Textarea, Field/Label/FormFieldError, Badge, Alert, Card, EmptyState, Avatar, Separator, Skeleton (+ stat skeletons), Spinner inside Button. Files: `common/*.tsx` plus the new `ui/*.tsx`; pages unchanged.
Controls move to shadcn's 36px (Q1): replace `h-control` / `size-control` (7 uses) with `h-9` / `size-9` and delete `--spacing-control` and `common/control.ts`.
**Risk:** height, radius, padding, and focus ring change (C9; the height change is intended).
**Must keep:** one focus ring style; `aria-invalid` gives the red border; error text linked by `aria-describedby`; Button `busy` disables and shows the spinner. Extend `ComponentKitGuardTest` to fail if `h-control` reappears.

#### Phase 4 — Batch B: form controls with a behavior change ✅

Checkbox (20 call sites change to `onCheckedChange`), Switch, RadioGroup, Select → `native-select`, FilterSelect / FilterChips, SegmentedControl / PeriodPicker → `toggle-group`, SearchInput → `input-group`.
**Risk:** Radix Checkbox is not a native input, so form submit, `name`, and `required` behave differently. Arrow-key behavior changes in RadioGroup and ToggleGroup.
**Verify:** Pest API tests for every form touched (add any missing one first).
**Must keep:** Space toggles, arrows move within groups (Radix gives this). Filters still update the URL query and the table.

#### Phase 5 — Overlays (highest risk) ✅

Order: Tooltip (+ `TooltipProvider` in each shell) → Popover / InfoTip → DropdownMenu (5 call sites) → Drawer → `sheet` → ConfirmModal → `alert-dialog` → FormModal → `dialog` → Toaster → `sonner` (keep the `toast()` facade). Delete `lib/overlay.ts` focus-trap and click-outside helpers once nothing uses them.
**Risk:** unsaved-changes guard (`dirtyKey`), `locked` while saving, nested dialogs (a confirm opened from a form modal), Radix `pointer-events: none` on `<body>` when a dropdown closes into a dialog, z-index (C12), focus return.
**Must keep:** for each modal type: Esc, overlay click, and × all close, and are blocked when `locked`. A dirty form asks before closing. Focus returns to the trigger. A screen reader announces the title. Toast shows above an open dialog. Mobile: the dialog fits at 390px and the keyboard does not cover the inputs.

#### Phase 6 — Data display ✅

Table / DataTable, Pagination (both variants), Tabs, Collapsible (`persistKey`), Breadcrumb (+ shell `HeaderBreadcrumb`), List → `item`, UploadProgress → `progress`.
**Risk:** DataTable `hideBelow` responsive columns; the Pagination cursor variant.
**Must keep:** on the list pages (Physio Patients, Admin Therapists, Patient Notifications as the reference): filter/page, row click, empty state, loading overlay, `hideBelow` columns on phones. Pest list endpoint tests stay green.

#### Phase 7 — Comboboxes ✅

One `common/Combobox` on `popover` + `command` (adds `cmdk`). Then SearchableSelect, NationalitySelect, FlagSearchableSelect, TimezoneSelect, PracticeTimezoneInput, and PhoneCountryInput (12 files).
**Risk:** search across ~250 countries and ~400 timezones, pinned items, flag images, E.164 output.
**Verify:** Pest phone validation tests.
**Must keep:** type to search, arrow keys and Enter select, the saved value format (E.164, timezone id, ISO code) is unchanged.

#### Phase 8 — Shell (Q7: full shadcn `sidebar`) ✅

`SidebarNavGroups`, `SidebarAccountFooter`, `Collapsible` groups → shadcn `sidebar`. `MobileNav` → `sheet`.
**Risk:** the Physio colored gradient, `!important` bootstrap rules (C10), collapsed-rail tooltips, active state on the colored rail.
**Must keep:** 3 portals × Physio 3 themes, collapsed and expanded, mobile menu, keyboard navigation. `SpaDocumentTest` stays green.

#### Phase 9 — Cleanup ✅

Remove the token aliases (`--color-surface`, `--color-danger`, `--radius-control`, `--radius-card`, `--color-muted`), rename the remaining `bg-surface` → `bg-background`/`bg-card` and `danger` → `destructive`, delete `common/control.ts`, `.tl-toast*` CSS, `physio-page-baseline.css`, `AnimatedCover`, `Form`, and `HeroiconSvg.php`. Update `6-design-system-plan.md` and `react-conversion/pages/_shared/components.md` to the new paths. Make every guard strict.
**Verify:** `grep -r "text-muted\b\|bg-surface\|--color-danger\|@heroicons" resources/js/spa` is empty. Bundle numbers are recorded against the baseline.

### 2.6 Performance safeguards

| Safeguard | How |
|---|---|
| Named icon imports only | `common/icons/index.ts` lists each icon by name. The guard fails on `import * as` from `lucide-react` and on any `lucide-react` import outside `common/icons/`. |
| Lazy routes | Phase 1. Heavy canvases (FullCalendar, Chart.js, SurveyJS) and the future `command` (cmdk) combobox load only on the routes that use them. Never import a canvas from a shell. |
| No `common/` barrel | Each file is imported directly, so the canvases' CSS side effects can't leak into `main`. |
| Visualizer | `rollup-plugin-visualizer` behind `ANALYZE=1` (Phase 0.2) |
| Budget | `scripts/check-build-budget.mjs` stays in the standard check. After Phase 1, lower `viteSingleFileBytes` to the new `main` size plus 10% so it can't creep back. |

**Result after Phase 9** (build of 2026-11-03, `npm run budget`): `main-*.js` **779.1 KB** (from 1,504.8 KB), `physio` CSS 116.0 KB, `admin` CSS 113.5 KB, `/build` total 4,659 KB. Every page is a lazy chunk (Phase 1); the shell carries the Radix overlays and sonner (Phase 5) and the shadcn sidebar (Phase 8).

**Baseline to beat** (`public/build/assets`, build of 2026-11-03 00:21):

| Asset | Bytes |
|---|---|
| `main-*.js` | 1,504,754 |
| `TemplateEditorPage-*.js` (lazy) | 1,613,851 |
| `TemplateEditorPage-*.css` | 384,306 |
| `physio-*.css` | 90,890 |
| `admin` / `patient` / `auth` / `booking` / `public` CSS | ~86,390 each |

Expected effect of shadcn itself: small. Radix parts are per-component (`radix-ui` tree-shakes); `lucide-react` named imports are ~0.3–0.5 KB per icon. The big win is Phase 1.

### 2.7 Team conventions

1. **Pages and shells import only `@/components/common/**`** (and `lib/**`). Never `@/components/ui/**`, never `lucide-react`, never `@radix-ui`/`radix-ui`. This is enforced by a guard test.
2. **`common/` components take no `className` or `style`.** If a page needs a look the component doesn't offer, add a prop or variant to the component. `ui/` files may take `className`; only `common/` passes it.
3. **Colors only from tokens.** No hex, `rgb()`, `hsl()`, or Tailwind palette colors (`text-white`, `bg-slate-50`, `text-red-600`) in `.tsx`. Use `bg-primary text-primary-foreground`, `text-muted-foreground`, `bg-destructive`, … `PortalTokenGuardTest` already blocks literals; extend it to palette classes.
4. **One icon set:** Lucide through `common/icons` and `<Icon icon={X} size="sm|md|lg" />`. Runtime names go through the `registry.ts` map. Custom glyphs follow the 24×24, `currentColor`, 2-stroke rule.
5. **Regenerate, don't fork, `ui/`.** Edits to `ui/*.tsx` are allowed only for app-wide defaults (radius, success/warning variants), and each edit carries a one-line `// app:` comment so a re-`add` can be merged.
6. **Breakpoints:** Tailwind defaults, mobile first. Layout uses `md:` (768px) and `lg:` (1024px) only. `sm:` (640px) only inside `common/` for small tweaks. No custom media queries in `.tsx`. The page layout allowlist from plan 7 §3 stays.
7. **Portals differ only by `--primary`** (plus Physio's sidebar and surface theme tokens). Each new token is defined for light and for every dark block.
8. **Heavy things are lazy:** any page that imports a canvas or `command` is a lazy route.
9. **New UI need → check shadcn first,** then compose in `common/`. A page never builds its own dialog, menu, or popover.

---

## Risks

| Risk | Mitigation |
|---|---|
| Token rename misses (C1/C2) give wrong text colors in one theme | Do the rename and the new token in one commit; screenshot every portal × theme in Phase 0 |
| FormModal behavior regressions (unsaved guard, lock, nested confirm) | Phase 5 alone, with a written checklist per behavior; FormModal is the last component in that phase |
| Size change (40→36px controls, stroke 1.5→2) is visible everywhere | Accepted (Q1, Q2). It lands in Phase 2 (icons) and Phase 3 (controls), so users see it twice, not on every component commit. |
| The Phase 0 move collides with open branches | Land it on a quiet day; it is a mechanical commit easy to replay with a codemod |
| shadcn component availability: `field`, `empty`, `item`, `spinner`, `input-group`, `native-select` are the newer registry items | ✅ Confirmed in Phase 0.6: all six exist in the registry. (Was: confirm with the installed CLI; if one is missing, build the same parts in `common/` on plain Tailwind.) |
| No screenshots (Q8): a visual regression can only be caught by people using the app | Small commits (one component each), the "Must keep" lists in review, and the guard tests that block raw colors and `className` on pages |
| Patient dark/system theme: stored and applied by the bootstrap script, but the SPA has no Patient dark tokens | ✅ Q5 decided: `patient.css` has a `[data-theme="dark"]` block with Physio dark's surfaces and the `#0a7cbc` accent. |
| Contrast: white text on Patient `#0ea5e9` (2.8:1) and Physio dark `#5ba4e0` (2.7:1) fails WCAG AA; `--primary-foreground` makes this explicit | ✅ Q6 decided: deeper accents with white text (`#0369a1`, `#2a7ac0`, Patient dark `#0a7cbc`), guarded by a WCAG ratio test. |

## Open questions (all answered 2026-11-03)

1. ✅ **Control height:** shadcn's 36px.
2. ✅ **Icon stroke:** Lucide default 2.
3. ✅ **Select:** shadcn `native-select`.
4. ✅ **Date picker:** shadcn calendar (see Decisions, Q4).
5. ✅ **Patient dark mode:** defined (see Decisions, Q5).
6. ✅ **Primary text contrast:** darker accents, white text (see Decisions, Q6).
7. ✅ **Shell:** shadcn `sidebar`, fully (Phase 8).
8. ✅ **Visual verification:** no screenshots. Automated standard check only.
9. ✅ **Nav icon names:** keep the `heroicon-o-*` → Lucide mapping.
10. ✅ **Uncommitted icon work** (committed before Phase 0 started) on `work/from-play`: commit it as is before Phase 0, or fold it into Phase 2?
11. ✅ **Mobile modals:** keep the centered dialog.
12. ✅ **ESLint/Prettier:** no; Pest guards only.
