# Phase 2 plan: public site with no client React

I read the Phase 1 recon and appendices A–E, the branch render pipeline, the Vite manifest, the guards, and the production sources it depends on. Nothing was written to the repo.

**Path roots.** The file lists use full paths. Production line references use these two roots:
- **P** = `/tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main`
- **Y** = `/tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/play`
- **Recon folder** = `/home/user/myproject/docs/najdi/audits/landing-pages-react-recon/`

**Findings that change the plan:**
1. **No-JS contact POST is broken on the branch today.** `/home/user/myproject/resources/js/site/marketing/contact/ContactSections.tsx` renders no `_token` and no `_contact_token` hidden input (grep: only `api.post` sends the token). A plain POST gets a 419. Pest cannot see this because CSRF is skipped in unit tests.
2. **The architecture guards forbid what the plan needs.**
   - `DesignSystemContractGuardTest.php:263` bans raw `<button|input|select|textarea>` anywhere under `resources/js/site`.
   - `PortalTokenGuardTest.php:77-99` bans hex/rgb/hsl in every `.ts/.tsx/.css` under `resources/js/site`.
   - `scripts/ui-debt.sh:161-164` requires 0 CSS lines under `public/css` and `resources/css`, and the guard counts `Route::view`.
   - So: all production colour values must live in `resources/js/spa/styles/**`, and site-local controls need one guard exemption (Q1).
3. **The sitemap 404 is nginx, not Laravel.** `location = /sitemap.xml` in `docker/nginx/production.conf:75-82` (identical on main) has no `try_files`. nginx looks for a static file, finds none, and returns its own 404. The branch copied the block unchanged.
4. **Production's FAQ styles are in `home.css:1925-1993`** (same lines in P and Y), not in `public-home.css`.

---

## 1. Weight cause per page (A1) and the budget after the plan

### Why each branch page is heavier today
Read from `/home/user/myproject/public/build/manifest.json`, `/home/user/myproject/resources/js/site/entry-client.tsx` and `/home/user/myproject/resources/js/spa/styles/site.css`.

**Shared by every site page:**
- **Hydration runtime.** `entry-client` imports `_I18nProvider` (247 KB): React 19, react-dom client, the scheduler and the i18n runtime. It is also the common chunk Rollup shares with `spa/main.tsx`, so panel-shared code collects there.
- **zod in the browser.** `entry.schema.parse(site.props)` puts zod in the browser (`_types` 93 KB).
- **Translation chunks.** Hydration downloads the `site` + page-group translation JSON chunks (marketing is about 31 KB per locale).
- **Props sent twice.** Full props travel twice: once as markup, once in `<script id="app-bootstrap">` (`SitePage.php:94-100`). The inline `boot.ts` IIFE is also on every page.
- **One CSS file for everything.** `site.css` (363 KB raw) imports `app.css`: Tailwind, tw-animate-css, the full panel `tokens.css` with dark tokens, chart and appointment palettes, and the sidebar base layer. It also scans all of `spa/components/common` and `spa/components/ui`, since only pages, shells, mail, print and renderer are excluded (`site.css:11-16`).
- **No compression** in either nginx.
- **Font gap that the plan reverses.** The branch preloads a 42 KB static Arabic file. Production preloads the 299 KB variable file. Matching production adds about **257 KB per page**. This is the main constraint on every budget below.

**Per page:**

