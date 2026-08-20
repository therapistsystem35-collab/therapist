# Physio Panel UI/UX Audit — Phase 1 Recon

**Date:** 2026-08-20
**Scope:** Physio (therapist) Filament panel only — `app/Filament/Physio/**`, `resources/views/filament/physio/**`, `public/css/filament/Physio/**`. Admin and Patient panels are explicitly out of scope for this pass.
**Status:** Read-only recon — **STOP GATE**. No files were modified. Findings only, itemized for individual approval before any implementation task is scoped.
**Method:** Every recommendation below is grounded in a query against the `ui-ux-pro-max` skill's local guideline database (`.claude/skills/ui-ux-pro-max/scripts/search.py`), cited inline as `[Q#]`. Query log is in the Appendix. All inventoried values (colors, radii, font sizes, class names) were read from the actual repo files, not inferred.

---

## Executive summary

The Physio panel has a real design-token foundation (`--physio-*` custom properties in `public/css/filament/Physio/physio-panel.css`) and a genuinely good sidebar (shared LaralCN shell, clear active-state treatment, WCAG-compliant touch targets). The problems are consistency and drift, not absence of a system:

1. **Colors:** one confirmed WCAG AA failure (`#9ca3af` body text, 2.54:1), a second borderline failure (`#ef4444` danger text, 3.76:1), and three different "danger red" hex values in use instead of the one `--physio-danger` token.
2. **Cards:** the panel's own corner-radius token (`--physio-radius-card: 0.875rem`) is re-declared under five different local names (`--radius-card`, `--pac-radius`, `--si-radius`, `--ed-radius` ×2) across five separate stylesheets instead of being referenced once — plus 25+ stray radius values outside any token.
3. **Sidebar/Navigation:** the sidebar itself (shared LaralCN shell) is in good shape. The regression is icon-library mixing *inside* physio-authored views — the same "plus" glyph renders as a Heroicon in one partial and a Tabler webfont glyph in another.
4. **Typography:** no declared type scale — 56 distinct `font-size` values and 8 `font-weight` values (including non-standard 450/650/850) across the panel's page stylesheets.
5. **General:** button components are fragmented across 15+ unrelated class prefixes, and — most notably — **11 physio-authored blade files already contain Tailwind responsive utility classes** (`md:hidden`, `xl:table-cell`, etc.), which appears to violate this project's stated Filament convention of raw `@media`/`@container` only. This is flagged, not silently fixed.

Nothing below proposes a redesign. Every fix is "make the existing token/pattern win everywhere," consistent with the project's established conventions.

---

## 1. Colors

### Palette in use (as declared)

`public/css/filament/Physio/physio-panel.css:1-33`

| Token | Light | Dark (unreachable — see G-5) |
|---|---|---|
| `--physio-primary` | `#1a6b9e` | — |
| `--physio-primary-hover` | `#155a7f` | — |
| `--physio-success` | `#1a6b9e` *(= primary)* | — |
| `--physio-danger` | `#dc2626` | — |
| `--physio-muted` | `#6b7280` | `#94a3b8` |
| `--physio-text` | `#0f172a` | `#f8fafc` |
| `--physio-surface` | `#ffffff` | `#0f172a` |
| `--physio-border` | `#e5e7eb` | `rgba(148,163,184,.15)` |

`PhysioPanelProvider.php:44-49` sets Filament's own `primary`/`success` to the same `#1A6B9E`. Note `success` and `primary` are the identical hex value — there is no distinct "success green"; the panel's semantic success color *is* its brand blue. This is an existing, deliberate choice (confirmed by the recent "green ECG heartbeat" work being a *separate*, unrelated brand-motion change, not a panel recolor) — noted for awareness, not flagged as a defect.

### Skill guidance

`[Q1]` domain=color — WCAG: "Minimum 4.5:1 ratio for normal text… Bad: #999 on white (2.8:1)."
`[Q3]` domain=product, "healthcare medical clinic patient dashboard" — 3/3 healthcare product profiles converge on **clinical blue + calm/health green + accessible contrast** as the expected palette shape, which matches this panel's blue-primary approach.

### Contrast measurements (computed against WCAG relative-luminance formula)

