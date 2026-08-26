# Appointments Immersive Layout Recon

Date: 2026-08-26

Scope: Phase 1 only. Read-only audit of (1) how to hide the "top navbar" on
`/physio-dashboard/appointments` only, and (2) how far the remaining header stack is from a
2-row/~20%-viewport target. Builds on `docs/najdi/audits/appointments-header-compression-recon.md`
and `appointments-calendar-viewport-height-recon.md`.

**Headline correction to the task's premise:** the visible top navbar is **not** Filament's
`.fi-topbar`. That component doesn't render on this panel at all. The real chrome is a fully
custom "LaralCN" shell header, and it's controlled very differently than assumed — see §1.

## 1. What the "topbar" actually is

`app/Providers/Filament/PhysioPanelProvider.php:52-53` sets **both** `->topbar(false)` and
`->navigation(false)` at the panel level. Tracing Filament's own layout
(`vendor/filament/filament/resources/views/components/layout/index.blade.php:6,29-58`):
`$hasTopbar = filament()->hasTopbar()` is `false` here, so the `@if ($hasTopbar)` branch that
would `@livewire(filament()->getTopbarLivewireComponent())` **never executes** — Filament's
`.fi-topbar` is not in the DOM on this panel, full stop. (It falls to the `@elseif ($hasNavigation)`
branch, which is also false here, so neither renders.)

What the therapist actually sees as the top bar is a **custom shell**, injected via panel-wide
render hooks (`PhysioPanelProvider.php:151-152`):
`->renderHook(PanelsRenderHook::LAYOUT_START, ...shell-open...)` /
`->renderHook(PanelsRenderHook::LAYOUT_END, ...shell-close...)`, sourced from
`resources/views/filament/physio/laralcn/shell-open.blade.php` (opens) and `shell-close.blade.php`
(closes). This wraps Filament's entire `.fi-layout` in a shadcn-style "sidebar-01" shell:

```
.physio-laralcn-shell
  .physio-laralcn-shell__provider (flex row)
    <x-laralcn.sidebar>              ← always-visible left nav, separate from the header
    .physio-laralcn-shell__inset     ← explicit height: calc(100svh - (2 × 0.5rem))
      .physio-laralcn-shell__header  ← THIS is the visible "topbar": sidebar trigger,
                                        breadcrumb, page search, PhysioThemeSelector,
                                        avatar dropdown (Sign out)
      .physio-laralcn-shell__body    ← flex-1 min-h-0; Filament's .fi-layout renders inside
                                        this (sidebar/navigation both disabled, so effectively
                                        just .fi-main-ctn → .fi-main → .fi-page-content →
                                        appointments.blade.php)
```

Real measured header height (1366×768, live page): **68.6px** (CSS: `--physio-header-height:
4.25rem` on `.physio-laralcn-shell__header`, `public/css/filament/Physio/laralcn-sidebar.css:64,74`).
This is rendered **once per panel page load, identically for every page** — it is not
Appointments-specific and has no built-in per-page toggle today.

