# Home Part 1 — Cinematic loader hardening: recon findings

Date: 2026-07-21 · Read-only phase. Scope: loader shell only (blade noscript, `home-loader.js`, home.css reduced-motion block). Scene/vendor files locked and untouched.

## 1. Loader markup (`resources/views/public/home.blade.php`)

- Loader is lines 18–32: `<div class="tl-home-loader" data-home-loader role="status" aria-label="Loading TheraLink">` containing two stacked logo `<img>`s (silhouette + color) inside `.tl-home-loader__logo-crop`.
- CSS (`home.css:812`): `position: fixed; inset: 0; z-index: 1000;` opaque `--tl-page-bg` background. `.is-dismissing` → `opacity: 0; visibility: hidden` with a 280 ms transition.
- **No `<noscript>` exists anywhere in this view** (grep confirmed).
- Nav partial pattern to mirror (`partials/public-nav.blade.php:48–69`): `<noscript><style nonce="{{ $cspNonce }}">…</style></noscript>` with a media query inside.

## 2. `home-loader.js` dismissal flow (read end-to-end, 50 lines)

- Grabs `#tl-hero` and `[data-home-loader]`; bails if either is missing.
- `sceneHasLanded()` ⇢ `hero.dataset.scene === 'ready' || 'static'`.
- If already landed at script-run time → immediate `dismissLoader()`. Otherwise a `MutationObserver` on `hero`'s `data-scene` attribute calls `dismissLoader()` when it lands.
- `dismissLoader()`: guarded by a `dismissed` boolean (**idempotent — safe to call twice**); disconnects the observer; adds `.is-dismissing`; removal happens on the loader's own `transitionend (opacity)` or a 500 ms `cleanupTimer` fallback, both funneling into `removeLoader()` which clears the timer, removes the listener, and `loader.remove()`.
- **Failsafe integration point**: register `failsafeTimer = setTimeout(dismissLoader, 8000)` right after the element checks; clear it as the first action inside `dismissLoader()`. No duplicate dismissal logic needed.

## 3. CSP nonce situation

- Live header on `/home`: `style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline' https://fonts.bunny.net` — inline `<style>` is currently allowed with or without a nonce (no style nonces in the policy, `'unsafe-inline'` present).
- `script-src` does use nonces; `home.blade.php` already uses `nonce="{{ $cspNonce }}"` on its importmap and module script (lines 388, 396), and the nav partial puts the nonce on its noscript `<style>` too.
- Conclusion: mirror the nav pattern exactly (`<style nonce="{{ $cspNonce }}">`) — valid today, and future-proof if style-src ever moves to nonces.

## 4. Reduced-motion / shimmer selector

- Shimmer: `home.css:852–855` — `.tl-home-loader__logo-img--color { clip-path: inset(0 100% 0 0); animation: tl-home-loader-reveal 2.2s ease-in-out infinite; }`; keyframes at 857.
- Target media block: `home.css:2068–2075` — `@media (prefers-reduced-motion: reduce) { … }` (last block in file). Rule will be added there; no new query block.
- ⚠️ **Spec nuance**: the color layer's *resting* state is `clip-path: inset(0 100% 0 0)` — fully clipped. `animation: none` alone leaves reduced-motion users staring at the black silhouette only. The rule should be `animation: none; clip-path: inset(0 0 0 0);` so they see the full-color logo statically. Flagging for approval since it adds one declaration beyond the spec's exact rule.

## 5. Failsafe ↔ late-scene interaction (risk check)

Safe in both orders:
- **Failsafe first, scene late**: `dismissLoader()` disconnects the observer and removes the loader node. When `home-workspace.js` later sets `data-scene="ready"` it writes to the *hero*, not the loader; canvas fade-in is pure CSS (`.tl-hero[data-scene="ready"] .tl-hero__canvas { opacity: 1 }`) and independent of the loader. No-op, no error.
- **Normal dismissal first, failsafe later**: even if the timeout weren't cleared, `dismissed` guard makes it a no-op. We clear it anyway per spec.
- `removeLoader()` is also reachable twice (transitionend + cleanupTimer) and already tolerates it; adding the failsafe changes nothing there.

## 6. ⚠️ Bigger no-JS finding: hiding the loader is necessary but NOT sufficient

The acceptance criterion is "with JS off the page must render the static CSS room + content immediately." Static mode is normally produced by JS (`setStaticMode()` adds `body.tl-static` + `data-scene="static"`). Without JS, neither happens, and the *cinematic-track* layout applies:

| Viewport | No-JS state with only the loader hidden |
|---|---|
| ≥1120px | ✅ Fine by default — base `.tl-hero` is `min-height: 100svh`, fallback room visible (`z-index: 0`, canvas sits at `opacity: 0`), copy card + CTAs visible |
| 768–1119px | ❌ `body:not(.tl-static) .tl-hero` (home.css:1948) → **520svh scroll track** with a sticky stage: ~5 screens of hero before content |
| ≤767px | ❌ plain `.tl-hero` at 1677 → **560svh track** + sticky stage (the `body.tl-static` overrides at 1820–1831 that would fix it never apply) |

So the noscript `<style>` must also neutralize the track: replicate the `body.tl-static` hero/stage values (hero `height/min-height` auto-ish + `overflow: clip`, stage `position: relative/static heights`) inside the two affected media ranges. Optionally also `display: block` the `.tl-webgl-note` ("Showing a stable therapist workspace…") since it accurately describes what a no-JS visitor sees — it's currently gated on `body.tl-static`.

Also verified: `.tl-cinematic-destinations` links are visually-hidden (sr-only) by default and duplicated in nav/footer, so no-JS users lose nothing there.

## 7. Proposed implementation shape (for approval)

1. **Blade**: one `<noscript><style nonce="{{ $cspNonce }}">` block placed right after the loader markup: hide `[data-home-loader]`, plus static-layout overrides for the 768–1119 and ≤767 media ranges (mirroring `body.tl-static` values), plus show `.tl-webgl-note`.
2. **home-loader.js**: `failsafeTimer = window.setTimeout(dismissLoader, 8000)` after element checks; `window.clearTimeout(failsafeTimer)` first thing in `dismissLoader()`. Nothing else changes.
3. **home.css**: inside the existing 2068 reduced-motion block add `.tl-home-loader__logo-img--color { animation: none; clip-path: inset(0 0 0 0); }`.

No locked file is touched by any of the three fixes.
