# TheraLink — Landing Hero: Phases 8–10 (Coding Agent Task)

> Save to: `docs/najdi/audits/landing-hero-phases-8-10-cursor-prompt.md`
> Continuation of the hero rebuild. Phases 1–7 + the detail/grounding polish pass are complete and approved. This closes the hero: CTA, performance/accessibility hardening, final verification.

---

## 0. Carry-forward state (read first)

Approved and **not to be redone or altered**:
- **Scene (Phases 2–4):** plinth-led physio room, warm-ivory shell on `#EBF5EE`, navy darks, matte materials, care-path as the single emissive jewel (`#207FBF → #0284C7`/`#0369A1` → `#4CAF93`), key/fill/rim + SAO/GTAO AO + selective bloom-on-care-path + vignette (desktop/high tier), DOF cut. three stays on **r158** — do not upgrade.
- **Camera & motion (Phases 5–6):** ScrollTrigger scrub + camera **damping lerp** (no Lenis), care-path depth-tested/raised, atmospheric haze for depth. Camera tweens are **linear** (damping is their only ease); `power3.inOut` only on copy fades + light-temperature crossfades; `back.out(0.65)` on the final settle only; `monitorPower → 0.42` at settle so the plinth leads.
- **Cards (Phase 7):** `10ch` cap removed, `max-height`/`overflow:auto` scroll box removed, card sizes to content, premium treatment, blue→green accent bar. No clipping at 375/768/1440.
- **Polish pass:** foreground cleaned, room contained (floor/edge falloff), chairs value-separated (green-rim therapist / blue patient), plinth navy not black, grounding shadows + rug.

**The "settled composition" now includes the polish-pass changes.** Any poster/still captured in Phase 9 must be rendered from the **current polished scene**, never an older frame.

**Do NOT touch (other agents / out of scope):**
- Track A (nginx/compression) — Phase 9 does **script `defer` only**, never nginx/gzip.
- Track B (export tests), Track C (the `/contact` page itself — Phase 8 only *links* to it, never edits it).
- The care-path, camera path, motion easing, and card fixes above.

**Working files:** `home.blade.php`, `home-workspace.js`, `home-workspace-config.js`, `home-workspace-scene.js`, `home-workspace-post.js`, `home.css`, plus one new **poster image asset**. The six landing files + the poster are the entire surface.

**You do not commit or push. Stop at every gate. Git is Najdi's.**

---

## 1. Hard constraints

- **Palette tokens only** (`#207FBF`, `#0284C7`, `#0369A1`, `#4CAF93`, `#EBF5EE`, `#1F2A37`, `#0F172A`, `#6B7280`, `#FFFFFF`, `#E5E7EB`); CSS `tl-` prefix, raw `@media`/`@container`, no Tailwind responsive utilities.
- **CWV budgets are acceptance criteria** (procedural scene — no GLB/KTX2 anywhere; page-weight lever is Track A's compression, not this task).
- **Docker only** for commands. No new dependencies.
- Capture via `?nopost` for motion; poster capture is a special case — see Phase 9.

---

## 2. Phase 8 — First-viewport clarity & CTA (STOP GATE)

The destination now exists: the `/contact` page (Track C). Wire the hero's primary CTA to it.

1. **First-viewport clarity:** the enter card must state what TheraLink is + who it's for + one clear action within ~2s, before any scroll. Confirm there is no scroll-hijack on the first screen (recon earlier confirmed none — verify it still holds). Set the kicker to the confirmed vertical **"For physiotherapy practices"** (match the PRD's exact term — physiotherapy, not "physical therapy"). Tighten the headline/support only if needed for the 2-second read; keep it PRD-accurate (sessions, patient messages, progress, records, patient connection).
2. **Primary CTA → `/contact`:** relabel the primary hero action to **"Request access"** and point it at a **bare `href="/contact"`** (not the `route()` helper — the contact route may not be registered in every checkout; a bare path never errors at render and resolves once Track C is batched). Therapists cannot self-register (PRD §2), so this replaces any "Get started" dead-end. **"Sign in" stays as the secondary action.**
3. Do not edit the `/contact` page itself — this task only links to it.

Acceptance: first screen communicates what/who/action in ~2s with no scroll-hijack; primary CTA is "Request access → /contact"; "Sign in" secondary.

