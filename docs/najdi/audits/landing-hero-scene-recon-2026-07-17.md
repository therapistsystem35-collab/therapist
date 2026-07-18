# Landing Hero Scene — Phase 1 Recon Report

Date: July 17, 2026
Task: `docs/najdi/audits/landing-hero-scene-cursor-prompt.md`
Status: **Phase 1 complete — STOP GATE. No project file was edited.** (This report and the saved task prompt are the only new files.)

> Note: the earlier `docs/homepage-clinic-recon-report-2026-07-17.md` is **stale** — it describes `home-clinic-*.js` modules that no longer exist. The current implementation is the `home-workspace-*` generation (files timestamped today 13:40–13:59).

---

## 1. Files composing the landing hero

| File | Size | Role |
|---|---|---|
| `resources/views/public/home.blade.php` | 15 KB | Full page markup: nav, hero (canvas + copy card + HUD + CSS fallback room), features/pricing/about sections, script tags |
| `public/css/filament/public/home.css` | 28 KB | All page styling. Convention: `tl-` class prefix, raw `@media` blocks (1160 / 1023 / 767 px), CSS custom props in `:root`, **no Tailwind anywhere** |
| `public/js/filament/public/home-workspace-config.js` | 4 KB | Per-breakpoint config: camera keyframes for 6 chapters × 3 breakpoints, DPR caps (1.5 / 1.35 / 1.2), FOV, scroll length, phase bands, scene palette |
| `public/js/filament/public/home-workspace-scene.js` | 46 KB | `window.TheraLinkWorkspace.createSceneRuntime()` — fully **procedural** Three.js scene (primitives + runtime canvas textures). No GLB/GLTF, no texture files on disk |
| `public/js/filament/public/home-workspace.js` | 19 KB | Orchestrator: reduced-motion/WebGL gates, GSAP pinned timeline, phase→copy-card swaps, skip intro, phase-dot nav, IntersectionObserver render pause, resize band rebuild |
| `public/js/vendor/three/0.158.0/three.min.js` | 652 KB | three r158, legacy UMD build (emits deprecation warning in console) |
| `public/js/vendor/gsap/3.12.5/gsap.min.js` + `ScrollTrigger.min.js` | 72 + 43 KB | GSAP 3.12.5 |

Routing: `/` redirects to `/login` (auth-first rule in `routes/web.php:17`). The public page lives at **`/home`** via a Filament panel: `app/Providers/Filament/PublicPanelProvider.php` (`->path('home')`, CSP middleware attached) + `app/Filament/Public/Pages/Home.php` which registers `Route::view('/', 'public.home')` inside the panel. `bootstrap/providers.php` has one added line registering the provider (pre-existing uncommitted work, not mine).

Fonts: body = Inter served locally (`fonts/filament/filament/inter/index.css`). Display serif = **system font stack** (`"Iowan Old Style", "Palatino Linotype", "URW Palladio L", serif`) — there is **no display webfont file**, so nothing to preload; rendered face varies by OS (metric variance risk, minor since it never swaps).

CSP: nonce-based `script-src` with `'self'` — same-origin script files are fine; any future inline `<script>` needs the nonce.

## 2. Scroll choreography (current)

Six chapters driven by one pinned, scrubbed GSAP timeline (`scrub: 0.68`, `pin: true`, length `+=560%` desktop / `+=500%` tablet / `+=430%` mobile):

| # | Phase key | Band | Copy heading | Camera |
|---|---|---|---|---|
| 1 | `enter` | 0–0.18 | "A better space for care." (h1, CTA + Skip) | wide → wall dolly |
| 2 | `wall` | 0.18–0.38 | "Connect, organize, support." | faces wall panels; panels 1–3 fade/slide in |
| 3 | `workspace` | 0.38–0.6 | "Everything your practice needs, in one connected space." | dolly to monitor; `monitorPower` → 1 |
| 4 | `contact` | 0.6–0.8 | "Contact your therapist." | trucks to the two chairs; chair accents on |
| 5 | `connection` | 0.8–0.92 | "Care works better when it stays connected." | mid pull-back; `connectionProgress` → 1 (blue-green path + pulse) |
| 6 | `final` | 0.92–1 | "Where care finds connection." (CTAs return) | full pull-back to settled wide |

