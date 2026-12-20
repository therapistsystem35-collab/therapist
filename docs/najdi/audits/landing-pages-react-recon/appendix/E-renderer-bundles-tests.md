## Recon: public site, BRANCH (work/from-play) vs PROD (main)

Roots: BRANCH = /home/user/myproject. PROD = /tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main. Read-only. Nothing was run and no git commands were issued. Confidence is high for file/line facts. Items marked "observation" are my reading, not verified at runtime.

---

### 1. Rendering on BRANCH

**Flow**
- `/home/user/myproject/app/Core/Render/SitePage.php:44-47` is `make()`. `render()` at lines 53-74 does the following. It caches only when `$cache && 200 && GET && no user` (line 57). It calls `IRenderer::page()` (line 63), catches only `RendererUnavailableException` (lines 64-66), and stores the result (lines 68-70). It then calls `document()` (lines 80-104).
- `IRenderer` binds to `HttpRenderer` unless `config('renderer.fake')` (`/home/user/myproject/app/Providers/AppServiceProvider.php:74-80`). The fake is the default under `APP_ENV=testing` (`/home/user/myproject/config/renderer.php:25`).
- Locale comes from `app()->getLocale()` (`SitePage.php:106-109`).

**Transport**
- Plain HTTP JSON POST to `RENDERER_URL`, default `http://renderer:3100` (`config/renderer.php:20`; `app/Core/Render/Services/HttpRenderer.php:187`). Header is `X-Renderer-Token` (`HttpRenderer.php:128`; checked with timingSafeEqual in `resources/js/renderer/server.ts:47-56, 87`). No unix socket.
- The renderer listens on 0.0.0.0:3100 (`resources/js/renderer/config.ts:29-30`). Compose uses `expose` only.
- Routes (`server.ts:161-184`): POST /page, /mail, /pdf; GET /health (no token); GET /fixture/... only when fixtures are on (`config.ts:42`, off in production unless RENDERER_FIXTURES=1).
- Body envelope is {template, props, locale, dir} (`server.ts:17-22`). Max body 5 MB (`config.ts:34`).
- Pages use `renderToString` only (`resources/js/renderer/render/templates.ts:25-27, 38-42`). Chromium is used only for /pdf (`server.ts:116-117`). `/health`.browser is the PDF engine status (`server.ts:165`).

**Timeouts and retries**
- Laravel (`config/renderer.php:28-34`): connect 2 s, page 6 s, mail 6 s, pdf 35 s, health 2 s.
- Node (`config.ts:35-39`): page 5 s, mail 5 s, pdf 30 s. A timeout returns 504 (`server.ts:122-123`).
- Node's `withTimeout` uses Promise.race (`resources/js/renderer/render/limit.ts:44-52`). Page rendering is synchronous, so a slow render finishes before the timer fires and cannot be interrupted (observation).
- Retries: 2 extra attempts (3 total), 200 ms sleep, only on ConnectionException or 5xx (`config/renderer.php:37-40`; `HttpRenderer.php:129-134, 176-183`). A Node 504 is a 5xx, so it is retried.
- Error mapping (`HttpRenderer.php:153-174`): 422 becomes RendererValidationException. Other 4xx becomes RendererException. 5xx and connection failure become RendererUnavailableException.

**Circuit breaker**
- `HttpRenderer.php:31-40` and `app/Core/Support/CircuitBreaker.php:40-101`. The breaker is named 'renderer' and is shared by page, mail and pdf. It opens after 5 counted failures for 30 s. Max 8 calls in flight (`config/renderer.php:42-47`). State lives in the Laravel cache. A refusal throws RendererUnavailableException.

**When the renderer is down**
- The fallback is SitePage catching only RendererUnavailableException (`SitePage.php:64-66`). `$rendered` becomes null, so the document has `ssr: false` (`SitePage.php:99`), an empty `#root`, and no head (`SitePage.php:101-102`). `resources/js/site/entry-client.tsx:63-66` then runs `createRoot(root).render(tree)`. The response is not cached (`SitePage.php:68`). Test: `/home/user/myproject/tests/Feature/Core/Render/SitePageTest.php:105-120`. Confirmed.
- Unavailable includes: connection error, 5xx, open circuit, busy (inflight over max), and an empty RENDERER_TOKEN (`HttpRenderer.php:121-123`).
- Gap 1 (observation): the fallback has no server-rendered `<title>`, meta or JSON-LD. Those appear only after React hoists them on the client.
- Gap 2: a renderer 422, 404 or other 4xx is NOT caught by SitePage. It propagates to Laravel. ErrorPageResponder then serves the prerendered errors/500.html or the 500 page (`/home/user/myproject/app/Http/Errors/ErrorPageResponder.php:67-70`). So a props-schema mismatch shows a 500 page, not a client render.
- /up does not fail. `/home/user/myproject/app/Core/Health/Listeners/CheckRendererHealth.php:12-47` logs to system_errors at most every 300 s (`config/renderer.php:53-54`).

