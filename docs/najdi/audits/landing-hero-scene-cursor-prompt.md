# TheraLink — Landing Hero Scene: Cinematic Rebuild (Claude Code Task)

> Save to: `docs/najdi/audits/landing-hero-scene-cursor-prompt.md`
> Scope: Public marketing landing page only (`/home`) — the scroll-driven 3D hero scene and its text cards.
> Out of scope: Admin / Physio / Patient panels, auth, any backend/DDD layers, any database work.

---

## 0. Mission

Rebuild the opening 3D therapy-room scene on the public landing page so it reads instantly as a **premium physiotherapy clinic**, communicates the brand's blue-green "connected care" story, and performs within strict Core Web Vitals budgets. The current scene is washed-out, flat-lit, and ambiguous. The target is a calm, high-contrast, cinematically-lit, scroll-choreographed hero that looks boutique/luxury — not a grey-box render.

This is a **visual/frontend** task. It must not touch business logic, Livewire components, services, repositories, or migrations. It must not rename anything or alter any existing route contract.

**You do not commit or push. You stop at every gate and report. Najdi controls all git operations.**

---

## 1. Hard constraints (read before writing any code)

**Brand palette — use these exact tokens, no invented colors:**

| Role | Hex | Use in scene |
|---|---|---|
| Primary blue | `#207FBF` | Care-path start, primary accents, hero CTA |
| Deep blue (depth) | `#0284C7` / `#0369A1` | Care-path gradient mid/end, cool light tint |
| Success green | `#4CAF93` | Care-path end, secondary accent, card gradient bar |
| Warm ivory bg | `#EBF5EE` | Room shell / wall base tone (NOT cold white/grey) |
| Anchor navy | `#1F2A37` / `#0F172A` | Furniture frames, chair legs, plinth base, heading text |
| Muted text | `#6B7280` | Card body/secondary copy |
| Card surface | `#FFFFFF` | Text-card background |
| Card border | `#E5E7EB` | Card hairline border |

- Room = **~90% warm neutral, ~10% brand accent.** The blue→green care-path is the ONLY saturated, emissive element. Everything else stays quiet.
- CSS: follow the **existing landing-page CSS convention** in this repo (discover it in recon — do not assume). Use **raw `@media` / `@container`** for responsive rules with page-specific class prefixes. **No Tailwind responsive utilities** in any hand-authored scene CSS.
- All `artisan` / `npm` / `node` / build commands run **inside the Docker container**. Never on the host.
- Do **not** add heavyweight dependencies without flagging first. If `three`, `gsap`, `ScrollTrigger`, or a smooth-scroll lib is already present, reuse it; if a new one is needed, list it at a stop gate and wait for approval.

**Core Web Vitals budgets (non-negotiable acceptance criteria):**
- The `<h1>` (or hero headline), not the WebGL canvas, must be the LCP element. Text + a static poster/gradient render immediately; Three.js initializes **after** first paint.
- Zero layout shift from the scene: canvas dimensions reserved up front; display font preloaded with a size-matched fallback. Target CLS ≈ 0.
- `devicePixelRatio` capped (~1.5–2). Render loop pauses when the canvas is scrolled out of view (on-demand / demand-driven rendering, not a constant 60fps loop).
- `three` and `gsap` code-split / deferred; GLB Draco-or-meshopt compressed; textures shipped as KTX2/basis where the pipeline allows.

**Accessibility (non-negotiable):**
- `prefers-reduced-motion: reduce` → serve the final **settled composition as a static frame**, no scroll-jacking, no camera animation.
- The existing "Skip intro" control must drop the user to that same static settled frame instantly.
- The first viewport must communicate what TheraLink is within ~2 seconds without scrolling. Do not scroll-hijack the very first screen.

---

## 2. Phase 1 — Recon only (READ-ONLY. STOP GATE.)

Do not edit a single file in this phase. Investigate and report.

