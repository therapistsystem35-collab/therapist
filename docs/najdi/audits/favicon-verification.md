# Favicon Verification Audit — Phase 1

Date: 2026-08-20

Scope: Read-only recon. No favicon assets, Blade heads, panel providers, Nginx config, commits, or pushes were changed. **This report is the only file written for this task.**

Prior audits: `favicon-recon-2026-08-14.md`, `favicon-recon-2026-08-18.md`, `favicon-phase2-verification-2026-08-18.md` (Phase 2 was implemented locally on 2026-08-18 but **is not present in the current working tree** — panel providers still reference `/Images/icon.png`).

---

## Executive Summary

`public/favicon.ico` is a valid, multi-resolution ICO and **production serves identical bytes** to the local file. However, favicon handling remains **split across three uncoordinated strategies**, and several pages still point at stale or wrong assets. This is the likely root cause of Google Search showing a stale/generic icon.

| Surface | Favicon strategy | Resolves to `public/favicon.ico`? |
| --- | --- | --- |
| `/home`, `/policies` | `partials/favicon` — `.ico` + `favicon-32x32.png` + `apple-touch-icon.png` with `?v=filemtime` | Partially — `.ico` yes; PNG fallbacks are separate derived files |
| `/about`, `/contact` | **No favicon `<link>` tags at all** | No |
| `/login` + standalone auth pages | **No favicon `<link>` tags at all** | No (browser falls back to `/favicon.ico` implicitly) |
| Livewire auth layouts (`auth/simple`, `auth/card`, `auth/split`) | `partials.head` — `.ico` + `.svg` + `apple-touch-icon.png`, **no cache-bust** | Partially — `.ico` yes; `.svg` and touch icon are stale/wrong |
| Error pages | Inline tags — same as `partials.head` | Partially |
| Filament Admin / Physio / Patient | `->favicon('/Images/icon.png')` — **3509×2481 PNG** | **No** |
| Admin SPA workaround | `favicon-repaint-script.blade.php` rewrites first `link[rel="icon"]` with `?v=timestamp` on Livewire navigation | N/A — patches wrong source |

**Production `/favicon.ico` status:** HTTP 200, `image/x-icon`, 432,254 bytes, MD5 `dae0f0b9c5fc8ee2bcbab396548ef6a8` — **matches local file exactly**. Both `theralink.cloud` and `www.theralink.cloud` serve identical bytes.

**Key stale/wrong assets still live in production:**

- `/favicon.svg` — Last-Modified `2026-08-08`, embeds raster PNG (not derived from current `.ico`)
- `/apple-touch-icon.png` — 89,491 bytes, **3509×2481** (identical to `/Images/icon.png`; not a proper 180×180 touch icon)
- `/Images/icon.png` — same 3509×2481 file used as Filament panel favicon

---

## 1. Canonical File Verification

### `public/favicon.ico`

| Property | Value |
| --- | --- |
| Exists | Yes |
| Valid ICO | Yes (`type=1`, MS Windows icon resource) |
| File size | 432,254 bytes |
| Last modified (local) | 2026-08-19 23:08:08 +0300 |
| MD5 (local) | `dae0f0b9c5fc8ee2bcbab396548ef6a8` |
| MD5 (production) | `dae0f0b9c5fc8ee2bcbab396548ef6a8` ✓ |

**Embedded frame sizes (9 icons):**

| Frame | Dimensions | BPP |
| ---: | --- | ---: |
| 1 | 16×16 | 32 |
| 2 | 24×24 | 32 |
| 3 | 32×32 | 32 |
| 4 | 48×48 | 32 |
| 5 | 64×64 | 32 |
| 6 | 72×72 | 32 |
| 7 | 96×96 | 32 |
| 8 | 128×128 | 32 |
| 9 | 256×256 | 32 |

**Verdict:** Valid canonical ICO. Includes required 16×16, 32×32, and 48×48 frames. File is unusually large (432 KB) due to 9 high-resolution BMP-encoded frames; a lean PNG-in-ICO set would be ~2–3 KB (`scripts/regenerate-favicons.php` can produce this if approved).

---

## 2. Other Favicon-Related Files