**SitePageCache** (`/home/user/myproject/app/Core/Render/SitePageCache.php`)
- Store: default cache (`config/cache.php:18`, env CACHE_STORE, default redis). PROD compose sets CACHE_STORE=redis and REDIS_CACHE_DB=1.
- Key: `site:{page}:v{version}:{locale}:{sha1(url)}:{deploy}` (lines 68-73). Deploy id = first 12 chars of md5(public/build/manifest.json), else 'dev' (lines 80-88).
- Stored value: head and body only (lines 46-53). Nonce, CSRF, bootstrap JSON, lang and dir are filled per request (`SitePage.php:22-23`).
- TTL: `renderer.site_cache_ttl`, default 3600 (`config/renderer.php:51`; line 51 of SitePageCache).
- Invalidation: `forget($page)` bumps the version key (lines 56-61). `forgetUrl` is at lines 63-66.
- Blog: `/home/user/myproject/app/Providers/BlogServiceProvider.php:16-39`. Saving or deleting BlogPost, BlogCategory or BlogPostImage forgets blog.index and blog.article. BlogPost and BlogCategory also clear BlogSeoCache.
- Marketing home: `/home/user/myproject/app/Http/Resources/Site/Marketing/MarketingHomeCache.php:29-39`. It stores sha1 of HomePageProps (plans and waitingList only) forever under `site:marketing.home:fingerprint`. A mismatch forgets marketing.home. `HomeController.php:32` runs sync on every home request.
- Not cached: contact (`ContactController.php:61`, cache:false), errors (`ErrorPageResponder.php:62`), blog search (`BlogController.php:66`), blog preview (`BlogPreviewController.php:65`).
- Gap (observation): the home fingerprint excludes `chrome` and `seo` (`HomeController.php:34-38`). Those carry contact details and per-locale SEO, so edits there reach the cached home only after TTL or a deploy.

**Config keys**
- `config/renderer.php`: url, token, fake, timeouts.*, retries.*, max_inflight, circuit.*, site_cache_ttl, health_report_every_seconds.
- `config/services.php`: turnstile.enabled and site_key (`SitePage.php:117-125`).
- `config/blog.php`: arabic_enabled.
- `config/cache.php`, `config/app.php`.
- Node env (`config.ts:27-43`): RENDERER_HOST, PORT, TOKEN, FONTS_DIR, MAX_BODY_BYTES, PAGE/MAIL/PDF_TIMEOUT_MS, PDF_CONCURRENCY, FIXTURES; PUPPETEER_EXECUTABLE_PATH.

**Host document**
- Built by `App\Core\Spa\SpaDocument` (`/home/user/myproject/app/Core/Spa/SpaDocument.php`) from `SpaHost::Site` (`app/Core/Spa/SpaHost.php:30`, no meta tags). Template source: `/home/user/myproject/resources/js/documents/document.html:1-13`. Built copy: `bootstrap/ssr/documents/document.html`.
- **lang and dir**: `<html lang dir data-portal="site">` from `SpaDocument.php:101-113`. Dir from `app/Core/Render/Support/LocaleDirection.php:9-12`.
- **Head**: no `<title>` (SitePage passes title ''; `SpaDocument.php:119`). csrf-token meta (line 120). csp-nonce meta (line 121). No favicon links (favicons 'none', lines 142-143). Those icons come from React `site/components/layout/SiteLayout.tsx:15-17`. Renderer's hoisted head is injected at line 123 (`SitePage.php:101`). Vite tags for `resources/js/spa/styles/site.css` and `resources/js/site/entry-client.tsx` (`SitePage.php:29-31, 91`; `SpaDocument.php:131-132`).
- **Body**: renderer body goes into `<div id="root">` (`SpaDocument.php:68`; template line 11).
- **Bootstrap JSON**: `<script type="application/json" id="app-bootstrap">` (template line 6; `SpaDocument.php:63-67`). Contains `spa` (`SitePage.php:115-127`: panel null, locale, dir, turnstile keys) and `document.site` (`SitePage.php:94-100`: page, props, locale, dir, ssr).
- **CSP nonce**: `SpaDocument.php:52`. `withScriptNonces` (lines 60, 161-164) adds the nonce to every head or template script. Body HTML is inserted after that pass, so renderer-body scripts (for example JSON-LD) are not nonced.
- **CSRF**: the meta tag at `SpaDocument.php:120`. Also GET /csrf-token (`routes/web.php:33`).
- **Boot**: template line 7 is `<script><!--app-boot--></script>` (`resources/js/documents/boot.ts:39-40` sets `window.__theralinkSpa`).

---

### 2. Deployment: BRANCH vs PROD

**BRANCH (new)**
- `/home/user/myproject/docker-compose.prod.yml:246-276` adds a `renderer` service. It builds from Dockerfile.prod target `renderer`, uses `RENDERER_TOKEN` from env, `expose: 3100` (no published port), a node /health healthcheck, mem_limit 1g, cpus 1.0, shm_size 256m.
- RENDERER_URL=http://renderer:3100 is set on app (line 40), queue (line 149) and scheduler (line 193). reverb does not get it.
- nginx mounts `./docker/nginx/production.conf` and `./nginx-public:/var/www/html/public:ro` (lines 67-70). The deploy fills nginx-public from `rsync public/` and `docker cp` of `public/build` from the app image (`/home/user/myproject/.github/workflows/deploy.yml:149-175`).
- Staging is the same (`docker-compose.staging.yml:248-279`; nginx-public at lines 73-75; `name: therapist-staging` at line 9).
- Redis differs. Prod (`docker-compose.prod.yml:103`): `--maxmemory 256mb --maxmemory-policy volatile-lru`. Staging (`docker-compose.staging.yml:105`): `--appendonly yes` only, no maxmemory.
- `/home/user/myproject/Dockerfile.prod`:
  - vendor (composer) stage.
  - frontend stage on node:22 plus php-cli (lines 42-82). It runs `npm run build`, which includes `php artisan i18n:export`.
  - renderer stage (lines 91-120): node:22, chromium, fonts; copies fonts and bootstrap/ssr; `CMD node bootstrap/ssr/renderer.mjs`.
  - app stage (php-fpm) copies bootstrap/ssr/documents (line 201).
