# Favicon Recon — TheraLink (Phase 1)

Date: 2026-08-18

Scope: Read-only recon. No favicon assets, Blade heads, panel providers, Nginx config, commits, or pushes were changed. This report is the only file written for this task.

## Executive Summary

Favicon handling remains **split across three surfaces**, with **no single source of truth**:

| Surface | Favicon reference | Asset used | Issue |
| --- | --- | --- | --- |
| Public `/home` | `favicon.ico`, `favicon.svg`, `apple-touch-icon.png` | Mixed assets | Unversioned URLs; SVG is stale (Aug 8) |
| Public `/about`, `/contact`, `/policies` | *(none)* | Browser default / inherited | Missing `<link rel="icon">` entirely |
| `/login` | *(none)* | Browser default | Missing favicon; unauthenticated panel redirects land here |
| Filament Admin / Physio / Patient | `->favicon('/Images/icon.png')` | `3509×2481` PNG | Oversized non-square mark; not `favicon.ico` |

**Local working tree ≠ production** for `favicon.ico`:

- **Local** `public/favicon.ico`: 370,070 bytes, mtime `2026-08-18 16:35:50 UTC`, MD5 `9d98bef72d0772d51bd4e117f6439adc`
- **Production** `https://theralink.cloud/favicon.ico`: 99,678 bytes, `Last-Modified: Fri, 14 Aug 2026 15:01:39 GMT`, MD5 `fab079bdac0dc72f0ac37873e32f2bbc`, primary ICO frame `128×128`

Production has **not** received today's local favicon update. Staleness in browser tabs can therefore come from (a) wrong asset wiring, (b) missing links on several pages, (c) unversioned static URLs with `ETag`/`Last-Modified` caching, and (d) Google Search separately caching site icons.

---

## 1. Asset Inventory

### Commands run (inside Docker `app` container)

```bash
find public -iname "favicon*"
find resources -iname "favicon*"
# + PHP stat/md5/getimagesize on each asset
```

### Files found

| Path | Size | Modified (UTC) | MD5 | Dimensions / format | Notes |
| --- | ---: | --- | --- | --- | --- |
| `public/favicon.ico` | 370,070 B | 2026-08-18 16:35:50 | `9d98bef7…` | ICO; PHP reports `16×16` entry | **Recently replaced locally**; unusually large for a favicon |
| `public/favicon.svg` | 2,623 B | 2026-08-08 20:56:50 | `1df5f915…` | SVG `viewBox="0 0 128 128"` embedding base64 PNG | Same hash as production; raster-in-SVG wrapper |
| `public/apple-touch-icon.png` | 89,491 B | 2026-08-14 15:01:14 | `dffebd53…` | PNG `3509×2481` | **Not** a proper 180×180 touch icon locally |
| `public/Images/icon.png` | 89,491 B | 2026-08-14 15:01:14 | `dffebd53…` | PNG `3509×2481` | **Identical file** to `apple-touch-icon.png` |
| `public/Images/Logo-dashboards.png` | 97,675 B | 2026-08-18 16:37:00 | `b49489c7…` | PNG `3509×2481` | Full wordmark; used as panel **brand logo**, not favicon |

### Resources (non-public)

| Path | Purpose |
| --- | --- |
| `resources/views/filament/admin/favicon-repaint-script.blade.php` | Admin-only Livewire SPA script; appends `?v=timestamp` to first `link[rel="icon"]` after navigation |

### Missing (not in repo)

- `public/favicon-16x16.png`
- `public/favicon-32x32.png`
- `public/site.webmanifest` / `public/manifest.webmanifest`
- `public/android-chrome-*.png`

---

## 2. Every Favicon Reference

### Public marketing pages

**`resources/views/public/home.blade.php`** (lines 21–23)

```blade
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
```

- Uses `asset()` — **no `?v=` cache-busting**
- Rendered locally as unversioned `/favicon.ico`, `/favicon.svg`, `/apple-touch-icon.png`

**`resources/views/public/about.blade.php`** — no favicon links in `<head>`

**`resources/views/public/contact.blade.php`** — no favicon links in `<head>`

**`resources/views/public/policies.blade.php`** — no favicon links in `<head>`

