# Task CSP Violations Recon - 2026-08-02

Phase: 1 read-only recon. Application code was not changed.

## Scope

- `font-src` violation on `/physio-dashboard/appointments` with `blocked_uri: data`.
- `script-src-elem` violation on `/admin-dashboard/copilot-usage` with `blocked_uri: inline`.
- Check whether a CSP nonce mechanism already exists.

## CSP Definition Today

The CSP header is custom application middleware, not `spatie/laravel-csp`.

Primary files:

- `app/Http/Middleware/ApplyContentSecurityPolicy.php`
- `app/Http/Middleware/AssignCspNonce.php`
- `config/csp.php`
- `bootstrap/app.php`
- Filament panel providers:
  - `app/Providers/Filament/AdminPanelProvider.php`
  - `app/Providers/Filament/PhysioPanelProvider.php`
  - `app/Providers/Filament/PatientPanelProvider.php`
  - `app/Providers/Filament/PublicPanelProvider.php`

`ApplyContentSecurityPolicy::buildPolicy()` currently emits these directives:

```text
default-src 'self'
script-src 'self' 'nonce-{per-request-nonce}' https://challenges.cloudflare.com 'unsafe-eval' [local-only Vite origin]
style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline' https://fonts.bunny.net
font-src 'self' https://cdn.jsdelivr.net https://fonts.bunny.net
img-src 'self' data: blob: https://ui-avatars.com https://flagcdn.com [configured R2 hosts]
connect-src 'self' https://challenges.cloudflare.com [local-only Vite origin + ws origin]
frame-src https://challenges.cloudflare.com
frame-ancestors 'self'
script-src-attr 'none'
report-uri /csp-violation-report
```

Important details:

- The middleware sends `Content-Security-Policy-Report-Only` by default, controlled by `config('csp.report_only')` / `CSP_REPORT_ONLY`.
- There is no explicit `script-src-elem` directive today. Browser reports for blocked `<script>` elements may be labeled `script-src-elem` while falling back to the `script-src` directive.
- `font-src` does not currently include `data:`.

## Nonce Infrastructure

A nonce mechanism already exists.

- `AssignCspNonce` calls `Vite::useCspNonce()` per request and shares it as `$cspNonce`.
- `ApplyContentSecurityPolicy` reads `Vite::cspNonce()` and includes `'nonce-{per-request-nonce}'` in `script-src`.
- `AppServiceProvider` has a global view composer that supplies `$cspNonce` if it is missing.
- `components.csp-bootstrap` renders `<meta name="csp-nonce" ...>` and a nonced bootstrap script for panel pages.
- Filament panel providers register `AssignCspNonce` before `ApplyContentSecurityPolicy`.
- Multiple Blade files already use `nonce="{{ $cspNonce }}"`, including Filament vendor overrides, physio scripts, admin analytics, public pages, and `resources/views/filament/admin/pages/copilot-usage.blade.php` line 271.

Conclusion: Phase 2 can extend existing nonce infrastructure; it does not need to introduce a new nonce system.

## `/physio-dashboard/appointments` Font `data:` Source

The appointments page loads FullCalendar through Vite:

- `resources/views/filament/physio/pages/appointments.blade.php:3`
- `resources/js/filament/appointments-calendar.js:1-4`
- built asset from `public/build/manifest.json`: `public/build/assets/appointments-calendar-DhT99c7g.js`

The built appointments bundle contains FullCalendar's embedded `fcicons` font:

```text
@font-face{font-family:fcicons;font-style:normal;font-weight:400;src:url("data:application/x-font-ttf;charset=utf-8;base64,<base64>
```

Source package locations:

- `node_modules/@fullcalendar/core/internal-common.js`
- `node_modules/@fullcalendar/core/index.global.js`

This matches the LogBull `font-src` / `blocked_uri: data` report. FullCalendar injects its CSS into a `<style data-fullcalendar>` tag and includes a base64 `data:application/x-font-ttf` URL for the `fcicons` webfont. The app's existing nonce bootstrap is visible in the bundle as FullCalendar reads `meta[name="csp-nonce"]` / `script[nonce]` for the injected style tag, but the font load is still governed by `font-src`.

Other checked items:

- `public/css/filament/Physio/Pages/appointments.css`: no `@font-face` / `data:font` source found.
- `public/css/filament/Physio/Pages/appointments-fullcalendar.css`: contains `data:image/svg+xml` masks, not data fonts.
- `resources/views/components/physio/icon.blade.php`: uses Heroicon SVG components, not an icon webfont.
- Tabler Icons webfont exists but is restricted to `physio-dashboard/patients*` via `PhysioPanelProvider`, not `/physio-dashboard/appointments`.

## `/admin-dashboard/copilot-usage` Inline Script Source

The page class is:

- `app/Filament/Admin/Pages/CopilotUsage.php`
- view: `resources/views/filament/admin/pages/copilot-usage.blade.php`

The Copilot Usage page has charts:

- `<canvas id="copilot-usage-turns-chart">`
- `<canvas id="copilot-usage-tokens-chart">`
- `<canvas id="copilot-usage-therapists-chart">`
- `resources/views/components/chart-js-script.blade.php` loads self-hosted Chart.js with `nonce="{{ $cspNonce }}"`.

Inline script tags in the page:

- `resources/views/filament/admin/pages/copilot-usage.blade.php:252-258`
  - `<script type="application/json" id="copilot-usage-detail-rows">`
  - no nonce
- `resources/views/filament/admin/pages/copilot-usage.blade.php:260-266`
  - `<script type="application/json" id="copilot-usage-chart-payload">`
  - no nonce
- `resources/views/filament/admin/pages/copilot-usage.blade.php:270-467`
  - `@script`
  - `<script nonce="{{ $cspNonce }}">`
  - chart rendering/bootstrap logic

Most likely violation source:

- The two JSON payload script tags at lines 252 and 260 are inline `<script>` elements without a nonce.
- The executable chart bootstrap block already uses `nonce="{{ $cspNonce }}"`, so it is not the likely source unless rendered without `$cspNonce`, which the middleware/view composer should prevent.

Notes:

- This is a Chart.js pattern page.
- No Alpine inline handler appears to be the specific `script-src-elem` cause; Alpine `x-data`, `x-effect`, and `x-on` attributes are not `<script>` elements and would relate to `script-src-attr` / framework eval behavior, not the reported inline script element.
- Because the policy has no explicit `script-src-elem`, the browser report naming likely reflects a script element check against the fallback `script-src` directive.

## Phase 2 Candidate Fixes To Confirm

- `font-src`: add `data:` to `font-src` in `ApplyContentSecurityPolicy::fontSrc()`.
- `script-src-elem`: use the existing nonce infrastructure on the Copilot Usage JSON `<script type="application/json">` payload tags, or refactor payload delivery if preferred.
- Do not add `'unsafe-inline'` to script directives.

## Phase 1 Stop Point

Per request, this recon stops here. No application code changes were made.
