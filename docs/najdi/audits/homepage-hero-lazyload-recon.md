# Homepage Hero 3D Lazy-Load — Phase 1 Recon

Date: 2026-07-23  
Scope: read-only recon for deferring homepage hero script loading. No application code, tests, or assets were changed.

**Gate:** Phase 2 (implementation plan) must not start until these findings are explicitly approved.

---

## Executive summary

The homepage hero stack (~914 KB raw / ~240 KB gzip for the six core scene scripts) is loaded today as **parser-blocking classic `<script src>` tags** at the bottom of `resources/views/public/home.blade.php`. Although `home-workspace.js` already **defers scene initialization** via `requestAnimationFrame` → `requestIdleCallback` (700 ms timeout), every vendor and scene file must still **download, parse, and execute synchronously** before that idle boot runs or before `DOMContentLoaded` fires.

There is **no raster poster image** of the 3D scene. First paint is dominated by a full-viewport loader overlay (`.tl-home-loader`) with a cropped logo PNG. A **pure-CSS fallback room** (`.tl-fallback-room`) already exists under the hero canvas and serves static/no-JS/constrained sessions.

Connection awareness today checks **`navigator.connection.saveData` only** (not `effectiveType`). `IntersectionObserver` and `requestIdleCallback` are already used in the hero codebase, but for **render pausing and init scheduling**, not for deferring script downloads.

---

## 1. Page entry point and script inclusion mechanism

### Route and view

| Item | Location |
|---|---|
| URL | `/home` (Filament public panel — `app/Filament/Public/Pages/Home.php` registers `Route::get('/', HomeController::class)`) |
| Controller | `app/Http/Controllers/PublicSite/HomeController.php` |
| Blade | `resources/views/public/home.blade.php` (standalone HTML document, not a Filament layout) |

> Note: `routes/web.php` also defines `Route::get('/')` → redirect to `/login`, but tests and production homepage traffic use `/home` via the public panel route above.

### Current script tags (lines 269–288)

All scripts are at the **end of `<body>`** with **no `defer` or `async`** attributes (except the module script noted below). Classic scripts block the parser until each file is fetched and executed, in order.

| # | File | Type | Blocking? |
|---|---|---|---|
| 1 | `js/filament/public/home-loader.js` | classic | yes |
| 2 | `js/vendor/three/0.158.0/three.min.js` | classic | yes |
| — | inline `importmap` (maps `"three"` → `three-shim.js`) | inline | no execution |
| 3 | `js/filament/public/home-workspace-post.js` | `type="module"` | **deferred by default** (modules do not block HTML parse; run after document parse) |
| 4 | `js/vendor/gsap/3.12.5/gsap.min.js` | classic | yes |
| 5 | `js/vendor/gsap/3.12.5/ScrollTrigger.min.js` | classic | yes |
| 6 | `js/filament/public/home-workspace-config.js` | classic | yes |
| 7 | `js/filament/public/home-workspace-scene.js` | classic | yes |
| 8 | `js/filament/public/home-workspace.js` | classic | yes |
| 9 | `js/filament/public/home-reveal.js` | classic | yes |
| 10 | `js/filament/public/home-plans.js` | classic | yes |
| 11 | `js/filament/public/home-interactions.js` | classic | yes |

**Not in the classic chain but required for desktop post-processing:**

- `js/vendor/three/0.158.0/three-shim.js` — loaded only when ESM modules `import 'three'` (via import map).
- Six post-processing ESM modules under `js/vendor/three/0.158.0/jsm/postprocessing/` plus shader deps under `jsm/shaders/` — loaded via dynamic `import()` inside `home-workspace-post.js` (desktop ≥1120 px, no reduced motion, no save-data).

### Init timing vs download timing (important distinction)

`home-workspace.js` ends with:

```932:990:public/js/filament/public/home-workspace.js
    function scheduleBoot() {
        paintRaf = window.requestAnimationFrame(function () {
            // ...
            if (typeof window.requestIdleCallback === 'function') {
                idleHandle = window.requestIdleCallback(boot, { timeout: 700 });
            } else {
                fallbackTimer = window.setTimeout(boot, 60);
            }
        });
    }
    // ...
    scheduleBoot();
```

