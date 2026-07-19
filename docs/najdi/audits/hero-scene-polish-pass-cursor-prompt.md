# TheraLink — Hero Scene: Detail & Grounding Polish Pass (Coding Agent Task)

> Save to: `docs/najdi/audits/hero-scene-polish-pass-cursor-prompt.md`
> Scope: visual polish of the **existing, approved** hero 3D scene — foreground cleanup, room containment, furniture value separation, grounding shadows, and one grounding prop (rug). Scene geometry/materials/lighting only.
> This is refinement on top of approved Phases 2–7. It does **not** re-choreograph, re-time, or re-card anything.

---

## 0. Context & what this is NOT

The hero scene is already good: plinth reads as physiotherapy, the care-path is the single glowing jewel, panels are framed, the card no longer clips. This pass fixes the last things keeping it from looking *finished*: a crude foreground blob, an uncontained bright floor/void, chairs that merge into the floor, a too-black plinth, and furniture that floats for lack of grounding shadow.

**Do NOT touch (all approved / other agents):**
- Camera choreography & keyframes (Phase 5) — dolly/truck/pull-back, damping lerp. Geometry may move, the camera path may **not**.
- Motion easing (Phase 6) — the linear-camera + `power3.inOut` copy/temperature + `back.out(0.65)` settle mix stays exactly as is.
- The copy card, its typography, CTA, and nav (Phase 7 / pending Phase 8) — `home.blade.php`, card CSS.
- The **care-path** — it's the approved single jewel. Do not re-route it, re-color it, brighten it, or add a second glow. If a geometry change makes it clip/float, adjust the geometry, not the path.
- `home-workspace-post.js` and the composer/bloom setup (Phase 4) beyond re-tuning AO strength.
- Anything backend, nginx (Track A), export tests (Track B), or the contact page (Track C).

**Working files for this pass:** `public/js/filament/public/home-workspace-scene.js` (geometry, materials, lighting, AO) and, only if needed, `public/js/filament/public/home-workspace-config.js` (scene palette / quality tier). Nothing else.

**You do not commit or push. Stop at every gate. Git is Najdi's.**

---

## 1. Hard constraints

- **Palette tokens only:** `#207FBF`, `#0284C7`, `#0369A1`, `#4CAF93`, `#EBF5EE`, `#1F2A37`, `#0F172A`, `#6B7280`. No invented colors, no pure black (`#000`) or pure white on furniture — pure black/white is part of what's breaking the frame.
- **90/10 discipline holds:** the care-path stays the only saturated glow. New accents (chair rims) are *matte* tints, not emissive.
- **Restraint over clutter:** the scene's premium quality comes from calm. Add grounding, not objects. The rug is the one sanctioned new prop; the window + wall texture are an optional *stretch* pass, gated separately.
- Capture via the `?nopost` path (software rendering renders the base scene faithfully; only the care-path bloom is absent — that's expected, it's proven in the Phase 4 stills).
- Docker only for any commands. No new dependencies.

---

## 2. Phase 1 — Recon only (READ-ONLY. STOP GATE.)

Do not edit. Report:
1. Locate and report current definitions for: the foreground plant + the pale roller/tube beside it; the floor plane (size, material, how its bright edge/void is produced); the two chairs (materials/colors — confirm they're near-white); the plinth frame material (confirm it's near-black) and its padded top; the current AO/contact-shadow setup under furniture.
2. Report which camera chapters frame the areas being changed — specifically which chapters show the foreground plant, the floor edges/right void, the chairs, and the plinth — so we know where to re-verify after geometry moves.
3. Confirm the care-path's raised route coordinates so any furniture/rug change can be checked against it (the path must still occlude/return correctly).
4. Confirm no full test suite is needed (this is a visual pass; the suite baseline is separately invalid) — plan browser-capture verification only.

**STOP.** Report findings + the specific value/material changes proposed per fix below. Wait for go-ahead.

---

## 3. Phase 2 — Foreground cleanup (STOP GATE)

The plant-on-a-stick + pale tube in the near foreground (bottom-left of the enter/final wide shots) is the crudest geometry and sits closest to camera where it's most exposed.
- Either **remove** it, or replace with a cleaner low-poly plant and **push it back and lower** so it's out of the hero framing.
- Remove or relocate the pale roller/tube if it reads as an ambiguous blob; if kept as a physio cue (foam roller), give it a clear form and a non-white value so it doesn't dissolve.

Acceptance: nothing crude or ambiguous sits in the near-foreground of the enter or final wide shots.

**STOP.** Show enter + final wide stills. Wait for approval.

---

## 4. Phase 3 — Contain the room (STOP GATE)

