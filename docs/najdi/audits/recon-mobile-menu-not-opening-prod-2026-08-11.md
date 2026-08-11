# Phase 1 Recon: Mobile Nav Menu Not Opening in Production

Date: 2026-08-11

Scope: read-only diagnosis. No fixes, commits, or pushes.

## Root Cause Hypothesis

### 1. Most likely: report is testing `https://theralink.cloud/`, but the landing page is `https://theralink.cloud/home`

Evidence:

- Local route definition sends `/` to `/login`, while `/home` renders the public landing page:

```php
// routes/web.php
Route::get('/', function () {
    return redirect('/login');
})->name('home');

Route::middleware('web')->group(function (): void {
    Route::get('/home', HomeController::class)->name('public.home');
```

- Production root follows the same behavior. `https://theralink.cloud` returns `302 Location: https://theralink.cloud/login`, then renders the login page:

```text
HTTP/2 302
location: https://theralink.cloud/login

HTTP/2 200
<title>Login — TheraLink</title>
<body class="auth-theme-gradient">
```

- Production `/home` renders the expected landing page and nav:

```text
<title>Physiotherapy Practice Management Software | TheraLink</title>
<header class="tl-nav" data-public-nav>
...
data-nav-toggle
...
data-nav-menu
```

If the reported failing page is the bare domain, it is not the landing page/mobile nav surface. The login page has a home button, not this hamburger menu.

### 2. Possible: production HTML and static asset deploys are from a different build set than this local container, but the landing nav assets themselves match

Evidence:

- Production and local `/home` nav markup differ only by absolute URL host/scheme. No `data-nav-toggle`, `data-nav-menu`, `aria-controls`, `aria-expanded`, `hidden`, `id`, Alpine, or Livewire attributes are missing.

```diff
-    <a class="tl-nav__logo" href="http://myproject-nginx-1/home">
+    <a class="tl-nav__logo" href="https://theralink.cloud/home">
...
         aria-expanded="false"
         aria-controls="tl-public-mobile-menu"
         data-nav-toggle
...
         id="tl-public-mobile-menu"
         class="tl-nav__mobile-menu"
         aria-label="Mobile navigation"
         data-nav-menu
         hidden
```

- Production serves the same `public-nav.js` content hash as the local container:

```text
local public/js/filament/public/public-nav.js:
5f94952f71d0267e90fa6c028918e57b037661af20e683333d381330da036b0e

https://theralink.cloud/js/filament/public/public-nav.js:
5f94952f71d0267e90fa6c028918e57b037661af20e683333d381330da036b0e
```

- Production serves the same `public-home.js` content hash as the local container:

```text
local public/js/public-home.js:
1a6a9b0db8ff8c531d2cbc952cf13664127dddbc8d190751a65b229dfec81715

https://theralink.cloud/js/public-home.js:
1a6a9b0db8ff8c531d2cbc952cf13664127dddbc8d190751a65b229dfec81715
```

- But the Vite manifest differs for `resources/css/app.css`:

```json
// local public/build/manifest.json
"resources/css/app.css": {
  "file": "assets/app-CK4IE6QF.css"
}

// production https://theralink.cloud/build/manifest.json
"resources/css/app.css": {
  "file": "assets/app-C22Y-Ee4.css"
}
```

Direct URL checks:

```text
https://theralink.cloud/build/assets/app-l0sNRNKZ.js       200
https://theralink.cloud/build/assets/app-C22Y-Ee4.css      200
https://theralink.cloud/build/assets/appointments-calendar-xOWpSgi_.js 200
https://theralink.cloud/build/assets/app-CK4IE6QF.css      404
```

This looks like local and production are not byte-for-byte the same build tree for Vite assets, but the public landing page does not reference those Vite build assets. Its nav JS/CSS are standalone files under `/js/...` and `/css/...`, and those relevant files return `200`.

### 3. Less likely: CSP blocks nav JavaScript

Evidence against:

- Production sends `Content-Security-Policy-Report-Only`, not enforced `Content-Security-Policy`, on `/home`.
- The `public-nav.js` script tag has a matching nonce and is same-origin:

```html
<script src="https://theralink.cloud/js/filament/public/public-nav.js" nonce="..."></script>
```

- Production CSP observed on `/home`:

```text
content-security-policy-report-only: default-src 'self'; script-src 'self' 'nonce-...' https://challenges.cloudflare.com 'unsafe-eval'; style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline' https://fonts.bunny.net; font-src 'self' https://cdn.jsdelivr.net https://fonts.bunny.net; img-src 'self' data: blob: https://ui-avatars.com https://flagcdn.com https://25cb57eb4249ecb4706de195aae308de.r2.cloudflarestorage.com; connect-src 'self' https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com; frame-ancestors 'self'; script-src-attr 'none'; report-uri /csp-violation-report
```

- Local sends an enforced `Content-Security-Policy` and the nav works locally. That makes production CSP blocking less likely.

### 4. Unlikely: DOM-ready or Livewire navigation event mismatch

Evidence:

- `public-nav.js` is an immediate IIFE loaded directly after the nav partial, not gated on `DOMContentLoaded`, `livewire:navigated`, Alpine, or Livewire hydration.

