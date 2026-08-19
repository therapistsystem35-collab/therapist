# Home Hero Section — Mobile Responsiveness Recon (Phase 1)

**Date:** 2026-08-19  
**Scope:** `/home` hero section only — text overflow + floating feature pills on mobile/tablet  
**Status:** Read-only recon — **STOP GATE 1** (await explicit approval before implementation)

---

## Summary

Two confirmed mobile/tablet defects map directly to current CSS:

| Symptom | Root cause (CSS) |
|---------|------------------|
| Hero headline/subtext bleeds past its container at ~390px | Copy block lacks shrink/wrap guards on flex headline lines; no `overflow-wrap`/`min-width: 0` on text containers |
| Five feature pills collapse into an overlapping pile | Pills use unconditional `position: absolute` with percentage offsets at **all** breakpoints; mobile `@media` blocks only retune offsets, never switch to document flow |

Desktop layout (≥961px, two-column hero grid with absolutely positioned pills) must remain unchanged. Fix should be CSS-only in `public/css/public-home.css`.

---

## Source files

| Layer | Path | Role |
|-------|------|------|
| Markup | `resources/views/public/home.blade.php` L143–243 | Hero section (not `home.blade.php`) |
| Shared public CSS | `public/css/filament/public/home.css` | Nav/footer tokens, `--tl-nav-clearance`, Fraunces, `overflow-x: clip` on `body` |
| Homepage CSS | `public/css/public-home.css` L214–706 (base hero), L1993–2466 (responsive) | All `.tl-ph-hero*` layout, pills, connectors, breakpoints |
| JS | `public/js/public-home.js` L20–142 | Hero asset gate + `.hero-ready` reveal + SVG walker animation start |
| Inline JS | `resources/views/public/home.blade.php` L70–93 | Sync `.js-ready`, `.hero-loading`, 2s fallback reveal |

**Not wired to current hero:** `public/js/filament/public/home-hero-bootstrap.js` and `public/js/filament/public/home-workspace-scene.js` target legacy `#tl-hero` / `#tl-canvas` elements that do not exist in the current Blade template.

**No scoped `<style>` block** in the homepage Blade. No component-level hero CSS elsewhere.

---

## DOM structure

```
section.tl-ph-hero
├── div.tl-ph-hero__loader          (logo-loader overlay)
├── div.tl-ph-hero__media           (absolute full-bleed bg)
│   └── img.tl-ph-hero__bg
└── div.tl-ph-hero__inner           (grid: copy | scene)
    ├── div.tl-ph-hero__copy
    │   ├── p.tl-ph-hero__eyebrow
    │   ├── h1.tl-ph-hero__heading
    │   │   └── span.tl-ph-hero__heading-line (×2)
    │   ├── p.tl-ph-hero__support
    │   └── div.tl-ph-hero__actions   (CTA buttons)
    └── div.tl-ph-hero__scene         (aria-hidden)
        └── div.tl-ph-hero__visual    ← common parent for pills + connectors
            ├── svg.tl-ph-hero__connectors
            └── article.tl-ph-hero__fcard (×5, slug modifiers)
```

Five pills (Blade loop order → CSS modifier):

1. `.tl-ph-hero__fcard--appointments` — "Appointments"
2. `.tl-ph-hero__fcard--whatsapp` — "WhatsApp Reminders"
3. `.tl-ph-hero__fcard--session-notes` — "Session Notes"
4. `.tl-ph-hero__fcard--patient-records` — "Patient Records"
5. `.tl-ph-hero__fcard--progress` — "Progress Tracking"

---

## 1. Hero text container — current CSS

### Container chain

| Selector | Key rules | Notes |
|----------|-----------|-------|
| `.tl-ph-hero` | `overflow: hidden`; `padding-inline: 0` | Clips at hero boundary; no horizontal page padding here |
| `.tl-ph-hero__inner` | `max-width: min(97.5rem, 100vw)`; `padding-inline: var(--hp-content-pad)`; `display: grid`; `grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.35fr)` (desktop) | `--hp-content-pad: clamp(1.25rem, 5vw, 4rem)` (`:root` L31); overridden to `1.25rem` at ≤600px, `1rem` at ≤380px |
| `.tl-ph-hero__copy` | `max-width: min(32rem, 100%)`; `display: flex; flex-direction: column; align-items: flex-start` | At ≤960px: `max-width: 40rem; align-items: center; text-align: center; margin-inline: auto` |
| `.tl-ph-hero__heading` | `display: flex; flex-direction: column`; `width: 100%`; `max-width: 650px`; `font-size: clamp(1.75rem, 3.1vw, 2.625rem)`; `text-wrap: balance` | At ≤960px: `max-width: 20ch; align-items: center`. At ≤600px: `max-width: none`; `font-size: clamp(1.75rem, 7.5vw, 2.125rem)` |
| `.tl-ph-hero__heading-line` | Color only — **no width, wrap, or shrink rules** | Inline `<span>` children inside flex column |
| `.tl-ph-hero__support` | `max-width: 48ch`; `font-size: clamp(0.875rem, 1.4vw, 1rem)` | At ≤600px: `font-size: 0.9375rem` |
| `.tl-ph-hero__eyebrow` | `font-size: 0.6875rem` (0.75rem at ≤600px) | Uppercase two-line stack |

