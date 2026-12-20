# Public landing pages: React recon (Phase 1)

Written 2026-11-21 on `work/from-play`. Read-only: no code, config or lang file was changed. Production was read with GET requests only, and no form was submitted.

Supporting material is in [landing-pages-react-recon/](landing-pages-react-recon/):

| Folder / file | What it holds |
|---|---|
| `prod-head/*.head.html`, `*.jsonld.json` | The verbatim `<head>` and every JSON-LD block of each production page in EN and AR, captured 2026-11-21 09:14 UTC (nonce and CSRF redacted). Item 7 baseline. |
| `prod-nojs/*.text.txt`, `*.links.json` | The text, links (`href`/`target`/`rel`), images and scripts each production page returns with no JavaScript. Item 8 baseline. |
| `prod-nojs/robots.txt`, `llms.txt`, `*.headers.txt` | Production robots, llms and response headers. Item 9 baseline. |
| `branch-diff/*.diff`, `*.headtags.diff` | Production vs this branch's React pages (`localhost:8080`): no-JS text diff and normalised head-tag diff per page. |
| `perf-prod.json`, `perf-local.json` | Raw performance runs (item 16). |
| `appendix/A-…E-….md` | The five full source-reading reports, with file:line references for every value. The per-page section tables (item 3) are in B, C and D. |

---

## 0. The premise does not hold: the public site is already React on this branch

The brief assumes the public pages are Blade under `resources/views/public/` and still need converting. **That is not true on `work/from-play`.**

- This branch has no `resources/views` directory at all. The public Blade views, their CSS and their JS were deleted by earlier commits on this branch:
  - `5da6ff18a` (About)
  - `d2f1bd90a` (Policies)
  - `3ec724116` (Home)
  - `b3c4a3d02` (Contact)
  - `aca0cf026` (blog)
  - `594783936` (error pages)
  - `5839b2cf4` (chrome partials)
- Every public page is already a **server-rendered React page**. The flow is:
  1. The controller calls `SitePage::make(...)` in [SitePage.php](app/Core/Render/SitePage.php).
  2. The page is rendered by a **Node renderer container**, with `renderToString` at `http://renderer:3100`.
  3. The HTML goes into the `site` host document.
  4. It is hydrated by [entry-client.tsx](resources/js/site/entry-client.tsx).
- Locally, every page answers with `"ssr":true`, full text in the first response, and `lang`/`dir` on `<html>`.
- Rule 13 ("do not delete the public Blade views") cannot be followed, because they are already gone. The production Blade source now exists only on `main`. I extracted it to the session scratchpad and read it from there.
- The plan these commits refer to is `docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md`. That file is not on this branch. The Track A–F progress rows it mentions do not exist anywhere in `docs/`.

**So the real job is a parity fix of an existing React port, not a conversion.** The port was built on `play`'s content and on the shared panel kit. On every page it differs from production in copy, structure, styling, the 404 page, and weight. The rest of this document measures those gaps against production, so Phase 2 can close them. The decisions this needs from you are in section 21.

### Headline gaps (production `main` → this branch)

| # | Gap | Where |
|---|---|---|
| 1 | **404 page is a different page.** Production has the "This page pulled a muscle." spine puzzle and neck stretch, with "Back to home" to `/{locale}/home`, landed on `main` in `48956d846`. The branch shows a generic card ("Page Not Found", "Go to Login"). The 404 status is kept. | §8, appendix D |
| 2 | **Copy and structure follow `play`, not production.** Home has a visible 7-question FAQ plus a 7-item FAQPage, and production has neither. About has a visible 4-question FAQ, and its FAQPage has 4 entries where production has 2. Policies has a "Last updated: 2026-09-19" line. The `hero.support` text differs. The Home meta, OG and Twitter descriptions differ in EN and AR. Home has an extra `WebSite` JSON-LD block. The SoftwareApplication description differs. | §7, §8, appendix B/C |
| 3 | **Every page ships about 2–3× production's bytes.** Production About is 481 KB in 10 requests. Branch About is 1.32 MB in 31 requests, including 24 JS files. Neither production nor the branch nginx compresses anything (no `gzip` in either `production.conf`), so these are real wire sizes. | §15, §16 |
| 4 | **Header and footer are restyled.** Production has a floating white pill nav with a mint Sign-in button, a pill active state and a 1080/1081 px breakpoint. The branch has a rounded rectangle, a blue Sign-in, an underline-colour active state and a 1024 px breakpoint. The footer has a different background, columns, sizes and centring. | §2, appendix A |
| 5 | **Shared-kit look on form and plan elements.** Contact inputs are 36 px instead of 40 px and use 16 px text on mobile. Focus rings, errors, buttons and the privacy box differ. The plan cards differ in almost every value, and the discount box, recommended ring, unavailable state and hover lift are missing. | §3, appendix B/D |
| 6 | **Hero motion on Home is missing.** The copy stagger, media fade, card entrance and logo loader are absent. The thread colour is wrong. | §5, appendix B |
| 7 | **The locale switch is JS-only.** Production's options are `<a href hreflang>` links that crawlers and no-JS visitors can follow. The branch uses a Radix menu calling `window.location.assign`. | §2, §10 |
| 8 | **Organization JSON-LD moved from `<head>` into `<main>`.** It also gained `sameAs` (Facebook and Instagram) that production does not output. | §7 |
| 9 | **Contact behaviour changed.** Submission is JSON with inline success. Mail is a queued job instead of being sent synchronously. Four placeholders were added. The grid collapses at 900 px instead of 860 px. | §12, appendix D |
| 10 | **Branch-wide regressions found in passing, outside this page set.** The admin maintenance gate (`BlockDuringMaintenance`) is gone. Appointment-link click recording is gone. The 404 is no longer role-aware for signed-in users. | §20 |

---

## 1. Public pages on this branch

Production serves `main` (Filament + Blade) at `https://theralink.cloud`. This branch is the React port. `play` is the branch the port took its content from. The reference column says which version should win under your rules.