| Path | Size | Last Modified (local) | Format / Dimensions | Notes |
| --- | ---: | --- | --- | --- |
| `public/favicon.ico` | 432,254 B | 2026-08-19 23:08 | ICO, 9 frames (see above) | **Canonical source of truth** |
| `public/favicon-32x32.png` | 800 B | 2026-08-19 22:50 | PNG 32×32 | Derived asset; prod serves 800 B (matches) |
| `public/favicon.svg` | 2,623 B | 2026-08-20 11:00 | SVG `viewBox="0 0 128 128"` embedding base64 PNG | **Stale raster wrapper**; prod Last-Modified still 2026-08-08; MD5 identical local/prod (`1df5f915…`) |
| `public/apple-touch-icon.png` | 89,491 B | 2026-08-19 22:09 | PNG **3509×2481** | **Not** a 180×180 touch icon; byte-identical to `Images/icon.png` |
| `public/Images/icon.png` | 89,491 B | 2026-08-14 18:01 | PNG **3509×2481** | Full wordmark; used as Filament panel favicon |
| `resources/views/partials/favicon.blade.php` | — | — | Blade partial | Emits favicon `<link>` tags |
| `resources/views/filament/admin/favicon-repaint-script.blade.php` | — | — | Admin SPA script | Cache-bust workaround for wrong panel favicon |
| `scripts/regenerate-favicons.php` | — | — | Build script | Regenerates `.ico`, `favicon-32x32.png`, `apple-touch-icon.png` from `Images/icon.png`; removes `favicon.svg` |

**Not found:**

- `public/favicon.png`
- `public/favicon-16x16.png`
- `public/site.webmanifest` / `public/manifest.webmanifest`
- `public/android-chrome-*.png`
- Favicon files under `storage/` or Vite `public/build/` output

---

## 3. Every Favicon Reference in Codebase

### 3a. Filament panel providers (all three panels)

| File | Line | Reference | Resolves to `favicon.ico`? |
| --- | ---: | --- | --- |
| `app/Providers/Filament/AdminPanelProvider.php` | 40 | `->favicon('/Images/icon.png')` | **No** — 3509×2481 PNG |
| `app/Providers/Filament/PhysioPanelProvider.php` | 42 | `->favicon('/Images/icon.png')` | **No** |
| `app/Providers/Filament/PatientPanelProvider.php` | 40 | `->favicon('/Images/icon.png')` | **No** |

Rendered via `resources/views/vendor/filament-panels/components/layout/base.blade.php` lines 25–26:

```blade
@if ($favicon = filament()->getFavicon())
    <link rel="icon" href="{{ $favicon }}" />
@endif
```

Production panel login redirect pages (e.g. `/admin-dashboard/login`) render:

```html
<link rel="icon" href="/Images/icon.png" />
```

**Admin-only SPA workaround** — `AdminPanelProvider.php` line 110 injects `favicon-repaint-script.blade.php`, which on Livewire navigation rewrites the first `link[rel="icon"]` href with `?v=<timestamp>`. This masks stale caching but does not fix the wrong asset source.

### 3b. Public marketing pages

| File | Lines | Reference | Resolves to `favicon.ico`? |
| --- | --- | --- | --- |
| `resources/views/public/home.blade.php` | 21 | `@include('partials.favicon')` | Partially (see partial below) |
| `resources/views/public/policies.blade.php` | 20 | `@include('partials.favicon')` | Partially |
| `resources/views/public/about.blade.php` | — | **No favicon tags** | **No** |
| `resources/views/public/contact.blade.php` | — | **No favicon tags** | **No** |

**`resources/views/partials/favicon.blade.php`** (lines 1–6):

```blade
@php $faviconVersion = filemtime(public_path('favicon.ico')); @endphp
<link rel="icon" href="{{ asset('favicon.ico') }}?v={{ $faviconVersion }}" sizes="any">
<link rel="icon" type="image/png" href="{{ asset('favicon-32x32.png') }}?v={{ $faviconVersion }}" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ $faviconVersion }}">
```

- Line 4: **Yes** — canonical `.ico` with cache-bust ✓
- Line 5: Separate derived PNG (32×32) — not `.ico` but acceptable fallback if derived from same artwork
- Line 6: Points to 3509×2481 `apple-touch-icon.png` — **wrong asset**

Production `/home` renders (verified 2026-08-20):

```html
<link rel="icon" href="https://theralink.cloud/favicon.ico?v=1787170108" sizes="any">
<link rel="icon" type="image/png" href="https://theralink.cloud/favicon-32x32.png?v=1787170108" sizes="32x32">
<link rel="apple-touch-icon" href="https://theralink.cloud/apple-touch-icon.png?v=1787170108">
```

### 3c. Auth / login pages