### Wrap / overflow behaviour today

- **No** `overflow-wrap`, `word-break`, or `hyphens` on copy, heading, or support text.
- **No** `min-width: 0` on `.tl-ph-hero__copy`, `.tl-ph-hero__heading`, or `.tl-ph-hero__heading-line`.
- Heading is a **flex column**; flex items default to `min-width: auto`, which can prevent lines from shrinking below their intrinsic content width and cause horizontal overflow inside the padded inner grid.
- `text-wrap: balance` on `.tl-ph-hero__heading` is progressive enhancement only; it does not replace explicit wrap/shrink guards.
- Font sizes **do** use `clamp()` at all breakpoints (base + overrides at 1120px, 960px, 600px) — overflow is unlikely to be caused by a single fixed px size, but the **600px** rule `clamp(1.75rem, 7.5vw, 2.125rem)` can still render ~29px type on a 390px viewport, which is large relative to ~342px content width (390 − 2×1.25rem pad).

### Likely overflow mechanism at ~390px

At 390px width the active breakpoint is `@media (max-width: 600px)`:

- Content area ≈ `390px − 2 × 1.25rem (20px)` = **~350px**
- Heading `max-width: none` removes the 650px / 20ch caps
- Flex headline lines have no shrink constraint → text can extend visually past the copy column edge, overlapping the full-bleed background image (TheraLink watermark visible behind/right of copy)
- `.tl-ph-hero { overflow: hidden }` may clip at the section edge, producing the "characters cut off at the right edge" symptom from the device screenshot

---

## 2. Floating feature pills — current CSS

### Common parent

| Selector | Position | Size / overflow |
|----------|----------|-----------------|
| `.tl-ph-hero__scene` | `position: relative` | `min-height: clamp(480px, 32vw, 560px)` desktop; `overflow: visible` |
| `.tl-ph-hero__visual` | `position: relative` | `width/height: 100%`; inherits min-height — **positioning context for all pills** |

Connectors: `svg.tl-ph-hero__connectors` — `position: absolute; inset: 0` (decorative; hidden at ≤600px).

### Base pill rules (unconditional — all viewports)

```css
.tl-ph-hero__fcard {
    position: absolute;
    width: var(--tl-hero-fcard-width);   /* clamp(10.75rem, 12.5vw, 12rem) */
    min-height: var(--tl-hero-fcard-min-height);
    /* + flex, padding, backdrop, etc. */
}
```

Each pill also has an infinite `transform: translateY()` float keyframe animation (disabled at ≤600px and under `prefers-reduced-motion`).

### Per-pill absolute offsets (desktop base — unconditional)

| Pill | `top` | `right` | `left` | `bottom` | `transform` (animation) |
|------|-------|---------|--------|----------|---------------------------|
| `--appointments` | `2%` | `2%` | — | — | `translateY(0…-7px)` loop |
| `--whatsapp` | `18%` | `34%` | — | — | same |
| `--session-notes` | `36%` | `3%` | — | — | same |
| `--patient-records` | `55%` | `30%` | — | — | same |
| `--progress` | `78%` | `2%` | — | — | same |

No `transform` for initial placement — only percentage `top`/`right`. Animations add vertical `translateY` only.

### Breakpoint overrides for pills (still `position: absolute`)

**≤1120px** — only resizes card width/min-height and copy font-size. **No position changes.**

**≤960px** (hero grid stacks to single column; scene centered):

| Pill | `top` | `right` |
|------|-------|---------|
| appointments | `2%` | `1%` |
| whatsapp | `18%` | `30%` |
| session-notes | `36%` | `1%` |
| patient-records | `55%` | `26%` |
| progress | `72%` | `1%` |

Scene: `width: min(100%, 36rem)`; `min-height: clamp(360px, 68vw, 420px)`.

**≤600px**:

