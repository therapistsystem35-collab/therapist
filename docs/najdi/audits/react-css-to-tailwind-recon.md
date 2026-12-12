# React SPA: plain CSS to Tailwind, full recon (Phase 1)

Date: 2026-11-28 · Branch: `work/from-play` @ `ac43b6520` · Mode: read-only recon. Nothing was converted.

Files in this recon:

- This report.
- Per-selector tables (section D), one appendix per area in [react-css-to-tailwind-recon/](react-css-to-tailwind-recon/):
  [D1 shared foundation](react-css-to-tailwind-recon/D1-shared-foundation.md) ·
  [D2 Physio skins, canvases, loaders](react-css-to-tailwind-recon/D2-physio-skins-and-canvas.md) ·
  [D3 Patient](react-css-to-tailwind-recon/D3-patient.md) ·
  [D4 Auth and Booking](react-css-to-tailwind-recon/D4-auth-booking.md) ·
  [D5 Site](react-css-to-tailwind-recon/D5-site.md) ·
  [D6 Print](react-css-to-tailwind-recon/D6-print.md).
- Screenshot sample (section F4): `react-css-to-tailwind-recon/screens/` (40 PNGs + `report.json`). The folder is excluded locally through `.git/info/exclude`, so the images cannot be committed by accident. `.gitignore` was not touched.

---

## 0. Summary

1. **The rule, as written, does not say "React styling must be Tailwind, not CSS".** No line in `.cursor/rules/theralink.mdc` (the only always-applied rule file; there is no `CLAUDE.md`, `AGENTS.md` or `.cursorrules` in the repo) bans CSS files. What it does say:
   - pages may style nothing (layout classes only),
   - the kit takes no `className` or `style`,
   - colours come only from tokens,
   - no `style=` in pages,
   - breakpoints are Tailwind defaults.

   It also **requires** plain CSS for the public site: L118 says the site "uses production's class names in `spa/styles/site/<page>.css`". On `main` the rule was "Tailwind utilities + scoped CSS in `public/css/filament/`". The first React version of the rule (2026-11-01) told agents to port CSS page by page ("spec ✅ → API + tests → markup → **CSS** → interactions"). So the plain CSS was written with the rules of the time, not against them. Whether the "Tailwind only" rule exists outside the repo is **open question Q1**, and it decides most of the plan. Section A has the details.
2. **Inventory.** 45 CSS files, 23,783 lines, 3,003 rule blocks, 3,350 selectors.
   - **Public site:** 10 files, 10,082 lines, 1,362 rules. Allowed by L118, and the landing-page Phase 2 explicitly approved verbatim copies of production CSS.
   - **SPA (panels, auth, booking, loaders, canvases, critical CSS):** 34 files, 13,652 lines, 1,639 rules: **544 Direct · 469 Needs token · 539 Hard · 85 Allowed · 2 Dead**.
   - **Print:** 1 file, 2 rules, allowed.
3. **Dead CSS is small:** 9 rule blocks (2 in the SPA, 7 on the site), each proven by a repo-wide search. Also `logo-loader.css` (90 lines) is only loaded by the dev-only `/_components` page, and `css-gate.css` repeats `page-loader.css` on purpose (critical inline copy).
4. **Biggest risk is the cascade, not the conversion.** 1,459 of the 1,639 SPA rules are **unlayered**, so today they beat every Tailwind utility regardless of specificity. 272 of them restyle **kit elements** from the outside (`[data-slot="button"]`, `[data-slot="input"]`, `> header h1`, …), mostly in `templates-skin.css`, `settings-skin.css`, `admin.css`, `reminders-skin.css` and the Patient pages. Moving those to utilities means new kit variants or props (L131: "add a prop or variant instead"), which touches components that Physio, Patient and Admin share.
5. **The CSS budget already fails, and a 1:1 port makes every portal sheet bigger.** Each portal sheet (`admin`, `physio`, `patient`, `auth`, `booking`, `public`) runs Tailwind over the **whole** SPA source, so each sheet carries every portal's utilities (about 97% of the 3,051 classes in the built `auth.css` come from `resources/js` code, not from the 16-line `auth.css` itself). Today they are 344 to 485 KB against a 146.5 KB budget (`npm run budget` fails). A 1:1 port would remove about 223 KB of plain CSS, each file only from its own sheet. It would add about 138 KB of new utilities to **each** of the six sheets (Admin about +130 KB net). Per-portal `@source` scoping is a precondition (section G, batch 0).
6. **Guards are already red on HEAD.** 11 of 115 architecture tests fail before any conversion. Seven of them are styling guards (e.g. booking pages use `tlb-*` classes and raw `<input>`, the admin page `TherapistDetails` uses non-layout classes, `DataTable` has a `[color-mix()]` class). No existing guard stops a new `.css` file or a new CSS import.
7. **Look-changing traps** found and verified against the project's real Tailwind design system:
   - `text-sm` etc. also set `line-height`.
   - `max-[480px]:` is exclusive, but CSS `max-width:480px` is inclusive.
   - There is no `colored:` or `white:` theme variant.
   - 43 distinct media conditions, of which only 7 map exactly to Tailwind screens.
   - `settings-skin.css:55` restyles the **utility** `.text-muted-foreground`.
   - `patient/home.css:320` defines a BEM class `pt-section`, which is also a real Tailwind utility (`padding-top: var(--spacing-section)`).
8. **RTL is mostly fine in the SPA.**
   - The SPA CSS has only 13 physical declarations, all correct or neutral in Arabic.
   - `.tsx` has zero `ml-/mr-/pl-/pr-/text-left/right` (guarded).
   - The site has 66 physical positions, mostly decorative art that keeps its English side in Arabic. Flagged, not fixed.
   - The Arabic 404 is served with no `dir` attribute.

---

## A. What the rule says

### A1. Where styling rules are written

| Place | Exists? | Styling rules? |
|---|---|---|
| `CLAUDE.md` (root, nested) | No (only vendored copies under `.merge-play/vendor`, `.worktrees/*/vendor`) | — |
| `AGENTS.md`, `.cursorrules` | No | — |
| `.cursor/rules/theralink.mdc` | Yes, `alwaysApply: true`, "single source of truth"; L9: "this file overrides older habits, plans and docs when they conflict" | **Yes, the authority.** Quoted in A2 |
| `.claude/skills/*` | Yes, but `/.claude/*` is git-ignored (`.gitignore:4`), so local only, generic upstream skills | shadcn skill rules (A3) |
| `docs/[03] Skills/*` | `ui-audit.md`, `performance-audit.md`, `security-audit.md` | Generic audit prompts only (e.g. `ui-audit.md:51`, `:141`), not project rules |
| `docs/[09] Sweid/**` | `consistency/ui-standardization-plan.md`, `react-conversion/9-migration-audit-report.md` | Restates the kit rules (A3) |
| `docs/[12]`, `docs/[13]`, `docs/[01]` | Yes | None |
| `docs/najdi/**` (earlier conversion prompts and recons) | Yes | Per-track rules (A3) |
| README under `resources/js` | None exist | — |
| `components.json` | Yes | shadcn config: `"css": "resources/js/spa/styles/app.css"`, `cssVariables: true`, no prefix |
| User-level `~/.claude/CLAUDE.md` and memory | Yes | No Tailwind-vs-CSS rule. The memory note "Exact design parity" says React must match `main` exactly, with main CSS in `public/css/filament` |

### A2. The rule text, word for word (`work/from-play`, `.cursor/rules/theralink.mdc`)

- **L8:** "Physiotherapy SaaS. Laravel 12 · PHP ^8.2 · React 19 + TypeScript (Vite) · Tailwind 4 · shadcn/ui · Pest."
- **L105** (`styles/` row): "`tokens.css` (shared `@theme`), `app.css`, per-surface `@import` lists (`admin` · `physio` · `patient` · `public` · `auth` · `booking.css`), `site.css` (site colors), `print.css` (inlined by `PrintLayout`), `chart-palette.css`"
- **L107:** "Colors → shadcn token names (`bg-background`, `text-muted-foreground`, `var(--primary)`); never `--color-*` in CSS or `text-muted`."
- **L118:** "**Site:** `resources/js/site` imports no app kit (`@/components`), `@/lib/api`, router or `react-dom/client`, and never hydrates (`SiteNoClientKitGuardTest`); it uses production's class names in `spa/styles/site/<page>.css` (shared base `site.css` + `site-chrome.css`, own hex values, no panel tokens). Every URL and config fact comes in as props (`site/components/types.ts`). Raw controls live only in `site/ui/controls.tsx`; per-page CSS and JS weights are pinned in `scripts/check-build-budget.mjs`."
- **L131:** "2. **No styling from pages:** `common/` components take no `className` or `style`; add a prop or variant instead. Pages may only use the layout classes `flex flex-col flex-wrap grid grid-cols-* md:grid-cols-* lg:grid-cols-* col-span-* gap-* items-* justify-* min-w-0 w-full hidden md:block md:hidden sr-only`."
- **L132:** "3. **Colors only from tokens:** shadcn names (`bg-background`, `bg-card`, `text-foreground`, `text-muted-foreground`, `bg-primary text-primary-foreground`, `*-destructive`, `border-border`). No hex/`rgb()`/`hsl()`, no Tailwind palette colors, no `[color-mix(…)]` (use `bg-primary/12`). Override and read raw variables (`--primary`, `var(--background)`), never `--color-*`. Removed names stay removed: `text-muted`, `bg-surface`, `*-danger`, `rounded-control/card`."
- **L133:** "4. **Portals differ only by `--primary`** (plus Physio's theme surfaces and sidebar). Text on primary is white and must pass WCAG AA (guarded): Admin `#3e6ab3`, Physio `#1a6b9e` (dark `#2a7ac0`), Patient `#0369a1` (dark `#0a7cbc`), Site `#1a6b9e` (`styles/site.css` on `[data-portal='site']`, no dark theme). Every new token gets a value in every dark block (Physio and Patient). `tokens.css`, `site.css` and `print.css` are shared by every surface; mail reads literal values from `generated/tokens.json` (`npm run tokens:build`)."
- **L137:** "8. **Heavy things are lazy:** every page is a lazy route; canvases (FullCalendar, Chart.js, SurveyJS) never load from a shell."
- **L138:** "9. **Breakpoints:** Tailwind defaults, mobile first; layout uses `md:` / `lg:`."
- **L139:** "10. **Verification is automated only,** and sized to the change: see **Tests: what to run, when**. No browser, Playwright or screenshots."
- **L142:** "13. **Ratchets that may only fall:** no `style=` in pages (a kit file needs a listed, computed reason: `InlineStylesGuardTest`); counts of bare `<p>`, bare `<span>`, classless `<div>`, `variant={a ? b : c}` and `SettingsSection` in modal files have ceilings in `tests/Unit/Architecture/page-markup-ceilings.php`. Lower a ceiling in the same change that lowers the count."
- **L143** (excerpt): "**Status and data colors come from one palette** (Tailwind's values, kept as tokens, never as `bg-emerald-*` classes in code) … Calendar statuses (`fullcalendar.css`), charts (`chart-palette.css`, `analysisCharts.ts`) and the pain map follow it."
- **L204** (test table): "| CSS, `tokens.css`, `site.css`, `print.css` | `$PEST tests/Unit/Architecture --filter='Token|DesignSystem|UiDebt'` + `$NODE "npm run build && npm run budget"` |". The rule expects CSS files to be changed and lists how to test them.

### A3. Other sources (word for word, with path:line)

| Source | Quote | What it means |
|---|---|---|
| `main:.cursor/rules/theralink.mdc` L116 (also `dev`, `play`, `origin/main`; 131 lines) | "Tailwind utilities + scoped CSS in `public/css/filament/`. CSS variables for theme. Shells: Filament tokens + laralcn sidebars + `tm-*` modals." | Production allows scoped CSS |
| `main:…theralink.mdc` L119 | "**No** inline `style=""` in panel UI. Exempt: `resources/views/exports/**`, appointment `*-print` + `pdf-header`, `resources/views/mail/**`. Runtime allowlist: Alpine `x-cloak`, interpolated metric `width`/`height`, CSS vars like `--sidebar-width`." | Inline-style rule predates React |
| `git show 4708b6005:.cursor/rules/theralink.mdc` (2026-11-01, first React rule) | "**Per page:** spec ✅ → API + tests → markup → CSS → interactions → states → side-by-side + flow checks → mark done in the plan tracker." and "`styles/` \| `admin\|physio\|patient\|public.css` — `@import` lists, same files and order as `_shared/css-load-order.md`" | The React conversion was told to port CSS |
| `docs/[09] Sweid/leftovers/shadcn-lucide-migration-plan.md` (deleted 2026-11-03 in `8cec83569`, read via `git show 8cec83569^:…`) L295 | "Remaining plain CSS: Canvas CSS next to its component: `components/calendar/fullcalendar.css` (799 lines), `components/survey/surveyjs-physio.css` (2,189), `components/pain-map/painMap.css` (237), `components/loading/page-loader.css` (156). Also `styles/physio-page-baseline.css` (114, a "temp…" | On 2026-11-03 plain CSS was only canvases and loaders. The page CSS came later (from 2026-11-18) |
| `docs/najdi/audits/landing-pages-react-recon/phase2-plan.md:91` (2026-11-21) | "Each one is `@import '../site.css'` + `@source` … + an `@layer components` block for state, keyframe, pseudo-element and SVG rules copied from production CSS (with P:file:line comments)." | Site CSS copy was the plan |
| same, `:141` | "**Styling.** Production values come from production CSS, never approximated. Breakpoints are inclusive like production: write `max-[1080px]:` (or `@media (max-width:1080px)` in the component layer), not the exclusive `max-desktop-sm:`." | Note: `max-[1080px]:` is in fact exclusive in Tailwind 4.1.11 (`@media (width < 1080px)`, verified). See E2 |
| same, `:602` and `:622` | "I plan to port it verbatim into `spa/styles/site/not-found.css` with production `nf-*` class names, instead of rewriting it as Tailwind utilities. It is the only reliable way to get pixel parity there. Approve?" / "**Q2:** approved (orchestrator). Port the 404 CSS verbatim…" | Explicit approval of plain CSS |
| `docs/najdi/audits/landing-pages-react-phase2-report.md:30` | "**Production CSS copied verbatim** with production's class names, inside `@layer components`, with `P:file:line` comments, for the chrome, Home, About, Policies, Contact, Blog and the 404 (`nf-*`). That was the only reliable way to get pixel parity." | Same |
| `docs/najdi/audits/admin-ui-ux-phase2-continue-prompt.md:47-51` (2026-11-22) | "6. **Physio and Patient stay pixel identical.** Change a shared component in one of two ways only: - an admin-scoped rule in `styles/admin.css` under `:root[data-portal="admin"]`; - a new opt-in prop whose default keeps today's behaviour. Never change a default." | Admin-scoped CSS allowed |
| `docs/najdi/audits/patient-panel-react-recon-q1-q6.md:46` (2026-11-21) | "Parity must copy the **resolved** values, not the per-page files." | Values, not files. Silent on CSS vs Tailwind |
| `docs/najdi/audits/react-login-page-recon.md:160` (2026-11-18) | "New self-contained login stylesheet scoped to the login page (tokens above, SVG layers copied verbatim)…" | Login CSS file was proposed |
| `docs/[09] Sweid/consistency/ui-standardization-plan.md:225` (2026-11-06) | "**RTL.** Use logical properties in the kit (`ms-`, `pe-`, `text-start`), because auth, booking and site already serve Arabic, and the portals may later." | Logical utilities |
| same, `:1080` | "2. **Inline styles ✅.** … Pages may have no `style=`. Eight kit files may keep one each (a few are stock shadcn), because the value is computed at run time. … Mail templates are exempt because email clients need inline styles." | Inline style policy |
| same, `:1096` | "**Keep the page guards.** Don't widen the class allowlist to make a page easier. Add a kit prop." | — |
| `docs/najdi/specs/online-booking-spec.md:734` (first 2026-10-03, last edit 2026-11-26) | "6. Physio panel CSS follows panel conventions (`theralink.mdc:116`): page stylesheets under `public/css/filament/` or scoped `<style>` blocks, raw `@media` and `@container`, page prefixed class names." | **Stale.** L116 is now the Mail bullet, and `public/css/filament` is banned (`FilamentRemovedGuardTest:36`) |
| same, `:735`, `:794` | "7. Public pages: Blade + Tailwind through `resources/css/booking-public.css`, RTL ready with logical utilities only." / "…with logical utilities only so right to left needs no second stylesheet. The plain stylesheet is gone." | Booking public = Tailwind + logical (today it is a 1,360-line CSS file) |
| `docs/najdi/audits/case-detail-readability-recon.md:283` | "Arbitrary values such as `text-[13px]`, `max-w-[70ch]`, `border-s-[3px]` are allowed in `components/common/casepage/` and are already used there." | Arbitrary values OK in the kit |
| `.claude/skills/shadcn/rules/styling.md:84` (local, git-ignored) | "Use `className` for layout (e.g. `max-w-md`, `mx-auto`, `mt-4`), **not** for overriding component colors or typography. To change colors, use semantic tokens, built-in variants, or CSS variables." | — |
| `.claude/skills/shadcn/rules/styling.md:167-171` (local) | "Don't author a custom `@keyframes` or a `bg-clip-text` gradient sweep … Don't hand-roll mask gradients." | Conflicts with 48 `@keyframes` in the repo; skill is generic and git-ignored |
| `.claude/skills/shadcn/customization.md:89` (local) | "Add variables to the file at `tailwindCssFile` … Never create a new CSS file for this." | Tokens in one file |

### A4. Is the rule the same on every branch? When was it added?

| Branch | `theralink.mdc` | Styling rule |
|---|---|---|
| `main` (`be1e0274c`), `origin/main` (`7ed32dccd`), `dev` (`ffc0900e5`), `play` (`1d60ebbc2`) | 131 lines, Filament version | "Tailwind utilities + scoped CSS in `public/css/filament/`" + no inline `style=""` |
| `work/from-play` (`ac43b6520`) | 258 lines, React version | A2 above. No line bans CSS files; L118 requires site CSS |