```js
(function () {
    'use strict';

    const nav = document.querySelector('[data-public-nav]');
    if (!nav || nav.dataset.enhanced === 'true') return;

    const toggle = nav.querySelector('[data-nav-toggle]');
    const menu = nav.querySelector('[data-nav-menu]');
    if (!toggle || !menu) return;
...
    toggle.addEventListener('click', onToggle);
...
    setOpen(false, false);
})();
```

## Located Component And Bindings

Files:

- `resources/views/public/home.blade.php`
- `resources/views/partials/public-nav.blade.php`
- `public/js/filament/public/public-nav.js`
- `public/js/public-home.js`
- `public/css/filament/public/home.css`
- `public/css/public-home.css`

Relevant Blade:

```blade
<header class="tl-nav" data-public-nav>
...
<button
    type="button"
    class="tl-nav__menu-button"
    aria-label="Open navigation"
    aria-expanded="false"
    aria-controls="tl-public-mobile-menu"
    data-nav-toggle
>
...
<nav
    id="tl-public-mobile-menu"
    class="tl-nav__mobile-menu"
    aria-label="Mobile navigation"
    data-nav-menu
    hidden
>
```

There is no Alpine `x-data`/`x-show`/`x-teleport` and no Livewire `wire:click` in this nav. The toggle is vanilla JS.

## Rendered HTML Comparison

Local source fetched from:

```text
http://myproject-nginx-1/home
```

Production source fetched from:

```text
https://theralink.cloud/home
```

Relevant diff:

```diff
--- local-nav.html
+++ prod-nav.html
@@
-    <a class="tl-nav__logo" href="http://myproject-nginx-1/home">
+    <a class="tl-nav__logo" href="https://theralink.cloud/home">
@@
-        <a href="http://myproject-nginx-1/home"  aria-current="page" >Home</a>
+        <a href="https://theralink.cloud/home"  aria-current="page" >Home</a>
@@
         aria-expanded="false"
         aria-controls="tl-public-mobile-menu"
         data-nav-toggle
@@
         id="tl-public-mobile-menu"
         class="tl-nav__mobile-menu"
         aria-label="Mobile navigation"
         data-nav-menu
         hidden
```

Conclusion: no nav behavior attributes are missing or different between local `/home` and production `/home`.

## Built Asset References

Production `/home` script tags:

```html
<script type="application/ld+json" nonce="...">
<script nonce="...">
<script src="https://theralink.cloud/js/filament/public/public-nav.js" nonce="...">
<script type="application/json" id="tl-plans-payload" nonce="...">
<script defer src="https://theralink.cloud/js/public-home.js">
```

Production `/home` link tags:

```html
<link rel="stylesheet" href="https://theralink.cloud/fonts/filament/filament/inter/index.css">
<link rel="stylesheet" href="https://theralink.cloud/css/filament/public/home.css">
<link rel="stylesheet" href="https://theralink.cloud/css/public-home.css">
```

No Vite `@vite` bundle is referenced by the landing page HTML. The Vite manifest exists but appears unrelated to this nav surface.

## Environment Config

The requested `.env.production` file is not present in this workspace or the running local app container:

```text
.env.production: MISSING
```

Running local container selected values:

```text
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8080
```

Production rendered URLs use the correct production origin:

```text
https://theralink.cloud/home
https://theralink.cloud/about
https://theralink.cloud/policies
https://theralink.cloud/contact
https://theralink.cloud/login
```

I could not report actual `.env.production` `APP_URL`, `ASSET_URL`, or `VITE_*` values because the file is absent from this checkout/container.

## CSP / Security Headers

CSP sources:

- `app/Http/Middleware/ApplyContentSecurityPolicy.php`
- `app/Http/Middleware/AssignCspNonce.php`
- `config/csp.php`
- registered in `bootstrap/app.php`

Production `/home` uses `Content-Security-Policy-Report-Only`. Local `/home` uses enforced `Content-Security-Policy`, with local Vite dev origins added because `APP_ENV=local`.

No Nginx CSP header was found by searching `/etc/nginx`.

## Response Caching

Observed production `/home` response:

```text
HTTP/2 200
cache-control: no-cache, private
server: nginx
```

No `age`, `cf-cache-status`, or other CDN cache-hit header was observed in the fetched production HTML response.

Static production asset responses show `etag` and `last-modified`, but no obvious CDN cache status:

```text
https://theralink.cloud/js/filament/public/public-nav.js
HTTP/2 200
etag: "6a775197-833"
last-modified: Sat, 08 Aug 2026 15:56:07 GMT
content-length: 2099

https://theralink.cloud/js/public-home.js
HTTP/2 200
etag: "6a775197-33fa"
last-modified: Sat, 08 Aug 2026 15:56:07 GMT
content-length: 13306
```

## Files Touched During Investigation

Created:

- `docs/najdi/audits/recon-mobile-menu-not-opening-prod-2026-08-11.md`

Inspected only:

- `routes/web.php`
- `resources/views/public/home.blade.php`
- `resources/views/partials/public-nav.blade.php`
- `resources/views/partials/public-subscription-plans.blade.php`
- `public/js/filament/public/public-nav.js`
- `public/js/public-home.js`
- `public/css/filament/public/home.css`
- `public/css/public-home.css`
- `public/build/manifest.json`
- `app/Http/Middleware/ApplyContentSecurityPolicy.php`
- `app/Http/Middleware/AssignCspNonce.php`
- `config/csp.php`
- `bootstrap/app.php`

## STOP

Explicit STOP. Do not proceed to any fix until Najdi reviews and confirms the root cause.