| Pill | `top` | `right` |
|------|-------|---------|
| appointments | `1%` | `1%` |
| whatsapp | `16%` | `10%` |
| session-notes | `31%` | `16%` |
| patient-records | `46%` | `1%` |
| progress | `61%` | `8%` |

Also: `--tl-hero-fcard-width: min(54%, 9.75rem)`; connectors `display: none`; float animations `none !important`.

Scene: `width: 100%`; `min-height: clamp(300px, 88vw, 380px)`.

**≤380px** — further shrinks card width/min-height; hides `.tl-ph-hero__fcard-copy`. **Positions unchanged** (still absolute with same ≤600px offsets).

### Pill breakpoint coverage verdict

Pills are **never** moved to static/document flow at any breakpoint. All `@media` blocks only adjust `% top/right`, dimensions, and animation visibility. On a ~390px viewport the scene is only ~300–340px tall while five absolutely positioned cards (~156px wide each) share overlapping vertical bands → visually collapses into a pile over the hero image, unrelated to viewport padding.

---

## 3. Existing breakpoints (reuse candidates)

### `public/css/public-home.css` (homepage — authoritative for hero)

| Breakpoint | Section | Hero impact |
|------------|---------|-------------|
| `max-width: 1120px` | §12 compact desktop | Grid column ratio tweak; smaller heading clamp; smaller fcard width |
| `max-width: 960px` | §13 tablet | **Single-column grid**; centered copy; scene width cap; fcard offset retune |
| `max-width: 768px` | §13b | Start-steps only — **no hero rules** |
| `max-width: 600px` | §14 mobile | Tighter pad; larger heading vw clamp; connectors hidden; fcard offset retune; stacked CTAs |
| `max-width: 380px` | §15 narrow phones | `--hp-content-pad: 1rem`; shorter scene; fcard copy hidden |

### `public/css/filament/public/home.css` (shared public site)

| Breakpoint | Typical use |
|------------|-------------|
| `max-width: 1080px` | Mobile nav drawer |
| `max-width: 1023px` | Legacy `.tl-hero` scene rules |
| `max-width: 900px` | Misc layout |
| `max-width: 767px` | Legacy hero content stacking |
| `max-width: 600px` | Shared mobile tweaks |
| `max-width: 520px` | Narrow tweaks |
| `max-width: 380px` | Narrow phones |

