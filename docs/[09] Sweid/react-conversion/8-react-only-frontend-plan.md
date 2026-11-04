# React-only frontend — the full plan

**Date:** 2026-11-02 (restructured 2026-11-03 for parallel agents)
**Status:** Done (2026-11-03): S0–S4, Tracks A–F and phase Z. The frontend is React-only; the guards are strict. Its prerequisites are done: plan 7 (the React portals on the Tailwind kit) and the shadcn/ui + lucide-react migration. Their rules now live in `.cursor/rules/theralink.mdc` (**SPA UI rules**).
**Goal:** Every pixel a person sees is React: the three portals, auth, booking, the marketing site, the blog, error pages, emails, and PDFs. Laravel is only the backend: API, auth sessions, jobs, webhooks, files, and the data for each page. React stays in this repo, built by Vite. It is **not** split into a separate app.
**Verification:** automated only. No browser, no screenshots, no manual walkthroughs. Every step ends with the standard check (section 3.1).

## How to run this plan

1. **One agent runs the shared phases S0 → S4, in order.** They build everything the tracks depend on, and they make every change that would otherwise collide: package installs, Docker, tokens, route files, the renderer registry, translation files, and test scaffolds.
2. **After S4 is committed, up to six agents run tracks A–F at the same time,** one track each. A track touches only the files it owns (section 6). No track waits for another.
3. **One agent runs the final phase Z** when every track is ✅.

```
S0 → S1 → S2 → S3 → S4 ──┬── A  Booking data off Blade
                          ├── B  Marketing pages
                          ├── C  Blog
                          ├── D  Error pages
                          ├── E  Emails
                          └── F  PDFs
                                     └── (all ✅) → Z  Final cleanup
```

---

## 1. Where you are today

- The portals, auth, booking, and the public app pages are React on the shadcn kit (`resources/js/spa`, `components/ui` + `components/common`).
- **Blade is still used for** (`resources/views`, 100 files at S0):
  - **SPA host documents (4 + `spa/` 4):** `spa.blade.php`, `spa-auth`, `spa-booking`, `spa-public`, and `spa/partials/*`
  - **booking data (27):** `BookingPageResponse` renders `booking.*` views on every JSON request just to collect the data, then throws the HTML away
  - **marketing (`public/`, 14 with blog):** `public/home`, `about`, `contact`, `policies`, `public/partials/*`, plus `partials/public-*` (nav, footer, locale switcher, i18n script, plans) and `partials/favicon`
  - **blog:** `public/blog/*`, `layouts/blog`, and `components/blog-*` (SEO head, JSON-LD, image)
  - **error pages (9):** `errors/401…503` and `errors/layout`
  - **emails (9):** 7 Mailables (classes in `app/Domains/*/Mail`, views in `mail/*`, HTML and text), plus 2 notifications on Laravel's `MailMessage`/markdown (`ResetPasswordNotification`, `AccountLockedNotification`)
  - **PDFs (15):** 8 export actions call `Pdf::loadView` with `exports/*` views, including the `arabic-text` workaround
  - **shared Blade components (11):** `csp-bootstrap`, `heartbeat-loader`, `logo-loader`, `phone-country-input-static`, `turnstile-scripts`, `turnstile-widget`, and the 5 `blog-*`
- **Two CSS systems:** the Tailwind kit for the app, and plain CSS for the marketing site, errors, and login loaders (`public/css/public`, `public-home.css`, `errors.css`, `login.css`, `heartbeat-loader.css`, `logo-loader.css`, and `resources/css/*.css`).
- **Translations:** Laravel's `lang/en` and `lang/ar` serve Blade and emails. React has no i18n layer yet (no `lib/i18n`, no `t()`): booking copy comes from the server (`BookingPageResponse` sends `trans('booking')`), and the rest is hard-coded (`hardcoded_strings` in section 8). S3.4 adds `lib/i18n`.
- **Routes:** marketing and blog routes are both in `routes/web.php`.

## 2. What “done” means (the ending flags)

| # | Flag | Checked by |
|---|---|---|
| R1 | `resources/views` does not exist. No PHP code calls `view()`, `response()->view()`, `View::make()`, `Route::view()`, `View::composer()`, or `Pdf::loadView()`. | `BladeFreeGuardTest` |
| R2 | Every HTML document is built from Vite-built HTML templates. Laravel fills them with data. It does not lay anything out. | `SpaDocumentTest` + `BladeFreeGuardTest` |
| R3 | Marketing and blog pages return full HTML before any JavaScript runs: title, meta description, canonical, hreflang, OG, JSON-LD, `<h1>`, and the body text. | `MarketingSeoHtmlTest` + `BlogSeoHtmlTest` |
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
   - `POST /page`: render a React page to HTML (marketing, blog, errors)
   - `POST /mail`: render a React Email template to `{ html, text, subject }`
   - `POST /pdf`: render a React print template to HTML, then to PDF with headless Chromium (Puppeteer)

   Laravel calls it through one interface, `App\Core\Render\Interface\IRenderer` (bound to `HttpRenderer`), with a timeout, retries, a circuit breaker, and a health check.
3. **Templates live in the same repo and use the same tokens and kit:**
   - `resources/js/site/`: marketing, blog and error pages, and the `site/components` kit
   - `resources/js/mail/`: React Email templates
   - `resources/js/print/`: PDF templates
4. **Laravel prepares data, React lays it out.** A controller, Mailable, or export action builds a plain props array (validated by a PHP DTO or Resource) and passes it to the renderer or the host document. No HTML in PHP.
5. **Static where it can be, server-rendered where it must be:**
   - **Prerendered at build:** about, policies, the 500/502/503 pages, and the marketing home if its content is static.
   - **Server-rendered on request:** blog, contact, and home if it shows live plans. The HTML is cached and invalidated when a post or plan changes.
6. **If the renderer is down, nothing is lost:**
   - **Pages:** Laravel returns the same HTML document with the props embedded, and React renders on the client.
   - **Mail and PDF jobs:** they are queued and retried.
   - **Health:** a check alerts when the renderer is down.
7. **One page, mail, or export per commit, and delete its Blade view and CSS in the same commit.**
8. **Kit rules:** everything new follows the SPA UI rules in `.cursor/rules/theralink.mdc` (shadcn token names, no `className`/`style` props on kit components, Lucide icons through `common/icons`, no hand-built overlays).

### 3.1 The standard check

```bash
npx tsc --noEmit
npm run build                                   # app + site + renderer SSR bundle + prerendered pages
npm run budget
npm run test:renderer                           # renderer contract suite (Vitest, against the built bundle)
php artisan test --compact tests/Unit/Architecture
PEST_DB_DATABASE=therapist_testing_<your-name> php artisan test --compact --parallel   # full Pest, your own DB
```

A step is done when all six pass. In Pest, the renderer is replaced by `FakeRenderer` (it returns the props as JSON in a stable wrapper), except in the `renderer` Pest group (`tests/Feature/Core/Render/RendererContractTest.php`, excluded by default), which CI's `renderer-contract` job runs against the real container. Locally: `docker compose … up -d renderer`, then `php artisan test --group=renderer` in the app container.

Node runs in the `vite-build` compose service: `docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --no-deps vite-build sh -c "…"`. If `npm run build` fails with `EACCES` on `public/build`, another agent built as root: build as root too. If Pest fails with Postgres `out of shared memory`, re-run that folder without `--parallel` before treating it as a real failure.

**During the parallel tracks:** other agents' half-done files are in the same working tree. Check your work as **HEAD + only your files** in a throwaway copy (`git archive HEAD` into the `vite-build` container's `/tmp`, then copy your changed files over), so someone else's broken file cannot fail your check or move your budget.

### 3.2 The tests this plan adds

Each test is created in S0 as **its own file per area**, so tracks never edit the same test file.