| File | Favicon tags | Resolves to `favicon.ico`? |
| --- | --- | --- |
| `resources/views/auth/login.blade.php` | **None** | No explicit link (browser implicit `/favicon.ico`) |
| `resources/views/auth/forgot-password.blade.php` | **None** | No |
| `resources/views/auth/activate.blade.php` | **None** | No |
| `resources/views/auth/activate-expired.blade.php` | **None** | No |
| `resources/views/auth/activate-consumed.blade.php` | **None** | No |
| `resources/views/auth/verify-reset-otp.blade.php` | **None** | No |
| `resources/views/components/layouts/auth/simple.blade.php` | `@include('partials.head')` | Partially |
| `resources/views/components/layouts/auth/card.blade.php` | `@include('partials.head')` | Partially |
| `resources/views/components/layouts/auth/split.blade.php` | `@include('partials.head')` | Partially |

Production `/login` confirmed: **no `<link rel="icon">` tags** in HTML response.

### 3d. `resources/views/partials/head.blade.php` (lines 6–8)

Used by Livewire auth layouts only:

```html
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
```

- Line 6: **Yes** — but **no cache-bust**
- Line 7: **No** — stale SVG (Aug 8 artwork)
- Line 8: **No** — wrong 3509×2481 PNG

### 3e. Other layouts

| File | Lines | Reference | Resolves to `favicon.ico`? |
| --- | ---: | --- | --- |
| `resources/views/errors/layout.blade.php` | 6–8 | Same three tags as `partials.head` (hardcoded, no cache-bust) | Partially |
| `resources/views/welcome.blade.php` | 9–11 | Same three tags (Laravel default page) | Partially |

### 3f. Tests

| File | Line | Assertion |
| --- | ---: | --- |
| `tests/Feature/Security/CspAndAssetUrlFixesTest.php` | 121 | `expect($html)->toContain('href="/Images/icon.png"')` — encodes current wrong panel favicon |

### 3g. Middleware (not a reference, but affects caching)

`app/Http/Middleware/PreventSensitiveResponseCaching.php` lines 14–24 lists `favicon.ico`, `favicon.svg`, `apple-touch-icon.png` as static paths **excluded** from `no-store` headers — favicon static files are allowed to be cached by browsers/CDN via `ETag`/`Last-Modified`.

---

## 4. Production Serving Verification

### Direct HTTP checks (2026-08-20)

| URL | Status | Content-Type | Size | Last-Modified | Notes |
| --- | ---: | --- | ---: | --- | --- |
| `https://theralink.cloud/favicon.ico` | 200 | `image/x-icon` | 432,254 | 2026-08-19 20:08:28 GMT | Matches local MD5 |
| `https://www.theralink.cloud/favicon.ico` | 200 | `image/x-icon` | 432,254 | 2026-08-19 20:08:28 GMT | Identical to apex |
| `https://theralink.cloud/favicon.svg` | 200 | `image/svg+xml` | 2,623 | 2026-08-08 15:56:07 GMT | Stale |
| `https://theralink.cloud/favicon-32x32.png` | 200 | `image/png` | 800 | 2026-08-19 19:32:51 GMT | Current |
| `https://theralink.cloud/apple-touch-icon.png` | 200 | `image/png` | 89,491 | 2026-08-14 15:01:39 GMT | Stale/wrong dimensions |
| `https://theralink.cloud/Images/icon.png` | 200 | `image/png` | 89,491 | 2026-08-14 15:01:39 GMT | Panel favicon source |

**`/favicon.ico` response headers:** `ETag: "6a860d3c-6987e"`, `Last-Modified`, `Accept-Ranges: bytes`. No explicit `Cache-Control` header — browser/CDN may cache indefinitely until ETag changes.

### robots.txt

```
User-agent: *
Disallow:

Sitemap: https://theralink.app/sitemap.xml
```

**Favicon is not blocked.** Note: sitemap URL points to `theralink.app`, not `theralink.cloud` — separate domain issue, out of favicon scope but worth flagging.

### Nginx / Docker config

All nginx configs (`docker/nginx/production.conf`, `default.conf`, `host-8080.conf`) use:

```nginx
root /var/www/html/public;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}

location = /favicon.ico { access_log off; log_not_found off; }
```

**Verdict:** `.ico` requests are served **directly from `public/`** via `try_files` — Laravel routing does not intercept them. The dedicated `location = /favicon.ico` block only disables access logging; it does not alter serving behaviour.

**No nginx rule blocks or rewrites favicon requests.**

---

## 5. Cache-Busting Analysis