**Correction to the prior viewport-height recon:** that audit's "fixed chrome to subtract" (§5,
`.fi-topbar { min-h-16 }` = 4rem) was checking the wrong element — `.fi-topbar` doesn't exist here.
The Phase 2 work already applied from that task (`.appointments-page { height: calc((100dvh - 4rem)
* 0.9) }`) happens to look correct at 1366×768 purely by coincidence: 4rem (64px) is close to the
real header's 4.25rem (68.6px), and measuring the live page confirms `document.documentElement.
scrollHeight === window.innerHeight` (768 = 768, no whole-page scroll) at that viewport. But the
formula isn't actually anchored to any real element — it's a magic number that happens to be close.
**Recommend Phase 2 of *this* task fix that calc too** while touching this same header, ideally by
sizing `.appointments-page` relative to `.physio-laralcn-shell__body`'s real available space
(which is already a proper `flex: 1; min-h-0` flex-column child of `.physio-laralcn-shell__inset`,
itself already an explicit-height container — see §2) rather than a re-derived `100dvh - Nrem`
guess.

## 2. Per-page topbar suppression — no Filament hook applies, but a clean custom one exists

Filament's `Pages\Concerns\HasTopbar` (`protected bool $hasTopbar = true; hasTopbar(): bool`) is
**only used by `SimplePage`** (the centered, sidebar-less layout for login/register/etc. —
confirmed via grep, only `SimplePage.php` and the concern itself reference it). `Appointments`
extends the regular `Filament\Pages\Page`, which never consumes this trait — irrelevant here, and
switching Appointments to `SimplePage` would also drop the sidebar entirely, which we don't want.

Filament's panel-level `hasTopbar()` (the thing `->topbar(false)` sets) is genuinely panel-wide —
consumed once in the shared layout, no per-page override point. Not usable for a single-page toggle
without a global config change we don't want (and moot anyway since it's already `false` and not
what's actually rendering the header).

**Better option than either of the task's two speculated approaches:** `shell-open.blade.php`
*already* resolves the current Livewire page instance for breadcrumb/title purposes
(`shell-open.blade.php:32`: `$livewire = \Livewire\Livewire::current();`, then
`method_exists($livewire, 'getBreadcrumbs')` / `getTitle()` checks). The exact same pattern can
gate the header block itself: check `$livewire instanceof \App\Filament\Physio\Pages\Appointments`
and conditionally skip rendering `<header class="physio-laralcn-shell__header">...</header>` (or
add a class Alpine/CSS can key off). This is a **one-file, ~3-line PHP change** in the same partial
that already does per-page conditional logic today — no new layout view, no panel-wide
`topbar()`/`navigation()` change, no fighting Filament's own layout system. This supersedes both of
the task's speculated options (a CSS-only class toggle, or swapping the page's layout view).

If a CSS hook is still wanted for the "compact header ≤20%" visual work (§4) rather than a hard
`@unless` in PHP, the same `$livewire instanceof ...` check can instead add a body-level attribute/
class (e.g. `data-shell-header="hidden"` on `.physio-laralcn-shell`) and let CSS `display:none` the
header — functionally equivalent, marginally more flexible if a future page wants "collapsed but
present" rather than fully absent. Either is low-risk; recommend the PHP-conditional (simpler, no
dead DOM) unless there's a reason to keep the markup present.

## 3. Navigation affordance check — no regression from hiding the header

Traced what lives in the header vs. what lives in the always-visible sidebar:

| Control | Location | Lost if header hidden? |
|---|---|---|
| Nav links (Clinical/Business/Account groups) | `<x-laralcn.sidebar>` → `sidebar-nav-groups` partial — **separate element, always rendered**, not gated by the header | **No** — sidebar persists regardless of header visibility |
| Sign out | Duplicated: header avatar dropdown **and** `sidebar-account-footer` (`resources/views/filament/shared/laralcn/sidebar-account-footer.blade.php:48-59`, its own `<form method="POST">` + button, always visible in the sidebar footer) | **No** — sidebar copy is independent and always present |
| Sidebar collapse/expand trigger | Header (`x-laralcn.sidebar.trigger`, `header.php:116`) | Redundant — two other paths exist: the sidebar **rail** (`components/laralcn/sidebar/rail.blade.php`, a `sm:flex`-visible edge affordance that also calls `toggleSidebar()`) and a **Cmd/Ctrl+B keyboard shortcut** bound at the sidebar provider level (`components/laralcn/sidebar/provider.blade.php:28-33`, a `window.addEventListener('keydown', ...)` that's always active). Collapsing isn't required to navigate anyway — nav labels are visible in the default expanded state. |
| Breadcrumb | Header only | Yes, but low-value on a single-level page like Appointments (not deeply nested) |
| Page search (search other pages) | Header only (`panel-page-search` partial) | Yes — real loss, but explicitly named for removal in the task's own framing |
| Theme selector (colored/white/dark) | Header only (`PhysioThemeSelector` Livewire component) | Yes — real loss; therapist would need to leave this page to change theme. Flagging per-spec since the task says "preserve every control... unless we agree to drop it," but the task's own Context section already lists this control by name as something to remove on this page, so treating it as pre-approved unless you say otherwise. |

**Conclusion: hiding the header on this page causes zero loss of navigation or sign-out access.**
The only real, user-facing losses are page search and theme switching (both already named in the
task's own ask) plus breadcrumb (low value here). No blocker found.

## 4. Current header row inventory (live-measured, 1366×768, Day view, sidebar expanded)

| Element | Height (px) | Notes |
|---|---|---|
| `.physio-laralcn-shell__header` (topbar, to be removed on this page) | 68.6 | Sibling of `.appointments-page`, not part of its own header stack |
| `.appointments-page__header` (title "Appointments") | 28.5 | Row 1 candidate |
| `.appt-stat-strip` (Today/Remaining/Missed) | 46.0 | Row 1 candidate — already a compact single line |
| `.cal-toolbar.appt-toolbar` (Add / search / status filter / location filter / legends) | 37.5 | Row 2 candidate |
| `.cal-header` (prev/next/Today/date + Month/Week/Day tabs + Export) | 66.5 | Row 2 candidate — currently wraps 2 sub-rows worth of controls into a flex-wrap container |

`.appointments-page`'s own header stack (title → stat-strip → toolbar → cal-header, i.e.
everything above `.cal-card`) spans **86px to 322px from viewport top ≈ 235px total**, which is
**~30.7% of the raw 768px viewport**, or **~34.5% of the 683px actually available below the shell
header**. That's a real 4-row structure today (confirmed, not 2), and meaningfully over the 20%
target even before subtracting the shell header (which this task removes separately). Real
compaction is needed, not just merging visually adjacent rows.

Available horizontal width for row content at 1366×768 with sidebar expanded (256px): **~1046px**
(`.appointments-page`/`.cal-toolbar` both measured left:288, width:1046).

## 5. Row-merge feasibility

**Row 1 (title + stat strip) — straightforward.** Title text ("Appointments") is short; stat strip
is already one compact inline line (46px). Putting them on one line (title as a small label to the
left of the pills, or folded into the strip itself) is low-risk and saves ~28.5px + inter-row gap
with no control lost or shrunk.

**Row 2 (toolbar + calendar nav) — tight, needs compaction.** Combined today: toolbar (37.5px) +
cal-header (66.5px, itself already wrapping) = 104px across effectively 2-3 visual sub-rows, into
one ~36-40px-tall row. At ~1046px available width, fitting *all* of the following in one row is not
realistic at current sizes:

- Add Appointment button (icon + "Add Appointment" label)
- Patient search input (currently 320px wide with visible "Search patient..." placeholder)
- Status filter `<select>` (measured 114px) + Location filter `<select>` (similar)
- "View legends" button (icon + text label)
- Prev/Next/Today buttons + full date label (has an existing `<480px` short-form fallback already)
- Month/Week/Day tabs (compact pill group, fine as-is)
- Print Day / Export week / Export month button (icon + text label, view-scoped, one shown at a time)

**Controls flagged as hard to preserve at full size and needing a decision:**
1. **Patient search** — 320px is the single widest control; would need to shrink substantially or
   become icon-triggered (collapsed to a search icon that expands on click/focus).
2. **Status + Location filters** — two separate labeled `<select>`s; candidate to merge into one
   compact "Filters" popover/dropdown, or go icon-only.
3. **"View legends"** — text label could drop to icon-only with a tooltip (icon already present).
4. **"Print Day" / "Export week" / "Export month"** — text label could drop to icon-only (already
   only one is shown at a time via `x-show`, so this isn't 3 simultaneous controls, just 1).
5. **Calendar nav date label** — already has a short-form breakpoint (`<480px`); could force the
   short form here even on desktop to save width, independent of viewport.

None of Month/Week/Day tabs, Prev/Next/Today buttons, or Add Appointment need to change — they're
already compact. Everything else in the list above is a real design decision (icon-only vs. popover
vs. keep-as-is-and-accept-wrapping) that should be confirmed before implementation rather than
assumed.

## Summary for Phase 2

1. Hide the header via a small PHP conditional in `shell-open.blade.php` keyed on
   `$livewire instanceof \App\Filament\Physio\Pages\Appointments` (§2) — not a panel-wide config
   change, not a new layout view.
2. Fix the height calc to be anchored to the real, now-header-less available space (likely by
   making `.appointments-page` a height:100%/flex:1 participant inside
   `.physio-laralcn-shell__body`, which is already `flex:1 min-h-0` — rather than reinventing a
   `100dvh - Nrem` constant). Also correct the previous task's `- 4rem` magic number while here.
3. Row 1 merge (title + stat strip): safe, no controls at risk.
4. Row 2 merge (toolbar + calendar nav): needs explicit decisions on patient search width,
   status/location filter presentation, View-legends label, Print/Export label, and whether to
   force the short date form — see the 5 flagged items in §5. Recommend confirming these before
   writing CSS so the compacted controls aren't redesigned twice.
5. No navigation/sign-out regression from hiding the header (§3) — confirmed safe to proceed on
   that front. Page search and theme switching become unavailable on this page specifically,
   consistent with the task's own stated intent.
