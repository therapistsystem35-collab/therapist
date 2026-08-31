# Public Pages — CDN, Headers, SEO & Performance Audit

**Date:** 2026-08-30 (implementation update: 2026-08-31)  
**Scope:** Marketing public site (`/{en|ar}/home|about|contact|policies`), related static assets, auth guest pages, nginx, caching middleware, SEO surfaces  
**Verdict:** Origin CDN-ready for **static assets**. Long-cache headers, HSTS, `ASSET_URL` wiring, consistent cache-busting, dead-asset cleanup, auth `noindex`, and OG/`APP_URL` fixes are in code. Live CDN host cutover (`ASSET_URL` set) and hero `srcset` remain optional follow-ups. Form HTML (home/contact) correctly stays uncacheable.

---

## Executive summary

| Area | Score | Status |
|------|-------|--------|
| SEO (marketing pages) | **Strong** | Title, description, canonical, hreflang, OG/Twitter, JSON-LD, sitemap present; OG driven by `APP_URL` / `asset()` |
| Performance (marketing HTML) | **Good** | No Livewire/Filament; WebP; dual font preload; lazy secondary images; Three.js removed from tree; waiting-list CSS deferred |
| Security headers | **Good** | nosniff, XFO, Referrer-Policy, Permissions-Policy, CSP; **HSTS** in prod nginx + `ApplySecurityHeaders` |
| Cache / CDN capability | **Good (origin)** | Form HTML `no-store`; nginx long-cache on static paths; `ASSET_URL` prepared (empty = same-origin) |
| Deploy hygiene | **Good** | Unused spin PNGs + orphaned Three.js removed from `public/` |

**Bottom line**

- Pages are **CDN-capable for static assets** once deploy lands (origin nginx sets long-lived cache headers; same-origin `asset()` works with Cloudflare/proxy cache rules).
- **Live asset CDN cutover** still needs a non-empty `ASSET_URL` when a CDN host exists.
- Home + contact HTML **must not** be shared-cached (CSRF / waiting-list / contact forms) — current `no-store` is correct, not a bug.
- About + policies HTML use **short public cache** for guests (`max-age=300`, `Vary: Cookie`); authenticated users get `no-store`.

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
| Fortify `/login`, forgot-password, OTP, reset | Blade + Turnstile; origin / private + `noindex` |
| `/activate/{token}` | Account activation + `noindex` |
| `POST /waiting-list` | Homepage form endpoint |
| `GET /csrf-token` | Explicit `no-store` |
| Whish payment callbacks | Redirects |

### 1.3 Controllers & shared partials

- Controllers: `app/Http/Controllers/PublicSite/{Home,Contact,WaitingList,CsrfToken}Controller.php`
- Partials: `partials/public-nav.blade.php`, `public-footer`, `public-i18n-script`, `public/partials/waiting-list-section.blade.php`
- Shared nav JS: `public/js/filament/public/public-nav.js` (versioned via `?v=filemtime`)

---

## 2. Are they optimized today?

### 2.1 What is already good

1. **Light runtime stack on marketing pages** — plain Blade + vanilla JS. No Alpine/Livewire/Filament bundle on home/about/contact/policies.
2. **Self-hosted fonts** — Manrope + IBM Plex Arabic WOFF2 under `public/fonts/` with `<link rel="preload">` on home **and** about/contact/policies (no Google Fonts on public pages).
3. **Modern imagery** — hero `homepage.webp` (~50KB); spin feature images served as WebP only (~280KB total).
4. **LCP-aware home** — hero `fetchpriority="high"`, `decoding="async"`, width/height; feature wheel: first eager, rest `loading="lazy"`.
5. **Deferred page JS** — `public-home.js` (~54KB) with `filemtime` busting; Three.js removed from deploy tree.
6. **SEO basics complete** on all four marketing pages (see §4), including `og:site_name`, locale alternate, image dimensions.
7. **Security middleware** — `ApplySecurityHeaders` (incl. prod HSTS), CSP nonce pipeline, `PreventSensitiveResponseCaching` for form HTML + auth, `trustProxies(at: '*')`, `ForceHttpsUrls` in production.
8. **Contact abuse controls** — honeypot + throttle on `contact.store`.
9. **Nginx long-cache** for `/build/assets`, `/fonts`, `/Images`, `/css`, `/js`, `robots.txt`, `sitemap.xml`.
10. **Auth crawl hygiene** — meta robots + `X-Robots-Tag: noindex, nofollow` + `no-store`.

