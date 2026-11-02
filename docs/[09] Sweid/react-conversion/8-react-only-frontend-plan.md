# React-only frontend — the full plan

**Date:** 2026-11-02
**Status:** Not started. Starts after `7-real-react-ui-plan.md` is done (F1–F9), including Stage 12 (Blade cleanup). Stage 13 (data consistency) is strongly recommended first.
**Goal:** Every pixel a person sees is React: the three portals, auth, booking, the marketing site, the blog, error pages, emails, and PDFs. Laravel is only the backend: API, auth sessions, jobs, webhooks, files, and the data for each page. React stays in this repo, built by Vite. It is **not** split into a separate app.
**Verification:** automated only, like plan 7. No screenshots and no manual walkthroughs. Every step ends with the standard check (section 3.1).

---

## 1. Where you will be when plan 7 is done

- The portals, auth, booking, and the public app pages are React on the Tailwind kit.
- **Blade is still used for:**
  - the 4 SPA host documents (`spa.blade.php`, `spa-auth`, `spa-booking`, `spa-public`, plus `spa/partials/*`)
  - **booking data:** `BookingPageResponse` renders `booking.*` views on every JSON request just to collect the data, then throws the HTML away
  - **marketing:** `public/home`, `about`, `contact`, `policies`, and the `partials/public-*` nav, footer, locale switcher, and plans
  - **blog:** `public/blog/*`, `layouts/blog`, and the `components/blog-*` SEO and JSON-LD components
  - **error pages:** `errors/401…503` and `errors/layout`
  - **emails:** 7 Mailables in `mail/*` (HTML and text versions), plus 2 notifications that use Laravel's `MailMessage`/markdown
  - **PDFs:** 11 classes call dompdf with `exports/*` views (case report, patient record, analytics, income statement, exercise program, …), including the `arabic-text` workaround
- **Two CSS systems:** the Tailwind kit for the app, and plain CSS for the marketing site, errors, and login loaders (`public/css/public`, `public-home.css`, `errors.css`, `login.css`, `heartbeat-loader.css`, `logo-loader.css`, and `resources/css/*.css`).
- **Translations live in two places:** Laravel's `lang/en` and `lang/ar` for Blade and emails, and `lib/i18n` for React.

## 2. What “done” means (the ending flags)

| # | Flag | Checked by |
|---|---|---|
| R1 | `resources/views` does not exist. No PHP code calls `view()`, `response()->view()`, `View::make()`, `Route::view()`, `View::composer()`, or `Pdf::loadView()`. | `BladeFreeGuardTest` |
| R2 | Every HTML document is built from Vite-built HTML templates. Laravel fills them with data. It does not lay anything out. | `SpaDocumentTest` + `BladeFreeGuardTest` |
| R3 | Marketing and blog pages return full HTML before any JavaScript runs: title, meta description, canonical, hreflang, OG, JSON-LD, `<h1>`, and the body text. | `PublicSeoHtmlTest` |
| R4 | Every email is a React Email template. Each Mailable gets its HTML and text from the renderer. | `MailRenderContractTest` |
| R5 | Every PDF is a React print template rendered by headless Chromium. `barryvdh/laravel-dompdf` is not installed. | `PdfRenderContractTest` + `composer show barryvdh/laravel-dompdf` fails |
| R6 | One design system: the marketing site, blog, emails, and PDFs read the same tokens as the app. No CSS outside the kit, the token files, and the domain canvases (FullCalendar, SurveyJS, pain map, Chart.js). `public/css/` does not exist. | `UiDebtGuardTest` + `PortalTokenGuardTest` (extended to `site/`, `mail/`, `print/`) |
| R7 | One source of translations: `lang/*.php` is the only source. React gets it as JSON generated at build time. | `TranslationSourceGuardTest` |
| R8 | 500, 502, and 503 pages are static HTML files prerendered from React at build, so they still show when PHP is down. | `ErrorPagesBuildTest` |
| R9 | Pest (all suites), `tsc`, `npm run build`, `npm run budget`, and the renderer contract suite are green. | CI |

When R1–R9 all pass, the frontend is React only.

## 3. The approach (decide once, do not revisit)