| Page | URL(s) | Branch: controller → template | Production (`main`) | `play` vs `main` | Live in production | Reference |
|---|---|---|---|---|---|---|
| Locale entry | `/`, `/home`, `/about`, `/contact`, `/policies`, `/blog`, `/blog/{slug}` | `ResolvePublicLocale` returns 302 to `/{tl_locale or en}/…` with the query kept ([routes/site.php](routes/site.php), [routes/blog.php](routes/blog.php)) | Same middleware | same | `main` | `main` (identical) |
| Home | `/{en,ar}/home` | `HomeController` → `marketing.home` ([HomePage.tsx](resources/js/site/pages/marketing/HomePage.tsx), `site/marketing/home/*`) | `HomeController` → `public.home` Blade, `public-home.css/js` | play adds the visible FAQ (7), WebSite LD, new `hero.support`, new SEO description | `main` | `main` |
| About | `/{en,ar}/about` | `MarketingPageController::about` → `marketing.about` | `Route::view('public.about')` | play adds the visible FAQ (4) and new FAQ copy | `main` | `main` |
| Policies | `/{en,ar}/policies` | `MarketingPageController::policies` → `marketing.policies` | `Route::view('public.policies')` | play adds "Last updated" | `main` | `main` |
| Contact | `/{en,ar}/contact` GET and POST | `ContactController` → `marketing.contact` (not cached); POST keeps `ProtectContactForm` and `throttle:contact` | Blade form, PRG | same | `main` | `main` |
| Blog index, category, article, feed | `/en/blog`, `/en/blog/category/{slug}`, `/en/blog/{slug}`, `/en/blog/feed` | `BlogController` → `blog.index`, `blog.article`; `BlogSeoController::feed` | Blade `public/blog/*` | same | `main` (live, **0 published posts** today) | `main` |
| Arabic blog | `/ar/blog…` | `RedirectArabicBlog` returns 302 to EN (`BLOG_ARABIC_ENABLED` off) | same | same | `main` | `main` |
| 404 and errors | any unknown URL | `ErrorPageResponder` → `errors.{code}` React; 500/502/503 prerendered for nginx | `NotFoundFallbackController` → Blade 404 (spine puzzle); Blade 401–503 | play has the older 404 | `main` | `main` (404 is newer than the branch port) |
| sitemap.xml, llms.txt | `/sitemap.xml`, `/llms.txt` | `BlogSeoController` | same controller | — | **sitemap returns 404 in production** (see §9) | `main` |
| Waiting list | POST `/waiting-list`, GET `/waiting-list/phone-countries` (the GET is new) | `WaitingListController`, `HomeController::phoneCountries` | POST only; countries inlined in the HTML | — | `main` (section hidden in production today) | `main` |

**Item 8: other public pages. These are not in scope, and I'm waiting for your decision.** All of them are already React on this branch:

| Page | Branch | Production |
|---|---|---|
| `/login`, `/forgot-password`, `/verify-reset-otp`, `/reset-password/{t}`, `/two-factor-challenge` | React auth host (`SpaController`) | Blade |
| `/activate/{token}` | React auth host | Blade |
| `/book/{slug}`, `/booking/{token}` (public booking) | React booking host | **does not exist on `main`** |
| `/e/{token}` (exercise share) | React public host | Blade |
| `/map/{code}`, `/contact/{code}` (appointment links) | React public host, **no click recording** | Blade, records clicks |

Middleware differences that touch public pages:
- The branch `ResolvePublicLocale` drops PROD's exclusions for `admin-api`, `physio-api` and `livewire`. Those paths no longer exist on the branch, so this is harmless.
- `ApplyLocaleFromCookie` is new.
- `BlockDuringMaintenance` is removed (see §20).

---

## 2. Shared layout

Full element-by-element table with file:line: [appendix A §1–2](landing-pages-react-recon/appendix/A-layout-head-locale.md). Production values come from `main:public/css/filament/public/home.css`.

| Element | Production | Branch | Match |
|---|---|---|---|
| Header box | fixed, top `calc(12px + safe-area)`, left 10%, width 80%, min-h 56px (52px ≤1080), pad 6px 22px, radius 9999px, `#FFF`, shadow `0 1px 2px rgba(15,23,42,.04), 0 10px 28px rgba(15,23,42,.1)`, decorative filament `::before` | top 12px, width `min(100%-1.5rem,72rem)`, radius 16px, 1px border, `bg-background/95` + blur, pad 8px 16px, `shadow-elevated-soft`, no filament | No |
| Logo | `Logo-dashboards.webp`, crop 10.75×2.45rem, img 2.3rem scale(2.1); ≤1080 9.65×2.2rem / 2rem scale(2) | same file and alt; box 144×36px, h-8 scale-2.1, no ≤1080 step | Partial |
| Nav items, order, targets | Home, About Us, Blog (hidden in AR while blog Arabic is off), Policies, Contact Us → `/{l}/home …` | same | Yes |
| Nav link | 13.12px / 600 / `#6B7280`, pad 6px 10px, pill; hover `#1A6B9E` on 8% blue | 14px / 500 / `#0F172A`, pad 8px 12px, radius-md; hover `#F3F4F6` | No |
| Active link | `aria-current`, filled `#1A6B9E`, white text | `aria-current`, blue text only | No |
| Locale switch | `<a role=option hreflang lang href>` per locale in a JS-toggled listbox; works as links without JS (noscript CSS opens it in the drawer) | Radix DropdownMenu, `window.location.assign`; no `<a>`, so no switch without JS | No |
| Locale trigger | 36px, pill, 1px blue-24% border, 0.72rem / 700 uppercase, ls .06em | ghost button 32px, 14px / 500, radius 10px | No |
| Sign in | `<a href="/login">` 32px, pill, `#5FD3AE` bg and border, text `#0A1F2E`, 700 0.82rem, mint shadow; hover lift −1px, .18s | `<a href="/login">` 32px, radius 10px, `#1A6B9E` bg, white, 500 14px, no shadow | No (colour, radius, weight) |
| Hamburger | 40×40, 1px border, radius 12px, tinted bg, shadow; three bars, X morph 160ms | 36×36 bare ghost icon, Menu/X swap | No |
| Mobile breakpoint | `max-width:1080px` CSS / `min-width:1081px` JS | `lg` = 1024px | No |
| Drawer | top 100%+8px, pad 12px, gap 6px, radius 20px, max-h with scroll; links 46px tall, 15.36px / 700; Sign in full-width 48px pill | radius 16px, p-3, gap-1, no max-h; links 14px / 500; Sign in shares a row with the locale switch | No |
| Drawer behaviour | Esc closes and returns focus; outside pointerdown, link click and crossing 1081px close it | Esc closes, no focus return; others same; crossing 1024px closes it | Partial |
| Footer | navy with two radial gradients, 2px blue→mint top hairline, flex-wrap columns, centred ≤600px; labels mint 11px / 700 uppercase; links 14px / 600 white | flat `#0A1F2E`, no hairline, `md:grid-cols-3`, left-aligned on mobile; labels 12.48px / 600 at 70%; links 14px / 400 at 80% | No |
| Footer content | tagline, Explore (Home, About Us, Blog, Policies, Contact Us, Sign in), Reach us: `tel:+96170063104` "+961 70 063 104", `mailto:info@theralink.cloud`, Instagram `target=_blank rel="noopener noreferrer"`; `© {year} TheraLink…` | same values, targets and attributes | Yes |

