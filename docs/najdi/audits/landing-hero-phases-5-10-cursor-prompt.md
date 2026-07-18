# TheraLink — Landing Hero: Phases 5–10 (Claude Code Task)

> Continuation of `landing-hero-scene-cursor-prompt.md`. Phases 1–4 are complete and approved.
> Runs in the **main checkout on `dev`** — the same working tree the hero agent has used throughout. This is NOT a new parallel worktree, and it must NOT run at the same time as another agent editing the same files.

---

## 0. Where this picks up (carry-forward state — read first)

Phases 1–4 are done and signed off. Do not re-do them. The current, approved state:

- **Scene is 100% procedural** Three.js — **no GLB, no GLTF, no image textures on disk.** Anything in the original prompt about Draco/meshopt/KTX2 is **moot** and must be ignored.
- **Files in play (all previously touched by this agent):** `public/js/filament/public/home-workspace-config.js`, `public/js/filament/public/home-workspace-scene.js`, `public/js/filament/public/home-workspace.js`, `resources/views/public/home.blade.php`, `public/css/filament/public/home.css`. CSS convention: `tl-` prefix, raw `@media` at 1160/1023/767, no Tailwind.
- **Scene (Phase 2–3):** treatment plinth as hero object; two chairs staged near-profile as the care relationship; Connect/Organize/Support as matte framed panels (not glowing); warm-ivory greige shell on `#EBF5EE`; all darks unified on navy `#1F2A37`/`#0F172A`; matte-dominant materials, sheen only on monitor glass + care-path.
- **Care-path (Phase 3):** the single saturated jewel — `#207FBF → #0284C7`/`#0369A1` → `#4CAF93` CatmullRom ribbon tracing patient chair → workspace → therapist chair. Currently drawn as a `depthTest:false` holographic overlay (raised opacity ceiling). **This is a known caveat — see Phase 5 step 1.**
- **Tone (Phase 3):** hemisphere fill 0.64 / exposure 0.88 is a **working baseline**, expected to be re-derived by Phase 4's AO/lighting rig — treat exposure as adjustable, not locked.
- **Lighting/post (Phase 4):** key/fill/rim rig + screen-space AO (SAO/GTAO, **not** a baked lightmap — procedural scene has no UVs) + selective bloom on the care-path only + vignette, all gated to desktop/high tier, DOF first to cut if fps is tight. `EffectComposer` and passes vendored under `public/js/vendor/three/0.158.0/`. **three stays on r158 — do not upgrade.**
- **Six chapters** on one pinned, scrubbed GSAP timeline (`scrub: 0.68`), camera keyframes per-breakpoint in the config, tweens currently `ease:'none'`.
- **Known open items these phases must close:** skip-intro currently jumps *past* the hero (must land on the settled frame instead); reduced-motion currently shows a flat CSS diagram (must show the settled frame instead); the two card bugs (root cause proven — see Phase 7); scripts load synchronously (Phase 9 adds `defer`).

