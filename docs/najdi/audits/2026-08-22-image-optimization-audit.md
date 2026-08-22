# Public Site Image Optimization Audit

Date: 2026-08-22  
Scope: public marketing site Blade views: `resources/views/public/home.blade.php`, `resources/views/public/about.blade.php`, `resources/views/public/contact.blade.php`, `resources/views/public/policies.blade.php`, plus shared public partials in `resources/views/partials`.

## Executive Summary

The homepage currently preloads and eagerly decodes the hero PNG plus all 8 SPIN wheel PNG screenshots. The 8 SPIN screenshots alone total 11,528,838 bytes, about 11.0 MiB, and render at a maximum CSS box of about 448 x 280 px. Their sources are 1586 x 992 px PNGs, so they should be resized to a retina-safe maximum of 896 x 560 px and converted to WebP after approval.

The hero image is not primarily a pixel-dimension problem: it renders as a full-viewport cover image and its source is 1672 x 941 px. Its issue is format/compression: it is a 1.53 MiB PNG and should become a photographic WebP/AVIF-style asset, with optional responsive variants if approved.

No public marketing image references currently use `<picture>`, `srcset`, or `sizes`. Public image assets under `public/Images/...` are served as raw static files; Vite does not process or optimize them.

## Build Pipeline Check

- `vite.config.js` only includes:
  - `resources/css/app.css`
  - `resources/js/app.js`
  - `resources/js/filament/appointments-calendar.js`
- The public marketing views link static CSS and JS from `public/css/...` and `public/js/...`.
- Images referenced as `asset('Images/...')` are served directly from `public/Images/...`.
- No configured image optimizer, responsive image generator, or Vite asset import pattern is currently used for these public images.

## Existing Responsive / Lazy-Loading Patterns

- `<picture>`: none found in scoped public marketing views/partials.
- `srcset` / `sizes`: none found in scoped public marketing views/partials.
- `loading="lazy"`: none found in scoped public marketing image references.
- `loading="eager"`: all 8 SPIN wheel screenshots in `home.blade.php` use `loading="eager"`.
- Preload:
  - `homepage.png` is preloaded as `image/png`.
  - All 8 SPIN wheel PNG screenshots are preloaded as `image/png`.
- Hero image:
  - Uses `fetchpriority="high"`, which is appropriate for the first-viewport hero/LCP candidate.
  - Should not be lazy-loaded.

## Findings Table

| File | Current size | Source dimensions | Rendered dimensions | Format | Reference type | Asset type | Recommended action |
|---|---:|---:|---|---|---|---|---|
| `public/Images/homepage.png` | 1,608,350 B / 1.53 MiB | 1672 x 941 | Hero background: viewport-cover via `.tl-ph-hero__media` / `.tl-ph-hero__bg`, effectively section width x hero height; desktop hero min-height clamps around 620-720 px. Also duplicated in hidden/mobile-photo DOM wrapper. Metadata only on About/Contact/Policies. | PNG | Blade `<img>`, `<link rel="preload">`, OG/Twitter meta | Photo / photographic hero | Convert to photographic WebP, update preload type and references. Consider responsive variants because the image is full-viewport; do not lazy-load hero. |
| `public/Images/spin-images/patient records.png` | 1,409,582 B / 1.34 MiB | 1586 x 992 | `.tl-feature-showcase__media`: max about 448 x 280 CSS px (`--tl-feature-stage-width: min(100%, 28rem)`, aspect `16 / 10`); smaller on narrow viewports. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy; likely lazy-load or load active-first only after approval. |
| `public/Images/spin-images/appointment.png` | 1,354,990 B / 1.29 MiB | 1586 x 992 | Same SPIN showcase frame: max about 448 x 280 CSS px. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy. |
| `public/Images/spin-images/cases and sessions.png` | 1,409,795 B / 1.34 MiB | 1586 x 992 | Same SPIN showcase frame: max about 448 x 280 CSS px. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy. |
| `public/Images/spin-images/exercises.png` | 1,487,077 B / 1.42 MiB | 1586 x 992 | Same SPIN showcase frame: max about 448 x 280 CSS px. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy. |
| `public/Images/spin-images/patient-file.png` | 1,461,064 B / 1.39 MiB | 1586 x 992 | Same SPIN showcase frame: max about 448 x 280 CSS px. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy. |
| `public/Images/spin-images/whatsapp.png` | 1,532,465 B / 1.46 MiB | 1586 x 992 | Same SPIN showcase frame: max about 448 x 280 CSS px. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy. |
| `public/Images/spin-images/analysis.png` | 1,407,630 B / 1.34 MiB | 1586 x 992 | Same SPIN showcase frame: max about 448 x 280 CSS px. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy. |
| `public/Images/spin-images/income.png` | 1,466,235 B / 1.40 MiB | 1586 x 992 | Same SPIN showcase frame: max about 448 x 280 CSS px. | PNG | Blade `<img>`, `<link rel="preload">` | Raster UI screenshot / illustration | Resize to max 896 x 560 and convert to WebP. Reconsider preload/eager policy. |
| `public/Images/Logo-dashboards.png` | 97,675 B / 95.4 KiB | 3509 x 2481 | Nav logo: cropped container 172 x 39.2 CSS px desktop, 154.4 x 35.2 CSS px mobile; image is scaled/cropped by CSS. About hub logo: clamp 78-112 CSS px square with `object-fit: contain`. | PNG | Blade `<img>`, JSON-LD logo URL | Raster logo / brand mark | Evaluate SVG source if available. If raster only, create appropriately sized transparent PNG/WebP or cropped logo asset; current dimensions are excessive even though byte size is modest. |
| `public/Images/icons/whatsapp.svg` | 1,302 B / 1.3 KiB | SVG viewBox 24 x 24 | Hero feature card icon: 15 x 15 CSS px. | SVG | Blade `<img>` via `$card['icon_asset']` | Vector icon | Keep as SVG. No optimization needed beyond optional inline sprite consolidation. |
| `public/favicon-32x32.png` | 1,755 B / 1.7 KiB | 32 x 32 | Browser favicon via `partials.favicon`; not rendered in page DOM. | PNG | `<link rel="icon">` | Raster icon | Keep. Already appropriately sized. |
| `public/apple-touch-icon.png` | 24,995 B / 24.4 KiB | 180 x 180 | Apple touch icon via `partials.favicon`; not rendered in page DOM. | PNG | `<link rel="apple-touch-icon">` | Raster icon | Keep. Already appropriately sized for touch icon use. |