| Pair | Ratio | Needs | Result |
|---|---|---|---|
| `#9ca3af` on `#ffffff` (row numbers, case-cause subtext) | 2.54:1 | 4.5:1 | **FAIL** |
| `#EF9F27` on `#ffffff` (on-hold status dot, non-text) | 2.17:1 | 3:1 | **FAIL** |
| `#ef4444` on `#ffffff` ("DELETE" confirm text) | 3.76:1 | 4.5:1 | **FAIL** |
| `#6b7280` (`--physio-muted`) on `#ffffff` | 4.83:1 | 4.5:1 | Pass |
| `#374151` on `#ffffff` | 10.31:1 | 4.5:1 | Pass |
| `--physio-danger` `#dc2626` on `#ffffff` | 4.83:1 | 4.5:1 | Pass |
| `#639922` (active status dot, non-text) | 3.44:1 | 3:1 | Pass |
| `--physio-primary` `#1a6b9e` on `#ffffff` | 5.77:1 | 4.5:1 | Pass |

### Hardcoded hex instead of tokens

193 raw hex matches across 19 physio blade files (print/export views excluded from the count below as a separate, lower-priority context). The pattern repeats: Tailwind's default gray scale (`#9ca3af`, `#6b7280`, `#374151`, `#111827`, `#f9fafb`, `#f3f4f6`, `#e5e7eb`) is retyped by hand instead of referencing `--physio-muted` / `--physio-border` / `--physio-text`. Notably `#111827` (used repeatedly for heading text) is a *different* near-black than the actual `--physio-text` token (`#0f172a`) — two "almost-black" text colors coexist.

Three distinct "danger red" values are in circulation instead of the one `--physio-danger` token:
- `#dc2626` — the token itself (correct)
- `#b91c1c` — `templates/edit-template.blade.php` (6 occurrences)
- `#ef4444` — `patients/livewire/case-session-panel.blade.php` (the delete-confirmation modal, including the contrast-failing "DELETE" text)

`patients/partials/cases-list-section.blade.php:127-146` defines four case-status colors (`#3B6D11`/`#639922` active, `#854F0B`/`#EF9F27` on-hold, `#6b7280`/`#9ca3af` closed) entirely inline via `style="color:…"` — not tied to any token, and inconsistent casing (`#EF9F27` uppercase vs. the rest lowercase). This is the *same file* that uses proper CSS classes (`cl-toolbar`, `pp-btn-primary`) for its toolbar three lines above — the table rows are the outlier, not the file's general approach.

### Findings table — Colors

| # | Issue | Skill-backed recommendation | Proposed fix |
|---|---|---|---|
| C-1 | `#9ca3af` used as real body text (row numbers, case-cause subtext) fails WCAG AA at 2.54:1 | `[Q1]`/`[Q4]`: "Minimum 4.5:1 for normal text; #999-class grays on white are the canonical bad example" | Replace with `--physio-muted` (`#6b7280`, 4.83:1) wherever `#9ca3af` is used as text (not as a decorative dot) |
| C-2 | `#EF9F27` on-hold status dot fails the 3:1 non-text minimum (2.17:1) | `[Q4]` non-text/UI-component contrast rule | Darken to a value ≥3:1 on white, e.g. `#B8791F`-range, or pair with a higher-contrast outline ring |
| C-3 | `#ef4444` "DELETE" confirmation text fails AA (3.76:1) in the session-delete modal | `[Q1]` 4.5:1 minimum for normal text | Swap to `--physio-danger` (`#dc2626`, 4.83:1) — also fixes F-2 below in the same edit |
| C-4 | Three different "danger red" hex values in play (`#dc2626` token, `#b91c1c` in edit-template, `#ef4444` in case-session-panel) | `[Q3]` healthcare palettes converge on one alert-red role, not several | Standardize all danger/destructive text and icons on `--physio-danger` |
| C-5 | `#111827` used repeatedly as a near-black text color, distinct from the actual `--physio-text` token (`#0f172a`) | Token-based systems (all `[Q3]` results) define one foreground color per surface | Replace `#111827` occurrences with `var(--physio-text)` |
| C-6 | Case-status colors (`#3B6D11`/`#639922`, `#854F0B`/`#EF9F27`, closed grays) are inline `style=` hex, untied to any token, inconsistent hex casing | `[Q3]` — status/semantic colors should be defined once, referenced everywhere | Promote to named tokens (e.g. `--physio-status-active`, `--physio-status-hold`) alongside the existing `--physio-*` set |
| C-7 | Widespread hand-retyped Tailwind gray-scale hex (`#9ca3af`, `#6b7280`, `#374151`, `#f9fafb`, `#e5e7eb`, etc.) instead of the panel's own CSS variables | General token-consistency guidance across all `[Q3]`/`[Q5]` results | Sweep physio blade files to reference `--physio-muted` / `--physio-border` / `--physio-text` instead of retyped hex (mechanical, high file count — worth scoping as its own task) |