| Page | Branch-only weight |
|---|---|
| Home, About, Policies, Contact | All four load the single `marketing` registry chunk (102 KB). It statically imports all four page modules, so every marketing page pulls the form stack: `Field`, `Input` (138 KB: Radix, cva, tailwind-merge, `Button` → `PanelLink` → react-router-dom), `Select`/`native-select`, `Textarea`, `PhoneCountryInput`, `Combobox`, `popover`, `FormModal`, `Alert` (105 KB), `Label`, `phone` country data, `PricingCard`, `table`, plus `SiteLayout` → `LocaleSwitcher` → `DropdownMenu` (93 KB, Radix menu and popper). That is why About and Policies, which have no forms, download 24 JS files (1.32 MB / 31 requests vs 481 KB / 10). React also auto-preloads 5 images (recon `branch-diff/en_home.headtags.diff:9-13`), including the footer SVG. |
| Contact | Same as above. Country options are fetched as JSON instead of inlined (so the HTML is smaller than production's, but the JS is far larger). |
| Blog | `blog` registry chunk: `Collapsible`, `Pagination`, `Label`, `Input`, `format`, `SiteLayout`/`DropdownMenu`, `types` (zod). Desktop measured 1170 KB / 32 requests with demo posts. |
| 404 | `errors` chunk: `types`, `Input`, `server`/`lock`/`triangle` icons, I18nProvider, plus `site.css`. Not measured in Phase 1; measure in brief I. Production's 404 is roughly HTML + `manrope.css` + `errors-404.css` + `errors-404.js` + logo SVG + favicon + Manrope font. |

### Budget after the plan (raw bytes)
The rule that matters: fonts and images stay the same files as production, so **this page's HTML + CSS + JS must be ≤ production's HTML + CSS + JS**, and the request count ≤ production's.

The caps below are design targets, sized from production file line counts (about 24 bytes per CSS line; JS ~30). Brief I measures the real per-resource split and pins the caps in `scripts/check-build-budget.mjs`.

| Page | Prod total / requests | Fonts (fixed) | Images (same files as prod) | HTML cap | CSS (1 file) | Eager JS | Request target |
|---|---|---|---|---|---|---|---|
| Home | 889 KB / 17 | Manrope 24 + IBM Plex var 299 | homepage.webp, `patient records.webp`, Logo webp, Logo svg, whatsapp.svg, loadingspinner.png (95 KB), favicon | ≤140 | ≤75 (prod 4 files ≈151) | ≤35 (nav + home; picker chunk only when the modal opens) (prod 3 ≈85) | ≤14 |
| About | 481 / 10 | 323 | logo webp, logo svg, favicon | ≤55 | ≤45 (prod ≈91 in 2) | ≤10 (nav + map) | ≤9 |
| Policies | 478 / 9 | 323 | same | ≤55 | ≤45 (prod ≈99 in 2) | ≤4 (nav) | ≤8 |
| Contact | 755 / 15 | 323 | logos, favicon, flagcdn LB flag | ≤230 (245 options) | ≤55 (prod 3 ≈84) | ≤30 (nav + contact + picker) (prod 3 ≈41) | ≤14 |
| Blog index | 160 / 9 | Manrope 24 only (production blog preloads only Manrope) | logos, favicon | ≤35 | ≤45 (prod ≈95 in 2) | ≤5 (nav + blog) | ≤9 |
| 404 | measure (≈150 / 7 est.) | Manrope 24 via @font-face | logo svg, favicon | ≤50 | ≤40 | ≤40 (1 file) | ≤7 |

About and Policies are tight: production's HTML + CSS + JS there is only about 105–115 KB. Brief C must use short component classes for repeated elements (phone picker options, sticky notes, plan feature rows) instead of long utility strings. Gzip does not count toward the raw budget, but it cuts the wire size about 4×.

---

## 2. Architecture of the no-client-React design

**Rendering.** The renderer keeps `renderToString`. For page templates, `renderPageParts` (`/home/user/myproject/resources/js/renderer/render/templates.ts`) changes:
- `body` = `splitHoisted(html).body`. Everything React hoisted is discarded: auto image preloads and any stray `<title>`, `<meta>` or `<link>`.
- A contract test fails if the hoisted part contains anything other than `<link rel="preload" as="image">`.
- `head` = `serializeHead(entry.head(props, ctx))`. This is a new pure serializer in `/home/user/myproject/resources/js/renderer/render/head.ts`, working over a typed `HeadTag` union: `meta | title | link | jsonld | inlineScript | assets`. It writes tags in exactly the order the builder lists them. Head order no longer depends on React's hoisting rules.
- The response also carries `assets: string[]` (Vite input paths) and `document: {htmlDir: boolean, bodyClass: string|null}`.

**Registry.** `RegistryEntry` (`/home/user/myproject/resources/js/renderer/registry/types.ts`) gains three fields and loses one:
- `head(props, ctx): HeadTag[]`
- `assets: {css: string, js: string[]}`
- `document?: {htmlDir?: false, bodyClass?: string}`
- `groups` is dropped (it was client-only).

Head builders live in `/home/user/myproject/resources/js/site/head/{marketing,blog,errors}.ts` and use the server translator (`fullCatalog` + `createTranslator`). Each builder copies the tag order of its file in `prod-head/`.

**Host document.**
- New template `/home/user/myproject/resources/js/documents/site.html`: doctype, `<html <!--site-html-attrs-->>`, `<head><!--site-head--></head>`, `<body <!--site-body-attrs-->><!--site-body--></body>`. No bootstrap JSON, no boot script, no `#root`, no csrf or nonce meta. `plugin.js` writes it to `bootstrap/ssr/documents/site.html`.
- New PHP class `App\Core\Render\SiteDocument` fills the template:
  - `lang`, plus `dir` unless `htmlDir === false` (the 404, like production).
  - `charset` and `viewport` come from the head builder, because viewport differs per page: production's 404 has `initial-scale=1.0, viewport-fit=cover`, the other pages `initial-scale=1`.
  - It replaces `<!--site-assets-->` (where the builder puts the `assets` tag) with `<link rel="stylesheet">` for the page CSS, `<link rel="modulepreload">` for each static import of each JS entry, and `<script type="module" src>`.
  - It adds the request nonce to every `<script` in head and body, so JSON-LD and the Home inline script get one, like production.
  - Under `vite dev` (`isRunningHot()`) it emits `($vite)($entries)`.
- `SpaDocument` and `document.html` stay untouched for the app, auth, booking and public hosts.

**CSS: one file per page.** Production loads 2–4 files; one per page is fewer requests and fewer bytes.
- `/home/user/myproject/resources/js/spa/styles/site.css` becomes the shared base, imported by every page entry but no longer a Vite input. It uses `@import 'tailwindcss' source(none)`, and holds production tokens (`@theme`), `@font-face`, base rules and `@source` for the site layout and UI.
- Page entries are `/home/user/myproject/resources/js/spa/styles/site/{home,about,policies,contact,blog,not-found,errors}.css`. Each one is `@import '../site.css'` + `@source` for that page's TSX + an `@layer components` block for state, keyframe, pseudo-element and SVG rules copied from production CSS (with P:file:line comments).
- Hex colours are only legal under `spa/styles`, so all production values go there as tokens or component rules. TSX uses token utilities.

**JS: Vite entries.** Remove `spa/styles/site.css` and `site/entry-client.tsx` from inputs. Add the seven CSS entries above and these JS entries:
- `resources/js/site/enhance/nav.ts`: every page except the 404.
- `home.ts`, `about.ts`, `contact.ts`, `blog.ts`, `not-found.ts`.

Rules for the enhancement modules:
- Vanilla TypeScript, no React, no `@/` imports.
- Page entries must not import each other or `nav.ts`, so Rollup creates no extra shared chunks.
- The only intended shared chunk is `enhance/phonePicker.ts`: a static import from `contact.ts`, a dynamic import from `home.ts`.
- A budget test asserts the manifest import graph.

**How strings reach scripts.**
- Small per-element strings go in `data-*` attributes.
- Page maps go in `<script type="application/json" id="tl-i18n">`, rendered server-side with the same keys production's `window.TL_I18N` had (`P/resources/views/partials/public-i18n-script.blade.php:4-14`, Home extras `P/resources/views/public/home.blade.php:686-710`).
- Plan prices go in `<script type="application/json" id="tl-plans-payload">` (`P/resources/views/partials/public-subscription-plans.blade.php:229`).
- No client i18n runtime.
- The English hamburger label on Arabic pages is reproduced on purpose: `nav.ts` hard-codes `'Open navigation'`/`'Close navigation'`, as `P/public/js/filament/public/public-nav.js:93-95` falls back to.

**Head identity.** Each builder emits production's tags in production's order. Production's asset tags (`/css/*`, `/js/*`, the waiting-list print-swap script and its noscript) are replaced in place by the single assets slot.
- The only extras are technical: one stylesheet, module script(s), modulepreload.
- Organization JSON-LD goes in head at production's slot for each page (Home after SoftwareApplication; About and Contact after hreflang; Policies after hreflang, before favicons; Blog after twitter), with the approved Facebook and Instagram `sameAs`.
- WebSite LD (approved) goes in the Home head right after Organization.
- FAQPage blocks stay in the body next to their visible FAQ.
- Home keeps production's inline head script verbatim (`prod-head/en_home.head.html:94-118`), because it sets `js-ready` before first paint.

**Nav first paint.** The CSS hides the desktop links at `max-width:1080px` unconditionally instead of gating on `html.tl-nav-enhanced`, and a `<noscript><style>` (copy of `P/resources/views/partials/public-nav.blade.php:109-139`) re-opens the drawer without JS. This keeps production's no-flash behaviour without needing a synchronous script.

**What replaces the `ssr:false` path.** It disappears, because nothing can render in the browser any more.
- Brief A2 (interim): renderer unavailable → prerendered `public/build/errors/503.html`, status 503, `Retry-After`, logged.
- Brief G (final): serve the last good HTML for page + locale + variant, with the page's real status, logged as `site.render_fallback`.
- Cold miss, marketing and blog pages: 503 prerendered + `Retry-After` (crawlers come back).
- Cold miss, `errors.404`: a new prerendered `public/build/errors/404.html` (guest, English like production, no script, inline CSS) with status 404.
- Cold miss, other `errors.*`: `SitePage` throws, and `ErrorPageResponder`'s existing catch sends Laravel's original response with the correct status.
- Optional: `php artisan site:warm` after deploy (see G).

---

## 3. Coder briefs

**Common rules for every brief** (each coder reads this block first):
- **Working tree.** Branch `work/from-play`, root `/home/user/myproject`. Never touch `resources/js/spa/pages/booking/**`, `resources/js/spa/shells/booking/**`, `BookingLayout.tsx`, `booking-public.css` (another session's uncommitted work). No commits, no branch, stash or reset.
- **Guards are law.**
  - Colours: hex, rgb and hsl only under `/home/user/myproject/resources/js/spa/styles/**`, never in `resources/js/site/**`.
  - No CSS under `public/css` or `resources/css`; no `Route::view`.
  - Raw `<button|input|select|textarea>` only inside the exempt file `/home/user/myproject/resources/js/site/ui/controls.tsx` (see Q1). Everywhere else use its `SiteButton`, `SiteInput`, `SiteSelect`, `SiteTextarea`, which accept `className`.
  - `site/components/**` must not accept `className` or `style` props.
  - `site/pages/*.tsx` files use only layout-allowlist classes, so styled markup lives in `site/marketing/**`, `site/blog/**` or `site/errors/**`.
  - All visible copy and labels go through `t()` (TranslationSourceGuard is strict for `site/`). Use logical classes (`ms`/`me`/`ps`/`pe`, `text-start`).
- **Styling.** Production values come from production CSS, never approximated. Breakpoints are inclusive like production: write `max-[1080px]:` (or `@media (max-width:1080px)` in the component layer), not the exclusive `max-desktop-sm:`. Hover lifts are gated on `(hover:hover) and (pointer:fine)`.
- **Behaviour hooks.** Markup carries production's `data-*` hooks and state class names (`is-open`, `hero-ready`, `is-revealed`, …), so enhancement modules can be near-verbatim TypeScript ports of production JS.
- **Tooling.**
  - Docker: the Windows `docker.exe` (not on PATH).
  - `npm run build` is one at a time: `i18n:export` in the container, the rest on the host. Builds and `docker restart renderer` are serialized by the orchestrator.
  - Pest serially on the base `therapist_testing`, after checking `/proc` for another suite run. Full suite: `artisan test --parallel --processes=4 --exclude-testsuite=Browser`.
  - Renderer group (tier 3) when rendered output changes.
  - Screenshots only temporary: gitignored, deleted afterwards.
- **Parity check per page.** Side-by-side at 390/768/960/1024/1080/1081/1440 px in EN and AR against theralink.cloud (GET only), the no-JS text diff vs `prod-nojs/`, and the head diff vs `prod-head/` (`scripts/headtags.py`).

### Order and parallelism

| Step | Briefs | Can run with |
|---|---|---|
| 0 | A1 (gzip) | anything |
| 1 | A2 (pipeline) | A1, H |
| 2 | B (shared layout) | E (lang and PHP part), G, H |
| 3 | C0 (phone picker), C2, C3, C5, D | each other, E, G, H |
| 4 | C1 (needs C0), C4 (needs C0) | each other |
| 5 | F (needs C4) | |
| 6 | I (last) | |

Code edits in one step touch disjoint files. Watch these shared files:
- `/home/user/myproject/resources/js/renderer/registry/__snapshots__/marketing.test.ts.snap`: run `vitest -u` only for your registry test, and never hand-edit other entries.
- The nginx confs: A1, then H.

**Complexity and agent:**
- simple-coder: A1, E, H, C3, C5
- complex-coder: A2, B, C0, C1, C2, C4, D, F, G, I

---

### A1. nginx gzip (simple)
**Goal:** compress text responses in every nginx config in the repo.

**Change:** `/home/user/myproject/docker/nginx/production.conf`, `staging.conf`, `default.conf`. Add these inside `server {}`, before the first `location`:
```
gzip on;
gzip_vary on;
gzip_proxied any;
gzip_comp_level 5;
gzip_min_length 1024;
gzip_types text/css application/javascript text/javascript application/json application/ld+json application/manifest+json image/svg+xml application/xml text/xml application/rss+xml text/plain;
```
`text/html` is always compressed once `gzip on`. Do not add font types (woff2 is already compressed).

**Test:** new `/home/user/myproject/tests/Feature/Errors/NginxCompressionConfigTest.php`, modelled on `NginxErrorPagesConfigTest.php`. It asserts every conf has `gzip on`, `gzip_vary on` and each listed MIME type.

**Check:** `curl -sI -H 'Accept-Encoding: gzip' http://localhost:8080/en/about` shows `Content-Encoding: gzip`, and the same for a `/build/assets/*.css`. The user deploys it.

### A2. Render pipeline with no hydration (complex)
**Goal:** site pages serve the server markup with their own head, one CSS file and the enhancement entries. No React runtime in the browser. Visual output stays as today (styling is B and C); only the head order and contents change.

**Create:**
- `/home/user/myproject/resources/js/documents/site.html` (shape in §2).
- `/home/user/myproject/resources/js/renderer/render/head.ts` and `head.test.ts`:
  - `HeadTag` union, `serializeHead()` with attribute escaping, an `ASSETS` marker serialized as `<!--site-assets-->`.
  - `jsonld` tags use the existing `jsonLdString` (move it from `site/components/head/JsonLd.tsx` into `site/head/jsonld.ts`).
- `/home/user/myproject/resources/js/site/head/{marketing,blog,errors,jsonld}.ts`:
  - Port every tag from `site/marketing/MarketingHead.tsx`, `site/blog/BlogHead.tsx`, `site/components/head/Seo.tsx`, the `SiteLayout.tsx:15-17` favicons, the `ErrorPage.tsx:47-48` title and robots, and the Organization LD from `MarketingLayout.tsx:15`.
  - Order them exactly as `prod-head/{en_home,en_about,en_policies,en_contact,en_blog,404}.head.html` (charset and viewport first, assets marker where production's stylesheets are). Organization LD goes in head at production's slot.
  - Home's inline script lives in `/home/user/myproject/resources/js/site/head/homeInlineScript.ts`, verbatim from `prod-head/en_home.head.html:95-117`.
  - Values stay as current props; E fixes them.
- `/home/user/myproject/app/Core/Render/SiteDocument.php`.
- `/home/user/myproject/app/Core/Render/Support/SiteAssets.php`: reads `public/build/manifest.json` once per process and returns the CSS file URL, JS file URL and static-import URLs (via `Vite::asset`); dev uses `$vite($entries)`.
- CSS entries `/home/user/myproject/resources/js/spa/styles/site/{home,about,policies,contact,blog,errors,not-found}.css`. Each is `@import '../site.css'` + `@source` for its directories. `errors.css` additionally `@source`s `site/pages/ErrorPage.tsx`, `site/components/layout/StatusLayout.tsx` and the kit `Button`/`Input` it still uses. Non-404 error pages keep the branch look; they are out of scope.
- JS entry stubs `/home/user/myproject/resources/js/site/enhance/{nav,home,about,contact,blog,not-found}.ts`, each with a one-line comment.

**Change:**
- `/home/user/myproject/resources/js/spa/styles/site.css`:
  - Drop `@import './app.css'`. Add `@import 'tailwindcss' source(none)`, `./palette.css`, `./tokens.css` (temporary, so current classes keep working; B replaces them), and the existing fonts and site tokens.
  - Add `@source` for `site/components`, `site/marketing/ui.tsx`, and every kit file the site still imports (from the `grep "from '@/components"` list in `resources/js/site`; temporary, each C brief deletes its lines).
  - Keep the `:root, [data-portal='site']` selector (PortalTokenGuard reads it).
- `/home/user/myproject/vite.config.js` inputs as in §2.
- `/home/user/myproject/vitest.config.ts`: include `resources/js/site/**/*.test.ts`.
- `/home/user/myproject/resources/js/documents/plugin.js`: also write `site.html`.
- `/home/user/myproject/resources/js/renderer/registry/types.ts`: new fields, remove `groups`.
- `/home/user/myproject/resources/js/renderer/registry/{marketing,blog,errors}.ts`: wire `head`, `assets` and `document` per entry. The 404 entry uses `htmlDir:false` only after D; until then it is like the other error pages.
- `/home/user/myproject/resources/js/renderer/registry/pages.ts`: delete `pageGroups`.
- `/home/user/myproject/resources/js/renderer/render/templates.ts`: as in §2.
- `/home/user/myproject/resources/js/renderer/prerender.ts`: use `site.html` and the `errors.css` entry, and remove `CLIENT_ENTRY`/`SITE_STYLES`.
- `/home/user/myproject/app/Core/Render/SitePage.php`:
  - Use `SiteDocument`; no bootstrap JSON or `spa` config.
  - Renderer unavailable → prerendered 503 + `Retry-After: 60`, `Cache-Control: no-store`, `Log::error('site.render_unavailable')`. `errors.*` templates rethrow so `ErrorPageResponder` keeps the original response.
  - Drop the `$spa` parameter (no caller passes it).
- `/home/user/myproject/app/Core/Render/DTO/RenderedPage.php`: add `assets`, `htmlDir`, `bodyClass`.
- `/home/user/myproject/app/Core/Render/Services/HttpRenderer.php`: parse the new fields.
- `/home/user/myproject/app/Core/Render/Testing/FakeRenderer.php`: return `assets` = `['resources/js/spa/styles/site/{area}.css']`.
- `/home/user/myproject/app/Core/Render/SitePageCache.php`: store and restore the new fields.
- `/home/user/myproject/app/Core/Spa/SpaHost.php`: remove `Site` if nothing else uses it.
- `/home/user/myproject/scripts/check-build-budget.mjs`: per-page site budget from the manifest (CSS + eager JS closure), with generous caps (I tightens), and assert site JS entries import only `phonePicker`.

**Delete:**
- `/home/user/myproject/resources/js/site/entry-client.tsx`
- `site/marketing/MarketingHead.tsx`, `site/blog/BlogHead.tsx`, `site/components/head/Seo.tsx` (after their tags move)
- the favicon links in `SiteLayout.tsx` and the JsonLd in `MarketingLayout.tsx`

**Tests:**
- Rewrite `/home/user/myproject/tests/Feature/Core/Render/SitePageTest.php`: no `app-bootstrap`, no `#root`; lang and dir; renderer head inserted; asset tags at the marker; nonce on every script; cached head and body reused with a per-request nonce; renderer down → 503 prerendered, not cached.
- Update `/home/user/myproject/tests/Unit/Core/Render/HttpRendererTest.php`, `/home/user/myproject/resources/js/renderer/{documents.test.ts,render/document.test.ts,prerender.test.ts}` and the registry contract tests: every page entry has head, assets and only image preloads hoisted.
- `ErrorPagesBuildTest` must still pass.

**Check:** `npm run build`, then `npm run budget`, then `npm run test:renderer`. View-source of `/en/about`: no `/build/assets/*entry-client*`, one stylesheet, and the head order matches `prod-head/en_about.head.html` apart from values.

### B. Shared layout, tokens, fonts, controls, icons, nav (complex)
**Goal:** header, drawer, locale switch, footer, skip link, focus ring, scroll padding, fonts and buttons pixel-equal to production, working without JS.

**Production sources:**
- `P/public/css/filament/public/home.css`:

  | Lines | What |
  |---|---|
  | :4-45 | fonts |
  | :47-126 | tokens |
  | :143-189 | html/body, scroll-padding, smooth scroll, RTL font order |
  | :288-347 | icon sizes |
  | :355-358 | focus ring |
  | :364-379 | skip link |
  | :390-438 | `.tl-btn` family |
  | :516-972 | nav, locale switch, Sign in |
  | :1995-2221 | footer |
  | :2563-2768 | ≤1080 nav and drawer |

- `P/resources/views/partials/{public-nav,public-locale-switcher,public-footer}.blade.php`
- `P/public/js/filament/public/public-nav.js`
- Recon appendix A §1–2 (values already resolved, with lines)

**Create:**
- `/home/user/myproject/public/fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2` (cp from `P/public/fonts/...`). Keep the static files; the PDF renderer uses them, check `resources/js/renderer/render/fonts.ts`.
- `/home/user/myproject/resources/js/site/ui/controls.tsx`: `SiteButton`, `SiteInput`, `SiteSelect`, `SiteTextarea`, thin wrappers with prop passthrough.
- `/home/user/myproject/resources/js/site/ui/buttons.ts`: class recipes for production's `.tl-btn` variants (primary, secondary, nav/mint, green hero, ghost, outline) as Tailwind strings using tokens.
- `/home/user/myproject/resources/js/site/ui/icons.tsx`: Heroicons v2 outline (blade-heroicons 2.7.0 in `P/composer.lock:358`).
  - Get the full list: `grep -rho "x-heroicon-[a-z0-9-]*" P/resources/views/{public,partials,components,errors}`.
  - Copy each `<svg>` path from production HTML (curl GET theralink.cloud pages).
  - Sizes: CSS-forced 24px, with production's per-place overrides (`home.css:288-347`).
- `/home/user/myproject/resources/js/site/enhance/nav.ts`: TypeScript port of `public-nav.js:1-151`. Hash on locale links, listbox toggle, outside pointerdown, Esc returns focus, link-click close (except locale options), `matchMedia('(min-width: 1081px)')` close, English aria-label strings. It may set `tl-nav-enhanced` for parity, but the CSS must not depend on it.
- `/home/user/myproject/resources/js/site/enhance/nav.test.ts` (jsdom): render the `marketing.about` fixture with `renderPageParts` into `document.body`, run nav, assert open/close, aria-expanded, English labels in `ar`, hash appended, Esc focus.

**Change:**
- `/home/user/myproject/resources/js/spa/styles/site.css`:
  - Production tokens as `@theme` (e.g. `--color-tl-text:#1F2A37`, `--color-tl-muted:#6B7280`, `--color-tl-blue:#1A6B9E`, green `#4CAF93`, mint `#5FD3AE`, navy `#0A1F2E`, surface, borders, and production shadow values as `--shadow-tl-*`).
  - `@font-face` per `home.css:4-45` (Manrope 400 700; IBM Plex variable 100 700, Arabic unicode-range); `html[dir=rtl]` font order.
  - Base rules; `@layer components` for the nav filament `::before` (:538-548), hamburger bar morph (:834-874), drawer states.
  - Delete the first-block padding rule (:58-73). Each C brief sets its page's top padding.
  - The temporary `tokens.css` import stays until I.
- `/home/user/myproject/resources/js/site/components/layout/{SiteLayout,SiteNav,SiteFooter,LocaleSwitcher}.tsx`:
  - Production markup and hooks (`data-public-nav`, `data-nav-toggle`, `data-nav-menu`, `data-locale-switcher`, `data-locale-trigger`, `data-locale-menu`, `data-locale-option`; ids `tl-public-mobile-menu`, `tl-nav-locale-menu-{desktop,mobile}`).
  - Locale options are `<a role="option" hreflang lang href>` with "EN"/"AR" codes.
  - Production noscript `<style>` via `dangerouslySetInnerHTML`, CSS with `var()` only.
  - Footer per `public-footer.blade.php`: `aria-current` only on blog; copyright year from the server.
  - Main: `tabIndex={-1}` except on Home (`P/resources/views/public/home.blade.php:283`).
  - Remove every `@/components/common` import here.
- `/home/user/myproject/app/Http/Resources/Site/SiteChromeResource.php` (locale URLs): copy production exactly, including the oddities.
  - About and Policies get the Route::view defaults appended: `?view=public.about&status=200` and `?view=public.policies&status=200`.
  - The incoming query is then concatenated as `'?'.$query`, exactly like `public-nav.blade.php:10-24` (yes, a second `?` when both exist).
  - One documented constant, so it can be removed in one line.
- `/home/user/myproject/tests/Unit/Architecture/DesignSystemContractGuardTest.php`: add `'resources/js/site/ui/controls.tsx'` to `DESIGN_SYSTEM_PARITY_EXEMPT_FILES` with `// site parity: no client React, production markup` (pending Q1).
- `/home/user/myproject/tests/Feature/Site/SiteChromeResourceTest.php`: assert the copied URLs.

**Check:**
- Breakpoints: at 1080 the drawer shows, at 1081 the desktop nav. With JS off at 1080 the drawer is open with the locale list.
- Arabic header labels; the renderer-group test for locale links.
- `$PEST tests/Unit/Architecture`.

### C0. Phone picker, static and enhanced (complex)
**Goal:** production's country picker as server markup (all options) plus enhancement, reusable by Contact (eager) and the Home waiting list (lazy JSON).

**Production sources:**
- `P/resources/views/components/phone-country-input-static.blade.php:18-108` (markup, hidden E.164 `name=phone`, local input without a name, LB maxlength 10 else 19)
- `P/public/js/shared/flag-searchable-select.js` (static-picker part)
- `P/public/css/public/contact-phone-picker.css` (contact variant)
- the picker rules in `P/public/css/filament/public/waiting-list.css` (waitlist variant)

**Create:**
- `/home/user/myproject/resources/js/site/ui/PhonePicker.tsx`: options as `SiteButton`; flags `<img loading=lazy decoding=async>` from flagcdn; short component classes, because 245 rows make class length a budget item.
- `/home/user/myproject/resources/js/site/enhance/phonePicker.ts`: exports `enhancePhonePicker(root)` and `renderOptions(root, options)` for the JSON path.
- `/home/user/myproject/resources/js/spa/styles/site/phone-picker.css`, imported by `home.css` and `contact.css`.
- `phonePicker.test.ts` (jsdom): search filter, keyboard, outside close, E.164 sync, Lebanese digits error from `tl-i18n` `lebaneseDigitsError`.

### C1. Home (complex, needs C0)
**Goal:** Home equal to production.
- Hero: copy stagger, media fade, card entrance, logo loader, thread `#60A5FA`, top padding 100/96/88.
- Waiting-list band, card and modal; wheel; problem → solution; testimonials (`#94A3B8`); plans (all states); clinical record; closing CTA (bottom padding).
- Plus the approved visible 7-question FAQ, styled per `P/public/css/filament/public/home.css:1925-1993` with Y's section markup `Y/resources/views/public/home.blade.php:665-684`.

**Production sources:**
- `P/resources/views/public/home.blade.php:126-715`
- `P/resources/views/public/partials/{waiting-list-section,clinical-record,closing-cta}.blade.php`
- `P/resources/views/partials/public-subscription-plans.blade.php`
- `P/resources/views/components/logo-loader.blade.php` and `P/public/css/logo-loader.css`
- `P/public/css/public-home.css` (sections :214-2372; breakpoints :2377-2961; reduced motion)
- `P/public/css/filament/public/waiting-list.css`
- `P/public/js/public-home.js`:

  | Lines | What |
  |---|---|
  | :190-258 | hero |
  | :298-338 | reveal |
  | :497-513 | billing |
  | :575-648 | marquee |
  | :777-995 | wheel |
  | :1013-1137, :1252-1335 | modal and success |
  | :1363-1406 | csrf refresh |
  | :1416-1487 | validation |
  | :1513-1537 | responses |

- Recon appendix B tables

**Create:**
- `/home/user/myproject/public/loadingspinner.png` (cp from P)
- `/home/user/myproject/resources/js/site/enhance/home.ts`
- `home.test.ts` (jsdom): billing swap from payload, modal open/Esc/focus trap, 422/419/success with mocked fetch, wheel keys, reveal

**Change:**
- `/home/user/myproject/resources/js/site/marketing/home/{HomeHero,HomeSections,FeatureWheel}.tsx`; `/home/user/myproject/resources/js/site/components/PlanComparison.tsx` (rewrite as `site/marketing/home/Plans.tsx`); `/home/user/myproject/resources/js/site/components/sections/WaitingListForm.tsx` (rewrite as static markup)
  - Hub and spokes become `SiteButton`.
  - Phone placeholder is `marketing.waitlist.phone_placeholder` ("+961 70 123 456").
  - `tl-plans-payload` and `tl-i18n` JSON scripts.
  - Remove `useReveal`, WAAPI hooks and every kit, API-client and Lucide import.
  - The waiting-list POST stays `fetch` to `/waiting-list` after GET `/csrf-token` (`X-CSRF-TOKEN` header).
  - No `_token` in the markup: Home is cached.
- `/home/user/myproject/resources/js/spa/styles/site/home.css`: component layer for motion, keyframes and gated states from `public-home.css`.
- `/home/user/myproject/resources/js/renderer/registry/marketing.ts`: home fixture, if the schema changes.

**Keep:** `/home/user/myproject/resources/js/site/marketing/home/wheelMath.ts`, `recordDrawings.ts`, `heroThread.ts` (pure math, reused by `home.ts`).

**Tests:** marketing registry snapshot; `tests/Feature/Site/MarketingPagesRenderTest.php` (renderer group: plans, FAQ 7, waiting list open and closed, no `_token`/`csrf` in the body).

### C2. About (complex)
**Goal:** About per recon appendix C §1A.
- Hero padding 88/84/76; white body.
- Heroicons: user, user-circle, calendar-days, identification, clipboard-document-list, document-chart-bar, shield-check, list-bullet, document-check, building-office-2, user-group.
- 12px radii; production shadows; gradient start `#207FBF` (token).
- Approved visible 4-question FAQ (`Y/public/css/filament/public/about.css:647-649` plus the `home.css:1925-1993` FAQ rules).

**Production sources:** `P/resources/views/public/about.blade.php:47-288`, `P/public/css/filament/public/about.css`, `P/public/js/filament/public/about-connection-map.js` (set dash offsets synchronously, then reflow, :100-119).

**Change:**
- `/home/user/myproject/resources/js/site/marketing/about/{AboutSections,ConnectionMap}.tsx` (static markup with production hooks)
- `/home/user/myproject/resources/js/spa/styles/site/about.css`

**Create:** `/home/user/myproject/resources/js/site/enhance/about.ts` and `about.test.ts`. Reuse `/home/user/myproject/resources/js/site/marketing/about/connectionMap.ts`.

### C3. Policies (simple)
**Goal:** Policies per recon appendix C §1B.
- Glance padding 132/128 px.
- Copy production's ≤768 band shorthand cascade (`policies.css:1106-1108`).
- h2/h3/h4 bold; 12px/8px radii; icons circle-stack, lock-closed, building-office-2, envelope, squares-2x2, clipboard-document-check, folder, user-circle, arrow-down-tray.
- `:target` highlight and `scroll-margin` 84px (`policies.css:467-485`); print rules (`policies.css:1266-1307`); ≤480 legal inset 1.1rem; contact buttons flex 1 at ≤768.
- `+`/`−` and `✓` drawn in CSS (not text nodes).
- Approved "Last updated" styled per `Y/public/css/filament/public/policies.css:255-264`.
- No page JS.

**Change:** `/home/user/myproject/resources/js/site/marketing/policies/PoliciesSections.tsx`, `/home/user/myproject/resources/js/spa/styles/site/policies.css`.

### C4. Contact page markup (complex, needs C0)
**Goal:** Contact pixel-equal to production, and a working plain POST.
- Top padding 84; ≤480 side padding 1rem; grid collapse at 860; aside sticky top 72px.
- Inputs 40px, 0.875rem always; production focus ring; errors 0.75rem/500 `#ef4444`; valid hint green; boxed privacy note; submit min-width 8.5rem, height 2.625rem, with the heartbeat loader markup.
- Alerts, validation summary and success `role=status` rendered from props.
- No placeholders; "Choose an enquiry type" option; textarea rows 5.
- Hidden `_token`, `_contact_token` and honeypot.
- Full country list from props via `PhonePicker`.

**Production sources:** `P/resources/views/public/contact.blade.php:42-328`, `P/public/css/filament/public/contact.css`, recon appendix D §A–B.

**Change:**
- `/home/user/myproject/resources/js/site/marketing/contact/ContactSections.tsx`: static markup, no hooks, no kit or API imports.
- `/home/user/myproject/resources/js/site/marketing/schema.ts`: `form.csrfToken`, `form.phoneCountries`, `form.phone {iso, local}`; drop `phoneCountriesUrl`.
- `/home/user/myproject/resources/js/renderer/registry/marketing.ts`: contact fixture.
- `/home/user/myproject/app/Http/Resources/Site/Marketing/ContactPageProps.php`: `csrfToken` = session token; `phoneCountries` = `PhoneCountryHelper::options()`; `phone` = `PhoneCountryHelper::split(old phone)`.
- `/home/user/myproject/resources/js/spa/styles/site/contact.css`

**Tests:**
- `tests/Feature/Contact/ContactFormTest.php`: props contain `csrfToken` and 245 options.
- Renderer-group assertion that the form HTML contains `name="_token"` with the session token and `name="_contact_token"`.

### C5. Blog (simple)
**Goal:** blog index, category and article per recon appendix D §C.
- Hero: pale-green gradient, dark text, h1 weight 600.
- Container `min(100%,1220px)` + gutter; card radius 1.5rem with a −3px lift; 16:9 crops.
- Article CTA gradient, centred; h1 22ch/600.
- Pagination window `onEachSide(1)`: copy production's paginator markup.
- Mobile TOC as `<details>` (no Radix Collapsible); search form with `SiteInput`/`SiteButton`.
- Literata on article pages (cp `P/public/fonts/literata/*.woff2`; preload rule from `P/resources/views/layouts/blog.blade.php:15-17`).

**Production sources:** `P/resources/views/public/blog/*.blade.php`, `P/resources/views/layouts/blog.blade.php`, `P/public/css/filament/public/blog.css`, `P/public/js/blog.js` (category centring).

**Change:** `/home/user/myproject/resources/js/site/blog/*.tsx`, `/home/user/myproject/resources/js/site/components/content/*.tsx`, `/home/user/myproject/resources/js/site/pages/blog/*.tsx`, `/home/user/myproject/resources/js/spa/styles/site/blog.css`, `/home/user/myproject/resources/js/site/enhance/blog.ts`.

**Tests:** `tests/Feature/Site/BlogRenderedHtmlTest.php` (renderer group), blog registry snapshot.

### D. 404 page from main (complex)
**Goal:** production's 404, role-aware, with status 404.
- "This page pulled a muscle.", spine puzzle, neck stretch, "Back to home" / "Back to dashboard", Go back for signed-in users.
- Unmatched GET routes run inside the `web` group so the user is known: this is how main did it, `Route::fallback` with the `web` middleware.

**Production sources:**
- `P/resources/views/errors/404.blade.php:1-136`, `P/resources/views/errors/partials/{not-found-spine,not-found-stretch-figure}.blade.php`
- `P/public/css/errors-404.css`, `P/public/js/errors-404.js`
- `P/app/Core/ErrorPages/NotFoundPageContext.php`, `P/app/Http/Controllers/NotFoundFallbackController.php`, `P/routes/web.php:209-226`, `P/config/not_found_page.php`, `P/tests/Feature/Errors/NotFoundPageTest.php`

**Create:**
- `/home/user/myproject/app/Core/ErrorPages/NotFoundPageContext.php` (port, unchanged logic)
- `/home/user/myproject/app/Http/Controllers/NotFoundFallbackController.php` (port)
- `/home/user/myproject/config/not_found_page.php` (copy)
- `/home/user/myproject/resources/js/site/errors/{NotFoundPage,NotFoundSpine,NotFoundStretchFigure}.tsx`: production class names `nf-*` and `data-nf-*` hooks; text via `t()`.
- `/home/user/myproject/resources/js/spa/styles/site/not-found.css`: `errors-404.css` ported verbatim into `@layer components` with the Manrope face and no Tailwind preflight (Q2).
- `/home/user/myproject/resources/js/site/enhance/not-found.ts` (port of `errors-404.js`) and `not-found.test.ts` (jsdom, fake timers: stretch countdown, puzzle shuffle count, Go back visibility).
- `/home/user/myproject/tests/Feature/Errors/NotFoundPageTest.php`: port main's 17 cases on FakeRenderer props (guest locale home, `/` for no locale segment, per-role dashboard, locked therapist, trashed/inactive = guest, no `last_seen` write, unknown POST guest 404, 405 on a known path, OPTIONS 200 with Allow), plus a renderer-group markup case.

**Change:**
- `/home/user/myproject/routes/web.php`: append main's two fallback routes. The `withoutMiddleware` list is `RejectSoftDeletedAuthenticatedUser`, `RejectExpiredTherapistSubscription`, `RecordUserLastSeen`; `BlockDuringMaintenance` does not exist on the branch.
- `/home/user/myproject/app/Http/Errors/ErrorPageResponder.php`: for 404, props from `NotFoundPageContext::resolve($request)` plus the config game values.
- `/home/user/myproject/resources/js/site/errors/schema.ts`: a separate 404 schema.
- `/home/user/myproject/resources/js/renderer/registry/errors.ts`: `errors.404` → `NotFoundPage`, `document {htmlDir:false}`, assets `not-found.css` + `not-found.ts`, head per `prod-head/404.head.html`, also prerendered static to `public/build/errors/404.html` with guest props.
- `/home/user/myproject/lang/{en,ar}/errors.php`: 404 keys. The Arabic values are the **English** text, because production is English-only.
- `tests/Feature/Errors/ErrorPagesTest.php`, `ErrorPagesBuildTest.php` (404.html exists), errors snapshot.

**Check:** `/xyz`, `/ar/xyz` (lang="ar", no dir, English), signed-in physio sees "Back to dashboard"; POST `/xyz` → guest.

### E. Head values, structured data, crawler files (simple)
**Goal:** every head tag and value equal to `prod-head/` except the approved differences, and the copy back to production.

**Change:**
- `/home/user/myproject/app/Http/Resources/Site/Marketing/MarketingSeo.php`:
  - Arabic font preload → `ibm-plex-sans-arabic-wght-normal.woff2`.
  - Add absolute `icons` (`asset('favicon.ico').'?v='.mtime` etc., per `prod-head/en_home.head.html:32-34`).
  - Home `preloadImages`: `homepage.webp`, `spin-images/patient records.webp`, `type=image/webp`.
- `/home/user/myproject/app/Http/Resources/Blog/BlogHead.php`: absolute icons; Organization LD in head (`prod-head/en_blog.head.html:17-24`).
- `/home/user/myproject/resources/js/site/head/*.ts`: use the new props; SoftwareApplication description → `site.seo.schema_description`.
- `/home/user/myproject/lang/{en,ar}/site.php`:
  - `seo.description`, `og_description`, `twitter_description` from `P/lang/{en,ar}/public/seo.php:6,8,10`.
  - Add `seo.schema_description` from `seo.php:12`.
- `/home/user/myproject/lang/{en,ar}/marketing.php`: `hero.support` from `P/lang/{en,ar}/public/hero.php:18`.
- `/home/user/myproject/public/robots.txt`: byte-equal to `P/public/robots.txt` (restores the `Disallow: /livewire` lines).

**Tests (renderer group):**
- New `/home/user/myproject/tests/Feature/Site/SiteHeadParityTest.php`: normalized tag lists vs fixtures copied to `/home/user/myproject/tests/Fixtures/site/prod-head/*.head.html`, all 11 pages. Drop asset tags on both sides; JSON-LD compared as parsed objects. Allowed: Home WebSite LD and Organization `sameAs`.
- New `SiteNoJsParityTest.php`: text and links vs `tests/Fixtures/site/prod-nojs/*`. Allowed: Home and About FAQ, Policies "Last updated".
- Update `MarketingSeoHtmlTest.php` and `PublicSeoBaselineTest.php`.

### F. Contact behaviour and synchronous mail (complex, needs C4)
**Goal:** client validation, JSON submit without reload (decision 11), and production's mail path.

**Production sources:** `P/public/js/filament/public/contact.js:1-251`, `P/app/Domains/PublicIntake/Submissions/Services/ContactSubmissionService.php:22-41`, `P/resources/views/mail/contact-form-received{,-text}.blade.php`.

**Create:** `/home/user/myproject/resources/js/site/enhance/contact.ts`.
- Field config and messages per `contact.js:4-69`, reading `tl-i18n`; `focusFeedback`; `pageshow` re-enable.
- Submit: `fetch(form.action, POST, JSON, Accept: application/json, X-CSRF-TOKEN from _token)` with the fields, `website` and `_contact_token`.
- Responses:

  | Response | Handling |
  |---|---|
  | `ok` | production-styled success alert, reset, rotate token |
  | `reload` | `location.reload()` |
  | 422 | summary + field errors |
  | 419 | refresh `/csrf-token`, retry once |
  | 429 | rate-limit alert |
  | 500 | failure alert with mailto |

- Loader: label "Sending…" and the heartbeat. The picker is a static import.
- `contact.test.ts` (jsdom).

**Change:**
- `/home/user/myproject/app/Domains/PublicIntake/Submissions/Services/ContactSubmissionService.php`: restore production: send inline, catch `Throwable`, `Log::error('contact.mail_delivery_failed', [submission_id, exception_type, mailer])`.
- `/home/user/myproject/resources/js/mail/ContactReceivedMail.tsx` and `/home/user/myproject/lang/{en,ar}/mail.php` (`contact_received.*`, "Not provided"): HTML and text parts equal to the production Blade mail (fields, order, labels, time format).
- Mail template decision: keep the React template through `ReactMailable`. Blade views are banned on the branch (BladeFreeGuardTest), and `ReactMailable` is its only mail path; what must equal production is the stored row, subject, From/Reply-To, content and failure handling, all of which this delivers.

**Delete:** `/home/user/myproject/app/Domains/PublicIntake/Submissions/Jobs/SendContactFormMailJob.php`.

**Tests:**
- `tests/Feature/Contact/ContactFormTest.php`: `Mail::fake()`, `assertSent(ContactFormReceived)` with no queue; a mailer that throws → still success, logged, row stored; no-JS 303/302/429/neutral-303 paths.
- `tests/Feature/Mail/MailRenderContractTest.php` and `Support/MailContractCases.php`.

### G. Renderer fallback and compose (complex)
**Goal:** serve the last good HTML when the renderer is down, times out or refuses.

**Create:** `/home/user/myproject/app/Core/Render/SiteStaleStore.php`.
- Key: `site-stale:{page}:{locale}:{sha1(variant)}`, never without locale.
- Value: head, body, assets, document, deploy id, stored_at.
- TTL: `renderer.site_stale.ttl`. Skip rewrite if newer than `renderer.site_stale.refresh_seconds`.

**Variant policy, inside `SitePage` by template name (no caller edits):**
- Default: request path without query; only GET, status 200, guest.
- `marketing.contact`: only pristine renders (no values, errors or flash, status 200). The literal `form.token` and `form.csrfToken` are replaced by placeholders before storing, and filled with the current request's fresh values when served.
- `errors.*`: guest only. The variant is `homeUrl` for the 404 and `guest` for other codes. Served with the requested status.

**Change:**
- `/home/user/myproject/app/Core/Render/SitePage.php`: catch `RendererUnavailableException`, `RendererValidationException` and `RendererException`; `report()`; serve stale with `Log::warning('site.render_fallback', {page, locale, reason, age, cross_deploy})`; cold miss as in §2.
- `/home/user/myproject/config/renderer.php`: `site_stale => ['ttl'=>2592000, 'refresh_seconds'=>300, 'retry_after'=>60]`, and `retries.page_times => 0`. No `env()` on the new keys. `timeouts.page` stays the documented site timeout.
- `/home/user/myproject/app/Core/Render/Services/HttpRenderer.php`: per-kind retries.
- Compose: `docker-compose{,.prod,.staging}.yml` already have `restart: unless-stopped` and a `/health` healthcheck; `docker-compose.local.yml` overrides the renderer without them. Make all four explicit.
- Optional: `/home/user/myproject/app/Console/Commands/SiteWarmCommand.php` (renders home, about, policies, contact (pristine), blog index × en/ar, plus the 404 guest variants through `app()->handle()`), with a deploy step proposal for the user.

**Tests:**
- `SitePageTest`: stale hit 200; AR never served EN; contact stale has fresh token and csrf, never another visitor's; contact with errors not stored; signed-in not stored; 404 stale keeps 404; cold miss 503 + Retry-After; validation error path.
- `HttpRendererTest`: page retries 0.
- New `/home/user/myproject/tests/Feature/Errors/ComposeRendererServiceTest.php`.

### H. Sitemap (simple, its own files; nginx hunk after A1)
**Files that belong to the sitemap fix (cherry-pick set):**
- **Create** `/home/user/myproject/app/Http/Seo/SitemapBuilder.php`:
  - Built from named routes: `route('public.home'|'about'|'contact.show'|'policies', [locale], absolute:false)` on `rtrim(config('app.url'))`, so no hard-coded host.
  - en and ar with hreflang en/ar/x-default.
  - Blog index en (ar only when `blog.arabic_enabled`).
  - Published posts with `robots === 'index,follow'` (alternates only when Arabic is on), and active categories that have such posts.
  - Keep the `blog:sitemap`+variant cache key so `BlogSeoCache::forget` still clears it.
- **Create** `/home/user/myproject/app/Http/Controllers/PublicSite/SitemapController.php`.
- **Change** `/home/user/myproject/routes/blog.php:24`: one line, point to the new controller.
- **Change** `/home/user/myproject/app/Http/Controllers/PublicSite/BlogSeoController.php`: remove `sitemap()`/`buildSitemap()`.
- **Change** `/home/user/myproject/docker/nginx/{production,staging,default}.conf`: add `try_files $uri /index.php?$query_string;` to `location = /sitemap.xml`.
- **Tests:**
  - `/home/user/myproject/tests/Feature/Seo/SitemapTest.php` (structure, hreflang, noindex post excluded, Arabic toggle).
  - `/home/user/myproject/tests/Feature/Seo/SitemapUrlsReturnOkTest.php`: seed posts, parse every `<loc>`, GET its path, `assertOk()`.
  - `/home/user/myproject/tests/Feature/Seo/NginxSitemapConfigTest.php`.
  - Update the sitemap cases in `BlogMediaAndSeoTest`, `PublicSeoBaselineTest`, `BlogArabicToggleTest`.

### I. Cleanup, budgets, final verification (complex, last)
**Delete dead site-only code:**
- `site/marketing/useReveal.ts`, `site/components/PlanComparison.tsx`, `site/components/sections/WaitingListForm.tsx`, `site/components/head/JsonLd.tsx` (moved), `LocaleSwitcher` Radix remnants.
- The temporary kit `@source` lines and the `tokens.css`/`palette.css` imports in `site.css`.
- `site,marketing,blog,errors` from the browser `lazyModules` glob in `/home/user/myproject/resources/js/spa/lib/i18n/messages.ts`, if no panel code loads them.
- Kit components used only by the site (grep, e.g. `PricingCard`, `ComparisonTable`, `SegmentedControl`, `common/loading/LogoLoader` if site-only), with their guard listings.
- Unused lang keys: contact placeholders, `site.entity.*` if unused.

**Add** `/home/user/myproject/tests/Unit/Architecture/SiteNoClientKitGuardTest.php`: no `@/components`, `@/lib/api`, `react-router` or `react-dom/client` imports under `resources/js/site` (allow `@/lib/i18n/*` server-side), and no `hydrateRoot`.

**Measure:**
- Run `recon/scripts/perf.mjs`, 3 runs, median, prod vs local, with a per-resource breakdown. Write `recon/perf-phase2.json`.
- Pin exact caps in `check-build-budget.mjs`, and add a renderer-group HTML size cap per page.
- Gate: bytes and requests ≤ prod per page.

**Update docs:** `/home/user/myproject/.cursor/rules/theralink.mdc` lines 89, 93, 118 (entry-client, the site kit on the app kit); `/home/user/myproject/docs/[09] Sweid/react-conversion/4-docker-build-deploy.md:103` ("pages fall back to client rendering").

**Final run:** full Pest, tier 3 renderer group, `npm run budget`, and screenshots at all widths in EN and AR (then delete them).

---

## 4. PHP files expected to change, against the hard rule

| File | Brief | Allowed because |
|---|---|---|
| `app/Core/Render/SitePage.php`, `SitePageCache.php`, `DTO/RenderedPage.php`, `Services/HttpRenderer.php`, `Testing/FakeRenderer.php`, new `SiteDocument.php`, `Support/SiteAssets.php`, `SiteStaleStore.php`; `app/Core/Spa/SpaHost.php` | A2, G | Renderer fallback (decision 10). No-client-React document and head identity (decisions 6, 11). |
| `config/renderer.php` | G | Tunables in config (decision 10). |
| `app/Http/Resources/Site/Marketing/MarketingSeo.php`, `app/Http/Resources/Blog/BlogHead.php` | E | Head identity: font file, absolute icons, image preloads (decisions 2, 6; fonts must match). Presentation props only. |
| `app/Http/Resources/Site/SiteChromeResource.php` | B | Locale links as production URLs, with the oddities (decisions 1, 9). |
| `app/Http/Resources/Site/Marketing/ContactPageProps.php` | C4 | All countries in the HTML (decision 8); CSRF token for the no-JS POST path. |
| `app/Domains/PublicIntake/Submissions/Services/ContactSubmissionService.php`; delete `Jobs/SendContactFormMailJob.php` | F | Production contact email path (decision 5). |
| `app/Http/Errors/ErrorPageResponder.php`, new `app/Core/ErrorPages/NotFoundPageContext.php`, new `app/Http/Controllers/NotFoundFallbackController.php`, `routes/web.php`, new `config/not_found_page.php` | D | 404 with role-aware link (explicitly allowed). |
| New `app/Http/Seo/SitemapBuilder.php`, `app/Http/Controllers/PublicSite/SitemapController.php`, `routes/blog.php` (1 line), `BlogSeoController.php` (removal) | H | Sitemap (explicitly allowed). |
| Optional new `app/Console/Commands/SiteWarmCommand.php` | G | Cold-miss mitigation for the renderer fallback. |

`ContactController.php`, `ProtectContactForm.php`, `PublicIntakeServiceProvider.php` and every other domain file stay unchanged. The JSON and PRG branches they already have cover decision 11 and the no-JS rules.

---

## 5. Risks and open questions

**Questions that need you:**
1. **Q1 (blocks B, C, D).** `DesignSystemContractGuardTest` bans raw controls in `resources/js/site`, and the `.cursor` rule says the site kit is built on the app kit. Leaving the kit (your decision) needs one parity exemption: `resources/js/site/ui/controls.tsx` (`SiteButton`, `SiteInput`, `SiteSelect`, `SiteTextarea`). Approve? Without it, the site has to keep the panel `Button`/`Input` and add site variants to the kit.
2. **Q2 (blocks D).** The 404 is 1,471 lines of bespoke CSS (SVG bones, keyframes, puzzle states). I plan to port it verbatim into `spa/styles/site/not-found.css` with production `nf-*` class names, instead of rewriting it as Tailwind utilities. It is the only reliable way to get pixel parity there. Approve?
3. **Q3.** Synchronous React mail depends on the renderer. If the renderer is down, the email fails and is only logged, while production would still have sent it. Keep strict production failure handling (log only), or queue the old job only when `RendererUnavailableException` is the cause?
4. **Q4.** `/llms.txt` still differs from production (branch adds "Entity facts"). It is crawler-read but backend-frozen. Revert it, or keep it?

**Decisions I made that you may want to overrule:**
- **Stray `?view=public.about&status=200`:** I chose to copy it, because those links are crawler-read and canonical tags cover the duplicate URLs. It is one removable constant, and I would recommend dropping it later. The same applies to the double `?` that production builds when a query is already present.
- **Contact submit:** with JS on, it is JSON without reload, per decision 11, which differs from production's full-page POST.

**Known risks:**
- **Budget.** The 299 KB variable Arabic font leaves only about 105–115 KB for HTML + CSS + JS on About and Policies; brief I must hold it.
- **Cached copy after a copy-only deploy.** The `SitePageCache` deploy id is the client manifest hash. A deploy that changes only lang copy keeps cached HTML with the old text for up to `site_cache_ttl` (1 h). Run the warm or forget step after such deploys.
- **Gzip and BREACH.** The contact page reflects input next to the CSRF token. The risk is low, but it exists.
- **Production oddities copied as is:** no-JS phone numbers are dropped (only the hidden E.164 field has a `name`); the English hamburger label on Arabic pages; the English 404 on Arabic.
- **Non-404 error pages** (400–429, 500/502/503) keep the branch look: they are out of this scope.
- **Shared working tree.** Concurrent `npm run build` or a renderer restart breaks other agents' runs, so builds must be serialized between briefs.

---

## 6. Answers (2026-11-21, binding for every brief)
- **Q1:** approved. Exempt only `resources/js/site/ui/controls.tsx` in `DesignSystemContractGuardTest`. Every other site file uses its `SiteButton`, `SiteInput`, `SiteSelect`, `SiteTextarea`.
- **Q2:** approved (orchestrator). Port the 404 CSS verbatim into `spa/styles/site/not-found.css`, keeping production's `nf-*` class names.
- **Q3:** send immediately, like production. When `RendererUnavailableException` is the cause, dispatch the same mail to the queue so it still arrives. Any other mail failure is only logged (`contact.mail_delivery_failed`), like production. Keep the queued job class for that one path only.
- **Q4:** `/llms.txt` goes back to production's exact output (drop "Entity facts"). Hard rule 3 allows changing only the sitemap.
- **Stray `?view=…&status=200`:** copy it, as the plan chose (production oddity, decision 9).
- **Agents:** every coder brief runs on Sonnet (`simple-coder`, model sonnet), the user's standing rule. The briefs marked "complex" are no exception.