Production inconsistencies to copy as they are (rule 1), not fix:
- On Arabic pages the hamburger `aria-label` is English. `public-nav.js` runs before `window.TL_I18N` exists.
- The locale-switch URLs on About and Policies carry a stray `?view=public.about&status=200` query, because `Route::view` defaults leak into the URL. You can see this in `prod-nojs/en_about.links.json`.
- `scenarios_aria_label` is English in the Arabic lang file.
- The Arabic `glance_4_copy` hard-codes `info@theralink.cloud` instead of reading config.

---

## 3. Per-page section tables

The tables are long (one row per element), so they live in the appendices, with production values resolved from the CSS and a branch match column:

- **Home**: [appendix B §1](landing-pages-react-recon/appendix/B-home.md). Hero, waiting-list band, features wheel, problem→solution, testimonials, plans, clinical record, closing CTA.
- **About and Policies**: [appendix C §1](landing-pages-react-recon/appendix/C-about-policies.md).
- **Contact**: [appendix D §B](landing-pages-react-recon/appendix/D-contact-blog-errors.md).
- **Blog and 404**: appendix D §C–D.

Gaps that repeat across pages (one fix each in Phase 2):

| Systemic gap | Production | Branch |
|---|---|---|
| First-section top padding | page-specific: Home 100/96/88px, About 88/84/76px, Policies 132/128px, Contact 84px | one rule in [site.css:65-73](resources/js/spa/styles/site.css) forces `calc(4.5rem+2rem)` = 104px everywhere |
| Text colours | text `#1F2A37`, secondary `#6B7280`, testimonials `#94A3B8` | `#0F172A`, `#667085` |
| Radius | 12px on cards and buttons, 8px on badges | `rounded-xl` = 16px, `rounded-lg` = 12px |
| Shadows | per-element values | `shadow-card`, `shadow-elevated(-soft)` tokens, none equal |
| Icons | Heroicons outline, forced to 24px (map 20/17px, hero cards 15px) | Lucide via `Icon`, 16 or 20px; several glyphs differ (therapist, records, reports, document-check, squares-2x2, three Home rows) |
| Headings | Policies h2/h3/h4 bold (UA default) | weight 400 after Tailwind preflight |
| Page background | Home hero `#FAFBFD`; About body `#FFF` | `#FFF`; the layout wrapper is cream `#FAF9F6`, which shows through the About FAQ band |
| Hover gating | `(hover:hover) and (pointer:fine)` | `hover:` only |
| Breakpoint edges | inclusive `max-width` at 1120/1080/960/768/640/600/480/430/380 | exclusive `max-*`, so each exact width takes the wider layout; at 960px the Home hero thread no longer meets the cards |

---

## 4. Breakpoints

| Production width | What changes (all pages unless noted) | Branch |
|---|---|---|
| ≤1120 | Home hero grid 1fr/1.2fr, smaller hero cards | `max-desktop` (<1120) ✓ |
| ≤1080 / ≥1081 | nav collapses to the drawer, nav height 52px; About hero stacks; Policies glance 2 columns | nav at 1024 ✗; content at `max-desktop-sm` (<1080) ✓ |
| ≤960 / ≥961 | Home hero stacks, card copy hidden, swap legend hidden, wheel caption shown, waiting card stacks | `max-tablet` (<960) / `tablet` (≥960) ✗ at exactly 960 |
| ≤860 | Contact grid one column, aside unstuck | 900 ✗ |
| ≤768 / ≥768 | About and Policies one column; record grid 3 columns at ≥768 | ✓ (exclusive edge) |
| ≤640 | closing CTA actions stack | ✓ |
| ≤600 | Home side padding 1.25rem, column CTAs, wheel 19.5rem, plan bar column; footer centred | mostly ✓; footer ✗ |
| ≤480 | About CTA stack, hero h1 size, Policies legal inset 1.1rem, contact side padding 1rem, submit full width | partial (Policies inset and contact padding missing) |
| ≤430, ≤380 | hero card positions, About map nodes, hub 88px | ✓ |
| print | Policies print stylesheet | none ✗ |

---

## 5. Animations and interactions

Details with durations and easings: appendix B §3 (Home), C §3 (About, Policies), D §D (404).

| Item | Production | Branch |
|---|---|---|
| Home hero copy stagger, .65s ease-out, delays .05/.18/.32/.46s | yes | **missing** |
| Home media fade, .9s; card entrance, .4s with delays .5–3.7s; logo loader | yes | **missing** |
| Home hero thread, 2.8s linear at 900ms | `#60A5FA` | timing ✓, colour `primary/60` ✗ |
| Hero card float, 6–8s infinite | yes | ✓ |
| Scroll reveal (IO .15, −40px) | `.tl-reveal` .6s and `[data-reveal]` .5s, plan stagger .1–.4s | `useReveal` .5s, no plan stagger |
| Feature wheel: drag, inertia .95, settle .7s `cubic-bezier(.16,1,.3,1)`, spin | yes | ✓ (adds Enter/Space) |
| Testimonial marquee (loop/42 s), pause on hover, focus and off-screen | yes | ✓ |
| Billing toggle crossfade .15s | yes | missing |
| Plan card hover lift −3px .22s, recommended ring | yes | missing |
| Waiting-list card entrance .54s, accent bar .58s, bell ring .4s, hover lift | yes | reveal only |
| About connection map: enter 700ms, arm draw 720ms + 90ms stagger, endpoint pulse 2.8s | yes | ✓ (gradient start colour differs; possible one-frame flash) |
| Policies scenarios `<details>` +/− | yes | ✓ |
| Policies `:target` highlight, scroll-margin 84px, smooth scroll | yes | missing / 96px / missing |
| Global `:focus-visible` mint ring 3px, offset 4px | yes | not found |
| 404 spine puzzle (drag/rotate, snap 9, idle hint 4s) and 20s neck stretch | yes | **missing** |