---

## 2. Cards

### Inventory

The panel has one shared card primitive, `.physio-section-card` (`physio-panel.css:288-309`): `border-radius: 1rem`, `border: 1px solid var(--physio-border)`, `box-shadow: var(--physio-shadow-card)`, `padding: 1.5rem`. This is used for top-level page sections.

Below that, each page defines its **own** local card system, each with its own radius variable:

| File | Local radius var | Value |
|---|---|---|
| `physio-panel.css` | `--physio-radius-card` | `0.875rem` |
| `Pages/patients.css` | `--radius-card` | `var(--physio-radius-card, 0.875rem)` *(correctly references the shared token)* |
| `Pages/subscription.css` | `--radius-card` | `0.875rem` *(re-declares the same value under the same name, but independently — not a reference)* |
| `Patient/patientSubjectiveInfo.css` | `--si-radius` | `0.875rem` |
| `Patient/patientAppointmentsChain.css` | `--pac-radius` | `0.875rem` |
| `Pages/exercise-details.css` (×2 declarations) | `--ed-radius` | `0.875rem` |

All six land on the identical `0.875rem` value today — but there is no single source of truth. Changing the panel's card radius requires editing six files by hand; `patients.css` is the only one that actually references the shared token.

Outside these named tokens, raw `border-radius` values scattered across page CSS include (top of frequency): `8px` (74×), `999px`/`99px`/`9999px` pill shapes (82× combined), `12px` (41×), `0.75rem`=12px (31×), `10px` (30×), `0.5rem`=8px (23×), `6px` (21×), `18px`, `16px`, `20px`, `14px`, `2px`, `0.65rem`, `0.55rem`, `9px`, `0.9rem`, `0.375rem` — over 25 distinct non-token values, several of which (`8px` vs `0.5rem`, `12px` vs `0.75rem`, `14px` vs `0.875rem`) are the *same* size expressed two different ways.

Focus-ring color drift: most focus/active rings use `rgba(26, 107, 158, …)` (the physio primary), but one set uses `rgba(59, 130, 246, 0.2)` — generic Tailwind `blue-500`, not the panel's own primary blue.

### Skill guidance

`[Q5]` domain=style, "card component consistency corner radius shadow padding data dense dashboard" → matched profile `data-dense-dashboard` (BI/Analytics), explicitly relevant to a data-heavy clinical panel: `--card-padding: 12px`, `font-size-small: 12px`, "compact card design," and calls for named **Design System Variables** rather than per-component literals — i.e., exactly the token-consolidation this panel is missing.

### Findings table — Cards

| # | Issue | Skill-backed recommendation | Proposed fix |
|---|---|---|---|
| K-1 | Card corner radius is defined under 5 different local variable names (`--radius-card`, `--pac-radius`, `--si-radius`, `--ed-radius` ×2) instead of one shared token, even though all currently resolve to the same `0.875rem` | `[Q5]`: data-dense dashboards should expose named, reusable Design System Variables | Point every local var at `var(--physio-radius-card)` (as `patients.css` already correctly does) instead of re-declaring the literal |
| K-2 | 25+ distinct non-token `border-radius` values across page stylesheets, including duplicate expressions of the same size (`8px`/`0.5rem`, `12px`/`0.75rem`) | `[Q5]` | Consolidate onto a small radius scale (e.g. sm/md/lg mapped to the existing `8px`/`12px`/`0.875rem` cluster) exposed as tokens |
| K-3 | One focus/active-ring color set uses generic Tailwind `blue-500` (`rgba(59,130,246,…)`) instead of the panel's own primary blue | `[Q3]` — one brand color per surface | Replace with `rgba(26, 107, 158, …)` to match `--physio-primary` |
| K-4 | `.physio-section-card` (shared token-based card) coexists with numerous per-page card variants that don't reference it (`pp-*`, `pcd-*`, `mh-*`, etc. — each page's own card class) | `[Q5]` | Not a blocking issue on its own — flagged so a future consolidation task can decide which page-specific cards should adopt `.physio-section-card` vs. remain intentionally distinct |