**Recommendation for Phase 2:** Use **`960px`** as the hero pill layout boundary — it is already the breakpoint where `.tl-ph-hero__inner` switches to `grid-template-columns: 1fr` and the hero becomes a stacked mobile/tablet layout. Wrap existing absolute pill rules in `@media (min-width: 961px)` (mirrors the file's existing `max-width: 960px` tablet block). Do **not** introduce a new value (e.g. 1024px) unless Najdi explicitly prefers alignment with `home.css`'s `1023px` legacy hero split.

---

## 4. JavaScript positioning check

| File | Touches pills? | Behaviour |
|------|----------------|-----------|
| `public/js/public-home.js` | **No positioning** | Waits for `.tl-ph-hero__bg` (+ brand icons) to load; toggles `.hero-ready` / `.hero-chain-walking`; starts SVG `#tlHeroWalk` `animateMotion` |
| Inline head script (`home.blade.php` L70–93) | **No positioning** | Same reveal fallback |
| `home-hero-bootstrap.js` | N/A | Exits early — no `#tl-hero` on page |
| `home-workspace-scene.js` | N/A | Three.js runtime for legacy hero canvas |

**Conclusion:** Pill placement is **100% CSS**. Phase 2 fix is CSS-only; no JS changes required for positioning.

---

## 5. Proposed Phase 2 approach (not implemented)

### 2.1 Text overflow

In `public/css/public-home.css`, within existing mobile/tablet breakpoints (at minimum ≤960px and ≤600px):

- Add `min-width: 0` to `.tl-ph-hero__copy`, `.tl-ph-hero__heading`, `.tl-ph-hero__heading-line`, `.tl-ph-hero__support`
- Add `max-width: 100%` + `overflow-wrap: break-word` (or `word-break: break-word` if needed) on heading and support
- Revisit `.tl-ph-hero__heading { max-width: none }` at ≤600px — consider keeping `max-width: 100%` instead of removing cap entirely
- Verify at 360px, 390px, 768px: no text escapes `--hp-content-pad` inset

### 2.2 Floating pills

- Move all current absolute `.tl-ph-hero__fcard` placement rules (base + 1120px overrides) inside `@media (min-width: 961px) { … }` so desktop is pixel-identical
- At `@media (max-width: 960px)`:
  - `.tl-ph-hero__visual` → `display: flex; flex-direction: column; gap: …; position: static` (or flex on scene, static pills)
  - `.tl-ph-hero__fcard` → `position: static; width: 100%; max-width: …` (drop `% top/right`)
  - Optionally hide connectors (already hidden ≤600px; consider hiding for all ≤960px stacked layout)
  - Reset float animations off in stacked mode
- Ensure stacked pills sit **after** copy/CTAs in visual order (DOM order already: copy → scene) and do not overlap CTAs at 360/390/768px

### 2.3 Verification targets (Phase 2)

| Width | Checks |
|-------|--------|
| 360px | No horizontal scroll; text contained; pills stacked; CTAs tappable |
| 390px | Same (device repro width) |
| 768px | Tablet stacked layout; no pill pile |
| 1024px | Desktop absolute layout unchanged |
| 1440px | Desktop unchanged |

---

## 6. Out of scope (per task rules)

- `app/Filament/**`, panel providers
- Hero image assets, copy text, CTA hrefs/behaviour
- Feature wheel section (separate prior audit: `home-hero-mockup-overflow-2026-08-13.md`)
- Commits, pushes, test runs (Phase 3)

---

## Phase boundary

**Phase 1 complete.** No Blade, CSS, JS, test, commit, or push changes were made in Phase 1.

**Phase 2 complete (2026-08-19).** CSS-only changes in `public/css/public-home.css`. No tests run yet.

**STOP GATE 2 — awaiting Najdi visual confirmation on a real narrow viewport before Phase 3 (Pest suite).**

---

## Phase 2 — Implementation summary

### Files changed

| File | Change |
|------|--------|
| `public/css/public-home.css` | Text overflow guards; desktop-only absolute pill layout (`min-width: 961px`); stacked pill flow at `max-width: 960px` |

No Blade, JS, asset, commit, or push changes.

### 2.1 Text overflow fixes

Added to base hero copy selectors:

- `min-width: 0`, `max-width: 100%` (or `min(…, 100%)` where a cap existed), `overflow-wrap: break-word` on `.tl-ph-hero__copy`, `__eyebrow`, `__heading`, `__heading-line`, `__support`
- Replaced `.tl-ph-hero__heading { max-width: none }` at ≤600px with `max-width: 100%`
- Replaced `.tl-ph-hero__heading { max-width: 20ch }` at ≤960px with `max-width: 100%`

### 2.2 Floating pills fixes

- Moved `position: absolute` and all five per-pill `% top/right` + float animations into `@media (min-width: 961px)` — desktop rules unchanged
- At `@media (max-width: 960px)`:
  - `.tl-ph-hero__visual` → `display: flex; flex-direction: column; gap: 0.75rem; position: static`
  - `.tl-ph-hero__fcard` → `position: static; width: 100%; max-width: 22rem; margin-inline: auto`
  - `.tl-ph-hero__connectors` → `display: none`
  - Scene/visual `min-height` reset to `0` / `auto` (removed tall placeholder boxes sized for absolute overlay)
  - Hero section `min-height` clamps removed at ≤960px and ≤600px so height follows content
- Removed obsolete absolute `% top/right` overrides from ≤960px, ≤600px, and ≤380px blocks

---

## Phase 2 — Before/after by breakpoint

| Width | Before | After (expected) |
|-------|--------|------------------|
| **360px** | Headline/support could bleed past padded copy edge; five pills piled absolutely in ~280–340px scene box overlapping bg | Text wraps inside `--hp-content-pad` inset; pills stack vertically below CTAs; no pill overlap with copy |
| **390px** | Same overflow + pile (device repro width) | Same fix as 360px — primary validation target |
| **768px** | Single-column hero but pills still `position: absolute` with `%` offsets in short scene | Pills in normal flex column flow; connectors hidden; CTAs unobstructed |
| **1024px** | Two-column desktop grid; absolute floating pills (correct) | **Unchanged** — absolute layout gated to `min-width: 961px` with original offsets |
| **1440px** | Desktop floating layout (correct) | **Unchanged** |

### Horizontal scroll

- `body` already has `overflow-x: clip` via `home.css`
- Copy containers now shrink/wrap; stacked pills use `width: 100%; max-width: 22rem` — no expected horizontal scroll at any target width

### CTA visibility

- DOM order unchanged: copy → CTAs → scene (pills). Stacked pills render **after** `.tl-ph-hero__actions`, so buttons remain fully visible and tappable above the pill list.

---

## Phase 3 (pending)

- Run full Pest suite twice inside `docker compose exec app ...`
- Report pass/fail/skip counts; both runs must match
- No commit or push unless Najdi explicitly requests