- Dev and CI renderer: `/home/user/myproject/docker/renderer/Dockerfile:8-30`. Dev compose at `docker-compose.yml:127-136` and `docker-compose.local.yml:160-168` (RENDERER_FIXTURES=1).
- Deploy gates: `.github/workflows/deploy.yml` builds and pushes the renderer (76-92). Deploy fails without RENDERER_TOKEN in .env.production (141-146). It pulls and tags the image (157-158), runs `up -d ... renderer app queue scheduler reverb nginx` (191), and waits for a healthy renderer (193-203). Staging: `deploy-staging.yml:77-94, 149-151, 171-172, 203-214`.
- Docs: `/home/user/myproject/docs/[09] Sweid/react-conversion/4-docker-build-deploy.md:79-105`.

**PROD (main)**
- No renderer service in compose, no renderer stage in Dockerfile.prod, no docker/renderer, no RENDERER env. Verified in `/tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main/docker-compose.prod.yml`, `.../Dockerfile.prod` (stages 1-4 only), and `.../docker-compose.staging.yml`.
- nginx mounts only the conf (`P/docker-compose.prod.yml:68`). No nginx-public volume.
- P `.github/workflows/deploy.yml:125-175` and deploy-staging.yml still rsync public/ into nginx-public and copy build/. Nothing mounts it, so those steps are orphaned.
- P `docker/nginx/production.conf` has no `error_page` directives.
- P staging Redis keeps `--maxmemory 256mb --maxmemory-policy volatile-lru --appendonly yes`.
- PROD frontend stage uses node:20 (`P/Dockerfile.prod:41`).