---

## 3. Sidebar / Navigation

### Structure (as implemented)

`PhysioPanelProvider.php:51` sets `->navigation(false)` — Filament's built-in sidebar is disabled entirely. The actual sidebar is a **shared** component: `resources/views/filament/physio/laralcn/shell-open.blade.php` assembles `x-laralcn.sidebar` from `resources/views/filament/shared/laralcn/*` partials (`sidebar-brand-button`, `sidebar-nav-groups`, `sidebar-account-footer`). **This sidebar shell is not physio-specific** — it's shared infrastructure also used by other panels, so any change here should be scoped as a separate, cross-panel task rather than folded into physio-only fixes, per the audit's scope rule.

Two dead physio-only files exist and are **not referenced anywhere**: `resources/views/filament/physio/sidebar-brand.blade.php` and `sidebar-footer.blade.php` (confirmed via repo-wide grep — zero includes). These appear to predate the LaralCN shell migration. Not a UI/UX issue per se, but noted since they'd mislead anyone editing "the sidebar" expecting these files to be live.

**Grouping:** flat — no `navigationGroup` is set on any Physio page, so all items render in a single ungrouped list. **Icons:** all `navigationIcon` declarations are outline Heroicons (`heroicon-o-*`), one weight, consistent — except `TemplatesList` and `Subscription` both use the identical icon `heroicon-o-rectangle-stack` for two different nav destinations. **Active state:** `physio-panel.css:225-241` gives the active item a background tint, bold label, and a 3px left accent bar via `::before` — a clear, unambiguous "you are here" signal. **Labels:** all Title Case ("Patients", "Appointments", "Exercises", "Templates", "Subscription", "Analytics", "Settings") except **"My Income"**, which breaks the noun-only labeling convention with a first-person possessive (also the most recently touched nav item, per `git log`: "some my income fixes").

**Touch targets:** sidebar `[data-sidebar='menu-button']` has `min-height: 2rem` (32px) — comfortably clears the WCAG 2.2 minimum.

**Icon-library mixing (the real finding):** the shared sidebar itself uses Heroicons consistently. But *inside* physio's own page content, two icon systems coexist: the `<x-physio.icon>` component (`resources/views/components/physio/icon.blade.php`) maps names to Heroicons, while `PhysioPanelProvider.php:127-132` conditionally loads a **Tabler icon webfont** on `physio-dashboard/patients*` routes, and four files under `patients/folders/` and `pages/partials/add-patient-modal.blade.php` use it directly (`<i class="ti ti-plus">`, `ti-files`, etc.). Concretely: `add-patient-modal.blade.php` renders a "plus" icon as `<i class="ti ti-plus">` (Tabler), while `cases-list-section.blade.php` renders a "plus" icon as `<x-physio.icon name="plus">` (Heroicon) — the same glyph, two different icon technologies, in the same patient-management flow.

### Skill guidance

`[Q7]` domain=ux, "sidebar navigation active state indicator" → "Do: Highlight active nav item with color/underline… Severity: Medium" — **the panel already does this correctly** (left accent bar + tint + bold), confirmed compliant, no fix needed.
`[Q8]` domain=ux, "touch target size" → WCAG 2.2 AA requires ≥24×24 CSS px — **the sidebar passes** (32px).
`[Q10]` domain=icons, "icon library consistency" → guideline `icon-context-accessibility`: *"Keep one visual family per surface… Use \[fallback library] only as a consistent fallback."* This directly names the Tabler/Heroicon mixing as the pattern to avoid.

### Findings table — Sidebar / Navigation