---

## 6. Images, fonts, static assets

From the production HTML (`prod-nojs/*.links.json`). Everything is served locally from `theralink.cloud`, except contact flags from `flagcdn.com`, `ui-avatars.com` on panels, and blog media through `/media/blog/...` from R2.

| Asset | Size / format | Alt | Loading | Production | Branch |
|---|---|---|---|---|---|
| `Images/Logo-dashboards.webp` (nav) | webp | "TheraLink" | async, no dims | ✓ | same; React also emits an image preload |
| `Images/Logo-dashboards.svg` (footer) | 1400×371 | "TheraLink" | async | ✓ | same |
| `Images/homepage.webp` (hero, og:image) | 1672×941 | "" | `fetchpriority=high`, preloaded | ✓ | same, preloaded with `fetchpriority=high` |
| `Images/spin-images/*.webp` ×8 (wheel) | 895×560 | "{title} in TheraLink" | first eager + preloaded, rest lazy | ✓ | same |
| `Images/icons/whatsapp.svg` | 15×15 | "" | — | ✓ | same, also preloaded |
| `loadingspinner.png` ×2 (hero loader) | 3509×2481, **95 KB** | "" | — | ✓ | not used (loader missing) |
| `fonts/manrope/manrope-latin-wght-normal.woff2` | 24 KB, variable 400–700 | — | preloaded | ✓ | same file, declared 200–800 |
| `fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2` | **299 KB**, variable | — | preloaded on **every** page, EN included | ✓ | replaced by four static files (400/500/600/700, 42 KB each); 400 preloaded. Arabic 650/750/800 weights snap to 700 |
| Literata | — | — | blog only | ✓ | not present |
| Favicons `favicon.ico`, `favicon-32x32.png`, `apple-touch-icon.png` | `?v=mtime` | — | — | ✓ | same |
| Contact flags | 245 `<img>` from flagcdn in the first HTML | country | lazy | ✓ | loaded on demand via `/waiting-list/phone-countries` |

---

## 7. `<head>` per page and locale

The verbatim production heads are in `prod-head/`. The diffs against the branch are in `branch-diff/*.headtags.diff`.

**Production order (Home EN):**
1. charset, viewport `width=device-width, initial-scale=1`, `theme-color #FAFBFD`
2. title, description, canonical, hreflang en/ar/x-default
3. og: type, title, description, url, locale, locale:alternate, site_name, image + 1672×941
4. twitter: card, title, description, image
5. three favicon links
6. preload Manrope and IBM Plex variable; preload `homepage.webp` and `patient records.webp`
7. `css/filament/public/home.css`, `css/public-home.css`, `waiting-list.css` (print→all swap + noscript)
8. JSON-LD SoftwareApplication, JSON-LD Organization (no `sameAs`)
9. inline hero-fallback script

The FAQPage (3 Q&A) sits in the body.

About, Policies and Contact use `theme-color #0A1F2E`, the same SEO block, their own CSS, and the Organization LD in the head. About and Policies have a FAQPage in the body. None of the pages has `robots`, a manifest, analytics or verification tags today. The verification tags are config-driven and empty in production.

**Branch vs production, measured:**

| Item | Result |
|---|---|
| title, canonical, hreflang (incl. x-default), og:*, twitter:* values | **equal on every page in both locales**, except the next row |
| Home description, og:description, twitter:description (EN and AR) | **differ**: branch prefixes "TheraLink is …" (EN) and moves "TheraLink" first (AR). This is `play` copy |
| 404 `robots noindex` | equal |
| Tag order | differs: canonical and hreflang come before og on the branch. favicons come after the image preloads. A bootstrap JSON `<script>`, `csrf-token` and `csp-nonce` meta sit at the top of the head |
| viewport | branch adds `viewport-fit=cover` |
| CSS / JS | one Vite `site-*.css` + `entry-client` module + modulepreloads, instead of the page CSS files |
| Arabic font preload | different file (static 400 instead of variable) |
| JSON-LD Organization | **moved into `<main>`** and gains `sameAs: [facebook.com/theralink.lb, instagram.com/theralink.lb]` (branch `config/services.php` defaults) |
| JSON-LD Home | branch has 4 blocks: Organization, SoftwareApplication (different description), **WebSite** (new), FAQPage with **7** Q&A instead of 3 |
| JSON-LD About | FAQPage **4** Q&A with new wording, instead of 2 |
| JSON-LD Policies, Contact | equal apart from Organization `sameAs` |
| JSON-LD Blog | production: Organization + CollectionPage (0 items); branch: CollectionPage (local demo posts) and no Organization in the head |

Item 7 asks for a pixel-identical `<head>`. That conflicts with two things: React's own tags (bootstrap JSON, nonce meta, modulepreload) and the Vite CSS bundle. Those can be ordered, but not removed while the page hydrates. See question Q4.

---

## 8. First HTML response without JavaScript (baseline for rule 4)

Production baseline per page is in `prod-nojs/*.text.txt` and `*.links.json`. Branch diffs are in `branch-diff/*.diff`. The branch's SSR returns full text, headings, links and images on every page. Differences:

| Page | Production-only text | Branch-only text |
|---|---|---|
| Home EN/AR | old `hero.support` sentence; plan-card arrows; "Loading" | new `hero.support`; visible 7-question FAQ; the waiting-list band and a discount line come from **local data**, not code (production has the band switched off and no active discount) |
| About EN/AR | — | visible 4-question FAQ ("About TheraLink / Straight answers…") |
| Policies EN/AR | — | "Last updated: 2026-09-19"; "+ −" markers and "✓" as text nodes (production draws them in CSS) |
| Contact EN/AR | the full country list, 245 options with flags, and the "Choose an enquiry type" placeholder | a "Select" placeholder; four input placeholders |
| 404 | "Error 404 / This page pulled a muscle. / … / Back to home", puzzle and stretch text | "404 / Page Not Found / … / Go to Login" |
| Every page | locale switch as links (`/ar/home` etc.) | the locale switch has no `<a>`, so the other-locale link is missing from the body (hreflang stays in the head) |

Links: on every page apart from the locale switch and the 404, the branch has the same hrefs with the same `target` and `rel`.

---

## 9. robots, sitemap, llms, redirects, status codes, headers

| Item | Production today | Branch |
|---|---|---|
| `robots.txt` | static file, 7 bot groups, each disallowing admin/physio/patient dashboards, login, forgot/reset-password, activate, `/livewire`, `/physio-api`; `Sitemap:` line | static file, **without `/livewire`** |
| `/sitemap.xml` | **nginx 404** (`<center>nginx</center>`). The `BlogSeoController::sitemap` route exists on `main` but nginx never forwards the request. robots.txt points to a missing sitemap | Laravel route; `docker/nginx/production.conf` decides whether it is reachable (see Q7). Content adds `/en/blog` |
| `/llms.txt` | 200, hard-coded tagline + 9 main pages + "Latest published posts (en)" (empty) | adds an "Entity facts" section from `site.entity.*` |
| `/en/blog/feed` | 200 `application/rss+xml` | same route |
| Redirects | `http→https` 301; `/`, `/home`, `/about`, `/contact`, `/policies`, `/blog` return 302 to `/{tl_locale or en}/…` with the query kept; `/ar/blog` returns 302 to `/en/blog` (after visiting AR, `/blog` makes two hops); `www.` returns 302 to `https://www.theralink.cloud/en/home` (stays on www) | same logic; verified locally for every path except www and http |
| Status codes | pages 200; `/en`, `/ar` and unknown paths 404; `/en/home/` 200 | same, verified locally |
| Headers | pages `cache-control: must-revalidate, no-cache, no-store, private`, `vary: Cookie`, CSP **report-only** (allows `challenges.cloudflare.com`, `fonts.bunny.net`, `cdn.jsdelivr.net`, flagcdn, R2), HSTS (sent twice), XFO (twice), nosniff (twice), referrer and permissions policies; assets `public, max-age=86400, stale-while-revalidate=604800`, **no compression** | Laravel headers equal in source; Vite assets `public, max-age=31536000, immutable`; no compression |

Each file and its generator: robots is static (`public/robots.txt`, nginx `location =`). sitemap, llms and the feed come from `BlogSeoController`, cached via `BlogSeoCache`.

---

## 10. Language

- **Decided by** the URL prefix `/{en|ar}/…`. Locale-less paths use the `tl_locale` cookie, falling back to `en`. `Accept-Language` is ignored, which I verified on production.
- **Stored** as an encrypted cookie `tl_locale` set by `SetPublicLocale` on every localized response: 1 year, `.theralink.cloud`, Secure, SameSite=Lax. The switch does not set it; the target page does.
- **Same on both sides**: `PublicLocale`, `ResolvePublicLocale`, `SetPublicLocale`, `RedirectArabicBlog`, and the URL shape.
- **Switch**: production uses links to the same named route in the other locale (query kept, hash added by JS). The branch builds the same URLs server-side ([SiteChromeResource.php](app/Http/Resources/Site/SiteChromeResource.php)) but navigates from JS.
- **`lang`/`dir`**: on `<html>` in the first response on both sides (`SpaDocument`).
- **Strings**: production uses `lang/{en,ar}/public/*.php` (`public/home`, `hero`, `features`, `waitlist`, `about`, `policies`, `contact`, `blog`, `nav`, `footer`, `seo`). The branch moved them to `lang/{en,ar}/{site,marketing,blog,errors}.php`, which are exported to JSON by `i18n:export`.
  - Keys whose **text** differs from production (all `play` copy):
    - Home: `faq_*` (3→7 + kicker/heading), `hero.support`, `seo.description`/`og_description`/`twitter_description`, `schema_description` (replaced by `entity.one_line`)
    - About: `faq_*` (2→4 + kicker/heading)
    - Policies: `last_updated_*`
  - New on the branch: contact placeholders ×4 and `site.entity.*`.
  - Everything else (nav, footer, contact, blog, features, waitlist, about and policies body) is identical in EN and AR. Lists are in appendices A §7, B §7, C §5 and D §E.
- **Hard-coded strings in production**:
  - The plan labels from `SubscriptionPlanPreviewService` ("Valid until", "No expiry date", "billed annually ·", "% off", "MB/GB", "N months", "$") are **English in Arabic too**, on both sides.
  - The 404 page is English-only in production. The branch 404 is translated.
  - The locale codes "EN"/"AR".
  - JS fallbacks in `public-home.js` and `public-nav.js`.
  - None of these has an Arabic counterpart in production.

---

## 11. Data per page

| Page | Server data | Source | Cache |
|---|---|---|---|
| Home | plans (`buildPreviewPayload(activeOnly:true)`: name, prices per 1 and 12 months, discount label/expiry, max patients, storage), waiting-list open flag | `SubscriptionPlanPreviewService`, `WaitingListVisibility` | Production: none, recomputed per request. Branch: rendered HTML in `SitePageCache` (redis, key `site:{page}:v{n}:{locale}:{sha1(url)}:{deploy}`, TTL `renderer.site_cache_ttl` 3600s), invalidated by the props fingerprint `site:marketing.home:fingerprint` (plans + waitingList only; chrome and SEO edits wait for the TTL) |
| About, Policies | none (copy + chrome) | — | branch: `SitePageCache` 3600s |
| Contact | token, enquiry types, contact email, old input | `ContactPageData` / `ContactFormProtection` | never cached |
| Blog | posts, categories, images | `PublicBlogService` | branch: `SitePageCache`, busted on post/category/image save |
| Phone countries | `PhoneCountryHelper::options()` | — | production: inlined in the HTML; branch: JSON `public, max-age=86400` |

