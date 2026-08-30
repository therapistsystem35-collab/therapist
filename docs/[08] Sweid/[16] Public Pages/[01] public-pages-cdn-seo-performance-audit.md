# Public Pages — CDN, Headers, SEO & Performance Audit

**Date:** 2026-08-30  
**Scope:** Marketing public site (`/{en|ar}/home|about|contact|policies`), related static assets, auth guest pages, nginx, caching middleware, SEO surfaces  
**Verdict:** Partially optimized. SEO and first-party marketing HTML are in good shape. **Not fully CDN-ready** for a production asset/edge cutover — missing long-cache headers, `ASSET_URL`, HSTS, and consistent cache-busting. Form HTML (home/contact) correctly stays uncacheable.

---

## Executive summary

| Area | Score | Status |
|------|-------|--------|
| SEO (marketing pages) | **Strong** | Title, description, canonical, hreflang, OG/Twitter, JSON-LD, sitemap present |
| Performance (marketing HTML) | **Good** | No Livewire/Filament; WebP; font preload; lazy secondary images; Three.js removed from page |
| Security headers | **Partial** | nosniff, XFO, Referrer-Policy, Permissions-Policy, CSP; **HSTS missing** |
| Cache / CDN capability | **Weak → Partial** | Form HTML correctly `no-store`; static assets exempt but **no positive Cache-Control**; no `ASSET_URL` |
| Deploy hygiene | **Needs work** | ~12MB unused PNG spin duplicates + ~748KB orphaned Three.js still in `public/` |

**Bottom line**

- Pages are **capable of sitting behind a CDN for static assets** today (same-origin `asset()` URLs work with Cloudflare/proxy once cache rules exist).
- They are **not “CDN-optimized”** yet: origin nginx does not set long-lived cache headers; there is no asset CDN URL; OG/schema hardcode `https://theralink.cloud`.
- Home + contact HTML **must not** be shared-cached (CSRF / waiting-list / contact forms) — current `no-store` is correct, not a bug.
- About + policies HTML are candidates for short edge cache **only** with cookie-aware bypass rules.

---

## 1. Public surface inventory

### 1.1 Marketing (locale-prefixed)

Defined in `routes/web.php`:

| Route | Handler | View |
|-------|---------|------|
| `GET /{en\|ar}/home` | `HomeController` | `resources/views/public/home.blade.php` |
| `GET /{en\|ar}/about` | `Route::view` | `resources/views/public/about.blade.php` |
| `GET /{en\|ar}/contact` | `ContactController@show` | `resources/views/public/contact.blade.php` |
| `POST /{en\|ar}/contact` | `ContactController@store` (+ honeypot + throttle) | — |
| `GET /{en\|ar}/policies` | `Route::view` | `resources/views/public/policies.blade.php` |

Locale-less `/`, `/home`, `/about`, `/contact`, `/policies` redirect via `ResolvePublicLocale` (302/307 + `Vary: Cookie`).

**No** Filament public panel. **No** Livewire/Volt on marketing blades.

### 1.2 Related public (not marketing)

| Surface | Notes |
|---------|--------|
| Fortify `/login`, forgot-password, OTP, reset | Blade + Turnstile; should stay origin / private |
| `/activate/{token}` | Account activation |
| `POST /waiting-list` | Homepage form endpoint |
| `GET /csrf-token` | Explicit `no-store` |
| Whish payment callbacks | Redirects |

### 1.3 Controllers & shared partials

- Controllers: `app/Http/Controllers/PublicSite/{Home,Contact,WaitingList,CsrfToken}Controller.php`
- Partials: `partials/public-nav.blade.php`, `public-footer`, `public-i18n-script`, `public/partials/waiting-list-section.blade.php`
- Shared nav JS: `public/js/filament/public/public-nav.js` (**no** `?v=` cache-bust)

---

## 2. Are they optimized today?

### 2.1 What is already good

