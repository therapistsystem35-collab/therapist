# Public landing pages, Phase 2: parity report

Written 2026-11-21, branch `work/from-play`. Reference: production `https://theralink.cloud` (branch `main`), read-only GETs only. No form was submitted on production.

Supporting files in [landing-pages-react-recon/](landing-pages-react-recon/):
- the plan: `phase2-plan.md`; its §6 holds the answers
- the full file list: `phase2-files.txt`
- pixel-diff results: `phase2-pixdiff-full.json`, `phase2-pixdiff-adjusted.json`
- weight runs: `perf-phase2-prod.json`, `perf-phase2-branch.json` (uncompressed), `perf-phase2-branch-gzip.json`
- the measuring scripts: `scripts/`

## Outcome

- **Rendering.** The public pages render React on the server only. The browser gets no React runtime, only small per-page enhancement scripts ported from production's own JS.
- **Visual parity.** With the approved and data-driven blocks hidden, every page is the same height as production at every width (390, 768, 1024, 1080, 1081, 1440) in EN and AR. Pixel differences are 0.000–1.3%; the details and causes are below.
- **Weight.** Every page is at or below production's uncompressed bytes and request count. Blog meets it like for like (empty search vs empty search), because dev has 12 demo posts and production has none.
- **Head.** Every page and locale matches production tag for tag. The only differences are the technical asset tags and the approved JSON-LD.
- **No JS.** With JavaScript off, every page returns its full text, and nav links, locale links, the mobile drawer and the contact form POST all work.
- **URLs.** Redirects, status codes, `tl_locale` behaviour and `robots.txt` are identical to production. The only change in this area is the sitemap, which now works.
- **Contact email.** It is sent immediately. A dead renderer now gives each page its last good copy.

**Commits.** All of this work was committed and pushed to `origin/work/from-play` between 18:36 and 19:06, in 17 commits under your git identity, mixed with other sessions' work (`16f7197fd` … `7ab2ac070`). I made no git operations, and every coder was told not to commit. Still uncommitted from this work: the marketing snapshot update (the waiting-list template block), the `IDENTITY`/`RUNS`/`HIDE` options in the measuring scripts, the `perf-phase2-*.json` files, `phase2-files.txt`, the `phase2-pixdiff-*.json` files and this report.

## Decisions I made (you asked me not to stop and ask)

1. **No client React** on public pages (your answer to the weight question). The renderer still uses `renderToString`. Each page ships one CSS file and one or two small TypeScript modules. Everything the scripts need is in the markup (`data-*`, `<script type="application/json" id="tl-i18n">`, `tl-plans-payload`).
2. **Guard exemption**, approved by you. Only `resources/js/site/ui/controls.tsx` may hold raw `<button|input|select|textarea>`.
3. **Contact mail:** sent immediately, like production. Only when the React mail renderer is down is the same mail queued (`SendContactFormMailJob` is kept for that path only). Any other failure is only logged (`contact.mail_delivery_failed`), like production.
4. **`/llms.txt`** went back to production's exact text (the "Entity facts" block is gone), because the only allowed change in that area is the sitemap.
5. **Production CSS copied verbatim** with production's class names, inside `@layer components`, with `P:file:line` comments, for the chrome, Home, About, Policies, Contact, Blog and the 404 (`nf-*`). That was the only reliable way to get pixel parity.
6. **404 locale:** the page comes from `tl_locale` like production and is English in both locales, with no `dir`. The Arabic lang file holds the same English text. Signed-in users get the role-aware dashboard link through the restored `Route::fallback` inside the web group.
7. **Contact fallback:** only a clean GET is stored, with placeholders for `_token` and `_contact_token`. Fresh tokens are filled in on every fallback serve. A request carrying flash, errors or old input gets the prerendered 503, never a stored copy.
8. **Home phone picker:** production's Home loads no picker base styles. The waiting list is closed in production, so its picker can't be seen there. Home reuses Contact's picker styles, and its country list loads as JSON when the dialog first opens (the existing route), which keeps Home's HTML small.
9. **Generic error pages (400–429, 500/502/503)** are out of scope, but they read panel tokens the CSS trim removed. They now use the same values through `status-*` classes. Their buttons are production's `.tl-btn` instead of the panel kit's. The look of those buttons changed slightly.
10. **`robots.txt`:** the branch had lost production's `Disallow: /livewire` lines before this work. I restored the file to match production byte for byte.