| Location | Cache-bust mechanism | Risk of stale cache |
| --- | --- | --- |
| `partials/favicon.blade.php` | `?v={{ filemtime('favicon.ico') }}` on all three links | Low for `/home`, `/policies` |
| `partials/head.blade.php` | **None** | High — relies on browser ETag for `/favicon.ico`; SVG/touch icon very stale |
| Filament panel providers | **None** (`/Images/icon.png` static path) | High — Aug 14 asset |
| Auth standalone pages (`login.blade.php`, etc.) | **No favicon link at all** | Browser implicit fetch of `/favicon.ico` — ETag only |
| Admin `favicon-repaint-script` | `?v=Date.now()` on SPA navigation | Partial — Admin only; wrong source asset |
| Production `/favicon.ico` static file | ETag + Last-Modified only | Medium — updates when file redeployed; no query string on implicit fetches |

Google Search crawlers typically fetch `/favicon.ico` directly (no query string), so **ETag/Last-Modified on the static file is what matters for search results**. The current production file is up to date (Aug 19), but Google may still show a cached icon from when the site served different artwork or wrong panel/public references.

---

## 6. Canonical Host Check (www vs non-www)

| Request | Response |
| --- | --- |
| `http://theralink.cloud/` | 308 → `https://theralink.cloud/` |
| `http://www.theralink.cloud/` | 308 → `https://www.theralink.cloud/` |
| `https://theralink.cloud/` | 302 → `https://theralink.cloud/home` |
| `https://www.theralink.cloud/` | 302 → `https://www.theralink.cloud/home` |

**Verdict:** Both `theralink.cloud` and `www.theralink.cloud` are independently served on HTTPS. There is **no 301 redirect** between apex and www — they are **two separately crawlable host variants**. Both serve identical `/favicon.ico` bytes.

**Out of scope for Phase 2** unless explicitly approved — canonical host consolidation is a separate deployment/DNS task.

---

## 7. Root-Cause Assessment (Google stale icon)

Likely contributing factors, in order of impact:

1. **Filament panels reference `/Images/icon.png`** (3509×2481 full wordmark) — Google may crawl authenticated or redirect pages and pick up this oversized non-square PNG as the site icon.
2. **`/favicon.svg` still served and referenced** on error pages and Livewire auth layouts — contains Aug 8 embedded raster, different from current `.ico` artwork.
3. **`/apple-touch-icon.png` is wrong** (3509×2481, identical to wordmark PNG) — referenced on `/home` and other pages; crawlers may prefer touch icons.
4. **`/about` and `/contact` lack explicit favicon links** — crawlers may infer icon from other signals or fall back inconsistently.
5. **`/login` lacks explicit favicon link** — high-traffic entry point with no declared icon (implicit `/favicon.ico` only).
6. **www + apex both crawlable** — duplicate surfaces can delay Google icon cache refresh.
7. **432 KB favicon.ico** — unusually large; unlikely to cause wrong icon but suboptimal for delivery.

Production `/favicon.ico` itself is correct and current — the problem is **reference fragmentation**, not the canonical file missing from the server.

---

## 8. Phase 2 — Itemized Fix Proposals

Each item is independently approvable. Phase 2 must **not** proceed until Najdi reviews and approves specific items.

### Panel providers (high priority)

| # | File | Current | Proposed fix |
| ---: | --- | --- | --- |
| 1 | `app/Providers/Filament/AdminPanelProvider.php:40` | `->favicon('/Images/icon.png')` | `->favicon('/favicon.ico')` or `asset('favicon.ico') . '?v=' . filemtime(...)` |
| 2 | `app/Providers/Filament/PhysioPanelProvider.php:42` | `->favicon('/Images/icon.png')` | Same as #1 |
| 3 | `app/Providers/Filament/PatientPanelProvider.php:40` | `->favicon('/Images/icon.png')` | Same as #1 |

### Public / auth Blade heads (high priority)

| # | File | Current | Proposed fix |
| ---: | --- | --- | --- |
| 4 | `resources/views/public/about.blade.php` | No favicon tags | Add `@include('partials.favicon')` in `<head>` |
| 5 | `resources/views/public/contact.blade.php` | No favicon tags | Add `@include('partials.favicon')` in `<head>` |
| 6 | `resources/views/auth/login.blade.php` | No favicon tags | Add `@include('partials.favicon')` in `<head>` |
| 7 | `resources/views/auth/forgot-password.blade.php` | No favicon tags | Add `@include('partials.favicon')` |
| 8 | `resources/views/auth/activate.blade.php` | No favicon tags | Add `@include('partials.favicon')` |
| 9 | `resources/views/auth/activate-expired.blade.php` | No favicon tags | Add `@include('partials.favicon')` |
| 10 | `resources/views/auth/activate-consumed.blade.php` | No favicon tags | Add `@include('partials.favicon')` |
| 11 | `resources/views/auth/verify-reset-otp.blade.php` | No favicon tags | Add `@include('partials.favicon')` |