1. **Same repo, one Vite build.** React stays under `resources/js`. Nothing moves to its own repo or deploy. Auth stays Laravel session cookies (no tokens, no CORS).
2. **One Node renderer service for everything rendered on the server.** One small Node process, `resources/js/renderer/server.ts`, built with Vite's SSR build. It runs as its own container next to PHP, reachable only on the internal network. It has 3 endpoints:
   - `POST /page`: render a React page to HTML (marketing, blog)
   - `POST /mail`: render a React Email template to `{ html, text, subject }`
   - `POST /pdf`: render a React print template to HTML, then to PDF with headless Chromium (Puppeteer)

   Laravel calls it through one class, `App\Core\Render\Renderer`, with a timeout, retries, and a health check. One service means one place to deploy, monitor, and test.
3. **Templates live in the same repo and use the same tokens and kit:**
   - `resources/js/site/`: marketing and blog pages and the `components/site` kit
   - `resources/js/mail/`: React Email templates
   - `resources/js/print/`: PDF templates
4. **Laravel prepares data, React lays it out.** A controller, Mailable, or export action builds a plain props array (validated by a PHP DTO or Resource) and passes it to the renderer or the host document. No HTML in PHP.
5. **Static where it can be, server-rendered where it must be:**
   - **Prerendered at build:** about, policies, the 500/502/503 pages, and the marketing home if its content is static.
   - **Server-rendered on request:** blog, contact, and home if it shows live plans. The HTML is cached and invalidated when a post or plan changes.
6. **If the renderer is down, nothing is lost:**
   - **Pages:** Laravel returns the same HTML document with the props embedded, and React renders on the client. The page loses only the server-rendered body for that request.
   - **Mail and PDF jobs:** they are queued and retried.
   - **Health:** a check alerts when the renderer is down.
7. **One page or template at a time, then delete its Blade view and CSS in the same commit.** Same rhythm as plan 7.

### 3.1 The standard check

```bash
npx tsc --noEmit
npm run build                                   # app + site + renderer SSR bundle + prerendered pages
npm run budget
npm run test:renderer                           # renderer contract suite (Vitest, against the built bundle)
php artisan test --compact tests/Unit/Architecture
php artisan test --compact                      # full Pest
```

A step is done when all six pass. In Pest, the renderer is replaced by `FakeRenderer` (it returns the props as JSON in a stable wrapper), except in the `Renderer` contract group, which CI runs against the real container.

### 3.2 The tests this plan adds

| Test | Where | What it fails on |
|---|---|---|
| `BladeFreeGuardTest` | `tests/Unit/Architecture/` | Report mode first: the number of `.blade.php` files or view calls goes **up**. Strict at Phase 10: any `.blade.php`, any view call, or `resources/views` existing. Replaces `BladeViewAllowlistGuardTest` from plan 7. |
| `PublicSeoHtmlTest` | `tests/Feature/Site/` | For each marketing URL, one blog index, one category, and one article, in `en` and `ar`: no 200; `<title>`, `meta[name=description]`, canonical, hreflang, or JSON-LD missing or wrong; the `<h1>` or a known body sentence missing from the raw HTML. Uses a recorded renderer response, plus the real renderer in the contract group. |
| `MailRenderContractTest` | `tests/Feature/Mail/` | A Mailable without a React template, a template that throws on its fixture props, empty HTML or text, an HTML part with no inlined styles, or a `dir="rtl"` missing on Arabic. |
| `PdfRenderContractTest` | `tests/Feature/Exports/` | Each export: no `application/pdf`; the page count or a known string (checked with `pdftotext`, Arabic included) missing; dompdf still referenced. |
| `RendererContractTest` | `resources/js/renderer/*.test.ts` | Each registered page, mail, and print template renders its fixture props without throwing and matches its stored structure snapshot (not a visual snapshot). |
| `TranslationSourceGuardTest` | `tests/Unit/Architecture/` | A translation string hard-coded in `resources/js/**` instead of `t()`, a key used in React that does not exist in `lang/en` and `lang/ar`, or a JSON locale file committed by hand. |
| `ErrorPagesBuildTest` | `tests/Feature/Errors/` | `public/build/errors/{500,502,503}.html` missing after build, or containing a script the page needs to show its message. |

