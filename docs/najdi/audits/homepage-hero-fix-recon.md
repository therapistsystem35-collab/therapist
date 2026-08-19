# Public Homepage Hero Fix — Phase 1 Recon

Date: 2026-08-19

Scope: `/home` public marketing page only. This document records findings; no implementation files were changed.

## Source and rendering

- `routes/web.php:28-30` maps `GET /home` to `App\Http\Controllers\PublicSite\HomeController`.
- `app/Http/Controllers/PublicSite/HomeController.php:13-17` returns `view('public.home', ...)`.
- The hero markup is in `resources/views/public/home.blade.php:94-240`.
- The relevant styles are loaded directly from:
  - `public/css/filament/public/home.css` — shared public-site tokens, navigation/footer styles, and the Fraunces `@font-face`.
  - `public/css/public-home.css` — homepage-only hero layout, cards, connectors, and animation styles.
- The relevant JavaScript is `public/js/public-home.js`, loaded with a normal deferred `<script>` at `resources/views/public/home.blade.php:673-674`.
- This is plain controller-rendered Blade with vanilla JavaScript. The hero is not a Livewire component and has no Alpine, `wire:*`, `x-data`, or `x-init` directives.
- The route is outside a Filament panel and is not currently part of Filament `->spa()` navigation. The current trigger only initializes on initial script execution/`DOMContentLoaded`; there is no `livewire:navigated` listener.

## Font

### Declaration and applied class

- The headline element is:
  - `resources/views/public/home.blade.php:144-147`
  - `<h1 id="tl-ph-hero-heading" class="tl-ph-hero__heading" data-hero-animate>`
- `public/css/public-home.css:307-320` applies:
  - `font-family: var(--tl-display)`
  - `font-size: clamp(2.25rem, 5vw, 4.5rem)`
  - `font-weight: 600`
  - `line-height: 1.02`
  - `letter-spacing: -0.025em`
- `public/css/filament/public/home.css:57` declares:
  - `--tl-display: "Fraunces", "Iowan Old Style", "Palatino Linotype", "URW Palladio L", serif`
- The same shared CSS defines the face at `public/css/filament/public/home.css:6-15` as:
  - family name: `Fraunces`
  - style: normal
  - variable weight range: `500 700`
  - source: `/fonts/fraunces/fraunces-latin-wght-normal.woff2`
- The declared family name and the family requested through `.tl-ph-hero__heading` match exactly: `Fraunces`. The requested weight `600` is within the declared `500 700` range.
- There is no scoped `<style>` block and no Tailwind class on the headline overriding this. Responsive rules only reduce the headline size at 1120px, 960px, and 600px.

### Loading/build path

- The font is self-hosted, not loaded from Google Fonts, Bunny Fonts, or another CDN.
- `resources/views/public/home.blade.php:27-30` preloads the same Fraunces URL using Laravel's `asset()` helper. The shared stylesheet is loaded before the homepage stylesheet at lines 48-52.
- The homepage does not load the Vite entry with `@vite`. The public-site CSS, JS, image, and font are direct static files under `public/`.
- `vite.config.js` only builds `resources/css/app.css`, `resources/js/app.js`, and `resources/js/filament/appointments-calendar.js`.
- `public/build/manifest.json` contains only those three entries. It does **not** contain Fraunces. This is expected for the present direct-`public/` setup: Vite neither emits nor copies the homepage font.
- Container filesystem verification:
  - `/var/www/html/public/fonts/fraunces/fraunces-latin-wght-normal.woff2` exists and is 67,304 bytes.
  - Its first four bytes are `77 4f 46 32` (`wOF2`), the WOFF2 signature.
  - The CSS root URL `/fonts/fraunces/fraunces-latin-wght-normal.woff2` maps to that file when Laravel/Nginx uses `/var/www/html/public` as the web root.

### Finding

The repository/container evidence does **not** confirm a source-level font load failure. The family name, weight range, preload URL, CSS URL, and on-disk file agree. Also, the current CSS intentionally asks for a serif face at up to `4.5rem`/72px and weight 600, so “large/heavy serif” is partly explained by the authored rules themselves.

A production-only failure is still possible (for example, stale deployed shared CSS, the font omitted from the deployed static files, an unexpected web-root/base-path, or caching), but that cannot be established from filesystem inspection alone. Confirming which face the browser actually selects would require a later browser/network/computed-style check, which was explicitly excluded from this phase.

## Connector/Animation

### Current DOM and visual order

`$heroFeatureCards` at `resources/views/public/home.blade.php:95-131` contains **five**, not four, cards. The loop preserves this DOM order:

1. Appointments
2. Session Notes
3. WhatsApp Reminders
4. Patient Records
5. Progress Tracking

Desktop CSS positions them as follows (`public/css/public-home.css:712-742`):

- Appointments: top/right (`top: -5%; right: -3%`)
- WhatsApp Reminders: upper-right (`top: 22%; right: -4%`)
- Session Notes: middle-left (`top: 37%; left: -9%`)
- Patient Records: lower-right (`top: 53%; right: -6%`)
- Progress Tracking: bottom-right (`bottom: -5%; right: -1%`)

Therefore, the intended four-card right-edge order named in the prompt is present visually as Appointments → WhatsApp Reminders → Patient Records → Progress Tracking, but a fifth Session Notes card branches to the left. This extra card/branch is the source of part of the left-right/diagonal reading and must be explicitly resolved before implementation.

### How connectors are drawn

- Connectors are inline SVG in `resources/views/public/home.blade.php:186-211`, overlaid absolutely by `public/css/public-home.css:569-603`.
- The SVG uses a normalized `viewBox="0 0 100 100"` with four separate cubic Bézier paths:
  1. `M 78 10 C 85 14, 88 20, 89 27`
  2. `M 90 31 C 94 40, 94 49, 91 57`
  3. `M 90 61 C 89 72, 86 81, 82 90`
  4. `M 8 43 C 13 40, 18 38, 25 37`