### Consolidate duplicate favicon partials (medium priority)

| # | File | Current | Proposed fix |
| ---: | --- | --- | --- |
| 12 | `resources/views/partials/head.blade.php:6–8` | Hardcoded `.ico` + `.svg` + `apple-touch-icon.png`, no cache-bust | Replace with `@include('partials.favicon')` or single canonical tag pointing to `/favicon.ico` |
| 13 | `resources/views/errors/layout.blade.php:6–8` | Same stale three-tag pattern | Replace with `@include('partials.favicon')` |
| 14 | `resources/views/welcome.blade.php:9–11` | Same stale three-tag pattern | Replace with `@include('partials.favicon')` (low traffic — optional) |

### `partials/favicon.blade.php` cleanup (medium priority)

| # | File | Current | Proposed fix |
| ---: | --- | --- | --- |
| 15 | `resources/views/partials/favicon.blade.php:5` | References `favicon-32x32.png` | Keep as PNG fallback **if** regenerated from `favicon.ico` artwork; otherwise remove and use `.ico` only |
| 16 | `resources/views/partials/favicon.blade.php:6` | References `apple-touch-icon.png` (3509×2481) | Regenerate proper 180×180 from `favicon.ico` artwork, or remove line |
| 17 | `resources/views/partials/favicon.blade.php:4` | Missing `type="image/x-icon"` | Add `type="image/x-icon"` per spec |

### Workarounds and tests (low priority — after panel fix)

| # | File | Current | Proposed fix |
| ---: | --- | --- | --- |
| 18 | `resources/views/filament/admin/favicon-repaint-script.blade.php` | Admin SPA cache-bust workaround | **Remove** once panel favicon is correct and versioned |
| 19 | `app/Providers/Filament/AdminPanelProvider.php:110` | Injects favicon-repaint-script render hook | Remove hook when #18 approved |
| 20 | `tests/Feature/Security/CspAndAssetUrlFixesTest.php:121` | Asserts `href="/Images/icon.png"` | Update to assert `favicon.ico` with version param |

### Orphaned / stale asset files (approve deletion separately)

| # | File | Issue | Proposed action |
| ---: | --- | --- | --- |
| 21 | `public/favicon.svg` | Stale Aug 8 raster-in-SVG; referenced by `partials.head` and error layout | **Delete** after references removed (#12, #13) |
| 22 | `public/apple-touch-icon.png` | 3509×2481 wordmark, not a touch icon | **Regenerate** 180×180 from `favicon.ico` via `scripts/regenerate-favicons.php`, or delete if touch icon not wanted |
| 23 | `public/Images/icon.png` | Used as panel favicon today; also brand-adjacent asset | **Do not delete** — still used elsewhere; only remove as favicon source (#1–3) |

### Optional enhancements (separate approval)

| # | Item | Notes |
| ---: | --- | --- |
| 24 | Run `scripts/regenerate-favicons.php` | Produces lean `.ico` + proper `favicon-32x32.png` + `apple-touch-icon.png`; **currently sources artwork from `Images/icon.png`**, not from existing `favicon.ico` — confirm artwork intent before running |
| 25 | Add PNG/SVG fallback for Google | Google prefers ≥48×48 PNG; could add `<link rel="icon" type="image/png" sizes="48x48" …>` derived from `.ico` |
| 26 | Shrink `favicon.ico` from 432 KB to lean set | Run regenerate script or manually optimize; improves delivery, unlikely to fix Google icon alone |
| 27 | Canonical host redirect (www → apex or vice versa) | **Out of scope** — flag for separate DNS/nginx task (#6 above) |

---

## 9. STOP — Phase 1 Complete

**No code, config, or asset changes were made.** Awaiting Najdi review of the itemized list in §8 before Phase 2 implementation.

Recommended minimum approval set for maximum impact:

- **#1–3** (panel providers)
- **#4–6** (missing favicon on public about/contact + login)
- **#12–13** (remove stale `.svg` references from shared heads)
- **#16 or #22** (fix apple-touch-icon dimensions)