## 4. Phase overview

| Phase | What | Rough size |
|---|---|---|
| 0 | Baseline counts and guards in report mode | ½ day |
| 1 | The renderer service | 2–3 days |
| 2 | SPA host documents without Blade | 1–2 days |
| 3 | Booking data off Blade | 2–3 days |
| 4 | One design system and one translation source for the site | 2–3 days |
| 5 | Marketing pages to React (server-rendered) | 4–6 days |
| 6 | Blog to React (server-rendered) | 3–5 days |
| 7 | Error pages to React | 1 day |
| 8 | Emails to React Email | 3–4 days |
| 9 | PDFs to React + Chromium, remove dompdf | 4–6 days |
| 10 | Delete the last Blade and CSS, make every guard strict | 1 day |

Work in this order. Phases 1 and 4 are foundations. Do not start a page, mail, or PDF before them, or you will build one-off styles again.

---

## 5. Phases in detail

### Phase 0 — Baseline and guards

- [ ] **0.1** Extend `scripts/ui-debt.sh` with:
  - `blade_views`: files under `resources/views`
  - `view_calls`: `view(`, `->view(`, `View::make(`, `Route::view(`, `View::composer(`, `loadView(` in `app/` and `routes/`
  - `site_css_lines`: lines in `public/css/**` and `resources/css/**`
  - `dompdf_refs`
  - `hardcoded_strings`: the count `TranslationSourceGuardTest` reports
- [ ] **0.2** Add `BladeFreeGuardTest` in report mode with today's ceilings. Add `TranslationSourceGuardTest`, `PublicSeoHtmlTest`, `MailRenderContractTest`, and `PdfRenderContractTest` in report mode.
- [ ] **0.3** Record what the current Blade output does, so you can prove the React version matches:
  - **SEO:** for every public URL, store the current `<head>` facts (title, description, canonical, hreflang, OG, JSON-LD types) as fixtures for `PublicSeoHtmlTest`.
  - **Mail:** for every Mailable, store the current subject, recipients, the text part, and the list of links.
  - **PDF:** for every export, store the current page count and 3–5 key strings (from `pdftotext`).
- [ ] **0.4** Standard check. Record the counts in section 7.

### Phase 1 — The renderer service

- [ ] **1.1** Add `resources/js/renderer/`:
  - `server.ts`: a small HTTP server on `node:http` with no framework. It has `POST /page`, `/mail`, `/pdf`, and `GET /health`.
  - `registry.ts`: maps a template name to its component and its props schema (`zod`). Unknown names return 404, and props that fail the schema return 422.
  - Every request carries `locale` and `dir`. It renders with `react-dom/server` `renderToString` (pages) or React Email's `render` (mail).
- [ ] **1.2** Build: add a Vite SSR build target (`vite build --ssr resources/js/renderer/server.ts`) to `npm run build`. Output goes to `bootstrap/ssr/renderer.mjs`. Client assets keep their manifest, so the server HTML links the right hashed files.
- [ ] **1.3** PDF: Puppeteer with one browser kept open and a fresh page per job. A job renders the print template to HTML, loads it with `waitUntil: 'networkidle0'` and the print CSS, and calls `page.pdf({ format: 'A4', printBackground: true, displayHeaderFooter })`. Fonts (Manrope and an Arabic font) come from local files, never the network.
- [ ] **1.4** Docker: add a `renderer` service to `docker-compose*.yml` (Node 22, Chromium, the fonts). It has no public port, a health check, and memory and CPU limits. Update `Dockerfile.prod` and `4-docker-build-deploy.md`.
- [ ] **1.5** Laravel side: `App\Core\Render\Renderer` (interface) with `HttpRenderer` (timeout 5 s for pages and 30 s for PDFs, 2 retries, circuit breaker) and `FakeRenderer` for tests. Configure it in `config/renderer.php` (`RENDERER_URL`). Add it to the app health check.
- [ ] **1.6** Add `RendererContractTest` and `npm run test:renderer`, starting with a `_health` template.
- [ ] **1.7** Standard check.

