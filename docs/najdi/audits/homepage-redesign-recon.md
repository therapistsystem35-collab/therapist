# Homepage Redesign — Phase 1 Recon
**Date:** 2026-08-03  
**Status:** Read-only audit — no files modified  
**Scope:** Public marketing homepage (`/home`) only

---

## Critical Routing Note

| URL | Behaviour |
|-----|-----------|
| `/` | `redirect('/login')` — named `home` — **not** the marketing page |
| `/home` | Actual public marketing homepage (Filament Public panel) |
| `/about` `/policies` `/contact` | Sibling public pages — not in scope for Phase 1 |

The redesign target is **`GET /home`**.

---

## 1. File Inventory

### Rendering path

| Path | Purpose |
|------|---------|
| `routes/web.php` L19–21 | `/` → redirect `/login` |
| `app/Providers/Filament/PublicPanelProvider.php` | Registers Public panel at path `home`, registers `Home` page |
| `app/Filament/Public/Pages/Home.php` | Filament page; declares `HomeController` as route handler |
| `app/Http/Controllers/PublicSite/HomeController.php` | Invokable; calls `SubscriptionPlanPreviewService`; renders `public.home` |
| `app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php` | Builds plan preview payload |
| `resources/views/public/home.blade.php` | Standalone full HTML document (no `@extends`) |
| `resources/views/partials/public-nav.blade.php` | Shared nav — also used by about/policies/contact |
| `resources/views/partials/public-footer.blade.php` | Shared footer — also used by about/policies/contact |
| `resources/views/partials/public-subscription-plans.blade.php` | Plans section — **homepage only** |
| `resources/views/public/home/connection-graphic.blade.php` | **Orphan** — not `@include`d by any current page |

### Static assets (public site — not Vite)

| Path | ~Lines | Purpose | Shared with |
|------|--------|---------|-------------|
| `public/css/filament/public/home.css` | 2067 | Global tokens, nav, hero/WebGL, footer, `.tl-btn` | about / policies / contact |
| `public/css/filament/public/home-content-theme.css` | 428 | Below-hero content (`.tl-content-theme`) | homepage only |
| `public/css/filament/public/home-plans.css` | 388 | Plan cards | homepage only |
| `public/css/filament/public/home-connected.css` | 1758 | **Orphan** — not linked anywhere | — |
| `public/css/filament/public/about.css` | 1072 | About page | about only |
| `public/css/filament/public/policies.css` | 1096 | Policies page | policies only |
| `public/css/filament/public/contact.css` | 499 | Contact page | contact only |

### Homepage JS

| Path | Purpose |
|------|---------|
| `public/js/filament/public/home-loader.js` | Loading screen |
| `public/js/filament/public/home-hero-bootstrap.js` | Boots WebGL/Three.js scene |
| `public/js/filament/public/home-plans.js` | Billing-period toggle on plan cards |
| `public/js/filament/public/home-interactions.js` | Scroll/reveal interactions |
| `public/js/filament/public/public-nav.js` | Mobile nav (loaded via nav partial) |
| `public/js/vendor/three.js`, `gsap.js`, `ScrollTrigger.js`, etc. | Hero 3-D stack |

---

## 2. `SubscriptionPlanPreviewService` — Return Shape

**Method signature:**
```php
public function buildPreviewPayload(?bool $activeOnly = true, bool $excludeZeroPrice = false): array
```

HomeController calls it as `buildPreviewPayload(activeOnly: true)`.

**Top-level structure:**
```php
[
    'periods' => [1, 3, 6, 12],   // int[]  — always these four
    'plans'   => [ /* plan cards */ ],  // sorted: paid low→high, then zero-price/contact
]
```

**Each plan card:**
```php
[
    'id'                  => int,
    'name'                => string,
    'desc'                => string,           // available but NOT rendered in current Blade
    'monthly_price'       => float,
    'monthly_price_label' => string,           // e.g. "$25"
    'max_patients'        => int,
    'max_storage_mb'      => int,
    'max_storage_label'   => string,           // e.g. "2.0 GB" | "512 MB"
    'is_active'           => bool,
    'active_discount'     => ?array,           // see below
    'periods'             => array<string,array>, // keys "1","3","6","12"
]
```

**`active_discount` (nullable):**
```php
[
    'label'         => string,   // e.g. "10% off" | "$5 off"
    'expiry_date'   => ?string,  // "Y-m-d" | null
    'expiry_label'  => string,   // "Valid until M j, Y" | "No expiry date"
    'periods'       => int[],
    'periods_label' => string,   // e.g. "1 month & 3 months"
]
```

**Each `periods["{months}"]` entry:**
```php
[
    'available'              => bool,
    'months'                 => int,
    'period_label'           => string,   // "1 month" | "N months"
    'base_total'             => float,
    'base_total_label'       => string,
    'discounted_total'       => float,
    'discounted_total_label' => string,
    'has_discount'           => bool,
    'discount'               => ?[
        'label'        => string,
        'expiry_date'  => ?string,
        'expiry_label' => string,
    ],
]
```