- Camera keyframes are per-breakpoint fixed positions in the config; tweens are **linear** (`ease: 'none'`) — all smoothing comes from the scrub value. No per-chapter easing, no overshoot, no light-temperature animation.
- Copy card: one card re-used; GSAP fade-out (0.16 s) → text swap → fade-in (0.2 s) on phase change. Position via `data-position` attribute → CSS `left/top/bottom` jumps (not animated).
- **Skip intro**: `scrollIntoView(#main-content)` — it jumps *past* the hero to the features section. It does **not** land on the settled final composition (task §1 requires parity with the reduced-motion frame).
- **Reduced motion / no WebGL** (verified in browser with `reducedMotion: 'reduce'`): body gets `tl-static`, hero `data-scene="static"`, phase forced to `final`, canvas hidden; a pure-CSS "fallback room" illustration shows instead. Works, but the fallback is a flat CSS diagram — *not* the same settled composition as the 3D frame.
- Phase-dot nav (Enter/Wall/…/TheraLink) scrolls to each chapter's start; works.

## 3. Lighting, materials, tone mapping, post

- **Lights**: HemisphereLight (1.0) + one DirectionalLight "sun" (0.92, PCFSoft 1024² shadow map, desktop only — `shadowMap.enabled = !isMobile`) + three accent PointLights (blue patient / green therapist / blue monitor, base 0.08 intensity, animated up per chapter) + warm lamp PointLight (0.72).
- **Materials**: default `MeshStandardMaterial` roughness 0.78 / metalness 0.08; `MeshPhysicalMaterial` for glass; `MeshBasicMaterial` for glows/ribbon; all wall-panel/monitor/certificate graphics are runtime `CanvasTexture`s.
- **Shadows**: real shadow map (desktop) **plus** fake radial-gradient blob decals under furniture. No AO, no baked lightmap, no contact-shadow solution beyond the blobs.
- **Tone mapping**: `ACESFilmicToneMapping`, exposure 0.94 (mobile) / 0.98; sRGB output; scene fog to ivory.
- **Post-processing: none.** No EffectComposer, no bloom, no vignette, no DOF.
- **Render loop**: continuous rAF while the hero is on-screen; paused by IntersectionObserver, `visibilitychange`, and `pagehide`. It is *not* demand-driven — it renders every frame even when nothing changes (idle drift animations run constantly).
- Renderer: `antialias: !isMobile`, `setPixelRatio(min(dpr, cap))` with caps 1.5 / 1.35 / 1.2.

## 4. The two visible bugs — root cause verified in a real browser

Verified with headless Chromium against `http://localhost:8080/home` at 375 / 768 / 1440 px (screenshots in the session scratchpad).

**Shared root cause:** `.tl-copy-card` has `max-height: calc(100svh - safe-top - 188px)` and `overflow: auto` (`home.css:580,591`). Whenever chapter content is taller than that max-height, the card becomes an internal scroll box that slices its own content at both edges.

**(a) "Everything your practice needs…" heading overflow (workspace chapter).**
`\.tl-copy-card h1` is `clamp(3rem, 5vw, 4.7rem)` **with `max-width: 10ch`** (`home.css:615-618`). At 1440 px that renders the 8-word heading as a ~7-line tower at 72 px/line. Measured on the live page at 1440×900: card `scrollHeight` 778 px vs visible 588 px → the support paragraph is sliced mid-line at the card's bottom edge (screenshot captured). The `10ch` cap is the aggravator; the max-height+auto combination is the mechanism. On mobile 375×812, 4 of 6 chapters overflow (scrollHeight up to 570 px vs 476 px visible) — on `final`, the Sign in / Skip intro buttons are cut off.

**(b) "CHAPTER N" eyebrow sliced at card top.**
Same mechanism from the other edge: once the card content overflows, reading the hidden text requires scrolling *inside* the card; any inner `scrollTop > 0` pushes the `.tl-kicker` eyebrow above the clip edge and it renders sliced (reproduced and screenshotted: `scrollTop = 40` on the workspace chapter → eyebrow fully gone, heading sliced at top). At rest the kicker sits 21 px inside the card at all three breakpoints — the slice appears only after inner scroll, which the overflow forces the user into.

Fix direction (Phase 7): remove the `10ch` trap, size the heading with tighter `clamp()` bounds, and make the card size to content (no internal scrolling) with overflow allowed to be `visible`/`clip`-free at every breakpoint.

## 5. Dependencies & asset pipeline

- three **0.158.0** (legacy UMD script — the build itself logs "deprecated with r150+, will be removed with r160"), gsap **3.12.5**, ScrollTrigger **3.12.5**. No smooth-scroll library present. No bundler touches these files — they're static files under `public/`, loaded as synchronous `<script>` tags at the end of `<body>` (not `defer`, not code-split).
- **No GLB and no image textures exist** — the scene is 100 % procedural, so Draco/meshopt/KTX2 are moot in the current build.
- Measured page weight (headless Chromium, desktop): **10 requests, ~874 KB transferred**. `three.min.js` transfers at ~652 KB — i.e. **served uncompressed** (transfer ≈ decoded size for every asset; nginx is not gzip/brotli-compressing these static files). This is the single biggest page-weight lever available.