### Phase 2 — SPA host documents without Blade

- [ ] **2.1** Replace `spa.blade.php`, `spa-auth`, `spa-booking`, `spa-public`, and `spa/partials/*` with Vite HTML entries under `resources/js/documents/`: `app.html`, `auth.html`, `booking.html`, `public.html`. Each has fixed placeholders: `<!--app-head-->`, `<!--app-body-->`, and `<script type="application/json" id="app-bootstrap"><!--app-data--></script>`.
- [ ] **2.2** Move the inline bootstrap logic (`css-gate-critical`, `patient-theme-bootstrap`, `physio-theme-bootstrap`, `head-styles`) into a small `documents/boot.ts` that Vite inlines. It reads `data-portal` and `data-theme` from `app-bootstrap`.
- [ ] **2.3** Add `App\Core\Spa\SpaDocument`. It loads the built HTML (cached in memory per deploy) and fills the placeholders with:
  - the escaped bootstrap JSON (what `SpaShellBuilder` returns today)
  - the CSP nonce on every inline script (replaces the `csp-bootstrap` component)
  - `lang`, `dir`, `data-portal`, and `data-theme`
  - the preload links from the Vite manifest

  `SpaController` returns `SpaDocument::make(...)` instead of `view(...)`.
- [ ] **2.4** `SpaDocumentTest` stays and gains: no Blade view is rendered (use `View::shouldReceive('make')->never()`), the nonce is present on every inline script, and the JSON is escaped (a `</script>` in the data cannot break out).
- [ ] **2.5** Delete the 4 `spa*.blade.php` files and `spa/partials/*`. Lower the counts.
- [ ] **2.6** Standard check.

### Phase 3 — Booking data off Blade

Today `BookingPageResponse::make()` renders `booking.*` views so the composers run, then serializes the view data with `BookingViewSerializer`. The views are the real source of the data. Turn that around.

- [ ] **3.1** For each booking screen (landing, location, time, times, details, code, review, done, closed, inactive, taken, notice, manage, manage-confirm, manage-gone, manage-limited), write a test that records today's JSON response exactly. These tests must pass before **and** after this phase.
- [ ] **3.2** Move what `BookingHeaderComposer` and the view composers add into `App\Domains\Booking\Presentation\BookingScreenData` (one method per screen, returning a typed array). `BookingPageResponse` calls it directly, with no `view()`.
- [ ] **3.3** For non-JSON requests, return `SpaDocument::make('booking', …)` with the same data embedded, so the first paint needs no extra request.
- [ ] **3.4** Delete `View::composer('booking.layout', …)`, `BookingHeaderComposer`, every `resources/views/booking/**` file, and the Blade-only parts of `BookingViewSerializer`.
- [ ] **3.5** Run the same check for `BookingManageController`, `AppointmentLinkController`, and `ExerciseShareController`. Any `view()` left there goes the same way.
- [ ] **3.6** Standard check. `tests/Feature/Booking` must stay green without changes.

### Phase 4 — One design system and one translation source for the site

- [ ] **4.1** Tokens: the marketing site uses the same `@theme` tokens as the app. Add only what marketing really needs and the app does not (display font sizes, section spacing, and the hero gradient as a token). Put them in `tokens.css`, not in a site file.
- [ ] **4.2** Build `resources/js/site/components/` on the kit, following the same rules: no `className` or `style` props, Tailwind inside, tokens only.
  - **layout:** `SiteLayout`, `SiteNav` (with `LocaleSwitcher`), `SiteFooter`
  - **sections:** `Hero`, `Section`, `FeatureGrid`, `ClinicalRecordShowcase`, `ClosingCta`, `WaitingListForm`
  - **reused from the app:** `PlanComparison` reuses `PricingCard` and `ComparisonTable`
  - **content:** `Prose` (blog and policies body), `BlogCard`, `BlogToc`, `BlogPagination`, `ArticleMeta`
  - **head:** `Seo` (title, description, canonical, hreflang, OG, Twitter) and `JsonLd` (Organization, WebSite, BlogPosting, CollectionPage, BreadcrumbList)
