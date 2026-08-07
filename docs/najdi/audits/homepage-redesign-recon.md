# Homepage Redesign Recon
**Date:** 2026-08-07  
**Phase:** 1 — Read-only recon  
**Scope:** Public marketing pages only (`/home`, `/about`, `/policies`, `/contact`)

---

## 1. File Inventory

### Public page templates

| Page | Route | Blade file |
|---|---|---|
| Home | `GET /home` (name: `public.home`) | `resources/views/public/home.blade.php` |
| About Us | `GET /about` (name: `about`) | `resources/views/public/about.blade.php` |
| Policies | `GET /policies` (name: `policies`) | `resources/views/public/policies.blade.php` |
| Contact Us | `GET /contact` (name: `contact.show`) | `resources/views/public/contact.blade.php` |

### Shared partials (used by all four pages)

| File | Purpose |
|---|---|
| `resources/views/partials/public-nav.blade.php` | Header nav — logo, desktop links, mobile menu toggle |
| `resources/views/partials/public-footer.blade.php` | Footer — nav links, contact info, copyright |
| `resources/views/partials/public-subscription-plans.blade.php` | Plans section — **homepage only** |

### ⚠️ No shared layout file

Each of the four public pages is a **complete, standalone HTML document** — it has its own `<html>`, `<head>` (with title, meta tags, CSS `<link>` tags), and `<body>`. There is no shared Blade layout (`@extends`) for public pages. Changes to `<head>` content (font loading, meta tags, structured data) must be applied to each of the four files individually.

`resources/views/partials/head.blade.php` is **not** used by any public marketing page — it belongs to the Livewire/Flux auth layout and loads Bunny Fonts (`instrument-sans`) for the auth pages only. It is out of scope.

---

## 2. CSS / Token Setup

### Load order per page

Every public page loads:
1. `public/fonts/filament/filament/inter/index.css` — Inter Variable self-hosted, `font-display: swap`
2. `public/css/filament/public/home.css` — **shared base** for all public pages

Then a page-specific file:

| Page | Page-specific CSS |
|---|---|
| Home | `public/css/public-home.css` |
| About | `public/css/filament/public/about.css` |
| Policies | `public/css/filament/public/policies.css` |
| Contact | `public/css/filament/public/contact.css` |

### File sizes

| File | Lines | Role |
|---|---|---|
| `public/css/filament/public/home.css` | 2 093 | **Shared** — design tokens, `body` bg, nav, footer, `.tl-btn`, misc section layout |
| `public/css/public-home.css` | 1 208 | Homepage-only — hero, section layout, plan cards, scroll-reveal |
| `public/css/filament/public/about.css` | 1 072 | About page |
| `public/css/filament/public/policies.css` | 1 096 | Policies page |
| `public/css/filament/public/contact.css` | 499 | Contact page |

### ⚠️ The `public/css/filament/public/` path is safe to edit

Despite the `/filament/` segment in the path, this directory is **public marketing CSS**, not panel CSS. The Filament panel stylesheets that must not be touched live at:
- `public/css/filament/Admin/…`
- `public/css/filament/Physio/…`
- `public/css/filament/Patient/…`

### Design token sets in use

**`home.css` (`:root`, shared across all public pages):**
```css
--tl-blue:           #207FBF   /* Physio primary — PRD-aligned */
--tl-green:          #4CAF93   /* shared success green — PRD-aligned */
--tl-navy:           #1F2A37
--tl-surface:        #FFFFFF
--tl-page-bg:        #EBF5EE   /* warm green-white, used as body bg bottom-stop */
--tl-text:           #1F2A37
--tl-text-secondary: #6B7280
--tl-font:           "Inter Variable", "Inter", "Segoe UI", sans-serif
--tl-display:        "Iowan Old Style", "Palatino Linotype", "URW Palladio L", serif
                     ← system serif fallback stack; no webfont served
```

**`public-home.css` (`:root`, homepage only — diverges from PRD palette):**
```css
--ph-blue-800:  #0B4F8A    ← deep navy
--ph-blue-500:  #0EA5E9    ← sky blue (≠ PRD --tl-blue #207FBF)
--ph-green-500: #10B981    ← Tailwind emerald (≠ PRD --tl-green #4CAF93)
```

**Token conflict flag:** `public-home.css` introduces a parallel `--ph-*` token set with blue/green values that differ from the PRD palette in `home.css`. The redesign will need to resolve this under the new `--marketing-*` token set the task specifies, then remove the `--ph-*` tokens.

### `body` background

`home.css` applies a multi-stop radial + linear gradient to `body` (soft blue/green-tinted white → warm off-white). This is the background visible on About, Policies, and Contact. The Homepage hero overrides it with a full-bleed dark blue → green gradient via `.tl-ph-hero` in `public-home.css`.

---

## 3. Font Loading

### Current state