## Phase 2 Findings

Date: 2026-08-11

Scope: read-only diagnosis. No fixes, commits, or pushes.

### Confirmed Root Cause Status

The Phase 2 timing hypothesis is ruled out for the actual rendered `/home` HTML.

`public-nav.js` is synchronous and non-deferred, but in both production and local rendered source it appears after:

- `<header class="tl-nav" data-public-nav>`
- the `data-nav-toggle` button
- the closing `</header>`

Because a classic script without `defer`, `async`, or `type="module"` executes when the HTML parser reaches that script tag, the nav header and button already exist in the DOM when `public-nav.js` runs on `/home`. Therefore `document.querySelector('[data-public-nav]')` should not return `null` due to parser timing on the fetched production `/home` source.

### Byte-Offset Ordering

Raw local `/home` source:

```text
<header class="tl-nav" data-public-nav>    3178
data-nav-toggle                            4179
</button>                                  4359
</header>                                  4907
public-nav.js                              5593
public-home.js                             74286
```

Raw production `/home` source:

```text
<header class="tl-nav" data-public-nav>    3167
data-nav-toggle                            4161
</button>                                  4341
</header>                                  4884
public-nav.js                              5569
public-home.js                             73156
```

Conclusion: in production `/home`, `public-nav.js` appears 685 bytes after `</header>` and 1228 bytes after `data-nav-toggle`.

### Exact Production Script-Vs-Markup Ordering

Rendered production `/home` source:

```html
72  <header class="tl-nav" data-public-nav>
...
91      <button
92          type="button"
93          class="tl-nav__menu-button"
94          aria-label="Open navigation"
95          aria-expanded="false"
96          aria-controls="tl-public-mobile-menu"
97          data-nav-toggle
98      >
...
104     </button>
...
119 </header>
...
145 <script src="https://theralink.cloud/js/filament/public/public-nav.js" nonce="9bc2KMZ263KOPsvpddGtnw7ZF1d4RQtsUjMiNOjb"></script>
```

The production `public-nav.js` script tag executes after the header and button are parsed.

### Blade Script Attributes

The Blade partial that emits the nav script is:

```text
resources/views/partials/public-nav.blade.php
```

It emits `public-nav.js` without `defer` or `async`:

```blade
<script src="{{ asset('js/filament/public/public-nav.js') }}" nonce="{{ $cspNonce }}"></script>
```

`public-home.js` is different: it is emitted with `defer` in `resources/views/public/home.blade.php`:

```blade
<script defer src="{{ asset('js/public-home.js') }}"></script>
```

Although adding `defer`, moving the script later, or wrapping initialization in `DOMContentLoaded` would make this script more robust, the fetched production `/home` source already places the script after the nav markup. That specific parser-timing failure is not supported by the evidence.

### Duplicate Nav Check

Rendered source counts:

```text
local /home:      data-public-nav count = 1
production /home: data-public-nav count = 1
```

No duplicate `[data-public-nav]` element was found in either rendered page.

Blade include search for public pages:

```text
resources/views/public/home.blade.php:77:@include('partials.public-nav')
resources/views/public/about.blade.php:29:    @include('partials.public-nav')
resources/views/public/policies.blade.php:29:    @include('partials.public-nav')
resources/views/public/contact.blade.php:24:    @include('partials.public-nav')
resources/views/partials/public-nav.blade.php:3:<header class="tl-nav" data-public-nav>
```

This shows one nav include per public page template, not a duplicated include in `home.blade.php`.

### `data-enhanced` Guard Check

Rendered source counts:

```text
local /home:      data-enhanced count = 0
production /home: data-enhanced count = 0
```

The nav element is not server-rendered with `data-enhanced="true"`, so the `nav.dataset.enhanced === 'true'` guard should not bail out on initial page load.

### Fix Candidate, If Najdi Still Wants Hardening

The robust hardening options are:

- Add `defer` to the `public-nav.js` script tag.
- Move the `public-nav.js` script tag below the full nav markup and any dependent markup. It is already below `</header>` on `/home`.
- Wrap the IIFE initialization body in a `DOMContentLoaded` listener, with an immediate path when `document.readyState !== 'loading'`.

Do not implement any of these in Phase 2.

## Phase 2 STOP

Explicit STOP. Do not write or apply any fix. Wait for Najdi's review and go-ahead before Phase 3 implementation.

## Phase 3 Findings

Date: 2026-08-11

Scope: read-only diagnosis. No fixes, commits, or pushes.

### CSS Hash Comparison Result

`public/css/public-home.css` matches exactly between local and production.

`public/css/filament/public/home.css` does not match.

```text
LOCAL
839150e6e7de3be47d421cca8212422bcae3b19fdc23cecedaa08eedccac296f  public/css/filament/public/home.css
1e9fe862e5b6aeb0809ef3f3a4b0c0aa01027e7f1b1b59bf14f35b6578716459  public/css/public-home.css

PRODUCTION
319e8a40f2dbeb265412f6a10c7742331269ee681c6b462cf5668e5cf466fc64  https://theralink.cloud/css/filament/public/home.css
1e9fe862e5b6aeb0809ef3f3a4b0c0aa01027e7f1b1b59bf14f35b6578716459  https://theralink.cloud/css/public-home.css
```

The relevant production/local `home.css` diff is small but behaviorally important:

```diff
@@ -2360,7 +2360,6 @@
         gap: 12px;
         min-height: var(--tl-nav-height);
         padding: 4px 14px 4px 16px;
-        overflow: visible;
     }
```

A narrower slice around the mobile nav also showed only this relevant missing rule:

```diff
--- local mobile nav CSS
+++ production mobile nav CSS
@@ -7,7 +7,6 @@
         gap: 12px;
         min-height: var(--tl-nav-height);
         padding: 4px 14px 4px 16px;
-        overflow: visible;
     }
```

### Confirmed Runtime Root Cause Candidate

Production is missing the mobile override that makes the fixed nav pill allow the dropdown to escape its bounds.

Base nav CSS in both local and production:

```css
.tl-nav {
    position: fixed;
    top: calc(12px + env(safe-area-inset-top));
    left: 10%;
    z-index: 100;
    width: 80%;
    min-height: var(--tl-nav-height);
    padding: 6px 22px;
    overflow: hidden;
    isolation: isolate;
}
```

Mobile dropdown CSS in both local and production:

```css
.tl-nav__mobile-menu {
    position: absolute;
    top: calc(100% + 8px);
    right: 0;
    left: 0;
    display: grid;
    overflow-y: auto;
}
```

Local mobile override:

```css
@media (max-width: 1080px) {
    .tl-nav {
        ...
        overflow: visible;
    }
}
```

Production mobile override:

```css
@media (max-width: 1080px) {
    .tl-nav {
        ...
        /* overflow: visible is absent */
    }
}
```

Static conclusion: in production mobile CSS, `.tl-nav` keeps `overflow: hidden` from the base rule. When JS opens the menu by removing `hidden`, the absolutely positioned `.tl-nav__mobile-menu` starts below the nav pill at `top: calc(100% + 8px)`, outside the fixed header box, and can be clipped by the parent. That would present to a user as the hamburger menu not opening, even if the click listener is attached and the `hidden` property changes.

This finding is stronger than the prior JS-timing hypotheses because it is a confirmed production/local difference in a rule that directly controls whether the mobile dropdown can be visible.

### Mobile-UA Fetch Diff Result

Production `/home` was re-fetched with this mobile Safari UA:

```text
Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1
```

Raw byte counts matched:

```text
73199 /tmp/phase2-prod-home.html
73199 /tmp/phase3-mobile-home.html
```

After redacting per-request CSP nonces, the normalized diff was empty. No script tag differences, injected attributes, `data-cf-settings`, `type="text/rocketscript"`, Rocket Loader markers, or markup changes were found.

Script tags remained:

```html
<script type="application/ld+json" nonce="...">
<script nonce="...">
<script src="https://theralink.cloud/js/filament/public/public-nav.js" nonce="..."></script>
<script type="application/json" id="tl-plans-payload" nonce="...">...</script>
<script defer src="https://theralink.cloud/js/public-home.js"></script>
```

### Cloudflare Header Findings

Mobile-UA response headers for `/home`, `public-nav.js`, `public-home.js`, `home.css`, and `public-home.css` showed no `cf-ray`, no `cf-cache-status`, and no other `cf-*` headers.

Observed pattern:

```text
HTTP/2 200
server: nginx
x-content-type-options: nosniff
x-frame-options: SAMEORIGIN
```

Static assets returned normal nginx headers, for example:

```text
https://theralink.cloud/js/filament/public/public-nav.js
HTTP/2 200
content-type: application/javascript; charset=utf-8
etag: "6a775197-833"
last-modified: Sat, 08 Aug 2026 15:56:07 GMT
server: nginx
content-length: 2099

https://theralink.cloud/css/filament/public/home.css
HTTP/2 200
content-type: text/css
etag: "6a775197-f64a"
last-modified: Sat, 08 Aug 2026 15:56:07 GMT
server: nginx
content-length: 63050
```

Conclusion: these checks found no evidence that the tested traffic path is being altered by Cloudflare edge features for the mobile UA.

### Turnstile Embed Findings

No Turnstile widget or script was found in rendered production `/home`, either default UA or mobile Safari UA:

```text
No cf-turnstile
No data-sitekey
No Turnstile script tag
No challenges.cloudflare.com script tag
```

No Turnstile references were found in `resources/views/public/*`, `resources/views/partials/*`, `public/js/filament/public/*`, or `public/js/public-home.js`.

Turnstile components do exist elsewhere:

```text
resources/views/components/turnstile-widget.blade.php
resources/views/components/turnstile-scripts.blade.php
```

But they are not included on the `/home` landing page. There is no evidence of a Turnstile container that could overlap the mobile nav button on `/home`.

### Static Z-Index / Stacking Audit

`home.css` z-index declarations are the same in local and production:

```text
.tl-skip-link => z-index: 120;
.tl-nav => z-index: 100;
.tl-nav::before => z-index: 0;
.tl-nav > * => z-index: 1;
.tl-nav__links--desktop => z-index: 2;
.tl-hero__stage => z-index: 0;
.tl-hero__canvas => z-index: 1;
.tl-hero__ambient => z-index: 2;
.tl-hero__fallback => z-index: 0;
.tl-hero__content => z-index: 3;
.tl-hero__hud => z-index: 4;
.tl-home-loader => z-index: 1000;
.tl-cinematic-destinations => z-index: 12;
.tl-main => z-index: 1;
.tl-footer__inner => z-index: 1;
```

`public-home.css` z-index declarations are also the same in local and production:

```text
.tl-ph-handoff__thread => z-index: 1;
.tl-ph-handoff__card => z-index: 2;
.tl-ph-handoff__ambient => z-index: 1;
.tl-cta__inner => z-index: 1;
.tl-ph-handoff__card => z-index: auto;
```

Static stacking conclusion:

- `.tl-nav` is fixed at `z-index: 100`, above normal page content and public-home hero elements.
- `.tl-skip-link` is `z-index: 120`, but it is off-screen except when focused.
- `.tl-home-loader` is `z-index: 1000`, but no source evidence in this phase showed it as the nav-specific cause.
- The confirmed production/local behavioral difference is not z-index. It is clipping: production keeps `.tl-nav { overflow: hidden; }` active on mobile, while local overrides it to `overflow: visible`.

### Phase 3 Summary

Confirmed production-only CSS difference:

```text
production /home uses a home.css missing the mobile `.tl-nav { overflow: visible; }` override.
```

Most likely root cause:

```text
The hamburger click listener probably runs, but the opened `.tl-nav__mobile-menu` is clipped by the parent `.tl-nav` because production mobile CSS keeps `overflow: hidden`.
```

Fix, when approved for implementation:

```text
Restore `overflow: visible;` on `.tl-nav` inside the `@media (max-width: 1080px)` block, then redeploy the matching CSS asset.
```

Do not implement this in Phase 3.

## Phase 3 STOP

Explicit STOP. Do not write or apply any fix. Wait for Najdi's review before any implementation.

## Phase 4 Findings

Date: 2026-08-11

Scope: read-only diagnosis. No fixes, commits, or pushes.

### Local Git Status / Diff

Current branch inside the app container:

```text
main
```

`public/css/filament/public/home.css` is clean in the local checkout.

```text
docker exec myproject-app-1 git status --short -- public/css/filament/public/home.css
# no output

docker exec myproject-app-1 git diff -- public/css/filament/public/home.css
# no output
```

Conclusion: the local override is not an uncommitted local edit. It is present in the checked-out commit.

### `dev` And `main` Committed Versions

Both `dev` and `main` contain the mobile `.tl-nav { overflow: visible; }` override.

`dev` context:

```css
@media (max-width: 1080px) {
    .tl-nav {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        min-height: var(--tl-nav-height);
        padding: 4px 14px 4px 16px;
        overflow: visible;
    }
}
```

`main` context:

```css
@media (max-width: 1080px) {
    .tl-nav {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        min-height: var(--tl-nav-height);
        padding: 4px 14px 4px 16px;
        overflow: visible;
    }
}
```

Branch refs checked:

```text
dev  40977cf8
main 5adf34c3
```

Current `HEAD`/`main`:

```text
5adf34c3753a5ac5cc6604f5b4dc0a54edf34914 2026-08-11 00:31:09 +0300 Najdi fix: restore .env.example deleted in prod setup commit, needed for CI
```

### Last `main` Commit Touching The CSS File

Last commit touching `public/css/filament/public/home.css` on `main`:

```text
94ffa8a74a60821e0523f973073f6cf29d5bd73d 2026-08-10 23:49:44 +0300 Najdi
```

Commit summary:

```text
94ffa8a7 style: apply gradient auth theme to forgot-password, verify-OTP, reset-password pages
 public/css/filament/public/home.css | 1 +
```

This is the commit that added the missing production line.

### Production Content Compared To Committed Versions

SHA256 comparison:

```text
319e8a40f2dbeb265412f6a10c7742331269ee681c6b462cf5668e5cf466fc64  production /css/filament/public/home.css
839150e6e7de3be47d421cca8212422bcae3b19fdc23cecedaa08eedccac296f  main:public/css/filament/public/home.css
839150e6e7de3be47d421cca8212422bcae3b19fdc23cecedaa08eedccac296f  dev:public/css/filament/public/home.css
```

Production does not match current `main` or `dev`.

Diff production vs `main`:

```diff
--- production home.css
+++ main home.css
@@ -2360,6 +2360,7 @@
         gap: 12px;
         min-height: var(--tl-nav-height);
         padding: 4px 14px 4px 16px;
+        overflow: visible;
     }
```

Production CSS hash matches an older local-history commit:

```text
MATCH ac80b1df435bc81065ba5286d50cb6fd039ee7d5
ac80b1df435bc81065ba5286d50cb6fd039ee7d5 2026-08-08 18:38:52 +0300 ali prod setup
```

Conclusion: production is serving `home.css` content from `ac80b1df...`, not current `main`.

### Deployment Path / Ignore Check

The file is not ignored by Git:

```text
git check-ignore -v public/css/filament/public/home.css
# no match
```

Relevant `.gitignore` public entries:

```text
/public/storage
/public/build
/public/hot
```

`public/css/filament/public/home.css` is not excluded by `.gitignore`.

Relevant `.dockerignore` entries:

```text
.git
.gitignore
.env
.env.production
.env.*
node_modules
vendor
storage/logs/*
storage/framework/cache/*
storage/framework/sessions/*
storage/framework/views/*
docker-compose.local.yml
docker-compose.prod.yml
```

`public/css/filament/public/home.css` is not excluded by `.dockerignore`.

`Dockerfile.prod` copies `public` during the frontend stage and copies the application source into the final image:

```dockerfile
FROM node:20-bookworm-slim AS frontend
COPY resources ./resources
COPY public ./public
COPY vite.config.js ./
RUN npm run build

FROM php:8.4-fpm-bookworm
COPY . .
COPY --from=frontend /app/public/build ./public/build
```

Deployment workflow on `main`:

```yaml
on:
  push:
    branches:
      - main

script: |
  set -e
  cd /root/therapist
  git fetch origin main
  git reset --hard origin/main
  docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml build app queue scheduler
  docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml up -d --force-recreate app queue scheduler nginx
  docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan config:clear
  docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan view:clear
```

Static serving note:

- `docker/nginx/production.conf` serves from `root /var/www/html/public`.
- The local checkout does not contain `docker-compose.traefik.yml`, so this phase could not fully inspect any production-only volume/mount behavior in that override file.
- Within the repo evidence available here, `public/css/filament/public/home.css` is version-controlled and included in the production Docker build context. It is not a generated Vite `public/build` asset and is not ignored.

### Final Determination

Evidence supports **deployment drift**, not "fix never merged to main."

Why:

- Local checkout is clean.
- Current `main` contains `overflow: visible;`.
- Current `dev` contains `overflow: visible;`.
- The file is version-controlled and not ignored.
- Production is serving an older file hash matching commit `ac80b1df435bc81065ba5286d50cb6fd039ee7d5` from 2026-08-08.
- The override was added later in commit `94ffa8a74a60821e0523f973073f6cf29d5bd73d` on 2026-08-10.

Implication:

```text
The mobile nav CSS fix is already in main. Production appears stale for this static CSS file, so Phase 5 should likely be a redeploy/rebuild verification path, not a fresh one-line CSS commit.
```

This may be one symptom of a broader stale-deploy problem, because production is serving at least one static file from an older commit than current `main`.

## Phase 4 STOP

Explicit STOP. Do not write or apply the CSS fix in this phase. Wait for Najdi's explicit go-ahead before Phase 5 implementation.

## Phase 5 Findings

Date: 2026-08-11

Scope: read-only diagnosis. No fixes, no commits, no pushes, no VPS SSH, no redeploy trigger.

### GitHub Actions Run History Access

GitHub Actions run history could not be retrieved from this container.

Evidence:

```text
gh path/status
gh not installed
sh: 1: gh: not found

GitHub token env present?
# no GH_TOKEN, GITHUB_TOKEN, or GITHUB_PAT present
```

Unauthenticated GitHub API checks returned `404`:

```text
GET https://api.github.com/repos/therapistsystem35-collab/therapist
HTTP/2 404

{
  "message": "Not Found",
  "documentation_url": "https://docs.github.com/rest/repos/repos#get-a-repository",
  "status": "404"
}
```

```text
GET https://api.github.com/repos/therapistsystem35-collab/therapist/actions/runs?branch=main&per_page=20
HTTP/2 404

{
  "message": "Not Found",
  "documentation_url": "https://docs.github.com/rest/actions/workflow-runs#list-workflow-runs-for-a-repository",
  "status": "404"
}
```

Remote Git access also requires credentials:

```text
git ls-remote origin main dev develop
fatal: could not read Username for 'https://github.com': No such device or address
```

Implication: per-run status and failed logs cannot be confirmed from this environment. This is likely a private-repo/API-auth limitation, not evidence that runs are absent.

### GitHub Actions Status By Commit

Because Actions run history is not accessible without GitHub authentication, run status is **unknown** for each commit in the gap.

| Commit | Expected deploy trigger? | Actions status from this phase |
|---|---:|---|
| `ac80b1df` | unknown; auto-deploy workflow was added later in local history | unavailable: GitHub API `404` |
| `478cb32f` | unknown; auto-deploy workflow was added later in local history | unavailable: GitHub API `404` |
| `819b680a` | unknown; auto-deploy workflow was added later in local history | unavailable: GitHub API `404` |
| `ce492b73` | yes, if pushed to `main` after deploy workflow existed in that resulting tree | unavailable: GitHub API `404` |
| `b9b37ebf` | yes | unavailable: GitHub API `404` |
| `e1d296de` | yes | unavailable: GitHub API `404` |
| `a3fc10b5` | yes | unavailable: GitHub API `404` |
| `e1f4d242` | yes | unavailable: GitHub API `404` |
| `06d07b23` | yes | unavailable: GitHub API `404` |
| `815c8b64` | yes | unavailable: GitHub API `404` |
| `43271e6e` | yes | unavailable: GitHub API `404` |
| `5adf34c3` | yes | unavailable: GitHub API `404` |

No failure logs were available for the same reason. This phase could not determine whether runs failed, succeeded, were cancelled, or never triggered.

### Local Tracking Ref State

Local refs show `main` and `origin/main` both at `5adf34c3`:

```text
main        5adf34c3 2026-08-11 00:31:09 +0300 fix: restore .env.example deleted in prod setup commit, needed for CI
origin/main 5adf34c3 2026-08-11 00:31:09 +0300 fix: restore .env.example deleted in prod setup commit, needed for CI
```

`git branch -vv`:

```text
* main 5adf34c3 [origin/main] fix: restore .env.example deleted in prod setup commit, needed for CI
```

This supports the local view that `5adf34c3` is the current tracked `main`, but live remote confirmation requires GitHub credentials.

### Full Commit List In The Gap

All commits reachable in the `ac80b1df^..5adf34c3` range:

```text
4af21b5f 4af21b5fee6f12a9265dde34f9668030a1f03c8f | 2026-08-08 16:57:08 +0300 | najdihussein2025 | Remove Fly.io deployment configuration and associated Docker files for LogBull and TheraLink, streamlining the project structure by eliminating unused resources and configurations.
81e31577 81e3157739ba040f39be5504de1bba45d53913f2 | 2026-08-08 17:56:25 +0300 | najdihussein2025 | comments
ac80b1df ac80b1df435bc81065ba5286d50cb6fd039ee7d5 | 2026-08-08 18:38:52 +0300 | ali | prod setup
478cb32f 478cb32f6cef24ffe0330cb0cfcff8147af1186b | 2026-08-08 18:41:51 +0300 | ali | Merge branch 'dev' of https://github.com/therapistsystem35-collab/therapist into dev
942223b2 942223b2acba0b17fbf8f5ebf894cf846d4b1cf8 | 2026-08-08 23:23:58 +0300 | najdihussein2025 | add env_file to app/queue/scheduler services
819b680a 819b680abff3650817c5fdba132a8cf04ad117a6 | 2026-08-08 20:32:23 +0000 | Najdi | prod: remove nginx port 80 binding, Traefik handles routing
ca4e534e ca4e534e81c6f622f3ddc08cd480f3d8a05e4297 | 2026-08-08 23:42:23 +0300 | Najdi | add GitHub Actions auto-deploy to VPS on push to main
e2c36239 e2c362395bdd9e6b53271fc861b7bda87c355b64 | 2026-08-08 23:56:39 +0300 | Najdi | done
ce492b73 ce492b738dae61bc49f7beb61899c1117e5f908b | 2026-08-08 23:56:58 +0300 | Najdi | Merge branch 'dev'
d78edc34 d78edc34133861be84dc1e87c08ad8d0ee0329d0 | 2026-08-09 00:42:37 +0300 | Najdi | fix: therapist phone field sync bug (Lebanon +961 validation)
b9b37ebf b9b37ebfe31cb851691f44d04c651669961ccf1e | 2026-08-09 00:44:49 +0300 | Najdi | Merge branch 'dev'
e1d296de e1d296de5220f6bceec5b99d35cd5a8c86a8c7e9 | 2026-08-09 00:57:18 +0300 | Najdi | fix: decode base64 SSH key to avoid copy-paste corruption in CI
a3fc10b5 a3fc10b54017e676f982b692e0de55b7d1f6500e | 2026-08-09 00:59:26 +0300 | Najdi | fix: pass decoded SSH key as step output instead of file path
e1f4d242 e1f4d24276a5d75157e9da8a06e714951666743b | 2026-08-09 01:16:39 +0300 | Najdi | fix: write decoded SSH key to workspace file instead of output var
06d07b23 06d07b23775daa5270b37401c6d705d4216f88e3 | 2026-08-09 01:22:18 +0300 | Najdi | simplify: use raw SSH key directly, no base64 encoding
16eb775c 16eb775cd9dd020ad17979a22e1167c0612b9891 | 2026-08-10 23:21:45 +0300 | Najdi | fix: finalize document deletion storage accounting
815c8b64 815c8b64977a16bee8f900892d135393f3445bf1 | 2026-08-10 23:22:22 +0300 | Najdi | Merge branch 'dev'
94ffa8a7 94ffa8a74a60821e0523f973073f6cf29d5bd73d | 2026-08-10 23:49:44 +0300 | Najdi | style: apply gradient auth theme to forgot-password, verify-OTP, reset-password pages
40977cf8 40977cf82bf1427ce2c7086684b88e2bc36cc7f5 | 2026-08-10 23:49:44 +0300 | Najdi | docs: add storage/R2 reconciliation and related audit findings
43271e6e 43271e6ef3acda225f576c965576050c27664f7c | 2026-08-10 23:50:20 +0300 | Najdi | Merge branch 'dev'
5adf34c3 5adf34c3753a5ac5cc6604f5b4dc0a54edf34914 | 2026-08-11 00:31:09 +0300 | Najdi | fix: restore .env.example deleted in prod setup commit, needed for CI
```

First-parent commits in the same range, which are the likely direct `main` push/merge tips:

```text
ac80b1df 2026-08-08 18:38:52 +0300 ali    prod setup
478cb32f 2026-08-08 18:41:51 +0300 ali    Merge branch 'dev' of https://github.com/therapistsystem35-collab/therapist into dev
819b680a 2026-08-08 20:32:23 +0000 Najdi  prod: remove nginx port 80 binding, Traefik handles routing
ce492b73 2026-08-08 23:56:58 +0300 Najdi  Merge branch 'dev'
b9b37ebf 2026-08-09 00:44:49 +0300 Najdi  Merge branch 'dev'
e1d296de 2026-08-09 00:57:18 +0300 Najdi  fix: decode base64 SSH key to avoid copy-paste corruption in CI
a3fc10b5 2026-08-09 00:59:26 +0300 Najdi  fix: pass decoded SSH key as step output instead of file path
e1f4d242 2026-08-09 01:16:39 +0300 Najdi  fix: write decoded SSH key to workspace file instead of output var
06d07b23 2026-08-09 01:22:18 +0300 Najdi  simplify: use raw SSH key directly, no base64 encoding
815c8b64 2026-08-10 23:22:22 +0300 Najdi  Merge branch 'dev'
43271e6e 2026-08-10 23:50:20 +0300 Najdi  Merge branch 'dev'
5adf34c3 2026-08-11 00:31:09 +0300 Najdi  fix: restore .env.example deleted in prod setup commit, needed for CI
```