### 2.2 Optimization checklist (audit §2.2)

| Priority | Issue | Why it matters | Status |
|----------|--------|----------------|--------|
| P0 | No long-cache `Cache-Control` on `/build`, `/css`, `/js`, `/fonts`, `/Images` | CDN/browsers revalidate every visit; TTFB + bandwidth waste | ✅ Done (nginx `location` blocks) |
| P0 | No HSTS | HTTPS downgrade / cookie risk on first visit after mixed contexts | ✅ Done (prod nginx + `ApplySecurityHeaders`) |
| P1 | No `ASSET_URL` / CDN origin wiring | Cannot peel static assets to edge/R2 public without template/env work | ✅ Prepared (`config/app.php` + env examples; leave empty until CDN host exists) |
| P1 | Inconsistent cache-busting | `home.css`, `public-nav.js` unversioned; others use `?v=filemtime` | ✅ Done (all public CSS/JS use `filemtime`) |
| P1 | ~12MB PNG spin duplicates + orphaned Three.js (~748KB) in deploy tree | Inflates images, backups, accidental deep links | ✅ Done (removed from `public/`) |
| P1 | Auth pages lack `noindex` | Soft risk of login/activate indexing | ✅ Done (meta + `X-Robots-Tag` + `no-store`) |
| P2 | Hardcoded `https://theralink.cloud` in OG/JSON-LD | Staging/preview mismatch; ignores `APP_URL` | ✅ Done (`config('app.url')` / `asset()`) |
| P2 | Render-blocking CSS (~150KB+ stylesheets in `<head>` on home) | No critical-CSS split | ✅ Partial (waiting-list.css deferred via nonce’d script; full critical-CSS skipped) |
| P2 | No `srcset` / responsive images | Mobile still loads full hero WebP (acceptable at 50KB; still not ideal) | ⬜ Skipped (hero ~50KB; revisit if weight grows) |
| P2 | Conditional `@vite(['resources/js/app.js'])` on home | Can pull panel-oriented CSS/JS if manifest exists | ✅ Done (removed from home) |
| P2 | `robots.txt` AI bot stanzas with empty `Disallow:` | Documents bots but **allows** crawl of panels if misread | ✅ Done (allow marketing; Disallow panels/auth for all listed bots) |
| P3 | Missing `og:site_name`, `og:locale:alternate`, image dimensions | Minor social/SEO polish | ✅ Done |
| P3 | Empty Organization `sameAs: []` | Incomplete Knowledge Graph signal | ⬜ Deferred (no social URLs in repo yet) |
| P3 | About/contact/policies preload Manrope only | Arabic FOUT more likely on those pages | ✅ Done (IBM Plex preload on all four) |

---

## 3. CDN capability

### 3.1 Scorecard

| Surface | CDN-capable today? | Notes |
|---------|-------------------|--------|
| Hashed Vite `/build/assets/*` | **Yes (origin)** | `immutable` Cache-Control in nginx; optional `ASSET_URL` ready |
| `/css`, `/js`, `/fonts`, `/Images` | **Yes (origin)** | Positive cache headers + `?v=filemtime` busting |
| HTML `/{locale}/home`, `/{locale}/contact` | **No (shared cache)** | Intentional `no-store` — keep on origin |
| HTML `/{locale}/about`, `/{locale}/policies` | **Yes (guests)** | Short public cache in middleware; `no-store` when authenticated; `Vary: Cookie` |
| Auth HTML | **Private + noindex** | `no-store` + `X-Robots-Tag` |
| Full “static CDN cutover” | **Prepared** | Set `ASSET_URL` when CDN host exists; leave empty for same-origin |

### 3.2 What “CDN capable” means here

TheraLink can put a CDN (e.g. Cloudflare) in front **as a reverse proxy** today (`trustProxies` + HTTPS forwarding already support it).

Still optional after this pass:

1. Edge **cache rules** mirroring origin static prefixes (Cloudflare Cache Rules).
2. Non-empty **`ASSET_URL`** so browsers load CSS/JS/images from a CDN host while HTML stays on origin.
3. Explicit **`CDN-Cache-Control` / `Cache-Tag`** strategy for HTML vs assets.
4. Purge/versioning policy documented for deploys.

