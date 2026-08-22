# TheraLink Home Page UX Audit — 2026-08-22

Scope: public Home page only (`/home` as rendered locally). No code changes made.

Method:
- Read source from [resources/views/public/home.blade.php](/home/user/myproject/resources/views/public/home.blade.php), [resources/views/public/partials/waiting-list-section.blade.php](/home/user/myproject/resources/views/public/partials/waiting-list-section.blade.php), [resources/views/partials/public-subscription-plans.blade.php](/home/user/myproject/resources/views/partials/public-subscription-plans.blade.php), [public/css/public-home.css](/home/user/myproject/public/css/public-home.css), [public/css/filament/public/home.css](/home/user/myproject/public/css/filament/public/home.css), and [public/css/filament/public/waiting-list.css](/home/user/myproject/public/css/filament/public/waiting-list.css).
- Confirmed live HTML once from `http://127.0.0.1:8080/home`.
- Exact pixel values below are derived from current CSS formulas with a 16px root size unless otherwise noted.
- Where I infer rendered behavior from source rather than a browser measurement, I label it `Inferred`.

## 1. Hero Floating Feature Cards (Mobile)

What is broken:
- At `<= 960px`, the floating cards stop being floating cards and become a centered vertical stack under the hero copy, each `width: 100%` with `max-width: 22rem` and `animation: none !important` ([public/css/public-home.css:2118](/home/user/myproject/public/css/public-home.css:2118)).
- The connector SVG is also removed on tablet/mobile with `display: none` at `<= 960px` ([public/css/public-home.css:2114](/home/user/myproject/public/css/public-home.css:2114)).
- Because the cards are no longer absolutely positioned over the photo, the image loses the intended “cards over scene” composition and the hero turns into copy, then a full card stack.

Component and animation logic:
- Markup lives in [resources/views/public/home.blade.php:185](/home/user/myproject/resources/views/public/home.blade.php:185) through [resources/views/public/home.blade.php:239](/home/user/myproject/resources/views/public/home.blade.php:239).
- Entrance timing is in [public/css/public-home.css:426](/home/user/myproject/public/css/public-home.css:426) through [public/css/public-home.css:520](/home/user/myproject/public/css/public-home.css:520).
- Desktop float keyframes and per-card placement are in [public/css/public-home.css:662](/home/user/myproject/public/css/public-home.css:662) through [public/css/public-home.css:724](/home/user/myproject/public/css/public-home.css:724).
- JS that triggers `.hero-ready` and the chain walk is in [public/js/public-home.js:20](/home/user/myproject/public/js/public-home.js:20) through [public/js/public-home.js:142](/home/user/myproject/public/js/public-home.js:142).

Current mobile switch behavior:
- `@media (max-width: 960px)`:
  - hero becomes single-column: `grid-template-columns: 1fr`
  - scene becomes static block flow
  - connectors hidden
  - cards become `position: static`
  - cards become `width: 100%`, `max-width: 22rem`
  - cards get `animation: none !important`
  - source: [public/css/public-home.css:2052](/home/user/myproject/public/css/public-home.css:2052) through [public/css/public-home.css:2126](/home/user/myproject/public/css/public-home.css:2126)
- `@media (max-width: 600px)` further tightens card padding and icon/title sizes but still keeps animation disabled ([public/css/public-home.css:2269](/home/user/myproject/public/css/public-home.css:2269)).
- `@media (max-width: 380px)` hides card body copy entirely, leaving title-only cards ([public/css/public-home.css:2456](/home/user/myproject/public/css/public-home.css:2456)).

Exact current card widths:
- `562px` viewport: content width is `562 - 40 = 522px`; card width clamps to `352px` because of `max-width: 22rem`.
- `375px` viewport: content width is `375 - 40 = 335px`; card width is `335px`.

Hero image dimensions and crop:
- Native image: `1672 × 941` (`1.7779:1`) from the `<img>` tag and file metadata ([resources/views/public/home.blade.php:155](/home/user/myproject/resources/views/public/home.blade.php:155)).
- Current image rule is `object-fit: cover`.
- Object position changes by breakpoint:
  - desktop default: `72% center` ([public/css/public-home.css:270](/home/user/myproject/public/css/public-home.css:270))
  - `<= 1120px`: `74% center` ([public/css/public-home.css:2035](/home/user/myproject/public/css/public-home.css:2035))
  - `<= 960px`: `68% 38%` ([public/css/public-home.css:2064](/home/user/myproject/public/css/public-home.css:2064))
  - `<= 600px`: `62% 32%` ([public/css/public-home.css:2234](/home/user/myproject/public/css/public-home.css:2234))
  - `<= 380px`: `58% 28%` ([public/css/public-home.css:2452](/home/user/myproject/public/css/public-home.css:2452))