History of the React rule lines (`git log -S`):

| Rule text | First commit | Date | Before the React conversion? |
|---|---|---|---|
| "Tailwind utilities + scoped CSS" / "No inline `style=""`" | `bef308a73` (v23) | 2026-09-13 | Yes (Filament era) |
| First React rules, "markup → CSS", CSS load-order lists | `4708b6005` | 2026-11-01 | Same day the React shells landed (`cb920151b`, 2026-11-01) |
| "No styling from pages", "Colors only from tokens", "Breakpoints: Tailwind defaults" | `8cec83569` | 2026-11-03 | **2 days after** the conversion started |
| "no `style=` in pages" ratchet | `2e7ba6762` | 2026-11-07 | After |
| "Statuses are soft…" (names `fullcalendar.css`, `chart-palette.css`) | `4d182c791` | 2026-11-08 | After |
| L118 "production's class names in `spa/styles/site/<page>.css`" | `f93aa525d` | 2026-11-21 | After; still present in `ffd2a7f8f` (2026-11-27) |

Most per-page CSS was added after 2026-11-18 (`login.css` 2026-11-18, `site/*.css` 2026-11-21, `therapist-detail.css`/`settings-skin.css` 2026-11-21), during parity work whose prompts asked for exact production values.

**Where sources disagree** (listed, not decided):

1. `theralink.mdc` L133 "Portals differ only by `--primary` (plus Physio's theme surfaces and sidebar)" (2026-11-04) vs `admin-ui-ux-phase2-continue-prompt.md:47-51` allowing admin-scoped component rules in `admin.css` (2026-11-22, **newer**). `admin.css` now has 41 rules, 31 of them restyle kit elements.
2. `theralink.mdc` L139 "No browser, Playwright or screenshots" (2026-11-19) vs this brief's screenshot baseline (2026-11-28, **newer**) and the memory note on screenshots. I followed the brief.
3. `online-booking-spec.md:734` (page stylesheets under `public/css/filament`, last edit 2026-11-26, **newer file date**, but it cites a rule line that no longer says that) vs `theralink.mdc` + `FilamentRemovedGuardTest` (no `public/css`).
4. `online-booking-spec.md:735,794` (booking public = Tailwind, logical utilities, "plain stylesheet is gone") vs the current `booking-public.css` (1,360 lines of plain CSS ported from the `booking-appointment` branch, `booking-public.css:1`).
5. `landing-pages…/phase2-plan.md:141` ("`max-[1080px]:` is inclusive like production") vs Tailwind 4.1.11 behaviour (exclusive, verified).
6. Local shadcn skill (no custom `@keyframes`, no new CSS file; undated, git-ignored) vs L118 and the site plan (2026-11-21).
7. `main` rule (scoped CSS allowed) vs this branch (silent on CSS files, kit-only styling).

### A5. Allowed and not allowed, from the rule text only

| Question | What the text says | Verdict |
|---|---|---|
| Design tokens as CSS variables (`tokens.css`, `palette.css`, `patient-tokens.css`, portal `[data-portal]` blocks) | L105 lists `tokens.css` (shared `@theme`); L132 "Override and read raw variables (`--primary`, `var(--background)`), never `--color-*`"; L133 "Every new token gets a value in every dark block". `PortalTokenGuardTest:151-163` allow-lists the portal files that may declare `--primary` | **Allowed** |
| `@font-face` | Not mentioned | **Silent → Q3** (10 blocks: `app.css` 5, `site.css` 2, `blog.css` 2, `not-found.css` 1) |
| `@keyframes` | Not mentioned in the rule; the local shadcn skill says don't author custom ones | **Silent → Q3** (48 blocks; Tailwind can host them in `@theme` as `--animate-*`) |
| Print styles | L105 "`print.css` (inlined by `PrintLayout`)"; L133 "`print.css` [is] shared by every surface" | **Allowed** (`print.css`). `@media print` in `site/policies.css` (4 rules) is covered by L118 |
| Third-party overrides (FullCalendar, SurveyJS, Chart.js, date picker) | L143 names `fullcalendar.css` and `chart-palette.css` as where calendar and chart colours live; L137 puts canvases in their own lazy chunks. Guards exempt `fullcalendar.css`, `surveyjs-physio.css`, `painMap.css` from the hex scan (`PortalTokenGuardTest:62-69`) | **Allowed by implication, not by an explicit sentence → Q4** |
| Portal-scoped rules (`:root[data-portal="admin"]` in `admin.css`) | L133: portals differ only by `--primary` + Physio theme surfaces and sidebar. Token overrides on `[data-portal]` are fine. Component restyles per portal are not mentioned; the admin prompt allows them for Admin | **Tokens: allowed. Component restyles: unclear → Q5** |
| Arbitrary values (`w-[37px]`) | Not banned in general. L132 bans hex/rgb/hsl and `[color-mix(…)]`. L131 limits pages to layout classes (arbitrary only via `grid-cols-*` etc.) | **Allowed in the kit; not in pages** except within the layout allow-list |
| `@apply` | Not mentioned. Used 0 times today | **Silent → Q6** |
| Inline `style` for dynamic values | L142 "no `style=` in pages (a kit file needs a listed, computed reason: `InlineStylesGuardTest`)" | **Allowed in kit files on the list**, never in pages |
| Plain CSS files for panel pages, skins, login, booking | **Not mentioned.** The rule describes `styles/` as tokens + `@import` lists (L105), so page CSS is outside the described layout, but nothing says it is banned | **Silent → Q1, Q2** |
| Plain CSS for the site | L118 requires production class names in `spa/styles/site/<page>.css` | **Allowed (required)** |

---

## B. Tailwind setup today

### B1. Version and configuration

- **Tailwind 4.1.11** (`node_modules/tailwindcss/package.json`; `package.json` `"tailwindcss": "^4.0.7"`, `"@tailwindcss/vite": "^4.1.11"`). CSS-first: **no `tailwind.config.*`**, no `@config`, no `@plugin`. `components.json` names `resources/js/spa/styles/app.css` as the shadcn CSS file.
- One Vite plugin instance (`vite.config.js:56`). One Vite config for SPA, site and the SSR renderer. **Each CSS entry compiles its own Tailwind output**: 6 portal entries + 7 site page entries; `print.css` is inlined (`?inline`) into the renderer.
- **Entry:** `styles/app.css:49` `@import 'tailwindcss';`, the full bundle: theme + **preflight** + utilities, in layers `theme, base, components, utilities`. Then `tw-animate-css` (`:51`), `palette.css`, `tokens.css`, `chart-palette.css`, `appointment-palette.css` (`:52-55`).
- **No prefix, no `important`**, no `!` utility modifiers in the SPA.
- **Sources:** portal entries have **no positive `@source`**, only `@source not '../../site'`, `'../../mail'`, `'../../print'`, `'../../renderer'` (e.g. `admin.css:5-8`). Tailwind's automatic detection therefore scans the whole repo minus git-ignored paths: all of `resources/js/spa` **and** `docs/**/*.md` (96 utilities in `auth.css` exist only because a doc mentions them). The site uses `@import 'tailwindcss' source(none)` (`site.css:13`) with explicit `@source` lists per page.
- `@utility`: `tokens.css:679` `bg-hero-gradient`, `tokens.css:696` `modal-scrollbar`, `site.css:156` `w-site`.
- `@layer base` blocks: `app.css:61`, `booking-public.css:85`, `print.css:38`, `site.css:39`. `@layer components`: `booking-public.css:134`, `site-chrome.css:11`, every `site/*.css`. **No other file uses `@layer`.**
- **Dark mode:** attribute-based. `app.css:58` `@custom-variant dark (&:where([data-theme="dark"], [data-theme="dark"] *));`, guarded by `DesignSystemTokenGuardTest:394`. `data-theme` is `colored | white | dark`, set by `documents/boot.ts:111,115` and `Sidebar.tsx:131`. 118 `dark:` uses in 52 `.tsx` files. **No variants exist for `colored` or `white`** (checked: a `colored:` variant on `bg-card` is rejected).
- **Screens:** Tailwind defaults in the SPA (sm 40rem, md 48rem, lg 64rem, xl 80rem, 2xl 96rem). The site adds `--breakpoint-phone-sm 23.75rem … desktop 70rem` (`site.css:119-127`), not loaded by the SPA.
- **Root font size:** none set anywhere; browser default 16px. Preflight sets `html { line-height: 1.5 }`. Spacing unit `--spacing: 0.25rem`.

### B2. How the theme reads the tokens

`@theme` blocks (all of them):

| Block | Location | Defines |
|---|---|---|
| T1 `@theme inline` | `tokens.css:456-621` | 157 `--color-*` → `var(--x)` (e.g. `--color-primary: var(--primary)`), `--spacing-page-gutter`, `--container-content(-wide)`, `--shadow-modal`, `--color-site-*` (unused in SPA) |
| T2 `@theme` | `tokens.css:623-676` | `--font-sans` (Manrope + IBM Plex Sans Arabic), `--radius-sm/md/lg/xl` (calc of `--radius`), `--radius-modal`, `--text-micro/caption/small/body-sm/body-lg`, `--text-label/error/page-title/section-title/display/display-sm/title/lead` with line heights, `--spacing-section(-sm)`, `--shadow-card/overlay/elevated/elevated-soft/focus/chevron/lift`, `--drop-shadow-folder(-hover)` |
| T3 `@theme inline` | `appointment-palette.css:134-178` | 43 `--color-appt-*`, `--color-location-chip*` |
| T4 `@theme` | `appointment-palette.css:180-183` | `--shadow-appt-legend` |
| T5 `@theme` | `booking-public.css:54-83` | `--font-sans`, 21 `--color-tl-*`, `--radius-brand-control/card`, `--shadow-tl-soft` (booking sheet only) |
| T6 `@theme` | `print.css:15-28` | 7 `--text-print-*`, 4 `--spacing-print-*` |
| T7/T8 | `site.css:119-153` | site screens, text sizes, 12 `--color-tl-*`, `--shadow-tl(-soft)` (site only) |

Runtime override of theme values: `admin.css:41-47` sets `--text-label`, `--text-error` (and line heights) and `--radius-xl` on `:root[data-portal="admin"]`.

**Raw variables with no Tailwind name** (about 500; utilities for them need `bg-(--x)` or a new `@theme` name):

| Group | Count | Where |
|---|---:|---|
| `--shell-*` (sidebar, topbar, badge, account, bottom nav, more sheet) | 97 + `--sticky-header-h` | `tokens.css:236-357` |
| Raw palette (`--brand*`, `--dark-*`, `--gray/slate/red/green/emerald/amber-*`, `--clinical-*`) | 71 | `palette.css:7-104` |
| Charts (`--chart-heat-*`, `--chart-cohort-*`, series, no-show, tooltip…) | 65 | `chart-palette.css` (`--chart-1…5` are mapped) |
| Patient `--pt-*` | 51 | `patient-tokens.css` |
| Patient `--patient-shell-*` | about 150 | `patient-tokens.css` |
| Panel theme (`--tl-panel-frame-gradient`, `--tl-panel-sidebar-bg`, `--signout-bg/fg`) | 4 | `panel-theme.css` |
| Appointment rings | 5 | `appointment-palette.css:16-19,54` |
| Booking (`--tl-text-secondary`, `--tl-font(-ar)`, `--tl-shadow-button(-hover)`, `--tl-ease-out`, `--tl-brand-gradient`, `--tl-section-tint-blue`) | 8 | `booking-public.css:3-47` |
| Survey fonts | 3 | `survey-font.css:6-10` (**redefines `--font-sans` on `:root` while the SurveyForm chunk is loaded**, dropping the Arabic fallback) |
| Component-scoped (`.rm-page` `--physio-font-*`, `--hp-*`, `--nf-*`, skins) | — | `reminders-skin.css:12-35`, `site/home.css:138-147`, `site/not-found.css:19-46` |

### B3. Helpers

- `lib/cn.ts:1-23`: `cn(...inputs) = twMerge(clsx(inputs))`, built with `extendTailwindMerge` that knows the app's text, shadow, radius, spacing and container names (`text: ['label','error','page-title','section-title']`, `shadow: ['card','overlay','focus','modal','chevron']`, …). **New `@theme` names added during conversion must be added here too**, or `cn()` drops one of two conflicting classes.
- `cn(` in 109 files (about 370 call sites); `clsx` and `twMerge` used directly only inside `cn.ts`.
- `cva(` in 10 files, all stock shadcn in `components/ui/` (button, badge, sidebar, field, input-group, tabs, toggle, alert, empty, item). `tv()`: 0.
- **Second pattern:** template-literal `className={`…${x}…`}` in 109 files (about 238 places; the scan found 115 inside `className` attributes alone). Static class strings in variables and constants are common too (e.g. `site/ui/buttons.ts` recipes).

### B4. RTL support

- Logical utilities (`ms-/me-/ps-/pe-/start-/end-/text-start/text-end/border-s/e/rounded-s/e`): about 219 uses in 101 `.tsx` files.
- Physical `ml-/mr-/pl-/pr-/text-left/text-right` in `.tsx`: **0**, enforced by `LogicalDirectionClassGuardTest` (regex at `:18`, no allow-list).
- Physical `left-/right-/border-l/r/rounded-l/r`: about 39 lines in 22 files, mostly stock shadcn (`ui/sheet.tsx:66,68`, `ui/dropdown-menu.tsx:98`, `ui/sidebar.tsx:235`, `ui/toggle-group.tsx:71`) plus centring (`FolderTile.tsx:37` `left-1/2`, `Timeline.tsx:41,59`).
- `rtl:` variant: built in (`&:where(:dir(rtl), [dir="rtl"], [dir="rtl"] *)`), 39 uses in 28 files. `ltr:`: 0.
- CSS-side RTL: `[dir="rtl"]` rules in `patient-tokens.css:332`, `patient-shell.css` (7), `booking-public.css:49-52`, `login.css` (5), `site.css:237`, `contact.css`, `phone-picker.css`, `blog.css`.

### B5. Site build vs SPA build

One Vite config, separate entries. The site (`site.css`) imports Tailwind with `source(none)` and **does not import `tokens.css`, `palette.css` or `app.css`**. It has its own `:root` tokens (`site.css:160-234`), own `@font-face` (different weight ranges), and own text sizes (`site.css:129-133`, duplicates of `tokens.css:634-638` by design). `site/not-found.css` imports neither `site.css` nor Tailwind, so the 404 has **no preflight**. Tokens are **not shared** between site and SPA (L118: "own hex values, no panel tokens").

### B6. Compiled CSS size (build in `public/build`, 2026-11-26 14:47; the one later commit `ac43b6520` changed no CSS or markup)

| Asset | Raw bytes | Gzip -9 | Budget (`scripts/check-build-budget.mjs`) |
|---|---:|---:|---|
| `patient-*.css` | 496,788 | 70,102 | 150,000 (`portalCssBytes`, L49): **FAIL** |
| `physio-*.css` | 419,237 | 59,877 | **FAIL** |
| `admin-*.css` | 384,349 | 54,121 | **FAIL** |
| `booking-*.css` | 383,204 | 55,999 | **FAIL** |
| `public-*.css` | 352,200 | 50,880 | **FAIL** |
| `auth-*.css` | 352,198 | 50,876 | **FAIL** |
| `SurveyForm-*.css` (lazy; SurveyJS core + skin) | 329,645 | 37,591 | 1,750,000 single-file |
| `home-*.css` (site) | 102,506 | 19,443 | 100,500 (L56): **FAIL** |
| `blog-*.css` | 60,625 | 11,935 | 62,000 |
| `about-*.css` | 60,155 | 12,105 | 62,000 |
| `contact-*.css` | 55,541 | 11,111 | 57,000 |
| `policies-*.css` | 51,587 | 10,580 | 53,000 |
| `errors-*.css` | 41,702 | 8,768 | 43,000 |
| `not-found-*.css` | 20,808 | 4,811 | 22,000 |
| `login-*.css` (lazy) | 19,736 | 4,369 | — |
| `AppointmentsPage-*.css` (lazy; `fullcalendar.css`) | 18,129 | 3,449 | — |
| `main-*.css` (`page-loader.css`, on every host) | 2,467 | 883 | — |
| `CaseDetailPage-*.css` (lazy; `painMap.css`) | 1,359 | 485 | — |

`node scripts/check-build-budget.mjs` today: **FAILED**: Vite total 8,396.0 KB > 6,347.7 KB; `main-*.js` 910.9 KB > 839.8 KB; all six portal sheets over 146.5 KB; site home 100.1 KB > 98.1 KB.

Why the portal sheets are this large: each sheet's Tailwind scans the whole SPA, so `auth.css` (16 lines of its own) carries 3,051 classes, of which 2,951 are used somewhere in `resources/js` (most of them by other portals), 96 come only from `docs/**/*.md`, 2 only from `tests/`.

---

## C. Inventory of non-Tailwind styling

### C1. Every CSS file the SPA, site and print load

How each host gets CSS:

- React hosts link `[styles/{portal}.css, main.tsx]` through Laravel's Vite helper (`app/Core/Spa/SpaDocument.php:134-135`; entries at `app/Http/Controllers/Spa/SpaController.php:58` panels, `:217` booking, `:270` public, `:295` auth). `main.tsx`'s CSS (`page-loader.css`) is on every React host.
- Lazy page CSS (React chunk CSS): `login-*.css`, `AppointmentsPage-*.css` (`fullcalendar.css`), `CaseDetailPage-*.css` (`painMap.css`), `SurveyForm-*.css`.
- Critical inline CSS: `documents/boot.ts:8-10` imports `css-gate.css`, `physio-theme.css` and `palette.css` as `?raw`. Palette and theme are inlined for Admin/Physio (`:56`), the gate for Admin/Physio/Patient (`:63`). So `palette.css` ships twice on Admin and Physio.
- Site: `app/Core/Render/Support/SiteAssets.php:54-55` links one sheet per page (map in `resources/js/site/head/assets.ts:4-18`); prerendered error pages inline theirs (`renderer/prerender.ts:8-11,95`).
- Print: `print/PrintLayout.tsx:2` `print.css?inline` → `<style>` at `:90`.
- **No CSS is loaded from `/public` outside Vite.** `public/css` does not exist (and `BladeFreeGuardTest:59-60` / `FilamentRemovedGuardTest:36` keep it so). The nginx `^~ /css/` location (`docker/nginx/default.conf:54-60`) serves nothing. The `vite.config.js:16` comment about `/public` page CSS links is stale.