| # | Issue | Skill-backed recommendation | Proposed fix |
|---|---|---|---|
| S-1 | Same "plus" glyph renders via Heroicons (`<x-physio.icon>`) in some patient-flow partials and via Tabler webfont (`<i class="ti ti-plus">`) in others | `[Q10]`: "Keep one visual family per surface" | Migrate the 4 Tabler-icon files (`subjective-info`, `appointments-chain`, `medical-history`, `add-patient-modal`) to `<x-physio.icon>`/Heroicons and drop the conditional Tabler webfont render hook once unused |
| S-2 | `TemplatesList` and `Subscription` nav items share the identical icon (`heroicon-o-rectangle-stack`) | `[Q10]` — icons should be distinguishable per destination | Give one of the two a different, semantically closer icon (e.g. `heroicon-o-credit-card` for Subscription) |
| S-3 | "My Income" nav label breaks the noun-only Title Case convention used by every other item | Labeling-consistency principle underlying `[Q7]`'s "no visual/verbal inconsistency" guidance | Rename to "Income" for parity with "Patients", "Appointments", etc. (confirm no copy/analytics dependency first — this label was touched most recently) |
| S-4 | Two dead, unreferenced physio-only sidebar files (`sidebar-brand.blade.php`, `sidebar-footer.blade.php`) remain in the tree from before the LaralCN shell migration | — (dead-code observation, not a skill-guidance item) | Delete once confirmed unused (already verified via grep in this recon) — low risk, but flagged separately since it's cleanup, not UI/UX |
| S-5 *(shared, scope note only)* | The sidebar shell itself is shared across panels, not physio-specific | — | Any structural sidebar change (grouping, layout) should be scoped as a cross-panel task, not bundled into physio-only work |

---

## 4. Typography

### Inventory

