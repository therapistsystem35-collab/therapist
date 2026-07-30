# Admin Analytics UI Polish — Recon (Audit Items 1–5)

Date: 2026-07-21 · Branch: `dev` (clean at recon time)

Scope files:
- `resources/views/filament/admin/pages/analytics.blade.php` (view + inline `@script` chart block)
- `public/css/filament/Admin/Pages/analytics.css`

## Headline findings (affect the plan)

1. **Dark mode is disabled app-wide.** All three panel providers call `->darkMode(false)`
   (`app/Providers/Filament/AdminPanelProvider.php:45`, PatientPanelProvider:43, PhysioPanelProvider:50).
   Filament's base layout then hard-sets `localStorage.theme = 'light'` and never adds the `dark`
   class to `<html>`. Every `.dark .admin-analytics` rule in analytics.css is currently unreachable,
   and the Item 2 `MutationObserver` on `documentElement`'s `class` attribute would never fire.
   The mechanism *when enabled* is class-based (`document.documentElement.classList.add('dark')`,
   `vendor/filament/filament/resources/views/components/layout/base.blade.php:114`), so the planned
   observer is the correct future-proof hook — it's just dormant today. Recommendation: implement it
   anyway (cheap, harmless, matches the existing defensive `.dark` CSS), but noting it here so the
   gate decision is informed.

2. **CSS tokens are scoped to `.admin-analytics`, not `:root`.** All `--admin-dash-*` custom
   properties are declared on `.admin-analytics` (analytics.css:2–14) with dark overrides on
   `.dark .admin-analytics` (16–22). Therefore
   `getComputedStyle(document.documentElement).getPropertyValue('--admin-dash-primary')` returns
   **empty string**. The JS token reads must target the `.admin-analytics` element
   (`document.querySelector('.admin-analytics')`), which the chart bootstrap already queries at
   `bootstrapCharts()` (blade:385). Fallback literals kept in JS guard the empty-string case.

3. **Export CSV is a plain `<a>` GET link, not a Livewire action.** blade:89–98 links to route
   `filament.admin.exports.analytics` (`AdminPanelProvider.php:84`) →
   `AdminExportController::analytics` returning a `StreamedResponse` (CSV attachment). The browser
   downloads in place without navigation; **no reliable completion signal exists** for a spinner
   that turns off. Per task instructions, options proposed at the gate (see Item 3) rather than
   hacking a signal in.

4. **Stale `wire:target` token.** The three period pills list `exportCsv` in
   `wire:target="setPeriod, applyFilters, clearDateRange, exportCsv"` (blade:33, 40, 47) but no
   `exportCsv` Livewire method exists on `App\Filament\Admin\Pages\Analytics`. Harmless (never
   matches) — flagged for optional cleanup, not required by any audit item.

---

## Item 1 — Touch targets

Current metrics (all below 44 px):

| Control | Selector | Padding / font | Approx height |
|---|---|---|---|
| Period pills | `.admin-analytics__period-pills button` (css:186) | `0.4rem 0.9rem`, 0.8125rem font | ~32 px |
| Apply / Clear / Export | `.admin-analytics__action-btn` (css:93) | `0.45rem 0.9rem`, 0.8125rem font | ~34 px |
| Date inputs | `.admin-analytics__date-range input[type="date"]` (css:221) | `0.45rem 0.65rem`, 0.8125rem font | ~34 px |

Plan: one raw `@media (max-width: 767px)` block in analytics.css adding `min-height: 44px` to the
three selectors above (breakpoint chosen to complement the existing `min-width: 768px` toolbar
query at css:73). No Tailwind responsive utilities. Existing `admin-analytics__` prefix retained;
no new selectors needed.

## Item 2 — Chart theming

Current state in the `@script` block:

- `primaryColor = '#3E6AB3'` (blade:267) — used for line borderColor (309); the fill uses a literal
  `rgba(62, 106, 179, 0.12)` (310).
- `successColor = '#4CAF93'` (blade:268) — **confirmed dead**: declared once, never referenced. Delete.
- `Chart.defaults.color = '#6B7280'` (blade:424) — hardcoded gray for tick/legend labels; wrong in
  dark mode (were it enabled). Grid: x-grid disabled, y-grid uses Chart.js default color (no
  explicit assignment).
- Donut segment colors come from the server payload (`segment.color` in `donut_data`) — service
  layer, out of scope, untouched.

Available tokens (light / dark): `--admin-dash-primary` `#3e6ab3` / (no dark override — same),
`--admin-dash-muted` `#6b7280` / `#94a3b8`, `--admin-dash-border` `#e5e7eb` /
`rgba(148,163,184,0.2)`, plus `-primary-soft`, `-text`, `-surface`, `-radius`.

Plan:
- Read tokens from the `.admin-analytics` element (see headline finding 2), `.trim()` on read,
  literal fallbacks preserving current output.
- `primaryColor` ← `--admin-dash-primary`; tick/legend color ← `--admin-dash-muted` (light value
  `#6b7280` matches the current hardcoded `#6B7280` → zero visual change); add explicit y-axis grid
  color ← `--admin-dash-border`.
- Move `Chart.defaults.color` assignment into the build path so re-theme picks up new values
  (defaults are read at chart construction).
- `MutationObserver` on `document.documentElement` `attributeFilter: ['class']`, tracking the
  previous `dark` state and calling `bootstrapCharts()` via `ensureChartJs` only on an actual
  toggle. Registered once inside the existing `@script` IIFE; guarded against double-registration
  via the same `window.__adminAnalyticsChartInstances`-style global. No `DOMContentLoaded` /
  `livewire:navigated` listeners. `$wire.on('admin-analytics-updated')` and `wire:ignore` wrappers
  untouched.