1. **Light runtime stack on marketing pages** — plain Blade + vanilla JS. No Alpine/Livewire/Filament bundle on home/about/contact/policies.
2. **Self-hosted fonts** — Manrope + IBM Plex Arabic WOFF2 under `public/fonts/` with `<link rel="preload">` on home (no Google Fonts on public pages).
3. **Modern imagery** — hero `homepage.webp` (~50KB vs ~1.6MB PNG); spin feature images served as WebP (~280KB total vs ~12MB PNG folder).
4. **LCP-aware home** — hero `fetchpriority="high"`, `decoding="async"`, width/height; feature wheel: first eager, rest `loading="lazy"`.
5. **Deferred page JS** — `public-home.js` (~54KB) with `filemtime` busting; Three.js no longer wired into the homepage.
6. **SEO basics complete** on all four marketing pages (see §4).
7. **Security middleware** — `ApplySecurityHeaders`, CSP nonce pipeline, `PreventSensitiveResponseCaching` for form HTML, `trustProxies(at: '*')`, `ForceHttpsUrls` in production.
8. **Contact abuse controls** — honeypot + throttle on `contact.store`.

### 2.2 What still needs optimization

| Priority | Issue | Why it matters |
|----------|--------|----------------|
| P0 | No long-cache `Cache-Control` on `/build`, `/css`, `/js`, `/fonts`, `/Images` | CDN/browsers revalidate every visit; TTFB + bandwidth waste |
| P0 | No HSTS | HTTPS downgrade / cookie risk on first visit after mixed contexts |
| P1 | No `ASSET_URL` / CDN origin wiring | Cannot peel static assets to edge/R2 public without template/env work |
| P1 | Inconsistent cache-busting | `home.css`, `public-nav.js` unversioned; others use `?v=filemtime` |
| P1 | ~12MB PNG spin duplicates + orphaned Three.js (~748KB) in deploy tree | Inflates images, backups, accidental deep links |
| P1 | Auth pages lack `noindex` | Soft risk of login/activate indexing |
| P2 | Hardcoded `https://theralink.cloud` in OG/JSON-LD | Staging/preview mismatch; ignores `APP_URL` |
| P2 | Render-blocking CSS (~150KB+ stylesheets in `<head>` on home) | No critical-CSS split |
| P2 | No `srcset` / responsive images | Mobile still loads full hero WebP (acceptable at 50KB; still not ideal) |
| P2 | Conditional `@vite(['resources/js/app.js'])` on home | Can pull panel-oriented CSS/JS if manifest exists |
| P2 | `robots.txt` AI bot stanzas with empty `Disallow:` | Documents bots but **allows** crawl (misleading if intent was block) |
| P3 | Missing `og:site_name`, `og:locale:alternate`, image dimensions | Minor social/SEO polish |
| P3 | Empty Organization `sameAs: []` | Incomplete Knowledge Graph signal |
| P3 | About/contact/policies preload Manrope only | Arabic FOUT more likely on those pages |

---

## 3. CDN capability

### 3.1 Scorecard

| Surface | CDN-capable today? | Notes |
|---------|-------------------|--------|
| Hashed Vite `/build/assets/*` | **Almost** | Needs `immutable` Cache-Control + optional `ASSET_URL` |
| `/css`, `/js`, `/fonts`, `/Images` | **Partial** | Servable from edge; **weak/missing** positive cache headers; mixed busting |
| HTML `/{locale}/home`, `/{locale}/contact` | **No (shared cache)** | Intentional `no-store` — keep on origin |
| HTML `/{locale}/about`, `/{locale}/policies` | **Conditional** | Not forced `no-store`, but `web` middleware sets session cookies — need bypass when Cookie present |
| Auth HTML | **Should not shared-cache** | Session + Turnstile; add `noindex` |
| Full “static CDN cutover” | **Not ready** | No `ASSET_URL` in `.env.example` / app config; OG URLs hardcoded |

### 3.2 What “CDN capable” means here

TheraLink can put a CDN (e.g. Cloudflare) in front **as a reverse proxy** today (`trustProxies` + HTTPS forwarding already support it).

What is **not** done:

1. Edge **cache rules** for static paths.
2. **`ASSET_URL`** so browsers load CSS/JS/images from a CDN host while HTML stays on origin.
3. Explicit **`CDN-Cache-Control` / `Cache-Tag`** strategy for HTML vs assets.
4. Purge/versioning policy documented for deploys.