Commits in the gap touching `public/css/filament/public/home.css`:

```text
ac80b1df 2026-08-08 18:38:52 +0300 ali    prod setup
94ffa8a7 2026-08-10 23:49:44 +0300 Najdi  style: apply gradient auth theme to forgot-password, verify-OTP, reset-password pages
```

`94ffa8a7` modified `public/css/filament/public/home.css` and is the commit that added the mobile `overflow: visible;` line found missing in production.

### Workflow File Change History

Workflow commits in this window:

```text
ca4e534e ca4e534e81c6f622f3ddc08cd480f3d8a05e4297 | 2026-08-08 23:42:23 +0300 | Najdi | add GitHub Actions auto-deploy to VPS on push to main
e1d296de e1d296de5220f6bceec5b99d35cd5a8c86a8c7e9 | 2026-08-09 00:57:18 +0300 | Najdi | fix: decode base64 SSH key to avoid copy-paste corruption in CI
a3fc10b5 a3fc10b54017e676f982b692e0de55b7d1f6500e | 2026-08-09 00:59:26 +0300 | Najdi | fix: pass decoded SSH key as step output instead of file path
e1f4d242 e1f4d24276a5d75157e9da8a06e714951666743b | 2026-08-09 01:16:39 +0300 | Najdi | fix: write decoded SSH key to workspace file instead of output var
06d07b23 06d07b23775daa5270b37401c6d705d4216f88e3 | 2026-08-09 01:22:18 +0300 | Najdi | simplify: use raw SSH key directly, no base64 encoding
```

Current deploy workflow:

```yaml
name: Deploy to VPS

on:
  push:
    branches:
      - main

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - name: Deploy over SSH
        uses: appleboy/ssh-action@v1.0.3
        with:
          host: ${{ secrets.VPS_HOST }}
          username: ${{ secrets.VPS_USER }}
          key: ${{ secrets.VPS_SSH_KEY }}
          script: |
            set -e
            cd /root/therapist
            git fetch origin main
            git reset --hard origin/main
            docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml build app queue scheduler
            docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml up -d --force-recreate app queue scheduler nginx
            docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan config:clear
            docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan view:clear
```

Local evidence: the workflow trigger is still `push` to `main`, so commits after the workflow was added should have triggered deploy runs if GitHub Actions is enabled and the push event occurred normally.

### `docker-compose.traefik.yml` Tracking Status

`docker-compose.traefik.yml` is referenced by the deploy workflow:

```text
.github/workflows/deploy.yml:23: docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml build app queue scheduler
.github/workflows/deploy.yml:24: docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml up -d --force-recreate app queue scheduler nginx
```

But locally:

```text
git ls-files --stage -- docker-compose.traefik.yml
# no output

git check-ignore -v docker-compose.traefik.yml
not ignored

ls -la docker-compose.traefik.yml
missing locally

git log --all --oneline -- docker-compose.traefik.yml
# no output
```

Conclusion:

```text
docker-compose.traefik.yml is not tracked, not ignored, has no local Git history, and is missing from this checkout.
```

This is a separate deploy-risk finding. The deploy script requires that file on the VPS. Because `git reset --hard origin/main` does not delete untracked files, a VPS-local untracked `docker-compose.traefik.yml` could still make the deploy work. If that file is absent, renamed, or invalid on the VPS, the deploy step would fail. This cannot be confirmed without GitHub Actions logs or VPS SSH.

### Clear Determination

From this environment, the evidence does **not** allow a definitive choice between:

- failing deploy job,
- job never triggered,
- deploy job succeeded but VPS/container state did not update.

Reason: GitHub Actions run history/logs are inaccessible due missing authentication, and VPS SSH is intentionally blocked.

Best-supported statement:

```text
This is now a GitHub Actions/VPS-state problem that requires authenticated GitHub Actions access and likely Najdi's VPS SSH verification.
```

Local evidence points away from a repo-content gap:

- `main` and local `origin/main` are at `5adf34c3`.
- The deploy workflow currently triggers on `push` to `main`.
- Production static CSS is still from `ac80b1df`, older than the workflow-add/fix commits.
- `docker-compose.traefik.yml` is required by deploy but is not tracked locally, so deployment may depend on an untracked VPS-only file.

Most likely categories to verify next, outside this read-only phase:

```text
1. GitHub Actions run history: did deploy.yml run for 06d07b23, 43271e6e, and 5adf34c3?
2. If runs failed: inspect Deploy over SSH logs, especially SSH credential errors or docker compose errors involving docker-compose.traefik.yml.
3. If runs succeeded: SSH to VPS and verify /root/therapist HEAD, presence/content of docker-compose.traefik.yml, Docker image build time/ID, and running container filesystem hash for public/css/filament/public/home.css.
```

### Phase 5 Result

Status classification from available evidence:

```text
(c) something only diagnosable via authenticated GitHub Actions access and/or VPS SSH access.
```

This phase cannot honestly claim "failed CI job" or "job never triggered" because the run records were not accessible.

## Phase 5 STOP

Explicit STOP. Do not write or apply any fix, do not trigger a redeploy, and do not SSH anywhere. Wait for Najdi's review.