Cloudflare is already used for **R2 (documents)** and **Turnstile** — not yet a configured public-asset CDN with cache policies.

### 3.3 Caching middleware (source of truth)

`app/Http/Middleware/PreventSensitiveResponseCaching.php`:

- **Exempt from no-store** (static): `build/*`, `css/*`, `js/vendor/*`, `fonts/*`, `Images/*`, favicons, `robots.txt`
- **Forces** `Cache-Control: no-store, no-cache, must-revalidate, private` on:
  - Panels + Livewire
  - Auth paths (`login`, `forgot-password`, `reset-password/*`, `activate/*`, `verify-reset-otp*`) — also `X-Robots-Tag: noindex, nofollow`
  - `public.home`, `contact.show`, `contact.store`
  - Path matches `*/home`, `*/contact`, `csrf-token`
  - `logout`

Important: exemption only means “do not force no-store”. **Positive** long-lived cache headers for static paths come from **nginx** (`docker/nginx/production.conf`).

### 3.4 Origin nginx (`docker/nginx/production.conf`)

Present:

- `X-Frame-Options`, `X-Content-Type-Options`
- `Strict-Transport-Security: max-age=31536000; includeSubDomains` (production only)
- `server_tokens off`
- Dedicated long-cache `location` blocks for `/build/assets/`, `/fonts/`, `/Images/`, `/css/`, `/js/`, `robots.txt`, `sitemap.xml`
- PHP + `try_files`

### 3.5 Recommended CDN / Cache-Control policy

```http
# Hashed Vite build (immutable) — implemented at origin
/build/assets/*
  Cache-Control: public, max-age=31536000, immutable

# Fonts + WebP imagery — implemented at origin
/fonts/*
/Images/*
  Cache-Control: public, max-age=604800, stale-while-revalidate=86400

# CSS/JS (prefer hashed or ?v=mtime URLs) — implemented at origin
/css/*
/js/*
  Cache-Control: public, max-age=86400, stale-while-revalidate=604800

# SEO static — implemented at origin
/robots.txt
/sitemap.xml
  Cache-Control: public, max-age=3600

# Form HTML — origin only / private
/{en,ar}/home
/{en,ar}/contact
  Cache-Control: private, no-store
  # Cloudflare: CDN-Cache-Control: no-store

# Optional short HTML cache (cookie-aware) — implemented in middleware for guests
/{en,ar}/about
/{en,ar}/policies
  Cache-Control: public, max-age=300, s-maxage=600, stale-while-revalidate=86400
  Vary: Cookie, Accept-Encoding
  # Authenticated users get no-store instead
  # Edge/CDN cookie bypass still optional ops work (Cloudflare)

# Auth — implemented in middleware
/login
/forgot-password
/activate/*
/reset-password/*
  Cache-Control: private, no-store
  X-Robots-Tag: noindex, nofollow
```

Production HSTS (implemented; no `preload` yet):

```http
Strict-Transport-Security: max-age=31536000; includeSubDomains
```

Defer `preload` until every subdomain is HTTPS-clean.

### 3.6 Nginx sketch (production) — implemented

See `docker/nginx/production.conf` (mirrored without HSTS in local `default.conf` / `host-8080.conf`).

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
| `og:site_name`, `og:locale:alternate`, `og:image:width/height` | Yes |
| Twitter card (`summary_large_image`) | Yes |
| JSON-LD | Home: `SoftwareApplication` + `Organization`; others: Organization; policies: FAQ — URLs via `APP_URL` / `asset()` |
| Semantic landmarks | `<main>`, section labelling, single H1 pattern |
| `robots.txt` + Sitemap line | Yes → `https://theralink.cloud/sitemap.xml` |
| `sitemap.xml` | Locale-prefixed URLs + xhtml hreflang alternates |

### 4.2 Remaining SEO gaps

| Gap | Detail | Status |
|-----|--------|--------|
| Live CDN host in asset URLs | Set `ASSET_URL` when ready | ⬜ Optional |
| `sameAs: []` empty | Fill when social profiles exist | ⬜ Deferred |
| Static sitemap only | Manual updates required when routes change | ⬜ Open |
| Hero `srcset` | Optional; hero already ~50KB | ⬜ Skipped |
| Stale external recon docs | `docs/najdi/audits/seo-geo-aeo-recon-2026-08-22.md` still describes old `/home` (non-locale) sitemap — **superseded by current code** | Doc hygiene |