### Auth / login

**`resources/views/auth/login.blade.php`** — custom login page; **no favicon links** (only `login.css`, CSP, Turnstile)

**`resources/views/partials/head.blade.php`** (lines 6–8) — used by Flux auth layout components:

```blade
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
```

- Hardcoded root-relative paths; **no cache-busting**
- **Not** used by current public marketing pages or `/login`

### Error / welcome layouts

**`resources/views/errors/layout.blade.php`** (lines 6–8) — same unversioned `/favicon.ico`, `/favicon.svg`, `/apple-touch-icon.png`

**`resources/views/welcome.blade.php`** (lines 9–11) — same pattern

### Filament panels

**Panel providers** — all three explicitly set the same favicon:

| File | Line | Config |
| --- | ---: | --- |
| `app/Providers/Filament/AdminPanelProvider.php` | 40 | `->favicon('/Images/icon.png')` |
| `app/Providers/Filament/PhysioPanelProvider.php` | 42 | `->favicon('/Images/icon.png')` |
| `app/Providers/Filament/PatientPanelProvider.php` | 40 | `->favicon('/Images/icon.png')` |

**Admin-only repaint hook** — `AdminPanelProvider.php:110` renders `filament.admin.favicon-repaint-script` on `PanelsRenderHook::SCRIPTS_AFTER`.

**Filament base layout** — `resources/views/vendor/filament-panels/components/layout/base.blade.php:25–26`:

```blade
@if ($favicon = filament()->getFavicon())
    <link rel="icon" href="{{ $favicon }}" />
@endif
```

- Single `<link rel="icon">`; no SVG fallback, no apple-touch-icon
- Test expectation: `tests/Feature/Security/CspAndAssetUrlFixesTest.php:113–121` asserts `href="/Images/icon.png"` on admin dashboard HTML

**Sidebar brand icon (not favicon)** — `resources/views/filament/shared/laralcn/sidebar-brand-button.blade.php:6` uses `'iconAsset' => 'Images/icon.png'`

### Middleware (caching behaviour)

**`app/Http/Middleware/PreventSensitiveResponseCaching.php:14–23`** — favicon paths listed as **static exclusions** (no `no-store` applied):

- `favicon.ico`
- `favicon.svg`
- `apple-touch-icon.png`

---

## 3. Asset Pipeline / Versioned Paths

- **No Vite/mix reference** to favicon files (`vite.config.*` has no favicon entry).
- Favicon URLs are **plain static paths** under `public/` — not hashed build artifacts.
- **`config('app.asset_version')`** — **not defined** in `config/*.php`; Phase 2 `?v={{ config('app.asset_version') }}` would need a new config key or `filemtime()` approach.
- Panel `->brandLogo()` uses `filemtime()` cache-busting; **`->favicon()` does not**.

---

## 4. Response Headers

### Local Docker (`http://nginx/…` from `app` container)

| URL | Status | Content-Type | Content-Length | Last-Modified | Cache-Control |
| --- | --- | --- | ---: | --- | --- |
| `/favicon.ico` | 200 | `image/x-icon` | 370,070 | Tue 18 Aug 2026 16:35:50 | *(none)* |
| `/favicon.svg` | 200 | `image/svg+xml` | 2,623 | Sat 08 Aug 2026 20:56:50 | *(none)* |
| `/apple-touch-icon.png` | 200 | `image/png` | 89,491 | Fri 14 Aug 2026 15:01:14 | *(none)* |
| `/Images/icon.png` | 200 | `image/png` | 89,491 | Fri 14 Aug 2026 15:01:14 | *(none)* |

All return `ETag` + `Accept-Ranges: bytes`. No explicit `Cache-Control` or `Expires` — browsers may heuristically cache favicons for extended periods.

### Production (`https://theralink.cloud/…` from `app` container)