So **scene boot** is idle-deferred, but **script fetch/parse** is not. The browser must process ~915 KB of scene JS (plus ~15 KB of adjacent homepage scripts) before `scheduleBoot()` even runs.

**Load-order constraint (locked file):** `home-workspace.js` evaluates `dependenciesReady` once at parse time:

```151:156:public/js/filament/public/home-workspace.js
    const dependenciesReady = typeof THREE !== 'undefined'
        && typeof gsap !== 'undefined'
        && typeof ScrollTrigger !== 'undefined'
        && window.TheraLinkWorkspace
        && typeof window.TheraLinkWorkspace.createHomepageConfig === 'function'
        && typeof window.TheraLinkWorkspace.createSceneRuntime === 'function';
```

If `home-workspace.js` executes before the vendor/config/scene scripts, `dependenciesReady` stays `false` permanently and `boot()` falls back to `setStaticMode('dependencies-unavailable')`. Any deferred loader must inject scripts **in dependency order** and only append `home-workspace.js` last.

---

## 2. Vendor paths and transfer sizes

All vendor assets live under `public/js/vendor/` as expected.

### Core hero / scene stack (task scope)

| File | Raw bytes | Gzip (local) | Role |
|---|---:|---:|---|
| `public/js/vendor/three/0.158.0/three.min.js` | 651,651 | 162,050 | Three.js r158 UMD global (`window.THREE`) |
| `public/js/vendor/gsap/3.12.5/gsap.min.js` | 72,214 | 28,059 | GSAP core |
| `public/js/vendor/gsap/3.12.5/ScrollTrigger.min.js` | 43,380 | 17,673 | ScrollTrigger plugin |
| `public/js/filament/public/home-workspace-config.js` | 7,254 | 2,228 | Camera phases, quality tiers, scroll track config |
| `public/js/filament/public/home-workspace-scene.js` | 94,539 | 20,668 | Three.js scene runtime (geometry, materials, renderer) |
| `public/js/filament/public/home-workspace.js` | 43,911 | 9,309 | GSAP timelines, ScrollTrigger setup, boot orchestration |
| **Subtotal (6 files)** | **913,949** | **239,987** | Matches task context (~860 KB raw — exact measure is **~914 KB**) |

### Adjacent homepage scripts (same eager `<body>` block)

| File | Raw bytes | Gzip (local) | Role |
|---|---:|---:|---|
| `public/js/filament/public/home-loader.js` | 1,759 | 705 | Loader overlay dismissal (`MutationObserver` on `data-scene`) |
| `public/js/filament/public/home-workspace-post.js` | 2,171 | 791 | Desktop post-processing dynamic import bootstrap |
| `public/js/filament/public/home-reveal.js` | 1,892 | 675 | Below-hero GSAP scroll reveals (needs `gsap` + `ScrollTrigger`) |
| `public/js/filament/public/home-plans.js` | 5,194 | 1,396 | Plans billing toggle / card interactions |
| `public/js/filament/public/home-interactions.js` | 4,721 | 1,239 | Plans card pointer tilt |
| **All 11 script files** | **928,686** | **244,793** | Full bottom-of-body JS payload |

### Post-processing ESM (already partially deferred — desktop only)

Loaded by `home-workspace-post.js` via `import()` when `window.innerWidth >= 1120 && !reducedMotion && !saveData`:

| Path | Raw bytes (sum) | Gzip (sum, per-file) |
|---|---:|---:|
| `public/js/vendor/three/0.158.0/jsm/postprocessing/*.js` | ~35,752 | ~8,333 |
| `public/js/vendor/three/0.158.0/jsm/shaders/*.js` (deps) | ~14,748 | ~4,761 |
| **Post-processing total** | **~50,500** | **~13,094** |

`public/js/vendor/three/0.158.0/three-shim.js` is 2,415 raw / 969 gzip — fetched only when an ESM module resolves `"three"` through the import map.

---

## 3. First paint, LCP, and fallback state

### Paint sequence today

1. **Head CSS** (`home.css`, `home-content-theme.css`, `home-plans.css`, Inter font) — render-blocking stylesheets.
2. **First body paint:** `.tl-home-loader` is the first DOM node — `position: fixed; inset: 0; z-index: 1000;` opaque `#EBF5EE` background (`home.css:859–868`).
3. **Under the loader:** hero section with CSS fallback room, copy card, nav — painted but **not visible** until loader dismisses.
4. **Sync scripts** at bottom block completion until all classic tags execute.
5. **Loader dismisses** when `#tl-hero[data-scene]` becomes `ready` or `static` (`home-loader.js`), or after an **8 s failsafe**.