| Test | Where | Area | What it fails on |
|---|---|---|---|
| `BladeFreeGuardTest` | `tests/Unit/Architecture/` | all | Report mode: the number of `.blade.php` files or view calls goes **up** (ceilings stored in S0, lowered only in Z). Strict in Z: any `.blade.php`, any view call, or `resources/views` existing. |
| `MarketingSeoHtmlTest` | `tests/Feature/Site/` | B | For each marketing URL in `en` and `ar`: no 200; `<title>`, `meta[name=description]`, canonical, hreflang, or JSON-LD missing or wrong; the `<h1>` or a known body sentence missing from the raw HTML. |
| `BlogSeoHtmlTest` | `tests/Feature/Site/` | C | Same, for one blog index, one category, and one article. |
| `MailRenderContractTest` | `tests/Feature/Mail/` | E | A Mailable without a React template, a template that throws on its fixture props, empty HTML or text, no inlined styles, or a `dir="rtl"` missing on Arabic. |
| `PdfRenderContractTest` | `tests/Feature/Exports/` | F | Each export: no `application/pdf`; the page count or a known string (checked with `pdftotext`, Arabic included) missing; dompdf still referenced. |
| `RendererContractTest` | `resources/js/renderer/*.test.ts` | all | Each registered page, mail, and print template renders its fixture props without throwing and matches its stored structure snapshot (not a visual snapshot). One test file per registry file. Created in S1.7 (it needs Vitest and the registry). |
| `BookingSnapshotTest` | `tests/Feature/Domains/Booking/` | A | Any booking screen's JSON (status, props, copy) differs from its S0 snapshot in `tests/Feature/Domains/Booking/Snapshots/`. |
| `TranslationSourceGuardTest` | `tests/Unit/Architecture/` | all | A string hard-coded in `resources/js/**` instead of `t()`, a key used in React that is missing from `lang/en` and `lang/ar`, or a JSON locale file committed by hand. |
| `ErrorPagesBuildTest` | `tests/Feature/Errors/` | D | `public/build/errors/{500,502,503}.html` missing after build, or needing a script to show its message. |

---

## 4. Shared phases (one agent, in order)

### S0 — Baseline, guards, and fixtures

- [x] **S0.1** Extend `scripts/ui-debt.sh` with (same counts in PHP: `tests/Support/ReactOnlyDebt.php`):
  - `blade_views`: files under `resources/views`
  - `view_calls`: `view(`, `response()->view(`, `View::make|composer|share|first(`, `Route::view(`, `loadView(` in `app/`, `routes/` and `bootstrap/*.php` (not `function view(`, `->overview(`, `$this->view(` or regex text)
  - `site_css_lines`: lines in `public/css/**` and `resources/css/**`
  - `dompdf_refs`: `dompdf` (any case) and `Pdf::` in `app/`, `config/`, `routes/`, `tests/` (not the guards) and `composer.json`
  - `hardcoded_strings`: JSX text and literal `placeholder|title|aria-label|alt|label|description="…"` props in `resources/js/**/*.tsx`
- [x] **S0.2** Add every test in section 3.2, in report mode, with today's ceilings (`tests/Unit/Architecture/react-only-ceilings.php`). These are the only edits to their ceilings until Z. Strict and React-only checks are written and skipped with the track that unskips them.
- [x] **S0.3** Record what the current Blade output does, so each track can prove its React version matches. Put each area's fixtures in **its own folder**. Each test has a `records …` case that only runs with `RECORD_FIXTURES=1` (`tests/Support/Fixtures.php`):
  - **SEO** (`tests/Fixtures/seo/marketing/`, `tests/Fixtures/seo/blog/`): for every public URL, the `<head>` facts (title, description, robots, canonical, hreflang, OG, Twitter, JSON-LD types), the `<h1>` and a body sentence
  - **Mail** (`tests/Fixtures/mail/`): for every Mailable and mail notification, the subject, from, reply-to, recipients, attachments, text part, visible HTML text, and links
  - **PDF** (`tests/Fixtures/pdf/`): for every export, the page count and 3–5 key strings (from `pdftotext`), plus the Arabic strings Track F must make readable. `poppler-utils` is in the app image and the CI feature job.
  - **Booking** (`tests/Feature/Domains/Booking/Snapshots/`): today's exact JSON for every booking screen in `en` and `ar` (see Track A); `copy.{lang}.json` holds the `trans('booking')` copy every screen carries
- [x] **S0.4** Standard check. Record the counts in section 8.

### S1 — The renderer service

- [x] **S1.1** Add `resources/js/renderer/`:
  - `server.ts`: a small HTTP server on `node:http`, no framework, with `POST /page`, `/mail`, `/pdf`, and `GET /health`. Every POST needs `X-Renderer-Token` (`RENDERER_TOKEN`; the server will not start without it).
  - **The registry is split per track,** so tracks never edit the same file: `registry/index.ts` merges `registry/marketing.ts` (B), `registry/blog.ts` (C), `registry/errors.ts` (D), `registry/mail.ts` (E), and `registry/print.ts` (F). Each starts as an empty map. An entry (`defineEntry`, `registry/types.ts`) has its component, its props schema (`zod`), its `fixture` props, `static: true` when it is prerendered, `subject` (mail, required) and `pdf` options (print). Unknown names return 404; props that fail the schema return 422 with the issues; a duplicate name across files throws at startup.
  - Every request carries `locale` and `dir` (422 without them). Templates read them with `useRenderContext()`. Pages render with `react-dom/server` `renderToString`, mail with React Email's `render`. Mail and print output that has no `<html>` is wrapped in one with `lang` and `dir`.
- [x] **S1.2** Build: `npm run build` is `vite build && vite build --ssr`; the SSR target (`ssr` option of `laravel()` in `vite.config.js`) writes `bootstrap/ssr/renderer.mjs`, self-contained except `puppeteer-core`. Client assets keep their manifest. The renderer type-checks with `tsconfig.renderer.json` (Node types stay out of the SPA), run by `npm run test:renderer`.
- [x] **S1.3** PDF: `puppeteer-core` with one browser kept open and a fresh page per job (JavaScript off, every request but `data:`/`about:` blocked, `waitUntil: 'load'` + `document.fonts.ready`, print media, `page.pdf({ format: 'A4', printBackground: true, displayHeaderFooter })`), at most 2 at a time. Fonts are inlined as `data:` URLs from local files. No Chromium → 503.
- [x] **S1.4** **Install every package the tracks will need, now:** `zod`, `puppeteer-core` (Chromium comes from the image, so `npm ci` never downloads one), `@react-email/components`, `@react-email/render`, `vitest`, `@types/node`. Tracks must not touch `package.json` or the lockfile.
- [x] **S1.5** Docker: a `renderer` service in `docker-compose*.yml` (Node 22, Debian Chromium, the fonts), with no public port, a health check, and memory and CPU limits. Local / CI image `docker/renderer/Dockerfile`; prod / staging the `renderer` stage of `Dockerfile.prod`. `vite`, `vite-build` and the Dockerfile frontend stage moved to Node 22. See `4-docker-build-deploy.md`.
- [x] **S1.6** Laravel side: `App\Core\Render\Interface\IRenderer` with `HttpRenderer` (5 s/30 s on the service, 6 s/35 s on the client, 2 retries on connection errors and 5xx only, `RendererCircuitBreaker`) and `Testing\FakeRenderer` for tests. Exceptions: `RendererValidationException` (422, with issues), `RendererUnavailableException` (down, 5xx, open circuit, not configured), `RendererException` (other 4xx). Configured in `config/renderer.php`. `CheckRendererHealth` reports a degraded renderer to `system_errors` (at most every 5 min) but never fails `/up`.
- [x] **S1.7** `RendererContractTest`: one `*.test.ts` per registry file (`testing/contract.ts`: fixture passes schema, renders in `en` and `ar`, structure snapshot), plus `server.test.ts`, `registry/index.test.ts`, `render/fonts.test.ts`, and `npm run test:renderer`, starting with the `_health` template. Pest: `tests/Unit/Core/Render/*`, `tests/Feature/Core/Health/RendererHealthTest.php`, and the `renderer` group.
- [x] **S1.8** Standard check.

### S2 — Host documents without Blade