The floor runs off to a blown-white edge and the right third is empty high-key void, so the furniture reads as sitting *on light* rather than *in a room*.
- Add **edge falloff**: darken the floor and far room boundaries toward the frame edges (floor gradient / stronger perimeter AO / fog toward `#EBF5EE`-warm, not white).
- Contain the right side: bring the right wall into frame, or add atmospheric haze so the space has a boundary instead of dissolving.
- Keep the center bright (the plinth/desk/care-path stay lit); only the edges fall off.

Acceptance: the room feels enclosed and grounded; no blown-white void at floor or right edge; center focus preserved.

**STOP.** Show enter + final wide stills. Wait for approval.

---

## 5. Phase 4 — Furniture value separation (STOP GATE)

The two chairs merge into pale blobs against the pale floor, and the plinth frame is near-black (reads severe/coffin-like).
- **Chairs:** give them value separation from the floor. Per the existing copy, the **therapist chair carries the green rim** (`#4CAF93` matte tint) and the **patient chair the blue accent** (`#207FBF` matte tint); give at least one a darker frame (`#1F2A37`). They must no longer be the same value as the floor, and must read as two distinct seats facing each other (the care-relationship beat).
- **Plinth:** pull the frame from near-black to navy `#1F2A37` (not `#000`); let the **padded top** be a lighter, softer value so it reads as a treatment table someone lies on, not a bench. Optional: a rolled towel on the plinth as a clean physio cue (only if it stays tidy).

Acceptance: two chairs clearly distinct from floor and each other; plinth reads as a padded treatment table, not a black bench.

**STOP.** Show contact + final stills (where chairs/plinth are framed). Wait for approval.

---

## 6. Phase 5 — Grounding + rug (STOP GATE)

Furniture still floats on the bright floor.
- **Contact shadows / AO:** strengthen AO or add contact shadows directly under the plinth, desk, and chairs so they're planted. Re-tune, don't rebuild, the Phase 4 AO.
- **Rug:** add one low-profile area rug under the seating/plinth group. This is the single highest-value add — it grounds the chairs, fills the empty floor, and adds a warm-neutral texture-and-color anchor. Keep it matte, on-token (warm greige, subtle), not a saturated statement piece.

Acceptance: nothing floats; the rug grounds the group and quiets the empty floor without adding visual noise.

**STOP.** Show enter + final wide stills. Wait for approval.

---

## 7. Phase 6 — Re-verify the whole scene (STOP GATE — mandatory)

Geometry and grounding changed, so re-verify nothing regressed:
- **All six chapters** at 1440 + a mobile pass: confirm no new clipping, no furniture now poking through the camera on the dolly/truck moves, the settled composition still reads (plinth leads, monitor calm at `monitorPower 0.42`).
- **Care-path** still occludes correctly behind the (possibly moved) furniture and doesn't float — check specifically on the connection chapter.
- Camera path, easing, card, and care-path color/route are unchanged (diff-check the scene file touched only geometry/materials/lighting/AO, not the camera or path definitions).
- Zero console/page errors.

**STOP.** Present six-chapter stills + a full-scroll `?nopost` recording, and a diff summary confirming camera/motion/card/care-path untouched. Wait for approval. **Do not commit or push.**

---

## 8. Phase 7 — STRETCH (optional, only if explicitly approved)

Do **not** start without a separate go-ahead. Two upscale adds, kept minimal:
- A **soft window** as the visible, motivated source of the existing warm key light (adds architecture + explains the lighting).
- Subtle **material texture** on walls and desk (matte grain / faint wood) instead of flat color.
Both are re-lighting-adjacent and risk destabilizing the approved grade, so they're a separate gated pass, not part of this one.

**STOP.** Only proceed if told to.

---

## Rules

- **Recon before code.** Phase 1 is read-only, ends at a gate, proposes exact values.
- **Protect approved work:** camera choreography (Phase 5), motion easing (Phase 6), card/CTA/nav (Phase 7/8), and the care-path jewel are all off-limits. Move geometry, never the camera or the path.
- **Palette tokens only; no pure black/white on furniture; 90/10; care-path is the only glow.** New chair accents are matte tints, never emissive.
- **Add grounding, not clutter.** Rug is the only sanctioned new prop; window + texture are a separate optional stretch gate.
- **Working files:** `home-workspace-scene.js` (+ `home-workspace-config.js` only if needed). Nothing else — not the card, not markup, not other tracks.
- **Verify in the browser** via `?nopost` at every gate; mandatory six-chapter re-verify after geometry changes. No full test suite (baseline separately invalid).
- **Docker only; no new dependencies.**
- **Never commit, never push.** Stop at every gate. Git is Najdi's. Flag any scope creep explicitly.
