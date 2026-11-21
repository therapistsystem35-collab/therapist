## Recon: public site shared layout, head, locale (PROD vs BRANCH)

**Caveat:** Everything below is read from source (Blade/CSS/TSX/PHP/lang). "Computed" values are derived from declared CSS and Tailwind tokens. I did not run a browser or measure pixels or file sizes, and I made no edits. Blog pages are out of scope except where they share the layout.

**Key findings (details below)**
1. Mobile breakpoint: PROD switches at 1080/1081px; BRANCH at 1024px (`lg`).
2. Header shape and CTA colour differ: PROD is a floating white pill with a mint (#5FD3AE) Sign-in; BRANCH is a rounded rectangle with a blue (#1A6B9E) Sign-in.
3. BRANCH locale switch is JS-only (`window.location.assign`). PROD switch items are plain `<a href>` links, and PROD's mobile menu works without JS.
4. Head: PROD has no `viewport-fit=cover` (so its `env(safe-area-*)` offsets are inert). BRANCH adds it.
5. Head: BRANCH emits the Organization JSON-LD inside `<main>` (body), not `<head>`. BRANCH `sameAs` has Facebook/Instagram defaults; PROD only includes env-set URLs.
6. BRANCH has no homepage LCP image preload (PROD preloads `homepage.webp` and `spin-images/patient records.webp`).
7. PROD bug, confirmed from source: on Arabic pages the hamburger aria-label becomes English. `public-nav.js` runs synchronously before `window.TL_I18N` is defined (the i18n script sits at the end of body), so it falls back to "Open/Close navigation".
8. Locale routing, cookie, redirects and URL shape are identical in PROD and BRANCH.

---

### 1. Header (partials/public-nav.blade.php + home.css; BRANCH SiteNav.tsx)

| Element | PROD (source) | BRANCH (source) | Match |
|---|---|---|---|
| Skip link | `public-nav.blade.php:32` `.tl-skip-link`; `home.css:364-379`: absolute, top -80px → 18px on focus, left 18px, radius 999px, bg #1F2A37, white, 700, pad 12px 16px | `SiteNav.tsx:80-85` sr-only → `focus:fixed focus:start-4 focus:top-4`, rounded-md, bg-background, px-4 py-2, shadow-overlay | No (shape, colour) |
| Header box | `public-nav.blade.php:34` `header.tl-nav[data-public-nav]`; `home.css:516-535`: fixed, top `calc(12px + env(safe-area-inset-top))`, left 10%, width 80%, min-height 56px (`home.css:81`), padding 6px 22px, radius 9999px, bg #FFF, shadow `0 1px 2px rgba(15,23,42,.04), 0 10px 28px rgba(15,23,42,.1)`, z 100; decorative SVG filament `::before` at `home.css:538-548` | `SiteNav.tsx:87`: fixed inset-x-0 top-3 (12px), width `min(100%-1.5rem, 72rem)`, mx-auto, rounded-xl (16px), border-border (#e5e7eb), bg-background/95 + backdrop-blur, px-4 py-2, shadow-elevated-soft (`tokens.css:663`), z-40, no decorative layer. Height about 54px (computed) | No |
| Header height ≤1080 | 52px, padding 4px 14px 4px 16px, gap 12px, overflow visible (`home.css:2563-2578`) | Same classes at all widths | No |
| Logo | `public-nav.blade.php:35-39`: link to `route('public.home',[locale])`; img `Images/Logo-dashboards.webp`, alt `public/nav.logo_alt` ("TheraLink"), decoding async, no width/height. Crop `10.75rem × 2.45rem` (172.8×39.2px), img height 2.3rem scale(2.1) origin left (`home.css:583-603`, max-width `min(11rem,48vw)` at 560). ≤1080: crop 9.65×2.2rem, img 2rem scale(2) (`home.css:2589-2598`) | `SiteNav.tsx:88-89`: link h-9 w-36 (36×144px), img `/Images/Logo-dashboards.webp`, h-8 w-auto scale-[2.1] origin-left (rtl origin-right), alt `site.nav.logo_alt`, decoding async. No ≤1080 step | Partial (same file and alt; box size differs) |
| Nav items, order | `public-nav.blade.php:41-49` (desktop) and `88-94` (drawer): Home, About Us, Blog, Policies, Contact Us | `SiteNav.tsx:8` PAGES = home, about, blog, policies, contact | Yes |
| Nav targets | `/{locale}/home`, `/{locale}/about`, `/{locale}/blog`, `/{locale}/policies`, `/{locale}/contact` (route names public.home, about, blog.index, policies, contact.show) | `SiteChromeResource.php:66-74`, same routes | Yes |
| Blog link visibility | `public-nav.blade.php:44-46`: shown if `config('blog.arabic_enabled') \|\| locale !== 'ar'` (`config/blog.php:10`) | `SiteChromeResource.php:69,94-97` same rule; null hides it (`SiteNav.tsx:17`) | Yes |
| Nav link style | `home.css:621-630` + body-scoped `892-901`: 13.12px (0.82rem), 600, #6B7280, padding 6px 10px, radius 999px; hover color #1A6B9E + bg rgba(26,107,158,.08) (`903-910`) | `SiteNav.tsx:27`: text-sm (14px) font-medium (500), text-foreground (#0f172a), px-3 py-2, rounded-md; hover bg-accent (#f3f4f6) | No |
| Active state | `aria-current="page"` from `request()->routeIs` (`public-nav.blade.php:42-48`). Styling `home.css:642-645` + `912-920`: bg #1A6B9E, text #FFF, no shadow | `SiteNav.tsx:25` aria-current; style `aria-[current=page]:text-primary` only (`:27`): blue text, no fill | No |
| Locale switcher markup | `partials/public-locale-switcher.blade.php:17-64`: div.tl-nav__locale[data-locale-switcher]; trigger button (`:18-31`: aria-haspopup="listbox", aria-expanded, aria-controls, aria-label `public/nav.locale_menu_aria_label`, globe icon, code, chevron); menu div[role=listbox][hidden] (`:33-40`) of `a[role=option][hreflang][lang]` (`:45-61`), check icon on active | `LocaleSwitcher.tsx:15-42`: Radix DropdownMenu (align end, aria-label), trigger Button variant ghost size sm (globe, `locale.toUpperCase()`, chevron); items DropdownMenuItem (menu items), check on current, `lang` on the label span | No (markup and ARIA roles differ) |
| Locale switch behaviour | Each option is an `<a href>` to the same named route in the other locale, query kept, hash appended by JS (`public-nav.blade.php:10-29` buildLocaleUrl; `public-nav.js:13-21`). Menu toggled by JS (`public-nav.js:25-37`, `55-60`); Esc closes (`:77-81`); outside pointerdown closes (`:69-75`). `home.css:730-732` keeps the menu `hidden` with no JS | `LocaleSwitcher.tsx:34`: `window.location.assign(withHash(urls[code]))`; `withHash` at `:10-12` appends hash at click time. No anchor, so no switch without JS | No |
| Locale trigger style | `home.css:672-704`: min-h 2.25rem (36px), padding .35rem .7rem .35rem .65rem, border 1px rgba(26,107,158,.24), radius 999px, bg rgba(255,255,255,.88), font 700 0.72rem/1 uppercase, letter-spacing .06em; `:focus-visible` sets outline:none (`:692-698`) | Button ghost sm (`button.tsx:34-35`, `:41`): h-8 (32px), px-3, text-sm 14px/500, rounded-md (10px) | No |
| Sign-in (desktop) | `public-nav.blade.php:59-63`: `a.tl-btn.tl-btn--nav.tl-nav__signin` href `url('/login')`. `home.css:923-938` (overrides base `451-457`): min-height 32px, padding-inline .9rem (14.4px), font 700 0.82rem (13.12px) Manrope, line-height 1, radius 999px, bg and border #5FD3AE, text #0A1F2E, shadow `0 0 0 1px rgba(95,211,174,.22), 0 6px 16px rgba(10,31,46,.12)`. Hover bg `color-mix(86% #5FD3AE, #FAF9F6)`, shadow `0 10px 22px`, translateY(-1px) (`home.css:940-951`, `409`). Transition 0.18s ease (`home.css:401-406`) | `SiteNav.tsx:98`: ButtonLink size sm default variant: bg-primary (#1A6B9E), text #FFF, h-8, px-3, text-sm 500, rounded-md (10px), no shadow, hover bg-primary/90 (`button.tsx:11,39,41`; `tokens.css:19,22`). Resolves to a plain `<a href="/login">` because `/login` is not a panel path (`PanelLink.tsx:42-46`) | No (colour, radius, weight, size) |
| Sign-in (drawer) | `public-nav.blade.php:105`; `home.css:2696-2703` + `2746-2768`: min-height 48px, full width (grid item), radius 999px, mint bg, navy text | `SiteNav.tsx:124-127`: sm size, blue, shares a row with the locale switcher, not full width | No |
| Hamburger | `public-nav.blade.php:66-79`: button[data-nav-toggle], aria-expanded=false, aria-controls=`tl-public-mobile-menu`, aria-label from lang (JS overwrites, see §1 note). Box 40×40, border 1px rgba(31,42,55,.12), radius 12px, bg rgba(31,42,55,.05), shadow `0 8px 20px rgba(31,42,55,.08)` (`home.css:813-832`, `964-972`). Three 18×2px bars at tops 0/6/12px; open = bars 1 and 3 rotate ±45deg, bar 2 hidden, 160ms ease (`home.css:834-874`) | `SiteNav.tsx:103-114`: Button variant ghost iconOnly, size md → 36×36 bare icon (no border or bg, `Button.tsx:34-35,54-55`; `button.tsx:43` size-9). Icon swaps MenuIcon/XIcon, size-5, stroke 1.5. Visible text is sr-only from `t()` | No (visual) |
| Breakpoint | CSS `@media (max-width:1080px)` (`home.css:2563`) hides desktop links and actions only when `html.tl-nav-enhanced`. JS `window.matchMedia('(min-width: 1081px)')` (`public-nav.js:11`) | `lg` = 64rem = 1024px: `SiteNav.tsx:61` `(min-width: 64rem)`; classes `hidden … lg:flex`/`lg:hidden` at `:92,96,103,116,120`; `site.css:18-33` defines only phone/tablet/desktop breakpoints | No (1024 vs 1080/1081) |
| Mobile drawer box | `public-nav.blade.php:81-87` nav#tl-public-mobile-menu, hidden. Open: absolute, top calc(100%+8px), left/right 0, grid gap 6px, padding 12px, max-height `calc(100dvh - 52px - safe-area - 48px)`, overflow-y auto, border 1px rgba(31,42,55,.1), radius 1.25rem (20px), bg #FFF, shadow `0 16px 40px rgba(31,42,55,.14)` (`home.css:2610-2625`) | `SiteNav.tsx:116-121`: nav#site-mobile-menu, hidden={!open}; absolute inset-x-0 top-full mt-2, grid gap-1, rounded-xl (16px), border-border, bg-background, p-3, shadow-elevated-soft; no max-height or scroll | No |
| Mobile links | `home.css:2672-2682`: flex, min-height 46px, padding 10px 14px, radius 10px, 0.96rem (15.36px) 700, color #1F2A37; hover/focus pale-blue bg (`2684-2688`); active bg #1A6B9E, white, inset 3px green (`2690-2694`) | `SiteNav.tsx:27` classes: text-sm 500, px-3 py-2, rounded-md; same active treatment as desktop (text-primary only) | No |
| Open/close animation | None on the panel (`public-nav.js:89-96` toggles `hidden`). Only icon bars (160ms, `home.css:849`) and locale chevron (180ms, `home.css:723`) animate | None on the panel (hidden toggle). Locale DropdownMenu uses shadcn/tw-animate enter/exit | Partial |
| Escape / focus | Esc closes drawer, closes locale menus, and restores focus to the toggle (`public-nav.js:117-122`; `77-81`). No focus trap | `SiteNav.tsx:49-53`: Esc closes; no focus return. No focus trap. Radix handles focus in the locale menu | Partial |
| Outside click, link click, resize | Outside pointerdown closes (`public-nav.js:111-115`). Link click closes except locale options (`:131-140`). Crossing 1081px closes (`:124-128`) | Outside pointerdown closes, ignores `[role=menu]` portal (`SiteNav.tsx:54-60`). Link click closes (`:122`). Crossing 64rem closes (`:62-66`) | Yes (behaviour); breakpoint differs |
| No-JS | Noscript CSS (`public-nav.blade.php:109-139`) shows the drawer at ≤1080px with the locale list expanded. Desktop locale menu cannot open | Drawer hidden and toggle inert. Desktop nav works at ≥1024px (plain links) | No |
| Main landmark | `main#main-content`, tabindex=-1 on about/policies/contact (`about.blade.php:50`, `policies.blade.php:50`, `contact.blade.php:52`); home `home.blade.php:283` has no tabindex | `SiteLayout.tsx:21`: all pages, tabIndex -1 | Partial (home) |

§1 note: `public-nav.js:93-95` uses `i18n.openNavigation || 'Open navigation'`. `window.TL_I18N` is defined only in `partials/public-i18n-script.blade.php:4-19`, included at the end of body (`home.blade.php:686`, `about.blade.php:287`, `policies.blade.php:271`, `contact.blade.php:313`). The nav script is not deferred (`partials/public-nav.blade.php:141`) and runs first. Init call at `public-nav.js:150` therefore writes English labels, even on Arabic pages. BRANCH uses `t()` (`Button.tsx:116`).

---

### 2. Footer (partials/public-footer.blade.php + home.css:1995-2221; BRANCH SiteFooter.tsx)

| Element | PROD | BRANCH | Match |
|---|---|---|---|
| Root | `footer.tl-footer` aria-label `public/footer.site_footer_aria_label` (`footer.blade.php:5`). Background: two radial gradients over #0A1F2E (`home.css:1998-2001`), 2px top hairline blue→#5FD3AE (`:2009-2019`), padding 3.25rem clamp(1.25rem,5vw,4rem) calc(1.75rem+env) (`:2002-2004`), colour #FFF | `SiteFooter.tsx:13`: `bg-site-navy` (#0a1f2e, `site.css:45`), text-site-on-solid (#faf9f6). Flat; no hairline; inner w-site, py-section-sm (clamp 28–42px, `tokens.css:658`) | No |
| Columns | Flex wrap: brand (flex 1 1 16rem, max 24rem), Explore nav, Reach us; gap 2rem 3.5rem (`home.css:2028-2045`). ≤900px brand full width; ≤600px everything centred (`:2148-2221`) | `SiteFooter.tsx:15`: md:grid-cols-3 (≥768px), gap-10. Mobile stacked, left-aligned | No |
| Logo | `footer.blade.php:9-18`: link to home; img `Images/Logo-dashboards.svg`, width 1400 height 371, alt "TheraLink". CSS height 2.35rem (37.6px), width auto (≈142px); ≤600 2.1rem (`home.css:2054-2059`, `2180-2182`) | `SiteFooter.tsx:17-18`: link w-44 (176px); img h-auto w-full, width 1400 height 371 (≈46.6px tall) | No (size) |
| Tagline | `footer.blade.php:19`: "Practice management for therapists and clinics." (`lang/en/public/footer.php:6`). 0.875rem/1.55, max-width 26ch, muted (`home.css:2065-2071`) | `SiteFooter.tsx:20`: text-sm, text-site-on-solid/80, no max-width. Same copy (`site.php:27`) | Partial |
| Explore label | `footer.blade.php:23` "Explore". 0.6875rem (11px), 700, uppercase, tracking .12em, #5FD3AE (`home.css:2073-2080`) | `SiteFooter.tsx:24`: text-label (0.78rem = 12.48px) font-semibold uppercase tracking-wide, text-site-on-solid/70 | No |
| Explore links | `footer.blade.php:24-31`: Home `/{l}/home`, About Us `/{l}/about`, Blog (conditional, `:26-28`) `/{l}/blog`, Policies, Contact Us, Sign in `url('/login')`. aria-current only on blog (`:27`). 0.875rem, 600, #FFF, hover #5FD3AE (`home.css:2092-2103`) | `SiteFooter.tsx:25-34`: same order and targets, blog null-safe, aria-current on current page (`:29`). LINK const `:6`: text-sm (14px), weight 400, text-site-on-solid/80, hover full opacity | Partial (weight; aria-current on all pages) |
| Reach us | Label "Reach us" (`footer.php:9`). `tel:+96170063104` display `+961 70 063 104` (`footer.blade.php:38`). `mailto:info@theralink.cloud` (`:41`). Instagram `https://www.instagram.com/theralink.lb`, `target="_blank" rel="noopener noreferrer"` (`:44-48`). Spans dir=ltr | `SiteFooter.tsx:38-48`: same values (from `SiteChromeResource.php:75-80` ← `config/contact.php:6-9`); same target/rel | Yes |
| Social, WhatsApp | Only an Instagram text link. No icons. No Facebook, LinkedIn or WhatsApp in nav or footer | Same | Yes |
| Legal text | Copyright only (`footer.blade.php:55`): en "© :year TheraLink. All rights reserved." (`footer.php:17`); ar "© :year TheraLink. جميع الحقوق محفوظة." (`lang/ar/public/footer.php:17`). Year = `date('Y')` server-side. AR digits via PublicTranslator (`PublicTranslator.php:16-18`) | `SiteFooter.tsx:54`: `t('site.footer.copyright', {year: new Date().getFullYear()})` evaluated at render; AR digits via `toArabicDigits` (`translator.ts:27,38,76`). Rendered HTML is cached (`SitePage.php:59-70`), so the year can go stale across a year boundary | Yes (text); year computed differently |
| Divider and copy | Divider on the top block (`home.css:2034`). Copy 0.8125rem (13px), colour rgba(255,255,255,.58) (`:2142-2146`) | `SiteFooter.tsx:53-54`: border-t border-site-on-solid/15 pt-6; text-label (12.48px) at /70 | No |

---

### 3. `<head>`

**PROD, home (`resources/views/public/home.blade.php`), in order:**
1. `meta charset="utf-8"` (`:4`)
2. `meta viewport "width=device-width, initial-scale=1"` (`:5`). No viewport-fit.
3. `google-site-verification` and `msvalidate.01` if set (`site-verification.blade.php:1-6`; `config/services.php:138,142`)
4. `meta theme-color #FAFBFD` (`:7`)
5. `<title>` from `public/seo.title` (`:8`) = "Physiotherapy Practice Management Software | TheraLink" (`lang/en/public/seo.php:5`)
6. `meta description` `public/seo.description` (`:9-12`) (`seo.php:6`)
7. `link rel=canonical` `/en/home` or `/ar/home` (`:14-20`)
8. `link rel=alternate hreflang` en `/en/home`, ar `/ar/home`, x-default `/en/home` (`:21-23`)
9. OG: type website; title; description; url; `og:locale` en_US or ar_SA (`:16`); `og:locale:alternate`; site_name = `config('app.name')`; image `Images/homepage.webp`; width 1672; height 941 (`:24-33`)
10. Twitter: card `summary_large_image`, title, description, image (`:34-37`)
11. Favicon partial (`partials/favicon.blade.php:4-6`): icon x-icon `/favicon.ico?v=mtime` sizes any; icon png `/favicon-32x32.png` 32x32; apple-touch-icon `/apple-touch-icon.png`. All with `?v=filemtime`
12. Preload `fonts/manrope/manrope-latin-wght-normal.woff2` (`:43-44`); preload `fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2` (`:47-48`) (both always, crossorigin)
13. Preload image `Images/homepage.webp` (`:51`); preload image `Images/spin-images/patient records.webp` (`:54`)
14. CSS `css/filament/public/home.css?v` (`:57`); CSS `css/public-home.css?v` (`:60`)
15. `waiting-list.css` with `media=print`, switched to `all` by inline script (`:62-73`); noscript fallback (`:74-76`)
16. JSON-LD SoftwareApplication (`:80-91`): name, url, description `public/seo.schema_description`, applicationCategory MedicalApplication, operatingSystem Web, inLanguage
17. JSON-LD Organization via `partials/organization-json-ld.blade.php:5-14` (`home.blade.php:92`): name, url = `rtrim(config('app.url'))`, logo `Images/Logo-dashboards.webp`, sameAs = `config('services.theralink.social_links')`, which holds only env-set URLs (`config/services.php:103-110`), omitted if empty
18. Inline script: `html.js-ready`, 2000ms hero fallback (`:98-122`)

No `robots` tag, no `link rel=manifest`, no RSS link, no analytics, no Turnstile, no third-party origins (only `schema.org` namespace strings). Turnstile is loaded on auth pages only (`components/turnstile-scripts.blade.php:6`). Body: FAQPage JSON-LD in main (`home.blade.php:645-676`), TL_I18N (`:686`), `public-home.js` defer (`:715`).

**PROD other pages:** all four pages include site-verification, theme-color, title, description, canonical, hreflang, OG, Twitter, favicon, and Manrope and IBM Plex preloads.
- about (`about.blade.php:2-46`): theme-color #0A1F2E (`:7`); no SoftwareApplication; CSS home.css + about.css (`:44-45`); no image preloads; FAQPage JSON-LD in body (`:236`).
- policies (`policies.blade.php:2-45`): theme-color #0A1F2E; CSS home.css + policies.css; FAQPage in body (`:180`).
- contact (`contact.blade.php:2-41`): theme-color #0A1F2E; CSS home.css + contact.css + `css/public/contact-phone-picker.css`; Organization JSON-LD only.
- Viewport on all four: `initial-scale=1` (home `:5`, about `:5`, policies `:5`, contact `:5`). `layouts/app.blade.php:10` is the Livewire default layout and is not used by public pages.

**BRANCH (rendered order):**
1. `meta charset` and `meta viewport "width=device-width, initial-scale=1, viewport-fit=cover"` (`resources/js/documents/document.html:4-5`)
2. `script#app-bootstrap` JSON with page props, then inline boot script (`document.html:6-7`)
3. `meta csrf-token`, `meta csp-nonce` (`app/Core/Spa/SpaDocument.php:120-121`). No `<title>` from the document (`SitePage.php:89`)
4. Hoisted React tags (`renderer/render/templates.ts:32`):
   - favicon x-icon `/favicon.ico?v=mtime` sizes any; icon png `/favicon-32x32.png`; apple-touch-icon `/apple-touch-icon.png` (`SiteLayout.tsx:15-17`)
   - google-site-verification and msvalidate.01 (`MarketingHead.tsx:25-26`)
   - theme-color (`:27`), from `MarketingSeo.php:23` (#FAFBFD home, #0A1F2E others)
   - title (`:28`), description (`:29`), canonical (`:30`), alternates en/ar/x-default (`:31-33`; `MarketingSeo.php:24-29`)
   - OG as PROD, locale ar_SA/en_US (`MarketingHead.tsx:20-21,34-43`); Twitter (`:44-47`)
   - preload Manrope and `ibm-plex-sans-arabic-arabic-400-normal.woff2` (`MarketingHead.tsx:48-50`; `MarketingSeo.php:39-42`)
5. Vite CSS (`site.css` via `SitePage.php:31,91`) and entry module (`entry-client.tsx`) (`SpaDocument.php:131-132`)

Body, inside `<main>`: JSON-LD Organization (`MarketingLayout.tsx:15`, `components/head/JsonLd.tsx:20-26`). Home also has SoftwareApplication plus WebSite (`home/HomeSections.tsx:428-448`) and FAQPage (`:410`). No robots (`SpaHost.php:30` returns `[]` for Site), no RSS, no analytics, no Turnstile in site code, no manifest, no homepage image preload. `htmlAttributes` gives `lang dir data-portal="site"` (`SpaDocument.php:101-113`).

**Differences:**

| Item | PROD | BRANCH |
|---|---|---|
| Viewport | no viewport-fit (safe-area env() = 0) | viewport-fit=cover (`document.html:5`) |
| JSON-LD Organization location | head | body inside main (`MarketingLayout.tsx:15`) |
| Organization sameAs | env-only; empty by default (`config/services.php:103-110`) | defaults to Facebook and Instagram URLs (`config/services.php:145-155`) |
| SoftwareApplication description | `public/seo.schema_description` (`lang/en/public/seo.php:12`) | `site.entity.one_line` (`lang/en/site.php:60`) |
| WebSite JSON-LD | none | yes (`HomeSections.tsx:439-448`) |
| Image preloads (home) | homepage.webp, spin-images/patient records.webp (`home.blade.php:51,54`) | none |
| Font preload (Arabic) | IBM Plex variable file | IBM Plex 400 static file (`MarketingSeo.php:41`) |
| CSS | home.css + page CSS, waiting-list non-blocking | single site.css bundle (render-blocking) |
| Hashed favicon/logo versions | `?v=filemtime` | same (`SiteChromeResource.php:82`) |
| Meta description text | differs (see §7) | differs (see §7) |

---

### 4. Root font size, families, files, loading

| | PROD | BRANCH |
|---|---|---|
| Root font size | Browser default 16px: no `font-size` on html or body (`home.css:143-148`, `182-189`) | Browser default 16px: no html font-size in `app.css`, `tokens.css`, `site.css` |
| Root line-height | normal (not set) | Tailwind v4 preflight via `@import 'tailwindcss'` (`app.css:49`); html line-height 1.5 (assumed, not verified in node_modules) |
| Body font | `--tl-font: "Manrope","Segoe UI",sans-serif` (`home.css:86`) | `--font-sans: "Manrope","IBM Plex Sans Arabic","Segoe UI",system-ui,sans-serif` (`tokens.css:620`); body class font-sans (`SiteLayout.tsx:19`) |
| Arabic font order | `html[dir=rtl]` makes IBM Plex first (`home.css:178-180`, `86-87`) | Manrope first, IBM Plex as glyph fallback (no rtl override) |
| Manrope | `public/fonts/manrope/manrope-latin-wght-normal.woff2`; @font-face 400–700, swap, latin unicode-range (`home.css:4-13`) | `public/fonts/manrope/manrope-latin-wght-normal.woff2`; @font-face 200–800, swap, latin unicode-range (`app.css:1-10`) |
| IBM Plex Sans Arabic | `public/fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2` (variable, 100–700, Arabic range) (`home.css:38-45`) | Four static files: `-arabic-400/500/600/700-normal.woff2` (`app.css:13-44`) |
| Literata | Declared `home.css:15-36` (normal and italic, `public/fonts/literata/`); used only by blog (`blog.css:801`) | Not present in public/fonts |
| Preload | Manrope + IBM Plex on every page (home `:43-48`, about `:40-43`, policies `:40-43`, contact `:34-37`). Literata only on blog when `$articleFont` (`blog layout:15-17`) | Manrope + IBM Plex 400 on every marketing page (`MarketingSeo.php:39-42`) |
| Loading | CSS @font-face in home.css (render-blocking) with swap | @font-face bundled in site.css (render-blocking Vite CSS) with swap |

Not checked: byte sizes of the files (no shell access).

---

### 5. Locale

| Topic | PROD | BRANCH |
|---|---|---|
| Decided by | URL prefix `/{en\|ar}/…` (`routes/web.php:65-66`). Locale-less paths redirect using cookie `tl_locale` (`ResolvePublicLocale.php:24-43`). Default `en` when cookie missing (`PublicLocale.php:13,32-43`) | Same URL group (`routes/site.php:27-28`); same middleware logic (`ResolvePublicLocale.php:24-60`) |
| Accept-Language | Not used. Only `AppointmentLinkController.php:66` uses `getPreferredLanguage`, outside the marketing site | Not used |
| Locale-less paths | `/` and `home` → `/{cookie}/home`; `about`, `contact`, `policies`, `blog/*` → `/{cookie}/…`; query kept (`ResolvePublicLocale.php:15-22,32-37`). 302 for GET, 307 for other methods (`:39`). Vary: Cookie (`:42`) | Same (`ResolvePublicLocale.php:15-22,32-42`) |
| Canonical URL shape | `/en/home`, `/en/about`, `/en/policies`, `/en/contact`, `/en/blog`. Not `/about` or `/en` alone | Same |
| Cookie | Name `tl_locale`, value en\|ar, Path=/, Max-Age 525600 min (365 days), SameSite=Lax, HttpOnly=false, Secure when `app()->isProduction()`, no Domain (`PublicLocale.php:11,46-59`) | Same class, identical (`app/Support/Localization/PublicLocale.php`) |
| Cookie set where | `SetPublicLocale.php:33-44`: queued on every localized response (`/{locale}/…`), value = URL locale | Same (`SetPublicLocale.php:28-39`) |
| Vary | `SetPublicLocale.php:47` | `SetPublicLocale.php:41-43` |
| App locale | `SetPublicLocale.php:24`; also `view()->share` locale and direction (`:26-29`) | `SetPublicLocale.php:24`; no view share. SitePage computes `lang`/`dir` (`SitePage.php:82,85-86`; `LocaleDirection.php:9-11`) |
| Switch URL | Same named route in the other locale, route params and query kept; non-named routes go to public.home (`public-nav.blade.php:10-29`); hash appended by JS (`public-nav.js:13-21`) | `SiteChromeResource.php:30-46`: same rule, server-side |
| Switch behaviour | Plain `<a href>`; the cookie is set by the target response, not by the switcher | `window.location.assign(withHash(url))` (`LocaleSwitcher.tsx:34`); cookie set by the target response |
| html lang/dir | home `lang="{{ $locale }}" dir="{{ $direction }}"` (`home.blade.php:2`); about/policies/contact use `__('public/…html_lang')` (`lang/*/public/*.php`) for lang and `$direction` for dir. ar → rtl (`SetPublicLocale.php:28`) | `SpaDocument.php:101-113` with `document.html:2` (`lang`, `dir`, `data-portal="site"`); values from `LocaleDirection` |
| Accept-Language redirect | none | none |

Differences: BRANCH `ResolvePublicLocale` omits the panel-API exclusions (`admin-api`, `physio-api`, `livewire`) that PROD has (`ResolvePublicLocale.php:62-76`). `PublicLocaleRoute.php` exists only in PROD and is unused (grep: no call sites).

---

### 6. Hard-coded strings in PROD layout Blade/PHP (not from lang)

| Where | String / value | Arabic counterpart |
|---|---|---|
| `partials/public-locale-switcher.blade.php:7` and `:11` | Codes "EN", "AR" (option code labels) | None. BRANCH derives `locale.toUpperCase()` (`LocaleSwitcher.tsx:25,37`) |
| `partials/public-locale-switcher.blade.php:29` | `strtoupper($currentLocale)` trigger text | Same as above |
| `components/layouts/app.blade.php:11` | `config('app.name','TheraLink')` as title (Livewire default layout, not used by public pages) | None |
| `home.blade.php:7`, `about:7`, `policies:7`, `contact:7` | theme-color #FAFBFD / #0A1F2E | N/A (same values in BRANCH `MarketingSeo.php:23`) |
| `home.blade.php:24,32-34` etc. | og:type "website", twitter:card "summary_large_image", og:image dimensions 1672×941 | N/A (same in BRANCH) |
| `home.blade.php:16` etc. | og:locale "en_US" / "ar_SA" (literal) | N/A (BRANCH `MarketingHead.tsx:20-21`, same) |
| `public/js/filament/public/public-nav.js:94-95` | English fallbacks "Close navigation" / "Open navigation" (reached in Arabic, see §1 note) | Lang exists: `lang/ar/public/nav.php:13-14` ("إغلاق التنقل" / "فتح التنقل") |
| `partials/public-footer.blade.php:55` | `date('Y')` (not a string, but drives visible copyright) | N/A |
| `home.blade.php:94-97,122` | Hard-coded 2000ms hero fallback timer (not visible text) | N/A |

No visible hard-coded English copy in the nav, footer, locale switcher, favicon or i18n partials; text goes through `__()`. BRANCH layout (SiteNav, SiteFooter, LocaleSwitcher, SiteLayout, MarketingHead, MarketingSeo, SiteChromeResource) has no hard-coded visible strings beyond the code labels above.

---

### 7. Lang keys: PROD `lang/*/public/{nav,footer,seo,entity}.php` vs BRANCH `lang/*/site.php` (nav/footer/seo/entity)

BRANCH has no `lang/*/public/` directory. Its equivalents are sections in `lang/{en,ar}/site.php` (nav `:4-22`, footer `:24-39`, seo `:41-52`, entity `:58-67`). PROD has no `entity.php` at all (Glob: none).

| File | en | ar |
|---|---|---|
| nav | Identical (17 keys) | Identical (17 keys) |
| footer | Identical (14 keys) | Identical (14 keys) |
| seo: title, og_title, twitter_title, schema_name, schema_application_category, schema_operating_system, organization_name | Identical | Identical |
| seo: description | PROD `seo.php:6` "Physiotherapy practice management software …"; BRANCH `site.php:43` "TheraLink is physiotherapy practice management software …". DIFFERENT | PROD `ar/public/seo.php:6` "برنامج لإدارة عيادات العلاج الفيزيائي في لبنان. ينظّم TheraLink …"; BRANCH `ar/site.php:43` "TheraLink برنامج لإدارة …". DIFFERENT (TheraLink position) |
| seo: og_description, twitter_description | Same as description: "TheraLink is …" in BRANCH (`site.php:45,47`) vs PROD (`seo.php:8,10`). DIFFERENT | Same position difference (`ar/site.php:45,47`). DIFFERENT |
| seo: schema_description | PROD has it (`seo.php:12`: "…that organises patient records…"). BRANCH: missing (uses entity.one_line). DIFFERENT | PROD has it (`ar/seo.php:12`). BRANCH: missing |
| seo: schema_in_language, html_lang | PROD has them (`seo.php:4,15`); BRANCH: missing (locale used instead) | Same |
| entity | Not in PROD. BRANCH `site.php:58-67` (new: name, one_line, who_for, not_for, locales, primary_url, contact, category) | Not in PROD. BRANCH `ar/site.php:58-67` |

PROD `about`/`policies`/`contact` meta copy (`lang/*/public/{about,policies,contact}.php`) matches BRANCH `lang/*/marketing.php` for en and ar (checked meta_title, meta_description, og_*, twitter_*, html_lang).

---

### Not checked or open
- Pixel and computed values come from source only. No browser render, no measured file sizes, no webp dimensions for the logo.
- The TL_I18N bug is from source reading, not reproduced in a browser.
- Blog pages, home sections, contact form, waiting list, and Arabic glyph rendering beyond CSS were out of scope.
- Footer year staleness depends on SitePageCache TTL (not checked).

**Files (absolute):**
- PROD: /tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main/resources/views/partials/public-nav.blade.php, .../partials/public-footer.blade.php, .../partials/public-locale-switcher.blade.php, .../partials/public-i18n-script.blade.php, .../partials/favicon.blade.php, .../public/partials/organization-json-ld.blade.php, .../public/partials/site-verification.blade.php, .../public/home.blade.php, .../public/about.blade.php, .../public/policies.blade.php, .../public/contact.blade.php, .../public/css/filament/public/home.css, .../public/css/public-home.css, .../public/js/filament/public/public-nav.js, .../public/js/public-home.js, .../app/Http/Middleware/ResolvePublicLocale.php, .../app/Http/Middleware/SetPublicLocale.php, .../app/Support/Localization/PublicLocale.php, .../routes/web.php, .../config/services.php, .../config/contact.php, .../lang/en/public/{nav,footer,seo}.php, .../lang/ar/public/{nav,footer,seo}.php
- BRANCH: /home/user/myproject/resources/js/site/components/layout/{SiteLayout,SiteNav,SiteFooter,LocaleSwitcher}.tsx, /home/user/myproject/resources/js/site/marketing/{MarketingHead,MarketingLayout}.tsx, /home/user/myproject/resources/js/site/components/head/{JsonLd,Seo}.tsx, /home/user/myproject/app/Http/Resources/Site/SiteChromeResource.php, /home/user/myproject/app/Http/Resources/Site/Marketing/MarketingSeo.php, /home/user/myproject/app/Http/Middleware/{ResolvePublicLocale,SetPublicLocale}.php, /home/user/myproject/routes/site.php, /home/user/myproject/resources/js/spa/styles/{site,app,tokens}.css, /home/user/myproject/resources/js/documents/document.html, /home/user/myproject/app/Core/Spa/SpaDocument.php, /home/user/myproject/app/Core/Render/SitePage.php, /home/user/myproject/lang/{en,ar}/site.php, /home/user/myproject/config/services.php