Footer year: the branch renders `new Date()` into a cached page, so it can stay a year behind for up to an hour after New Year.

---

## 12. Contact form

Full detail with both locales' messages: [appendix D §A](landing-pages-react-recon/appendix/D-contact-blog-errors.md).

**Fields, in order:**
1. honeypot `website`
2. `name` (text, 2–120, required)
3. `email` (email, ≤254, required)
4. `phone` (optional, country select + number, regex `[0-9+().\-\s]{3,30}`)
5. `enquiry_type` (select, enum of 8: Request access, Plans and pricing, Account help, Product question, Privacy or security, Feedback, Waiting list, Other)
6. `subject` (3–150)
7. `message` (textarea rows 5, 20–5000)
8. privacy note with a link to `policies#privacy`
9. "Send message"

**Rules and messages**: `ContactSubmissionRequest`, `bail` on every field, with control-character `not_regex`, trimming and CRLF normalisation. All 20 messages are identical on the branch in EN and AR (moved from `public/contact.*` to `marketing.contact.*`).

**Protection**: `_contact_token` = base64url{nonce, issued_at}.HMAC(app.key). The session keeps the last 6 nonce hashes. A token is valid from 2s to 7200s and is used once. On a honeypot hit or a bad token, `ProtectContactForm` returns a neutral 303 back with no message. This runs before validation and the throttle. No Turnstile on contact.

**Throttle** (`throttle:contact` in `PublicIntakeServiceProvider`): 5 per hour per email hash, plus 20 per day per IP hash. Over the limit, the page re-renders with HTTP 429 and `rate_limit_message`.

**Success**: production redirects 303 and flashes a `role=status` message ("Thank you. Your message has been received by the TheraLink team."). Validation errors use a Laravel 302 back with a summary and per-field errors. A persistence failure redirects back with input and a mailto.

**Stored**: `contact_submissions` (name, email, phone, phone_digits, enquiry_type, subject, message, ip_address, user_agent, submitted_at).

**Email**: production sends `ContactFormReceived` **synchronously** to `config('contact.to_email')`, with Reply-To set to the submitter and subject `[TheraLink Contact] {type} — {subject}`. A mail failure is caught and the user still sees success.

**Branch differences:**
- Submission is JSON (`api.post`) with inline success, no reload, and a rotated token returned.
- A neutral refusal returns `{reload:true}` and the page reloads.
- A 429 returns JSON with an inline message.
- No-JS still posts and gets the PRG behaviour.
- Mail goes through the **queued** `SendContactFormMailJob` (3 tries, backoff 30/120) with a React template.
- Four placeholders were added.
- zod client checks.
- Risk: if `dispatch` throws after the insert, the user sees "failed" although the row exists.

There is no `SubmitContactFormAction` class on either side. The path is `ContactController` → `ContactSubmissionService` → `ContactSubmissionRepository`.

---

## 13. Scripts on the public pages

**Production:**
- `js/filament/public/public-nav.js` (sync)
- inline `TL_I18N`
- page JS (`public-home.js` defer, `flag-searchable-select.js` defer on Home and Contact; `about-connection-map.js`; `contact.js`; `errors-404.js`)
- inline hero and CSS-swap scripts

**Production has no analytics, no tracking pixels and no third-party scripts on public pages.** Turnstile is loaded on auth pages only.

**Branch:**
- `entry-client` plus Vite chunks
- the inline boot script and bootstrap JSON
- a `/csp-violation-report` POST, seen locally because of a CSP report from the dev build. Check it doesn't fire in production
- `/rum/web-vitals` beacon: the route and `spa/lib/rum.ts` exist, but I haven't confirmed the site entry sends to it. Phase 2 checks it, because production sends no beacon

---

## 14. Rendering approach (rule 4)

Already decided by the earlier tracks: **Node SSR + hydration** is built, deployed as a `renderer` container (node:22, 1 GB, Chromium for PDFs) and gated in `deploy.yml`. Options for Phase 2:

| Option | Needs | Risk | Verdict |
|---|---|---|---|
| **A. Keep the existing renderer SSR and fix parity on top of it** | nothing new | Today, when the renderer is down or the breaker is open, pages fall back to `ssr:false`, an **empty `#root` with no title or meta**. That breaks rule 4 in degraded mode. A renderer 4xx (props schema mismatch) becomes a 500 page | **Recommended**, with the fix in B |
| B. A + serve the last good render on failure | keep a second, long-TTL copy of each `SitePageCache` entry (or skip expiry and refresh in the background); serve it when the renderer is unavailable; only render client-side on a cold miss | small; a config key for the stale TTL in `config/renderer.php` | **Recommended add-on** |
| C. Build-time prerender of About, Policies, 404 | the existing `prerender.ts` pipeline | copy and plan changes need a rebuild; Home and Contact can't be static | not needed |
| D. Go back to Blade for the public site | restore `main`'s views | contradicts the whole branch | no |

---

## 15. Bundle plan

**Measured on Home, branch:**
- 24 JS files, about 960 KB raw (about 268 KB gzipped):
  - `I18nProvider` chunk 247 KB (React + react-dom + i18n)
  - `Input` 138 KB
  - `Alert` 105 KB
  - `marketing` 102 KB
  - `types` 93 KB
  - `DropdownMenu` 93 KB
  - `FormModal`, `Combobox`, `PhoneCountryInput`, `Select`, `table`, and others
- `site.css` 363 KB raw (54 KB gzipped).

**Production Home**: 3 JS files of 85 KB and 4 CSS files of 151 KB, all uncompressed.

**The panel entry and panel pages are not in the public graph.** But the site imports `@/components/common/*`, `components/ui` (Radix), `lib/api/client` and `PanelLink` (which pulls in `react-router-dom`). That shared kit is where the weight comes from.

