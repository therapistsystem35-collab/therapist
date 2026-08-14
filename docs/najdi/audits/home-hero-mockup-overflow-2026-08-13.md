# Home Hero Wheel — Mockup Card Overflow Recon - 2026-08-13

Scope: recon only for `/home` "Key features" wheel + mockup preview card. No Blade/CSS/JS changes made.

## Symptom

On desktop-width viewports (roughly 961px+, where the two-column wheel layout applies), selecting a
spoke in `resources/views/public/home.blade.php` shows a mockup preview card (browser-chrome
screenshot + caption) that is cut off at the bottom — either the lower rows of the screenshot, the
caption heading/copy, or both, depending on viewport height. This happens for every spoke (confirmed
in screenshots for "Exercise library" and "Income tracking"), not just on short/mobile screens.

## Root cause

The mockup card's height is **entirely driven by viewport width, with no ceiling tied to viewport
height.**

`public/css/public-home.css:643-652` lays out the wheel + mockup as a two-column grid:

```css
.tl-feature-showcase {
    --tl-wheel-size: min(22rem, 86vw);
    --tl-wheel-radius: 7.35rem;
    max-width: var(--hp-content-max);   /* 72rem / 1152px */
    margin-inline: auto;
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: clamp(1.5rem, 4vw, 2.75rem);
    align-items: center;
}
```

The wheel column (`auto`) is capped at ~22rem (352px). The mockup column (`minmax(0, 1fr)`) has **no
upper bound** — it fills all remaining space up to the 1152px grid max-width. At typical desktop
widths (1280–1600px) that puts the mockup stage at roughly 700–850px wide.

`public/css/public-home.css:875-891` then forces the mockup card to be a perfect square of that width:

```css
.tl-feature-showcase__media {
    margin: 0;
    position: relative;
    flex: 0 0 auto;
    width: 100%;
    aspect-ratio: 1 / 1;   /* height == width, no matter how large width gets */
    ...
    overflow: hidden;
}
```

So a wide (but perfectly normal-height) desktop window produces a mockup square that is 700–850px
*tall* — plus the caption below it (`.tl-feature-showcase__caption-title` / `-copy`,
`public-home.css:946-959`, ~90–110px including the `1rem` gap from `.tl-feature-showcase__panel`,
`public-home.css:864-869`).

Nothing above the showcase is viewport-height-aware either. Stacking the numbers for a common
1440×800 laptop window:

- Nav clearance + hero (`--tl-nav-clearance` = `--tl-nav-top-offset` + `--tl-nav-height` (56px),
  `home.css:51-55`; hero scene min-height `clamp(320px, 42vw, 420px)`, `public-home.css:340-343`) ≈
  600–650px before the features section even starts.
- Features section heading + padding (`--hp-section-gap` = 3.5rem top, `public-home.css:90-93`, plus
  `.tl-section__heading`, `public-home.css:95-99`) ≈ 100–120px.
- Mockup square at ~756px wide/tall (1152 − 352 wheel − 44 gap, at 1440px viewport width) + caption
  ≈ 870–900px.

Total ≈ 1700–1750px of content before the caption ends, on an 800px-tall window. By the time the
showcase scrolls into view, the visible 800px slice shows the section heading and most — but not
all — of the square screenshot, with the caption entirely below the fold. This matches the reported
symptom exactly: sometimes the bottom rows of the image are the first thing to go, sometimes the
whole caption disappears, depending on exact viewport height and how far the user has scrolled.

This is width-only scaling (`aspect-ratio: 1/1` off a fluid `1fr` column, with wheel size itself only
capped via `86vw`, not `vh`) with **no responsive shrink keyed to viewport height** — matching the
third bullet in the task brief. It is not caused by:

- **A fixed/max-height on the hero or mockup card** — there isn't one; the opposite problem exists
  (no cap at all on the mockup card's height).
- **`overflow: hidden` clipping the card** — `.tl-feature-showcase__media` does have `overflow:
  hidden` (`public-home.css:890`), but it's decorative (rounds the corners, contains the gradient
  background) and does not actually crop anything: every screenshot in
  `public/Images/spin-images/` is a true 1254×1254 PNG (verified), matching the box's `aspect-ratio:
  1/1` and the `<img>`'s `width:100%; height:auto; object-fit:contain;` (`public-home.css:893-899`),
  so image and box always agree — the box itself is just too tall for the viewport, not clipping its
  own contents.
- **JS scroll/height logic** — `initFeatureShowcase()` in `public/js/public-home.js:345-464` only
  toggles `hidden` / `is-active` classes and rewrites the wheel's `transform`s on spoke selection; it
  never measures or sets heights, and never calls `scrollIntoView`/`scrollTo`. The bug reproduces
  identically for every spoke because they all share the same square aspect ratio and the same
  viewport-width-driven sizing — nothing spoke-specific is happening.

Below 960px (`@media (max-width: 960px)`, `public-home.css:1619,1753-1765`) the grid stacks to one
column and the stage width is capped at `min(100%, 40rem)` (640px) — still no `vh` awareness, but the
narrower column keeps the square small enough in practice that the problem is far less visible there.
This is why the bug reads as desktop-specific despite having the same underlying cause at all widths.

## Affected files / selectors

- `public/css/public-home.css:643-652` — `.tl-feature-showcase` grid (unbounded `1fr` mockup column).
- `public/css/public-home.css:875-891` — `.tl-feature-showcase__media` (`aspect-ratio: 1/1` off that
  unbounded width, no `max-height`).
- `public/css/public-home.css:858-862` — `.tl-feature-showcase__stage` (`min-height: 20rem` only; no
  max).
- `public/css/public-home.css:864-869` — `.tl-feature-showcase__panel` (flex column stacking media +
  caption, so caption height is additive on top of the oversized square).
- `public/css/public-home.css:946-959` — `.tl-feature-showcase__caption-title` /
  `-caption-copy` (the text that ends up below the fold).
- `public/css/public-home.css:1753-1765` (inside `@media (max-width: 960px)`) — where the stage
  currently does get a width cap; no equivalent exists above 960px or for height.
- `resources/views/public/home.blade.php:307-348` — markup for `.tl-feature-showcase__stage` /
  `__panel` / `__media` / `__caption`, confirms structure (figure + caption stacked, no scroll
  wrapper).
- `public/js/public-home.js:345-464` — `initFeatureShowcase()`; ruled out as a contributor (no height
  or scroll logic).
- `public/Images/spin-images/*.png` — all 1254×1254, confirmed square and matching the declared
  `width`/`height` attributes in the Blade `$homeFeatures` array
  (`resources/views/public/home.blade.php:196-253`); ruled out as a contributor.

## Proposed fix approach (not implemented)

Cap the mockup card's size against viewport height, not just viewport width, so the square can never
grow taller than the space actually available on screen — mirroring how `--tl-wheel-size` already
caps itself with `86vw`, but for `vh` on the mockup side. Concretely (for review, not applied):

1. On `.tl-feature-showcase__media` (`public-home.css:875-891`), replace the unconditional `width:
   100%` with something like `width: min(100%, 60dvh)` (or introduce a `--tl-mockup-max` token set in
   `.tl-feature-showcase`, e.g. `clamp(16rem, 55dvh, 100%)`). Because the box is a 1:1 square, capping
   the width by a `dvh`-based value also caps the height — the square will simply stop growing once it
   would no longer fit vertically, and will center within the remaining `1fr` column space instead of
   stretching to fill it.
2. Verify `.tl-feature-showcase__stage` (`public-home.css:858-862`) and `.tl-feature-showcase__panel`
   (`864-869`) don't fight that cap — `min-height: 20rem` is fine to keep, just confirm no other rule
   forces the panel/stage to stretch the media back to full column width.
2b. Re-check the `align-items: center` on `.tl-feature-showcase` (`public-home.css:643-652`) once the
   media has a real max size — with the square no longer forced to match the tall `1fr` column, the
   grid row height will shrink toward the wheel's height, so the two columns should end up closer in
   height and better vertically balanced.
3. Leave the spin wheel's own sizing/positioning/JS untouched, per the task constraint — only the
   `.tl-feature-showcase__stage`/`__media`/`__caption` box sizing and the section's vertical space
   need to change.
4. Sanity-check the existing `@media (max-width: 960px)` override (`public-home.css:1753-1765`) still
   makes sense once a `dvh`-based cap exists above 960px — it may become largely redundant, or may
   just need the same `dvh` cap applied for consistency down to mobile widths.

No code changes have been made. Awaiting review before implementing.