### Likely LCP element

| Phase | Element | Notes |
|---|---|---|
| While loader visible | `.tl-home-loader__logo-img` → `public/Images/Logo-dashboards.png` | **72,562 bytes** PNG (3509×2481) cropped to 168×38 px display. Strong LCP candidate while overlay is up. |
| After loader dismisses | Hero copy card `<h1>` or `.tl-fallback-room` CSS illustration | Canvas stays `opacity: 0` until `data-scene="ready"`; fallback room is visible underneath during load/static. |

No `<link rel="preload">` or `fetchpriority` hints exist on the homepage for logo, poster, or scripts.

### Poster / fallback inventory

| Asset | Exists? | Details |
|---|---|---|
| Raster poster of 3D scene frame | **No** | No `hero*.png/jpg/webp` or workspace screenshot under `public/Images/` or elsewhere. |
| CSS fallback room | **Yes** | `.tl-hero__fallback` → `.tl-fallback-room` with span-based illustration (`home.blade.php:110–129`, styled `home.css:522+`). |
| Full-viewport loader | **Yes** | Animated logo overlay — not a scene frame, but current first paint surface. |
| Static mode | **Yes (JS-driven)** | `setStaticMode()` in `home-workspace.js` sets `body.tl-static`, `data-scene="static"`, keeps CSS room + copy. Triggered by save-data, reduced motion, no WebGL, failures, etc. |
| No-JS fallback | **Yes (noscript CSS)** | Inline `<noscript><style>` in `home.blade.php:38–93` hides loader and applies static-layout overrides. |

Canvas visibility rule:

```496:507:public/css/filament/public/home.css
.tl-hero__canvas {
    opacity: 0;
    /* ... */
}
.tl-hero[data-scene="ready"] .tl-hero__canvas {
    opacity: 1;
}
```

When scene becomes ready, fallback fades to `opacity: 0.08` (`home.css:531–534`) — not removed from layout, which helps avoid CLS if poster dimensions match stage.

---

## 4. Existing lazy-load / connection / observer patterns

### `navigator.connection`

| Location | Checks | Behavior |
|---|---|---|
| `home-workspace.js:78–88` | `saveData` only | `saveData === true` → static tier (no WebGL init). Also uses `deviceMemory`, `hardwareConcurrency`, `prefers-reduced-motion`, WebGL probe. |
| `home-workspace-post.js:7–9` | `saveData` only | Skips post-processing imports when save-data or reduced motion. |

**Not used anywhere in the repo:** `effectiveType`, `downlink`, or other Network Information API fields (grep confirmed).

### `IntersectionObserver`

| Location | Purpose |
|---|---|
| `home-workspace.js:619–629` | Pause/resume WebGL rendering when `#tl-hero` leaves viewport (after scene init — **not** script lazy-load). |
| `home-loader.js:37–54` | Uses **`MutationObserver`** on `data-scene`, not IO. |
| `public/js/filament/public/policies.js:37–59` | TOC scroll-spy for policy sections. |
| `resources/views/filament/physio/pages/analysis.blade.php:858+` | Chart visibility before animating ApexCharts. |

### `requestIdleCallback`

| Location | Purpose |
|---|---|
| `home-workspace.js:937–938` | Defer `boot()` after first paint (`timeout: 700`). |
| `analysis.blade.php:493–494` | Shared idle helper for chart work (`timeout: 500`). |

### Other deferral patterns in the project

| Pattern | Example |
|---|---|
| `defer` on classic script | `resources/views/public/contact.blade.php` — `contact.js` |
| `async defer` third-party | Turnstile widget |
| `type="module"` (implicit defer) | `home-workspace-post.js` |
| Dynamic `import()` | Post-processing modules in `home-workspace-post.js` |
| `loading="lazy"` on images | Filament panel avatars, exercise galleries |
| Livewire lazy placeholders | `config/livewire.php` — not used on public home |