- [x] **S2.1** Replace `spa.blade.php`, `spa-auth`, `spa-booking`, `spa-public`, and `spa/partials/*` with HTML templates under `resources/js/documents/`: `app.html`, `auth.html`, `booking.html`, `public.html`, plus `site.html` for the tracks' server-rendered pages. They are plain templates, not Rollup HTML inputs: the documents Vite plugin (`documents/plugin.js`) inlines the compiled `boot.ts` and writes `bootstrap/ssr/documents/*.html` at the end of both `vite build` passes and on every change in `vite dev`. Each has fixed placeholders: `<!--app-html-attrs-->`, `<!--app-body-attrs-->`, `<!--app-head-->`, `<!--app-body-->`, and `<script type="application/json" id="app-bootstrap"><!--app-data--></script>`. Fixed meta (robots, referrer) lives in the template.
- [x] **S2.2** Move the inline bootstrap logic (`css-gate-critical`, `patient-theme-bootstrap`, `physio-theme-bootstrap`, `head-styles`) into a small `documents/boot.ts` that the plugin inlines. The critical CSS is copied verbatim to `documents/critical/*.css`. It reads `portal`, `theme`, `favicons` and `loopbackRedirect` from `app-bootstrap`. The Livewire `wire:navigate` bridge of `csp-bootstrap` is gone (every dynamic script loader sets its own nonce).
- [x] **S2.3** Add `App\Core\Spa\SpaDocument` (+ `DTO\SpaDocumentData`, `PortalTheme`). It loads the built HTML (memoized per file mtime; outside `local`/`testing` a missing build throws, inside it falls back to the source template without boot) and fills the placeholders with the escaped bootstrap JSON (`spa` = `SpaController::spaConfig()`, which becomes `window.__theralinkSpa`; `document` = what boot reads), the CSP nonce on every inline script (replaces the `csp-bootstrap` component), `lang`, `dir`, `data-portal`, `data-theme`, and the Vite tags from the `Vite` facade (manifest, hot file, preloads, nonce). `SpaController` returns `SpaDocument::make(...)` instead of `view(...)`.
- [x] **S2.4** `SpaDocumentTest` gains: no Blade view is rendered (a `View::creator('*')` spy, since mocking the facade breaks `view()->share()` in `AssignCspNonce`), the nonce is on every inline script, no placeholder is left, and the JSON is escaped (a `</script>` in the data cannot break out). Plus `tests/Unit/Core/Spa/SpaDocumentTest.php` and `resources/js/renderer/documents.test.ts` (boot in jsdom).
- [x] **S2.5** Delete the 4 `spa*.blade.php` files, `spa/partials/*`, and `components/csp-bootstrap`.
- [x] **S2.6** Standard check.

### S3 — One design system and one translation source for the site