**Money format:** `$` + integer or 2-decimal. Storage: MB or GB label.

> **Design binding note:** `desc` is available per plan but currently unused in Blade. The redesign may surface it safely. Do **not** invent a `features` array — it does not exist in the payload; feature bullets are hardcoded in `public-subscription-plans.blade.php`.

---

## 3. Existing Brand Assets

### Logo / images

| Path | Format | Notes |
|------|--------|-------|
| `public/Images/Logo-dashboards.png` | PNG 3509×2481 | **Used on homepage** (loader + nav) |
| `public/Images/Logo.png` | PNG 3509×2481 | Brand primary PNG |
| `public/Images/icon.png` | PNG | Brand icon |
| `public/Images/pain_image.png` | PNG | Clinical asset — not marketing |

> No SVG logo exists. The folder name is `Images` (capital I).

### Favicon / touch icons

| Path | Status |
|------|--------|
| `public/favicon.ico` | **Corrupt** — file body is git stash error text |
| `public/favicon.svg` | **Corrupt** — same git stash error text |
| `public/apple-touch-icon.png` | **Corrupt** — same |

Homepage HTML declares **no** favicon links. The browser may fall back to the corrupt `/favicon.ico`.

### Fonts

Inter Variable loaded via `asset('fonts/filament/filament/inter/index.css')` — a static asset, not Vite.

### Hardcoded marketing copy on homepage (must preserve / migrate)

**Meta / identity:**
- Title: `TheraLink | Connected care for therapy practices`
- Meta description: *"TheraLink helps therapy practices organize appointments, patient records, sessions, reports, and progress in one connected workspace. Launching first with physiotherapy."*
- `theme-color`: `#EBF5EE`

**Hero:**
- Kicker: *"For modern therapy practices"*
- H1: *"Run your practice. / Keep care connected."*
- Body: mentions appointments, records, sessions, reports, progress
- Body (positioning): *"Launching first with physiotherapy, with more therapy disciplines to follow."*
- CTA 1: **"Request access"** → `/contact`
- CTA 2: **"Sign in"** → `/login`

**How it works (3 steps):**
1. Invite — WhatsApp invite flow mentioned
2. Organize
3. Progress

**Privacy split:** For patients / For therapists

**Plans section:**
- Heading: *"A plan for the size of your practice."*
- Feature bullets hardcoded in partial (appointments/records, cases/notes, progress/reports)
- Zero-price CTA: *"Contact us"*
- Capacity/storage tailored line for zero-price: *"Capacity and storage tailored to your clinic."*
- Recommended badge: triggered when plan name is `Basic`
- Trust line: *"Encrypted records · Hosted in Frankfurt · Built for Lebanese practices"*

**No testimonials** on the current homepage.

---

## 4. `HomepageTest` Assertions Summary

**File:** `tests/Feature/Public/HomepageTest.php`  
All requests use `GET /home`.

| # | Test name | Key assertions |
|---|-----------|---------------|
| 1 | `shows only active plans in tier display order` | `assertSee('A plan for the size of your practice.')` · `assertSeeInOrder(['Alpha Practice Plan', 'Zulu Practice Plan', 'Conversation Plan'])` · `assertDontSee('Hidden Admin Plan')` |
| 2 | `renders real pricing periods and public limits without exposing internal fields` | `assertSee('Active Care Plan')` · `'$25'` · `'Billing period'` · `'1 mo'` · `'3 mo'` · `'Up to 80 patients'` · `'2.0 GB'` · `assertDontSee('max_patients')` · `assertDontSee('max_storage_mb')` |
| 3 | `uses contact us instead of invented pricing for a zero-price plan` | `assertSee('Conversation Plan')` · `'Contact us'` · `'Capacity and storage tailored to your clinic.'` · `assertDontSee('Up to 100 patients')` · `assertDontSee('$0')` |
| 4 | `shows only the currently valid Admin-managed discount for a plan` | `assertSee('10% off')` · `'Valid until'` · `assertDontSee('90% off')` |
| 5 | `omits the complete plans section when no active plans exist` | `assertDontSee('A plan for the size of your practice.')` · `assertDontSee('id="plans"', false)` · `assertSee('Run your practice.')` · `'Keep care connected.'` |
| 6 | `escapes admin-entered plan names and does not render descriptions as html` | `assertSee('Plan &lt;b&gt;Bold&lt;/b&gt;', false)` · `assertDontSee('<b>Bold</b>', false)` · `assertDontSee('<script>alert(1)</script>', false)` |
| 7 | `reflects plan activation changes on the next request without stale results` | First req sees `'Fresh Admin Plan'`; after deactivate, `assertDontSee('Fresh Admin Plan')` |
| 8 | `loads public plan previews in a fixed number of queries` | Service call only; `expect($payload['plans'])->toHaveCount(3)` · `->and($queries)->toHaveCount(4)` |
| 9 | `positions TheraLink for therapy practices with transparent physiotherapy-first availability` | `assertSee('For modern therapy practices')` · `'Launching first with physiotherapy, with more therapy disciplines to follow.'` · `assertDontSee('Practice use cases')` · `'Solo therapist'` · `'Start free trial'` · `'Register'` · `'Create account'` · `'Buy now'` |
| 10 | `keeps public pages available without authentication` (dataset) | `GET /home` → `assertOk()` · `GET /about` → `assertOk()` · `GET /policies` → `assertOk()` · `GET /contact` → `assertOk()` |