## Inline SVG / CSS Background Notes

- Public CSS external backgrounds are inline `data:image/svg+xml` decorations only:
  - `public/css/filament/public/home.css`
  - `public/css/filament/public/contact.css`
- About page connection graphics and most feature icons are inline SVG/Blade icon components, not static image files under `public/Images`.
- No external raster CSS `background-image` assets were found in the scoped public marketing CSS.

## High-Impact Implementation Plan Pending Approval

Do not implement until Najdi approves this audit.

1. Feature/SPIN screenshots:
   - Convert the 8 PNG files to WebP.
   - Resize each to no more than 896 x 560 px, matching 2x the max rendered 448 x 280 CSS px frame.
   - Update `home.blade.php` preload MIME types and image paths if filenames/extensions change.
   - Review whether all 8 should still be preloaded and eager-loaded. The current behavior front-loads all screenshots.

2. Hero/homepage image:
   - Convert `homepage.png` to a photographic WebP.
   - Preserve sufficient dimensions for full-viewport cover use.
   - Keep `fetchpriority="high"` for the hero image.
   - Do not add `loading="lazy"` to the hero.

3. Logo:
   - Prefer SVG if the source logo is available.
   - Otherwise generate a right-sized raster asset for nav/about hub usage.

4. Loading attributes:
   - Apply `loading="lazy"` only to below-the-fold images after confirming their viewport position.
   - The SPIN section is below the hero, but its current UX intentionally preloads/eager-loads the feature showcase; changing that should be reviewed because it affects perceived spinner behavior.

## Before / After Size Summary

Phase 2 was approved and implemented on 2026-08-22.

| Group | Files | Current total | After total | Status |
|---|---:|---:|---:|---|
| SPIN feature screenshots | 8 | 11,528,838 B / 10.99 MiB | 262,826 B / 256.7 KiB | Resized to 895 x 560 WebP files. Only the default/first screenshot is preloaded/eager-loaded; the other 7 use `loading="lazy"`. |
| Hero homepage image | 1 | 1,608,350 B / 1.53 MiB | 50,228 B / 49.1 KiB | Converted to single WebP at the original 1672 x 941 dimensions to avoid mobile full-bleed behavior changes. |
| Public logo PNG | 1 | 97,675 B / 95.4 KiB | 10,230 B / 10.0 KiB | No SVG source found in the repo. Raster WebP replacement preserves the original canvas aspect to avoid nav/about crop regressions. |
| Public favicons/touch icons | 2 | 26,750 B / 26.1 KiB | No change recommended | Already appropriately sized. |

Total optimized served-image reduction for the implemented hero + SPIN + public logo set: 13,234,863 B before to 323,284 B after, a reduction of 12,911,579 B / 12.31 MiB, about 97.6%.

## Phase 2 Verification

- Confirmed all new WebP assets are served over the local Docker host-network path with `200 image/webp`.
- Captured and visually inspected a browser-rendered 1x contact sheet for the hero, logo, and SPIN images.
- Captured DPR 2 Chromium screenshots for each new WebP asset:
  - `homepage.webp`
  - `Logo-dashboards.webp`
  - `patient records.webp`
  - `appointment.webp`
  - `cases and sessions.webp`
  - `exercises.webp`
  - `patient-file.webp`
  - `whatsapp.webp`
  - `analysis.webp`
  - `income.webp`
- Verified public Blade references no longer point to the old public marketing PNG hero/SPIN/logo assets. Favicons and `Images/icons/whatsapp.svg` were left unchanged as approved.

## Stop Gate

Phase 2 implementation is staged for Najdi review. No commit or push has been performed.