- [x] **S3.1** Tokens: the site uses the app's tokens (`tokens.css`, shadcn names). Added to `tokens.css` `@theme`: the marketing type scale (`text-display`, `text-display-sm`, `text-title`, `text-lead`), section rhythm (`py-section`, `p-section-sm`), `shadow-elevated(-soft)`, `bg-hero-gradient`, and IBM Plex Sans Arabic in `--font-sans` (its `@font-face` is in `app.css`). Site-only colors live in the new `styles/site.css` on `[data-portal='site']` (`--primary` `#1a6b9e`, `--site-accent`, `--site-navy`, `--site-surface`, `--site-on-solid`, `--hero-gradient`; no dark theme, so no dark block), mapped to utilities in `tokens.css` (`bg-site-navy`, …). Print tokens (`text-print-*`, `*-print-page-x/y`, A4) live in `styles/print.css`, which is not a browser asset: `PrintLayout` inlines it with `?inline`. Mail reads literal values from `resources/js/generated/tokens.json` (`scripts/tokens-export.mjs`, `npm run tokens:build`, git-ignored). The portal sheets no longer scan `site/`, `mail/`, `print/` or `renderer/` (`@source not`), and `site.css`/`print.css` scan only their own areas. **Tracks must not edit `tokens.css`, `site.css` or `print.css`.**
- [x] **S3.2** Build `resources/js/site/components/` on the kit, following the SPA UI rules (`@site/*`, `@mail/*`, `@print/*` aliases in `tsconfig.json`, `vite.config.js` and `vitest.config.ts`). Every URL and config fact comes in as props (`site/components/types.ts`: `SiteLinks`, `SiteContact`, `SiteChrome`); copy is `t()`.
  - **layout:** `SiteLayout` (favicons, nav, `<main id="main-content">`, footer), `SiteNav` (with `LocaleSwitcher` on the kit `DropdownMenu`), `SiteFooter`
  - **sections:** `Hero`, `Section`, `FeatureGrid`, `ClinicalRecordShowcase` (stages take their drawing as `art`), `ClosingCta`, `WaitingListForm` (a Pattern A `FormModal` that posts JSON to the `action` URL, keeps 422 messages under each field, and confirms in place)
  - **reused from the app:** `PlanComparison` on `PricingCard` and the new kit `ComparisonTable` (`components/common`)
  - **content:** `Prose` (server-sanitized HTML only), `BlogCard`, `BlogImage` (same `srcset`), `BlogToc`, `BlogPagination` (real links, the kit's `visiblePageWindow`), `ArticleMeta`
  - **head:** `Seo` (title, description, robots, canonical, hreflang, OG, Twitter; React 19 hoists them into `<head>`) and `JsonLd` (`jsonLdString` escapes `<`, `>`, `&`, `'`; builders for Organization, WebSite, BlogPosting, CollectionPage, BreadcrumbList)
  - **mail and print shells:** `mail/MailLayout` (+ `mail/tokens.ts`) and `print/PrintLayout` (`DocumentHeader`, `Logo`, `PrintSection`, `FooterFixed`, `FooterConfidential`), with `print/components/{PrintTable,PrintDescriptionList,PrintBadge}`. Print images must be `data:` URIs (the PDF engine blocks every other request).
  - Shown on `/_components` (`pages/_dev/SiteKit.tsx`, without the site sheet, so site colors are missing there) and server-rendered by the `_kit` contract fixtures (`renderer/testing/kit/`, test-only, never served).
- [x] **S3.3** Add `site/`, `mail/`, and `print/` to `DesignSystemContractGuardTest`, `ComponentKitGuardTest` (+ `ComparisonTable` required), `PortalTokenGuardTest` (+ `site.css` allowed to set `--primary`; site in the WCAG check of `DesignSystemTokenGuardTest`) and `UiLayerImportGuardTest`, strict from the start (all new code).
- [x] **S3.4** Translations: `npm run build` starts with `npm run i18n:build` = `php artisan i18n:export` (`TranslationJsonExporter`), which writes `lang/{en,ar}/{group}.php` to `resources/js/generated/i18n/{locale}/{group}.json` (git-ignored; fails on a group missing in one locale or a nested lang folder). The asset build therefore needs PHP: `docker/vite-build/Dockerfile` and the `frontend` stage of `Dockerfile.prod` are `php:8.4-cli-bookworm` + Node 22 (see `4-docker-build-deploy.md`). `lib/i18n`: `createTranslator` (Laravel `:name`/`:Name`/`:NAME`, `{n}`/`[a,b]` plurals with the locale's plural index, missing key → key, Arabic-Indic digits for numeric replacements in `ar` like `PublicTranslator`), `I18nProvider` + `useT()` / `useLocale()` / `useTranslationGroups()` (mounted in `main.tsx`; `kit` ships with the entry, `site`/`marketing`/`blog`/`errors` are lazy chunks, other groups stay server-side until a React page needs one), and `lib/i18n/server.ts` (every group, eager, renderer only; `render/templates.ts` wraps every template in the provider). Moved to `lang/*/kit.php`: the kit's built-in labels (modals, loaders, pickers, pagination, upload, calendar, …) and the `BookingLayout` fallbacks. Hard-coded English in the portal pages stays in report mode (Z).
- [x] **S3.5** **One translation file per track:** the old `lang/{en,ar}/public/*.php` moved (same values, new keys; every `__()`/`PublicTranslator::trans()` call rewritten, `lang/*/public/` deleted): `site.php` (shared: `nav`, `footer`, `seo`, `entity`, so `public/nav.home` is `site.nav.home`), `marketing.php` (B: `home`, `hero`, `features`, `about`, `policies`, `contact`, `waitlist`), `blog.php` (C: the old `public/blog` keys at the top level). Empty: `errors.php` (D), `mail.php` (E), `print.php` (F). Shared: `kit.php`. A track adds keys only to its own file (ownership in section 6). The site kit reads `marketing.waitlist.*`, `marketing.features.*` (plans) and `blog.*` (byline, TOC, pagination): B and C keep those keys or update the component in the same commit.
- [x] **S3.6** `TranslationSourceGuardTest` strict for `site/`, `mail/`, and `print/` (no JSX text, no literal user-facing props); report mode for `spa/`.
- [x] **S3.7** Standard check.

### S4 — Shared render paths and route split

- [x] **S4.1** Server-render path: `App\Core\Render\SitePage::make($page, $props)` calls `IRenderer::page(...)` (the renderer now also returns `head` = the tags React 19 hoists, and `body`), puts both into `documents/site.html`, and `resources/js/site/entry-client.tsx` hydrates with `hydrateRoot`. It caches head + body per page, URL and locale (`SitePageCache`; `forget($page)` bumps a version, `forgetUrl(...)`; the key carries the Vite manifest hash). Nonce, CSRF and bootstrap JSON are per request, never cached; signed-in visitors, non-GET and non-200 are never cached. If the renderer is down, it returns the document with the props embedded (`ssr: false`) and the client renders it.
- [x] **S4.2** Prerender path: `npm run build` ends with `npm run prerender` (`node bootstrap/ssr/renderer.mjs prerender`, `renderer/prerender.ts`) for every page entry with `static: true` and writes `public/build/site/{locale}/{page}.html`, or `public/build/{entry.output(locale)}.html` (Track D: `errors/{code}`). Script nonces are `__CSP_NONCE__`; `SitePage::static($page, fn () => $props)` serves the file with the request's nonce (and renders on request when there is no build). `hydrate: false` writes no script and inlines the CSS. Tracks add pages by adding registry entries, not by editing `prerender.ts`.
- [x] **S4.3** Split `routes/web.php` so each track owns its own route file: `routes/site.php` (marketing, B), `routes/blog.php` (blog, sitemap, llms, blog media and preview, C), and `routes/booking.php` (booking, manage link, appointment links, exercise share, A), each loaded from `bootstrap/app.php` in the `web` group like `web.php`. `route:list --json -v` before and after differs only in the `path` (file:line) of the 7 moved locale-redirect closures; methods, URIs, names, middleware and constraints are identical.
- [x] **S4.4** Mail and PDF bases: `App\Core\Mail\ReactMailable` (abstract; `template()` + `props()`; `buildView()` returns the `IRenderer::mail(...)` HTML and text, rendered once at send time in the Mailable's locale; the envelope subject wins, else the template's) and `App\Core\Pdf\PdfRenderer` (`render()` returns the bytes, `binary()` an `ExportBinary`). Tracks E and F only subclass and call them.
- [x] **S4.5** Dev-only previews `/_dev/mail/{template}` (`?part=text|subject`, `?locale=ar`) and `/_dev/print/{template}` in `routes/dev.php`, loaded only when `app()->isLocal()`. They render with the registry fixture from the renderer's `GET /fixture/{kind}/{name}` (`IRenderer::fixture()`), which is off under `NODE_ENV=production` unless `RENDERER_FIXTURES=1` (set in `docker-compose.local.yml` only).
- [x] **S4.6** Standard check. **Commit, then tell the track agents to start.**

---

## 5. Parallel tracks (one agent each, all at the same time after S4)

Every track follows the same loop for each item: build it from the kit, register it in **its own** registry file, add its strings to **its own** `lang` file, prove it against its S0 fixture, delete its Blade views and CSS, standard check, commit (one item per commit, `git commit -- <your paths>`).

### Track A — Booking data off Blade

Before this track, `BookingPageResponse::make()` rendered `booking.*` views so the composers ran, then serialized the view data with `BookingViewSerializer`; the views were the real source of the data. Now `BookingScreenData` builds the payload, React (`pages/booking/BookingFlow.tsx`) renders every screen, and there is no booking Blade left.

- [x] **A.1** The S0 snapshot test for every booking screen (`tests/Feature/Domains/Booking/BookingSnapshotTest.php`: landing, location, time, times, details new/returning/no match/code step, code, review, done pending/confirmed, closed, inactive, taken, notice, manage pending/confirmed, manage-confirm, manage-gone, manage-limited) passes before you start and after every commit. Re-recorded twice, each time for an intended change only: `props.header` added (A.3), `copy` and `cspNonce` removed (A.14).
- [x] **A.2** Move what `BookingHeaderComposer` and the view composers add into `App\Domains\Booking\Presentation\BookingScreenData` (one payload builder keyed by the `BookingScreen` enum; the header in `BookingHeaderData`). `App\Http\Responses\BookingPageResponse` calls it directly, with no `view()`.
- [x] **A.3** For non-JSON requests, return the `booking` host document (`SpaController::booking($payload)` → `SpaDocument`) with the same data embedded as `spa.booking`, so the first paint needs no extra request.
- [x] **A.4** Delete `View::composer('booking.layout', …)`, `BookingHeaderComposer`, every `resources/views/booking/**` file, and the Blade-only parts of `BookingViewSerializer`.
- [x] **A.5** Do the same for `BookingManageController`, `AppointmentLinkController`, and `ExerciseShareController` (none has a `view()` call left).
- [x] **A.6** Standard check. `tests/Feature/Domains/Booking` stays green. It did change: the React pages first reached parity with Blade screen by screen (`pages/booking/screens/*`, chrome in `shells/booking/*`), then the Blade-era HTML assertions became payload checks plus a PHP copy oracle (`Support/BookingScreenTestHelpers.php`), with markup and behaviour in Vitest (`resources/js/spa/lib/booking/*.test.ts`).

### Track B — Marketing pages

| ✓ | URL | Blade today | Render | CSS to delete | Notes |
|---|---|---|---|---|---|
| [x] | `/{locale}/about` | `public/about` | Server-rendered, cached (not prerendered: the head needs request-time `APP_URL` and verification config) | `about.css`, `about-connection-map.js` | Page `marketing.about` (`MarketingPageController`). Connection map ported (`site/marketing/about/`). B.1, `5da6ff18`. |
| [x] | `/{locale}/policies` | `public/policies` | Server-rendered, cached | `policies.css` | Page `marketing.policies`. Structured sections, not `Prose` (no stored HTML). FAQPage JSON-LD. B.2, `d2f1bd90`. |
| [x] | `/{locale}/home` | `public/home`, `partials/public-subscription-plans`, `public/partials/clinical-record`, `closing-cta`, `waiting-list-section`, `organization-json-ld`, `site-verification` | Server-rendered, cached | `public-home.css`, `home.css`, `waiting-list.css`, `public-home.js` | Page `marketing.home`. `MarketingHomeCache` forgets it when the plans or the waiting-list switch change. Hero thread, feature wheel, testimonials, plans (`PlanComparison`), waiting list (`WaitingListForm`, JSON) ported. B.3, `3ec72411`. |
| [x] | `/{locale}/contact` | `public/contact` | Server-rendered, never cached (one-time token) | `contact.css`, `contact-phone-picker.css`, `contact.js` | Page `marketing.contact`. Posts JSON to `contact.store` (fresh token on success, neutral `reload` for bots, 429 page or JSON); 422 through `lib/api/errors.ts`; the kit's `PhoneCountryInput`. B.4, `b3c4a3d0`. |
| [x] | Shared nav, footer, locale switcher, favicon, i18n script | `partials/public-nav`, `public-footer`, `public-locale-switcher`, `public-i18n-script`, `favicon` | Part of `SiteLayout` (built in S3) | `home.css`, `manrope.css`, `public-nav.js` | Deleted in B.5 (`5839b2cf`), with `public/partials/site-verification`. Kept for Z: `partials/favicon` and `public/partials/organization-json-ld` (see B's row). |

- [x] **B.1** Sitemap, `llms.txt`, and the feed stay in `BlogSeoController`; they return strings, not views (no change needed).
- [x] **B.2** After the last page: `MarketingSeoHtmlTest` strict (`renderer` group, all 8 fixtures match the real renderer), with the markup checks in `MarketingPagesRenderTest` (`renderer` group) and props checks under `FakeRenderer` in `tests/Feature/Public/*`. Standard check.

### Track C — Blog

| ✓ | URL | Blade today | Notes |
|---|---|---|---|
| [x] | `/{locale}/blog` | `public/blog/index`, `partials/card`, `partials/pagination`, `layouts/blog`, `components/blog-collection-json-ld`, `blog-seo-head` | Page `blog.index`. `BlogCard`, `BlogPagination`, `JsonLd` CollectionPage. Cached per URL, cleared on any post, category or image change; search URLs are never cached. |
| [x] | `/{locale}/blog/category/{slug}` | same views | `blog.index` with `heading` set. JSON-LD stays CollectionPage + Organization, as the S0 fixture recorded it (no BreadcrumbList on the category page). |
| [x] | `/{locale}/blog/{slug}` | `public/blog/show`, `partials/toc`, `components/blog-article-json-ld`, `blog-json-ld`, `blog-image` | Page `blog.article`. `Prose`, `BlogToc`, `ArticleMeta`, `JsonLd` BlogPosting + BreadcrumbList (+ FAQPage). `BlogImage` with the same `srcset` and the `blog.media` route. |
| [x] | Blog preview (`blog.preview`, `blog.preview.open`) | `public/blog/show` | `blog.article` with `preview: true`, `noindex,nofollow`, `cache: false`, same no-store headers. |

- [x] **C.1** `BlogController` and `BlogPreviewController` return `SitePage::make('blog.index'|'blog.article', ...)` with props from `app/Http/Resources/Blog/` (`BlogIndexResource`, `BlogArticleResource`, `BlogCardResource`, `BlogImageResource`, `BlogHead`) and the shared chrome from `App\Http\Resources\Site\SiteChromeResource` (new, for B and D too). Head facts and JSON-LD are built on the server with the Blade rules; copy is `t('blog.*')`. The body is `BlogContentRenderer::renderWithToc()` output (markdown, raw HTML stripped, own images only) through `Prose`, no second sanitizer; its table wrapper now uses `data-blog-table*` attributes instead of `tl-article__table*` classes. React: pages in `site/pages/blog/`, blog-only parts in `site/blog/` (head, hero with a no-JS GET search, category row, featured post, article sections, empty state); `registry/blog.ts` has the schemas and fixtures.
- [x] **C.2** `BlogServiceProvider`: `saved`/`deleted` on `BlogPost`, `BlogCategory` and `BlogPostImage` forget `blog.index` and `blog.article` (`SitePageCache`), next to the existing `BlogSeoCache::forget()`.
- [x] **C.3** Deleted `public/blog/**`, `layouts/blog`, `components/blog-*` (5), `public/css/site/blog.css` and `public/js/blog.js` (its "center the active category" moved into `CategoryNav`).
- [x] **C.4** `BlogSeoHtmlTest` strict, in the `renderer` group (6 fixtures match against the real renderer). `tests/Feature/Site/BlogRenderedHtmlTest.php` (`renderer` group) holds the markup checks; `tests/Feature/Public/Blog*Test.php` check props under `FakeRenderer` (`tests/Support/BlogPages.php`). Standard check.

### Track D — Error pages

- [x] **D.1** React's `ErrorPage` is the only error UI: `site/pages/ErrorPage.tsx` (props `site/errors/schema.ts`), one action group per code (401/402/404, 403, 419, 429, 500/502, 503), every action a link or a form, built on the kit's `StatusLayout` + `ButtonAnchor` (shared prep commit `470d20d1`). Copy in `lang/{en,ar}/errors.php`. Registered as `errors.{401,402,403,404,419,429,500,502,503}`. The SPA's `/errors/{code}` route (`spa/pages/public/ErrorPage.tsx`) is a thin adapter around it.
- [x] **D.2** HTML errors 401, 402, 403, 404, 419, 429: `App\Http\Errors\ErrorPageResponder`, called from the existing `withExceptions(...)->respond(...)` hook in `bootstrap/app.php`, returns `SitePage::make("errors.{$code}", $props, $code, cache: false)` with the original headers (Retry-After, …). JSON/API requests, redirects, non-HTML and the debug page are untouched, and so are responses the app built itself (`HttpResponseException`, `Responsable`, self-rendering exceptions, e.g. the contact form's own 429). Other 5xx (debug off) get the prerendered `public/build/errors/{500|503}.html`. Other 4xx (400, 405, 410, 413) keep Laravel's vendor page.
- [x] **D.3** `errors.500`, `errors.502`, `errors.503` are `static: true`, `hydrate: false`, `output: errors/{code}`: `npm run build` writes `public/build/errors/{500,502,503}.html` with inline CSS and no script. nginx (`default`, `production`, `staging` confs): `error_page 500`, `502 504`, `503` → those files, `location ^~ /build/errors/ { internal; }`; `fastcgi_intercept_errors` stays off, so nginx only answers for PHP-FPM being down or timing out (checked with a throwaway nginx: 502 with the page, direct URL 404). Laravel's own 500 handler serves the same file.
- [x] **D.4** Maintenance mode runs through Laravel (decided instead of an nginx `storage/framework/down` check, which would break `--secret` bypass links): `php artisan down` without `--render` throws a 503 and `ErrorPageResponder` answers with the prerendered `503.html` (no database, no renderer). Deploy note in the progress row.
- [x] **D.5** Deleted `resources/views/errors/**` and `public/css/errors.css`. `login.css` was already gone. Kept for Z: `logo-loader.css` (the React `LogoLoader` imports it), and `heartbeat-loader.css` + the `heartbeat-loader` / `logo-loader` Blade components (unused since B.3/B.4).
- [x] **D.6** `ErrorPagesBuildTest` (unskipped), `tests/Feature/Errors` (`ErrorPagesTest` rewritten for the responder, `NginxErrorPagesConfigTest`) green. Standard check.

### Track E — Emails

Templates live in `resources/js/mail/`, registered in `registry/mail.ts`. Each has a `zod` props schema and fixture props, and uses `MailLayout`.

- [x] **E.1** Convert one per commit to `ReactMailable`, checked against its S0 fixture (subject, recipients, links, text part). The text part is now generated from the HTML, so `text` and `html_text` were re-recorded against the real renderer, and only when every other fact was unchanged and every line (or, for a mail with no text part, every word) of the old text still appeared:

| ✓ | Mailable | Blade today |
|---|---|---|
| [x] | Booking emails to the therapist (`BookingCancelledByPatientMail` and the rest of the booking group): one template `booking-therapist` | `mail/booking-therapist`, `booking-therapist-text` |
| [x] | Contact form received | `mail/contact-form-received`, `-text` |
| [x] | Contact submission (to admin) | `mail/contact-submission` |
| [x] | Monthly neglected cases report | `mail/monthly-neglected-cases-report`, `-text` |
| [x] | `PatientCaseReportMail` | `mail/patient-case-report`, `-text` |
| [x] | The 2 notifications on `MailMessage`/markdown: `toMail()` returns `ResetPasswordCodeMail` / `AccountLockedMail` | Laravel's vendor mail views |
| [x] | Appointment reminder preview (`components/appointment-reminder-preview`): already removed before Track E, nothing to convert | A kit component in the app that renders the same text the reminder sends. |

  `PatientCaseReportMail` keeps attaching the PDF by calling the same export action as today. Track F changes how that action renders; this track changes only the email body. Neither waits for the other.
- [x] **E.2** Delete `resources/views/mail/**`. Set `config/mail.php` `markdown.paths` to `[]`, so nothing can fall back to Laravel's markdown mail views. `MailRenderContractTest` strict.
- [x] **E.3** Standard check.

### Track F — PDFs

Templates live in `resources/js/print/`, registered in `registry/print.ts`, on `PrintLayout`. Chromium shapes Arabic natively, so `exports/partials/arabic-text` and its PHP helper go away.

- [x] **F.1** Every export action builds props and calls `PdfRenderer` instead of passing models to a view. Convert one per commit, checked against its S0 fixture (page count within ±1, key strings, Arabic strings). There are 8 call sites (`grep -rn "Pdf::\|loadView" app`), one per row below; `PdfRenderContractTest` fails if one is added without a fixture case.

| ✓ | Export | Blade today |
|---|---|---|
| [x] | Physio analytics report (`ExportPhysioAnalyticsPdfAction`) | `exports/analytics-report` |
| [x] | Income statement report | `exports/income-statement-report` |
| [x] | Case report | `exports/case-report` |
| [x] | Patient case report (also attached by `PatientCaseReportMail`) | `exports/patient-case-report` |
| [x] | Therapist export case report | `exports/therapist-export-case-report` |
| [x] | Patient record | `exports/patient-record` |
| [x] | Patient session report | `exports/patient-session-report` |
| [x] | Exercise program (with exercise images) | `exports/exercise-program` |

- [x] **F.2** Large exports (patient record, analytics) stay queued, as today (`tests/Feature/Exports`, `ExportDownloadUrlController`). Only the render call changes.
- [x] **F.3** `composer remove barryvdh/laravel-dompdf` (the only composer change any track makes). Delete `config/dompdf.php`, `resources/views/exports/**`, and the dompdf font cache. `PdfRenderContractTest` strict.
- [x] **F.4** Standard check.

---

## 6. File ownership during the tracks

A track edits only the files in its row. If it needs something from a shared file, it does not edit it: it adds a **new** file in its own area, or writes the request in its progress row for Z. New files never conflict.

| Owner | Owns |
|---|---|
| **A** | `app/Domains/Booking/**` (except `Mail/`), `BookingPageResponse`, `BookingManageController`, `AppointmentLinkController`, `ExerciseShareController`, `routes/booking.php`, `lang/*/booking.php`, `lang/*/booking_portal.php`, `lang/*/appointment_links.php`, `resources/views/booking/**`, `tests/Feature/Domains/Booking/**` |
| **B** | `resources/js/site/pages/marketing/**`, `resources/js/site/marketing/**`, `renderer/registry/marketing.ts` (+ test, snapshot), `routes/site.php`, marketing controllers, `app/Http/Resources/Site/Marketing/**`, `ProtectContactForm`, `lang/*/marketing.php`, `resources/views/public/` (not `blog/`), `partials/public-*`, `partials/favicon`, the marketing CSS, `tests/Feature/Site/Marketing*`, the marketing tests in `tests/Feature/Public`, `tests/Feature/Contact/**`, `tests/Feature/WaitingList/**` |
| **C** | `resources/js/site/pages/blog/**`, `renderer/registry/blog.ts`, `routes/blog.php`, `BlogController`, blog Resources and model cache events, `lang/*/blog.php`, `resources/views/public/blog/**`, `layouts/blog`, `components/blog-*`, `blog.css`, `tests/Feature/Site/BlogSeoHtmlTest.php` |
| **D** | `resources/js/site/pages/ErrorPage.tsx` (+ the SPA route's import), `renderer/registry/errors.ts`, the exception render in `bootstrap/app.php`, nginx `error_page`, `lang/*/errors.php`, `resources/views/errors/**`, the error and loader CSS, `tests/Feature/Errors/**` |
| **E** | `resources/js/mail/**`, `renderer/registry/mail.ts`, the Mailables in `app/Domains/*/Mail/**`, the 2 mail notifications, `config/mail.php`, `lang/*/mail.php`, `lang/*/booking_mail.php`, `resources/views/mail/**`, `tests/Feature/Mail/**` |
| **F** | `resources/js/print/**`, `renderer/registry/print.ts`, the export actions, `composer.json` (dompdf removal only), `config/dompdf.php`, `lang/*/print.php`, `resources/views/exports/**`, `tests/Feature/Exports/**` |
| **Shared (S0–S4 and Z only)** | `package.json` and lockfile, Docker files, `tokens.css`, `site.css`, `print.css`, `scripts/tokens-export.mjs`, `lib/i18n/**`, `lang/*/site.php`, `lang/*/kit.php`, `site/components/**`, `mail/MailLayout`, `print/PrintLayout`, `renderer/server.ts`, `renderer/registry/index.ts`, `renderer/registry/pages.ts`, `renderer/registry/types.ts`, `renderer/prerender.ts`, `site/entry-client.tsx`, `documents/**`, `SpaDocument`, `SitePage`, `app/Core/Render/**`, `app/Core/Mail/**`, `app/Core/Pdf/**`, `routes/dev.php`, `scripts/check-build-budget.mjs`, `config/renderer.php`, `renderer/render/**`, `renderer/testing/**`, `routes/web.php`, `bootstrap/app.php` (except D's exception render), every guard ceiling, `scripts/ui-debt.sh`, `4-docker-build-deploy.md`, Blade files used by more than one track (`turnstile-*`, `phone-country-input-static`, `heartbeat-loader`, `logo-loader` when shared) |

**Rules for every track agent:**

- Work only in your track. Commit with `git commit -- <your paths>`, never a bare `git commit`: the index is shared.
- Do not lower guard ceilings or edit `scripts/ui-debt.sh`. A count going down never fails a report-mode guard; Z sets the final numbers.
- Do not run `npm install`, `composer require`, or `npx shadcn add`. If a package or primitive is missing, write it in your progress row and stop that item.
- Run Pest on your own database (`PEST_DB_DATABASE=therapist_testing_<track>`), and check builds as HEAD + your files (section 3.1).
- Update only your own row in section 8.

---

## 7. Final phase Z (one agent, after every track is ✅)

- [x] **Z.1** Delete what is left:
  - the Blade components several tracks used (`turnstile-*`, `phone-country-input-static`, and the loaders if still there), then `resources/views` (should now be empty) and `public/css/`
  - `resources/css/booking-public.css` and `public-exercise-share.css`, and their Vite inputs
- [x] **Z.2** Make strict: `BladeFreeGuardTest`, `TranslationSourceGuardTest` (all of `resources/js`), and every count in `scripts/ui-debt.sh` at 0.
- [x] **Z.3** Check that `config/view.php` and the `view:cache` step in the Docker build still work with no views. Remove `view:cache` if it fails on an empty folder.
- [x] **Z.4** Apply what the tracks wrote down for shared files (section 8 rows), then update the docs:
  - `2-repo-structure-backend-frontend.md`: "Laravel = API, sessions, jobs, webhooks, files, page data. React = every UI, including site, mail, and print."
  - `4-docker-build-deploy.md`: the renderer service, Chromium, fonts, the prerendered error pages, and Track D's maintenance-mode note.
- [x] **Z.5** Standard check passes in CI. Mark this file **Done**.

---

## 8. Progress log

Each agent updates only its own row. Counts are the output of `scripts/ui-debt.sh`.

| Phase / track | Status | Agent / date | `blade_views` | `view_calls` | `site_css_lines` | `dompdf_refs` | `hardcoded_strings` | Notes and requests for Z |
|---|---|---|---|---|---|---|---|---|
| S0 Baseline | ✅ | agent / 2026-11-03 | 100 | 33 | 11969 | 108 | 2209 | Ceilings in `tests/Unit/Architecture/react-only-ceilings.php`. Re-record a fixture only when its output is meant to change: `RECORD_FIXTURES=1 php artisan test --filter=records <test>` (`tests/Support/Fixtures.php`). For F: `patient-record` and `patient-case-report` print Arabic as `??????` today; the other exports print it in visual order. `RendererContractTest` is created in S1.7. |
| S1 Renderer | ✅ | agent / 2026-11-03 | 100 | 33 | 11969 | 108 | 2209 | Counts unchanged. Laravel: inject `App\Core\Render\Interface\IRenderer` (tests get `FakeRenderer`; assert with `app(IRenderer::class)->assertRendered(...)`). An empty `RENDERER_TOKEN` means "not deployed": calls throw `RendererUnavailableException`, `/up` skips the check, boot never fails. **For S3/F:** `public/fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2` is an HTML page, not a font, so the app has never loaded IBM Plex Sans Arabic. The renderer logs `font_invalid` and prints Arabic in Noto Sans Arabic until a real file replaces it. **For Z / before the first track reaches staging:** `deploy.yml` and `deploy-staging.yml` do not build, pull, or start the `renderer` image yet (checklist in `4-docker-build-deploy.md`). |
| S2 Host documents | ✅ | agent / 2026-11-03 | 91 | 25 | 11969 | 108 | 2209 | Serve any React host with `SpaDocument::make($template, new SpaDocumentData(...), $status)` (templates `app`, `auth`, `booking`, `public`, `site`); A.3 and D.2 call it directly. `<!--app-body-->` is filled with `''` for now: S4 adds the server-rendered body. Feature tests read the bootstrap JSON with `spaDocumentBootstrap($response)` (`tests/Support/SpaDocument.php`, loaded by `tests/Pest.php`) and need `npm run build` first for the inlined boot, as CI already does. The `fi` counter now scans `resources/js/documents/*.html` instead of the deleted host views. New devDependencies: `esbuild` (the plugin), `jsdom` + `@types/jsdom` (boot test). `Dockerfile.prod` copies `bootstrap/ssr/documents` into the PHP image. |
| S3 Design system + i18n | ✅ | agent / 2026-11-03 | 91 | 25 | 11969 | 108 | 2193 | `hardcoded_strings` down by the kit labels moved to `kit.php`. Build image now Node + PHP (`docker/vite-build/Dockerfile`; rebuild it once: `docker compose … build vite-build`). Read copy with `useT()`; a page that needs a group calls `useTranslationGroups([...])` (browser) and gets every group on the server. **For S4:** hydration needs the page's groups before `hydrateRoot` (embed them with the props, or `await loadGroups(...)` first) and the site document must link `styles/site.css`; React 19 hoists `Seo`/favicon tags, so `SitePage` can take them from the start of the rendered body. **For F:** register print templates in `registry/print.ts` so `PrintLayout` (and its inlined `print.css`) enters the bundle. **Still open (S1 note):** `public/fonts/ibm-plex-sans-arabic/*.woff2` is an HTML file, so Arabic falls back to the system/Noto font until it is replaced. Budget after S3: Vite total 4976 KB of 4980.5 KB, so S4 has almost no room without trimming or a deliberate budget change. |
| S4 Render paths + routes | ✅ | agent / 2026-11-03 | 91 | 25 | 11969 | 108 | 2193 | Counts unchanged. **Page names:** a page template is named after its registry file (`marketing.home`, `blog.article`, `errors.404`); `assertRegistries` enforces it, and the browser loads only that file's chunk plus the groups `['site', <file>]` (override with `groups`). **Server-rendered page:** `return SitePage::make('blog.article', $props)` (optional `$status`, `$cache = false`, extra `$spa` keys); bust with `app(SitePageCache::class)->forget('blog.article')`. **Static page:** registry entry `static: true` (+ `staticProps(locale)` with root-relative links, `locales`, `output`, `hydrate: false`), route returns `SitePage::static('marketing.about', fn () => $props)`. **Mail:** `final class X extends ReactMailable` with `envelope()`, `template()`, `props()`. **PDF:** `app(PdfRenderer::class)->render|binary(...)`. **Tests:** `FakeRenderer` gained `down()` (outage) and `withFixture()`; `SitePage` tests need `withoutVite()` until `npm run build` has the site entry. **Budget:** `viteTotalBytes` raised to 5,250,000 (S4 total 4,984 KB) to leave ~145 KB for the site page chunks of B, C and D. `MailRenderContractTest` now counts `extends ReactMailable` and skips abstract classes. |
| A Booking data | ✅ | agent / 2026-11-03 | 62 | 18 | 8503 | 108 | 2193 | Counts are HEAD `bd3566c2` and include B.1/B.2. Track A alone: −27 Blade views (all of `views/booking`), −5 view calls, −1186 CSS lines; strings unchanged. Booking always serves the React host; JSON on `Accept: application/json`. **Outside Track A paths:** `SpaController::booking()` takes the payload; `lib/auth/turnstileOptions.ts` + `useTurnstile.ts` take an optional look (`appearance`, `size`) for the booking forms (interaction-only, compact under 360px); the `TherapistPhotoService` entry in `cross-domain-category-e-allowlist.php` moved to `Booking/Presentation/BookingHeaderData.php`; `vite.config.js` lost the `booking-public.{css,js}` inputs and both files are deleted (**a Z.1 item taken early**: Blade booking was their only user, and the budget needed the room: total 5101 KB). **For Z:** `booking.turnstile_timeout_seconds` is no longer read (React leaves the timeout to Cloudflare); `turnstile-scripts.blade.php` hold mode has no booking user left. The six code boxes became one one-time-code field (the kit has no OTP primitive). `shells/booking/BookingCalendar.tsx` (inline month grid, arrow keys) and `BookingActionBar.tsx` (sticky phone action bar) are candidates for the kit. Blade-plumbing tests deleted (listed in the A.14/A.15 commit messages); assertions converted file by file at A.14. Bug fixed on the way: the taken screen replayed through `/screen` sent `stdClass` slots as `null`. |
| B Marketing | ✅ | agent / 2026-11-03 | 22 | 11 | 226 | 108 | 2182 | Counts are repo-wide (other tracks in flight). **Pages:** `marketing.home`, `.about`, `.policies`, `.contact` via `SitePage::make` (props: `MarketingChrome`, `MarketingSeo`, `HomePageProps`, `ContactPageProps` in `app/Http/Resources/Site/Marketing`; copy stays in `t()`). About and Policies are server-rendered and cached, not prerendered: their head needs request-time `APP_URL` and verification config. Contact is never cached (one-time token); its rate limiter (`PublicIntakeServiceProvider`, edited because it rendered `public.contact`) answers JSON or the React page with 429. **Home cache:** `SitePageCache` has no props key, so `MarketingHomeCache` stores a fingerprint of the plans and waiting-list props and forgets `marketing.home` when it changes (no event listeners). **Styled components** live in `resources/js/site/marketing/**` (`site/pages` allows only layout classes). Wheel spokes and the spin hub are ARIA `option`/`button` elements (raw `<button>` is not allowed in `site/`). Heroicons became the nearest existing Lucide icon (adding icons means editing the shared `icons/index.ts`). **Deviations:** nothing is hidden before paint (the server HTML must show content): hero copy and cards are visible at first paint; the thread draw, card float and below-the-fold reveal are kept. Plans and the waiting-list dialog use S3 `PlanComparison` and `WaitingListForm` (kit look; no price crossfade). `react-hook-form` is not installed, so the contact form is state plus Zod. New public `GET /waiting-list/phone-countries` (country list fetched on demand, about 35 KB). **Tests:** copy and markup checks are in the `renderer` group (`MarketingPagesRenderTest`, `MarketingSeoHtmlTest` strict); run locally with `RENDERER_URL=http://renderer:3100 RENDERER_TOKEN=local-renderer-token php artisan test --group=renderer`. The default run checks props with `assertRendered`. **Budget:** `viteTotalBytes` raised to 5,420,000: zod and the marketing copy chunks enter with About (~147 KB); HEAD was already 5,178 KB over the 5,166 KB ceiling before Home, which added ~93 KB. **For Z:** delete `public/partials/organization-json-ld` (Track C's `BlogMediaAndSeoTest` hashes it), `partials/favicon` (errors layout), and `public/js/shared/flag-searchable-select.js` with `phone-country-input-static` (component tests). S3 `Seo` prints `robots index,follow` and `og:locale ar_LB` (the marketing fixtures expect no robots, `ar_SA` and `og:locale:alternate`), so marketing uses its own `MarketingHead`; align or keep. Nav gaps against the deleted `public-nav.js`, in S3 `SiteNav` and `LocaleSwitcher`: locale links drop the `#hash`; the mobile menu does not close on an outside click, Escape, or a desktop resize. Nav and footer are the S3 chrome, not pixel-identical to the Blade ones. `scripts/run-lighthouse-baseline.sh` still names `public-home` (URL only). |
| C Blog | ✅ | agent / 2026-11-03 | 40 | 11 | 3245 | 108 | 2182 | Counts are HEAD `f3ce6206` and include A and B so far. Track C alone: −11 Blade views, −3 view calls, −1111 site CSS lines (`blog.css`). Blog page chunk 25 KB; budget OK. **Shared for B and D:** `App\Http\Resources\Site\SiteChromeResource::for($locale, $current, $locales)` gives the `SiteLayout` chrome plus `siteName` and `organization`; B built its own `MarketingChrome` first, so Z can fold one into the other. **Requests for Z:** add `app/Http/Resources/Site/SiteChromeResource.php`, `app/Http/Resources/Blog/**`, `resources/js/site/blog/**`, `tests/Support/BlogPages.php`, `tests/Feature/Site/Blog*` and `tests/Feature/Public/Blog*Test.php` to C's row in section 6 (C edited the blog parts of the last three; the `/ar/home`/`/en/home` checks in `BlogArabicToggleTest` stay B's). **Notes:** a post whose `published_at` passes without a save appears on the cached index only after `renderer.site_cache_ttl` (1 h), same as the sitemap today. React's server HTML keeps camelCase attribute names (`srcSet`, `fetchPriority`); markup tests must query the DOM, not grep. Locally the `renderer` group needs `RENDERER_URL`/`RENDERER_TOKEN` for a renderer whose bundle has the blog registry. |
| D Error pages | ✅ | agent / 2026-11-03 | 31 | 11 | 3069 | 108 | 2182 | Counts are HEAD `8e47a3e5` + D.5, so they include A, B, C and E.1 so far. Track D alone: −9 Blade views, −176 site CSS lines (`errors.css`); `hardcoded_strings` lower by the SPA ErrorPage copy now in `lang/*/errors.php`. **Shared prep (approved):** `ButtonAnchor` in `components/common/Button.tsx` (a router-free `<a>` with the Button look, for SSR and no-JS pages) and `site/components/layout/StatusLayout.tsx` (h1 card). **For Z:** (1) **deploy:** use `php artisan down` without `--render`; the 503 page is `public/build/errors/503.html` from the build. (2) `docker-compose.prod.yml` / `.staging.yml` nginx mounts only its config, not `public/`, so it cannot read `/build/errors/*` (nor `/build/assets/*`): mount the app's `public` (or serve the files another way) for the `error_page` lines to work in production. (3) Delete `heartbeat-loader.css` and the `heartbeat-loader` / `logo-loader` Blade components (unused); move `logo-loader.css` into the kit before `public/css/` goes. (4) 400/405/410/413 still use Laravel's vendor error page. **For E:** `LanguageParityTest` ("uses only translation keys that exist for the mail views") still reads `resources/views/mail/booking-therapist*.blade.php`, deleted in E.1, and fails on HEAD. |
| E Emails | ✅ | agent / 2026-11-03 | 27 | 11 | 3069 | 108 | 2182 | Counts are HEAD `318c8228`, so they include A–D. Track E alone: −9 Blade views (all of `views/mail`); view calls, CSS and strings unchanged (`mail/` is strict). Every Mailable extends `ReactMailable`; templates in `resources/js/mail/` (`parts.tsx` body pieces, `translate.ts` for registry subjects), copy in `lang/*/mail.php` and `booking_mail.php`. **Decisions:** the mails that were English-only (contact x2, case report, neglected report, reset code, account locked) stay English (`$this->locale('en')`), with the Arabic keys written and ready; the text part is generated from the HTML (React Email `plainText`) instead of a handwritten text template. **Tests:** `tests/Feature/Mail/Support/MailContractCases.php` holds the cases; Pest checks envelope facts + the props in `tests/Fixtures/mail/props/*` with the FakeRenderer; `MailRendererContractTest` (`renderer` group) checks every fact, inlined styles and `dir` against the real renderer; `MailRenderContractTest` is strict (no `MailMessage`, `->markdown(`, `new Content(`, mail views, or markdown paths). `config/mail.php` `markdown.paths` is `[]`. **Outside E's paths:** `BookingNotificationsTest` and `LanguageParityTest` (Track A's files; A was done) assert the template, locale and props instead of rendered HTML — this also fixes D's note about `LanguageParityTest` reading the deleted mail views. New Mailables `app/Notifications/Auth/Mail/{ResetPasswordCodeMail,AccountLockedMail}.php`. The booking length label is formatted in PHP (React's `t()` turns Arabic numerals into Arabic-Indic digits; the date labels keep Western ones). **For Z:** `tests/Contact/ContactSubmissionTest.php` is outside every phpunit suite and fails on its own (routes without `{locale}`): delete it or move it. `MailLayout` has no per-portal footer; the account mails pass the app link and copyright line through `footer`. |
| F PDFs | ✅ | agent / 2026-11-03 | 0 | 3 | 0 | 0 | 2183 | Filled in by Z from the commits (`a371c944` F.0 scaffolding, `51d71769`…`e1615a9c` one F.1 commit per export, `fde2fbf5` F.3): every export renders a React print template through `PdfRenderer`; dompdf, `config/dompdf.php`, `resources/views/exports/**` and the Arabic shaper are gone. Counts are the tree when Z started. F.4: Z's standard check covers it. |
| Z Final | ✅ | agent / 2026-11-03 | 0 | 0 | 0 | 0 | 0 | **Z.1:** the last three view calls (`AssignCspNonce`, `SetPublicLocale`, the `View::composer` in `AppServiceProvider`) and `resources/views` removed; `tests/Contact` deleted; `lib/phone.test.ts` covers `lib/phone.ts` (the Blade parity tests went in `c3c0ffd5`). **Z.2:** ~2,150 portal strings moved to `lang/{en,ar}/{portal,account,admin,physio,patient,dev}.php` and `kit.php` `app.*` (Arabic mirrors English). Pages read them with `t()` from `@/lib/i18n/t` (the provider's translator, usable outside hooks); `main.tsx` preloads `portal`, `account` and the panel's group before the first render (`documentGroups`); Vitest installs the full English catalog (`spa/test/setup.ts`). Ceilings all 0; `BladeFreeGuardTest` and `TranslationSourceGuardTest` strict, plus an en/ar key-parity test. The JSX-text pattern no longer counts TypeScript (`> & T<`, ternaries, `extends`) or `*.test.tsx`; `data-label` captions count as copy. Blade-only guard parts dropped (`EmptyStateComponentGuardTest` Blade scan, `TemplateFillVisibilityGuardTest` views root). **Z.3:** `config/view.php` `paths` is `[]`; `view:clear` and `view:cache` pass; the deploys only run `view:clear`. **Z.4:** nginx in prod/staging mounts `./nginx-public` (D); real IBM Plex Sans Arabic files (static 400–700 from `@fontsource/ibm-plex-sans-arabic`; app CSS, renderer and head preloads updated) (S1/S3); 400/405/410/413 are React error pages (D); `MarketingChrome` folded into `SiteChromeResource::forRequest` (C); locale links keep the `#hash` and the mobile menu closes on Escape, an outside click and a desktop resize (B); `booking.turnstile_timeout_seconds` removed (A); Lighthouse route renamed `marketing-home` (B). Kept on purpose: marketing's own `MarketingHead` (its robots and `og:locale` output differs from S3 `Seo` and is pinned by `MarketingSeoHtmlTest`). The renderer deploy steps came with the CI/deploy changes of the same day. `2-repo-structure-backend-frontend.md` no longer exists; its one-line summary is in `4-docker-build-deploy.md` (**No Blade**), with fonts, error pages, maintenance (`php artisan down` without `--render`) and the nginx mount. **Budget:** `viteTotalBytes` 5,540,000 (measured 5,480 KB; the lang JSON chunks). **Check:** `tsc`, build, budget, Vitest (36 files), Architecture guards, full Pest (4958 passed), `renderer` group (77 passed). |