- Paths 1-3 form three separated segments down the right edge. Path 4 is an independent left-side segment for Session Notes. Eight endpoint circles are hard-coded separately.
- The right path segments contain deliberate coordinate gaps (`27 → 31` and `57 → 61`) and are not one continuous SVG path. The last segment ends at `(82, 90)`, while Progress Tracking is independently positioned with CSS; no layout measurement attaches an endpoint to the card. This explains why Progress Tracking can look disconnected.
- On screens at or below 600px, connectors are hidden entirely (`public/css/public-home.css:2307-2309`).

### Trigger and sequencing

- `public/js/public-home.js:30-52` finds `.tl-ph-hero` and adds `.hero-ready` after a double `requestAnimationFrame`.
- Initialization occurs on initial `DOMContentLoaded` (or immediately if the document is already ready) at `public/js/public-home.js:639-656`.
- An inline head script in `resources/views/public/home.blade.php:69-83` adds `.js-ready` and force-adds `.hero-ready` after two seconds as a failure fallback.
- No `IntersectionObserver`, `x-intersect`, GSAP, canvas, or per-card JavaScript controls the hero chain. The page's `IntersectionObserver` is for below-fold reveal elements, not the hero cards/connectors.
- All four connector paths share the same CSS transition and delay (`1.7s`, delay `0.4s`) at `public/css/public-home.css:497-506`; consequently, every line starts drawing at the same time.
- All connector nodes also share one reveal delay (`1.7s`) at lines 508-516.
- Card entrance delays are:
  - Appointments: `0.55s`
  - WhatsApp Reminders: `0.62s`
  - Session Notes: `0.70s`
  - Patient Records: `0.78s`
  - Progress Tracking: `0.86s`
- Those card delays are staggered, but they are not interleaved with individual line draws. The result is not `card → line → card → line`; lines draw together while cards enter in a separate rapid sequence.
- Each card also runs an independent infinite vertical float animation with its own duration/start delay. This affects motion after entrance but does not define connector order.
- Since `/home` is currently a normal Blade navigation target, lack of `livewire:navigated` handling is not a current defect. If the page is later mounted/revisited inside Livewire SPA navigation, this initializer would need an idempotent `livewire:navigated` hook and reset behavior.

## Assets

### WhatsApp icon

- The floating WhatsApp card uses `heroicon-o-chat-bubble-left-right` at `resources/views/public/home.blade.php:111-115`, rendered through `<x-dynamic-component>` at lines 225-229. It is a generic Heroicon, not the WhatsApp brand glyph.
- No reusable standalone WhatsApp SVG/component or installed brand-icon integration was found in application/public assets.
- `public/Images/spin-images/whatsapp.png` contains a WhatsApp glyph inside a full feature-preview raster image, but it is not a standalone icon suitable for this card.
- `simple-icons/simple-icons` appears only as package metadata/suggestion in `composer.lock`; it is not a direct Composer dependency or an icon component used by the application.
- A brand glyph therefore needs to be supplied/added (for example, as an approved local SVG/image or an approved brand-icon package). Heroicons itself does not provide brand logos.

### Hero photo/notebook

- The hero image is `public/Images/homepage.png`, referenced in the preload at `resources/views/public/home.blade.php:33` and in the figure at lines 213-223.
- It is a 1536×1024 PNG. The visible notebook is white/cream with a TheraLink wordmark, not dark green.
- No second dark-green notebook hero image or other notebook/hero raster variant was found under `public/` or `resources/`.
- Legacy public 3D workspace JavaScript contains a generated notebook mesh, but it is not an alternative photo asset and is not used by this current hero.
- A matching dark-green notebook image must be provided or explicitly approved for generation/sourcing; CSS cannot reliably recolor only the notebook within this flattened photograph.

### Trusted-by avatars

- `resources/views/public/home.blade.php:163-169` renders four empty `<span>` elements, not `<img>` elements.
- `public/css/public-home.css:407-435` fills those circles with four CSS gradients. There are no broken/missing `src` attributes.
- No public headshot/portrait/avatar image assets were found that could be swapped into this stack.
- Real headshots therefore need approved/licensed image files (and corresponding alt/decorative treatment). Existing `ui-avatars.com` support elsewhere in the application only generates initials and does not satisfy the real-headshot requirement.

## Open Questions

1. The current hero has five cards, while the approved chain names four. Should **Session Notes be removed from the hero entirely**, or retained elsewhere without a connector? A single four-card right-edge chain requires an explicit decision on this extra card.
2. The source-level Fraunces setup is internally consistent. Should Phase 2 preserve Fraunces and adjust only its size/weight/tightness, or is the mockup based on a different display typeface? If different, please provide/identify the licensed font asset.
3. May Phase 2 include a browser/network/computed-style verification against the target deployment, or should verification remain build/filesystem-only?
4. No dark-green notebook photo exists. Should Najdi provide the approved mockup asset, approve generation/sourcing of a replacement, or leave `public/Images/homepage.png` unchanged while font/animation work proceeds?
5. Which approved WhatsApp brand asset strategy should be used: a supplied local icon, a newly added local brand SVG/image, or an approved icon package?
6. No headshots exist in the repository. Please provide approved/licensed images or confirm that the gradient placeholders should remain for this pass.
7. Should the single connector chain remain hidden on mobile as it is now, or should a mobile chain treatment be included in Phase 2?

## Phase boundary

Phase 1 stops with this document. No homepage, CSS, JavaScript, Filament, asset, test, build, commit, or push changes were made.