### 4.3 Current `robots.txt` (intent)

Allow crawl of marketing/public pages; **Disallow** panels and auth for all agents (including AI bots):

```txt
User-agent: *
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

# Same Disallow list repeated under Googlebot, Google-Extended,
# GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot

Sitemap: https://theralink.cloud/sitemap.xml
```

### 4.4 i18n / SEO interaction

- Path locale `/{en|ar}/…` + cookie `tl_locale` + `Vary: Cookie` on redirects — solid.
- Home + about/contact/policies preload Manrope **and** IBM Plex Arabic.

---

## 5. Headers & security (public-relevant)

| Header / control | Status |
|------------------|--------|
| `X-Content-Type-Options: nosniff` | App + nginx |
| `X-Frame-Options: SAMEORIGIN` | App + nginx |
| `Referrer-Policy: strict-origin-when-cross-origin` | App |
| `Permissions-Policy` (camera/mic/geo denied) | App |
| CSP (+ nonce) | Present; often **Report-Only** in production config |
| HSTS | ✅ Prod nginx + `ApplySecurityHeaders` (secure + production); no `preload` |
| `PreventSensitiveResponseCaching` | Correct for home/contact/panels/auth |
| Session cookies | `secure` in production, `httpOnly`, `SameSite=Lax` |
| Locale cookie `tl_locale` | Not httpOnly (needed for JS); Secure in production |
| Turnstile | Auth only (`challenges.cloudflare.com`) |

---

## 6. Assets & performance detail

### 6.1 Key asset sizes (approx.)

| Asset | Size | Notes |
|-------|------|--------|
| `css/filament/public/home.css` | ~67KB | Versioned via `filemtime` |
| `css/public-home.css` | ~73KB | Versioned via `filemtime` |
| `css/filament/public/waiting-list.css` | ~12KB | Versioned; loaded non-blocking on home |
| `js/public-home.js` | ~54KB | Versioned + `defer` |
| `js/filament/public/public-nav.js` | ~4.7KB | Versioned via `filemtime` |
| `Images/homepage.webp` | ~50KB | In use |
| `Images/spin-images/*.webp` | ~280KB total | In use |
| `Images/homepage.png` / `spin-images/*.png` / `js/vendor/three/` | — | ✅ Removed from deploy tree |

### 6.2 Third-party on public vs auth

- **Marketing:** essentially first-party (+ optional `flagcdn.com` for phone flags on waitlist/contact).
- **Auth:** Cloudflare Turnstile required; consider `preconnect` to `https://challenges.cloudflare.com`.

### 6.3 Vite on public home

✅ Removed. Home no longer conditionally injects `@vite(['resources/js/app.js'])`.

---

## 7. Priority action plan

### Phase A — CDN / headers (highest ROI)

1. ✅ Add nginx long-cache rules for `/build`, `/fonts`, `/Images`, `/css`, `/js`.
2. ✅ Keep home/contact HTML `no-store` (still correct). Cloudflare bypass rules remain optional ops work.
3. ✅ Add HSTS in production (nginx + `ApplySecurityHeaders`).
4. ✅ Introduce `ASSET_URL` (optional CDN host) in config/env examples — leave empty until CDN exists.
5. ✅ Unify cache-busting: every public CSS/JS gets `filemtime`.

### Phase B — SEO / crawl hygiene

6. ✅ Drive absolute OG/logo URLs from `config('app.url')` / `asset()`.
7. ✅ Add `X-Robots-Tag: noindex` (+ meta robots) on login / forgot / activate / reset / OTP.
8. ✅ Fix AI bot `robots.txt` rules: allow public; Disallow panels/auth.
9. ✅ Add `og:site_name` + image dimensions + locale alternate. `sameAs` still empty until socials exist.

### Phase C — weight & polish

10. ✅ Remove unused `spin-images/*.png`, orphaned `js/vendor/three/`, unused `homepage.png`.
11. ✅ Drop `@vite` from marketing home.
12. ✅ Preload IBM Plex on about/contact/policies. `srcset` skipped (hero ~50KB).
13. ✅ Short public cache for about/policies (guests only; `Vary: Cookie`). Cloudflare cookie bypass remains optional ops work.