| URL | Status | Content-Length | Last-Modified | ETag | Cache-Control |
| --- | --- | ---: | --- | --- | --- |
| `/favicon.ico` | 200 | **99,678** | Fri 14 Aug 2026 15:01:39 | `6a7f2dd3-1855e` | *(none)* |
| `/favicon.svg` | 200 | 2,623 | Sat 08 Aug 2026 15:56:07 | `6a775197-a3f` | *(none)* |
| `/apple-touch-icon.png` | 200 | 89,491 | Fri 14 Aug 2026 15:01:39 | `6a7f2dd3-15d93` | *(none)* |
| `/Images/icon.png` | 200 | 89,491 | Fri 14 Aug 2026 15:01:39 | `6a7f2dd3-15d93` | *(none)* |

**Production `favicon.ico` downloaded and inspected:** primary frame `128×128`, MD5 `fab079bd…` — **different file** from local working tree.

Direct curl from host to production timed out; production checks succeeded via `docker compose exec app curl …`.

---

## 5. Nginx Configuration (flag only — not edited)

**`docker/nginx/production.conf:24–27`** and **`docker/nginx/default.conf:22`**:

```nginx
location = /favicon.ico {
    access_log off;
    log_not_found off;
}
```

- Serves static file from `$document_root` (`/var/www/html/public`)
- **No** alternate path, **no** long `expires` directive in repo config
- Actual production cache behaviour depends on deployed Nginx + any upstream CDN (not observed in response headers during this recon)

---

## 6. Panel vs Public Icon Strategy

| Context | Icon source | Same asset? |
| --- | --- | --- |
| Admin panel | `/Images/icon.png` | Yes — shared |
| Physio panel | `/Images/icon.png` | Yes — shared |
| Patient panel | `/Images/icon.png` | Yes — shared |
| Public `/home` | `/favicon.ico` + `/favicon.svg` + `/apple-touch-icon.png` | **No** — different files |
| Public other pages | *(none declared)* | N/A |
| `/login` | *(none declared)* | N/A |

**Visual identity mismatch:** `Images/icon.png` is a stylized **"al"** mark on black (`3509×2481`). `favicon.ico` / embedded SVG PNG appear to be a **different** raster (production ICO is `128×128`). Filament tabs and public `/home` tabs can therefore show **different icons**.

---

## 7. Root-Cause Hypotheses (for Phase 2)

1. **Split wiring** — Filament uses `icon.png`; public home uses `favicon.ico` / `favicon.svg`; several pages omit favicon links entirely.
2. **Wrong asset sizes** — `icon.png` and local `apple-touch-icon.png` are full-resolution non-square PNGs, not tab/touch-optimized sizes.
3. **Stale SVG priority** — Modern browsers may prefer `favicon.svg` over `.ico` on `/home`; SVG unchanged since Aug 8 and embeds old raster.
4. **No cache-busting** — Static URLs without `?v=`; combined with `ETag`/`Last-Modified`, browsers keep old icons after deploy.
5. **Local ≠ production** — New local `favicon.ico` (Aug 18, 370 KB) not deployed; production still serves Aug 14 ICO (99 KB).
6. **Login gap** — `/login` has no favicon; unauthenticated panel access redirects here, so "Filament has no favicon" may be observed pre-login.
7. **Google Search** — Search-result favicons are cached independently; fixing app assets will not immediately update SERP icons (requires Search Console re-indexing).

---

## 8. Recommended Phase 2 Actions (pending approval)

1. Confirm with Najdi the **canonical favicon source file** (expected: `public/favicon.ico`).
2. Replace/normalize the full icon set: proper multi-size `favicon.ico`, clean vector or drop stale `favicon.svg`, proper `180×180` `apple-touch-icon.png`.
3. Point **all three Filament panels** to the same canonical favicon (likely `asset('favicon.ico')` with cache-busting).
4. Add favicon links to **`/login`**, **`/about`**, **`/contact`**, **`/policies`** (shared partial recommended).
5. Add `?v=` cache-busting via `filemtime(public_path('favicon.ico'))` or new `config('app.asset_version')`.
6. Deploy local `favicon.ico` to production (current mismatch).
7. Update `CspAndAssetUrlFixesTest` if Filament favicon URL changes.
8. **Do not edit Nginx** without explicit confirmation; current repo config has no excessive `expires` on favicon.

---

## STOP GATE

**Phase 1 complete. No code or asset changes made.**

Await explicit go-ahead before Phase 2 implementation.
