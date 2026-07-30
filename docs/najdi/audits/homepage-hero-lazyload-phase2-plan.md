# Homepage Hero 3D Lazy-Load — Phase 2 Implementation Plan

Date: 2026-07-23  
Prerequisite: [homepage-hero-lazyload-recon.md](./homepage-hero-lazyload-recon.md) (Phase 1) + user steer approved.

**Gate:** Do not proceed to Phase 3 (implementation) until this plan is explicitly approved.

---

## Decisions locked by approval steer

| Topic | Decision |
|---|---|
| Poster source | **Reuse `.tl-fallback-room` CSS illustration** — no new raster asset, no scene export |
| Loader | **Must not block first paint** — fallback room + copy paint immediately; loader only during brief WebGL handoff after injection starts |
| Injection order | **Hard sequential chain** — each script waits on previous `load` event; `home-workspace.js` absolutely last among scene deps |
| `home-reveal.js` | **Defers with GSAP** — no special-case split |
| Connection gating | **`saveData` only** (plus existing reduced-motion / WebGL checks mirrored in bootstrap) — no `effectiveType` |
| CSP | **Confirm before Phase 3** — see §6 |

---

## 1. First-paint / poster approach

### No new asset

The “poster” is the existing DOM/CSS stack already in `home.blade.php`:

- `.tl-hero__fallback` → `.tl-fallback-room` (pure CSS illustration)
- `.tl-copy-card` with H1, support copy, CTAs
- Canvas at `opacity: 0` until `data-scene="ready"` (unchanged rule in `home.css:496–507`)
- Fallback fade to `opacity: 0.08` on ready (unchanged `home.css:531–534`)

**Phase 3 CSS work is loader-state only**, not new poster markup or dimensions. The fallback room already occupies the hero stage and is proven not to CLS when canvas takes over.

### Initial hero state (deferred 3D path)

Keep `data-scene="loading"` on first paint so existing canvas/fallback CSS applies. The fallback room is visible under `loading` (only the opaque loader currently hides it — that changes in §3).

Users on the permanent static path (save-data, reduced motion, no WebGL) never enter injection; bootstrap sets static attrs directly (§4) and the fallback room remains the hero surface indefinitely.

---

## 2. Trigger mechanism — recommendation

### Recommended: double-`requestAnimationFrame` → `requestIdleCallback` (with timeout fallback)

**Not recommended as primary trigger: `IntersectionObserver` on `#tl-hero`.**

Reasoning:

| Mechanism | Fit for `/home` |
|---|---|
| **IntersectionObserver** | Hero is above the fold on every normal visit. IO with `threshold: 0` fires on the first frame after observation starts — it does **not** meaningfully defer past first paint on the homepage. IO is useful for pausing WebGL *after* init (already in locked `home-workspace.js`), not for delaying an above-fold hero’s script download. |
| **`requestIdleCallback`** | Defers the ~914 KB injection until after the browser completes first paint and has idle budget — matches the task goal and mirrors the existing scene boot pattern (`home-workspace.js:932–938`, timeout 700 ms). Bootstrap can use a slightly longer timeout (e.g. **1500 ms**) since injection is heavier than init alone. |
| **Double `requestAnimationFrame`** | Ensures at least one composited frame (fallback room + copy) hits the screen before any script injection begins — cheap, reliable first-paint gate without waiting for full idle. |

### Proposed trigger sequence (capable path only)

```
DOM parsed
  → bootstrap runs (defer script)
  → capability check (§4) — if static, STOP permanently
  → double rAF
  → requestIdleCallback(startInjection, { timeout: 1500 })
       └─ on timeout fallback: startInjection() anyway (same as locked scene boot)
  → startInjection(): show WebGL handoff loader (§3) → sequential script chain (§5)
```

**No IntersectionObserver in the bootstrap trigger.** Optional future enhancement (out of scope): cancel pending idle callback if user navigates away before it fires — not needed for `/home` first visit.

### Relationship to locked `scheduleBoot()`

After injection, locked `home-workspace.js` still runs its own `scheduleBoot()` → rAF → idle (700 ms) before WebGL init. That is acceptable stacking: outer bootstrap idle defers **download/parse**; inner idle defers **GPU init** — two different costs, both intentional.

---

## 3. Loader behavior change (`home-loader.js` + CSS)

### Problem today

