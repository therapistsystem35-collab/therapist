# 404 Page Redesign Recon

Date: 2026-11-15
Scope: Phase 1 read-only recon for the interactive, role-aware 404 page. No code changed.

## Summary

- Every visitor (guest, patient, therapist, admin) gets the same `resources/views/errors/404.blade.php`. No panel-specific 404 exists, and there are no render callbacks in `bootstrap/app.php`.
- A URL that matches no route renders **without session or auth**. This is because there is no `Route::fallback`, and Filament has no catch-all routes, so `/physio-dashboard/xyz` falls through too. A role-aware 404 is impossible today for the most common 404 case. The fix proposed below is a GET fallback route with a reduced middleware stack. (Decision A)
- Alpine.js is **not loaded** on any non-Filament page. The project has no standalone Alpine file and no `alpinejs` npm dependency. (Decision B)
- The 404 shares `errors/layout.blade.php` and `public/css/errors.css` with every other error page. The plan gives the 404 its own standalone view and stylesheet, so the shared layout and the other error pages stay byte-for-byte unchanged.

## 1. Where the 404 is rendered

- The view is resolved by Laravel's default `Handler::getHttpExceptionView()`: `errors::404`, then `errors::4xx`. That resolves to `resources/views/errors/404.blade.php`.
- `bootstrap/app.php:68-82` `withExceptions` has two callbacks:
  - `report` forwards to `UncaughtExceptionReporter`. That class skips `NotFoundHttpException` at `app/Core/ExceptionHandling/UncaughtExceptionReporter.php:48`.
  - `respond` applies `PreventSensitiveResponseCaching`.
- No `render`/`renderable` callbacks exist, and there is no `app/Exceptions/` directory.
- No panel provider overrides error pages. `vendor/filament/filament/routes/web.php` registers explicit page routes only. Its `->fallback()` calls are tenancy-only, and tenancy is not enabled.
- 404 sources:
  - **Unmatched URLs.** Only global middleware runs (`ApplySecurityHeaders`), plus the exception `respond` callback. No session, no `auth()->user()`, and no CSP header.
  - **Explicit aborts inside matched routes.** For example `abort(404)` in `app/Filament/Patient/Pages/CaseDetail.php:55`, `app/Filament/Admin/Pages/ExerciseDetails.php:100`, and `ActivateAccountController.php:64`. These run inside the panel or web middleware, so session and auth are available. The exception is rendered inside the pipeline.
- `BlockDuringMaintenance.php:38` separately renders `errors.maintenance`.

## 2. Current styling

- `404.blade.php` has 18 lines. It extends `errors.layout` and sets:
  - `iconTone` to `error-card__icon-wrap--info`
  - a sad-face SVG (circle, two eye dots, arc mouth)
  - code `404`, the heading "Page Not Found" and one message
  - a single `url('/login')` button
- `errors/layout.blade.php` has 29 lines and is static HTML:
  - `@include('partials.favicon')`
  - `<link rel="stylesheet" href="{{ asset('css/errors.css') }}?v=...">`
  - body class `theralink-error-body`, then `.error-page > .error-card`
  - no `@vite`, no Tailwind, no Alpine, no Livewire, no logo
- `public/css/errors.css` has 177 lines of plain CSS and is not in the Vite build. Vite inputs are only the panel CSS and JS (`vite.config.js:10-16`).
  - Font: Manrope via `@import url('/css/filament/shared/manrope.css')`.
  - Background gradient `#EBF5EE` to `#E6F0F7`. Primary button `#1A6B9E` / `#155A7F`.
- 404-only CSS: none that would become dead.
  - `.error-card__icon-wrap--info` (`errors.css:84-87`) is the layout's default `iconTone` (`layout.blade.php:13`), so it stays.
  - The sad-face SVG lives only in `404.blade.php` and goes away with the rewrite.

## 3. Auth, session and role detection

- Guard: only `web` (session), and the model is `App\Domains\Users\Models\User`. Role is the `role` column cast to `UserRole` (Admin, Therapist, Patient). Spatie is not used.
- The panels are `admin` (`/admin-dashboard`, default), `physio` (`/physio-dashboard`), `patient` (`/patient-dashboard`) and `public` (no auth). `User::canAccessPanel()` (`User.php:166-175`) requires the matching role and `is_active`. For physio it uses `isPhysioTherapist()`.
- **The existing helper to reuse is `LoginResponse::redirectPathForUser(?User)`** (`app/Core/Auth/Responses/LoginResponse.php:35-58`). It returns:
  - `/admin-dashboard`, `/physio-dashboard` or `/patient-dashboard` by role
  - `/physio-dashboard/subscription` for a locked-out therapist
  - `null` for an inactive or unknown user

  It is already used by `bootstrap/app.php:34-38` (`redirectUsersTo`), the Fortify login response, `FilamentRedirectToLogin` and `RedirectAuthenticatedUsersByRole`. A `null` result maps to the guest version.
- The view composer at `AppServiceProvider.php:323-327` already gives every view `$cspNonce`, including error views.