## Approved differences (decision 3)

The screenshots of each were taken and diffed. They were then deleted under your standing rule that verification images never stay in the repo. `scripts/shots.mjs` regenerates them with `HIDE=` to compare without these blocks.

| Item | Where | Check |
|---|---|---|
| Visible FAQ, 7 questions, and FAQPage with the same 7 | Home, between the clinical record and the closing CTA | Styled with production's `home.css:1925-1993`. A renderer test asserts that the FAQPage name and answer text equal the visible text. |
| Visible FAQ, 4 questions, and FAQPage with the same 4 | About, before the final CTA | Same FAQ styles on a white background, 1.5rem top margin (play's `about.css:647-649`). |
| WebSite JSON-LD | Home `<head>`, after Organization | Valid; `SiteJsonLdTest`. |
| Organization `sameAs` (facebook.com/theralink.lb, instagram.com/theralink.lb) | `<head>` on every page | Organization itself is back in the head, at production's slot. |
| "Last updated: 2026-09-19" | Policies, under the glance heading | Styled as play's `policies.css:255-264`. |
| Technical head tags (decision 6) | Every page | One `/build/assets/<page>.css` stylesheet, `type=module` scripts (nav plus the page module), and on Home one `modulepreload` for Vite's preload helper. They replace production's `/css/*.css`, `/js/*.js` and the waiting-list print-swap script. |

## Production oddities copied as they are

1. Hamburger `aria-label` is English ("Open/Close navigation") on Arabic pages.
2. Locale-switch links on About and Policies carry `?view=public.about&status=200` (and `…policies…`). When a query already exists, the URL gets a second `?`.
3. **The Arabic font file is broken in production.** `public/fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2` (305,590 bytes) starts with newline bytes, not a font header, so Chromium rejects it and Arabic text renders in the fallback font. The branch now uses the byte-identical file (same bytes as `main` and as theralink.cloud), so Arabic renders exactly as it does in production. This is the most visible production defect found. It would be worth fixing on `main` separately.
4. The 404 is English only, on Arabic URLs too, with no `dir`.
5. Plan prices, discount labels ("15% off", "Valid until …") and storage units come from the server in English, on Arabic pages too.
6. `scenarios_aria_label` is English in the Arabic Policies. The Arabic `glance_4_copy` hard-codes `info@theralink.cloud` instead of reading config.
7. Without JS, the contact phone field posts only the hidden E.164 input, because the local input has no `name`.
8. Policies ≤768 band padding cascade quirk, the physical left/right in the accordion and check list, and the ≤480 legal inset.
9. Production's `.tl-section__heading p` rule also styles the Home section kickers (1rem, grey, line-height 1.68).
10. The waiting-list phone panel clips at the dialog body edge, and focusing its search can nudge the body sideways about 23px.
11. After someone visits Arabic, `/blog` goes `/ar/blog` → `/en/blog` (two redirects).

**Fixed (the one exception):** `/sitemap.xml`. It returned an nginx 404 because `location = /sitemap.xml` had no `try_files` to PHP.

## A. Weight

**Why the branch was 2–3× heavier (A1):**
- **Every page** loaded the React 19 hydration runtime (`I18nProvider` chunk, 247 KB) and zod in the browser (93 KB). Props were sent twice (markup plus bootstrap JSON). One 363 KB `site.css` imported all of Tailwind and the panel token layer and scanned the whole panel kit.
- **Home, About, Policies, Contact** loaded one `marketing` chunk with all four pages, so About and Policies downloaded the whole form stack: `Input` 138 KB, `Alert` 105 KB, `FormModal`, `Combobox`, `PhoneCountryInput`, the Radix `DropdownMenu` (93 KB) for the language menu, and `react-router-dom` via `PanelLink`.
- **Contact** fetched countries as JSON, but its JS was far larger.
- **Blog** loaded the blog chunk with Collapsible, Pagination, Input and zod.
- **404** loaded the errors chunk with zod, Input and the hydration runtime.

Full table: `phase2-plan.md` §1.

**Result, uncompressed, median of 3 runs each side.** Production's server sends no compression, so the branch was measured with `Accept-Encoding: identity`.

| Page | Prod KB | Branch KB | Prod requests | Branch requests |
|---|---|---|---|---|
| en/home | 889 | 754 | 17 | 14 |
| ar/home | 897 | 761 | 17 | 14 |
| en/about | 481 | 438 | 10 | 9 |
| ar/about | 484 | 440 | 10 | 9 |
| en/policies | 478 | 422 | 9 | 8 |
| ar/policies | 483 | 424 | 9 | 8 |
| en/contact | 755 | 551 | 15 | 12 |
| ar/contact | 757 | 552 | 15 | 12 |
| en/blog, empty search (like for like) | 160 | 120 | 9 | 8 |
| en/blog, index (dev has 12 demo posts, prod 0) | 160 | 184–213 | 9 | 12–21 |
| 404 | 194 | 151 | 6 | 5 |

- Mobile and desktop give the same bytes. CLS is 0 on every branch page.
- 299 KB of each page except Blog and the 404 is production's Arabic font file, kept as required (Blog and the 404 preload only Manrope, as production does).
- Per-page CSS / eager JS on the branch (`npm run budget`, Site section, all pass):

| Page | CSS | Eager JS |
|---|---|---|
| Home | 96.6 KB | 22.8 KB |
| About | 58.7 KB | 5.6 KB |
| Policies | 50.4 KB | 2.1 KB |
| Contact | 54.2 KB | 15.0 KB |
| Blog | 59.2 KB | 2.4 KB |
| 404 | 20.3 KB | 13.9 KB |

  Production for comparison: Home ~151 KB CSS and ~87 KB JS; About ~91 KB CSS.
- No page loads panel code. `SiteNoClientKitGuardTest` fails the build if anything under `resources/js/site` imports `@/components`, `@/lib/api`, `react-router` or `react-dom/client`, or calls `hydrateRoot`.
- Fonts and images are the same files, formats and dimensions as production, with the same eager and lazy loading. Home has the same two image preloads.

**Gzip (A4), reported separately.**
- nginx now compresses HTML, CSS, JS, JSON, SVG, XML and RSS in `production.conf`, `staging.conf` and `default.conf`. `nginx -t` passes for all three.
- Wire bytes on the branch, median of 3 runs:

| Page | Wire KB |
|---|---|
| Home | 563 |
| About | 361 |
| Policies | 357 |
| Contact | 372 |
| Blog index | 105 (mobile) / 135 (desktop) |
| 404 | 58 |

  These are dominated by the two fonts (woff2 is already compressed). HTML, CSS and JS shrink about 4×.

## B. Shared layout

- **Header and drawer.** The header, nav, active pill, language menu, mint Sign in button, hamburger, drawer and footer are production's markup and CSS (`site-chrome.css`). `nav.ts` is ported from `public-nav.js`.
- **Breakpoint.** 1080 px (`max-width:1080px`; JS `min-width:1081px`).
- **Locale switch.** The options are plain `<a href hreflang lang>` links with production's URLs. The switch sets no cookie; the target page sets it.
- **Without JS.** The drawer and its language list show at ≤1080 px through production's `<noscript>` CSS.
- **Verification.** Header and drawer crops are pixel-identical to production at 1081 and 1440. The menu shots are 0.000–0.4% at every width (the remainder is the page under the open menu).

## C. Pages

| Page | Result (approved and data blocks hidden, all 6 widths, EN and AR) | Remaining difference and why |
|---|---|---|
| Policies | 0.000% at every width and locale, same heights | none |
| About | 0.000% (EN ≥1024), up to 0.15% elsewhere | dash antialiasing of the animated connection-map arms |
| Contact | 0.000% (EN), 0.02–0.05% (AR), default and error states | the Lebanese flag on the AR trigger lazy-loads at capture time |
| Home | 0.06–0.10% (AR), 0.2–1.3% (EN) | testimonial marquee position and feature-wheel state at capture time. Plans differ by data (dev: Starter/Basic/Custom with a 15% discount; prod: Starter/Epic/Custom) and were checked against production's markup and CSS. The waiting-list band, card and modal were checked the same way, because production has the list closed. |
| Blog | above the posts: identical; closing CTA and footer at 390: identical | dev has 12 demo posts and production has 0, so full pages can't be compared. Article layout checked against production's CSS (h1 600, 26ch, which is production's effective value; Literata; 16:9 cover). |
| 404 | 0.6–2.3% at every width, same heights | the six loose bones shuffle randomly on every load. Everything outside the spine matches. |

Home behaviour, ported from `public-home.js` with production's timings:
- hero copy stagger, media fade, card entrance, logo loader, thread
- reveal on scroll
- billing toggle with the crossfade
- testimonial marquee
- feature wheel with drag, inertia, settle, spin and keyboard
- waiting-list dialog with focus trap, validation, 422/419/success and CSRF refresh

About, Policies and Contact behaviour comes from their own production scripts.

## D. 404

- **Page:** production's spine puzzle and neck stretch: "This page pulled a muscle.", the logo, and "Back to home" (`/{locale}/home`, or `/` when the first segment is neither `en` nor `ar`). Production's interaction, timings and CSS are copied verbatim.
- **Signed in:** users get "Back to dashboard" for their role (admin, physio, patient; locked-out therapists get the subscription path) plus "Go back".
- **Routing:** restored with `Route::fallback` inside the web group, plus the non-GET catch-all.
- **Status and no-JS:** real 404 status. Without JS the spine renders aligned, and the game and stretch stay hidden, as production.
- **Prerender:** `public/build/errors/404.html` is prerendered, and the renderer fallback uses it on a cold miss.

## E. Head and structured data

- **Head diff, every page and locale vs `prod-head/`:** zero differences in title, description, canonical, hreflang (with x-default), robots, OG, Twitter, theme-color, favicons and font preloads. Their order is the same too.
- **Expected differences only:** the asset tags and the approved WebSite JSON-LD.
- **Home description:** OG and Twitter descriptions are production's text in EN and AR, and the SoftwareApplication description is production's `schema_description`.
- **Organization** is in `<head>` with `sameAs` on every page.
- **JSON-LD validity:** every block on all 9 page/locale combinations parses and has `@context` and `@type` (`SiteJsonLdTest`).

## F. Contact form

Checked locally only:
- **JS off:**
  - an empty submit gives a 302 back with production's summary, per-field errors and old input;
  - a valid submit gives a 303 with "Thank you. Your message has been received by the TheraLink team.";
  - the row is stored (`contact_submissions` id 6, production's columns);
  - the email goes out inside the request (dev uses the Mailtrap sandbox), with no failure logged and no job queued.
- **JS on:** JSON submit through the same route with `X-CSRF-TOKEN`: inline success with a rotated token, 422 errors on the right fields, 419 refresh, 429 and 5xx alerts with mailto, and `reload` on a protection refusal.
- **Tests (`ContactFormTest`, `ContactRenderedFormTest`) with CSRF enabled:** 419 without `_token`, 303 success with it, 302 errors with old input, a neutral 303 on the honeypot, the throttle limits and per-rule validation messages.
- **Markup:** fields, order and messages are production's, in both languages. The full country list (242 options) is in the HTML, as production.

## G. Renderer fallback

Live test: the renderer container was stopped, the page cache forgotten, and every page loaded in both locales.

| Page | Result |
|---|---|
| Home, About, Policies, Blog (both locales where they exist) | 200, the last good HTML in the right locale, `lang`/`dir` correct |
| 404 | the last good 404, with status 404 |
| Contact (second pass, after the fix) | 200 in both locales with fresh tokens; a valid POST with those tokens returned 303 |

- **Logging:** each fallback was logged as `site.render_fallback` (page, locale, reason, served, age).
- **Restart:** after the renderer restarted, fresh renders came back.
- **Cold miss:** marketing and blog pages get the prerendered 503 with `Retry-After`; the 404 gets the prerendered 404.
- **Never stored:** signed-in users, non-GET requests and contact requests with flash.
- **Config:** `config/renderer.php` has `site_stale.ttl` (30 days), `site_stale.refresh_seconds`, `retries.page_times` and `unavailable_retry_after_seconds`. No env keys.
- **Compose:** every compose file that defines the renderer has a `/health` healthcheck and `restart: unless-stopped`.

## H. Sitemap (to take to dev and main early)

- **Output:** `/sitemap.xml` returns valid XML built from the named public routes, with no hard-coded host (`app.url`).
  - Home, About, Policies and Contact appear in EN and AR, each with en/ar/x-default `xhtml:link`.
  - The blog index, categories and `index,follow` articles appear in EN (Arabic only when `BLOG_ARABIC_ENABLED`).
  - No auth, panel, booking, preview, feed or media URLs.
- **Live check:** all 27 local URLs return 200, and `robots.txt` still points to it.
- **Its own files:**
  - `app/Http/Seo/SitemapBuilder.php` (new)
  - `app/Http/Controllers/PublicSite/SitemapController.php` (new)
  - `routes/blog.php` (one route line plus its `use`)
  - `app/Http/Controllers/PublicSite/BlogSeoController.php` (old sitemap methods removed; this file also carries the `llms.txt` revert)
  - `docker/nginx/{production,staging,default}.conf` (the `try_files` line in `location = /sitemap.xml`; the same files carry the gzip block)
  - tests: `tests/Feature/Seo/SitemapTest.php`, `SitemapUrlsReturnOkTest.php`, `NginxSitemapConfigTest.php`
- **Committed together:** these went in together in `6f8aedf9b` with the 404, the error pages and the nginx gzip. Taking only the sitemap means cherry-picking those paths, minus the gzip hunks and the llms lines.

## PHP files changed (hard rule 4)

| File | Allowed by |
|---|---|
| `app/Core/Render/{SitePage,SitePageCache,SiteDocument,SiteStaleStore}.php`, `Support/SiteAssets.php`, `DTO/RenderedPage.php`, `Services/HttpRenderer.php`, `Testing/FakeRenderer.php`; `app/Core/Spa/{SpaHost,SpaDocument}.php`, `DTO/SpaDocumentData.php`; `config/renderer.php` | Renderer fallback (G) and the no-client-React document whose head must equal production (decisions 6, 10 and the weight answer). The `SpaDocument` edits only remove the site branch that is now unused. |
| `app/Domains/PublicIntake/Submissions/Services/ContactSubmissionService.php` | Production contact email path (decision 5). Validation, `ProtectContactForm`, `throttle:contact` and the repository are unchanged. |
| `app/Http/Resources/Site/Marketing/ContactPageProps.php` | No-JS contact POST (CSRF token in the markup) and the country list in the HTML (decision 8). Presentation props only. |
| `app/Http/Errors/ErrorPageResponder.php`, `app/Core/ErrorPages/NotFoundPageContext.php` (new), `app/Http/Controllers/NotFoundFallbackController.php` (new), `routes/web.php` (fallback only), `config/not_found_page.php` (new) | The 404, including the signed-in dashboard link (allowed in part D). |
| `app/Http/Seo/SitemapBuilder.php` (new), `app/Http/Controllers/PublicSite/SitemapController.php` (new), `routes/blog.php`, `app/Http/Controllers/PublicSite/BlogSeoController.php` | The sitemap. `BlogSeoController` also restores production's `llms.txt`, because the robots/llms area must equal production. |
| `app/Http/Resources/Site/SiteChromeResource.php` | Locale links as production URLs, with the copied oddity (decision 1). |
| `app/Http/Resources/Site/Marketing/MarketingSeo.php`, `app/Http/Resources/Blog/BlogHead.php` | Head identity: absolute versioned favicons, production's Arabic font preload, Home image preloads. Presentation only. |

## Verification checklist

1. Screenshots, production beside branch:
   - full set: 11 pages, 6 widths, EN and AR, default, open menu and contact errors;
   - plus a like-for-like set with the approved and data blocks hidden;
   - plus local no-JS contact error and success states.
   Pixel results are in `phase2-pixdiff-*.json`. The images were deleted afterwards (standing rule).
   - **Not captured on production:**
     - contact success (it would need a real submission on production);
     - the signed-in 404 (it would need a production login).
   - **Instead:** those two states are covered by local screenshots and the renderer-group tests.
2. Measured values: the per-page parity results above, from the page coders' section-by-section comparisons against production's CSS.
3. Head diff: done, results under E.
4. No-JS run:
   - every page's text matches the baseline word for word, apart from data (plans, the waiting list) and the approved additions;
   - About had two missing spaces between inline elements, now fixed; the other apparent gaps were spaces behind React's `<!-- -->` markers;
   - the locale switch, nav links and a full contact submission work.
5. Weight: 3 runs each side, results under A.
6. Contact, local, with and without JS: results under F. The throttle and protection refusals are covered by tests; the throttle was also hit live by repeated submissions.
7. Fallback, live stop/start: results under G.
8. Sitemap: valid XML, every URL 200, and `robots.txt` points to it.
9. Redirects, status codes and cookie, diffed against production for 25 URLs: all identical except `/sitemap.xml` (404 → 200). `tl_locale` is set by the localized page and drives `/` and `/about` afterwards, as production.
10. Public site tests: the renderer group (`tests/Feature/Site`, `Contact`, `Errors`, `Core/Render`) gives 61 passed (548 assertions). New tests:
    - no-JS contact POST (CSRF on)
    - 404 for guests and signed-in roles (`NotFoundPageTest`)
    - the fallback (`SitePageTest`, `SiteStaleStoreTest`)
    - the sitemap (3 files)
    - nginx gzip and the sitemap config
    - JSON-LD validity
    - no client kit (`SiteNoClientKitGuardTest`)
    - jsdom tests for every enhance module (nav, home, about, contact, phone picker, 404)
11. Changed files: `phase2-files.txt` (203 lines: 196 from the site commits, the rest uncommitted). PHP files are justified in the table above; sitemap files under H.
12. Checks:
    - **`tsc`:** 0 errors in site and renderer code (`tsconfig.renderer.json`: 0). The main `tsconfig.json` has 5 errors, all in files committed before this work: `spa/lib/api/physio/exercises.ts` ×2, `physio/settings/booking/StatusCard.tsx`, `physio/settings/LocationFormModal.tsx`, `lib/booking/mobile.test.ts`.
    - **`npm run lint`:** 0 errors in site and renderer code. The 17 site warnings are `role` attributes that copy production's markup. The lint errors that fail the run are all in files committed before this work: patient profile `FlagSelect`, `ProfileScreen` ×3 and `withNodes`; physio `PatientBookingModal`, `LocationFormModal` and `StatusCard`; `usePatientSidebar`.
    - **`npm run build`:** passes, and the prerender writes the 404, 500, 502 and 503 pages.
    - **`npm run budget`:** the Site section passes. The overall run fails on panel caps that were already over: `main.js` 897 KB and the panel CSS sheets at 337–478 KB.
    - **`npm run test:spa`:** 2,066 passed, 12 failed in 5 files: `ChartJs`, `messages.test.ts`, `AppointmentsPage`, `IncomeStatementPage` and `BookingTab`. They still fail when run in isolation. None of them imports the two panel-side files this work touched (`messages.ts`, where it dropped the unused `errors` group, and the dev `SiteKit` page). `messages.test.ts` fails on the other session's booking group.
    - **Pest full suite, twice:** run 1 and run 2 are identical, 5,280 passed, 34 skipped, 29 failed, with the same failing set. None of the 29 is in the site, public, contact, SEO, errors or render areas:
      - Physio API settings and session exercises
      - appointment reminders and reminder templates
      - booking OTP and notifications
      - `PdfRenderContractTest`, which flags `khaled.alshamaa/ar-php` in `composer.json`
      - the architecture guards, which point at the other session's booking screens, `common/Button.tsx`, and the panel-page markup and UI-debt counts
13. Report: this file.

## Left out, with reasons

- **Production screenshots of contact success and the signed-in 404:** they would need a production submission or login, both forbidden. Covered locally instead.
- **Blog full-page pixel parity:** dev has 12 demo posts and production has 0. The parts that can be compared match, and the article was checked against production's CSS because production has no article to show.
- **Timing metrics (LCP, TBT) as a pass criterion:** branch timings were taken on localhost, so they can't be compared with production's network. Bytes, requests and CLS can, and they were measured. Production medians are in `perf-phase2-prod.json`.
- **Two stray shell loops** (PIDs 60774 and 64443) left by one coder are still running. They are harmless. The auto-mode classifier blocked that coder from killing them, so I did not kill them on its behalf. If you want them gone, run:

  ```bash
  kill 60774 64443
  ```
- **Other sessions' uncommitted edits** in `resources/js/spa/pages/booking/**`, `spa/shells/booking/**`, `BookingLayout.tsx`, `booking-public.css` and `tests/Feature/Api/**` were not touched, staged or reverted.
- **Out-of-scope branch findings** from Phase 1 are not fixed here, as instructed: the admin maintenance gate and appointment-link click recording.
