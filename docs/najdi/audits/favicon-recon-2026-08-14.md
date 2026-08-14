# Favicon Recon: Public / Filament Inconsistency

Date: 2026-08-14

Scope: Phase 1 recon only. No favicon assets, app markup, panel config, CSS, business logic, commits, or pushes were changed. This report file is the only repo file written for this task.

## Executive Summary

Favicon handling is inconsistent across TheraLink's layout systems.

- Public `/home` explicitly references `/favicon.ico`, `/favicon.svg`, and `/apple-touch-icon.png`, with no cache-busting.
- Public `/about`, `/contact`, and `/policies` have hand-written `<head>` sections and currently declare no favicon links.
- Filament Admin, Physio, and Patient providers all set `->favicon('/Images/icon.png')`; that file exists, but it is a huge non-square `3509x2481` PNG.
- The custom `/login` page has no favicon links. Since unauthenticated `/admin-dashboard` redirects to `/login`, that can present as "Filament has no favicon" before login.
- No PWA/web manifest icon references were found.

Production and local working-tree assets are not identical. Production currently serves some correctly-sized favicon files (`/favicon.ico` is 32x32 and `/apple-touch-icon.png` is 180x180), but Filament still points to oversized `/Images/icon.png`, and public pages either omit favicon links or reference unversioned files.

## Current Favicon References

### Public Marketing Pages

`resources/views/public/home.blade.php`

- `rel="icon"` -> `{{ asset('favicon.ico') }}`
- `rel="icon"` -> `{{ asset('favicon.svg') }}`
- `rel="apple-touch-icon"` -> `{{ asset('apple-touch-icon.png') }}`
- No `?v=` query string or hashed filename.

Production `/home` renders:

- `https://theralink.cloud/favicon.ico`
- `https://theralink.cloud/favicon.svg`
- `https://theralink.cloud/apple-touch-icon.png`

`resources/views/public/about.blade.php`

- No favicon links in `<head>`.
- Production `/about` also returned no favicon links.

`resources/views/public/contact.blade.php`

- No favicon links in `<head>`.
- Production `/contact` also returned no favicon links.

`resources/views/public/policies.blade.php`

- No favicon links in `<head>`.
- Production `/policies` also returned no favicon links.

`resources/views/partials/head.blade.php`

- `rel="icon"` -> `/favicon.ico` with `sizes="any"`
- `rel="icon"` -> `/favicon.svg` with `type="image/svg+xml"`
- `rel="apple-touch-icon"` -> `/apple-touch-icon.png`
- No `?v=` query string or hashed filename.
- This partial is used by generic auth layout components, but not by the current public marketing pages above.

### Other Standalone Layouts

`resources/views/errors/layout.blade.php`

- `rel="icon"` -> `/favicon.ico` with `sizes="any"`
- `rel="icon"` -> `/favicon.svg` with `type="image/svg+xml"`
- `rel="apple-touch-icon"` -> `/apple-touch-icon.png`
- No cache-busting.

`resources/views/welcome.blade.php`

- `rel="icon"` -> `/favicon.ico` with `sizes="any"`
- `rel="icon"` -> `/favicon.svg` with `type="image/svg+xml"`
- `rel="apple-touch-icon"` -> `/apple-touch-icon.png`
- No cache-busting.

`resources/views/auth/login.blade.php`

- No favicon links.
- Production `/login` also returned no favicon links.
- This matters because unauthenticated `/admin-dashboard` returns `302` to `/login`.

### Filament Panels

Shared Filament base layout:

- `resources/views/vendor/filament-panels/components/layout/base.blade.php`
- Renders `filament()->getFavicon()` as:

```blade
<link rel="icon" href="{{ $favicon }}" />
```

Panel providers:

- `app/Providers/Filament/AdminPanelProvider.php`: `->favicon('/Images/icon.png')`
- `app/Providers/Filament/PhysioPanelProvider.php`: `->favicon('/Images/icon.png')`
- `app/Providers/Filament/PatientPanelProvider.php`: `->favicon('/Images/icon.png')`

All three panels are configured the same way. None points to `/favicon.ico`, `/favicon.svg`, `/favicon-16x16.png`, or `/favicon-32x32.png`.

Admin-only script:

- `resources/views/filament/admin/favicon-repaint-script.blade.php`
- On `livewire:navigated`, it appends a timestamp query to the first `link[rel="icon"]`.
- This is runtime repaint/cache-busting behavior only for Admin after SPA navigation. It does not fix initial load, Physio, Patient, public pages, or `/login`.

## Asset Inventory

### Local Working Tree

Observed with `file` / `getimagesize`:

| Path | Local format / dimensions | Status |
| --- | --- | --- |
| `public/favicon.ico` | ICO, 1 icon, `32x23`, 32-bit | Not a proper multi-size square ICO. |
| `public/favicon.svg` | SVG, `viewBox="0 0 128 128"` with embedded 128x128 PNG | Same hash as production; likely old/icon wrapper. |
| `public/apple-touch-icon.png` | PNG, `3509x2481` | Not a proper 180x180 apple touch icon locally. |
| `public/Images/icon.png` | PNG, `3509x2481` | Exists; used by all Filament panels; oversized and non-square. |
| `public/Images/Logo-dashboards.png` | PNG, `3509x2481` | High-res brand/logo reference. |