- [ ] **4.3** Add `site/` to `DesignSystemContractGuardTest`, `ComponentKitGuardTest`, and `PortalTokenGuardTest`, strict from the start (it is all new code).
- [ ] **4.4** Translations: `npm run i18n:build` turns `lang/{en,ar}/*.php` into `resources/js/generated/i18n/{en,ar}.json` with a small PHP script (`php artisan i18n:export`). It runs as part of `npm run build` and is git-ignored. `lib/i18n` loads those files. Move every React-only string that is not in `lang/` yet into `lang/`, then delete the React copies.
- [ ] **4.5** Add `TranslationSourceGuardTest` strict for `site/`, `mail/`, and `print/`, and in report mode for `spa/`.
- [ ] **4.6** Standard check.

### Phase 5 — Marketing pages to React

For **each page**: build it in `site/pages/` from `site/components`, register it in the renderer, and switch the route to the server-render path. Then prove the SEO facts match the Phase 0 fixtures, delete the Blade view, its partials, and its CSS, and commit (one page per commit).

| ✓ | URL | Blade today | Render | CSS to delete | Notes |
|---|---|---|---|---|---|
| [ ] | `/{locale}/about` | `public/about` | Prerendered at build | its part of `public/css/public/*` | `Route::view` becomes a static file Laravel serves with the right headers. |
| [ ] | `/{locale}/policies` | `public/policies` | Prerendered | `policies.css` | Long text goes through `Prose`. |
| [ ] | `/{locale}/home` | `public/home`, `partials/public-subscription-plans`, `public/partials/clinical-record`, `closing-cta`, `waiting-list-section`, `organization-json-ld`, `site-verification` | Server-rendered, cached | `public-home.css`, `home.css`, `waiting-list.css` | Plans come from the DB, so cache the HTML and clear it when a plan changes. The waiting-list form posts to the existing route as JSON. |
| [ ] | `/{locale}/contact` | `public/contact` | Server-rendered (CSRF and Turnstile) | `contact.css`, `contact-phone-picker.css` | The form posts JSON to `contact.store`. 422 errors go through the shared helper. The phone picker is the kit's `PhoneCountryInput`. |
| [ ] | Shared nav, footer, locale switcher, favicon, i18n script | `partials/public-nav`, `public-footer`, `public-locale-switcher`, `public-i18n-script`, `favicon` | Part of `SiteLayout` | the rest of `public/css/public/*` | The favicon tags move into the HTML template. |

- [ ] **5.1** Server-render path: `App\Core\Render\SitePage` calls `Renderer::page($name, $props)`, puts the result into `documents/site.html` (with the same placeholders as Phase 2), and the client hydrates it with `hydrateRoot`. It caches the HTML per URL and locale. If the renderer is down, it returns the document with the props embedded, and the client renders it.
- [ ] **5.2** Prerender path: `npm run build` runs `renderer/prerender.ts` for every page marked `static` and writes `public/build/site/{locale}/{page}.html`. Laravel or nginx serves those files.
- [ ] **5.3** Sitemap, `llms.txt`, and the feed stay in `BlogSeoController`. They already return strings, not views.
- [ ] **5.4** After the last page: `PublicSeoHtmlTest` is strict for marketing. Standard check.

### Phase 6 — Blog to React

| ✓ | URL | Blade today | Notes |
|---|---|---|---|
| [ ] | `/{locale}/blog` | `public/blog/index`, `partials/card`, `partials/pagination`, `layouts/blog`, `components/blog-collection-json-ld`, `blog-seo-head` | `BlogCard`, `BlogPagination`, `JsonLd` CollectionPage. Cache per page and clear it on publish. |
| [ ] | `/{locale}/blog/category/{slug}` | same views | Same page with a category filter. Breadcrumb JSON-LD. |
| [ ] | `/{locale}/blog/{slug}` | `public/blog/show`, `partials/toc`, `components/blog-article-json-ld`, `blog-json-ld`, `blog-image` | `Prose`, `BlogToc`, `ArticleMeta`, `JsonLd` BlogPosting. Responsive images through `BlogImage` with the same `srcset` and the `blog.media` route. |
| [ ] | Blog preview (`blog.preview`, `blog.preview.open`) | `public/blog/show` | Same page component with `noindex` and no cache. |