**What is new for the VPS (BRANCH)**: a fourth container (renderer, headless Chromium, 1 GB). RENDERER_TOKEN is required in both env files. nginx-public carries built assets plus build/errors/*.html. nginx serves prerendered 5xx pages (below). RENDERER_URL is set on app, queue and scheduler.

**nginx prerendered error pages (BRANCH)**
- `docker/nginx/production.conf:84-93` and `staging.conf:84-93`: `error_page 500 /build/errors/500.html; error_page 502 504 /build/errors/502.html; error_page 503 /build/errors/503.html;` plus `location ^~ /build/errors/ { internal; }`.
- `docker/nginx/default.conf:79-92` has the same block (local).
- Applies only to errors nginx generates (`fastcgi_intercept_errors` stays off, so Laravel's own 5xx pass through). The 504 maps to the 502 page.
- Source: `resources/js/renderer/prerender.ts:87-110`. Registry: `resources/js/renderer/registry/errors.ts:10-33` (STATIC_CODES 500, 502, 503).
- Build: `package.json:7-8` runs `npm run prerender`.
- Test: `tests/Feature/Errors/NginxErrorPagesConfigTest.php:13-21`.

---

### 3. Bundles

**vite.config.js** (`/home/user/myproject/vite.config.js`)
- Client inputs (lines 21-37): `resources/js/spa/main.tsx` (panel SPA); `spa/styles/{admin,physio,patient,auth,booking,public,site}.css`; `resources/js/site/entry-client.tsx` (line 36).
- SSR input (line 39): `resources/js/renderer/server.ts`. Target node22, one `renderer.mjs` with inlineDynamicImports (lines 66-73).
- No `manualChunks` on the client build. Splitting is Rollup default, driven by dynamic imports. The site loads its registry with `import()` (`entry-client.tsx:24-28`).
- Aliases (lines 52-58): `@` to spa, `@site`, `@renderer`, `@mail`, `@print`.
- `resources/js/spa/styles/site.css:9` imports `app.css`. Lines 11-16 exclude `spa/pages`, `spa/shells`, `mail`, `print` and `renderer` from Tailwind scanning.

**Site imports from the panel tree** (all via `@/` = `resources/js/spa`; no relative paths into spa; no imports of spa/main, spa/pages, spa/shells, spa/router or `@/lib/shell`)
- `@/components/common/*`: Alert, Button, ComparisonTable, EmptyState, Field, Input, Label, Pagination, PhoneCountryInput, PricingCard, SegmentedControl, Select, Textarea, Collapsible, DropdownMenu, icons, modal/FormModal. About 46 import lines across 19 files under `resources/js/site`. Examples: `site/components/PlanComparison.tsx:2-7`, `site/components/sections/WaitingListForm.tsx:2-11`, `site/marketing/contact/ContactSections.tsx:3-14`, `site/pages/ErrorPage.tsx:2-15`.
- `@/lib/i18n/I18nProvider`, `@/lib/i18n/messages` (`entry-client.tsx:2-3`), `@/lib/i18n/translator` (types).
- `@/lib/api/client` and `@/lib/api/errors` (`WaitingListForm.tsx:8-9`, `ContactSections.tsx:11-12`, `HomeSections.tsx:18`). `@/lib/phone` (types and data).
- From renderer: `@renderer/registry/pages`, `/types`, `/render/context` (`entry-client.tsx:4-6`). `@site/*` from `resources/js/renderer/registry/{marketing,blog,errors}.ts`.
- Indirect pull-ins: `components/common/Button.tsx:5` imports PanelLink, which imports react-router-dom `Link` and `documentHost` (`spa/lib/navigation/PanelLink.tsx:8-9`; `documentHost.ts:1`). Several other common components do the same. `spa/lib/api/client.ts:2-4` imports spaConfig, uiPrefs/sessionStore and errorPolicy.
- Answer: the panel entry and panel pages are NOT in the public graph. The site shares `components/common`, `components/ui` (Radix), `lib/api/client` and `lib/navigation` (react-router-dom) with the panels.

---

### 4. i18n

**BRANCH**
- Source: `lang/{en,ar}/{site,marketing,blog,errors,turnstile,kit,...}.php`. No nested `lang/*/public/` folder.
- Export: `app/Console/Commands/I18nExportCommand.php:12-26`. Writes `{locale}/{group}.json` into `resources/js/generated/i18n` (`app/Support/Localization/TranslationJsonExporter.php:23-47`). It throws on nested folders (lines 59-61) and on groups that differ between locales (lines 83-111).
- `package.json:7` (`build`) runs `npm run i18n:build` (line 9), which is `php artisan i18n:export`. Then `tokens:build`, `vite build`, `vite build --ssr`, `prerender`.
- Output directory is gitignored (the comment at `spa/lib/i18n/messages.ts:6`). It is present in this working tree.
- Browser side: `resources/js/spa/lib/i18n/messages.ts:11-13` eager-loads `kit`. Lazy groups: site, marketing, blog, errors, portal, admin, physio, patient, account, dev, booking, turnstile. `loadGroups` throws on an unknown group (lines 25-48).
- Renderer side: `spa/lib/i18n/server.ts:7-20` `fullCatalog`, eager, server only.
- Provider and hooks: `spa/lib/i18n/I18nProvider.tsx:29-71` (provider, dir), `:73-75` useT, `:77-81` useLocale, `:84-93` useTranslationGroups.
- `spa/lib/i18n/translator.ts`: `directionOf` (33-35); Arabic digits (37-40, 72-79); plural rules (91-103); `t('site.nav.home')` form (`createTranslator` 137-153).
- Page groups: `resources/js/renderer/registry/pages.ts:8-27`. Default is `['site', <file>]`. `entry-client.tsx:52` loads them before hydrate, so text matches the server.
- RTL: `LocaleDirection.php:9-12`; `SpaDocument.php:101-113`; `I18nProvider` dir; `translator.ts:33-35`. Test: `tests/Feature/Site/BlogRenderedHtmlTest.php` ("renders Arabic pages right to left").
- PHP side: `app/Support/Localization/PublicTranslator.php:12-21` localizes numeric replacements for ar.

**PROD**
- No `i18n:export`, no generated JSON, no `resources/js/site`, no `resources/js/renderer`, no `spa/lib/i18n`. (The generated i18n folder in the scratchpad copy does not match PROD's lang files; it is stale output.)
- PROD uses `lang/{en,ar}/public/*.php` (home, features, policies, seo, waitlist, contact, about, nav, hero, footer, blog) through `__('public/...')` and PublicTranslator.
- PROD `SetPublicLocale.php:26-29` shares `locale` and `direction` to Blade views.

---

### 5. robots.txt, sitemap.xml, llms.txt, blog feed

| Item | BRANCH | PROD |
|---|---|---|
| robots.txt | Static `/home/user/myproject/public/robots.txt`; nginx `location = /robots.txt` (`docker/nginx/production.conf:66-73`) | Static `P/public/robots.txt`; same nginx block |
| robots rules | Same Disallow list as PROD but no `/livewire` line; Sitemap line `https://theralink.cloud/sitemap.xml` | Same plus `Disallow: /livewire` in every block |
| sitemap.xml | `routes/blog.php:24`, `BlogSeoController::sitemap` (`app/Http/Controllers/PublicSite/BlogSeoController.php:17-134`). Static list includes **blog** (lines 41-44). Arabic-aware via config('blog.arabic_enabled') | `P/routes/web.php:55`, `P/BlogSeoController.php:38-101`. Static list has **no blog** entry (lines 42-44) |
| llms.txt | `routes/blog.php:25`, `BlogSeoController::llms` (152-179 in BRANCH controller): entity facts from `trans('site.entity.*')` (lines 161-176) | `P/routes/web.php:56`; hard-coded English intro (`P/BlogSeoController.php:152-160`) |
| Blog feed | `routes/blog.php:40`; description `__('blog.seo_description')` (line 147) | `P/routes/web.php:77`; description `__('public/blog.seo_description')` (line 138) |
| Caching | `Cache::remember` with `BlogSeoCache` (lines 19, 26, 33) | Same pattern |

Tests (both branches): `tests/Feature/Public/BlogMediaAndSeoTest.php` ("builds locale-scoped sitemap rss and llms documents", "keeps robots rules open for blog feeds media and llms while retaining the sitemap line"). `PublicSeoBaselineTest.php` ("keeps llms entity facts aligned", "includes the blog index in the sitemap for english").

---

### 6. Middleware and routes

**PROD routes/web.php** (`P/routes/web.php`)
- 40-42: POST /csp-violation-report (throttle:30,1), name csp.violation-report.
- 44-52: `web + ResolvePublicLocale` `Route::any` for `/`, home, about, contact, policies, blog, blog/{slug} (throws LogicException; the middleware redirects first).
- 55-56: GET /sitemap.xml (sitemap), GET /llms.txt (llms).
- 57-63: GET /media/blog/{postUuid}/{imageUuid}/{variant}.webp (blog.media).
- 65-80: `{locale}` (en|ar), middleware `RedirectArabicBlog, SetPublicLocale`:
  - GET /home → HomeController, public.home (69)
  - GET /about → `Route::view('public.about')`, name about (70)
  - GET /policies → `Route::view('public.policies')`, name policies (71)
  - GET/POST /contact (72-75); POST has `ProtectContactForm, throttle:contact`; names contact.show, contact.store
  - GET /blog (76), /blog/feed (77), /blog/category/{slug} (78), /blog/{slug} (79)
- 82-90: GET /blog-preview/{post} (signed, auth, admin, name blog.preview); GET /blog-preview/{post}/open (auth, admin, blog.preview.open).
- 92: GET /csrf-token. 94-96: POST /waiting-list (throttle:waiting-list).
- 98-109: Whish callbacks and redirects (throttle:60,1).
- 112-120: GET/POST /activate/{token}.
- 122-130: /e/{token} GET `/`, `/media`, `/download`, middleware `MarkExerciseShareResponse, throttle:exercise-share`.
- 132-153: guest:web Fortify password routes (forgot-password, verify-reset-otp show/resend/verify, reset-password GET and POST).
- 155-171: GET /physio-api/exercises, /exercises/{exercise}/session-usage, /recent-patients (auth, physio role).
- 173-186: GET /admin-api/exercises, /exercises/{exercise}/session-usage (auth, admin).
- 188-196: GET /map/{code}, /contact/{code} (PrivatePageHeaders, throttle:appointment-links).
- 198-207: /webhooks/meta/whatsapp GET and POST.
- 209-218: `Route::fallback(NotFoundFallbackController)` withoutMiddleware (RejectSoftDeletedAuthenticatedUser, BlockDuringMaintenance, RejectExpiredTherapistSubscription, RecordUserLastSeen).
- 220-226: catch-all for POST, PUT, PATCH, DELETE, OPTIONS, `withoutMiddleware('web')`.
- Panels are Filament, via `P/app/Providers/Filament/{Admin,Physio,Patient,Public}PanelProvider.php` (paths admin-dashboard, physio-dashboard, patient-dashboard, home).

**BRANCH route files** (loaded from `/home/user/myproject/bootstrap/app.php:22-33`)
- `routes/web.php`:
  - 24-26: POST /csp-violation-report (same).
  - 28-30: POST /rum/web-vitals (**new**, throttle:60,1).
  - 33: GET /csrf-token.
  - 35-37: POST /webhooks/twilio/status (**new**).
  - 39-50: Whish (same).
  - 53-61: /activate (same).
  - 63-84: guest:web password routes (same).
  - 87-95: `/_components` and `routes/dev.php` (**local only**: `/_dev/mail`, `/_dev/print`).
  - 97-106: meta webhooks (same).
  - 108-112: GET /avatars/{therapist}/{size}.webp (**new**, `TherapistPhotoController`).
- `routes/site.php`:
  - 18-24: `ResolvePublicLocale` `Route::any` for `/`, home, about, contact, policies (blog is in blog.php).
  - 31: GET /{locale}/home → **HomeController now returns SitePage** (was a Blade view in PROD).
  - 32-33: GET /about and /policies → `MarketingPageController` (was `Route::view`).
  - 34-37: contact show and store (same middleware).
  - 40-42: POST /waiting-list (same).
  - 43-44: GET /waiting-list/phone-countries (**new**).
- `routes/blog.php`:
  - 18-21: Route::any for blog and blog/{slug}.
  - 24-26: sitemap, llms, blog.media.
  - 38-42: index, feed, category, show.
  - 45-53: blog-preview GET (signed, auth, admin) and `/open`.
- `routes/booking.php` (**new**):
  - 20-27: exercise share `/e/{token}`. Same as PROD, moved.
  - 31-37: map and contact appointment links. Same as PROD, moved.
  - 44-66: `/book/{slug}` public booking, 16 named routes under `booking.public.*`. Middleware: BookingJsonRedirect, web, BookingPublicPage (feature flag, 404 when off), PrivatePageHeaders, throttle:booking-public.
  - 70-79: `/booking/{token}` manage (`booking.manage.*`, same middleware).
- `routes/panels.php` (**new**): admin, physio and patient panel pages via `SpaController` (lines 25-135). Patient `/book-appointment` has `EnsureBookingEnabled` (line 125-126).
- `routes/api.php` (**new**): JSON API. Admin and physio exercise and calendar routes moved here from PROD's physio-api and admin-api.

**Middleware differences (BRANCH `bootstrap/app.php` vs PROD `P/bootstrap/app.php`)**
- BRANCH `trustProxies` has no `at:` and uses config/trustedproxy.php (line 36-43). PROD has `at: '*'` (line 25).
- BRANCH adds `statefulApi()` (line 87), `ApplyLocaleFromCookie` in web and api, and priority entries for BookingPublicPage and PrivatePageHeaders (lines 64-79).
- **BlockDuringMaintenance is removed** from the BRANCH web group. The class is absent (PROD `P/app/Core/Auth/Middleware/BlockDuringMaintenance.php`, in the PROD web group at `P/bootstrap/app.php:63`). BRANCH also has no MaintenanceModeService, MaintenanceModeRepository or MaintenanceModeCommand (PROD has all three). Only MaintenanceModeLoginService remains (`app/Core/Auth/Services/MaintenanceModeLoginService.php`). Admin maintenance gating of web routes is gone (observation: confirm intended).
- **Error pages**: BRANCH `bootstrap/app.php:120-124` runs `ErrorPageResponder::respond`. PROD only applies PreventSensitiveResponseCaching (`P/bootstrap/app.php:79-82`).
- **ResolvePublicLocale**: BRANCH `app/Http/Middleware/ResolvePublicLocale.php:62-72` excludes only the three panel dashboards. PROD (`P/.../ResolvePublicLocale.php:62-77`) also excludes admin-api, physio-api and livewire.
- **SetPublicLocale**: BRANCH does not share view variables (no Blade). PROD does (`P/.../SetPublicLocale.php:26-29`).
- **ApplyLocaleFromCookie** (`app/Http/Middleware/ApplyLocaleFromCookie.php:24-38`): new on BRANCH. Sets tl_locale for guests, therapists and patients; admins get en.
- RedirectArabicBlog, ProtectContactForm, PublicLocale and the blog route names are the same.

**NotFoundFallbackController**
- Absent on BRANCH. Nothing in BRANCH app, routes, bootstrap, tests or config references it.
- Replacement: Laravel's NotFoundHttpException and MethodNotAllowedHttpException go through the respond hook to `ErrorPageResponder` (`ErrorPageResponder.php:32, 37-50`). PAGE_STATUSES includes 404 and 405, so they render React errors.404 and errors.405.
- Unmatched routes run no web group, so there is no session. `ErrorPageResponder::user()` (lines 120-129) therefore always gives the guest version. PROD gave role-aware 404s for signed-in users (`P/NotFoundFallbackController.php:16-19`).
- Wrong verb on a known path: PROD computed alternateMethods (lines 51-67). BRANCH answers errors.405 through Laravel's default.

---

### 7. Tests

**BRANCH public-site tests**
- `tests/Feature/Site/MarketingSeoHtmlTest.php`, group `renderer`. Real renderer. For en/ar × home/about/policies/contact: 200, head facts, h1, and body sentence match `tests/Fixtures/seo/marketing/{en,ar}/*.json`. The header says these are "Blade-era output". Skips without RENDERER_TOKEN (lines 27-29).
- `tests/Feature/Site/MarketingPagesRenderTest.php`, group `renderer` (17 uses). Copy and markup checks for home (plans, periods, custom clinic card, waiting-list band open or closed, clinical record, JSON-LD with 7 FAQs), contact (form, error copy), About (story, FAQ, Arabic), Policies (summary, no long-form, FAQPage), language menu, aria-current.
- `tests/Feature/Site/BlogSeoHtmlTest.php`, group `renderer`. index, category and article in en/ar vs `tests/Fixtures/seo/blog/*.json`. Test 'records the blog seo fixtures' (line 110) writes them.
- `tests/Feature/Site/BlogRenderedHtmlTest.php`, group `renderer` (8). One h1, category row, featured post and grid. Article contents, FAQ, one eager cover, table region. TOC only at 3+ headings. rel prev/next. RTL with Arabic labels. Search is noindex and escaped. hreflang only for a published translation with Arabic on. Article and collection JSON-LD.
- `tests/Feature/Site/SiteChromeResourceTest.php` (default): chrome props; Arabic blog link hidden while off.
- `tests/Feature/Core/Render/SitePageTest.php` (default, FakeRenderer): hydration document shape (lang, dir, data-portal, no `<title>`, document.site, ssr true); RTL; cache per URL and locale until forget; nonce and CSRF outside cache; client fallback when down (ssr false, not cached); no cache for signed-in or non-200.
- `tests/Feature/Core/Render/RendererContractTest.php` (group `renderer`, 4): real renderer health, _health page, mail and pdf per locale, /_dev fixtures, schema failure maps to RendererValidationException.
- `tests/Unit/Core/Render/HttpRendererTest.php` (default, 13): envelope and token; empty props as object; per-kind timeouts; 422 and other 4xx not retried; 5xx and connection errors retried twice, then unavailable; recovers; fails fast with no token; circuit opens after 5 and stops sending; validation does not open it; health.
- `tests/Unit/Core/Render/FakeRendererTest.php` (default, 4).
- `tests/Feature/Core/Health/RendererHealthTest.php` (default, 4): /up stays 200 and reports once when unreachable; PDF browser down; quiet when healthy; skipped when unconfigured.
- `tests/Feature/Core/Render/RenderPreviewTest.php` (default): /_dev previews local only; 404 and 503 paths.
- `tests/Feature/Errors/ErrorPagesTest.php` (default, props only, no markup): unknown URL gives errors.404 guest props; 400 to 429 each map to errors.{code}; headers kept; signed-in 403 gets dashboard link props; app-built and JSON responses untouched; prerendered 500 and 503 (debug off); debug page kept with debug on; no build leaves 5xx alone; renderer down gives ssr:false 404; page failure returns the original response.
- `tests/Feature/Errors/ErrorPagesBuildTest.php` (default, NOT grouped, NO skip guard): asserts `public/build/errors/{500,502,503}.html` exist, with inline style, no stylesheet link, non-empty h1, and the code in the body. It fails on a checkout without `npm run build`.
- `tests/Feature/Errors/NginxErrorPagesConfigTest.php` (default): the three nginx confs have the error_page lines, the internal location, and no `fastcgi_intercept_errors on`.
- `tests/Feature/Public/*` (default, FakeRenderer, assert props, not markup):
  - HomepageTest (plans, periods, discount windows, waiting list, re-render on plan change, fixed query count, phone-countries cache).
  - AboutPageTest, PoliciesPageTest.
  - HomeI18nTest (Arabic digits, RTL, redirects).
  - PublicPagesI18nTest (redirects, cookie, en/ar key parity).
  - BlogPublicPagesTest (props for index, category, article; pagination; search; locale map; related; images; tables; Arabic RTL; admin preview noindex; re-render after change).
  - BlogArabicToggleTest (302, sitemap and llms with Arabic on, hreflang).
  - BlogMediaAndSeoTest (media headers and 304; sitemap, rss and llms content; SEO cache invalidation; robots).
  - PublicSeoBaselineTest.
- `tests/Feature/Contact/ContactFormTest.php` (default): JSON and redirect contract, mail queued, validation, CRLF injection, honeypot, timing token, rate limits, contact page props.
- `tests/Feature/WaitingList/WaitingListFormTest.php` (default): section shown and hidden by setting, no-cache while visible, csrf refresh, JSON store, validation, duplicate phones.
- `tests/Feature/Domains/Appointments/AppointmentLinkRoutesTest.php` (default): redirects; fallback page checked via JSON payload and `<div id="root"></div>` shell; unknown and expired same 404; hashing; throttle; prune. No click-recording test (feature absent).
- `tests/Feature/Domains/Exercises/ExerciseSharePageTest.php` (default): shell and JSON.
- No `tests/Browser` directory on BRANCH.
- Vitest: no tests under `resources/js/site`. Under `resources/js/renderer`, `testing/contract.ts:56-93` (`describeRegistry`) asserts each fixture passes its schema, renders in en and ar, and matches a structure snapshot (tags and attributes, no copy). It is used by `registry/{marketing,blog,errors,_internal,mail,print}.test.ts`. Also `server.test.ts` (health, 401, render, 404 and 405, 422, 400 and 413, 500, fixtures only outside production), `prerender.test.ts` (static entries, no script, CSS inlined), `documents.test.ts` and `render/document.test.ts`, `render/fonts.test.ts`, `registry/marketing.test.ts` (geometry). Command: `package.json:14` `test:renderer`. CI: `.github/workflows/tests.yml:111-112`.
- phpunit.xml excludes the `renderer` group (`phpunit.xml:15-20`). CI job `renderer-contract` (`.github/workflows/tests.yml:239-326`) starts the image and runs `pest --group=renderer` with RENDERER_FIXTURES=1.

**PROD tests that asserted on Blade output of public pages, and BRANCH counterpart**
- P `tests/Feature/Public/{AboutPageTest 17, PoliciesPageTest 16, HomepageTest 72, BlogPublicPagesTest 38, BlogArabicToggleTest 6, BlogMediaAndSeoTest 5, PublicPagesI18nTest 7, HomeI18nTest 3}` used assertSee and assertViewHas on Blade. BRANCH has the same file names. They now assert props (FakeRenderer). The markup checks moved to `tests/Feature/Site/*`, which run only in the `renderer` group, so the default run has no markup assertions for these pages.
- P `tests/Feature/Errors/NotFoundPageTest.php` (17 asserts): guest 404 markup, home button only, role-aware dashboard and home links per role, locked-out therapist 404, trashed and inactive users, no last-seen on 404, unknown POST 404, 405 for a known path. **BRANCH has no equivalent.** ErrorPagesTest checks props only, and no test checks the role-aware links or the locked therapist 404.
- P `tests/Feature/Domains/Appointments/AppointmentLinkRoutesTest.php` (17 asserts). BRANCH has 2, and they check the JSON payload and the shell.
- P `tests/Feature/Domains/Exercises/ExerciseSharePageTest.php` (10). BRANCH has 6.
- P `tests/Feature/Contact/ContactFormTest.php` (2) and `WaitingList/WaitingListFormTest.php` (10). BRANCH has the same files, now on props and JSON.
- P `tests/Feature/Auth/MaintenanceModeAccessTest.php` (11 asserts). **No BRANCH file** (BRANCH has only MaintenanceModeLoginTest).
- P `tests/Browser/Public/HomeAndContactTest.php` (7), `tests/Browser/Auth/LoginRedirectsTest.php` (14), `tests/Browser/Auth/LoginSmokeTest.php` (5). **BRANCH has no browser suite.**
- P `tests/Feature/Auth/{LoginLockoutTest 3, MaintenanceModeLoginTest 4}`: BRANCH has the same names.

**Fixtures**: BRANCH `tests/Fixtures/seo/{marketing,blog}/*.json` are recorded from the Blade-era site. PROD has none; PROD `tests/Fixtures` contains only `panel-page-search/admin-search.html`.

---

### 8. Other public pages

| Page | PROD (main) | BRANCH (work/from-play) |
|---|---|---|
| /login | Blade `auth.login` via Fortify::loginView (`P/app/Providers/FortifyServiceProvider.php:100-104`) | React auth host: `SpaController::login` (`/home/user/myproject/app/Http/Controllers/Spa/SpaController.php:131-154`), Fortify:102 |
| /forgot-password | Blade `auth.forgot-password` (`P/FortifyServiceProvider.php:110`; `P/PasswordRecoveryController.php:36`) | React auth host via `SpaController::guestAuth` (`PasswordRecoveryController.php:38`; Fortify:108) |
| /verify-reset-otp | Blade `auth.verify-reset-otp` | React auth via guestAuth (`PasswordRecoveryController.php:83`) |
| /reset-password/{token} | Blade `auth.reset-password` (Fortify:109) | React auth via guestAuth (Fortify:107) |
| /two-factor-challenge | Blade `auth.two-factor-challenge` (Fortify:106) | React auth via guestAuth (Fortify:104) |
| verify-email, confirm-password | Blade (Fortify:105, 107) | React auth via signedInAuth (Fortify:103, 105) |
| /activate/{token} | Blade `auth.activate`, `activate-expired`, `activate-consumed` (`P/ActivateAccountController.php:46-78`) | React auth host with activate state: `SpaController::activate` (`SpaController.php:181-196`; `ActivateAccountController.php:95`) |
| /book/{slug} and /booking/{token} | **Not present** (no booking routes or controllers) | React booking host (`SpaHost::Booking`, `SpaController::booking` at `SpaController.php:204-225`); JSON on the same URL via Accept header; routes in `routes/booking.php:44-79` |
| /e/{token} exercise share | Blade `public.exercise-share` (`P/ExerciseShareController.php:27`) | React public host (`SpaController::exerciseShare`, `SpaController.php:241-246`); JSON via wantsJson; 404 via abort (`ExerciseShareController.php:27-45`) |
| /map/{code}, /contact/{code} | Blade `appointment-links.show` with status 404 for unknown codes, and **records clicks** (`P/AppointmentLinkController.php:37-50`) | React public host (`SpaController::appointmentLink`, `SpaController.php:228-235`); JSON payload; **no click recording** (`RecordAppointmentLinkClickAction` absent on BRANCH) |
| Admin, physio, patient panels | Filament (`P/app/Providers/Filament/*`, paths admin-dashboard, physio-dashboard, patient-dashboard) | React app host via `SpaController` (`SpaHost::App`), `routes/panels.php` |
| Marketing, blog, site errors | Blade (`public.*`, `errors/*.blade.php`) | React via SitePage (see section 1) |

Other: PROD also registers a Filament panel at path `home` (`P/app/Providers/Filament/PublicPanelProvider.php:25-26`). I did not check whether it serves any page.

---

### 9. Docs

- **The React-only plan doc is not in BRANCH.** `docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md` is referenced by:
  - `/home/user/myproject/.cursor/rules/theralink.mdc:9`: "The React-only plan (`docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md`) is done: history, not instructions."
  - `/home/user/myproject/docs/[09] Sweid/react-conversion/4-docker-build-deploy.md:79`.
  - Only three files exist in that folder: `4-docker-build-deploy.md`, `9-migration-audit-report.md`, `10-api-contract-rollout.md`.
- **No Track A-F progress rows exist in BRANCH docs.** Grep for `Track [A-F]` under `docs/` returned nothing. The Track labels appear only in code comments and test headers: `SitePageCache.php:18-19`, `tests/Feature/Site/*.php` headers ("Track B", "Track C"), `tests/Feature/Errors/ErrorPagesBuildTest.php:14` ("Track D").
- Relevant notes that do exist:
  - `docs/[09] Sweid/react-conversion/4-docker-build-deploy.md:79`: "`8-react-only-frontend-plan.md` adds **one** extra container: the Node renderer. It server-renders the React marketing, blog and error pages, renders React Email templates, and prints React print templates to PDF with headless Chromium."
  - Same file, line 126 (error pages): "400, 401, 402, 403, 404, 405, 410, 413, 419 and 429 are React pages rendered by the renderer (`ErrorPageResponder`). 500, 502 and 503 are prerendered by `npm run build`."
  - Same file, line 125: "There is no `resources/views` and no `public/css`... `BladeFreeGuardTest` is strict".
  - Same file, line 103: "If it is down, pages fall back to client rendering and mail/PDF jobs retry from the queue."
  - `docs/najdi/audits/branch-sync-audit.md:214`: "**Public site in React:** `resources/js/site`. Not on `main`."
  - `docs/najdi/audits/branch-sync-audit.md:211`: "**No Filament:** HEAD has no `app/Filament` tree."
  - `docs/najdi/audits/branch-port-plan.md:299`: "`bootstrap/ssr/*` ... This branch has its own renderer."
  - `docs/[09] Sweid/react-conversion/9-migration-audit-report.md:5`: "**The code migration is complete, but feature parity isn't.** ... the tests stayed green because they cover the backend, and commit `73726929` deleted both the backing code and the tests for several dropped features."
- Not found in BRANCH docs: parity notes for marketing, blog or error pages versus main or play.
- A copy of `docs/najdi/audits/track-c-contact-page-cursor-prompt.md` exists under the scratchpad `play` folder, not under `/home/user/myproject/docs`. I did not read it.

---

### Items to verify (flagged while reading)
1. **Appointment-link click tracking dropped.** PROD `P/app/Http/Controllers/PublicSite/AppointmentLinkController.php:37-39` calls `RecordAppointmentLinkClickAction`. It has the model, repository and table (`database/migrations/2026_11_04_100003_create_appointment_link_clicks_table.php`), and WhatsApp reminder-log tests depend on it. BRANCH has none of these.
2. **Maintenance gate.** BRANCH has no BlockDuringMaintenance, MaintenanceModeService, MaintenanceModeRepository, MaintenanceModeCommand or MaintenanceModeAccessTest. Public and panel web routes are no longer gated by the admin maintenance switch.
3. **Role-aware 404 lost.** See the NotFoundFallbackController note in section 6. Untested.
4. **Renderer 4xx becomes a 500 page** (section 1, gap 2). Not a client render.
5. **Home cache fingerprint excludes chrome and seo** (section 1).
6. **Node timeout cannot interrupt synchronous page render** (section 1).
7. **ErrorPagesBuildTest has no skip guard** (section 7). It fails in a checkout without `npm run build`.
8. **Markup for public pages runs only in the `renderer` group.** The default Pest run checks props, not HTML. See section 7.
9. **PROD orphan deploy steps.** `P/.github/workflows/deploy.yml:125-175` fill nginx-public, but no PROD compose mounts it.
10. **BRANCH staging Redis lost maxmemory** (`docker-compose.staging.yml:105`).
11. **8-react-only-frontend-plan.md is missing** from BRANCH docs.