`.tl-home-loader` is `position: fixed; inset: 0; z-index: 1000` with an **opaque** background (`home.css:859–868`). It is visible from first paint and hides the fallback room + copy until `data-scene` is `ready` or `static`, with an **8 s failsafe** (`home-loader.js:47`).

That blocks the exact first paint this task targets.

### Target paint order

```
1. CSS shell + nav + fallback room + copy card     ← immediate first paint (no loader)
2. [idle trigger fires on capable path]
3. Loader shown (WebGL handoff only)               ← brief overlay during download + init
4. Script chain completes → home-workspace boot → data-scene="ready"|"static"
5. Loader dismissed                                ← canvas fade-in / fallback fade already wired
```

### CSS changes (`public/css/filament/public/home.css`)

Add a default **dormant** loader state:

```css
.tl-home-loader {
    /* existing positioning … */
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
}

.tl-home-loader.is-handoff {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}
```

Keep `.is-dismissing` transition for fade-out. **Do not remove** reduced-motion loader rules (existing block ~2076+); extend them to cover `.is-handoff` if needed.

Optional refinement (Phase 3 decision): handoff loader uses a **semi-transparent or minimal** overlay (logo only, no full opaque `#EBF5EE`) so copy remains faintly visible during WebGL boot. Default proposal: **keep opaque handoff** but **only after injection starts** — still a huge UX win vs today because first paint is unblocked for hundreds of ms / seconds of download.

### JS changes (`public/js/filament/public/home-loader.js`)

Refactor to a small **imperative API** coordinated with bootstrap:

| Export | Behavior |
|---|---|
| `window.TheraLinkHomeLoader.showHandoff()` | Adds `.is-handoff` — called by bootstrap immediately before first scene script append |
| `window.TheraLinkHomeLoader.dismiss()` | Existing dismiss logic (transition + remove) — called on `data-scene` → `ready` \| `static` |

**Remove** the unconditional 8 s failsafe on page load. Replace with:

- **Handoff failsafe only:** if loader is in `.is-handoff` and `data-scene` is still `loading` after **6 s** (aligned with locked scene’s 5 s init timeout + margin), force dismiss and leave fallback room visible. Bootstrap should also force static attrs if scripts fail to load (`error` on chain).
- **Static path:** loader never shown; bootstrap sets `data-scene="static"` → if observer wired, dismiss is no-op (loader never visible).

**MutationObserver** on `data-scene` stays — dismiss handoff loader when scene lands.

### Bootstrap ↔ loader contract

```javascript
// capable path, inside startInjection():
window.TheraLinkHomeLoader.showHandoff();
runSequentialChain()
  .catch(function () { applyStaticPosterMode('script-load-failure'); })
  .finally(function () {
    // dismiss handled by MutationObserver when data-scene lands;
    // catch path sets static immediately
  });
```

### `home.blade.php` loader markup

Keep existing loader DOM (lines 18–32) for the handoff animation asset — no structural change required. First paint change is **CSS default hidden**, not removing the node.

---

## 4. Connection / capability gating (permanent static path)

Bootstrap runs **before** any scene script injection. Mirror locked `resolveQualityTier()` checks (`home-workspace.js:77–96`) in the bootstrap layer only:

| Check | Action |
|---|---|
| `prefers-reduced-motion: reduce` | Permanent static — no injection, no retry |
| `navigator.connection.saveData` | Permanent static — no injection, no retry |
| WebGL probe (same logic as locked `hasWebGL()`) | Permanent static — no injection, no retry |

**Not in scope:** `effectiveType`, `downlink`.

### `applyStaticPosterMode(reason)` (bootstrap helper)

Sets DOM attrs/classes that CSS already understands — **without** loading locked files:

```javascript
document.body.classList.add('tl-static');
hero.dataset.scene = 'static';
hero.dataset.phase = 'enter';
hero.dataset.qualityTier = 'static';
hero.dataset.staticReason = reason;
hero.dataset.rendering = 'false';
canvas.dataset.qualityTier = 'static';
// remove --tl-cinematic-track-height if set
```

Show `.tl-webgl-note` via existing `body.tl-static` CSS. Loader never enters handoff. This matches locked `setStaticMode()` side effects at the DOM/CSS layer without calling into locked code.

**No retry loop** on slow connections — if we later add connection checks, a failed/skip decision remains permanent for the session.

---

## 5. Script injection — hard sequential chain

### Removed from eager HTML (`home.blade.php`)

These **must not** appear as static `<script src>` tags after Phase 3:

1. `js/vendor/three/0.158.0/three.min.js`
2. Inline import map block
3. `js/filament/public/home-workspace-post.js` (module)
4. `js/vendor/gsap/3.12.5/gsap.min.js`
5. `js/vendor/gsap/3.12.5/ScrollTrigger.min.js`
6. `js/filament/public/home-workspace-config.js`
7. `js/filament/public/home-workspace-scene.js`
8. `js/filament/public/home-workspace.js`
9. `js/filament/public/home-reveal.js`

### Remains eager (defer, small, no scene deps)

```html
<script defer nonce="{{ $cspNonce }}" src="{{ asset('js/filament/public/home-hero-bootstrap.js') }}"></script>
<script defer src="{{ asset('js/filament/public/home-loader.js') }}"></script>
<script defer src="{{ asset('js/filament/public/home-plans.js') }}"></script>
<script defer src="{{ asset('js/filament/public/home-interactions.js') }}"></script>
```

Using `defer` lets the HTML/CSS paint complete before bootstrap executes (~14 KB total vs ~929 KB today).

### Exact injection order (mandatory, serial)

Each step awaits the previous **`load`** event (or synchronous completion for import map). **Zero parallel `appendChild`.**

| Step | Asset | Notes |
|---:|---|---|
| 1 | `three.min.js` | Sets `window.THREE` |
| 2 | Inline `importmap` | **Must precede any module script.** Nonce required (§6). Maps `"three"` → `three-shim.js` URL (unchanged JSON from blade today). |
| 3 | `gsap.min.js` | Sets `window.gsap` |
| 4 | `ScrollTrigger.min.js` | Sets `window.ScrollTrigger` |
| 5 | `home-workspace-config.js` | Sets `TheraLinkWorkspace.createHomepageConfig` |
| 6 | `home-workspace-scene.js` | Sets `TheraLinkWorkspace.createSceneRuntime` |
| 7 | **`home-workspace.js`** | **LAST** — reads `dependenciesReady` at parse time; calls `scheduleBoot()` |
| 8 | `home-workspace-post.js` | `type="module"` — requires steps 1–2 complete |
| 9 | `home-reveal.js` | Requires steps 3–4; defers with hero GSAP (approved) |

### Reference implementation shape (bootstrap)

```javascript
function loadClassicScript(src) {
    return new Promise(function (resolve, reject) {
        var script = document.createElement('script');
        script.src = src;
        script.onload = function () { resolve(); };
        script.onerror = function () { reject(new Error('script load failed: ' + src)); };
        document.body.appendChild(script);
    });
}

function injectImportMap(threeShimUrl, nonce) {
    var script = document.createElement('script');
    script.type = 'importmap';
    script.nonce = nonce;
    script.textContent = JSON.stringify({
        imports: { three: threeShimUrl }
    });
    document.body.appendChild(script);
    return Promise.resolve();
}

function loadModuleScript(src, nonce) {
    return new Promise(function (resolve, reject) {
        var script = document.createElement('script');
        script.type = 'module';
        script.src = src;
        if (nonce) script.nonce = nonce;
        script.onload = function () { resolve(); };
        script.onerror = function () { reject(new Error('module load failed: ' + src)); };
        document.body.appendChild(script);
    });
}

async function runSequentialChain(urls, nonce) {
    await loadClassicScript(urls.three);
    await injectImportMap(urls.threeShim, nonce);
    await loadClassicScript(urls.gsap);
    await loadClassicScript(urls.scrollTrigger);
    await loadClassicScript(urls.config);
    await loadClassicScript(urls.scene);
    await loadClassicScript(urls.workspace); // MUST remain last before modules
    await loadModuleScript(urls.post, nonce);
    await loadClassicScript(urls.reveal);
}
```

### Failure handling

Any `onerror` in the chain:

1. Abort remaining steps (do not append further scripts).
2. Call `applyStaticPosterMode('script-load-failure')`.
3. Dismiss handoff loader if shown.
4. **Do not retry** — permanent fallback room for the session.

### `dependenciesReady` guardrail

If step 7 ever runs before steps 1–6 complete, `dependenciesReady` is permanently `false` and users get silent `dependencies-unavailable` static mode. Phase 3 implementation must treat the promise chain as **non-negotiable** — no refactoring to parallel loads, no bundling step 1–6 without preserving execution order.

---

## 6. CSP — explicit pre-implementation confirmation