- [ ] **6.1** `BlogController` builds props through an API Resource (`BlogArticleResource`, `BlogIndexResource`) and returns `SitePage::make(...)`. The article body is stored HTML today, so render it through `Prose` with the same sanitizer the Blade view uses. Do not add a second sanitizer.
- [ ] **6.2** Clear the cache when a blog post or category is saved, published, or deleted (model events → `SitePageCache::forget(...)`).
- [ ] **6.3** Delete `public/blog/**`, `layouts/blog`, `components/blog-*`, and `blog.css`.
- [ ] **6.4** `PublicSeoHtmlTest` is strict for the blog. Standard check.

### Phase 7 — Error pages to React

- [ ] **7.1** React's `ErrorPage` (already the SPA page for `/errors/{code}`) becomes the only error UI. Move it to `site/pages/ErrorPage.tsx`, or share it between `site/` and `spa/`, with one component per code group (4xx, 419, 429, 5xx, 503 maintenance).
- [ ] **7.2** HTML errors that Laravel can still render (401, 402, 403, 404, 419, 429): in `bootstrap/app.php`, `withExceptions(...)->render(...)` returns `SpaDocument::make('public', ['error' => $code])` with the right status. JSON and API requests keep the JSON error.
- [ ] **7.3** 500, 502, and 503 cannot depend on PHP or the renderer, so they are prerendered at build into `public/build/errors/{500,502,503}.html` with inline CSS and no JS needed to read the message. Point the nginx `error_page` directives at them. Laravel's own 500 handler returns the same file.
- [ ] **7.4** Maintenance mode: `php artisan down` must not use `--render` (it needs a Blade view). Run `php artisan down` without it, and have nginx serve `503.html` while `storage/framework/down` exists. Write this down in `4-docker-build-deploy.md`.
- [ ] **7.5** Delete `resources/views/errors/**`, `public/css/errors.css`, `heartbeat-loader.css`, `logo-loader.css`, and `login.css` (check that React does not import them first).
- [ ] **7.6** `ErrorPagesBuildTest` and `tests/Feature/Errors` green. Standard check.

### Phase 8 — Emails to React Email