Per file (lines, rules, how it is imported, global or scoped):

| File | Lines | Rules / selectors | Imported by | Global or scoped |
|---|---:|---|---|---|
| `spa/styles/app.css` | 128 | 10 / 15 | `admin.css:1`, `physio.css:1`, `patient.css:1`, `auth.css:4`, `booking.css:4`, `public.css:4`, `print.css:6` | Global: 5 `@font-face`, base layer (`body`, `*`, `svg.lucide`, `[data-sidebar=content]`) |
| `spa/styles/tokens.css` | 719 | 16 / 16 | `app.css:53` | Global `:root` + `[data-portal]` token blocks, `@theme`, 2 `@utility`, 2 `@keyframes` |
| `spa/styles/palette.css` | 105 | 1 / 1 | `app.css:52`; `boot.ts:10` (raw) | Global `:root` |
| `spa/styles/chart-palette.css` | 145 | 5 / 6 | `app.css:54` | `:root` + `[data-portal="physio"]`; unprefixed `.insight-scroll-shadow` (`:56`) |
| `spa/styles/appointment-palette.css` | 184 | 2 / 4 | `app.css:55` | `:root` + dark per portal |
| `spa/styles/dark-theme.css` | 162 | 2 / 4 | `panel-theme.css:5`, `patient.css:2` | `[data-portal=…][data-theme="dark"]` |
| `spa/styles/panel-theme.css` | 228 | 33 / 35 | `admin.css:2`, `physio.css:2` | `:is([data-portal="physio"],[data-portal="admin"])` + theme attributes |
| `spa/styles/admin.css` | 321 | 41 / 48 | Vite entry | `[data-portal="admin"]` / `:root[data-portal="admin"]` |
| `spa/styles/physio.css` | 53 | 3 / 3 | Vite entry; imports `settings-skin`, `templates-skin`, `reminders-skin` | `[data-portal="physio"]` |
| `spa/styles/patient.css` | 19 | 0 | Vite entry; imports `dark-theme`, `patient-tokens`, `patient-shell`, 6 page sheets | — |
| `spa/styles/auth.css`, `booking.css`, `public.css` | 16 / 17 / 16 | 1 each | Vite entries | `:root, [data-portal='…']` (`--primary` only) |
| `spa/styles/patient-tokens.css` | 361 | 7 / 7 | `patient.css:3` | `[data-portal="patient"]` |
| `spa/styles/patient-shell.css` | 1,145 | 143 / 151 | `patient.css:4` | `[data-portal="patient"] .pshell-*`; unprefixed `html.pshell-sheet-open` (`:1015`) |
| `spa/styles/patient/therapist-detail.css` | 511 | 67 / 68 | `patient.css:5` | `[data-portal="patient"]` |
| `spa/styles/patient/home.css` | 807 | 111 / 113 | `patient.css:6` | `[data-portal="patient"] .pt-home…` |
| `spa/styles/patient/profile.css` | 1,579 | 216 / 247 | `patient.css:7` | `[data-portal="patient"] .pt-prof-*` |
| `spa/styles/patient/case-detail.css` | 1,057 | 146 / 147 | `patient.css:8` | `[data-portal="patient"]` |
| `spa/styles/patient/notifications.css` | 277 | 41 / 46 | `patient.css:9` | Patient **dark only** (`[data-portal="patient"][data-theme="dark"] :is(.pt-notif-*)`) |
| `spa/styles/patient/book-appointment.css` | 203 | 27 / 27 | `patient.css:10` | `[data-portal="patient"]` |
| `spa/styles/settings-skin.css` | 217 | 44 / 49 | `physio.css:3` | `html:not([data-theme="dark"]) :is([data-settings-skin], #location-form) …` |
| `spa/styles/templates-skin.css` | 538 | 96 / 102 | `physio.css:4` | `[data-templates-skin]`; **`#form-action-dialog` rules (`:465-524`) are unscoped** |
| `spa/styles/reminders-skin.css` | 1,243 | 164 / 185 | `physio.css:5` | Class-prefixed `.rm-*`, `.tl-feature-lock*` |
| `spa/styles/booking-public.css` | 1,360 | 173 / 179 | `booking.css:5` | `[data-portal='booking']`; `@layer base` + `@layer components` |
| `spa/pages/auth/login.css` | 972 | 122 / 129 | `pages/auth/LoginPage.tsx:11`, `AuthPages.tsx:18` | `.tl-login*`; global `body.auth-theme-gradient`, `html/body.tl-fit-viewport` (`:8,12-13`) |
| `spa/components/common/loading/page-loader.css` | 151 | 18 / 19 | `ContentLoader.tsx:1`, `CssGate.tsx:1` | Global BEM `.tl-page-loader*`, `.tl-brand-mark*` |
| `spa/components/common/loading/logo-loader.css` | 90 | 10 / 10 | `LogoLoader.tsx:3` (dev showcase only) | Global BEM |
| `spa/components/common/canvas/calendar/fullcalendar.css` | 652 | 89 / 116 | `Calendar.tsx:12` | `.appointments-page …`, FullCalendar internals |
| `spa/components/common/canvas/pain-map/painMap.css` | 100 | 16 / 16 | `PainMapImage.tsx:2` | `.pcd-pain-map-*` |
| `spa/components/common/canvas/survey/surveyjs-physio.css` | 27 | 4 / 4 | `SurveyForm.tsx:6` (+ `survey-core.fontless.min.css` at `:5`) | `.tpl-survey-section*`; `:root { --font-family }` |
| `spa/components/common/canvas/survey/survey-font.css` | 11 | 1 / 1 | `SurveyForm.tsx:7` | `:root` font variables |
| `documents/critical/css-gate.css` | 154 | 19 / 21 | `boot.ts:8` (raw) | Global; copy of the page-loader rules |
| `documents/critical/physio-theme.css` | 84 | 9 / 15 | `boot.ts:9` (raw) | Global `html[data-theme=…]`, `body`, `[data-shell]` |
| `spa/styles/print.css` | 49 | 2 / 2 | `PrintLayout.tsx:2` (inline) | PDF document |
| `spa/styles/site.css` | 249 | 15 / 21 | site page sheets | Site document |
| `spa/styles/site-chrome.css` | 905 | 118 / 134 | `site.css:15` | `.tl-*` nav, drawer, footer, buttons |
| `spa/styles/site/home.css` … `not-found.css` (8 files) | 8,928 | 1,229 / 1,393 | Vite entries | Page documents; `.tl-*`, `.nf-*`, `.status-*`, `.flag-*` |

### C2. CSS copied from the Filament side

No live `fi-*` selector exists, and nothing is imported from `public/css/filament` (it does not exist on this branch). The CSS was **copied as text**, with about 140 provenance comments in about 30 files. Examples:

- `site/home.css:3` "The blocks below are copied from production, in production's cascade order (public-home.css, then waiting-list.css,"
- `site/not-found.css:2` "A verbatim port of production's public/css/errors-404.css"
- `site-chrome.css:2` "copied from production's public/css/filament/public/home.css (P:home.css:line)"
- `site/blog.css:1`, `site/contact.css:2-3` (contact.css, heartbeat-loader.css)
- `pages/auth/login.css:2` "Pixel copy of production public/css/login.css (gradient theme),"
- `reminders-skin.css:3-4` "Ported verbatim from public/css/filament/Physio/Pages/reminders.css and public/css/filament/Physio/feature-lock-screen.css."
- `patient-tokens.css:2-3` "production values (the Filament Patient panel on origin/main): public/css/filament/Patient/{patient-panel,laralcn-sidebar,treatment-experience}.css"
- `patient/notifications.css:2-3` "public/css/filament/shared/notifications.css lines 2025-2153"
- `patient-shell.css:1118` "Production patient-panel.css: .fi-panel-patient svg:not(.fc-icon) …"
- `appointment-palette.css:3` (patientAppointmentsChain.css, Pages/appointments.css)
- `booking-public.css:1` "ported from the booking-appointment branch (booking-public.css)" (another branch, not Filament)

### C3. Inline `style={{ }}` in `.tsx`

53 in total: **0 in pages** (guarded); 12 in production kit/shell files, all dynamic and all allow-listed or parity-exempt; 20 in mail templates (18 dynamic, 2 static; email needs inline styles); 21 static in the dev-only showcase (`pages/_dev/ComponentsShowcase.tsx`, skipped by the guard).