### Decision A: getting session and auth onto unmatched-URL 404s

Recommended: add a `Route::fallback` in `routes/web.php`, pointed at a small invokable controller that throws `NotFoundHttpException`. Laravel always matches the fallback last and registers it for GET/HEAD only. POST to an unknown URL keeps today's sessionless behavior, and the page falls back to the guest version.

The web group then runs on unknown GETs. I checked each web-appended middleware:

| Middleware | Effect on an unknown GET | Proposal |
|---|---|---|
| ForceHttpsUrls, AssignCspNonce, PreventSensitiveResponseCaching | Headers or URL scheme only | keep |
| ApplyContentSecurityPolicy | Adds CSP (report-only by default, `config/csp.php:22`). `script-src` has a nonce and `'unsafe-eval'`, and there is no `'unsafe-inline'`. `script-src-attr 'none'` | keep. Scripts must be external files or carry the nonce, and the page must not use inline `on*=` handlers |
| RejectSoftDeletedAuthenticatedUser | Logged-in: one read. Trashed user: logout plus redirect to `/login` instead of 404 | exclude via `withoutMiddleware`. The resolver treats a missing or trashed user as a guest |
| BlockDuringMaintenance | During maintenance, an unknown URL would become 503 instead of 404 | exclude, to keep today's 404 behavior |
| RejectExpiredTherapistSubscription | A locked-out therapist would be redirected to the subscription page instead of 404 | exclude. Status must stay 404, and `redirectPathForUser` already points them at the subscription page |
| RecordUserLastSeen | Logged-in: may write `last_seen_at` and activity rows on every 404 | exclude, so a 404 never writes to the DB |

- These tests still pass with a fallback:
  - `ApplySecurityHeadersTest.php:79-81` asserts only status and `Referrer-Policy`.
  - `MaintenanceModeAccessTest.php:233-241` and `AutoGraceLifecycleTest.php:162-175` filter route lists by patterns that the `{fallbackPlaceholder}` URI does not match.
- Alternative: no fallback, and only explicit aborts inside panels get the role-aware version. Unknown URLs would always show the guest page even when the user is logged in, which defeats items 6, 8 and 9 of the brief for the most common case.

## 4. Other error views and the shared layout

- 401, 402, 403, 404, 419, 429, 500, 503 and `maintenance` all `@extends('errors.layout')` and share `errors.css`.
- 403, 419, 500 and `maintenance` already branch on `@auth`. The 403 uses `LoginResponse::redirectPathForUser` for its dashboard link.
- **Plan:** the new 404 becomes a standalone document with its own stylesheet and no longer extends `errors.layout`. `layout.blade.php`, `errors.css` and the other eight views do not change, so I don't need your sign-off on changing shared files.

## 5. Existing tests

- `tests/Feature/Errors/ErrorPagesTest.php:36-49`: a dataset that renders `errors.401` to `errors.503` and asserts each contains `css/errors.css`. This is the only 404 view test, and it has no text assertions. **The 404 row will need to change** to assert the new stylesheet, because the 404 will no longer load `errors.css`.
- `UncaughtExceptionReporterTest.php:48-56` checks that a 404 is not reported. Unaffected.
- `ApplySecurityHeadersTest.php:79-81` checks unknown URLs for `assertNotFound` and the header. Unaffected (see Decision A).
- Many status-only `assertNotFound` / `assertStatus(404)` checks: blog, exercise share, appointment links, Filament physio and admin pages. All unaffected because the status stays 404.
- `tests/Browser/CrossPanel/CrossPanelContractsTest.php:182-214` asserts `DontSee` on content only. Unaffected. The Browser suite is excluded from the full-suite run.

## 6. Logo and brand colors

- Logo files: `public/Images/Logo-dashboards.svg`, `.webp` and `.png`. Panels use the `.webp`. `brand-mark.blade.php` and the public footer use the `.svg`. **I'll use the `.svg`.**
- Brand hexes `#4eae92`, `#2080be` and `#0a304f` exist only as local CSS custom properties:
  - `public/css/filament/Physio/theme-tokens.css:22-23`
  - `resources/views/filament/physio/theme-bootstrap.blade.php:15-17`
  - `public/css/filament/Patient/laralcn-sidebar.css:14-15`
  - `resources/views/appointment-links/show.blade.php:67-74`
  - `public/css/filament/Admin/Pages/whatsapp-reminders.css:6-8`

  The project has no global token file and no Tailwind config. The new 404 stylesheet will declare its own `--nf-green`, `--nf-blue` and `--nf-navy`, following the `appointment-links` pattern.
- Contrast check against white, for WCAG AA:

  | Color | Contrast | Verdict | Use for |
  |---|---|---|---|
  | navy `#0a304f` | about 13.6:1 | passes everything | text, primary button background |
  | blue `#2080be` | about 4.3:1 | fails for normal text, passes for large or bold text and UI parts | focus rings, icons, outlines, large text only |
  | green `#4eae92` | about 2.7:1 | fails for text | decoration only (illustration, countdown ring), never text |

## 7. Candidate routes for quick links and "did you mean"