- Line fill: derive from primary token at 0.12 alpha (string-build `rgba`) or keep literal — will
  derive, so a future primary change propagates.

Risk: none in light mode (token values equal current literals). Dark path currently unreachable
(headline finding 1).

## Item 3 — Active/pressed states + export loading

Currently styled states: pills — hover, focus-visible, `.is-active`, (disabled attr set via
`wire:loading.attr` but **no `:disabled` style** for pills); action buttons — hover, focus-visible,
`:disabled`, `--primary` hover, `--ghost`. **No `:active` anywhere.**

Plan:
- `:active` on `.admin-analytics__period-pills button` and `.admin-analytics__action-btn`: subtle
  background shade (`--admin-dash-primary-soft` tint for neutral buttons, `--admin-dash-primary-hover`
  for `--primary`), guarded with `:not(:disabled)`. Respect `prefers-reduced-motion` if any
  transform is used (will prefer shade over scale to avoid the question entirely).
- Export loading: **plain streamed download link — no completion signal** (headline finding 3).
  Options for the gate:
  - **(a) Do nothing** — browser shows its own download UI; honest, zero risk. *(Recommended)*
  - (b) Brief optimistic pulse on click (CSS-only, fixed ~1s animation) — feedback without
    pretending to track completion.
  - (c) Convert export to a Livewire action + `wire:loading` — real signal, but changes
    `Analytics.php` and the export flow → **out of scope** per task rules.

## Item 4 — Negative trend state

- Rendered at blade:115–117 (therapists) and 122–124 (patients): label from
  `$summary['*_trend']`, `is-positive` from `$summary['*_trend_up']`.
- Source: `AdminAnalyticsService::countTrendDelta()` (Services/AdminAnalyticsService.php:251)
  returns `label` (`"+3 vs prior period"` / `"-2 vs prior period"` / `"0 vs prior period"`) and
  `positive` (bool). **`positive === false` conflates zero and negative** — `trend_up` alone cannot
  drive `is-negative`.
- The sign *is* available in the view without new component logic: the label string starts with
  `-` iff delta < 0. Plan: presentational ternary in Blade —
  `is-positive` when `*_trend_up`, `is-negative` when `str_starts_with($summary['*_trend'] ?? '', '-')`,
  else neutral. No logic added to component/service.
- Arrows: prepend `↑` inside the positive span and `↓` inside the negative span (Blade-side,
  `aria-hidden` not required since the +/- text also carries meaning; arrows are additive). Keep
  existing +/- text untouched. Zero-delta stays neutral, no arrow.
- CSS: `.admin-analytics__stat-trend.is-negative` using the new danger token (Item 5), mirroring
  `is-positive` (css:285–291) incl. dark variant.

## Item 5 — Token promotion

Literal inventory (analytics.css unless noted):

| Literal | Locations | Proposed token |
|---|---|---|
| `rgba(15, 23, 42, 0.04)` shadow | css:57 (card), css:261 (stat) — **2×, not 3×** as audit stated | `--admin-dash-shadow` (full `box-shadow` value) |
| `#355f9d` | css:127, 128 (primary hover bg/border) | `--admin-dash-primary-hover` |
| `#15803d` / `#4ade80` | css:286 / 290 (is-positive light/dark) | `--admin-dash-success` (+ dark override) |
| `#fef3c7` / `#92400e` | css:434–435 (warning badge) | `--admin-dash-warning-bg` / `--admin-dash-warning-text` |
| `fee2e2` / `#991b1b` | css:439–440 (danger badge) | `--admin-dash-danger-bg` / `--admin-dash-danger-text` |
| dark badge values `rgba(245,158,11,.15)`/`#fbbf24`, `rgba(220,38,38,.15)`/`#f87171` | css:443–451 | dark overrides of the four badge tokens |

Plan: declare new tokens in the existing `.admin-analytics` block, dark values in the existing
`.dark .admin-analytics` block; replace literals in place. Values copied verbatim → zero visual
change in both modes. `is-negative` (Item 4) reuses `--admin-dash-danger-text`-style color — will
add a dedicated `--admin-dash-danger` text-color token pair (`#991b1b`-family is badge text; for
trend text mirror of `#15803d`/`#4ade80` semantics, use `#b91c1c` light / `#f87171` dark — **gate
question**: or reuse `--admin-dash-danger-text` `#991b1b` for exact-token reuse; recommend reusing
`--admin-dash-danger-text` to avoid inventing colors).

JS literals `#3E6AB3`, `#6B7280`, `rgba(62,106,179,0.12)` are handled by Item 2; `#4CAF93` deleted.

## Chart rebuild flow (confirmed intact-by-plan)

`@script` IIFE → `ensureChartJs()` (waits on `x-chart-js-script` async tag, blade:259/368–382) →
`bootstrapCharts()` immediately (blade:420–428) and on `$wire.on('admin-analytics-updated')`
(blade:430–432, dispatched from `Analytics::dispatchChartsReady()`). Canvases are `wire:ignore`;
payload re-keyed via `wire:key` hash (blade:254). No change touches this flow; the only addition
is the MutationObserver calling the same `ensureChartJs(bootstrapCharts)` path.

## Risks / ambiguities for the gate

1. Dark-mode work (Item 2 observer, dark token values) is dormant due to `darkMode(false)` —
   implement defensively? (Recommend yes.)
2. Export loading affordance: option (a) do nothing vs (b) optimistic pulse. (Recommend a.)
3. `is-negative` color: reuse `--admin-dash-danger-text` vs new dedicated trend-danger pair.
   (Recommend reuse.)
4. Shadow literal appears 2×, not 3× as the audit said — no third instance exists in scope files.
5. Optional cleanup: stale `exportCsv` in `wire:target` (blade:33/40/47). Not part of Items 1–5;
   will leave unless told otherwise.