1. Locate every file that composes the landing hero: the Blade view(s) for `/home`, the JS module(s) initializing Three.js / GSAP / ScrollTrigger, the GLB/GLTF or geometry source, any textures, and the CSS/`<style>` blocks styling the text cards and chapters.
2. Map the current scroll choreography: how many chapters exist, what copy each shows, how the camera/scene is driven per chapter, and how "Skip intro" and any reduced-motion handling currently work (or don't).
3. Identify the current lighting setup, material setup, tone mapping, and any post-processing.
4. Identify the exact source of the two visible bugs: (a) the "Everything your practice needs, in one connected…" heading overflowing/clipping out of its card, and (b) the "CHAPTER N" eyebrow label clipping at the top of cards.
5. Report the current dependency versions (`three`, `gsap`, ScrollTrigger, any smooth-scroll lib) and whether the GLB is compressed and textures optimized.
6. Confirm the current test baseline with **two consecutive clean runs** inside Docker, and state the exact pass/skip/fail counts. Do not accept a baseline from a single run.

**STOP.** Report all findings, a proposed file-by-file change plan, and any dependency requests. Wait for Najdi's go-ahead before Phase 2. Do not proceed on assumption.

---

## 3. Phase 2 — Scene clarity: make it a physio room (STOP GATE)

Goal: the room must be unmistakably physiotherapy and unmistakably a *care relationship*, with fewer, more deliberate objects.

- Make a **treatment plinth (physio table)** the hero object and the horizontal anchor of the composition.
- Add 1–2 rehab cues only (choose from: exercise ball, foam roller, anatomical spine/skeleton model on a stand). Do not clutter.
- Stage the **two chairs facing each other** clearly as the care-relationship beat — not scattered.
- Convert the floating wall "papers" into **intentional framed panels / holographic UI cards** in brand blue-green with legible typeset labels (Connect / Organize / Support). No loose-printer-paper look.
- Remove or consolidate any ambiguous filler geometry that doesn't earn its place.

Acceptance: a first-time viewer identifies "physiotherapy clinic" and "two people in a care relationship" within one glance at the settled composition.

**STOP.** Show before/after stills of the settled composition. Wait for approval.

---

## 4. Phase 3 — Color, material & the care-path (STOP GATE)

- Retone the room shell to warm ivory/greige anchored on `#EBF5EE`; eliminate the cold flat white.
- Introduce **dark values** into the frame: furniture frames, chair legs, plinth base in navy `#1F2A37`/`#0F172A`. The scene currently has no darks — this is what's killing contrast.
- Materials: matte-dominant. Subtle specular sheen on **only** the monitor glass and the care-path.
- Build the **care-path** as the single saturated, emissive element: gradient `#207FBF` → `#0284C7`/`#0369A1` → `#4CAF93`, physically linking patient chair → workspace → therapist chair.

Acceptance: 90/10 neutral-to-accent balance holds; the care-path is the only thing that glows.

**STOP.** Show stills. Wait for approval.

---

## 5. Phase 4 — Lighting, shadow & grade (STOP GATE)

- One **directional key light** with clear direction (soft window light from one side), a gentle opposite fill, and a **rim/edge light** on the hero object's silhouette. Warm key + slightly cool fill.
- Real **contact shadows and ambient occlusion** under desk, plinth, chairs, and in wall corners — objects must feel planted.
- **Bake the static lighting into a lightmap**; keep only the care-path emissive/dynamic. (This is the biggest quality-and-performance lever — do it.)
- Subtle post: **ACES tone mapping**, light **bloom on the care-path only**, soft **vignette**, whisper of **depth-of-field**. Small doses. No heavy bloom.

Acceptance: the settled frame reads like a graded film still, not a raw render. Bloom/DOF are barely perceptible individually.

**STOP.** Show stills with post on/off comparison. Wait for approval.

---

## 6. Phase 5 — Camera, scroll & depth (STOP GATE)

- Drive the camera along a path tied to scroll via **ScrollTrigger `scrub`**: dolly toward the monitor at "Connect," truck across to the two chairs at "Contact your therapist," then **pull back to the wide settled composition** as the final reveal. End on the pull-back.
- Depth/parallax comes from **real camera movement + depth-of-field**, not faked layered PNGs. Use layered image planes only for **atmospheric haze / aerial perspective** (distant elements lighter and softer).
- Add a **smooth-scroll layer** (reuse existing if present; otherwise flag Lenis or equivalent at the gate) so the camera glides with weight instead of tracking raw scroll jitter.
- Animate light temperature per chapter: warmer/softer on human-connection beats, cooler/crisper on workspace/system beats. Let the care-path glow **travel** along its length as the user scrolls.

Acceptance: motion feels weighted and intentional; no jitter; the pull-back reveal lands cleanly at the end.

**STOP.** Screen-record the full scroll and share. Wait for approval.

---

## 7. Phase 6 — Motion feel (STOP GATE)

- Heavy easing, never linear: `power3.inOut` on chapter transitions, a hair of overshoot on the settle.
- Stagger rates across camera, path glow, and text cards — they must not all move at the same speed.

**STOP.** Share updated recording. Wait for approval.

---

## 8. Phase 7 — Text cards, typography & bug fixes (STOP GATE)

- **Fix the overflow bug:** heading size constrained with responsive `clamp()`; card has a max height and correct overflow handling so it can never clip its own text. Verify specifically on the "Everything your practice needs, in one connected…" chapter.
- **Fix the eyebrow clip:** correct card padding/overflow so "CHAPTER N" is never sliced.
- Card styling: crisp edges + soft deep shadow + stronger backdrop blur so the card reads as a floating premium panel and separates cleanly from the scene.
- Keep the blue→green left accent bar and tie it visually to the care-path motif.
- Tighten leading on the large serif headings; preload the display face with a size-matched fallback (CLS).

Acceptance: no clipping at any breakpoint (test 375 / 768 / 1440); cards read crisp against the quiet scene.

**STOP.** Show cards at all three breakpoints. Wait for approval.

---

## 9. Phase 8 — Homepage clarity & CTA (STOP GATE)

- Ensure the first viewport states what TheraLink is + who it's for + one clear action within ~2 seconds, before any scroll. Do not hijack the first screen.
- Align the hero CTA with onboarding reality: therapists **cannot self-register** (per PRD §2), so a "Get started" button is a dead end. Propose "Book a demo" / "Request access" wording and confirm the destination with Najdi rather than guessing.

**STOP.** Propose CTA copy + destination. Wait for decision.

---

## 10. Phase 9 — Performance & accessibility hardening (STOP GATE)

Verify every budget in §1 with evidence, not assertion:
- Confirm the hero headline is the LCP element (not the canvas), and Three.js inits after first paint.
- Confirm CLS ≈ 0 (canvas reserved, font preloaded).
- Confirm DPR cap and that the render loop pauses off-screen.
- Confirm `three`/`gsap` are deferred/code-split and the GLB + textures are compressed.
- Confirm `prefers-reduced-motion` and "Skip intro" both land on the identical static settled frame with no animation.
- **Mobile:** on a mid-range profile, if the live scene risks jank/battery drain, serve a pre-rendered image sequence or short video loop instead of the live WebGL scene. Detect and downgrade; do not ship full scroll-cinematic WebGL to phones if it can't hold frame rate.

Provide before/after Lighthouse (or equivalent) numbers for the landing page: LCP, CLS, INP, total page weight, request count.

**STOP.** Present the evidence table.

---

## 11. Phase 10 — Final verification (STOP GATE)

- Manual **browser walkthrough** (not code-review inference) at 375 / 768 / 1440 px: full scroll, skip-intro, reduced-motion, mobile fallback.
- Run the full test suite **twice** inside Docker; report exact pass/skip/fail against the recon baseline. Any new failure must be proven pre-existing via stash-and-compare bisect, or fixed — no "pre-existing" claims by assertion.
- Produce a change summary: files touched, dependencies added (if any, with approval reference), assets added, and CWV before/after.

**STOP.** Present the summary. **Do not commit or push.** Najdi decides batching.

---

## Rules (apply to every phase)

- **Recon before code, always.** Phase 1 is read-only and ends in a stop gate. No implementation on assumption.
- **Stop at every gate.** Report findings/stills/recordings and wait for explicit go-ahead before the next phase. Never skip a gate.
- **Never commit, never push, never branch on your own.** All git operations are Najdi's. No `AuditLog`, no backend, no DDD layers, no migrations — this is a frontend-only task.
- **No renames.** Do not rename files, routes, CSS classes consumed elsewhere, or the six intentional DB typos (irrelevant here, but do not touch anything backend regardless).
- **Palette discipline:** only the hexes in §1. No invented colors. 90/10 neutral-to-accent. Care-path is the only glow.
- **CSS convention:** raw `@media`/`@container`, page-specific class prefixes, no Tailwind responsive utilities in hand-authored scene CSS. Match the repo's existing landing-page convention discovered in recon.
- **Docker only** for all `artisan`/`npm`/`node`/build commands.
- **Budgets are acceptance criteria, not goals:** LCP = headline, CLS ≈ 0, DPR capped, off-screen render paused, reduced-motion + skip land on the static settled frame, mobile downgrades if it can't hold frame rate. A phase is not "done" until its budget is proven.
- **Dependencies:** reuse what exists. Any new lib is flagged at a gate for approval before install.
- **Test discipline:** two consecutive clean runs to establish or confirm any baseline. Exact counts only — no rounded deltas. "Pre-existing" failures require stash-and-compare proof.
- **Verify in the browser**, not by reading code. Scope violations (unrequested changes, skipped gates) must be flagged explicitly in the report.