- Inferred result: mobile progressively pans left/up to keep more of the therapist subject visible, but the current card-stack layout consumes the scene area anyway.

Proposed direction:
- Keep cards over the image on mobile, but convert them to compact chips: icon + short label only.
- Preserve current desktop entrance sequencing and chain timing:
  - first card at `0.48s`
  - walker starts after `0.88s`
  - remaining cards at `25/50/75/100%` of the `3.2s` walk
- Target chip widths in the `7rem` to `9rem` range so the photo remains visible around them.

## 2. SPIN Feature Wheel — Image Cropping

Important clarification:
- The current wheel does not use raster spoke thumbnails or a raster hub graphic.
- Spokes are button cards with inline Heroicons ([resources/views/public/home.blade.php:313](/home/user/myproject/resources/views/public/home.blade.php:313)).
- The hub is a CSS circle containing text, not an image ([resources/views/public/home.blade.php:303](/home/user/myproject/resources/views/public/home.blade.php:303)).
- The only raster images in this module are the showcase screenshots below the wheel ([resources/views/public/home.blade.php:333](/home/user/myproject/resources/views/public/home.blade.php:333)).

Exact rendered container sizes:

| Role | Desktop (`>= 601px`) | Mobile (`562×896`) |
| --- | ---: | ---: |
| Spoke item box | `76 × 69.6px` | `67.2 × 62.4px` |
| Spoke icon badge inside item | `29.6 × 29.6px` | `29.6 × 29.6px` |
| Center hub | `112.64 × 112.64px` | `99.84 × 99.84px` |
| Showcase image panel | `448 × 280px` | `448 × 280px` |

Source of those sizes:
- wheel size default `min(22rem, 86vw)` = `352px` on desktop ([public/css/public-home.css:878](/home/user/myproject/public/css/public-home.css:878))
- wheel size mobile `min(19.5rem, 92vw)` = `312px` at `562px` viewport ([public/css/public-home.css:2315](/home/user/myproject/public/css/public-home.css:2315))
- spoke item default `4.75rem × 4.35rem` = `76 × 69.6px` ([public/css/public-home.css:954](/home/user/myproject/public/css/public-home.css:954))
- spoke item mobile `4.2rem × 3.9rem` = `67.2 × 62.4px` ([public/css/public-home.css:2320](/home/user/myproject/public/css/public-home.css:2320))
- hub uses `inset: 34%`, so inner diameter is `32%` of wheel size ([public/css/public-home.css:1031](/home/user/myproject/public/css/public-home.css:1031))
- stage width is `min(100%, 28rem)` = `448px`; media uses `aspect-ratio: 16 / 10`, so height is `280px` when stage is maxed ([public/css/public-home.css:1096](/home/user/myproject/public/css/public-home.css:1096), [public/css/public-home.css:1117](/home/user/myproject/public/css/public-home.css:1117))

Current image CSS and source ratios:
- Showcase image rule:
  - `overflow: hidden` on media frame ([public/css/public-home.css:1132](/home/user/myproject/public/css/public-home.css:1132))
  - image `width: 100%`, `height: 100%`, `object-fit: cover`, `object-position: top center` ([public/css/public-home.css:1135](/home/user/myproject/public/css/public-home.css:1135))
- Native source dimensions for all eight screenshots: `1254 × 1254` (`1:1`) from file metadata.
- Container aspect ratio is `16:10` (`1.6:1`).
- No `clip-path` is used.
- No `background-size` is used on the screenshot image itself.

Mismatch causing crop:
- The screenshots are square (`1:1`) but the visible frame is wide (`16:10`) and uses `object-fit: cover`.
- That forces left/right cropping on every screenshot once it fills the full `448 × 280px` frame.
- The crop is structural, not asset-specific.

Spec table for future exports:

| Container role | Required export size | Aspect ratio |
| --- | --- | --- |
| Wheel spoke item art if future raster thumbnails are introduced | `152 × 140px` minimum at 2x | `1.086:1` |
| Wheel hub art if future raster hub graphic is introduced | `226 × 226px` minimum at 2x desktop | `1:1` |
| Showcase screenshot panel | `1600 × 1000px` preferred | `16:10` |

Proposed direction:
- Regenerate showcase screenshots to `16:10`.
- If the product UI capture must stay square, switch the frame treatment rather than the export: contain it inside a deliberate background mat instead of covering.

## 3. SPIN Wheel Layout on Mobile

Current DOM order and mobile stacking:
- DOM order is wheel first, then stage/panel second ([resources/views/public/home.blade.php:298](/home/user/myproject/resources/views/public/home.blade.php:298) through [resources/views/public/home.blade.php:363](/home/user/myproject/resources/views/public/home.blade.php:363)).
- At `<= 960px`, `.tl-feature-showcase` changes from a single no-wrap row to `flex-wrap: wrap` with `gap: 2.25rem` ([public/css/public-home.css:2153](/home/user/myproject/public/css/public-home.css:2153)).
- That means the wheel and the image/caption stack vertically on mobile/tablet rather than staying side-by-side.

Does the wheel itself exceed the `562×896` viewport?
- The wheel alone does not.
- At `562px`, wheel diameter is `312px`.
- Largest spoke extent is approximately `104.52px` radius plus `31.2px` half item height, so the full occupied diameter is about `271.44px`, still inside the `312px` wheel viewport.
- The issue is not spoke overflow beyond the wheel box.

What actually creates the “scroll before understanding” problem:
- The mobile section still requires:
  - heading block
  - `312px` wheel
  - hint text
  - `36px` gap
  - `448 × 280px` preview panel
  - caption below it
- So the interaction explanation is split across two vertically stacked panes, and the screenshot/caption lands below the fold more easily than on desktop.

Proposed direction:
- Preferred: mobile-only two-pane composition where the wheel stays visible beside a compact live caption/preview.
- Fallback: swap the drag wheel for a segmented/tabs list on small screens using the same eight features and preview content.

## 4. Waiting-List Form Clarity

Current copy, verbatim:
- Kicker: `Early access`
- Heading: `Join the TheraLink waiting list`
- Lead: `Leave your details and we will reach out when your spot opens. Email is optional.`
- Labels:
  - `Full name *`
  - `Phone *`
  - `Email (optional)`
- Placeholder:
  - `+961 70 123 456`
- Button:
  - `Join waiting list`
- Helper text:
  - `We only use these details to contact you about access. One submission per person.`
- Source: [resources/views/public/partials/waiting-list-section.blade.php:8](/home/user/myproject/resources/views/public/partials/waiting-list-section.blade.php:8) through [resources/views/public/partials/waiting-list-section.blade.php:116](/home/user/myproject/resources/views/public/partials/waiting-list-section.blade.php:116)

Current visual treatment:
- Plain text intro + plain form.
- No adjacent illustration.
- No icon row.
- No benefits list.
- No scarcity counter or “what happens next” timeline.
- The section background is lightly tinted and the form fields are clean, but structurally it is still just copy and inputs ([public/css/filament/public/waiting-list.css:1](/home/user/myproject/public/css/filament/public/waiting-list.css:1)).

Why it feels unclear:
- “Waiting list” names the mechanism, not the value.
- “when your spot opens” implies scarcity but does not say what the user gets first.
- Every surrounding section frames benefits; this one drops into data collection.

Proposed direction:
- Add concrete value props above or beside the form:
  - first access to onboarding slots
  - launch pricing lock
  - setup priority
  - guided migration help
- Add a short “what happens next” sequence or 3-bullet benefits list.
- Add a supporting visual or icon strip so the section matches the rest of the page’s benefit-led pattern.

## 5. Problem → Solution Section on Mobile

What collapses:
- Desktop has a visible legend row: `Before` / gap / `With TheraLink` ([resources/views/public/home.blade.php:379](/home/user/myproject/resources/views/public/home.blade.php:379)).
- At `<= 960px`, `.tl-swap__legend` is hidden and `.tl-swap__arrow` is hidden ([public/css/public-home.css:2132](/home/user/myproject/public/css/public-home.css:2132), [public/css/public-home.css:2142](/home/user/myproject/public/css/public-home.css:2142)).
- Each row becomes a single-column stack (`grid-template-columns: 1fr`) ([public/css/public-home.css:2136](/home/user/myproject/public/css/public-home.css:2136)).