No font-family override exists for the physio panel (inherits Filament's default). No `--font-size-*` or type-scale tokens are declared anywhere in `physio-panel.css` or the page stylesheets — every heading/label/body size is a literal, set per component.

Across the panel's page-level CSS (`Pages/*.css` + `Patient/*.css` + `physio-panel.css`): **56 distinct `font-size` values**, top of frequency: `13px` (138×), `12px` (104×), `11px` (99×), `0.875rem` (71×), `14px` (69×), `0.75rem` (40×), `0.8125rem` (34×), `10px` (22×), `0.72rem` (17×)... down to one-off values like `1.65rem`, `0.55rem`. Units are mixed freely — `14px` and `0.875rem` are the same size expressed two ways, as are `12px`/`0.75rem` and `13px`/`0.8125rem`/`0.82rem` (three spellings of ~13px).

**`font-weight`:** 400, 500, 600, 700, 800 appear as expected, but also **450, 650, and 850** — non-standard intermediate weights that most variable-font stacks will round unpredictably, and that don't map to any named weight (regular/medium/semibold/bold). `physio-panel.css:170` uses `font-weight: 850` for every page title.

The one shared piece of type hierarchy that *does* exist: `physio-panel.css:161-183` defines a common `.physio-dashboard__title` / `*-page__title` selector group (`1.55rem`, weight 850) and a matching `__subtitle` group (`0.93rem`, `--physio-muted`) — page titles are consistent with each other. The fragmentation is below that level, inside each page's body content.

### Skill guidance

`[Q9]` domain=typography, "coherent type scale heading hierarchy" — all 3 matched font-pairing profiles define an explicit, named scale (e.g. MD3: "Headline Large 32px/500/40px… Body Large 16px/400/24px… never use custom weights beyond \[the defined set]"). The through-line across all three results is *use a small, named, closed set of sizes/weights* — the opposite of the current per-component literal approach.

### Findings table — Typography

| # | Issue | Skill-backed recommendation | Proposed fix |
|---|---|---|---|
| T-1 | 56 distinct `font-size` values across page CSS, with px/rem mixed for the same visual size (`14px`≈`0.875rem`, `13px`≈`0.8125rem`≈`0.82rem`) | `[Q9]`: every reference profile uses a small, closed type scale | Define a `--physio-font-*` scale (e.g. xs/sm/base/lg mapped to the existing `12/13/14/16px` cluster) and migrate the highest-frequency literals first |
| T-2 | Non-standard `font-weight` values 450, 650, 850 in use (vs. the standard 400/500/600/700/800 set) | `[Q9]` MD3 profile explicitly: "never use custom weights beyond \[the standard set]" | Round to the nearest standard weight (850→800, 650→600, 450→500) unless a specific rendering reason exists for the odd values |
| T-3 | No declared `font-family` or base type-scale token file for the panel — sizes are set ad hoc per component | `[Q9]` | Lower priority than T-1/T-2 — worth doing once the scale above is defined, so new components have something to reference |

---

## 5. General consistency

### Buttons

At least 15 distinct button-related class prefixes exist across the panel's blade/CSS files with no shared base: `pcd-btn` (the closest to a real system — explicitly commented in `styles.blade.php` as "used on Exercises, Templates, Analytics, Income Statement, and more," with `--primary/--secondary/--ghost/--danger/--compact/--section` variants), `pp-btn`, `patients-btn` (`--primary` variant), `primary-btn`, `secondary-btn`, plus a long tail of single-purpose names (`mh-btn`, `nav-btn`, `page-btn`, `action-btn`, `icon-btn`, `add-btn`, `cancel-btn`, `delete-btn`, `done-btn`, `edit-btn`, `export-btn`, `note-btn`, `question-btn`, `scale-btn`, `choice-btn`, `detail-btn`, `insert-btn`, `legends-btn`, `missed-btn`, `overflow-btn`). Separately, `physio-panel.css` defines a third, panel-global system (`tm-btn--primary`/`--secondary`).

`[Q11]` domain=ux did not return a directly matching button-system record (closest matches were navigation/mobile-first guidance) — noted here explicitly per the audit's grounding rule rather than filled in from general knowledge. The consolidation recommendation below is based on `[Q5]`'s design-system-variables principle (one component, one token set) rather than a button-specific match.

### Tailwind responsive utilities in Filament views — flagged, not overridden

Per this audit's rules, the project convention is: Filament panel views use raw `@media`/`@container` only, no Tailwind responsive utilities. Grep across physio-authored blade files found **11 files already contain real Tailwind responsive utility classes** — not false positives: `md:hidden` (5×), `md:table-cell`/`xl:table-cell` (15× combined), `md:min-h-0` (9×), `md:w-auto!`/`md:w-auto` (14×), `md:text-2xl!` (4×), `md:flex-row!`/`md:flex-row` (5×), `md:mx-0`, `md:p-8!`, `md:block`, `md:justify-between!`, `md:items-start!`.

Files affected: `patients/patient-folder.blade.php`, `patients/partials/cases-list-section.blade.php`, `patients/folders/medical-history.blade.php`, `patients/partials/medications-section.blade.php`, `patients/cases/detail.blade.php`, `pages/patients.blade.php`, `patients/livewire/case-session-panel.blade.php`, `patients/partials/case-documents-section.blade.php`, `patients/cases/templates.blade.php`, `patients/partials/pain-map-modal.blade.php`, `patients/cases/documents.blade.php`.

This is flagged per this audit's explicit instruction to surface (not silently fix or silently ignore) any conflict with the raw-`@media` convention. It reads as pre-existing drift rather than something introduced by this recon. Whether to (a) migrate these to raw `@media`/`@container` for convention parity, or (b) treat them as an accepted, already-shipped exception is a call for the project owner — proposed as its own itemized decision below rather than bundled into the mechanical fixes.

### Spacing scale

`physio-panel.css` defines layout-level spacing tokens (`--physio-content-inset-x/y/bottom`, `--physio-sidebar-gap`), but component-level padding is as fragmented as radius: sampling page CSS shows `10px 16px`, `10px 14px`, `8px 12px`, `16px`, `10px 12px`, `8px 10px`, `6px 10px`, `1rem`, `12px 14px`, `8px 16px`, `6px 12px`, `2px 8px`, `20px`, `5px 12px`, `14px 16px`, `12px`, `1.5rem` — no consistent step (no clear 4/8px base grid discipline).

### Empty / loading states

Empty states are broadly present (38 files reference empty-state-style classes), but each page invents its own naming (`mh-empty`, `pac-empty`, `at-empty`, `doc-empty`, `chart-empty`, `is-empty`, `empty-state`) rather than sharing one pattern — consistent with the broader per-page-prefix fragmentation seen elsewhere in this audit, not a "missing" issue. Loading feedback relies on Livewire's native `wire:loading` (12 files) rather than custom skeleton placeholders — a reasonable, working pattern, not flagged as a defect.

### Findings table — General

| # | Issue | Skill-backed recommendation | Proposed fix |
|---|---|---|---|
| G-1 | 15+ unrelated button class prefixes with no shared base component | `[Q5]` design-system-variables principle (applied by analogy — no direct button-domain match, noted above) | Adopt `pcd-btn` (already the widest-used system) as the panel's canonical button component and migrate the single-purpose prefixes toward it, page by page |
| G-2 | **Flagged per audit rules, not auto-fixed:** 11 physio-authored blade files already use real Tailwind responsive utilities (`md:hidden`, `xl:table-cell`, etc.), against the stated raw-`@media`-only convention for Filament panels | — (convention conflict, not a skill-guidance gap) | Owner decision needed: migrate these 11 files to raw `@media`/`@container`, or formally accept them as a documented exception. Do not resolve silently either direction. |
| G-3 | Component padding has no consistent step/base grid — dozens of one-off `padding` value pairs across page CSS | `[Q5]`/`[Q12]`: data-dense dashboards specify a fixed `--card-padding`/`--grid-gap` rather than per-component literals | Define a small spacing scale (e.g. 4/8/12/16/20/24px) and prefer it over new one-off values going forward; retrofitting existing values is lower priority than the color/contrast items above |
| G-4 | Empty-state classes exist widely but each page uses its own naming convention (`mh-empty`, `pac-empty`, `doc-empty`, etc.) | Consistency principle underlying `[Q5]` | Low priority — cosmetic/DX only, not user-facing; no action needed unless a broader class-naming pass is scoped |
| G-5 | `physio-panel.css` contains a full `.dark .fi-panel-physio` rule set, but `PhysioPanelProvider.php:49` sets `->darkMode(false)` and `docs/[02] Decisions/physio-panel-light-mode-only.md` confirms this is intentional — the dark-mode CSS is currently unreachable | — (dead-code observation, not a UI/UX defect; respecting the light-mode-only decision) | No action needed now; worth a one-line note if the CSS is ever refactored, so the unreachable block isn't mistaken for a bug |

---

## Appendix — skill query log

| # | Domain / Stack | Query | Used in |
|---|---|---|---|
| Q1 | color | WCAG contrast ratio guidelines for text and UI components | §1 |
| Q2 | color, stack=laravel | healthcare clinical SaaS admin panel color palette | §1 (0 results — laravel stack file has no palette data; noted, not papered over) |
| Q3 | product | healthcare medical clinic patient dashboard | §1, §3(S-3 rationale) |
| Q4 | ux | muted secondary text color accessibility contrast | §1 |
| Q5 | style | card component consistency corner radius shadow padding data dense dashboard | §2, §5(G-1, G-3) |
| Q6 | ux | dashboard stat cards data table row design system consistency | §2 (responsive/mobile-table guidance, informed §5) |
| Q7 | ux | sidebar navigation active state indicator icon consistency | §3 |
| Q8 | ux | touch target size minimum tap area mobile navigation | §3 |
| Q9 | typography | coherent type scale heading hierarchy font size system | §4 |
| Q10 | icons | icon library consistency weight size outline vs filled | §3 |
| Q11 | ux | button component primary secondary ghost variant consistency design system | §5 (no direct match — stated explicitly) |
| Q12 | style | spacing scale design tokens consistent padding margin | §5 |

## Appendix — cross-referenced existing docs

- `docs/najdi/audits/heartbeat-icon-consistency.md` — separate scope (login/loading spinner), not the panel's in-content icon usage; no overlap with S-1/S-2 findings above.
- `docs/[02] Decisions/physio-panel-light-mode-only.md` — confirms `darkMode(false)` is intentional; informs G-5 (not flagged as a bug).
- `docs/najdi/audits/physio-panel-perf-recon-2026-08-02.md`, `docs/najdi/audits/physio-medical-history-lazyload-recon-2026-08-03.md` — performance-focused, no UI/UX overlap found.
- `docs/[12] najdi/audits/physio-case-status-filter-phase2-plan.md` — feature-planning doc, unrelated to visual consistency; no overlap.