| Font | Source | Method | `font-display` | Preload? |
|---|---|---|---|---|
| **Inter Variable** (sans, body) | Self-hosted at `public/fonts/filament/filament/inter/` | `<link rel="stylesheet">` — **blocking** | `swap` ✓ | ✗ No `<link rel="preload">` |
| **Display / serif** | System fonts only: `"Iowan Old Style"`, `"Palatino Linotype"`, `"URW Palladio L"` | CSS `font-family` fallback — no file fetched | N/A | N/A |
| **Instrument Sans** | `https://fonts.bunny.net` | `<link rel="preconnect">` + `<link rel="stylesheet">` — **auth pages only** (`partials/head.blade.php`) | — | — |

**No serif webfont is currently served for the public marketing site.** The `--tl-display` serif stack resolves entirely to system fonts; what renders depends on the visitor's OS.

### Implications for Phase 3

- A new serif webfont (for headlines) will need to be self-hosted or loaded from a performant CDN, with `font-display: swap` and `<link rel="preload">` for the critical headline subset.
- Because there is no shared layout file, the `<link rel="preload">` and `<link rel="stylesheet">` tags for the new serif face must be added to all four page `<head>` blocks.
- The Inter Variable load is already blocking. Preloading the latin subset WOFF2 file would improve LCP slightly; this is optional for Phase 3 but worth noting.

---

## 4. SEO Current State

### Per-page summary

| Page | `<title>` | Meta description | `<h1>` | Open Graph | Canonical | Structured data |
|---|---|---|---|---|---|---|
| `/home` | "TheraLink \| Connected care for therapy practices" | ✓ Present | "Run your practice. Keep care connected." | ✓ og:type, title, desc, url | ✓ | ✗ Absent |
| `/about` | "About TheraLink \| Connected care for therapy practices" | ✓ Present | "Care works better when everything stays connected." | ✓ Present | ✓ | ✗ Absent |
| `/policies` | "Policies & Legal \| TheraLink" | ✓ Present | "Clear information about privacy, platform use, and data handling." | ✓ Present | ✓ | ✗ Absent |
| `/contact` | "Contact Us \| TheraLink" | ✓ Present | "Let's talk about your practice." | ✗ **Missing** | ✓ | ✗ Absent |

### Heading structure

All four pages follow correct H1 → H2 → H3 order with no skipped levels. Each page has exactly one `<h1>`. The H1 IDs are used as `aria-labelledby` targets on `<section>` elements.

**Note on homepage H1:** The current H1 is "Run your practice. Keep care connected." — a brand positioning line, not a keyword phrase. The redesign task calls for "Connecting therapists and patients through organized care." — still not the SEO target phrase. The task specifies confirming the target keyword with Najdi (e.g. "Physiotherapy practice management software") before finalising. This must be done before Phase 3 copy is written.

### Images and `alt` attributes

- **Nav logo** (`Images/Logo-dashboards.png`): `alt="TheraLink"` ✓
- **Connection map SVG** (About): `role="img"` + `aria-label` describing the diagram ✓; inner heroicons are `aria-hidden="true"` ✓
- **Policies hero icon**: `<x-heroicon-o-shield-check>` with explicit `width`/`height`; icon is visually decorative here — `aria-hidden` not explicitly set on the wrapper `<div>`, though the heroicon component likely adds it. Worth verifying during Phase 3.
- No other raster images on public pages.

### Structured data

None present on any public page. The redesign task calls for adding `schema.org` structured data. Recommendation:

- **`SoftwareApplication`** is more accurate than `MedicalBusiness` for TheraLink: it is practice-management software, not a clinic or medical practice. Key properties: `name`, `applicationCategory: "MedicalApplication"` or `"BusinessApplication"`, `url`, `description`, `operatingSystem: "Web"`, `offers` (if pricing is public). The Policies page explicitly states TheraLink is "practice-management software, not a healthcare provider" — this confirms `SoftwareApplication` as the correct type.
- Add to the homepage `<head>`. Other pages can reference the same entity as `{"@type": "WebPage"}` with `isPartOf`.

### Sitemap and robots.txt

- **`robots.txt`** — Present at `public/robots.txt`. Current content: `User-agent: *\nDisallow:` (allows all crawlers, all paths). No `Sitemap:` directive. ⚠️ Should add the sitemap URL once sitemap.xml is created.
- **`sitemap.xml`** — **Absent**. No `public/sitemap.xml` and no sitemap-generating route or package found in the codebase. Creating a static `public/sitemap.xml` listing the four public URLs is the straightforward fix for Phase 3.

---

## 5. Public JavaScript Files

### Active (currently loaded by pages)

| File | Size | Loaded by | Responsibility |
|---|---|---|---|
| `public/js/public-home.js` | 317 lines | Homepage (`<script defer>`) | Hero staggered reveal; scroll-reveal IntersectionObserver (`.tl-reveal`, `[data-reveal]`); **billing-period toggle for plan cards** |
| `public/js/filament/public/public-nav.js` | 65 lines | All pages (via `public-nav.blade.php` partial) | Mobile hamburger menu toggle |
| `public/js/filament/public/contact.js` | 230 lines | Contact page (`<script defer>`) | Client-side form field validation, submit spinner |
| `public/js/filament/public/policies.js` | 66 lines | Policies page | ToC sidebar scroll-position highlighting |

