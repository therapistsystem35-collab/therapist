# Spin Wheel Selection And Preload Audit - 2026-08-15

## Scope

Phase 1 read-only recon for the TheraLink public homepage feature wheel at `/home`.

No product code was changed. No tests were run in this phase because the request stops at recon.

## Component And File Map

- Route: `routes/web.php` maps `GET /home` to `App\Http\Controllers\PublicSite\HomeController`.
- Controller: `app/Http/Controllers/PublicSite/HomeController.php:13-17` renders `public.home` and only adds `plansPreview`; it does not participate in the wheel interaction.
- Blade view: `resources/views/public/home.blade.php`.
  - Stylesheets load at `resources/views/public/home.blade.php:37-41`.
  - Feature data is defined in `$homeFeatures` at `resources/views/public/home.blade.php:195-253`.
  - Wheel markup is at `resources/views/public/home.blade.php:262-305`.
  - Preview panels/images are rendered at `resources/views/public/home.blade.php:307-345`.
  - The homepage JS is loaded as `js/public-home.js` at `resources/views/public/home.blade.php:561-562`.
- Client logic: `public/js/public-home.js`.
  - `initFeatureShowcase()` starts at `public/js/public-home.js:345`.
  - It binds tabs, panels, the wheel disc, and the spin button at `public/js/public-home.js:352-358`.
  - Rotation math is in `normalize()`, `shortestDelta()`, `rotationForIndex()`, and `nearestIndex()` at `public/js/public-home.js:379-399`.
  - Wheel painting is handled by `paint()` at `public/js/public-home.js:405-414`.
  - Selection and preview panel switching are handled by `setActive()` at `public/js/public-home.js:430-464`.
  - Drag landing is handled through `runInertia()` and `settleToNearest()` at `public/js/public-home.js:488-514`.
  - Manual spoke selection is handled in `onPointerDown()` at `public/js/public-home.js:521-529`.
  - Spin button selection is handled at `public/js/public-home.js:585-592`.
- CSS: `public/css/public-home.css`.
  - Wheel layout and spokes: `public/css/public-home.css:643-856`.
  - Preview stage and media: `public/css/public-home.css:858-899`.
  - Wheel transition timing: `public/css/public-home.css:961-965`.
  - Preview entrance animation: `public/css/public-home.css:967-969`.
  - Responsive preview sizing: `public/css/public-home.css:1753-1765` and `public/css/public-home.css:1892-1905`.

There is no Alpine.js component and no Livewire component for this widget in the local source. The interaction is vanilla JS in `public/js/public-home.js`.

## Landing And Selection Trace

The wheel has one central selection function: `setActive(index, options)` in `public/js/public-home.js:430-464`.

`setActive()` does three things:

- Computes the normalized selected index and target rotation (`public/js/public-home.js:431-440`).
- Applies wheel transforms and active tab/ARIA state (`public/js/public-home.js:442-449`).
- Shows the matching preview panel by removing `hidden` and adding `is-active`, while hiding every other panel (`public/js/public-home.js:451-459`).

Manual click path:

- `onPointerDown()` detects `[data-feature-tab]`.
- It parses `data-feature-index`.
- It calls `setActive(index, { animate: true })`.
- Reference: `public/js/public-home.js:521-529`.

Drag/inertia landing path:

- `onPointerUp()` calls `runInertia()` when the wheel was dragged.
- `runInertia()` repeatedly calls `paint(rotation + velocity)` while coasting.
- When velocity is below threshold, it calls `settleToNearest()`.
- `settleToNearest()` calls `setActive(nearestIndex(rotation), { animate: true })`.
- References: `public/js/public-home.js:488-514` and `public/js/public-home.js:571-583`.

Spin button path:

- The Spin button click computes a random hop count.
- It calls `setActive(activeIndex + hops, { animate: true, spins: 2, spinsDir: 1 })`.
- Reference: `public/js/public-home.js:585-592`.

## Bug 1 Finding: Landing Vs Click Divergence