---

## 8. Answers to the ask

### Is it optimized?

**Mostly yes at origin.** Marketing HTML/SEO/runtime were already strong; caching headers, HSTS, asset hygiene, auth `noindex`, and consistent versioning are now in place. Remaining: optional live `ASSET_URL` cutover (CDN), Cloudflare edge rules, `sameAs`, hero `srcset`.

### Need optimization?

**Targeted follow-ups only.** Do **not** CDN-cache home/contact HTML. Set `ASSET_URL` only when a CDN host is ready.

### Capable with a CDN?

| Mode | Capable? |
|------|----------|
| CDN as reverse proxy (TLS + proxy) | **Yes** today |
| CDN caching static assets aggressively | **Yes** at origin headers; add matching Cloudflare rules for best results |
| CDN hosting assets via `ASSET_URL` | **Prepared** — set env when host exists |
| CDN caching marketing HTML globally | **Home/contact: no** (by design). About/policies: only with cookie-aware rules |

---

## 9. Post-deploy smoke checks

Run after `main` deploy (GitHub Actions → VPS). No Docker Hub push required; deploy rebuilds on the VPS and recreates nginx (picks up `production.conf`).

```bash
# Cache-Control on a static asset (expect public + max-age)
curl -sI https://theralink.cloud/css/public-home.css | grep -i cache-control

# Hashed Vite build (expect immutable when file exists)
curl -sI "https://theralink.cloud/build/assets/$(curl -s https://theralink.cloud/build/manifest.json | php -r 'echo json_decode(stream_get_contents(STDIN), true)["resources/js/app.js"]["file"] ?? "";')" | grep -i cache-control

# HSTS on HTML (expect max-age=31536000; includeSubDomains)
curl -sI https://theralink.cloud/en/home | grep -i strict-transport

# Home/contact still private / no-store
curl -sI https://theralink.cloud/en/home | grep -i cache-control
curl -sI https://theralink.cloud/en/contact | grep -i cache-control

# About/policies short public cache for guests (expect max-age=300, Vary: Cookie)
curl -sI https://theralink.cloud/en/about | grep -iE 'cache-control|vary'
curl -sI https://theralink.cloud/ar/policies | grep -iE 'cache-control|vary'

# Auth noindex + no-store
curl -sI https://theralink.cloud/login | grep -iE 'cache-control|x-robots'
curl -s https://theralink.cloud/login | grep -i 'noindex'

# robots: panels/auth Disallowed; marketing not blanketed
curl -s https://theralink.cloud/robots.txt | head -40

# Fonts / Images long-cache
curl -sI https://theralink.cloud/fonts/manrope/manrope-latin-wght-normal.woff2 | grep -i cache-control
curl -sI https://theralink.cloud/Images/homepage.webp | grep -i cache-control
```

**Browser:** hard-refresh `/en/home` and `/ar/about` once so `?v=` query strings refresh CSS/JS.

**VPS `.env.production`:** leave `ASSET_URL` empty unless a CDN host is configured.

**Emergency nginx-only recreate** (only if deploy failed to reload nginx):

```bash
cd /root/therapist
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml up -d --force-recreate nginx
```

---

## 10. Key file reference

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
| HSTS tests | `tests/Feature/Security/ApplySecurityHeadersTest.php` |

---

## 11. Related docs (historical / adjacent)

| Doc | Note |
|-----|------|
| `docs/najdi/audits/seo-geo-aeo-recon-2026-08-22.md` | Partly **stale** (pre-locale sitemap / incomplete OG) |
| `docs/najdi/audits/2026-08-22-i18n-public-pages-and-locale-persistence-recon.md` | Locale + which paths are form-sensitive |
| `docs/[12] najdi/audits/homepage-hero-lazyload-recon.md` | Historical LCP / image work |
| `docs/najdi/audits/security-audit-recon-2026-08-03.md` | HSTS / headers backlog |
| `docs/[07] Skills/performance-audit.md` | Performance audit skill catalog |
| `docs/[03] Flow/storage-and-documents-flow.md` | Cloudflare R2 for documents (not public CDN) |

---

*Original audit: 2026-08-30. Implementation checklist + smoke checks updated 2026-08-31 after origin headers / SEO / asset hygiene pass.*