- No app code enumerates routes today. `PanelNavigationSearchIndexBuilder` walks `Filament::getNavigation()`, but that runs against the current or default panel, nothing calls it, and building navigation outside a panel request is fragile.
- **Proposed safest source:** the Filament page and resource classes of the user's own panel only, not the raw route table.
  1. Resolve the panel from the role. Use `Filament::getPanel('admin' | 'physio' | 'patient')`, and only when `$user->canAccessPanel($panel)` is true.
  2. Pages: `$panel->getPages()`. Keep a page only when:
     - `canAccess()` is true
     - `shouldRegisterNavigation()` is true, which drops detail pages that need parameters
     - for pages using `LocksBehindPlanFeature`, the feature is not plan-locked (`PhysioFeatureLock`)
     - `getUrl(panel:)` resolves without throwing, which rules out required parameters
  3. Resources: `$panel->getResources()`. Keep the index page only, and only when `canViewAny()` / `canAccess()` is true.
  4. Use the navigation label and URL. Sort by navigation sort.
- This mirrors what the user can already see in their own sidebar, so it can't disclose a URL they can't open. Other panels are never consulted, and guests never trigger the resolver.
- Similarity: normalize both paths (lowercase, trim slashes, drop the panel prefix), then use PHP `similar_text` percentage. Fall back to Levenshtein ratio for short paths. Show the single best match at or above `suggestion_threshold`.
- Quick links: the first `max_quick_links` (3) entries.
- Escaping: the requested path is shown only through Blade `{{ }}` and truncated. It is never passed to `{!! !!}` or written into an Alpine expression.

### Decision B: where Alpine comes from

The brief says Alpine and CSS only, but the error pages have no Alpine source.

- **Recommended:** vendor Alpine 3.x (`cdn.min.js`, pinned version) into `public/js/vendor/alpine.min.js` and register it in `config/vendor-assets.php` (the existing pattern for chart.js and survey.js). Load it only on the 404, `defer`, from `'self'`. The page component goes in `public/js/errors-404.js` and registers via `alpine:init`. CSP already allows `'unsafe-eval'`, so the standard build works.
- **Alternative:** plain vanilla JS, the way the public pages do it (`public-home.js` deliberately avoids Alpine). No new vendor file, slightly more code.

## Resilience (item 13)

- All context building sits in one `try`/`catch (\Throwable)` in a view composer for `errors.404`. Any failure yields the guest context: login button, no links, no suggestion.
- The view reads only precomputed scalars, so it never calls `auth()` or the DB itself.

## Proposed Phase 2 file list

| Action | File | Purpose |
|---|---|---|
| Create | `config/not_found_page.php` | `stretch_seconds` (20), `suggestion_threshold` (similarity percent, 60), `max_suggestions` (1), `max_quick_links` (3). Code defaults only, no `env()` |
| Create | `app/Http/Controllers/NotFoundFallbackController.php` | Invokable. Throws `NotFoundHttpException` so the standard handler renders `errors.404` with status 404 |
| Create | `app/Core/ErrorPages/NotFoundPageContext.php` | Resolves guest or user, home URL via `LoginResponse::redirectPathForUser`, quick links and suggestion. Never throws |
| Create | `app/Core/ErrorPages/PanelRouteCandidates.php` | Builds the authorized page and resource list for the user's own panel (section 7) |
| Create | `public/css/errors-404.css` | Standalone styles: palette tokens, entrance and hover motion, `prefers-reduced-motion` off-switch, responsive layout |
| Create | `public/js/errors-404.js` | Alpine component: spine lean on pointer move, vertebra settle, stretch countdown with `aria-live="polite"`, history-aware "Go back" |
| Create | `public/js/vendor/alpine.min.js` | Only if Decision B is the recommended option |
| Create | `tests/Feature/Errors/NotFoundPageTest.php` | Items 15 to 18: guest, role dashboards, suggestion and authorization, escaping |
| Modify | `resources/views/errors/404.blade.php` | Full rewrite as a standalone page. Removes the sad-face SVG and the `errors.layout` dependency |
| Modify | `routes/web.php` | `Route::fallback(NotFoundFallbackController::class)->withoutMiddleware([...])`, per Decision A |
| Modify | `app/Providers/AppServiceProvider.php` | Register the `errors.404` view composer |
| Modify | `config/vendor-assets.php` | Alpine entry, only for the recommended Decision B |
| Modify | `tests/Feature/Errors/ErrorPagesTest.php` | 404 dataset row asserts `css/errors-404.css` instead of `css/errors.css` |
| Unchanged | `errors/layout.blade.php`, `errors.css`, the other 8 error views | No visual change to other error pages |
| Delete | none | Dead code (sad-face SVG) leaves with the 404 rewrite. `.error-card__icon-wrap--info` is still the layout default |

## Verification plan

- Run everything inside the app container.
- Targeted run while building: `php artisan test tests/Feature/Errors`.
- Final run, twice in a row: `php artisan test --parallel --exclude-testsuite=Browser`. Report both counts.
- No migrations, no DB data, no VPS.