Current mobile identity signal:
- Only the lower “to” block gets a tinted container/border (`.tl-swap__to`), while the “from” block remains plain text ([public/css/public-home.css:2146](/home/user/myproject/public/css/public-home.css:2146)).
- There is no persistent textual “Before” or “After” tag on each row.

Assessment:
- Yes, the column headers and arrows disappear on mobile.
- The before/after relationship remains somewhat inferable from order and green tinting, but it is more ambiguous than desktop.

Proposed direction:
- Add explicit inline tags to each bubble or a persistent left-border/state label so each stacked pair still reads as a transformation, not two unrelated statements.

## 6. Plan Cards on Mobile

Current layout:
- Grid is a wrapping flex row, not a carousel or horizontal scroller ([public/css/public-home.css:1414](/home/user/myproject/public/css/public-home.css:1414)).
- At `<= 600px`, each card becomes `flex: 1 1 100%` with `max-width: none`, so cards stack vertically full-width ([public/css/public-home.css:2365](/home/user/myproject/public/css/public-home.css:2365)).

What breaks:
- On true mobile, the “Custom” card should not clip; it becomes a normal full-width stacked card.
- The likely clipping window is medium desktop/tablet resizing before the wrap feels intentional, because the section uses centered wrapping cards with fixed-ish comfort widths rather than a mobile-specific carousel affordance.
- Live HTML currently renders three cards: `Starter`, `Basic`, `Custom`.

Exact thresholds from current flex rules:
- Each card wants `flex-basis: 18rem` (`288px`) with `max-width: 22rem` (`352px`) and `gap: 1.5rem` (`24px`).
- Three 288px cards plus two gaps need about `912px` before wrapping pressure starts.
- On smaller widths the row wraps rather than scrolls, so the issue is crowding/reflow, not clipped overflow on real mobile.

Carousel/scroll behavior:
- No horizontal scroll.
- No scroll snap.
- No peeking edge.
- No explicit mobile affordance for “more cards”; just vertical stacking.

Proposed direction:
- Keep the mobile vertical stack, but tune spacing so the section reads more intentionally.
- If a swipeable plan deck is desired later, it would need dedicated markup/CSS; the current implementation is not half-way to a carousel.

## 7. Font Family Audit (Public Pages Only)

Fonts currently loaded:
- `Fraunces`
  - self-hosted via `@font-face`
  - `font-display: swap`
  - declared in [public/css/filament/public/home.css:4](/home/user/myproject/public/css/filament/public/home.css:4)
- `Inter Variable`
  - self-hosted via `public/fonts/filament/filament/inter/index.css`
  - every `@font-face` uses `font-display: swap`
  - source file: [public/fonts/filament/filament/inter/index.css](/home/user/myproject/public/fonts/filament/filament/inter/index.css:1)

Shared font tokens:
- `--tl-font: "Inter Variable", "Inter", "Segoe UI", sans-serif`
- `--tl-display: "Fraunces", "Iowan Old Style", "Palatino Linotype", "URW Palladio L", serif`
- source: [public/css/filament/public/home.css:54](/home/user/myproject/public/css/filament/public/home.css:54)

Where they are in effect:
- Body copy, labels, nav, buttons default to `var(--tl-font)` from `body` and button rules ([public/css/filament/public/home.css:149](/home/user/myproject/public/css/filament/public/home.css:149), [public/css/filament/public/home.css:353](/home/user/myproject/public/css/filament/public/home.css:353)).
- Large display headings and plan names use `var(--tl-display)` across Home/About/Policies/Contact.

Consistency across public pages:
- About loads Inter + shared `home.css` + `about.css` ([resources/views/public/about.blade.php:20](/home/user/myproject/resources/views/public/about.blade.php:20)).
- Contact loads Inter + shared `home.css` + `contact.css` ([resources/views/public/contact.blade.php:14](/home/user/myproject/resources/views/public/contact.blade.php:14)).
- Policies loads Inter + shared `home.css` + `policies.css` ([resources/views/public/policies.blade.php:20](/home/user/myproject/resources/views/public/policies.blade.php:20)).
- Home loads the same shared font stack plus `public-home.css` ([resources/views/public/home.blade.php:20](/home/user/myproject/resources/views/public/home.blade.php:20)).