## 6. Performance & accessibility snapshot (measured, local)

| Budget item (task §1) | Current state |
|---|---|
| LCP element = headline | ✅ `H1#tl-hero-heading` is the final LCP entry (~1.4 s local, desktop) |
| CLS ≈ 0 | ✅ measured 0.0000 (canvas is `position:absolute; inset:0` — reserved) |
| DPR capped | ✅ 1.5 / 1.35 / 1.2 |
| Render pause off-screen | ✅ IntersectionObserver + visibility/pagehide (but loop is constant-fps while visible, not on-demand) |
| three/gsap deferred / code-split | ❌ synchronous end-of-body scripts; Three scene builds during script execution |
| GLB/textures compressed | n/a (procedural) — but **assets ship uncompressed over the wire** |
| Reduced motion → settled static frame | ⚠️ works, but shows a CSS diagram, not the settled 3D composition |
| Skip intro → same settled frame | ❌ jumps past the hero to `#main-content` |
| Mobile downgrade path | ❌ none — live WebGL always runs when capable (mitigations: no AA, no shadows, DPR 1.2) |

Console: clean apart from the three.js deprecation warning and SwiftShader ReadPixels warnings (headless artifact).

## 7. Test baseline (Docker, two consecutive full runs)

Both runs inside `myproject-app-1` via `php artisan test`:

| Run | Passed | Skipped | Failed | Assertions | Duration |
|---|---|---|---|---|---|
| 1 | 1955 | 3 | 3 | 11213 | 184.35 s |
| 2 | 1955 | 3 | 3 | 11213 | 199.11 s |

Identical counts — baseline confirmed (a third confirming run also returned 1955 / 3 / 3). The 3 failures, all `Livewire MethodNotFoundException: applyExportScope`:

1. `tests/Feature/Filament/Physio/AnalysisInactivePatientsTest.php` → "it exports inactive patients with the expected headings and full ro…"
2. `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php:73` → "it still allows export form r…"
3. `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest.php:87` → "it applies export scope flags…"

Backend export-scope tests, entirely unrelated to the homepage — pre-existing on `dev` before any work of mine.

## 8. Proposed file-by-file change plan (Phases 2–10)

| File | Phases | Planned changes |
|---|---|---|
| `home-workspace-config.js` | 2–5, 9 | Exact §1 brand palette tokens; new camera keyframes for the plinth-anchored choreography; quality-tier flag for the mobile downgrade path |
| `home-workspace-scene.js` | 2–5 | Scene recomposition: treatment plinth as hero object, two chairs staged facing, 1–2 rehab cues, framed Connect/Organize/Support panels; warm-ivory retone + navy darks; matte materials; emissive care-path; key/fill/rim lighting; baked AO/contact shading (procedural lightmap textures at init); optional composer (bloom-on-care-path, vignette, DOF) |
| `home-workspace.js` | 5, 6, 9 | Eased chapter transitions (`power3.inOut`), staggered rates, glow travel, light-temperature per chapter; skip-intro → settled final frame; init after first paint; mobile downgrade gate |
| `home.blade.php` | 7–9 | `defer` on scripts; static poster for first paint; CTA copy per Phase 8 decision |
| `home.css` | 7, 9 | Card overflow/eyebrow fixes (drop `10ch`, tighter clamps, content-sized card); premium card treatment; static-fallback parity with the settled composition |

**Not touched:** anything backend, routes, Livewire, migrations. The `bootstrap/providers.php` diff pre-exists this task.

## 9. Dependency / approval requests (waiting at the gate)

1. **Post-processing passes (Phase 4):** three r158's `EffectComposer` / `RenderPass` / `UnrealBloomPass` / `ShaderPass` are separate example files, not in `three.min.js`. Request: vendor them as static files under `public/js/vendor/three/0.158.0/` (~40 KB total). No npm dependency.
2. **Smooth scroll (Phase 5):** no lib exists. Options: (a) add **Lenis** (~10 KB, vendored the same way), or (b) no new dependency — raise ScrollTrigger `scrub` + add internal camera damping (lerp) for weight. I recommend (b) first; escalate to Lenis only if the feel isn't there.
3. **Wire compression (Phase 9):** biggest page-weight win is serving the JS gzip/brotli-compressed (652 KB → ~160 KB for three alone). That means either an nginx config change or committing pre-compressed variants — both are adjacent to "frontend-only", so flagging for explicit approval.
4. **QA tooling disclosure:** browser verification ran with headless Chromium via Playwright on the host (the app container has no node/browser). No project build/artisan/npm command ran on the host; all artisan/test commands ran inside Docker.

## 10. Scope-violation flags

None. No project file was modified. New files created: the saved task prompt (as its header instructs) and this report.