In the local source, manual spoke clicks, drag settling, keyboard navigation, and Spin button clicks all route through `setActive()`. Statically, I do not see a separate landing codepath that only highlights a spoke without switching the preview panel.

The important behavioral mismatch I do see is timing:

- The Spin button calls `setActive()` immediately when the spin starts (`public/js/public-home.js:585-592`).
- The CSS wheel transition lasts `0.7s` (`public/css/public-home.css:961-965`).
- There is no `transitionend` or post-spin callback that fires selection exactly when the wheel visually lands.

So the current local source does not match the reported "highlight but no preview until second click" failure literally. It does, however, show that spin selection is not landing-driven; selection happens at animation start. If the deployed behavior differs, the likely causes are either a cached/stale `public/js/public-home.js` on production or a timing/rendering issue where the panel image is selected but still not visible because its lazy-loaded image has not fetched/decoded yet. Bug 2 below is a concrete source-level cause for that perceived "selected but no preview" state.

## Bug 2 Finding: Preview Image Loading Delay

The preview images are rendered inline in Blade as normal `<img src="...">` elements, not loaded by AJAX/fetch/background-image/Livewire.

However, every preview image is marked `loading="lazy"` and `decoding="async"` at `resources/views/public/home.blade.php:320-327`.

All non-initial panels also render with the `hidden` attribute (`resources/views/public/home.blade.php:309-313`) and are `display: none` unless active (`public/css/public-home.css:864-872`). That combination gives the browser permission to defer fetching and decoding the hidden screenshots until they are selected. Because these screenshots are above-the-fold hero content for the feature widget, lazy loading is the specific cause of the selection-time delay.

There is no Livewire round-trip involved in image display.

## Image Cutoff Check

The previously noted bottom-cutoff issue does not look obviously present in the current CSS/assets:

- Every listed PNG is 1254 x 1254.
- The media container uses `aspect-ratio: 1 / 1` (`public/css/public-home.css:875-880`).
- The images render `width: 100%` and `height: auto` (`public/css/public-home.css:893-896`), which makes a 1:1 image fit a 1:1 container.
- `object-fit: contain` is present (`public/css/public-home.css:897`), but it is effectively redundant while `height` remains `auto`.
- Responsive rules keep the media square and remove min-height constraints (`public/css/public-home.css:1759-1765` and `public/css/public-home.css:1902-1905`).

I did not run a browser screenshot in this phase, so this is a static assessment rather than a visual confirmation.

## Image Assets

All feature screenshots live in `public/Images/spin-images/`. All are PNG, RGB, non-interlaced, 1254 x 1254.

| Feature | Asset | Size |
| --- | --- | ---: |
| Patient records | `public/Images/spin-images/patient records.png` | 1,500,307 bytes |
| Appointment calendar | `public/Images/spin-images/appointment.png` | 1,428,377 bytes |
| Cases & sessions | `public/Images/spin-images/cases and sessions.png` | 1,503,435 bytes |
| Exercise library | `public/Images/spin-images/exercises.png` | 1,596,680 bytes |
| Clinical templates | `public/Images/spin-images/patient-file.png` | 1,518,428 bytes |
| WhatsApp reminders | `public/Images/spin-images/whatsapp.png` | 1,568,898 bytes |
| Practice analytics | `public/Images/spin-images/analysis.png` | 1,503,953 bytes |
| Income tracking | `public/Images/spin-images/income.png` | 1,509,646 bytes |

Total image payload for eager/preload consideration: 12,129,724 bytes before transfer compression/caching.

## Existing Test Coverage Gap

`tests/Feature/Public/HomepageTest.php` covers `/home` rendering, public availability, plan previews, pricing, and safety around plan content. It does not cover client-side wheel behavior because this interaction lives in browser JavaScript.

For Phase 2 verification, the existing homepage feature test file can still be run to guard server-rendered regressions, but it will not prove spin landing or image preload behavior. A browser-level check would be needed for that.

## Protected Typo Column Check

The protected typo column names from the brief were searched in the homepage view, wheel JS, public homepage CSS, and `HomeController`. None are referenced in this component, and no incidental contact is needed for this task.