**Consistency takeaway:** The homepage already uses save-data gating + idle-deferred init + IO for render throttling. A script deferral bootstrap should reuse **`saveData`** (and likely **`prefers-reduced-motion` / WebGL checks already in `resolveQualityTier`**) rather than inventing a new connection threshold unless Phase 2 explicitly adds `effectiveType`.

---

## 5. Locked scene boundary (explicit)

Prior audits (`home-part2-luxury-recon.md`) mark these as **locked — zero diffs to scene logic**:

### Locked files (do not modify content)

| File | Why locked |
|---|---|
| `public/js/vendor/three/0.158.0/three.min.js` | Pinned vendor |
| `public/js/vendor/gsap/3.12.5/gsap.min.js` | Pinned vendor |
| `public/js/vendor/gsap/3.12.5/ScrollTrigger.min.js` | Pinned vendor |
| `public/js/filament/public/home-workspace-config.js` | Scene configuration (cameras, phases, geometry tiers) |
| `public/js/filament/public/home-workspace-scene.js` | Three.js geometry, materials, rendering pipeline |
| `public/js/filament/public/home-workspace.js` | GSAP/ScrollTrigger timelines, `init()`, scene lifecycle |

### Ambiguity to flag for approval

`home-workspace.js` mixes **locked animation/scene code** with **boot scheduling** (`scheduleBoot`, `requestIdleCallback`, `window.__TheraLinkWorkspaceHomepage` registry) in one file. The task constraint (“loading mechanism only”) implies:

- **Preferred:** leave `home-workspace.js` bytes untouched; change only *when* it is injected.
- **Risky / likely out of scope:** extracting boot scheduling into a new file would require editing the locked file or duplicating its IIFE entrypoint.

Also ambiguous:

| File | Boundary |
|---|---|
| `public/js/vendor/three/0.158.0/three-shim.js` | Infrastructure bridge for import map — not scene art, but vendor-pinned. |
| `public/js/filament/public/home-workspace-post.js` | Post-processing loader wrapper — already deferred; touches scene output quality, not geometry/timelines. |
| `public/js/filament/public/home-reveal.js` | Separate GSAP consumer for below-hero content — not hero scene, but depends on GSAP globals loaded for the hero. |

### Safe to modify for this task (loading/bootstrap layer only)

| File | Expected change class |
|---|---|
| `resources/views/public/home.blade.php` | Remove eager scene `<script>` tags; add poster markup; add bootstrap tag |
| **New** bootstrap loader script (e.g. `home-hero-bootstrap.js`) | Trigger + dynamic injection |
| `public/js/filament/public/home-loader.js` | Possibly dismiss loader on static/poster path without waiting for WebGL |
| `public/css/filament/public/home.css` | Poster image sizing / transition to canvas (no Tailwind — raw CSS only) |
| **New** poster image asset (if generated) | Static first-paint frame |

CSP note for Phase 2: scripts from `'self'` are allowed without nonce (`ApplyContentSecurityPolicy.php:89–104`). Dynamically inserted same-origin `<script src>` tags should be compatible; inline bootstrap would need `nonce="{{ $cspNonce }}"` like existing import map/module tags.

---

## 6. Recon gaps / open questions for Phase 2 approval

1. **Poster source:** No existing raster frame. Phase 2 must decide: export a frame from the locked scene offline, reuse the CSS fallback room as “poster” (no new asset), or generate a WebP screenshot — task asked to note if generation is needed (**answer: generation or reuse decision required**).
2. **Loader vs poster:** Today the opaque loader hides the hero until `data-scene` lands. Deferring scripts may require loader behavior changes so users see poster + copy before 914 KB downloads — coordinate `home-loader.js` with bootstrap.
3. **`home-reveal.js` coupling:** It silently bails if GSAP is missing. If GSAP moves into the deferred hero bundle, below-hero scroll reveals also defer (probably acceptable).
4. **Post-processing path:** Already async for desktop; bootstrap must still inject import map + `three.min.js` before `home-workspace-post.js` module graph runs, or delay that module until hero bootstrap completes.
5. **Measurement baseline:** Phase 4 should capture before/after on `/home` specifically (not `/` redirect).

---

## 7. Phase 1 gate — STOP

Recon complete. **Do not proceed to Phase 2 (implementation plan) until findings above are explicitly approved.**