Cloudflare is already used for **R2 (documents)** and **Turnstile** — not evidenced in-repo as a configured public-asset CDN with cache policies.

### 3.3 Caching middleware (source of truth)

`app/Http/Middleware/PreventSensitiveResponseCaching.php`:

- **Exempt from no-store** (static): `build/*`, `css/*`, `js/vendor/*`, `fonts/*`, `Images/*`, favicons, `robots.txt`
- **Forces** `Cache-Control: no-store, no-cache, must-revalidate, private` on:
  - Panels + Livewire
  - `public.home`, `contact.show`, `contact.store`
  - Path matches `*/home`, `*/contact`, `csrf-token`
- **Does not** force no-store on **about / policies / login** (login tested as allowed to omit the forced no-store string)

Important: exemption only means “do not force no-store”. **Nothing in app or nginx currently sets long-lived public cache headers** for those static paths.

### 3.4 Origin nginx (`docker/nginx/production.conf`)

Present:

- `X-Frame-Options`, `X-Content-Type-Options`
- `server_tokens off`
- PHP + `try_files`

**Missing:**

- `expires` / `Cache-Control` for `/build`, `/css`, `/js`, `/fonts`, `/Images`
- HSTS
- Separate `location` blocks for immutable hashed assets

### 3.5 Recommended CDN / Cache-Control policy

```http
# Hashed Vite build (immutable)
/build/assets/*
  Cache-Control: public, max-age=31536000, immutable

# Fonts + WebP imagery
/fonts/*
/Images/*
  Cache-Control: public, max-age=604800, stale-while-revalidate=86400

# CSS/JS (prefer hashed or ?v=mtime URLs)
/css/*
/js/*
  Cache-Control: public, max-age=86400, stale-while-revalidate=604800

# SEO static
/robots.txt
/sitemap.xml
  Cache-Control: public, max-age=3600

# Form HTML — origin only / private
/{en,ar}/home
/{en,ar}/contact
  Cache-Control: private, no-store
  # Cloudflare: CDN-Cache-Control: no-store

# Optional short HTML cache (cookie-aware)
/{en,ar}/about
/{en,ar}/policies
  Cache-Control: public, max-age=300, s-maxage=600, stale-while-revalidate=86400
  Vary: Cookie, Accept-Encoding
  # Safer default: bypass edge cache when Cookie contains session|XSRF-TOKEN

# Auth
/login
/forgot-password
/activate/*
/reset-password/*
  Cache-Control: private, no-store
  X-Robots-Tag: noindex, nofollow
```

Also add production HSTS (edge or `ApplySecurityHeaders`):

```http
Strict-Transport-Security: max-age=31536000; includeSubDomains
```

Defer `preload` until every subdomain is HTTPS-clean.

### 3.6 Recommended nginx sketch (production)

```nginx
location ^~ /build/assets/ {
    access_log off;
    add_header Cache-Control "public, max-age=31536000, immutable" always;
    try_files $uri =404;
}

location ^~ /fonts/ {
    access_log off;
    add_header Cache-Control "public, max-age=604800, stale-while-revalidate=86400" always;
    try_files $uri =404;
}

location ^~ /Images/ {
    access_log off;
    add_header Cache-Control "public, max-age=604800, stale-while-revalidate=86400" always;
    try_files $uri =404;
}

location ^~ /css/ {
    access_log off;
    add_header Cache-Control "public, max-age=86400, stale-while-revalidate=604800" always;
    try_files $uri =404;
}

location ^~ /js/ {
    access_log off;
    add_header Cache-Control "public, max-age=86400, stale-while-revalidate=604800" always;
    try_files $uri =404;
}
```

Pair with Cloudflare “Cache Everything” **only** for those prefixes, or standard static file caching (extension-based).

---

## 4. SEO report

### 4.1 Marketing pages — present

All four public blades include:

| Signal | Status |
|--------|--------|
| Unique `<title>` + meta description | Yes |
| Canonical URL | Yes (`url('/{locale}/…')`) |
| `hreflang` en / ar / x-default | Yes (HTML + sitemap) |
| Open Graph (`og:type|title|description|url|locale|image`) | Yes |
| Twitter card (`summary_large_image`) | Yes |
| JSON-LD | Home: `SoftwareApplication` + `Organization`; others: Organization; policies: FAQ |
| Semantic landmarks | `<main>`, section labelling, single H1 pattern |
| `robots.txt` + Sitemap line | Yes → `https://theralink.cloud/sitemap.xml` |
| `sitemap.xml` | Locale-prefixed URLs + xhtml hreflang alternates |

### 4.2 SEO gaps

| Gap | Detail |
|-----|--------|
| Hardcoded production host in OG/JSON-LD | `https://theralink.cloud/...` — not driven by `config('app.url')` / `asset()` |
| Missing OG polish | No `og:site_name`, `og:locale:alternate`, `og:image:width/height` |
| Auth pages | Title only; **no** `meta robots` / `X-Robots-Tag: noindex` |
| AI bot rules ineffective | Empty `Disallow:` under GPTBot/ClaudeBot/etc. → crawl **allowed** |
| Static sitemap only | Manual updates required when routes change |
| `sameAs: []` empty | Organization schema incomplete |
| Stale external recon docs | `docs/najdi/audits/seo-geo-aeo-recon-2026-08-22.md` still describes old `/home` (non-locale) sitemap and incomplete OG — **superseded by current code** |

### 4.3 Current `robots.txt`

```txt
User-agent: *
Disallow:

User-agent: Googlebot
Disallow:
…
User-agent: GPTBot
Disallow:
…

Sitemap: https://theralink.cloud/sitemap.xml
```

If the product intent is to **block** AI trainers, use `Disallow: /` under those user-agents. Empty `Disallow:` is allow-all.

### 4.4 i18n / SEO interaction

- Path locale `/{en|ar}/…` + cookie `tl_locale` + `Vary: Cookie` on redirects — solid.
- Home preloads IBM Plex Arabic; about/contact/policies primarily Manrope preload — Arabic UX/FOUT gap on secondary pages.

---

## 5. Headers & security (public-relevant)

| Header / control | Status |
|------------------|--------|
| `X-Content-Type-Options: nosniff` | App + nginx |
| `X-Frame-Options: SAMEORIGIN` | App + nginx |
| `Referrer-Policy: strict-origin-when-cross-origin` | App |
| `Permissions-Policy` (camera/mic/geo denied) | App |
| CSP (+ nonce) | Present; often **Report-Only** in production config |
| HSTS | **Missing** |
| `PreventSensitiveResponseCaching` | Correct for home/contact/panels |
| Session cookies | `secure` in production, `httpOnly`, `SameSite=Lax` |
| Locale cookie `tl_locale` | Not httpOnly (needed for JS); Secure in production |
| Turnstile | Auth only (`challenges.cloudflare.com`) |

---

## 6. Assets & performance detail

### 6.1 Key asset sizes (approx.)

| Asset | Size | Notes |
|-------|------|--------|
| `css/filament/public/home.css` | ~67KB | **No** `?v=` on home |
| `css/public-home.css` | ~73KB | Versioned via `filemtime` |
| `css/filament/public/waiting-list.css` | ~12KB | Versioned |
| `js/public-home.js` | ~54KB | Versioned + `defer` |
| `js/filament/public/public-nav.js` | ~4.7KB | **Unversioned** |
| `Images/homepage.webp` | ~50KB | In use |
| `Images/homepage.png` | ~1.6MB | Legacy duplicate |
| `Images/spin-images/*.webp` | ~280KB total | In use |
| `Images/spin-images/*.png` | **~12MB** | Unused duplicates |
| `js/vendor/three/` | **~748KB** | Orphaned (not wired on current home) |

### 6.2 Third-party on public vs auth

- **Marketing:** essentially first-party (+ optional `flagcdn.com` for phone flags on waitlist/contact).
- **Auth:** Cloudflare Turnstile required; consider `preconnect` to `https://challenges.cloudflare.com`.

### 6.3 Vite on public home