**Do NOT touch (other agents' territory):** any nginx config (Track A owns wire compression — do NOT add gzip/brotli here); any backend/Livewire/Physio export code or tests (Track B). This task is the five landing files above, nothing else.

**You do not commit, push, or branch. Git is Najdi's. Stop at every gate and report.**

---

## 1. Hard constraints (unchanged from the parent prompt)

- **Palette:** only `#207FBF`, `#0284C7`, `#0369A1`, `#4CAF93`, `#EBF5EE`, `#1F2A37`, `#0F172A`, `#6B7280`, `#FFFFFF`, `#E5E7EB`. No invented colors. 90/10 neutral-to-accent. Care-path is the only glow.
- **CSS:** `tl-` prefix, raw `@media`/`@container`, no Tailwind responsive utilities.
- **Docker only** for all `artisan`/`npm`/`node` commands.
- **CWV budgets stay acceptance criteria, not goals** (details corrected for the procedural scene in Phase 9).
- **No new dependency** without flagging at a gate.
- Verify **in a real browser**, not by code inspection. Two consecutive clean test runs for any baseline; exact counts, no rounding; recon baseline is **1955 passed / 3 skipped / 3 failed** (the 3 failures are Track B's, pre-existing, unrelated).

---

## 2. Phase 5 — Camera, scroll & depth (STOP GATE)

1. **Resolve the care-path depth caveat FIRST.** The path is currently `depthTest:false`. Before choreographing camera moves, confirm in a real browser at 1440 + mobile whether, as the camera dollies/trucks, the ribbon visibly floats **in front of** the plinth/desk it should sit behind, or crosses the copy card. If it does: switch to a **depth-tested route with a slightly raised path or `polygonOffset`**, not a global depth-off. If it reads correctly as a UI-layer motif from every camera position, keep it and say so. Do not build camera moves on top of an unverified path.
2. Choreograph the camera along the scroll via ScrollTrigger `scrub`: dolly toward the monitor at the workspace beat, truck to the two chairs at the contact beat, then **pull back to the settled wide composition** as the final reveal. End on the pull-back. In the wide shots the **plinth leads**; the monitor only takes over once the camera arrives at it — the two hero objects must not compete in the settled frame.
3. Depth/parallax from **real camera movement + the Phase 4 DOF** (desktop/high tier). Layered image planes only for **atmospheric haze / aerial perspective** (distant elements lighter, softer) — not faked parallax.
4. **Smooth-scroll: no new dependency.** Implement **camera damping** (lerp the camera toward the scrub target each frame) for weight. Note: damping means the loop keeps lerping until settled after scroll stops — that is expected, not a bug; do not "fix" it into jank. Escalate to **Lenis only if damping genuinely isn't enough**, and if you do, prove `#pricing` hash anchors and the phase-dot nav still jump correctly before proceeding.
5. Animate light **temperature** per chapter: warmer/softer on the human-connection beats, cooler/crisper on the workspace/system beats. Let the care-path glow **travel** along its length with scroll. Keep exposure from blowing out the warm shell re-established in Phase 3.

Acceptance: motion feels weighted and intentional; no jitter; the pull-back lands cleanly; the care-path never floats incorrectly over solid geometry.

**STOP.** Screen-record the full scroll at 1440 (and a mobile pass) and share. Wait for approval.

---

## 3. Phase 6 — Motion feel (STOP GATE)

- Replace linear tweens: `power3.inOut` on chapter transitions, a hair of overshoot on the final settle.
- **Stagger rates** across camera, care-path glow, and copy-card fades — they must not all move at the same speed.
- Keep it subtle; this is refinement of Phase 5, not new choreography.

**STOP.** Share the updated recording. Wait for approval.

---

## 4. Phase 7 — Text cards, typography & the two bugs (STOP GATE)

**Root cause is already proven (recon), so fix the mechanism, don't re-diagnose:** `.tl-copy-card` has `max-height` + `overflow:auto`, turning oversized chapters into an internal scroll box that slices content at both edges; `.tl-copy-card h1` has `max-width:10ch` + `clamp(3rem,5vw,4.7rem)`, which renders long headings as ~7-line towers. On mobile, 4 of 6 chapters overflow and the final chapter's buttons get cut off.

- **Fix the overflow:** remove the `10ch` cap, tighten the heading `clamp()` bounds, and make the card **size to its content** — no internal scroll box, `overflow` not `auto`. Verify specifically on the "Everything your practice needs, in one connected space" (workspace) chapter at 1440, and on all mobile chapters including `final` (buttons must not clip).
- **Fix the eyebrow clip:** it's the same mechanism from the top edge — once the card no longer internally scrolls, the `.tl-kicker` "CHAPTER N" eyebrow can't be pushed above a clip edge. Confirm it never slices at 375/768/1440.
- **Card treatment:** crisp edges + soft deep shadow + stronger backdrop blur so the card reads as a floating premium panel separated cleanly from the scene. Keep the blue→green left accent bar, tied visually to the care-path motif.
- **Typography note (corrected):** the display serif is a **system font stack** (`Iowan Old Style`/`Palatino`/serif) — there is **no webfont file**, so there is nothing to preload and no swap risk. Do not add a font preload; just tighten leading on the large headings. Metric variance across OSes is a known, minor, accepted risk.

Acceptance: zero clipping of heading, body, eyebrow, or buttons at 375/768/1440 across all six chapters; cards read crisp against the quiet scene.

**STOP.** Show every chapter's card at all three breakpoints. Wait for approval.

---

## 5. Phase 8 — Homepage clarity & CTA (STOP GATE)

- The first viewport must state what TheraLink is + who it's for + one clear action within ~2 seconds, before any scroll. Do not scroll-hijack the first screen.
- **CTA reality:** therapists cannot self-register (PRD §2), so "Get started" is a dead end. Propose "Book a demo" / "Request access" copy and **confirm the destination with Najdi** (there may be no such route yet — flag if so rather than linking to a 404). "Sign in" stays as the secondary nav action.

**STOP.** Propose CTA copy + destination. Wait for Najdi's decision before wiring it.

---

## 6. Phase 9 — Performance & accessibility hardening (STOP GATE)

Corrected for the procedural scene and the parallel Track A:

- **Init after first paint:** the `<h1>` is the LCP element (recon confirmed ✅) — keep it that way; ensure the Three.js scene builds **after** first paint, not during synchronous script execution.
- **`defer` the vendor scripts** (three, gsap, ScrollTrigger, the composer passes) in `home.blade.php`. This is the markup-side load win. **Do NOT touch nginx or add gzip/brotli — that is Track A's isolated diff.** These two wins are split across two agents on purpose; stay on your side of the fence.
- **CLS:** confirm ≈ 0 stays (canvas already reserved via `position:absolute; inset:0`). No font preload needed (system serif stack).
- **Render loop:** already paused off-screen ✅. During damping it renders while settling (expected); confirm it goes idle once settled and stays paused off-screen.
- **The single settled-frame poster (do this here):** render the settled composition **once** to one static poster asset and reuse it for **all four** of: first-paint background, "Skip intro" target, `prefers-reduced-motion`, and the low-tier mobile downgrade. No video loop. This simultaneously fixes: skip-intro (currently jumps past the hero → must land on the settled frame) and reduced-motion (currently a flat CSS diagram → must show the real settled frame). One asset, four uses.
- **Mobile downgrade:** on a mid-range profile, if the live WebGL scene can't hold frame rate, serve the settled poster instead of the live scene. Detect and downgrade — don't ship janky scroll-cinematic WebGL to phones.
- Provide before/after Lighthouse (or equivalent) for `/home`: LCP, CLS, INP, total page weight, request count. (Page-weight will improve further once Track A's compression lands — note that as Track A's contribution, don't double-count it here.)

**STOP.** Present the evidence table. Wait for approval.

---

## 7. Phase 10 — Final verification (STOP GATE)

- Manual **browser walkthrough** (not code inference) at 375/768/1440: full scroll, skip-intro → settled frame, reduced-motion → settled frame, mobile downgrade → poster, `#pricing` + phase-dot nav still work.
- Run the full suite **twice** in Docker; report exact pass/skip/fail against the recon baseline (1955/3/3). Any new failure proven pre-existing via stash-and-compare or fixed — no assertion. (The 3 export-scope failures are Track B's; they should be unchanged here unless Track B has already merged.)
- Change summary: files touched (the five landing files only), assets added (the settled poster, unless Lenis was escalated and approved), and CWV before/after.

**STOP.** Present the summary. **Do not commit or push.** Najdi decides batching.

---

## Rules (every phase)

- **Stop at every gate.** "One prompt" does not mean run unattended — each phase waits for explicit go-ahead, because 6 tunes on 5 and 7 depends on 5's final framing.
- **Five landing files only.** Never touch nginx (Track A) or backend/Livewire/tests (Track B). No renames of files, routes, or CSS classes consumed elsewhere.
- **Palette discipline:** only the §1 hexes; 90/10; care-path is the only glow.
- **CSS:** `tl-` prefix, raw `@media`/`@container`, no Tailwind responsive utilities.
- **three stays on r158.** No "helpful" upgrade. No new dependency without a gate (Lenis only if damping fails, with `#pricing`/phase-dot proof).
- **Budgets are acceptance criteria:** LCP = headline, CLS ≈ 0, init after first paint, `defer` on vendor scripts, render idle when settled + paused off-screen, one settled poster serving skip-intro + reduced-motion + mobile + first-paint, mobile downgrades if it can't hold frame rate. A phase isn't done until its budget is proven **in the browser**.
- **Docker only** for commands. Two consecutive clean test runs for any baseline; exact counts; "pre-existing" claims require stash-and-compare.
- **Never commit, never push, never branch.** Git is Najdi's. Flag any scope creep explicitly.

---

> **Agent note (state reconciliation, 2026-07-18):** at the time this prompt arrived, Phase 4 was **not** yet complete or gated. Done + verified: the care-path was already switched from `depthTest:false` to a depth-tested raised route + `polygonOffset` (pre-resolving Phase 5 step 1), and the key/fill/rim rig was in place. Still outstanding for Phase 4: the composer + SAO/GTAO AO, desktop-tier gating, selective bloom (with fps checks), vignette, DOF-first-to-cut, and the Phase 4 gate (post on/off stills). The `EffectComposer`/passes were **not** yet vendored. Phase 4 must reach its own gate and sign-off before these Phase 5–10 steps begin.