> **Design constraints derived from tests:**  
> - The string `"A plan for the size of your practice."` must remain (or the test must be updated simultaneously)  
> - `"Billing period"`, `"1 mo"`, `"3 mo"` must appear in the plans section  
> - `"Up to N patients"` and storage labels must be rendered for paid plans  
> - `id="plans"` element must exist when plans are present  
> - Hero H1 words `"Run your practice."` and `"Keep care connected."` must be preserved  
> - Kicker `"For modern therapy practices"` must be preserved  
> - Physiotherapy positioning line must be preserved  
> - No wording like `"Start free trial"`, `"Register"`, `"Create account"`, `"Buy now"` — invitation-only posture

---

## 5. SEO / Meta — Current State

### Homepage

| Tag | Current value |
|-----|--------------|
| `<title>` | `TheraLink \| Connected care for therapy practices` |
| `<meta name="description">` | *"TheraLink helps therapy practices organize appointments, patient records, sessions, reports, and progress in one connected workspace. Launching first with physiotherapy."* |
| `<meta name="theme-color">` | `#EBF5EE` |
| `<meta property="og:*">` | **None** |
| `<link rel="canonical">` | **None** |
| `<link rel="icon">` | **None** (corrupt files exist on disk; browser requests `/favicon.ico`) |

### Sibling pages for comparison

| Page | OG tags | Canonical |
|------|---------|-----------|
| `/about` | type, title, description, url | `url('/about')` |
| `/policies` | type, title, description, url | `url('/policies')` |
| `/contact` | None | `url('/contact')` |
| `/home` | **None** | **None** |

Homepage is the only public page missing both OG tags and a canonical. No public page sets `og:image`.

---

## Risk Flags

| # | Flag | Severity | Notes |
|---|------|----------|-------|
| R1 | **No shared layout Blade** | Medium | Each public page is a full HTML document. Any global change (nav, footer, head meta pattern) must be applied per-page or via the shared partials. |
| R2 | **`home.css` is shared with all four public pages** | High | Nav, footer, button, and token styles in `home.css` affect about/policies/contact. Homepage-specific styles live in `home-content-theme.css` and `home-plans.css` — those are safe to rewrite. |
| R3 | **Public site is NOT on Vite/Tailwind pipeline** | Medium | No Tailwind utility classes available on public pages. Prompt permits normal Tailwind responsive utilities (`md:`, `lg:`) but they won't compile unless wired into Vite. Design must use either: (a) handwritten CSS tokens (current pattern), or (b) a new Vite entry point for public pages. Decision needed before Phase 2. |
| R4 | **Favicon files are corrupt** | Low | `public/favicon.ico`, `favicon.svg`, `apple-touch-icon.png` contain git stash error text. Homepage also declares no favicon links. Should be fixed alongside redesign. |
| R5 | **Hardcoded feature bullets in plans partial** | Low | Feature bullets in `public-subscription-plans.blade.php` are not DB-driven — they're hardcoded HTML. Safe to redesign visually, but copy changes require Blade edits. |
| R6 | **`desc` field unused** | Low | `SubscriptionPlanPreviewService` returns `desc` per plan but the current Blade ignores it. Available for surfacing in Phase 2 if desired. |
| R7 | **`home-connected.css` and `connection-graphic.blade.php` are orphans** | Low | Neither is linked. Safe to delete in Phase 2 cleanup, but not blocking. |
| R8 | **`HomepageTest` assertions tied to exact copy strings** | Medium | Several test strings are literal substring checks on the rendered HTML. Any copy change in Phase 2 that touches those strings must be accompanied by a matching test update. See §4 for the full list of pinned strings. |
| R9 | **No OG tags or canonical on homepage** | Medium | Homepage is the most link-shared public URL. Phase 2 should add `og:title`, `og:description`, `og:url`, `og:type`, and `<link rel="canonical">`. Also need a real `og:image` asset (none exists yet for any public page). |
| R10 | **Logo is PNG only, no SVG** | Low | `public/Images/Logo-dashboards.png` is the sole logo format on the public site. No SVG variant exists. HiDPI rendering will be lossy at small sizes unless an SVG is created or a 2× PNG is served. |
| R11 | **`Recommended` badge is hardcoded to plan named `Basic`** | Low | The "Recommended" highlight in the plans partial triggers on `$plan['name'] === 'Basic'`. If plan names change, this logic breaks silently. Phase 2 should consider an explicit DB flag. |

---

## STOP GATE

This document is the complete Phase 1 output. **No files have been modified.**  
Awaiting explicit approval before any Phase 2 design or implementation work begins.