**Status: confirmed against `ApplyContentSecurityPolicy.php` (read 2026-07-23). Re-verify file unchanged at Phase 3 start.**

Current policy (`script-src`):

```89:104:app/Http/Middleware/ApplyContentSecurityPolicy.php
    private function scriptSrc(string $nonce): string
    {
        $sources = [
            "'self'",
            "'nonce-{$nonce}'",
            // ...
        ];
        return 'script-src '.implode(' ', $sources);
    }
```

| Script type | CSP requirement | Plan |
|---|---|---|
| Bootstrap file `<script defer nonce="…" src="…/home-hero-bootstrap.js">` | `'self'` + matching nonce on tag | Add nonce on bootstrap tag (same as import map today) |
| Dynamically inserted `<script src="/js/vendor/…">` | `'self'` — **no nonce required** | Allowed |
| Dynamically inserted inline `type="importmap"` | Requires `'nonce-…'` | Set `script.nonce` from bootstrap’s nonce (`document.currentScript.nonce` or blade-injected `window.__theralinkHome = { nonce, urls }`) |
| Dynamically inserted `type="module"` | `'self'` | Allowed; add nonce for consistency with current blade module tag |

**Public home does not include `csp-bootstrap.blade.php` meta** — bootstrap must capture nonce from its own `<script nonce="…">` attribute (already available via `$cspNonce` in the view).

**Phase 3 checklist item:** run `tests/Feature/Security/ContentSecurityPolicyTest.php` and manual `/home` load with CSP enforced (`csp.report_only = false` in local if needed) to confirm zero console violations from dynamic injection.

---

## 7. Layout shift (CLS)

No new poster element → **no new CLS risk.**

Existing transitions:

- Canvas: `opacity 0 → 1` on `data-scene="ready"`
- Fallback: full opacity → `0.08` on ready
- Copy card: unchanged during handoff

Handoff loader is `position: fixed` — does not shift layout. Verify in Phase 4 that Lighthouse CLS does not regress vs baseline.

---

## 8. Files touched in Phase 3 (complete list)

### New

| File | Purpose |
|---|---|
| `public/js/filament/public/home-hero-bootstrap.js` | Capability gate, idle trigger, sequential injection, static fallback helper |

### Modified (bootstrap layer only)

| File | Change |
|---|---|
| `resources/views/public/home.blade.php` | Remove eager scene/vendor scripts; add defer bootstrap + pass URLs/nonce via small inline config or data attributes |
| `public/js/filament/public/home-loader.js` | Dormant-by-default; handoff show/dismiss API; handoff-only failsafe |
| `public/css/filament/public/home.css` | Loader default hidden; `.is-handoff` visible state |

### Explicitly NOT modified (locked / unchanged content)

| File |
|---|
| `public/js/vendor/three/0.158.0/three.min.js` |
| `public/js/vendor/three/0.158.0/three-shim.js` |
| `public/js/vendor/gsap/3.12.5/gsap.min.js` |
| `public/js/vendor/gsap/3.12.5/ScrollTrigger.min.js` |
| `public/js/filament/public/home-workspace-config.js` |
| `public/js/filament/public/home-workspace-scene.js` |
| `public/js/filament/public/home-workspace.js` |
| `public/js/filament/public/home-workspace-post.js` |
| `public/js/filament/public/home-reveal.js` |
| `public/js/filament/public/home-plans.js` |
| `public/js/filament/public/home-interactions.js` |

---

## 9. Phase 4 verification preview (for awareness)

Not executed in Phase 2. Phase 4 will measure on `/home`:

| Metric | Expectation |
|---|---|
| Initial JS payload (before idle trigger) | ~14 KB defer scripts vs ~929 KB today |
| First paint | Fallback room + copy visible without loader |
| LCP element | Likely H1 or fallback illustration (not loader logo) |
| Tests | Exact pass/skip/fail counts, two consecutive clean Docker PHP 8.4 runs |

---

## 10. Phase 2 gate — STOP

Plan complete per approved steer:

- ✅ No new poster — `.tl-fallback-room` is the poster  
- ✅ Loader rework — first paint unblocked; handoff only during WebGL boot  
- ✅ Hard sequential injection chain with `home-workspace.js` last  
- ✅ `home-reveal.js` defers with GSAP  
- ✅ `saveData`-only gating  
- ✅ CSP confirmed against `ApplyContentSecurityPolicy.php`  

**Await explicit approval before Phase 3 implementation.**