```blade
@if (file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')))
    @vite(['resources/js/app.js'])
@endif
```

In production with a built manifest this can inject panel-oriented app CSS/JS onto the marketing homepage. Prefer removing Vite from public blades unless a dedicated public entry exists.

---

## 7. Priority action plan

### Phase A — CDN / headers (highest ROI)

1. Add nginx (and/or Cloudflare) long-cache rules for `/build`, `/fonts`, `/Images`, `/css`, `/js`.
2. Keep home/contact HTML `no-store`; document Cloudflare bypass rules.
3. Add HSTS in production (edge or `ApplySecurityHeaders`).
4. Introduce `ASSET_URL` (optional CDN host) and verify `asset()` resolves correctly.
5. Unify cache-busting: every public CSS/JS gets `filemtime` **or** move public assets into hashed Vite builds.

### Phase B — SEO / crawl hygiene

6. Drive absolute OG/canonical/logo URLs from `config('app.url')`.
7. Add `X-Robots-Tag: noindex` (+ meta robots) on login / forgot / activate / reset.
8. Fix AI bot `robots.txt` rules to match real intent (`Disallow: /` vs remove stanzas).
9. Fill Organization `sameAs` when social profiles exist; add `og:site_name` + image dimensions.

### Phase C — weight & polish

10. Remove or exclude from deploy: unused `spin-images/*.png`, orphaned `js/vendor/three/`, unused home PNG if unused.
11. Drop `@vite` from marketing pages or create a tiny dedicated public entry.
12. Preload IBM Plex on Arabic about/contact/policies; consider `srcset` for hero if larger assets appear later.
13. Optional: short edge cache for about/policies with cookie bypass.

---

## 8. Answers to the ask

### Is it optimized?

**Partially.** Marketing HTML/SEO/runtime are above average for a Laravel SaaS landing set. Caching, CDN wiring, HSTS, asset hygiene, and auth `noindex` are not finished.

### Need optimization?

**Yes — targeted, not a rewrite.** Prioritize cache headers + HSTS + dead asset cleanup + auth noindex + consistent versioning. Do **not** CDN-cache home/contact HTML.

### Capable with a CDN?

| Mode | Capable? |
|------|----------|
| CDN as reverse proxy (TLS + proxy) | **Yes** today |
| CDN caching static assets aggressively | **Almost** — needs header/rules work |
| CDN hosting assets via `ASSET_URL` | **Not configured** |
| CDN caching marketing HTML globally | **Home/contact: no** (by design). About/policies: only with cookie-aware rules |

---

## 9. Key file reference

| Concern | Path |
|---------|------|
| Routes | `routes/web.php` |
| Cache middleware | `app/Http/Middleware/PreventSensitiveResponseCaching.php` |
| Security headers | `app/Http/Middleware/ApplySecurityHeaders.php` |
| Nginx prod | `docker/nginx/production.conf` |
| Home / SEO | `resources/views/public/home.blade.php` |
| About / Contact / Policies | `resources/views/public/{about,contact,policies}.blade.php` |
| robots / sitemap | `public/robots.txt`, `public/sitemap.xml` |
| Cache tests | `tests/Feature/Security/PreventSensitiveResponseCachingTest.php` |

---

## 10. Related docs (historical / adjacent)

| Doc | Note |
|-----|------|
| `docs/najdi/audits/seo-geo-aeo-recon-2026-08-22.md` | Partly **stale** (pre-locale sitemap / incomplete OG) |
| `docs/najdi/audits/2026-08-22-i18n-public-pages-and-locale-persistence-recon.md` | Locale + which paths are form-sensitive |
| `docs/[12] najdi/audits/homepage-hero-lazyload-recon.md` | Historical LCP / image work |
| `docs/najdi/audits/security-audit-recon-2026-08-03.md` | HSTS / headers backlog |
| `docs/[07] Skills/performance-audit.md` | Performance audit skill catalog |
| `docs/[03] Flow/storage-and-documents-flow.md` | Cloudflare R2 for documents (not public CDN) |

---

*This report reflects the codebase as of 2026-08-30. Implement Phase A before treating the public site as “CDN-ready” in production.*