**STOP.** Show the enter card at 375/768/1440 and confirm the CTA href. Note that `/contact` will 404 until Track C is batched to the same branch (expected — flag it, don't "fix" it here). Wait for approval.

---

## 3. Phase 9 — Performance & accessibility hardening (STOP GATE)

Verify each with evidence, not assertion:

- **LCP:** the `<h1>` stays the LCP element (confirmed earlier). Ensure Three.js initializes **after** first paint, not during synchronous script execution.
- **`defer` the vendor scripts** (three, gsap, ScrollTrigger, composer passes) in `home.blade.php`. This is the markup-side load win. **Do NOT touch nginx or add gzip/brotli — that is Track A.**
- **CLS ≈ 0** stays (canvas reserved). No font preload — the display serif is a system stack.
- **Render loop** paused off-screen (confirmed); confirm it idles once the damping settles and stays paused off-screen.
- **The single settled-frame poster — the core deliverable:** render the **current polished** settled composition **once** to one static poster asset and wire it to serve **all four** of: first-paint background, "Skip intro" target, `prefers-reduced-motion`, and the low-tier mobile downgrade. One asset, four uses. This fixes the two known regressions: skip-intro currently jumps *past* the hero (must land on the settled frame) and reduced-motion currently shows a flat CSS diagram (must show the real settled frame).
  - **Poster quality caveat:** the poster should reflect the polished scene *with* the care-path bloom (post ON), so the fallback isn't visibly worse than the live scene. If this environment (software SwiftShader) cannot render a bloom-accurate frame, **do NOT ship a flat `?nopost` matte poster silently** — flag it at the gate and propose capturing the poster on real GPU hardware (Najdi's machine) or via a composer-enabled headless render, and note the tradeoff. The poster is what most fallback users actually see; it must look finished.
- **Mobile downgrade:** on a mid-range profile, if the live WebGL scene can't hold frame rate, serve the poster instead of the live scene. Detect and downgrade.
- **Numbers:** provide before/after Lighthouse (or equivalent) for `/home`: LCP, CLS, INP, total page weight, request count. Note that page-weight improves further once Track A compression lands — attribute that to Track A, don't double-count.

**STOP.** Present the evidence table + the poster (or the flag that it needs real-GPU capture). Wait for approval.

---

## 4. Phase 10 — Final verification (STOP GATE)

- **Manual browser walkthrough** (not code inference) at 375/768/1440: full scroll; skip-intro → settled poster; reduced-motion → settled poster; mobile downgrade → poster; `#pricing`/`#features`/`#about` hash anchors and the phase-dot nav still jump correctly.
- **Frontend-only regression check:** the hero touches only JS/CSS/Blade — no PHP/DB — so full-suite regression risk is nil. Run `node --check` on all touched JS and confirm the page renders error-free in the browser. **Do NOT run the full PHP test suite** — its baseline is currently invalid (separate harness issue); a full-suite confirmation is deferred to batch time on the fixed harness. State this explicitly rather than reporting a noisy suite number.
- **Change summary:** exact files touched (the six landing files + the poster asset), dependencies (composer passes from Phase 4 — already approved; none new here unless Lenis was escalated, which it was not), and CWV before/after.
- Confirm nothing outside the landing surface (Track A/B/C, backend) was modified.

**STOP.** Present the summary. **Do not commit or push.** Najdi decides batching.

---

## Rules

- **Protect all approved work:** scene, care-path, camera path, motion easing, card fixes, and the polish pass are off-limits. This task adds the CTA link, the `defer`/init-after-paint load changes, and the settled poster — nothing else.
- **CTA:** "Request access" → bare `/contact`; "Sign in" secondary; do not edit the contact page.
- **Poster comes from the polished scene, post ON.** Never ship a flat matte poster silently — flag if a real-GPU capture is needed.
- **`defer` only for load — never nginx** (Track A owns compression). LCP = headline, CLS ≈ 0, render idles when settled + paused off-screen, poster serves skip-intro + reduced-motion + mobile + first-paint.
- **No full PHP suite** (baseline invalid); frontend-only so verify via `node --check` + browser walkthrough; defer suite confirmation to batch time.
- **Palette + CSS convention** as stated; three stays r158; no new dependencies; Docker only.
- **Never commit, never push.** Stop at every gate. Git is Najdi's. Flag any scope creep explicitly.