Conclusion:
- The serif headline pairing is intentional, already standardized, and not home-only.
- Inter is already present as the public-site sans. No new sans import is needed.

## 8. Open-Ended Sweep

Additional concrete issues:

1. Hero scene degrades too hard at `<= 960px`.
Cause: the responsive rule removes connectors, absolute positioning, and all float animation in one breakpoint instead of scaling the motif down. Source: [public/css/public-home.css:2114](/home/user/myproject/public/css/public-home.css:2114).

2. Wheel interaction meaning is split below the fold on small screens.
Viewport: especially `375px` and `562px`.
Cause: wheel and panel wrap into separate rows at `<= 960px`, with a `2.25rem` gap. Source: [public/css/public-home.css:2153](/home/user/myproject/public/css/public-home.css:2153).

3. Showcase screenshots are guaranteed to crop.
Viewport: all breakpoints.
Cause: square `1254 × 1254` images inside a `16:10` frame with `object-fit: cover`. Source: [public/css/public-home.css:1135](/home/user/myproject/public/css/public-home.css:1135).

4. Problem/solution loses explicit semantic labeling on mobile.
Viewport: `<= 960px`.
Cause: legend and arrow both hidden while rows stack vertically. Source: [public/css/public-home.css:2132](/home/user/myproject/public/css/public-home.css:2132).

5. Waiting-list section is structurally inconsistent with the rest of the page.
Viewport: all breakpoints.
Cause: text + fields only; no supporting benefit frame or visual anchor. Source: [resources/views/public/partials/waiting-list-section.blade.php:8](/home/user/myproject/resources/views/public/partials/waiting-list-section.blade.php:8).

6. Plan section has no mobile discovery affordance beyond stacking.
Viewport: `<= 600px`.
Cause: not a carousel, not a horizontal scroller, no section-level cue that more cards follow. Source: [public/css/public-home.css:2360](/home/user/myproject/public/css/public-home.css:2360).

7. Testimonials are animation-led but have no mobile-specific interaction enhancement.
Viewport: mobile.
Cause: same marquee model is reused, only card width shrinks; there is no swipe or pagination affordance. Source: [public/css/public-home.css:1232](/home/user/myproject/public/css/public-home.css:1232), [public/css/public-home.css:2331](/home/user/myproject/public/css/public-home.css:2331).

8. Footer navigation may feel dense on narrow screens if content length grows.
Viewport: narrow mobile.
Cause: shared footer keeps five nav links plus three contact links in one compact cluster. Markup: [resources/views/partials/public-footer.blade.php:9](/home/user/myproject/resources/views/partials/public-footer.blade.php:9).

9. No Tailwind responsive utility violation found on the Home page assets reviewed.
Checked: Blade, CSS, JS files tied to the public home page.
Result: no `sm:`, `md:`, `lg:`, `xl:`, `2xl:`, `@screen`, or `@apply` usage found in the home-page files reviewed.

10. Touch target sizing is generally acceptable.
Evidence: shared `.tl-btn` min-height is `50px`, which is comfortably above common mobile guidance ([public/css/filament/public/home.css:353](/home/user/myproject/public/css/filament/public/home.css:353)).
Residual concern: the wheel spoke buttons are only `67.2 × 62.4px` on mobile, which is usable, but dense enough that visual clarity matters more than hit area.

## Prioritized Punch List

1. Fix the SPIN screenshot aspect-ratio mismatch by preparing `16:10` exports or changing the frame strategy.
2. Redesign the hero mobile cards as compact over-photo chips instead of a full-width stack, while preserving current animation timing.
3. Rework the mobile SPIN layout so the selected feature meaning is visible without scrolling to a separate lower panel.
4. Add explicit `Before` / `After` identity markers to each mobile problem-solution row.
5. Reframe the waiting-list section around concrete value and urgency, with a benefit list or supporting visual.
6. Tighten the plan section mobile presentation so the stack feels intentional rather than merely collapsed.
7. Revisit testimonials mobile behavior if interaction polish is a priority after the higher-impact fixes above.