No local files found for:

- `public/favicon-16x16.png`
- `public/favicon-32x32.png`
- `public/site.webmanifest`
- `public/manifest.webmanifest`
- `public/android-chrome-*`

### Production: `https://theralink.cloud`

Direct asset checks:

| URL | HTTP | Production format / dimensions | Headers noted |
| --- | --- | --- | --- |
| `/favicon.ico` | 200 | ICO, 1 icon, `32x32` PNG frame | `Last-Modified: Sat, 08 Aug 2026 15:56:07 GMT`, `ETag`, no `Cache-Control` header observed. |
| `/favicon.svg` | 200 | SVG with embedded raster PNG | `Last-Modified: Sat, 08 Aug 2026 15:56:07 GMT`, `ETag`, no `Cache-Control` header observed. |
| `/apple-touch-icon.png` | 200 | PNG, `180x180` | `Last-Modified: Sat, 08 Aug 2026 15:56:07 GMT`, `ETag`, no `Cache-Control` header observed. |
| `/Images/icon.png` | 200 | PNG, `3509x2481` | `Last-Modified: Sat, 08 Aug 2026 15:56:07 GMT`, `ETag`, no `Cache-Control` header observed. |
| `/favicon-16x16.png` | 404 | Missing | N/A |
| `/favicon-32x32.png` | 404 | Missing | N/A |

Production page `/home` returned `Cache-Control: no-cache, private` for the HTML. Static favicon assets did not show `Cache-Control`, but did show `ETag` and `Last-Modified`.

No Cloudflare response headers such as `cf-cache-status`, `cf-ray`, or `server: cloudflare` were observed in these checks. Responses reported `server: nginx`. This does not prove there is no CDN in every path, but these responses do not show Cloudflare caching as the active source of staleness.

## Correct / Stale / Missing Classification

Correct or partially correct:

- Production `/apple-touch-icon.png`: correct `180x180` dimensions.
- Production `/favicon.ico`: square `32x32`, but still only a single frame. It is not the requested multi-size 16/32/48 ICO.

Stale / risky / inconsistent:

- `public/favicon.svg`: same local and production hash; SVG embeds a raster image and is not obviously a simplified, legible tab-size vector mark. Public `/home` includes it, and modern browsers may prefer SVG over ICO.
- `public/Images/icon.png`: exists locally and in production, but is `3509x2481`; all Filament panels point here, so they depend on heavy browser downscaling.
- Public `/home`: points to unversioned favicon assets, so favicon changes can persist stale in browser/proxy caches.
- `resources/views/partials/head.blade.php`, `resources/views/errors/layout.blade.php`, and `resources/views/welcome.blade.php`: same unversioned favicon pattern.

Missing:

- Public `/about`, `/contact`, `/policies`: no favicon links.
- Custom `/login`: no favicon links.
- `favicon-16x16.png`: missing locally and production.
- `favicon-32x32.png`: missing locally and production.
- Web app manifest: none found.

## Filament 404 / Resolution Check

Configured Filament path:

- `/Images/icon.png`

Resolution:

- Local direct header check returned `200 OK` for `http://127.0.0.1:8080/Images/icon.png` before the local server later stopped accepting body requests.
- Production direct header check returned `200 OK` for `https://theralink.cloud/Images/icon.png`.

Therefore, the Filament favicon is not missing because of a 404 in provider config. It is configured to an existing file, but that file is oversized/non-square. Separately, unauthenticated panel access redirects to `/login`, whose custom view has no favicon tags at all.

## Source Of Truth Assessment

There is no single complete source-of-truth favicon asset set currently wired everywhere.

Best current production candidates from the recent fix:

- `/favicon.ico`: production is `32x32`, but not multi-size.
- `/apple-touch-icon.png`: production is correctly `180x180`.

Not suitable as the source of truth for browser tabs:

- `/Images/icon.png`: `3509x2481`, used by Filament but too large/non-square.
- `/favicon.svg`: raster-in-SVG wrapper and likely the old public-page icon.

For Phase 2, the source of truth should be an approved small-icon set, ideally:

- `/favicon-16x16.png`
- `/favicon-32x32.png`
- `/favicon.ico` containing 16/32/48 frames
- `/apple-touch-icon.png` at 180x180

Then every public head, `/login`, and every Filament panel should reference that same set with cache-busting.

## Cache-Busting Check

No cache-busting is currently present in the public/favicon HTML links:

- No `?v=` on `/favicon.ico`
- No `?v=` on `/favicon.svg`
- No `?v=` on `/apple-touch-icon.png`
- No hashed favicon filenames through Vite

Filament provider `->favicon('/Images/icon.png')` also has no version query string.

The Admin SPA repaint script adds a timestamp only after `livewire:navigated`, and only in the Admin panel. It is not a complete cache-busting strategy.

## STOP Gate

STOP. Await explicit sign-off before modifying favicon assets, public Blade heads, auth login head, Filament panel providers, or any infrastructure/cache configuration.