Plan, in order of payoff:
1. **Turn on gzip/brotli in nginx** for `text/html`, css, js, json, svg and xml. Neither production nor the branch has it. This cuts the branch's ~1.4 MB to roughly 450 KB, and production would gain too. It's a `docker/nginx/*.conf` change (see Q5).
2. Lazy-load the waiting-list modal stack (`FormModal`, `Field`, `Input`, `PhoneCountryInput`, `Combobox`, `Select`) on first open, and the contact form kit on Contact only. About and Policies should then load no form code at all.
3. Give the site its own router-free link (or make `PanelLink`'s router import dynamic), so `react-router-dom` leaves the site graph.
4. Replace Radix `DropdownMenu` in `LocaleSwitcher` with production's link list. That fixes parity (§2) and removes the chunk.
5. Narrow `site.css` with `@source` to `resources/js/site/**` and the few shared components the site still uses. Today it scans the whole kit.
6. Arabic font: keep the static 400–700 files (42 KB each) instead of the 299 KB variable file **only if** you accept the weight snapping noted in §6. Otherwise match production's single file.

Expected result after 1–5, from the chunk sizes above: Home about 90–110 KB JS gzipped, about 25 KB CSS gzipped. About and Policies about 70 KB JS gzipped. These are estimates; I'll measure after each step.

---

## 16. Performance baseline

My own harness ([landing-pages-react-recon/scripts/perf.mjs](landing-pages-react-recon/scripts/perf.mjs), Playwright Chromium, cold cache):
- mobile: 390×844 at DPR 3, 4× CPU throttle, 1.6 Mbps / 150 ms
- desktop: 1440×900, no throttle
- LCP, CLS and TBT from PerformanceObserver (TBT = sum of long tasks over 50 ms)
- bytes from CDP `encodedDataLength`

These are single runs and production TTFB varied a lot (e.g. ar/home mobile 13.3 s vs en/home 6.2 s), so treat time columns as rough. Byte and request counts are stable. Branch timings were taken on `localhost`, so only its bytes and requests are comparable. Both sides are uncompressed, so the bytes compare like for like.

| Page | Profile | Prod LCP ms | Prod CLS | Prod TBT ms | Prod KB | Prod req | Branch KB | Branch req | Branch JS files |
|---|---|---|---|---|---|---|---|---|---|
| en/home | mobile | 6221 | 0 | 335 | 889 | 17 | 1507 | 34 | 24 |
| ar/home | mobile | 13319 | 0 | 933 | 897 | 17 | 1650 | 37 | 24 |
| en/about | mobile | 2052 | 0 | 30 | 481 | 10 | 1322 | 31 | 24 |
| ar/about | mobile | 2442 | 0 | 713 | 484 | 10 | 1499 | 34 | 24 |
| en/policies | mobile | 2614 | 0 | 74 | 478 | 9 | 1314 | 31 | 24 |
| ar/policies | mobile | 3764 | 0 | 604 | 483 | 9 | 1489 | 34 | 24 |
| en/contact | mobile | 7214 | 0 | 0 | 755 | 15 | 1305 | 31 | 24 |
| ar/contact | mobile | 4309 | 0 | 293 | 757 | 15 | 1481 | 35 | 24 |
| en/blog | mobile | 1905 | 0 | 0 | 160 | 9 | 171 | 12 | 2 |
| en/home | desktop | 2660 | 0 | 11 | 889 | 17 | 1537 | 34 | 24 |
| ar/home | desktop | 4646 | 0 | 134 | 897 | 17 | 1686 | 37 | 24 |
| en/about | desktop | 3985 | 0 | 0 | 481 | 10 | 1353 | 31 | 24 |
| ar/about | desktop | 2722 | 0 | 75 | 484 | 10 | 1500 | 34 | 24 |
| en/policies | desktop | 1609 | 0 | 19 | 478 | 9 | 1343 | 31 | 24 |
| ar/policies | desktop | 2157 | 0 | 191 | 483 | 9 | 1489 | 34 | 24 |
| en/contact | desktop | 1231 | 0 | 0 | 755 | 15 | 1373 | 33 | 24 |
| ar/contact | desktop | 1616 | 0 | 3 | 757 | 15 | 1518 | 36 | 24 |
| en/blog | desktop | 835 | 0 | 0 | 160 | 9 | 1170 | 32 | 13 |

Production's weight: on every page, 299 KB is the IBM Plex variable font, preloaded on English pages as well. Home adds 95 KB for `loadingspinner.png`. Production CLS is 0 everywhere, and the branch's is 0–0.001.

Branch blog numbers come from local demo posts, so they're not comparable. The mobile blog row loaded only 2 JS files, which I didn't investigate.

For Phase 2, I propose re-measuring with 3 runs per row and taking the median, on both sides.

---

## 17. What the branch already provides

| Piece | Status |
|---|---|
| Node renderer, `SitePage`, `SitePageCache`, fallback, circuit breaker, deploy gates | built; keep (§14) |
| `useT`, `I18nProvider`, `t('group.key')`, Arabic digits, plurals, `directionOf` | built in `spa/lib/i18n`; reusable as is |
| `i18n:export` → `resources/js/generated/i18n/{locale}/{group}.json`, lazy groups `site`, `marketing`, `blog`, `errors` | built; the export runs in the container (host PHP 8.3) |
| `lang`/`dir` on `<html>` in the first response | built (`SpaDocument`, `LocaleDirection`) |
| Locale switch URLs (server-side, query kept) | built (`SiteChromeResource`); the UI must become links |
| RTL | built (logical utilities, `dir` from props) |
| Site page registry with zod schemas, render contract tests, structure snapshots | built (`renderer/registry/*`, `testing/contract.ts`) |
| Prerendered 500/502/503 for nginx | built |
| `ButtonAnchor`, `StatusLayout`, `SiteLayout`, `MarketingHead`, `JsonLd` | built; restyle to production values |

---

## 18. Tests

**Branch** (details in appendix E §7):
- Default suite, props only, using `FakeRenderer`:
  - `tests/Feature/Public/*`: `HomepageTest`, `AboutPageTest`, `PoliciesPageTest`, `HomeI18nTest`, **`PublicPagesI18nTest`**, `BlogPublicPagesTest`, `BlogArabicToggleTest`, `BlogMediaAndSeoTest`, `PublicSeoBaselineTest`
  - `ContactFormTest`, `WaitingListFormTest`
  - `ErrorPagesTest`, `ErrorPagesBuildTest` (no skip guard: fails without `npm run build`)
  - `NginxErrorPagesConfigTest`, `SitePageTest`, `HttpRendererTest`, `RendererHealthTest`
- Markup checks run only in the `renderer` group (excluded in `phpunit.xml`, run in CI's `renderer-contract` job): `MarketingSeoHtmlTest` (against `tests/Fixtures/seo/marketing/*.json`, recorded from the Blade era), `MarketingPagesRenderTest`, `BlogSeoHtmlTest`, `BlogRenderedHtmlTest`, `RendererContractTest`.
- Vitest: renderer registry contract and snapshot tests. There are no tests under `resources/js/site`.

**Production tests that asserted on Blade output** (`assertSee`, `assertViewHas`): the same `Public/*` files, `NotFoundPageTest` (17 asserts: guest home link, role-aware dashboard links, locked therapist, unknown POST, 405) and `tests/Browser/Public/HomeAndContactTest.php`. **No branch equivalent** exists for `NotFoundPageTest` or the browser tests.

**Needed in Phase 2:**
- a 404 markup and role test
- a no-JS text test per page in both locales, against `prod-nojs/`
- a head test per page against `prod-head/`, or extending `MarketingSeoHtmlTest` to the whole head
- an Organization-in-head assertion
- a locale-switch-is-a-link assertion

---

## 19. Proposed order (smallest, lowest risk first)

0. **Foundation**: renderer stale-cache fallback (§14B); nginx compression if approved; bundle splits 2–5 (§15); systemic tokens (§3: text colours, radii, first-block padding per page, heading weight, focus ring, scroll padding, hover gating).
1. **Shared layout**: nav, drawer, locale links, footer, Organization LD back in the head without `sameAs`, head order.
2. **404**: port `main`'s spine puzzle and neck stretch page, with guest home and role-aware dashboard links and real 404 status.
3. **Policies**: remove "Last updated" if production wins; headings bold; radii, icons, print CSS, `:target`, ≤768/≤480 rules.
4. **About**: FAQ back to production (JSON-LD only, 2 entries) if production wins; icons, radii, top padding.
5. **Contact**: field sizes, focus, error and privacy styles, 860px collapse, server-rendered country list (or accept on-demand loading, see Q6), placeholders removed, sync vs queued mail (Q3).
6. **Blog**: hero, card, CTA and image ratio back to production's look.
7. **Home**: hero motion and loader, thread colour, waiting-list band, plan cards, FAQ and copy back to production, descriptions, JSON-LD set.

After each page: side-by-side screenshots at 390/768/1024/1440 in EN and AR, head diff, no-JS diff, then stop.

---

## 20. Risks and open findings

1. **Content baseline.** About half the copy and structure gaps exist because the port followed `play`. `play`'s versions look like deliberate SEO and entity work (visible FAQs matching their FAQPage, a WebSite block, "TheraLink is…" descriptions). Production's About and Home FAQPage blocks describe questions **not shown on the page**, which is a structured-data guideline problem. Rule 1 says copy production as it is. Q1 asks you to confirm.
2. **The sitemap is broken in production** (nginx 404, while robots.txt points to it). Copying production exactly means keeping it broken. Q7.
3. **No compression anywhere.** Rule 11 ("not worse than production") can't be met on bytes without it, or without large cuts.
4. **Degraded rendering**: renderer down means empty HTML for crawlers (§14).
5. **Branch-wide regressions outside this scope**, found by the readers. Not fixed and not part of this pass, but you should know:
   - `BlockDuringMaintenance`, `MaintenanceModeService`, its repository, command and `MaintenanceModeAccessTest` are gone. The admin maintenance switch no longer gates web routes.
   - Appointment-link click recording (`RecordAppointmentLinkClickAction`, table `appointment_link_clicks`) is gone.
   - The 404 is guest-only, even for signed-in users. Production shows "Back to dashboard" by role.
   - The staging Redis lost `maxmemory`.
6. **Contact mail is now queued.** If the queue worker is down, no email goes out, although the row is stored and the user sees success. Production sends inline.
7. **The 960px edge on Home** misaligns the hero thread. The other exact-width edges flip layouts one pixel early.
8. **Cached page staleness**: the Home fingerprint ignores chrome and SEO; the footer year is baked into cached HTML.
9. **Pixel parity of shared-kit components.** Reusing `Input`, `Button`, `Alert` or `PricingCard` on the site restyles the panels too (rule 12). Matching production means site-specific components or site-scoped variants.
10. **Fonts**: matching production's Arabic file adds 257 KB to every page's preload, including English pages. Production does exactly that today.

---

## 21. Decisions needed before Phase 2

- **Q1. Which content is the baseline**: production `main` (rule 1: revert the `play` FAQs, descriptions, WebSite LD, "Last updated" and `sameAs`), or keep `play`'s SEO content where it is a deliberate improvement? My recommendation: production, per your rules. Port `play`'s content later as its own reviewed change.
- **Q2. Scope**: confirm Phase 2 is "make the existing React pages match production". There is nothing left to convert. Also confirm that login, forgot-password, activation, booking, exercise share and appointment links stay out of scope.
- **Q3. Contact backend**: the branch already changed it (JSON branch, queued mail, React mail). Rule 9 freezes the backend. Revert the mail to synchronous to match production, or keep the queue?
- **Q4. `<head>` identity**: accept React's unavoidable extra tags (bootstrap JSON, csrf and nonce meta, modulepreload, one Vite stylesheet) as long as every SEO tag, LD block and value matches production in order? Byte-identical isn't possible while hydrating.
- **Q5. nginx compression**: may Phase 2 add gzip to `docker/nginx/production.conf` and `staging.conf`? It's an infra-file change that takes effect on deploy, and you'd deploy it, not me. Without it, rule 11 on bytes is very hard to meet.
- **Q6. Contact country list**: server-render all 245 options in the HTML as production does (heavier, but crawlable), or keep loading on demand?
- **Q7. Sitemap**: keep production's broken `/sitemap.xml` (404) as it is, or let the branch serve the Laravel sitemap?
- **Q8. Renderer fallback (§14B)**: approve the stale-render fallback, with a new key in `config/renderer.php` and no new env key?