Add `@react-email/components` and `@react-email/render`. Templates live in `resources/js/mail/`. Each has a `zod` props schema and fixture props, and uses `MailLayout` (logo, footer, `dir`, the tokens turned into inline styles by React Email's Tailwind support).

- [ ] **8.1** `App\Core\Mail\ReactMailable` (abstract) extends `Mailable`. A subclass implements `template(): string` and `props(): array`. `content()` calls `Renderer::mail(...)` and sets HTML, text, and subject from the result. Mailables are already queued, so a renderer outage means a retry, not a lost email.
- [ ] **8.2** Convert one per commit, and check each against its Phase 0 fixture (subject, recipients, links, and the text part):

| ✓ | Mailable | Blade today |
|---|---|---|
| [ ] | Booking emails to the therapist (`BookingCancelledByPatientMail` and the rest of the booking group) | `mail/booking-therapist`, `booking-therapist-text` |
| [ ] | Contact form received | `mail/contact-form-received`, `-text` |
| [ ] | Contact submission (to admin) | `mail/contact-submission` |
| [ ] | Monthly neglected cases report | `mail/monthly-neglected-cases-report`, `-text` |
| [ ] | `PatientCaseReportMail` (with the PDF attachment from Phase 9) | `mail/patient-case-report`, `-text` |
| [ ] | The 2 notifications on `MailMessage`/markdown (find them with `grep -rn "new MailMessage\|->markdown(" app`) | Laravel's vendor mail views |
| [ ] | Appointment reminder preview (`components/appointment-reminder-preview`) | Preview in Physio settings. It becomes a kit component in the app that renders the same text the reminder sends. |

- [ ] **8.3** Add a dev-only mail preview: `/_dev/mail/{template}` renders each template with its fixture, next to `/_components`. It is not exposed in production.
- [ ] **8.4** Delete `resources/views/mail/**`. Set `config/mail.php` `markdown.paths` to an empty array, so nothing can fall back to Laravel's markdown mail views. `MailRenderContractTest` is strict.
- [ ] **8.5** Standard check.

### Phase 9 — PDFs to React + Chromium

Templates live in `resources/js/print/`. They use `PrintLayout` (A4, margins, `DocumentHeader`, `Logo`, `FooterFixed`, `FooterConfidential`), print CSS from the same tokens, and the kit's `Table`, `DescriptionList`, and `Badge` in print variants. Chromium shapes Arabic natively, so `exports/partials/arabic-text` and its PHP helper go away.

- [ ] **9.1** `App\Core\Pdf\PdfRenderer` calls `Renderer::pdf($template, $props, $options)` and returns the bytes. Every export action builds props instead of passing models to a view.
- [ ] **9.2** Convert one export per commit and check it against its Phase 0 fixture (page count within ±1, key strings, and Arabic strings):

| ✓ | Export | Blade today |
|---|---|---|
| [ ] | Physio analytics report (`ExportPhysioAnalyticsPdfAction`) | `exports/analytics-report` |
| [ ] | Income statement report | `exports/income-statement-report` |
| [ ] | Case report | `exports/case-report` |
| [ ] | Patient case report (also attached to `PatientCaseReportMail`) | `exports/patient-case-report` |
| [ ] | Therapist export case report | `exports/therapist-export-case-report` |
| [ ] | Patient record | `exports/patient-record` |
| [ ] | Patient session report | `exports/patient-session-report` |
| [ ] | Exercise program (with exercise images) | `exports/exercise-program` |

  Start by listing all 11 call sites with `grep -rn "Pdf::\|loadView" app`. Some actions share a template.
- [ ] **9.3** Large exports (patient record, analytics) stay queued, as they are today with `tests/Feature/Exports` and `ExportDownloadUrlController`. Only the render call changes.
- [ ] **9.4** `composer remove barryvdh/laravel-dompdf`. Delete `config/dompdf.php`, `resources/views/exports/**`, and the dompdf font cache. `PdfRenderContractTest` is strict.
- [ ] **9.5** Standard check.

### Phase 10 — Final

- [ ] **10.1** Delete what is left:
  - `resources/views` (should be empty) and `public/css/`
  - `resources/css/booking-public.css`, `public-exercise-share.css`, `filament-panel.css`, `theralink-theme.css` (if plan 7 Stage 9 did not already)
  - their Vite inputs
- [ ] **10.2** Make strict: `BladeFreeGuardTest`, `TranslationSourceGuardTest` (all of `resources/js`), and every count in `scripts/ui-debt.sh` at 0.
- [ ] **10.3** Check that `config/view.php` and the `view:cache` step in the Docker build still work with no views (Laravel needs the config; it does not need any views). Remove the `view:cache` step if it fails on an empty folder.
- [ ] **10.4** Update the docs:
  - `2-repo-structure-backend-frontend.md`: "Laravel = API, sessions, jobs, webhooks, files, page data. React = every UI, including site, mail, and print."
  - `4-docker-build-deploy.md`: the renderer service, Chromium, fonts, and the prerendered error pages.
- [ ] **10.5** Standard check passes in CI. Mark this file **Done**.

---

## 6. Rules while you work

- **Never** add a `.blade.php` file. `BladeFreeGuardTest` counts only go down.
- **Never** put HTML in PHP strings to get around the rule. A PHP class prepares data, and React renders it.
- A mail, PDF, or site block that looks like an app block reuses the kit component (with a `print` or `mail` variant if needed). It does not copy it.
- Every string a person reads comes from `lang/`. Never hard-code it in a template.
- Before changing a page, mail, or PDF, its Phase 0 fixture must exist and pass against the old Blade version.
- One page, mail, or export per commit. The commit message names the Blade view and the CSS deleted.
- Verification is the standard check only. No screenshots and no manual walkthroughs.

## 7. Progress log

Fill this in at the end of each phase with the output of `scripts/ui-debt.sh`.

| Date | Phase | `blade_views` | `view_calls` | `site_css_lines` | `dompdf_refs` | `hardcoded_strings` | Notes |
|---|---|---|---|---|---|---|---|
| | 0 | | | | | | |