**Billing-period toggle dependency note:** The plan card billing toggle is implemented in `public/js/public-home.js` (section 3, lines 106–301). This is the in-progress work from the prior billing-periods task. Phase 3 **must not re-implement or break this logic**. The JS file can be replaced wholesale only if the billing-period toggle is preserved with identical API (`#tl-plans-payload` JSON, `[data-billing-months]`, `[data-plan-id]`, `[data-pricing-root]`, `[data-discount-root]`).

### Legacy / unused JS files in `public/js/filament/public/`

These files exist on disk but are **not referenced by any current page**. They are artefacts of previous homepage iterations (WebGL workspace scene):

```
home-connected.js          home-interactions.js    home-plans.js
home-hero-bootstrap.js     home-loader.js          home-reveal.js
home-workspace-config.js   home-workspace-post.js  home-workspace-scene.js
home-workspace.js
```

No action required — but they could be cleaned up separately from this task.

---

## 6. Route List (confirmed)

```
GET  /home        → App\Http\Controllers\PublicSite\HomeController          name: public.home
GET  /about       → view('public.about')                                    name: about
GET  /policies    → view('public.policies')                                 name: policies
GET  /contact     → App\Http\Controllers\PublicSite\ContactController@show  name: contact.show
POST /contact     → App\Http\Controllers\PublicSite\ContactController@store name: contact.store
```

Root `/` redirects to `/login`.

---

## 7. Risk Flags for Phase 3

### High

1. **`home.css` is shared across all four public pages.** Any change to nav styles, button tokens, `body` background, or shared utility classes in this file will visually affect About, Policies, and Contact simultaneously — not just the homepage. This is expected and acceptable for the redesign (the task asks for token consistency across all four pages), but every edit must be checked against all four pages, not just `/home`.

2. **No shared Blade layout.** Font changes, structured-data `<script>` tags, and per-page meta tags must be applied file-by-file across four separate `<head>` blocks. This is a maintenance cost, not a blocker, but easy to miss one.

3. **Token conflict between `home.css` (`--tl-*`) and `public-home.css` (`--ph-*`).** The homepage CSS already has a parallel token system with divergent color values. Phase 3 must consolidate to the new `--marketing-*` tokens specified in the task brief and remove the `--ph-*` layer. The `--tl-*` tokens in `home.css` are PRD-aligned and can serve as the bridge.

4. **Billing-period toggle in `public/js/public-home.js` must be preserved exactly.** The DOM contract (`#tl-plans-payload`, `[data-billing-months]`, `[data-plan-id]`, `[data-pricing-root]`, `[data-discount-root]`) must not change. Hero reveal and scroll-reveal logic in the same file can be reworked for the new design.

### Medium

5. **SEO H1 target keyword not yet confirmed.** The current H1 is a brand line, not a keyword phrase. The redesign brief says "confirm target keyword with Najdi" — this is a blocker for finalising H1 and `<title>` copy. Work on the visual design can proceed, but copy cannot be considered final until the keyword decision is made.

6. **No sitemap.xml exists.** A static XML file listing the four public routes needs to be created and the `robots.txt` `Sitemap:` directive added.

7. **No Open Graph tags on Contact page.** Minor; easy to add in Phase 3 alongside the other pages.

8. **No self-hosted serif webfont.** Introducing one requires: choosing the typeface, subsetting to latin + used weights, hosting the WOFF2 file in `public/fonts/`, writing `@font-face` declarations in a new or updated CSS file, and adding `<link rel="preload">` to each of the four page `<head>` blocks. This adds meaningful surface area vs. a system-font approach.

### Low

9. **`partials/head.blade.php`** (the Bunny Fonts auth layout head) does not touch any public page. No risk of cross-contamination.

10. **Legacy home JS files** in `public/js/filament/public/` are unused and present no risk.

---

## 8. What Is NOT Being Touched (confirmed scope boundary)

- Any `app/Filament/Admin/`, `app/Filament/Physio/`, or `app/Filament/Patient/` panel views or CSS
- Auth pages: `/login`, `/forgot-password`, `/activate/{token}`, OTP flows
- `public/css/filament/Admin/`, `public/css/filament/Physio/`, `public/css/filament/Patient/`
- `public/js/filament/public/contact.js`, `policies.js`, `public-nav.js` — unless a minor update is unavoidable for consistency
- The billing-period toggle logic in `public/js/public-home.js` (sections 3)
- Any authenticated panel page, widget, or Livewire component
- The six protected typo columns (`reffered_by`, `medicationm_name`, `eequipment`, `target_munscle`, `difficulety_klevel`, `diagnose`, `family_tel`)