| File:line | Element | Static / dynamic | Code | Status under the rule |
|---|---|---|---|---|
| `mail/MailLayout.tsx:36` | `Body` | dynamic | `style={{ margin: 0, padding: '24px', backgroundColor: tokens.surface, fontFamily: tokens.fontFamily, color: t…` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/MailLayout.tsx:38` | `Container` | dynamic | `style={{ maxWidth: '640px', margin: '0 auto', overflow: 'hidden', border: `1px solid ${tokens.border}`, borde…` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/MailLayout.tsx:47` | `Section` | dynamic | `style={{ padding: '20px 24px', borderBottom: `4px solid ${tokens.accent}`, backgroundColor: tokens.primary }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/MailLayout.tsx:48` | `Heading` | dynamic | `style={{ margin: 0, color: tokens.primaryForeground, fontSize: '20px', lineHeight: 1.35, textAlign: start }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/MailLayout.tsx:52` | `Section` | dynamic | `style={{ padding: '24px', fontSize: '14px', lineHeight: 1.55, textAlign: start }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/MailLayout.tsx:54` | `Section` | dynamic | `style={{ padding: '16px 24px', borderTop: `1px solid ${tokens.border}`, color: tokens.mutedForeground, fontSi…` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:17` | `Text` | dynamic | `style={{ ...TEXT, color: muted ? tokens.mutedForeground : tokens.foreground, fontSize: strong ? '16px' : TEXT…` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:32` | `Text` | dynamic | `style={{ ...TEXT, margin: 0, color: tokens.foreground, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:60` | `table` | static | `style={{ margin: '0 0 20px', borderCollapse: 'collapse' }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:64` | `td` | dynamic | `style={{ padding: '4px 0', ...gap, verticalAlign: 'top', textAlign: start, whiteSpace: 'nowrap' }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:65` | `Text` | dynamic | `style={{ ...cell, color: tokens.mutedForeground }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:67` | `td` | dynamic | `style={{ padding: '4px 0', textAlign: start, overflowWrap: 'anywhere' }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:68` | `Text` | dynamic | `style={{ ...cell, color: tokens.foreground }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:84` | `Section` | dynamic | `style={{ margin: '0 0 20px', padding: '12px 14px', ...edge, backgroundColor: tokens.muted }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:85` | `Text` | dynamic | `style={{ ...TEXT, margin: 0, color: tokens.foreground }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:95` | `Section` | dynamic | `style={{ margin: '20px 0 0', padding: '16px', border: `1px solid ${tokens.border}`, borderRadius: tokens.radi…` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:96` | `Text` | dynamic | `style={{ ...TEXT, margin: '0 0 8px', color: tokens.mutedForeground, fontSize: '13px', fontWeight: 700 }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:107` | `Section` | static | `style={{ margin: '4px 0 8px' }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:110` | `Button` | dynamic | `style={{ display: 'inline-block', padding: '12px 20px', borderRadius: '8px', backgroundColor: tokens.primary,…` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `mail/parts.tsx:122` | `Link` | dynamic | `style={{ color: tokens.primary, textDecoration: 'underline' }}` | Email: inline styles are required by mail clients (ui-standardization-plan.md:1080 exempts mail) |
| `spa/components/common/canvas/calendar/Calendar.tsx:178` | `div` | dynamic | `style={onlineLabel === undefined ? undefined : ({ '--appt-online-label': JSON.stringify(onlineLabel) } as CSS…` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/common/canvas/pain-map/PainMapImage.tsx:53` | `span` | dynamic | `style={markerStyle(point)}` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/common/loading/BrandMark.tsx:27` | `div` | dynamic | `style={style}` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/common/loading/LogoLoader.tsx:38` | `div` | dynamic | `style={{ '--tl-logo-loader-width': width } as CSSProperties}` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/ui/progress.tsx:26` | `ProgressPrimitive.Indicator` | dynamic | `style={{ transform: `translateX(-${100 - (value \|\| 0)}%)` }}` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/ui/sidebar.tsx:130` | `div` | dynamic | `style={ { "--sidebar-width": "var(--shell-sidebar-w)", "--sidebar-width-icon": "var(--shell-sidebar-w-icon)",…` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/ui/sidebar.tsx:187` | `SheetContent` | dynamic | `style={ { "--sidebar-width": "var(--shell-sidebar-w-mobile)", } as React.CSSProperties }` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/ui/sidebar.tsx:627` | `Skeleton` | dynamic | `style={ { "--skeleton-width": width, } as React.CSSProperties }` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/ui/sonner.tsx:38` | `Sonner` | dynamic | `style={ { "--normal-bg": "var(--popover)", "--normal-text": "var(--popover-foreground)", "--normal-border": "…` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/components/ui/toggle-group.tsx:35` | `ToggleGroupPrimitive.Root` | dynamic | `style={{ "--gap": spacing } as React.CSSProperties}` | Kit file on the allow-list with a computed reason (`InlineStylesGuardTest.php:35-44`) |
| `spa/pages/_dev/ComponentsShowcase.tsx:116` | `section` | static | `style={{ margin: '0 0 2.5rem' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:117` | `h2` | static | `style={{ font: '600 1rem/1.4 Manrope, sans-serif', margin: '0 0 0.75rem' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:118` | `div` | static | `style={{ display: 'flex', flexWrap: 'wrap', gap: '1rem', alignItems: 'flex-start' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:141` | `div` | static | `style={{ width: '100%', maxWidth: 720 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:142` | `h3` | static | `style={{ font: '600 0.95rem/1.3 Manrope, sans-serif', margin: '0 0 0.15rem' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:143` | `p` | static | `style={{ margin: '0 0 0.35rem', fontSize: 13, color: 'var(--chart-ink)' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:144` | `p` | static | `style={{ margin: '0 0 0.5rem', fontSize: 12, color: 'var(--chart-slate)' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:163` | `section` | static | `style={{ margin: '0 0 2.5rem' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:164` | `h2` | static | `style={{ font: '600 1rem/1.4 Manrope, sans-serif', margin: '0 0 0.35rem' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:165` | `p` | static | `style={{ margin: '0 0 1rem', maxWidth: 720, color: 'var(--chart-ink)' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:166` | `div` | static | `style={{ display: 'flex', flexDirection: 'column', gap: '1.25rem' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:486` | `div` | static | `style={{ position: 'relative', width: 280, height: 120, border: '1px solid var(--chart-border)', borderRadius…` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:490` | `div` | static | `style={{ position: 'relative', width: 280, height: 120 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:523` | `div` | static | `style={{ display: 'flex', flexWrap: 'wrap', gap: 8, fontSize: 20 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:639` | `div` | static | `style={{ width: '100%' }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:649` | `div` | static | `style={{ width: 320 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:653` | `div` | static | `style={{ width: 280 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:672` | `div` | static | `style={{ width: 240 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:685` | `div` | static | `style={{ width: 420, height: 220 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:688` | `div` | static | `style={{ width: 520, height: 420 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/pages/_dev/ComponentsShowcase.tsx:691` | `div` | static | `style={{ width: 520 }}` | Dev-only showcase; `InlineStylesGuardTest` skips `pages/_dev/` |
| `spa/shells/physio/GlobalPopups.tsx:189` | `div` | dynamic | `style={{ animationDelay: `${index * 40}ms` }}` | Parity-exempt file (`InlineStylesGuardTest.php:24-26`) |
| `spa/shells/physio/GlobalPopups.tsx:366` | `div` | dynamic | `style={{ width: `${share}%` }}` | Parity-exempt file (`InlineStylesGuardTest.php:24-26`) |


Runtime style writes from TypeScript (not JSX, not guarded): `site/enhance/about.ts` 14, `site/enhance/home.ts` 12, `common/photo/PhotoCropModal.tsx` 4, `site/head/homeInlineScript.ts` 3, `PhoneTransferModal.tsx` 2, `PhotoViewerDialog.tsx` 2, `PeakBarChart.tsx` 2, `BookingStatus.tsx` 2, `site/enhance/not-found.ts` 2, and 1 each in `ThemeSelector.tsx`, `useRealtime.ts`, `CaseSessionList.tsx`, `CasePageParts.tsx`, `documents/boot.ts`. These are animation and measurement values (`el.style.x =` / `setProperty`) and fall under "dynamic".

### C4. `<style>` tags, CSS-in-JS

- `print/PrintLayout.tsx:90`: `<style>` with `print.css?inline` (by design, L105).
- `site/components/layout/SiteNav.tsx:98`: `<noscript><style dangerouslySetInnerHTML={{ __html: NOSCRIPT_CSS }} /></noscript>` (no-JS fallback for the site nav).
- `documents/boot.ts`: writes the critical CSS (`css-gate.css`, `physio-theme.css`, `palette.css`) into a `<style>` at boot.
- Radix scroll-lock injects a `<style>` at runtime (CSP allows it).
- **No styled-components, emotion or other CSS-in-JS** (`package.json` has none).

### C5. Custom class names in JSX that are not Tailwind utilities

The scan collected every string token used in `className` attributes and in `cn()/clsx()/cva()` arguments (3,835 distinct tokens), then asked Tailwind's own design system (loaded from `physio.css`) whether each one is a utility:

| Kind | Distinct tokens |
|---|---:|
| Tailwind utility | 2,578 |
| **Custom class styled by our CSS** | **1,037** |
| Both: a custom CSS class whose name is also a Tailwind utility | 2 (`text-muted-foreground`, restyled by `settings-skin.css:55`; `pt-section`, a BEM name that Tailwind also emits as `padding-top: var(--spacing-section)`, neutralised by hand in `patient/home.css:320-325`) |
| Neither (JS hooks, `data-*` helpers, dynamic fragments) | 218 |

Custom classes by family:

| Prefix family | Distinct classes | Examples | Styled in | Used from |
|---|---:|---|---|---|
| `tl-* (site)` | 387 | `tl-article__body` `tl-article-hero` `tl-article__preview-notice` `tl-article__breadcrumbs` | site/blog.css, site/home.css, site-chrome.css, booking-public.css, site/policies.css, site/about.css, site/contact.css, patient/therapist-d… | site/blog/ArticleBody.tsx, site/components/content, site/blog/ArticleHeader.tsx, site/blog/ArticleSections.tsx, site/blog/ArticleView.tsx, … |
| `pt-*` | 124 | `pt-desktop-breadcrumb` `pt-input` `pt-input--error` `pt-prof-overlay` | patient/therapist-detail.css, patient/profile.css, patient/case-detail.css, patient/home.css, patient/book-appointment.css, patient/notific… | spa/components/patient, spa/pages/patient, spa/pages/shared |
| `nf-*` | 118 | `nf-page` `nf-card` `nf-content` `nf-logo` | site/not-found.css | site/errors/notFound |
| `rm-*` | 63 | `rm-page` `rm-page--locked` `rm-page__header` `rm-page__heading` | reminders-skin.css | spa/components/physio |
| `cd-*` | 62 | `cd-case-download-btn` `cd-payment-badge` `cd-payment-badge__dot` `cd-download-icon-btn` | patient/case-detail.css | spa/pages/patient |
| `pshell-*` | 60 | `pshell-account-menu` `pshell-account-menu__trigger` `pshell-account-menu__panel` `pshell-account-menu__link` | patient-shell.css | spa/shells/patient |
| `tlb-*` | 57 | `tlb-flag` `tlb-input` `tlb-country__button` `tlb-link` | booking-public.css | spa/components/common, spa/pages/booking, spa/shells/booking, spa/shells/BookingLayout.tsx |
| `tl-login__*` | 47 | `tl-login__error` `tl-login__group` `tl-login__label` `tl-login__wrap` | pages/auth/login.css | spa/components/auth, spa/components/common |
| `td-*` | 18 | `td-page` `td-contact-details` `td-cases-section` `td-section-label` | patient/therapist-detail.css | spa/components/patient |
| `tl-page-loader / tl-brand-mark / tl-logo-loader` | 17 | `tl-logo-loader` `tl-logo-loader--lg` `tl-logo-loader--overlay` `tl-logo-loader__sr-only` | components/common/loading/logo-loader.css, site/home.css, documents/critical/css-gate.css, components/common/loading/page-loader.css | site/marketing/home, spa/components/common |
| `flag-*` | 14 | `flag-select` `flag-select__trigger` `flag-select__trigger-inner` `flag-select__flag` | patient/profile.css, site/phone-picker.css | site/marketing/phone, spa/components/patient |
| `patient-*` | 10 | `patient-theme-selector` `patient-theme-selector__label` `patient-theme-selector__dropdown` `patient-theme-selector__trigger` | patient/profile.css | spa/components/patient |
| `admin-*` | 10 | `admin-page-header` `admin-page-header__main` `admin-page-header__copy` `admin-page-header__title-row` | patient/book-appointment.css, patient/case-detail.css, patient/home.css, patient/therapist-detail.css | spa/components/patient, spa/pages/patient |
| `tl-feature-lock__*` | 9 | `tl-feature-lock` `tl-feature-lock__card` `tl-feature-lock__icon-wrap` `tl-feature-lock__icon` | reminders-skin.css | spa/components/physio |
| `status-*` | 8 | `status-page` `status-card` `status-icon` `status-text` | site/errors.css | site/components/layout |
| `appt-*` | 8 | `appt-day-head__weekday` `appt-day-head` `appt-day-head__number` `appt-ev__time` | components/common/canvas/calendar/fullcalendar.css | spa/components/common |
| `is-*` | 6 | `is-disabled` `is-current` `is-active` `is-loading` | site/blog.css, documents/critical/css-gate.css, components/common/loading/page-loader.css, booking-public.css, patient/profile.css, pages/a… | site/components/content, site/components/layout, site/marketing/home, spa/components/common, spa/components/auth, spa/shells/BookingLayout.… |
| `pcd-*` | 4 | `pcd-pain-map-editor__canvas` `pcd-pain-map-editor__canvas--static` `pcd-pain-map-picture` `pcd-pain-map-marker` | components/common/canvas/pain-map/painMap.css | spa/components/common |
| `tm-*` | 4 | `tm-btn` `tm-btn--primary` `tm-btn--ghost` `tm-btn--cancel` | patient/book-appointment.css, patient/home.css | spa/pages/patient |
| `phone-*` | 3 | `phone-country-input` `phone-country-input__local` `phone-country-input__error` | patient/profile.css, site/home.css, site/phone-picker.css | site/marketing/phone, spa/components/patient |
| `badge-*` | 2 | `badge-active` `badge-inactive` | patient/home.css | spa/pages/patient |
| `text-*` | 1 | `text-muted-foreground` | settings-skin.css | print/AnalyticsReport.tsx, print/AppointmentsScheduleReport.tsx |
| `cf-*` | 1 | `cf-turnstile` | pages/auth/login.css | spa/components/auth |
| `appointments-*` | 1 | `appointments-page` | components/common/canvas/calendar/fullcalendar.css | spa/components/common |
| `fc-*` | 1 | `fc-event-title` | components/common/canvas/calendar/fullcalendar.css | spa/components/common |
| `insight-*` | 1 | `insight-scroll-shadow` | chart-palette.css | spa/components/common |
| `nationality-*` | 1 | `nationality-select` | patient/profile.css | spa/components/patient |
| `contact-*` | 1 | `contact-link` | patient/home.css, patient/therapist-detail.css | spa/components/patient, spa/pages/patient |
| `mf-*` | 1 | `mf-case-count` | patient/home.css | spa/pages/patient |


The per-rule tables in section D show, for every selector, the first source files that use its classes.

### C6. `@apply` and arbitrary values

- **`@apply`: 0** anywhere.
- **Arbitrary utilities in `.tsx`: 1,170 distinct, 2,473 uses.** By kind:

| Kind | Distinct classes | Uses | Examples | Likely reason |
|---|---:|---:|---|---|
| arbitrary variant or property | 546 | 1146 | `[--site-hero-pt:0px]` `[&::-webkit-details-marker]:hidden` `min-[1101px]:flex-row` `min-[1101px]:items-baseline` `min-[1101px]:gap-1.5` | child-reaching variants (`[&>svg]:`, `*:`), data-attribute states, or properties with no utility |
| off-scale length / duration | 288 | 710 | `text-[22px]` `text-[15px]` `border-s-[3px]` `w-[18px]` `w-[35%]` | Filament/production pixel values that are not on the 0.25rem scale, or durations |
| other | 120 | 291 | `flex-[1_0_auto]` `leading-[1.3]` `leading-[1.2]` `leading-[1.7]` `before:content-['']` | mixed |
| CSS variable with no theme name | 72 | 114 | `shadow-[0_0_0_1px_var(--appt-today-ring),var(--shadow-card)]` `w-(--radix-popover-trigger-width)` `text-(--chart-peak-label)` `top-[calc(var(--sticky-header-h,0px)+3.75rem+1px)]` `max-h-[calc(var(--case-scroller-h,100dvh)-var(--sticky-header-h,0px)-7.25rem-3px)]` | a token exists as a raw variable but has no `@theme` name |
| raw colour | 59 | 98 | `hover:bg-[#eef5fa]` `hover:text-[#1a6b9e]` `aria-expanded:bg-[#eef5fa]` `aria-expanded:text-[#1a6b9e]` `border-[#f3f4f6]` | production hex copied into a class (L132 bans this in pages; kit/site exceptions) |
| grid template | 42 | 50 | `grid-cols-[9rem_1fr]` `grid-cols-[minmax(0,1fr)_auto_auto]` `sm:grid-cols-[minmax(7rem,11rem)_minmax(0,1fr)_auto_auto]` `grid-cols-[minmax(0,1fr)_1.25rem_minmax(0,1fr)]` `max-sm:grid-cols-[1.25rem_minmax(0,1fr)]` | multi-column templates with no utility |
| calc / min / max / clamp | 27 | 34 | `w-[min(100%_-_2.5rem,60rem)]` `w-[min(100%_-_2.5rem,46rem)]` `mb-[clamp(1.5rem,3vw,2rem)]` `text-[clamp(1.625rem,3.5vw,2.25rem)]` `before:start-[calc(50%-1px)]` | computed sizes (sticky offsets, fluid widths) |
| print points (pt) | 13 | 25 | `text-[9pt]` `text-[10pt]` `text-[11pt]` `text-[20pt]` `mb-[14pt]` | PDF templates sized in points |
| color-mix() tint | 3 | 5 | `bg-[color-mix(in_srgb,var(--muted)_40%,var(--background))]` `bg-[color-mix(in_srgb,#dc2626_4%,white)]` `hover:bg-[color-mix(in_srgb,#dc2626_8%,white)]` | tints; L132 says use `bg-primary/12` instead |


Files with the most arbitrary utilities: `spa/components/ui/sidebar.tsx` (138), `spa/pages/physio/settings/RemindersPreview.tsx` (78), `spa/components/common/NotificationRow.tsx` (72), `spa/components/common/AppointmentChain.tsx` (70), `spa/components/ui/calendar.tsx` (67), `spa/components/ui/field.tsx` (52), `spa/components/ui/input-group.tsx` (50), `spa/components/ui/alert-dialog.tsx` (50), `spa/components/ui/tabs.tsx` (48), `spa/components/ui/dropdown-menu.tsx` (44), `spa/components/common/SegmentedControl.tsx` (41), `spa/components/common/location/LocationCard.tsx` (40), `spa/components/common/FolderTile.tsx` (37), `spa/components/ui/command.tsx` (36), `spa/components/ui/avatar.tsx` (32). Stock shadcn files (`ui/sidebar.tsx`, `ui/calendar.tsx`, `ui/field.tsx`…) account for a large share; they are upstream code.

### C7. `!important`, `@layer`, child-reaching selectors

- **`!important`: 75 declarations** (34 SPA, 41 site):

| File | `!important` | Examples (line: selector → declaration) |
|---|---:|---|
| `documents/critical/css-gate.css` | 4 | 1: `html.tl-css-pending #root` → visibility:hidden!<br>108: `.tl-page-loader.is-leaving` → opacity:0!; visibility:hidden!; pointer-events:none! |
| `spa/components/common/loading/page-loader.css` | 3 | 111: `.tl-page-loader.is-leaving` → opacity:0!; visibility:hidden!; pointer-events:none! |
| `spa/styles/booking-public.css` | 7 | 121: `[data-portal='booking'] *, [data-portal='booking'] *::befor…` → animation-duration:0.01ms!; animation-iteration-count:1!; transition-…<br>128: `[data-portal='booking'] :is(.tlb-btn, .tlb-choice, .tlb-chi…` → transform:none!<br>229: `.tl-nav__locale-menu[hidden]` → display:none! |
| `spa/styles/patient-shell.css` | 5 | 1109: `[data-portal="patient"] .pshell *, [data-portal="patient"] …` → scroll-behavior:auto!; animation:none!; transition:none!<br>1132: `[data-portal="patient"][data-theme="dark"] .pshell:not([dat…` → color:#ffffff!<br>1137: `[data-portal="patient"][data-theme="dark"] .pshell:not([dat…` → color:#8bc5f2! |
| `spa/styles/patient/case-detail.css` | 2 | 233: `[data-portal="patient"] .cd-pain-chart-card__canvas-wrap ca…` → width:100%!; height:100%! |
| `spa/styles/patient/home.css` | 1 | 746: `[data-portal="patient"][data-theme="dark"] .pt-home .badge-…` → border-color:#28745e! |
| `spa/styles/patient/notifications.css` | 3 | 46: `[data-portal="patient"][data-theme="dark"] .pt-notif-list […` → background:#182744!<br>52: `[data-portal="patient"][data-theme="dark"] .pt-notif-list […` → background:#111c34!<br>57: `[data-portal="patient"][data-theme="dark"] .pt-notif-list […` → background:#284268! |
| `spa/styles/patient/profile.css` | 7 | 386: `[data-portal="patient"] .pt-input--error, [data-portal="pat…` → border-color:#ef4444!; box-shadow:0 0 0 3px rgba(239, 68, 68, 0.12)!<br>1560: `[data-portal="patient"] .pt-prof-page *, [data-portal="pati…` → scroll-behavior:auto!; animation:none!; transition:none!<br>1571: `[data-portal="patient"][data-theme="dark"] .pt-prof-page .p…` → color:#a8b7cc! |
| `spa/styles/reminders-skin.css` | 2 | 1088: `.rm-page *, .rm-page *::before, .rm-page *::after` → transition:none!; animation:none! |
| `spa/styles/site-chrome.css` | 1 | 899: `.tl-nav__menu-icon span, .tl-btn` → transition-duration:0.01ms! |
| `spa/styles/site/about.css` | 3 | 1067: `body:has(.tl-about-page) *, body:has(.tl-about-page) *::bef…` → animation-duration:0.01ms!; animation-iteration-count:1!; transition-… |
| `spa/styles/site/blog.css` | 3 | 1121: `.tl-blog-page *, .tl-blog-page *::before, .tl-blog-page *::…` → scroll-behavior:auto!; transition-duration:.01ms!; animation-duration… |
| `spa/styles/site/contact.css` | 8 | 312: `.tl-contact-honeypot` → position:fixed!; top:auto!; left:-10000px!; width:1px!; height:1px!; …<br>474: `.tl-contact-field input, .tl-contact-field select, .tl-cont…` → transition-duration:0.01ms! |
| `spa/styles/site/home.css` | 4 | 879: `.tl-ph-hero__fcard` → animation:none!<br>1955: `.tl-public-plans__limits` → color:var(--marketing-ink)!<br>2245: `[x-cloak]` → display:none! |
| `spa/styles/site/not-found.css` | 4 | 76: `[hidden]` → display:none!<br>1295: `*, *::before, *::after` → animation:none!; transition:none!; scroll-behavior:auto! |
| `spa/styles/site/phone-picker.css` | 2 | 133: `.flag-select__option[hidden]` → display:none!<br>198: `.flag-select__trigger` → transition-duration:0.01ms! |
| `spa/styles/site/policies.css` | 16 | 70: `.tl-visually-hidden` → position:absolute!; width:1px!; height:1px!; padding:0!; margin:-1px!…<br>325: `.tl-protection-list` → max-width:none!<br>447: `.tl-policy-plain-list` → max-width:none!; margin:0 0 1.6rem!; padding:0! |


- **`@layer`**: only `app.css` (base), `booking-public.css` (base + components), `print.css` (base), `site.css` (base), `site-chrome.css` and every `site/*.css` (components). **Every other file is unlayered**: 1,459 of the 1,639 SPA rules. In Tailwind 4, unlayered CSS beats any layered CSS (utilities included) whatever the specificity. Today these rules win over any utility on the same element; after conversion the utility will be the only thing left, so nothing changes **only if** the utility reproduces the full computed value. E5 covers this.
- **Child-reaching selectors** (counted after stripping pure scope prefixes such as `[data-portal="patient"]`, `html`, `[data-theme]`):

| File | Rules with a descendant/child part (after the scope prefix) | …that end on a bare element (`span`, `svg`, `p`, `> div`) | Sibling combinators |
|---|---:|---:|---:|
| `documents/critical/css-gate.css` | 3 | 0 | 0 |
| `spa/components/common/canvas/calendar/fullcalendar.css` | 87 | 3 | 0 |
| `spa/components/common/canvas/pain-map/painMap.css` | 1 | 0 | 0 |
| `spa/components/common/loading/logo-loader.css` | 1 | 0 | 0 |
| `spa/components/common/loading/page-loader.css` | 1 | 0 | 0 |
| `spa/pages/auth/login.css` | 31 | 3 | 0 |
| `spa/styles/admin.css` | 9 | 4 | 0 |
| `spa/styles/app.css` | 1 | 0 | 0 |
| `spa/styles/booking-public.css` | 24 | 13 | 1 |
| `spa/styles/panel-theme.css` | 18 | 0 | 2 |
| `spa/styles/patient-shell.css` | 41 | 17 | 0 |
| `spa/styles/patient/book-appointment.css` | 24 | 0 | 0 |
| `spa/styles/patient/case-detail.css` | 46 | 23 | 2 |
| `spa/styles/patient/home.css` | 106 | 7 | 1 |
| `spa/styles/patient/notifications.css` | 32 | 17 | 2 |
| `spa/styles/patient/profile.css` | 74 | 4 | 0 |
| `spa/styles/patient/therapist-detail.css` | 16 | 1 | 1 |
| `spa/styles/reminders-skin.css` | 41 | 29 | 4 |
| `spa/styles/settings-skin.css` | 44 | 2 | 0 |
| `spa/styles/site-chrome.css` | 38 | 21 | 0 |
| `spa/styles/site/about.css` | 37 | 22 | 0 |
| `spa/styles/site/blog.css` | 80 | 53 | 3 |
| `spa/styles/site/contact.css` | 30 | 23 | 2 |
| `spa/styles/site/errors.css` | 1 | 1 | 0 |
| `spa/styles/site/home.css` | 128 | 31 | 1 |
| `spa/styles/site/not-found.css` | 45 | 1 | 1 |
| `spa/styles/site/phone-picker.css` | 3 | 3 | 0 |
| `spa/styles/site/policies.css` | 38 | 27 | 1 |
| `spa/styles/templates-skin.css` | 92 | 17 | 0 |


---

## D. Sort every rule

### D1. Method

- **Parser:** PostCSS over all 45 CSS files (3,003 rule blocks; keyframe steps and `@theme` bodies are not counted as rules).
- **"Used by":** every word in `resources/js/**/*.{ts,tsx,js,mjs,html}` (tests excluded) and `app/**/*.php` was indexed; a selector's classes are looked up there. Third-party prefixes (`fc-`, `sd-`, `sv-`, `rdp`, `lucide`, `sonner`…) and the four built-at-runtime patterns from `CssReachabilityGuardTest:25-30` count as live.
- **Categories:**
  1. **Dead:** every class or id in every comma part of the selector is absent from the index, and no `prefix-${…}` / `__${…}` builder matches.
  2. **Allowed:** the block holds only custom properties (A5 row 1), or the file is a site sheet (L118) or `print.css` (L105).
  3. **Hard:** pseudo-elements, `:is/:where/:not/:has/:nth-*`, sibling combinators, three or more compounds after the scope, element or global selectors, third-party internals, `@container`, `@supports`, print, keyframe animation.
  4. **Needs token:** a declaration uses a raw colour, a `var(--x)` with no `@theme` name, or `color-mix()`.
  5. **Direct:** everything else.
- **"Proposed Tailwind":** generated per declaration (spacing by `px/4`, colours via the theme map, radius/shadow by theme value). **Every class was validated by Tailwind's own design system** (`@tailwindcss/node` `__unstable__loadDesignSystem` on `physio.css`); none were rejected. `font-size` maps to an arbitrary `text-[…]` on purpose (E4).
- **Risk:**
  - high = `!important`, a bare element in child position, `[data-slot]`/`[data-sidebar]` kit targets, third-party internals, or a file loaded by 3+ hosts;
  - medium = media/dark/pseudo-class variants, physical properties or `font-size`;
  - low = the rest.
- **Limits:** class strings built in variables outside `className`/`cn()` are found by the word index but not classified as utilities; dynamic class names may hide a few "dead" ones (none found); the proposed utilities are a starting point, and only a pixel diff proves equality.

### D2. Per-selector tables

One row per rule block, with columns Selector · What it does · Used by · Category · If converted · Proposed Tailwind · Token needed · Risk · Why hard:

- [D1 Shared foundation](react-css-to-tailwind-recon/D1-shared-foundation.md): `tokens.css`, `app.css`, palettes, themes, portal entries, critical CSS (144 rows).
- [D2 Physio skins, canvases, loaders](react-css-to-tailwind-recon/D2-physio-skins-and-canvas.md): `settings/templates/reminders-skin.css`, `fullcalendar.css`, `painMap.css`, SurveyJS, loaders (442 rows).
- [D3 Patient](react-css-to-tailwind-recon/D3-patient.md): `patient-tokens.css`, `patient-shell.css`, 6 page sheets (758 rows).
- [D4 Auth and Booking](react-css-to-tailwind-recon/D4-auth-booking.md): `login.css`, `booking-public.css` (295 rows).
- [D5 Site](react-css-to-tailwind-recon/D5-site.md): `site.css`, `site-chrome.css`, 8 page sheets (1,362 rows).
- [D6 Print](react-css-to-tailwind-recon/D6-print.md) (2 rows).

### D3. Dead rules (proof)

| File:line | Selector | Proof |
|---|---|---|
| `spa/styles/patient-shell.css:843` | `[data-portal="patient"] .pshell-account-menu__form` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/reminders-skin.css:1198` | `.tl-feature-lock__footnote` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/site/home.css:1393` | `.tl-feature-showcase__placeholder` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/site/home.css:1408` | `.tl-feature-showcase__placeholder-icon` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/site/home.css:1419` | `.tl-feature-showcase__placeholder-icon .tl-home-icon` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/site/home.css:1424` | `.tl-feature-showcase__placeholder-label` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/site/home.css:1432` | `.tl-feature-showcase__placeholder-file` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/site/home.css:3194` | `.tl-waiting-list__alert-title` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |
| `spa/styles/site/home.css:3203` | `.tl-waiting-list__alert-body` | class appears in no `.ts/.tsx/.html/.php` under `resources/js` or `app`, nor in `lang`, `tests`, `routes`; no `__${…}` or `prefix-${…}` builder exists for it |


Also not live in production: **`components/common/loading/logo-loader.css`** (90 lines, 10 rules). Its only importer, `LogoLoader.tsx`, is used only by the dev-only `/_components` showcase, and the file is absent from the production manifest. The site's hero uses its own copy (`site/home.css:3503-3589`).

### D4. Summary per file

Risk is per file (share of high-risk rows, `!important`, Hard share, physical properties). Effort counts the rules that would need work (excluding Allowed and Dead): small ≤ 30, medium ≤ 120, large > 120. "Layered?" = whether the file's rules sit in a cascade layer (unlayered rules beat utilities).

| File | Lines | Rules | Direct | Needs token | Allowed | Dead | Hard | Pages affected | Layered? | Risk | Effort |
|---|---:|---:|---:|---:|---:|---:|---:|---|---|---|---|
| `documents/critical/css-gate.css` | 154 | 19 | 7 | 2 | 4 | 0 | 6 | Inline `<style>` on Admin, Physio, Patient documents until first paint | **no** | high | small |
| `documents/critical/physio-theme.css` | 84 | 9 | 3 | 0 | 3 | 0 | 3 | Inline `<style>` on Admin, Physio documents (first paint theme) | **no** | medium | small |
| `spa/components/common/canvas/calendar/fullcalendar.css` | 652 | 89 | 0 | 0 | 4 | 0 | 85 | Physio Appointments (lazy chunk) | **no** | high | medium |
| `spa/components/common/canvas/pain-map/painMap.css` | 100 | 16 | 14 | 1 | 0 | 0 | 1 | Physio case pages, pain map modal (lazy chunk) | **no** | low | small |
| `spa/components/common/canvas/survey/survey-font.css` | 11 | 1 | 0 | 0 | 1 | 0 | 0 | Physio template editor and fill modals (lazy SurveyForm chunk) | **no** | low | small |
| `spa/components/common/canvas/survey/surveyjs-physio.css` | 27 | 4 | 3 | 0 | 1 | 0 | 0 | Physio template editor and fill modals (lazy SurveyForm chunk) | **no** | low | small |
| `spa/components/common/loading/logo-loader.css` | 90 | 10 | 7 | 1 | 0 | 0 | 2 | Dev-only `/_components` showcase (not in the production manifest) | **no** | medium | small |
| `spa/components/common/loading/page-loader.css` | 151 | 18 | 7 | 2 | 3 | 0 | 6 | Every React host (bundled into `main-*.css`): route loader and CSS gate | **no** | medium | small |
| `spa/pages/auth/login.css` | 972 | 122 | 58 | 31 | 3 | 0 | 30 | Auth: login, forgot, verify OTP, reset, 2FA, activate, confirm password (lazy `login-*.css`) | **no** | medium | medium |
| `spa/styles/admin.css` | 321 | 41 | 4 | 1 | 8 | 0 | 28 | All Admin pages | **no** | high | medium |
| `spa/styles/app.css` | 128 | 10 | 0 | 0 | 1 | 0 | 9 | Every React host (base) | yes | high | small |
| `spa/styles/appointment-palette.css` | 184 | 2 | 0 | 0 | 2 | 0 | 0 | Every React host (tokens); used by appointment chain, legend, calendar | **no** | high | small |
| `spa/styles/auth.css` | 16 | 1 | 0 | 0 | 1 | 0 | 0 | Auth host (entry) | **no** | low | small |
| `spa/styles/booking-public.css` | 1360 | 173 | 58 | 72 | 2 | 0 | 41 | Booking flow, booking manage/cancel | partly (170/173) | high | large |
| `spa/styles/booking.css` | 17 | 1 | 0 | 0 | 1 | 0 | 0 | Booking host (entry) | **no** | low | small |
| `spa/styles/chart-palette.css` | 145 | 5 | 1 | 0 | 4 | 0 | 0 | Every React host (tokens); charts; `.insight-scroll-shadow` heatmap | **no** | high | small |
| `spa/styles/dark-theme.css` | 162 | 2 | 1 | 0 | 1 | 0 | 0 | Admin, Physio, Patient in dark theme | **no** | high | small |
| `spa/styles/palette.css` | 105 | 1 | 0 | 0 | 1 | 0 | 0 | Every React host (raw palette) + inline on Admin/Physio | **no** | high | small |
| `spa/styles/panel-theme.css` | 228 | 33 | 5 | 8 | 9 | 0 | 11 | Admin and Physio shells (colored / white / dark themes) | **no** | high | small |
| `spa/styles/patient-shell.css` | 1145 | 143 | 63 | 58 | 1 | 1 | 20 | Patient shell on every Patient page | **no** | high | large |
| `spa/styles/patient-tokens.css` | 361 | 7 | 0 | 0 | 7 | 0 | 0 | Every Patient page (tokens) | **no** | low | small |
| `spa/styles/patient.css` | 19 | 0 | 0 | 0 | 0 | 0 | 0 | Patient host (entry, imports only) | — | low | small |
| `spa/styles/patient/book-appointment.css` | 203 | 27 | 15 | 8 | 0 | 0 | 4 | Patient Book appointment | **no** | low | small |
| `spa/styles/patient/case-detail.css` | 1057 | 146 | 58 | 64 | 6 | 0 | 18 | Patient Case detail, CaseExercisesModal | **no** | medium | large |
| `spa/styles/patient/home.css` | 807 | 111 | 35 | 49 | 1 | 0 | 26 | Patient Home | **no** | medium | medium |
| `spa/styles/patient/notifications.css` | 277 | 41 | 13 | 3 | 0 | 0 | 25 | Patient Notifications (shared NotificationsPage; dark theme only) | **no** | high | medium |
| `spa/styles/patient/profile.css` | 1579 | 216 | 75 | 82 | 0 | 0 | 59 | Patient Profile | **no** | high | large |
| `spa/styles/patient/therapist-detail.css` | 511 | 67 | 32 | 25 | 1 | 0 | 9 | Patient Therapist detail | **no** | low | medium |
| `spa/styles/physio.css` | 53 | 3 | 0 | 0 | 3 | 0 | 0 | Physio host (entry) | **no** | high | small |
| `spa/styles/print.css` | 49 | 2 | 0 | 0 | 2 | 0 | 0 | Every PDF (inlined by PrintLayout) | yes | low | small |
| `spa/styles/public.css` | 16 | 1 | 0 | 0 | 1 | 0 | 0 | Public host: appointment link, exercise share (entry) | **no** | low | small |
| `spa/styles/reminders-skin.css` | 1243 | 164 | 42 | 62 | 4 | 1 | 55 | Physio Reminders (and its feature-lock screen) | **no** | medium | large |
| `spa/styles/settings-skin.css` | 217 | 44 | 11 | 0 | 0 | 0 | 33 | Physio Settings (`data-settings-skin`, `#location-form`) | **no** | high | medium |
| `spa/styles/site-chrome.css` | 905 | 118 | 0 | 0 | 118 | 0 | 0 | Every site page except 404: nav, drawer, footer, `.tl-btn` | yes | high | small |
| `spa/styles/site.css` | 249 | 15 | 0 | 0 | 15 | 0 | 0 | Every site page except 404 (base, tokens, fonts) | partly (12/15) | high | small |
| `spa/styles/site/about.css` | 1076 | 150 | 0 | 0 | 150 | 0 | 0 | Site About | yes | medium | small |
| `spa/styles/site/blog.css` | 1136 | 158 | 0 | 0 | 158 | 0 | 0 | Site Blog index + article | yes | high | small |
| `spa/styles/site/contact.css` | 623 | 82 | 0 | 0 | 82 | 0 | 0 | Site Contact | yes | high | small |
| `spa/styles/site/errors.css` | 100 | 12 | 0 | 0 | 12 | 0 | 0 | Site 500/502/503 error pages | yes | medium | small |
| `spa/styles/site/home.css` | 3594 | 499 | 0 | 0 | 492 | 7 | 0 | Site Home | yes | high | small |
| `spa/styles/site/not-found.css` | 1521 | 204 | 0 | 0 | 204 | 0 | 0 | Site 404 (prerendered) | partly (203/204) | high | small |
| `spa/styles/site/phone-picker.css` | 203 | 27 | 0 | 0 | 27 | 0 | 0 | Site Home + Contact phone picker | yes | medium | small |
| `spa/styles/site/policies.css` | 675 | 97 | 0 | 0 | 97 | 0 | 0 | Site Policies | yes | high | small |
| `spa/styles/templates-skin.css` | 538 | 96 | 32 | 0 | 0 | 0 | 64 | Physio Templates (`data-templates-skin`); `#form-action-dialog` unscoped | **no** | high | medium |
| `spa/styles/tokens.css` | 719 | 16 | 0 | 0 | 12 | 0 | 4 | Every React host (shared `@theme`) | **no** | high | small |
| **Total (45 files)** | **23783** | **3003** | **544** | **469** | **1442** | **9** | **539** | | | | |


Totals by area:

| Area | Files | Lines | Rules | Direct | Needs token | Allowed | Dead | Hard |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| SPA (panels, auth, booking, loaders, canvases, critical) | 34 | 13,652 | 1,639 | 544 | 469 | 85 | 2 | 539 |
| Site | 10 | 10,082 | 1,362 | 0 (if converted: see appendix D5 "If converted") | 0 | 1,355 | 7 | 0 |
| Print | 1 | 49 | 2 | 0 | 0 | 2 | 0 | 0 |

---

## E. Things that change the look if converted carelessly

### E1. Physical properties and how they render in Arabic today

The SPA CSS has 13 physical declarations; the site has 66. `.tsx` has none (guarded). Nothing here is wrong in the panels; the site art keeps its English side in Arabic, as production does.

| File | Physical declarations | Examples (line: selector → property) | RTL handling today |
|---|---:|---|---|
| `documents/critical/css-gate.css` | 1 | 95: `.tl-page-loader.tl-page-loader--content` → left:var(--tl-page-loader-left) | Loader position from a variable set in JS; centred, so direction-neutral. |
| `spa/components/common/canvas/pain-map/painMap.css` | 1 | 4: `.pcd-pain-map-marker` → left:var(--pm-left) | Marker position on a body image: must stay physical (the image does not mirror). Correct. |
| `spa/components/common/loading/page-loader.css` | 1 | 91: `.tl-page-loader.tl-page-loader--content` → left:var(--tl-page-loader-left) | Same as css-gate.css. |
| `spa/pages/auth/login.css` | 5 | 349: `.tl-login[dir="ltr"] .tl-login__wrap--icon .tl-lo…` → padding-left:2.625rem<br>353: `.tl-login[dir="rtl"] .tl-login__wrap--icon .tl-lo…` → padding-right:2.625rem<br>357: `.tl-login[dir="ltr"] .tl-login__wrap--password .t…` → padding-right:2.75rem<br>361: `.tl-login[dir="rtl"] .tl-login__wrap--password .t…` → padding-left:2.75rem | Mirrored by explicit `[dir="rtl"]` rules for the input padding and text alignment. Correct in Arabic. |
| `spa/styles/patient-shell.css` | 4 | 116: `[data-portal="patient"] .pshell-sidebar__inner` → border-right-style:none<br>117: `[data-portal="patient"] .pshell-sidebar__inner` → border-left-style:none<br>118: `[data-portal="patient"] .pshell-sidebar__inner` → border-right-color:currentcolor<br>119: `[data-portal="patient"] .pshell-sidebar__inner` → border-left-color:currentcolor | `border-left/right-style:none` and `-color:currentcolor` reset both sides equally; direction-neutral. |
| `spa/styles/patient/notifications.css` | 1 | 223: `[data-portal="patient"][dir="rtl"] [data-pt~="row…` → text-align:left | Inside a `[dir=rtl]` rule; correct. |
| `spa/styles/site-chrome.css` | 5 | 138: `.tl-nav` → left:10%<br>220: `.tl-nav__links--desktop` → left:50%<br>481: `.tl-nav__menu-icon span` → left:0<br>559: `.tl-nav__mobile-menu` → right:0 | `left:50%` centring and `left:0;right:0` full-width bars: direction-neutral. `left:10%` decoration: not mirrored. |
| `spa/styles/site/about.css` | 18 | 477: `.tl-connection-map__node--patient` → left:4%<br>481: `.tl-connection-map__node--therapist` → right:4%<br>487: `.tl-connection-map__node--appointments` → left:50%<br>493: `.tl-connection-map__node--records` → right:2% | Decorative positions on the about art and timeline; not mirrored in Arabic. **Review**. |
| `spa/styles/site/contact.css` | 1 | 315: `.tl-contact-honeypot` → left:-10000px | `left:-10000px` off-screen honeypot; neutral. |
| `spa/styles/site/home.css` | 34 | 803: `.tl-ph-hero__fcard--appointments` → right:2%<br>808: `.tl-ph-hero__fcard--whatsapp` → right:34%<br>814: `.tl-ph-hero__fcard--session-notes` → right:3%<br>819: `.tl-ph-hero__fcard--patient-records` → right:30% | Decorative absolute positions (`right:2%`, `right:34%`…) on the hero and feature art. Not mirrored in Arabic: the art keeps its English side. Production does the same; **review, do not fix**. |
| `spa/styles/site/not-found.css` | 6 | 471: `.nf-game__tip-icon` → margin-right:2px<br>653: `.nf-stretch__toggle` → margin-left:-6px<br>676: `.nf-stretch__panel` → text-align:left<br>1392: `.nf-message` → margin-left:auto | `margin-left:auto;margin-right:auto` centring is neutral; `text-align:left`, `margin-left:-6px`, `margin-right:2px` stay physical. The Arabic 404 is served without `dir` (screenshot report), so it is LTR anyway. |
| `spa/styles/site/policies.css` | 2 | 417: `.tl-scenario-disclosure summary::after` → right:0.25rem<br>474: `.tl-policy-checklist li::before` → left:0 | Decorative/positioning; check in Arabic. |


To be pixel-identical, a physical declaration must become the **physical** utility (`pl-`, `left-`), not the logical one: `ps-` would flip in Arabic and change the page. Turning the site decorations into logical properties is a design change. Listed for you, not proposed (Q9).

### E2. Media and container queries

43 distinct media conditions. Only 7 map exactly to a Tailwind screen (`min-width` 640/768/1024 and the `tokens.css` `width >=` forms). `(max-width:767px)` equals `max-md:` at whole-pixel widths. Every other value needs an arbitrary variant or a named screen. There are **no `@container` queries in CSS**; `reminders-skin.css` declares `container: rm-page / inline-size` and `RecordTable.tsx` uses Tailwind container variants.

| Media condition | Rules | Files | Tailwind equivalent |
|---|---:|---:|---|
| `(max-width: 767px)` | 57 | 11 (fullcalendar.css, painMap.css, patient-shell.css, patient-tokens.css, …) | max-md: (equal at whole-pixel widths; differs only between 767 and 768) |
| `(max-width: 480px)` | 56 | 8 (fullcalendar.css, login.css, case-detail.css, about.css, …) | no screen: needs `max-[480.02px]:` or a named screen (`max-[480px]` is exclusive) |
| `(prefers-reduced-motion: reduce)` | 55 | 16 (css-gate.css, logo-loader.css, page-loader.css, login.css, …) | motion-reduce: |
| `(max-width: 600px)` | 53 | 2 (site-chrome.css, home.css) | no screen: needs `max-[600.02px]:` or a named screen (`max-[600px]` is exclusive) |
| `(max-width: 960px)` | 46 | 2 (profile.css, home.css) | no screen: needs `max-[960.02px]:` or a named screen (`max-[960px]` is exclusive) |
| `(prefers-reduced-motion: no-preference)` | 45 | 4 (site.css, about.css, blog.css, home.css) | motion-safe: |
| `(max-width: 768px)` | 38 | 4 (about.css, home.css, policies.css, templates-skin.css) | no screen: needs `max-[768.02px]:` or a named screen (`max-[768px]` is exclusive) |
| `(min-width: 768px)` | 30 | 10 (patient-shell.css, patient-tokens.css, book-appointment.css, case-detail.css, …) | md: (exact) |
| `(max-width: 1080px)` | 30 | 4 (site-chrome.css, site.css, about.css, policies.css) | no screen: needs `max-[1080.02px]:` or a named screen (`max-[1080px]` is exclusive) |
| `(max-width: 640px)` | 20 | 7 (patient-tokens.css, profile.css, therapist-detail.css, settings-skin.css, …) | no screen: needs `max-[640.02px]:` or a named screen (`max-[640px]` is exclusive) |
| `(hover: hover)` | 14 | 2 (booking-public.css, not-found.css) | no built-in variant (v4 `hover:` already wraps in `@media (hover:hover)`, so the wrapper is usually redundant; check each) |
| `(max-width: 430px)` | 12 | 3 (profile.css, home.css, phone-picker.css) | no screen: needs `max-[430.02px]:` or a named screen (`max-[430px]` is exclusive) |
| `(max-width: 380px)` | 12 | 2 (about.css, home.css) | no screen: needs `max-[380.02px]:` or a named screen (`max-[380px]` is exclusive) |
| `(max-height: 720px)` | 11 | 1 (login.css) | no direct variant (custom variant or keep as CSS) |
| `(min-width: 961px)` | 11 | 1 (home.css) | no screen: `min-[961px]:` |
| `(max-width: 1023px)` | 10 | 2 (admin.css, patient-shell.css) | max-lg: (same caveat) |
| `(min-width: 40rem)` | 10 | 1 (booking-public.css) | sm: (exact) |
| `(hover: hover) and (pointer: fine)` | 9 | 2 (about.css, policies.css) | no direct variant (custom variant or keep as CSS) |
| `(max-width: 719px)` | 9 | 1 (not-found.css) | no screen: needs `max-[719.02px]:` or a named screen (`max-[719px]` is exclusive) |
| `(max-width: 639px)` | 8 | 3 (admin.css, reminders-skin.css, blog.css) | max-sm: (same caveat) |
| `(max-width: 1100px)` | 7 | 2 (notifications.css, profile.css) | no screen: needs `max-[1100.02px]:` or a named screen (`max-[1100px]` is exclusive) |
| `(min-width: 1024px)` | 7 | 2 (blog.css, templates-skin.css) | lg: (exact) |
| `(max-height: 640px)` | 6 | 1 (login.css) | no direct variant (custom variant or keep as CSS) |
| `(max-width: 479px)` | 6 | 1 (blog.css) | no screen: needs `max-[479.02px]:` or a named screen (`max-[479px]` is exclusive) |
| `(max-width: 1120px)` | 5 | 1 (home.css) | no screen: needs `max-[1120.02px]:` or a named screen (`max-[1120px]` is exclusive) |
| `(hover: none) and (pointer: coarse)` | 4 | 1 (reminders-skin.css) | no direct variant (custom variant or keep as CSS) |
| `print` | 4 | 1 (policies.css) | print: |
| `(scripting: none)` | 3 | 1 (booking-public.css) | no direct variant (custom variant or keep as CSS) |
| `(min-width: 640px)` | 3 | 2 (patient-shell.css, blog.css) | sm: (exact) |
| `(min-width: 900px)` | 3 | 1 (blog.css) | no screen: `min-[900px]:` |
| `(max-width: 1199px)` | 2 | 1 (case-detail.css) | no screen: needs `max-[1199.02px]:` or a named screen (`max-[1199px]` is exclusive) |
| `(min-width: 641px) and (max-width: 1100px)` | 2 | 1 (notifications.css) | no direct variant (custom variant or keep as CSS) |
| `(max-width: 900px)` | 2 | 1 (site-chrome.css) | no screen: needs `max-[900.02px]:` or a named screen (`max-[900px]` is exclusive) |
| `(max-width: 860px)` | 2 | 1 (contact.css) | no screen: needs `max-[860.02px]:` or a named screen (`max-[860px]` is exclusive) |
| `(max-width: 899px)` | 2 | 1 (not-found.css) | no screen: needs `max-[899.02px]:` or a named screen (`max-[899px]` is exclusive) |
| `(width >= 48rem)` | 2 | 1 (tokens.css) | md: (exact) |
| `(width >= 64rem)` | 2 | 1 (tokens.css) | lg: (exact) |
| `(max-width: 359.98px)` | 1 | 1 (booking-public.css) | no screen: needs `max-[360px]:` or a named screen (`max-[359.98px]` is exclusive) |
| `(pointer: coarse), (any-pointer: coarse)` | 1 | 1 (patient-shell.css) | no direct variant (custom variant or keep as CSS) |
| `(max-width: 520px)` | 1 | 1 (about.css) | no screen: needs `max-[520.02px]:` or a named screen (`max-[520px]` is exclusive) |
| `(width <= 40rem)` | 1 | 1 (tokens.css) | no match: inclusive 640 (max-sm is < 640) |
| `(width <= 30rem)` | 1 | 1 (tokens.css) | no match (480, inclusive) |
| `(width >= 80rem)` | 1 | 1 (tokens.css) | xl: (exact) |


Two facts verified against the project's Tailwind:

- `max-[480px]:hidden` compiles to `@media (width < 480px)`. CSS `max-width: 480px` means `<= 480px`. An exact port of an inclusive `max-width: Npx` needs `max-[N.02px]:` (or a named screen such as `--breakpoint-…`). At exactly 480 px wide the two differ. The site plan (`phase2-plan.md:141`) assumed `max-[1080px]:` was inclusive; it is not.
- `md:` is `@media (width >= 48rem)` = `min-width: 768px` exactly; `max-md:` is `width < 48rem` (`< 768px`). It matches `max-width: 767px` except for widths between 767 and 768 (zoomed or fractional viewports).

### E3. Dark mode

Tailwind's `dark:` is `[data-theme="dark"]` (and descendants), the same attribute the CSS uses, so dark rules can be reproduced. Forms found:

| File | Rules under a dark selector | Selector forms seen |
|---|---:|---|
| `documents/critical/css-gate.css` | 1 | `html[data-theme='dark']` |
| `documents/critical/physio-theme.css` | 2 | `html[data-theme='dark']`, `[data-portal="physio"][data-theme='dark']` |
| `spa/components/common/canvas/calendar/fullcalendar.css` | 6 | `html[data-theme='dark'][data-portal='physio']` |
| `spa/components/common/canvas/pain-map/painMap.css` | 1 | `html[data-theme='dark'][data-portal='physio']` |
| `spa/styles/admin.css` | 4 | `[data-portal="admin"][data-theme="dark"]`, `[data-theme="dark"]` |
| `spa/styles/appointment-palette.css` | 1 | `[data-portal="physio"][data-theme="dark"]` |
| `spa/styles/chart-palette.css` | 2 | `[data-portal="physio"][data-theme="dark"]` |
| `spa/styles/dark-theme.css` | 2 | `[data-portal="physio"][data-theme="dark"]` |
| `spa/styles/panel-theme.css` | 3 | `[data-theme="dark"]`, `[data-portal="physio"][data-theme="dark"]` |
| `spa/styles/patient-shell.css` | 3 | `[data-portal="patient"][data-theme="dark"]` |
| `spa/styles/patient-tokens.css` | 1 | `[data-portal="patient"][data-theme="dark"]` |
| `spa/styles/patient/case-detail.css` | 24 | `[data-portal="patient"][data-theme="dark"]` |
| `spa/styles/patient/home.css` | 22 | `[data-portal="patient"][data-theme="dark"]` |
| `spa/styles/patient/notifications.css` | 15 | `[data-portal="patient"][data-theme="dark"]`, `[data-theme="dark"]` |
| `spa/styles/patient/profile.css` | 28 | `[data-portal="patient"][data-theme="dark"]` |
| `spa/styles/patient/therapist-detail.css` | 11 | `[data-portal="patient"][data-theme="dark"]` |
| `spa/styles/physio.css` | 1 | `[data-portal="physio"][data-theme="dark"]` |
| `spa/styles/reminders-skin.css` | 3 | `[data-portal="physio"][data-theme="dark"]` |
| `spa/styles/settings-skin.css` | 17 | `html:not([data-theme="dark"])` |
| `spa/styles/templates-skin.css` | 34 | `html:not([data-theme="dark"])`, `html[data-theme="dark"]` |
| `spa/styles/tokens.css` | 1 | `[data-portal="physio"][data-theme="dark"]` |


Gaps:

1. **`colored` and `white` themes have no variant.** Rules under `[data-theme="colored"]` / `[data-theme="white"]` (`panel-theme.css`, `physio-theme.css`, `patient-tokens.css`) need new `@custom-variant`s or must stay as token blocks.
2. `html:not([data-theme="dark"]) …` (all of `settings-skin.css` and `templates-skin.css` light rules) maps to Tailwind 4's `not-dark:` (`&:not(*:where([data-theme="dark"], [data-theme="dark"] *))`). That is equivalent for elements inside `<html>`.
3. Portal + theme combinations (`[data-portal="patient"][data-theme="dark"] .x`) need either a portal custom variant or the token route (keep the colour in a variable whose value changes per portal and theme). The token route keeps the shared kit identical across portals.
4. No `@media (prefers-color-scheme)` in the SPA; the site has no dark theme.

### E4. Root font size and `rem`

No file sets `html` or `:root` `font-size`, so `1rem = 16px` in every host, and Tailwind's `--spacing: 0.25rem` lands on 4 px steps. Any `px` or `rem` value on a 0.25 rem grid has an exact spacing utility; Tailwind 4 accepts fractional steps (`w-4.5` = 18 px, verified). Off-grid values (`0.35rem`, `0.85rem`, `0.6rem`…) need arbitrary values.

**Trap 1: font-size utilities carry line-height.** `text-sm` compiles to `font-size: var(--text-sm); line-height: var(--tw-leading, var(--text-sm--line-height))`. A CSS rule that sets only `font-size: 0.875rem` inherits its line-height; replacing it with `text-sm` silently changes the line-height. Exact ports use `text-[0.875rem]` (font-size only), or `text-sm` plus an explicit `leading-*` equal to today's computed value. The appendix proposes the arbitrary form for every `font-size`.

**Trap 2: `admin.css:41-47` changes `--text-label`, `--text-error` and `--radius-xl` for Admin at runtime.** A shared kit class `text-label` or `rounded-xl` therefore renders differently in Admin, which is intended. Conversions must keep reading those variables.

### E5. Cascade order: where a CSS rule overrides a utility today

1. **Unlayered skins and page sheets beat every utility.** 1,459 SPA rules are unlayered. Wherever they style an element that also carries utilities, the CSS value wins today. Removing the CSS lets the utility win, so the look changes unless the replacement reproduces the CSS value exactly.
2. **272 unlayered rules restyle kit elements from outside the kit** (`[data-slot=…]`, `[data-part=…]`, or a bare element in child position such as `[data-templates-skin] > header h1`). By file: `spa/styles/templates-skin.css` 81 · `spa/styles/settings-skin.css` 39 · `spa/styles/admin.css` 31 · `spa/styles/reminders-skin.css` 29 · `spa/styles/patient/case-detail.css` 24 · `spa/styles/patient/notifications.css` 21 · `spa/styles/patient-shell.css` 17 · `spa/styles/panel-theme.css` 9 · `spa/styles/patient/home.css` 7 · `spa/styles/patient/profile.css` 4 · `spa/components/common/canvas/calendar/fullcalendar.css` 3 · `spa/pages/auth/login.css` 3 · `documents/critical/physio-theme.css` 2 · `spa/styles/booking-public.css` 1 · `spa/styles/patient/therapist-detail.css` 1. By target:

| Kit element targeted | Unlayered rules | Files (rules) |
|---|---:|---|
| `(element selector in child position)` | 126 | fullcalendar.css (3), login.css (3), admin.css (4), booking-public.css (1), patient-shell.css (17), case-detail.css (23), home.css (7), notifications.css (16), profile.css (4), therapist-detail.css (1), reminders-skin.css (29), settings-skin.css (2), templates-skin.css (16) |
| `data-slot=button` | 13 | admin.css (6), settings-skin.css (4), templates-skin.css (3) |
| `data-slot=badge` | 8 | panel-theme.css (2), templates-skin.css (6) |
| `data-part=card` | 8 | templates-skin.css (8) |
| `data-slot=input-group` | 6 | admin.css (1), notifications.css (2), templates-skin.css (3) |
| `data-part=corner` | 6 | templates-skin.css (6) |
| `data-sidebar=sidebar` | 5 | physio-theme.css (2), panel-theme.css (3) |
| `data-slot=native-select` | 5 | admin.css (1), settings-skin.css (4) |
| `data-slot=toggle-group-item` | 5 | admin.css (2), notifications.css (3) |
| `data-slot=input` | 5 | admin.css (1), settings-skin.css (4) |
| `data-slot=card-skeleton` | 5 | templates-skin.css (5) |
| `data-slot=switch` | 4 | admin.css (2), settings-skin.css (2) |
| `data-slot=radio-pill` | 4 | admin.css (1), settings-skin.css (3) |
| `data-slot=textarea` | 4 | settings-skin.css (4) |
| `data-part=grid` | 4 | templates-skin.css (4) |
| `data-part=description` | 4 | templates-skin.css (4) |
| `data-part=body` | 4 | templates-skin.css (4) |
| `data-part=title` | 4 | templates-skin.css (4) |
| `data-slot=field-description` | 3 | admin.css (1), settings-skin.css (2) |
| `data-slot=switch-thumb` | 3 | settings-skin.css (3) |
| `data-part=toolbar` | 3 | templates-skin.css (3) |
| `data-part=main` | 3 | templates-skin.css (3) |
| `data-slot=checkbox` | 2 | admin.css (2) |
| `data-slot=skip-link` | 2 | admin.css (2) |
| `data-sidebar=trigger` | 2 | admin.css (2) |
| `data-slot=tabs-trigger` | 2 | admin.css (2) |
| `data-slot=section-nav-item` | 2 | admin.css (2) |
| `data-sidebar=menu-button` | 2 | panel-theme.css (2) |
| `data-slot=progress-indicator` | 2 | panel-theme.css (2) |
| `data-slot=label` | 2 | settings-skin.css (2) |
| `data-slot=soft-button` | 2 | settings-skin.css (2) |
| `data-slot=table-head` | 2 | settings-skin.css (2) |
| `data-slot=table-row` | 2 | settings-skin.css (2) |
| `data-part=search` | 2 | templates-skin.css (2) |
| `data-slot=input-group-control` | 2 | templates-skin.css (2) |
| `data-part=create` | 2 | templates-skin.css (2) |
| `data-part=accent` | 2 | templates-skin.css (2) |
| `data-part=actions` | 2 | templates-skin.css (2) |
| `data-part=more` | 2 | templates-skin.css (2) |
| `data-slot=alert-dialog-title` | 2 | templates-skin.css (2) |
| `data-sidebar=content` | 1 | admin.css (1) |
| `data-sidebar=footer` | 1 | admin.css (1) |
| `data-slot=alert-dialog-cancel` | 1 | admin.css (1) |
| `data-slot=tabs-content` | 1 | admin.css (1) |
| `data-slot=tabs-list` | 1 | admin.css (1) |
| `data-slot=stat-card-label` | 1 | admin.css (1) |
| `data-slot=tabs-scroll` | 1 | admin.css (1) |
| `data-slot=dialog-overlay` | 1 | case-detail.css (1) |
| `data-slot=native-select-icon` | 1 | settings-skin.css (1) |
| `data-slot=phone-dial` | 1 | settings-skin.css (1) |
| `data-slot=radio-pill-group` | 1 | settings-skin.css (1) |
| `data-slot=table` | 1 | settings-skin.css (1) |
| `data-slot=table-cell` | 1 | settings-skin.css (1) |
| `data-slot=table-header` | 1 | settings-skin.css (1) |
| `data-slot=filter-menu-button` | 1 | settings-skin.css (1) |
| `data-slot=input-end` | 1 | settings-skin.css (1) |
| `data-slot=input-group-addon` | 1 | templates-skin.css (1) |
| `data-slot=empty` | 1 | templates-skin.css (1) |
| `data-part=badges` | 1 | templates-skin.css (1) |
| `data-slot=dropdown-menu-trigger` | 1 | templates-skin.css (1) |


   These are the hardest conversions. The kit takes no `className` (L131, `ComponentKitGuardTest`), so each override becomes an opt-in variant or prop on a shared component (`PageHeader`, `Button`, `Input`, `Badge`, `Card`, `Switch`…). The default must stay byte-identical for every other page and portal.
3. **Utilities overridden by name:** `settings-skin.css:55` `html:not([data-theme="dark"]) [data-settings-skin] .text-muted-foreground:not([data-state]) { color: var(--gray-500) }`. On the Physio Settings page, every `text-muted-foreground` (a kit utility) is grey-500, not the token. Removing this rule changes the Settings page; converting it needs a Settings-scoped variant.
4. **`pt-section` collision:** `HomePage.tsx:138` `<section className="pt-section therapists-section">` gets both the BEM rule and Tailwind's `pt-section` utility (`padding-top: var(--spacing-section)`); `patient/home.css:320-325` cancels it with `padding-top: 0` (comment says so). Renaming the class during conversion removes the need for that line.
5. **Booking is layered:** `booking-public.css` sits in `@layer components`, so utilities already beat it. The scan found 30 places where a booking element has both a `tlb-*` class and a utility touching the same property (`tlb-btn` + `w-full`, `tlb-alert` + `mt-0`, `tlb-pill` + `text-xs`…); the utility wins there today. Removing those CSS properties changes nothing at those 30 places.
6. **Global `html`/`body` rules gated by classes:** `login.css:8,12-13` (`body.auth-theme-gradient`, `html/body.tl-fit-viewport`, set by `useAuthDocument.ts:13-14`), `patient-shell.css:1015` (`html.pshell-sheet-open`), `site/home.css:2249,3342` (`html.tl-modal-open`, `html.tl-success-modal-open`). Utilities cannot reach `html`/`body` from a component; these stay as CSS or move to `document.documentElement.classList` + a token.
7. **`survey-font.css` overrides `--font-sans` on `:root`** while the SurveyForm chunk is loaded. After the chunk loads, every Tailwind `font-sans` on that page uses the Survey font stack (no IBM Plex Sans Arabic fallback). Pre-existing. Convert with care: moving it changes Arabic text on template pages.

### E6. Shared components and portal-split CSS

Physio, Patient and Admin must stay pixel-identical after conversion. Shared code whose styling is split across files or portals:

| Class | Shared component(s) using it | Styled in | Hosts that load those files |
|---|---|---|---|
| `is-active` | components/common/loading/ContentLoader.tsx, components/common/loading/CssGate.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css, spa/styles/booking-public.css, spa/styles/patient/profile.css, spa/styles/site-chrome.css, spa/styles/site/home.css | Booking, Patient, Site:home, Site:about, Site:policies, Site:contact, Site:blog, Site:errors |
| `tl-logo-loader` | components/common/loading/LogoLoader.tsx | spa/components/common/loading/logo-loader.css, spa/styles/site/home.css | Site:home |
| `tl-logo-loader--overlay` | components/common/loading/LogoLoader.tsx | spa/components/common/loading/logo-loader.css, spa/styles/site/home.css | Site:home |
| `tl-logo-loader__sr-only` | components/common/loading/LogoLoader.tsx | spa/components/common/loading/logo-loader.css, spa/styles/site/home.css | Site:home |
| `tl-logo-loader__frame` | components/common/loading/LogoLoader.tsx | spa/components/common/loading/logo-loader.css, spa/styles/site/home.css | Site:home |
| `tl-logo-loader__img` | components/common/loading/LogoLoader.tsx | spa/components/common/loading/logo-loader.css, spa/styles/site/home.css | Site:home |
| `tl-logo-loader__img--base` | components/common/loading/LogoLoader.tsx | spa/components/common/loading/logo-loader.css, spa/styles/site/home.css | Site:home |
| `tl-logo-loader__img--reveal` | components/common/loading/LogoLoader.tsx | spa/components/common/loading/logo-loader.css, spa/styles/site/home.css | Site:home |
| `insight-scroll-shadow` | components/common/insights/HeatmapTable.tsx | spa/styles/chart-palette.css | Admin, Physio, Patient, Auth, Booking, Public |
| `tl-brand-mark` | components/common/loading/BrandMark.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `tl-brand-mark__frame` | components/common/loading/BrandMark.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `tl-brand-mark__img` | components/common/loading/BrandMark.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `tl-brand-mark__img--reveal` | components/common/loading/BrandMark.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `tl-page-loader` | components/common/loading/ContentLoader.tsx, components/common/loading/CssGate.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `is-leaving` | components/common/loading/ContentLoader.tsx, components/common/loading/CssGate.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `tl-page-loader__inner` | components/common/loading/ContentLoader.tsx, components/common/loading/CssGate.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `tl-page-loader__label` | components/common/loading/ContentLoader.tsx, components/common/loading/CssGate.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `tl-page-loader--content` | components/common/loading/CssGate.tsx | documents/critical/css-gate.css, spa/components/common/loading/page-loader.css | JS-imported / inline (see C1) |
| `pt-notif-selectall` | pages/shared/NotificationsPage.tsx | spa/styles/patient/notifications.css | Patient |


Shared pages and shells:

- **`pages/shared/NotificationsPage.tsx`** (Physio + Patient): Patient dark styling lives in `patient/notifications.css` (41 rules); Physio has none.
- **`pages/shared/templates/TemplatesPage.tsx`** (Physio + Admin): the skin (`templates-skin.css`, 96 rules) loads only in Physio (`physio.css:4`). Admin renders the same component without the skin. `#form-action-dialog` rules (`templates-skin.css:465-524`) are not gated by `[data-templates-skin]`, so they apply on any Physio page that renders that dialog.
- **`panel-theme.css`**: shared by Admin and Physio shells (colored/white/dark).
- **`dark-theme.css`**: Admin, Physio and Patient dark tokens.
- **Loaders:** `ContentLoader`, `CssGate`, `BrandMark` are styled twice, by `page-loader.css` (bundled) and by `documents/critical/css-gate.css` (inline before the bundle loads). Both copies must change together. The generic `is-active` state class is styled in 6 files (loaders, `booking-public.css`, `patient/profile.css`, `site-chrome.css`, `site/home.css`).
- **Auth components** (`components/auth/*`) are styled only by `login.css` (single host).

---

## F. Guards, tests and baselines

### F1. Existing guards that touch styling

| Guard | Scans | Checks | Mode | Reads CSS? | Status on HEAD |
|---|---|---|---|---|---|
| `InlineStylesGuardTest` | `spa/**/*.tsx` (skips tests, `pages/_dev/`) | `/(?<![-:\w.])style=\{/`. Pages: 0. Kit allow-list (`:35-44`): BrandMark 1, LogoLoader 1, Calendar 1, PainMapImage 1, `ui/toggle-group` 1, `ui/sidebar` 3, `ui/sonner` 1, `ui/progress` 1; parity-exempt `shells/physio/GlobalPopups.tsx`; stale entries fail | strict | no | pass |
| `DesignSystemContractGuardTest` | pages, shells, `site/pages` (tsx) | raw `button/input/select/textarea`; no `className` on 24 kit names (`:81-106`); page `className` only layout allow-list (`:390`); no `tm-/fi-/laralcn-` or page prefixes (`:400`); icons sized by kit (`:470`) | strict | no | **4 tests fail**: raw controls 88, page prefixes 124 (booking `tlb-*`), non-layout classes 488 (e.g. `TherapistDetails.tsx`), icon sizing 25 |
| `DesignSystemTokenGuardTest` | `spa/**/*.{ts,tsx,css}` | old token names, `--color-*` in CSS, `[color-mix(` outside `ui/` (`:505`), shadcn token block values, `@custom-variant dark` (`:394`), WCAG contrast of primary and status colours, Badge soft tones, no solid status fills in pages/shells/site | strict | **yes** | **1 fails**: `DataTable.tsx` `[color-mix(…)]` |
| `PortalTokenGuardTest` | spa tsx + `spa/components/**/*.css` (not `spa/styles`), site/mail/print | hex/rgb/hsl = 0; only allow-listed files declare `--primary` (`:151-163`); dark sidebar tokens complete | strict | **yes** (`spa/styles/*.css` is **not** in the hex scan) | pass |
| `CssReachabilityGuardTest` | `resources/js` css/tsx/html + `app/**/*.php` | every `var(--x)` read is defined; canvas CSS classes are rendered somewhere | strict | **yes** (canvas CSS only for classes) | pass |
| `LogicalDirectionClassGuardTest` | spa + site `.tsx` | no `ml/mr/pl/pr`, `text-left/right`, `rounded-l/r` | strict | no | pass |
| `ComponentKitGuardTest` | `components/common/**` | no `className`/`style` props; required kit names exist | strict | token-name test reads CSS | **1 fails**: `common/Button.tsx`, `common/Ltr.tsx` |
| `DataDisplayPrimitiveGuardTest` | 8 data-display kit files | built on shadcn primitives; no `[color-mix(` | strict | no | **1 fails**: `DataTable.tsx` |
| `PageMarkupRatchetTest` + `page-markup-ceilings.php` | `spa/pages` | ceilings: bare `<p>` 102, bare `<span>` 60, classless `<div>` 7, variant ternaries 7, SettingsSection in modals 5 | ratchet (both directions) | no | **fails**: classless_divs 9 > 7 |
| `UiDebtGuardTest` | spa ts/tsx (+ `public/css/filament` line count) | `tm-`, `fi-`, `laralcn-`, page prefixes = 0; Filament CSS lines = 0; no `@import` of `public/css/filament` | strict | partly | **fails**: `page_prefixes` 128 |
| `ShellSidebarGuardTest` | `panel-theme.css`, `critical/physio-theme.css` | `[data-sidebar="sidebar"]` selectors, no `[data-shell-sidebar]` | strict | **yes** | pass |
| `EmptyStateComponentGuardTest`, `FilamentRemovedGuardTest`, `BladeFreeGuardTest` | paths | no `public/css/filament`, `resources/css`, `public/css` | strict | paths | pass |
| `TranslationSourceGuardTest` | `site/`, `mail/`, `print/` strict; `spa/` report mode | no JSX text or literal copy props; every `t()` key exists | strict + ratchet | no | **2 fail**: `kit.save` missing in en/ar (`SubjectiveInfoPage.tsx`); `hardcoded_props` 2 > 0 |
| `scripts/check-build-budget.mjs` (CI, after build) | `public/build` | raw bytes: total 6.5 MB, single file 1.75 MB, main JS 860 KB, **portal CSS 150,000**, site pages per sheet | strict | built CSS | **fails** (B6) |
| Oxlint (`.oxlintrc.json`) | `resources/js` | no styling rule, no CSS linting | — | no | — |

**No guard stops a new `.css` file, a new `import './x.css'`, a new `@import` into a portal sheet, or new rules in an existing sheet.** `spa/styles/*.css` is also outside the hex scan.

### F2. Proposed guard (not written)

`tests/Unit/Architecture/StylingSourceGuardTest.php`, same style as the existing guards (PHP reading the source, as the CSS guards already do):

1. **CSS file allow-list, exact paths.** A new `.css` under `resources/js` fails unless listed. The list follows A5 once Q1-Q6 are answered: token files (`tokens.css`, `palette.css`, `chart-palette.css`, `appointment-palette.css`, `dark-theme.css`, `patient-tokens.css`, portal entries), `app.css`, `print.css`, site sheets (L118), critical CSS (`documents/critical/*`), and canvas overrides (`fullcalendar.css`, `surveyjs-physio.css`, `survey-font.css`, `painMap.css`) if Q4 says so.
2. **Content rules for token files:** only custom-property declarations inside `:root`, `[data-portal…]`, `[data-theme…]`, `[dir…]` blocks, plus `@theme`, `@custom-variant`, `@utility`, `@font-face` and `@keyframes` (per Q3).
3. **Ratchet for the rest** (`tests/Unit/Architecture/css-rule-ceilings.php`, generated from this recon): rule count per legacy file, which may only fall; lower the ceiling in the same change. A file that reaches 0 is removed from the list, and its import fails afterwards.
4. **Import guard:** `import '….css'` in `.ts/.tsx` only from an allow-listed list of files (today 8 importers, C1); `@import` in portal entries only to allow-listed paths.
5. **Static inline styles:** extend `InlineStylesGuardTest` so a kit entry must be dynamic. An object literal with only literal values fails even in allow-listed files ("static: use a class").
6. **Extend the hex scan to `spa/styles/**`** except the token files.
7. Optional: ban `@apply` (Q6) and new unlayered rules targeting `[data-slot]` (stops new kit overrides).

Start it in report mode (print counts, assert only "no new file") for one pass, then switch to strict, as `TranslationSourceGuardTest` did for `spa/`.

### F3. Baselines (before anything changes)

All in Docker. Pest used its own DB name `therapist_testing_cssrecon` after checking no other run was live.

| Check | Command | Result |
|---|---|---|
| TypeScript | `docker exec -w /var/www/html myproject-renderer-1 npx tsc --noEmit` | **exit 1, 10 errors in 6 files**: `lib/api/physio/exercises.ts(205,82)` and `(230,82)` TS18047; `lib/booking/design.test.ts(84,43)` and `lib/booking/mobile.test.ts(2,30)` TS2591 (`node:fs` types); `pages/physio/patients/case/session/CaseSessionPanel.tsx(84,41)`, `(87,27)`, `(89,66)`, `(89,93)` TS2339 (`never`); `pages/physio/settings/LocationFormModal.tsx(178,54)` TS6133; `pages/physio/settings/booking/logic.ts(4,5)` TS6196 |
| Vitest, full | `docker exec -w /var/www/html -e NODE_ENV=test myproject-renderer-1 npx vitest run --config vitest.config.ts` | Quiet run (nothing else running): **43 failed, 2,426 passed, 1 skipped (2,470); 12 of 307 files failed**; 1,576.8 s. Failing files: `physio/Subscription.test.tsx` 24, `physio/AppointmentsPage.test.tsx` 7, `renderer/registry/marketing.test.ts` 2 (marketing.home en/ar), `site/enhance/clinic/scene.test.ts` 2, and 1 each in `lib/i18n/messages.test.ts`, `physio/IncomeStatementPage`, `physio/Patients`, `physio/exercises/PhysioExercisesPage`, `physio/patients/CaseDetailPage`, `…/session/SessionExercisesSection`, `physio/settings/ProfileTab`, `shells/physio/GlobalPopups`. A first run that overlapped Pest also had 43 failures; the sets differ by two flaky tests (`AiUsage` › clears every filter…, `clinic scene` › keeps every planted foot…). **Without `CI=true` Vitest writes missing snapshots**: it added 112 lines to `renderer/registry/__snapshots__/print.test.ts.snap` (`appointments-schedule` has no committed snapshot); the file was restored from `HEAD`. With `CI=true` those two tests fail instead (expected CI-mode total: 45 failures). Phase 2 runs Vitest with `CI=true`. |
| Architecture guards | `docker exec -e PEST_DB_DATABASE=therapist_testing_cssrecon myproject-app-1 php artisan test --compact tests/Unit/Architecture` | **11 failed, 104 passed** (334 assertions), 20.3 s. Failing: `ComponentKitGuardTest` › every stage 2 component exists and no component accepts a className or style prop · `DataDisplayPrimitiveGuardTest` › data display components use theme tokens, not color-mix tints · `DesignSystemContractGuardTest` › pages and shells use the design system controls / pages do not use tm-, fi-, laralcn-, or page-only prefixes / pages only use layout allowlist classNames / pages size icons through the kit, not on the Heroicon · `DesignSystemTokenGuardTest` › code uses the shadcn token names, not the pre-shadcn ones · `PageMarkupRatchetTest` › page markup counts match their ceilings · `TranslationSourceGuardTest` › every t() key used in react exists in lang/en and lang/ar / hardcoded copy props in the spa stay at or below their ceiling · `UiDebtGuardTest` › every ui debt count is 0 |
| Pest, full, run 1 | `docker exec -e PEST_DB_DATABASE=therapist_testing_cssrecon myproject-app-1 php artisan test --compact --parallel --processes=4 --testsuite=Unit,Feature` | **16 failed, 35 skipped, 5,980 passed** (34,888 assertions), 430.4 s |
| Pest, full, run 2 | same | **16 failed, 35 skipped, 5,980 passed** (34,888 assertions), 538.9 s. Same 16 tests |
| Build budget | `node scripts/check-build-budget.mjs` (reads `public/build`) | **FAILED** (B6) |

The 16 Pest failures (identical in both runs): the 11 architecture tests above, plus 5 Feature tests:

- `Feature\Api\PhysioSessionExercisesTest` › only accepts exercises the therapist may assign: `Class "Database\Factories\Domains\Exercises\Models\ExerciseFactory" not found`
- `Feature\Api\PhysioSessionExercisesTest` › can switch the exercise on update and refuses a duplicate: 422 "The selected exercise is invalid."
- `Feature\Api\PhysioSettingsTest` › returns the WhatsApp reminder preview data with the settings: `FeatureAccessService is marked final` (Mockery partial mock)
- `Feature\Api\LoginSpaTest` › hands the login page the maintenance notice only while maintenance mode is on: notice is `null`
- `Feature\Api\PhysioAssignedTemplatesTest` › rejects a nested answer with 422 and still saves a flat multiselect array: 500, `Array to string conversion` at `SurveyJsTemplateMapper.php:620`

None of the 5 Feature failures relates to CSS. A Phase 2 batch is "green" when these exact counts do not get worse.

### F4. Screenshot baseline plan

**Tool.** Playwright Chromium (`. /home/user/playwright-verify/env.sh`). The sample script is `/home/user/playwright-verify/css-recon/baseline-shots.mjs` (outside the repo, next to the other shot tools). The scan that produced sections C to E and the appendices is in the same folder: `css-recon.cjs` (scan → `recon.json`), `gen-appendix.cjs` (appendices + `stats.json`), `fill.cjs` + `report.tpl.md` (this report's tables). Re-run them after each Phase 2 batch to watch the counts fall. It works like this:

- **GET only.** For live pages, every non-GET request is answered locally with 204. Panel pages are served from fixtures: the saved `/login` document, with the portal CSS and bootstrap swapped, and `/api/**` answered from JSON fixtures wrapped in `{ data }`. No session, no DB, no Redis.
- Waits for `networkidle` on fixture pages, `load` + 2.5 s on live pages. Full-page PNG at height 900.
- Records `dir`, `lang`, `data-theme`, page height, horizontal scroll, page errors and attempted writes in `report.json`.

**Sample captured now** (40 PNGs, 0 page errors, 0 write requests):

| Page | Portal | Widths | Locales | Themes | Result |
|---|---|---|---|---|---|
| `/en/home`, `/ar/home` | Site | 390, 768, 1024, 1440 | en, ar | light (site has no dark) | 200; `dir` ltr/rtl; heights 5,512 to 8,228 px |
| `/{en,ar}/css-recon-missing-page` | Site 404 | same | en, ar | light | 404 page renders; **the Arabic URL serves the 404 with no `dir` and in English** (pre-existing; check before diffing) |
| `/login` (locale swapped in the bootstrap) | Auth | same | en, ar | — | 200; Arabic RTL renders. The **Cloudflare Turnstile widget animates**: mask `.tl-login__turnstile` in diffs |
| `/physio-dashboard/patients/profile` (fixtures) | Physio | same | en, ar | colored, dark | `h1` "Sample Patient" in all 16; RTL and dark verified by eye |

**Full baseline for Phase 2** (capture right before each batch, from the same build, on a quiet machine):

- Dimensions: widths 390, 768, 1024, 1440 · `en` + `ar` · themes per portal: Physio and Admin `colored`, `white`, `dark`; Patient `colored`/light and `dark`; Site, Auth, Booking, Public light only.
- **Admin** (30 routes): dashboard, admins, therapists, therapist-details, patients, patient-detail, exercises, exercise-details, exercise-library-import, templates, subscription-plans (+ view-mode, plan-details), billing, whish-pay, company-expenses, analytics, ai-usage, ai-brief-limits, leads, contact-submissions, storage, system-activity, system-errors, whatsapp-messages, settings, seeds, blog-posts (+ create/edit), blog-categories (+ create/edit), notifications.
- **Physio** (20 routes): dashboard, income-statement, analysis, reminders (+ locked feature screen), notifications, subscription (plan + history tabs), settings (every tab, incl. location form), exercises (+ details), templates (+ create/editor with SurveyJS), patients list, profile, medical-history, subjective-info, cases, case (overview, assessments with pain map, sessions at 1280+), session, case-documents, patient appointments, appointments (month, week, day, agenda below 1024).
- **Patient** (6 routes): home, profile, notifications, therapist detail, case detail (+ exercises modal), book appointment.
- **Auth** (8): login, forgot-password, verify-reset-otp, reset-password, two-factor-challenge, activate, confirm-password, email/verify.
- **Booking** (3): `/book/:slug/:step` (every step: landing, location, time, details, code, done, taken), `/booking/:token`, `/booking/:token/cancel/:kind`.
- **Public** (3): `/map/:code`, `/contact/:code`, `/e/:token`.
- **Site** (9): home, about, policies, contact, blog index, blog article, 404, 500/502/503 (prerendered files).
- **PDF**: one per print template via the renderer group (pixel diff of the PDF raster).
- **States per page**:
  - open modals (FormModal, ConfirmModal, Drawer, the template action dialog `#form-action-dialog`);
  - empty states (true empty and filtered empty);
  - error states (`ErrorState`);
  - form errors (422 fixture);
  - loading skeletons (fixture delay);
  - mobile menu / sheet open (patient `pshell-sheet-open`, site drawer, physio sidebar sheet);
  - hover and focus-visible on one control per kit type;
  - the CSS gate frame (`html.tl-css-pending`).
- **How:**
  - Fixtures for every `/api/**` call per page (extend the `profile` pattern; one fixture file per page).
  - Admin/Patient need no session with fixtures.
  - Mask live widgets (Turnstile, clocks, `now`-based dates: freeze time with `page.clock`).
  - Diff with `pixelmatch`, threshold 0, per batch.
  - Images stay git-ignored and are deleted after the batch passes.

---

## G. Plan

### G1. Batches, lowest risk first

Every batch: same build before and after; screenshot diff target **0 changed pixels** on its pages × 4 widths × 2 locales × themes; F3 counts must not get worse; `npm run budget` must not get worse than the batch-0 baseline.

| # | Batch | Files | Pages affected | Expected CSS change (raw, minified; from the scan) | Check |
|---|---|---|---|---|---|
| 0 | **Preconditions** (no visual change): (a) answer Q1-Q12; (b) **scope Tailwind sources per portal** (`@source not` the other portals' pages/components in each portal sheet, or `source(none)` + explicit lists as the site does) so new utilities land only where used; (c) build the full screenshot harness (F4) and capture the baseline; (d) add the guard (F2) in report mode | portal entries, test file | all portals | Portal sheets shrink (today each holds the whole SPA's utilities). Must be proved by a 0-pixel diff of **every** page, since a missed source drops a class | full F4 baseline diff; `CssReachabilityGuardTest`; budget |
| 1 | **Dead CSS** | `patient-shell.css:843`, `reminders-skin.css:1198`, `site/home.css:1393-1432, 3194-3203`; decide `logo-loader.css` (Q8) | none visible | about −1 KB (+ −1 KB if `logo-loader.css` goes) | 0-pixel diff on Patient shell, Physio Reminders, Site Home; search proof in D3 |
| 2 | **Tokens into the theme** (no visual change): `@theme inline` names for the variables the later batches use (`--pt-*`, `--patient-shell-*`, `--shell-*`, `--tl-panel-*`, skin colours); `@custom-variant`s for `colored`, `white` (and portal variants if Q5 says so); named screens for inclusive breakpoints (E2); add new names to `lib/cn.ts` `extendTailwindMerge` | `tokens.css`, `patient-tokens.css`, `app.css`, `lib/cn.ts` | none (names unused until later) | about 0 (unused theme names emit nothing in `@theme inline`) | 0-pixel diff, all portals; `DesignSystemTokenGuardTest`; `cn.test.ts` |
| 3 | **Shared kit and loaders.** Move kit overrides into opt-in variants/props (E5.2), one kit component at a time, starting with `Button`, `Badge`, `Card`, `Input`/`Textarea`/`Switch`. Then `page-loader.css` and `css-gate.css` together. `painMap.css` (14 Direct), `surveyjs-physio.css` (3 Direct) | `components/common/**`, `components/ui/**` (with `// app:` comments), the skins' `[data-slot]` rules | every portal (shared kit) | Physio: −2 to −4 KB; loaders about −2 KB, but +0 to +2 KB of utilities **per sheet** | Diff **every** portal (Admin, Physio, Patient identical); kit Vitest; `ComponentKitGuardTest` |
| 4 | **Physio skins and canvases**: `settings-skin.css` (44), `templates-skin.css` (96; scope `#form-action-dialog` first), `reminders-skin.css` (164); `fullcalendar.css` only if Q4 says convert | 3 skins (+ canvas) | Physio Settings, Templates (+ Admin Templates check), Reminders, Appointments | Physio sheet −36 KB (skins); +22 KB utilities per sheet without batch 0 | Diff Physio pages × colored/white/dark; Admin Templates unchanged |
| 5 | **Patient**: `patient-shell.css` first (143), then pages smallest first: `book-appointment` (27), `notifications` (41; check Physio notifications unchanged), `therapist-detail` (67), `home` (111), `case-detail` (146), `profile` (216) | patient files | every Patient page | Patient sheet −110 KB of plain CSS; +57 KB utilities (into the Patient sheet only if batch 0 is done) | Diff Patient pages × light/dark × en/ar; NotificationsPage in Physio |
| 6 | **Auth and Booking**: `login.css` (122), `booking-public.css` (173; already layered) | 2 files | Auth (8 routes), Booking (3 routes, all steps) | Auth lazy −19 KB / +21 KB utilities; Booking −20 KB / +16 KB | Diff with Turnstile masked; booking steps from fixtures |
| 7 | **Admin**: `admin.css` component rules (31 kit overrides) → admin variants (per Q5); `panel-theme.css` sidebar paint | 2 files | every Admin page; Physio shell (shared `panel-theme`) | Admin −4 KB / +2 KB | Diff Admin × 3 themes; Physio shell unchanged |
| 8 | **Public site (last; only if Q2 says convert)**: `site-chrome.css`, then pages from the smallest (`errors`, `not-found`, `policies`, `contact`, `about`, `blog`, `home`). Keep production class names that JS hooks need (`is-open`, `hero-ready`, `nf-*` data hooks) | 10 files | SEO pages | Site sheets are built per page with `source(none)`; the change depends on overlap. Budgets per page are pinned (`check-build-budget.mjs:56-62`) | Diff every site page × en/ar × 4 widths; Lighthouse baseline (`npm run lighthouse:baseline`); prerendered 404/5xx |

Expected bundle effect with **no** batch-0 scoping, as measured by the scan (exact per-file numbers below): plain CSS removed ≈ 223 KB in total (each file only from its own sheet), utilities added ≈ 138 KB **to each of the six portal sheets**. Admin would grow by about 130 KB, Patient by about 29 KB net. With batch 0, each portal gets only its own utilities, and the totals fall.

| File | Plain CSS removable (minified source, bytes) | Removed from | New utilities a 1:1 port would emit | Their CSS (bytes, added to **each** portal sheet) |
|---|---:|---|---:|---:|
| `documents/critical/css-gate.css` | 2119 | Inline `<style>` on Admin, Physio, Patient documents until … | 29 | 2072 |
| `documents/critical/physio-theme.css` | 635 | Inline `<style>` on Admin, Physio documents  | 6 | 471 |
| `spa/components/common/canvas/calendar/fullcalendar.css` | 15163 | Physio Appointments  | 101 | 13232 |
| `spa/components/common/canvas/pain-map/painMap.css` | 1354 | Physio case pages, pain map modal  | 12 | 578 |
| `spa/components/common/canvas/survey/surveyjs-physio.css` | 318 | Physio template editor and fill modals  | 4 | 174 |
| `spa/components/common/loading/logo-loader.css` | 1038 | Dev-only `/_components` showcase  | 6 | 447 |
| `spa/components/common/loading/page-loader.css` | 2142 | Every React host  | 0 | 0 |
| `spa/pages/auth/login.css` | 18959 | Auth: login, forgot, verify OTP, reset, 2FA, activate, conf… | 152 | 21867 |
| `spa/styles/admin.css` | 4452 | Admin | 28 | 2056 |
| `spa/styles/app.css` | 844 | Admin, Physio, Patient, Auth, Booking, Public | 7 | 556 |
| `spa/styles/booking-public.css` | 20634 | Booking | 152 | 15936 |
| `spa/styles/chart-palette.css` | 467 | Admin, Physio, Patient, Auth, Booking, Public | 1 | 944 |
| `spa/styles/dark-theme.css` | 6905 | Admin, Physio, Patient | 0 | 0 |
| `spa/styles/panel-theme.css` | 3709 | Admin, Physio | 19 | 1962 |
| `spa/styles/patient-shell.css` | 26589 | Patient | 253 | 24880 |
| `spa/styles/patient/book-appointment.css` | 3310 | Patient | 28 | 1827 |
| `spa/styles/patient/case-detail.css` | 18781 | Patient | 96 | 7231 |
| `spa/styles/patient/home.css` | 15208 | Patient | 48 | 3548 |
| `spa/styles/patient/notifications.css` | 5739 | Patient | 34 | 2342 |
| `spa/styles/patient/profile.css` | 33344 | Patient | 157 | 16563 |
| `spa/styles/patient/therapist-detail.css` | 9403 | Patient | 27 | 1955 |
| `spa/styles/reminders-skin.css` | 18594 | Physio | 162 | 12288 |
| `spa/styles/settings-skin.css` | 5537 | Physio | 34 | 3428 |
| `spa/styles/templates-skin.css` | 12297 | Physio | 71 | 7183 |
| `spa/styles/tokens.css` | 309 | Admin, Physio, Patient, Auth, Booking, Public | 3 | 235 |
| **Total** | **227850** (222.5 KB) | | | **141775** (138.5 KB) per sheet × 6 sheets |


(The "removable" column counts the minified source of rules that are not Allowed; Allowed token blocks stay. "New utilities" counts classes that are not in today's built portal sheets, de-duplicated across files in table order.)

### G2. Open questions (numbered)

1. **Q1 Rule.** The repo rule (`theralink.mdc`) does not ban CSS files (A2, A5). Is the "Tailwind only" rule written somewhere outside the repo, or should it be added to `theralink.mdc` as part of Phase 2? Please give its exact wording, because the guard (F2) will enforce that text.
2. **Q2 Site.** L118 requires production class names in `spa/styles/site/<page>.css`, and the landing-page Phase 2 approved verbatim copies (Q2 of that track). Is the public site in scope at all, or does it stay as CSS? It is 10,082 lines, 1,362 rules.
3. **Q3 `@font-face` and `@keyframes`.** The rule is silent. Allowed to stay as CSS (in `app.css`/`tokens.css`), or move keyframes into `@theme` as `--animate-*`?
4. **Q4 Third-party overrides.** FullCalendar (`fullcalendar.css`, 85 Hard rules on FC internals), SurveyJS, the pain map: allowed to stay (L143 implies it), or convert what is ours (the `appt-*` classes) and keep only the FC/SurveyJS internals?
5. **Q5 Portal-scoped component rules.** L133 says portals differ only by `--primary` (+ Physio theme/sidebar). The admin prompt allows admin-scoped component rules in `admin.css`. Which wins? If component differences per portal are allowed, should they become portal variants (`admin:`), kit props, or stay as scoped CSS?
6. **Q6 `@apply`.** Silent today (0 uses). Allowed in a converted file, or banned?
7. **Q7 Screenshots.** L139 says "No browser, Playwright or screenshots". This recon and the Phase 2 checks need them. Keep the exception for this track only, or change L139?
8. **Q8 `logo-loader.css` and `LogoLoader`.** Used only by the dev showcase in production. Delete both, or keep the dev component?
9. **Q9 RTL on the site.** Decorative art keeps its English side in Arabic (E1), and the Arabic 404 URL renders English with no `dir`. Out of scope (pixel-identical), or fix separately?
10. **Q10 Budget.** The CSS budget fails today on every portal sheet. Is batch 0's per-portal source scoping in scope for this track, or should the budget be re-based first?
11. **Q11 Failing guards.** 11 architecture tests already fail on HEAD (F3); 7 are styling guards. Fix them before Phase 2 (so a batch can be judged by "guards green"), or judge batches by "no new failures"?
12. **Q12 Exactness vs clean scale.** Many values are off the 0.25 rem grid (`0.35rem`, `0.85rem`, `13px`). Pixel-identical means arbitrary values (`mt-[0.35rem]`). Accept arbitrary values in the kit, or add named tokens for the repeated ones? A list of repeats can be produced from the appendices.
13. **Q13 `text-muted-foreground` override on Settings** (`settings-skin.css:55`) and **`survey-font.css`'s global `--font-sans`** (E5.3, E5.7): keep the current look exactly (pixel-identical), or treat them as bugs and fix in a separate change?

### G3. Risks

1. **Cascade inversion.** Unlayered CSS wins today; after conversion the utility is all that is left. A half-converted rule (some properties moved, some left) can flip which value wins. Convert a selector's declarations all at once, and delete the CSS rule in the same commit.
2. **Shared kit drift.** 272 rules restyle kit elements from outside. Turning them into variants touches components that every portal uses; a changed default breaks pixel identity elsewhere. Diff all three portals for every kit change.
3. **Bundle growth and budget.** Without per-portal source scoping, every converted rule adds its utilities to all six portal sheets (G1 table). The budget already fails.
4. **Breakpoint off-by-one.** Tailwind arbitrary `max-[N]` is exclusive; production CSS is inclusive. Use `.02px` offsets or named screens.
5. **Line-height drift.** `text-sm`-style utilities set line-height; use arbitrary font sizes or explicit `leading-*`.
6. **Theme variants missing.** `colored`/`white` themes have no Tailwind variant; dark+portal combinations need tokens or new variants.
7. **Critical CSS duplication.** Loader styles exist twice (inline critical + bundle); they can drift if only one is converted.
8. **Hooks that look like style classes.** Site JS (`enhance/*.ts`) toggles `is-open`, `hero-ready`, `is-revealed`, `nf-*`; Patient shell toggles `html.pshell-sheet-open`; auth toggles `tl-fit-viewport`. Renaming these breaks behaviour, not just looks.
9. **Translation and RTL.** Arabic font fallback depends on `--font-sans`; `survey-font.css` changes it per page.
10. **Shared workspace.** Builds and test DBs are shared with other sessions. The Vitest run in F3 overlapped a Pest run and took 32 min with timeouts; baseline numbers must come from quiet runs.
11. **Screenshots flake.** Turnstile, clocks, realtime sockets (`networkidle` never settles unless `/broadcasting` is stubbed), fonts loading late. Mask and stub as in F4.

---

STOP. Phase 1 ends here. Nothing was converted. Phase 2 waits for your answers to Q1-Q13 and your approval.
