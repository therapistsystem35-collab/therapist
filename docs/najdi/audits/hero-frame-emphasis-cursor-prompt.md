# TheraLink — Hero Scene: Frame Emphasis on Chapter (Coding Agent Task)

> Save to: `docs/najdi/audits/hero-frame-emphasis-cursor-prompt.md`
> Scope: as each chapter plays, emphasize (lift + subtly highlight) the matching wall frame in the 3D scene, so the copy card visibly points at the object it describes. The card and its copy stay as real DOM text.
> Additive effect on the approved hero scene. Does **not** move copy into WebGL, add camera moves, or redesign the card.

---

## 0. The idea, and the hard line it must not cross

Right now the Connect / Organize / Support wall frames are static while the copy card describes them from the side. This effect ties them together: as a chapter becomes active, its matching frame **lifts slightly forward and gains a subtle matte highlight**; as the chapter passes, it settles back. The result is that the scene feels like it's illustrating the copy in real time.

**The hard line — do NOT render the chapter copy inside the 3D frames.** The card's headline/support must remain real HTML text (crisp at any size, reflows on mobile, screen-reader accessible, and search-indexable — this is a marketing homepage). Baking text into a WebGL frame as a texture destroys all four and is explicitly out of scope. The frames get *visual emphasis*; the *text stays in the DOM card*.

---

## 1. Preconditions — do NOT start until both are true

This effect edits `home-workspace-scene.js` and `home-workspace.js` — the same two files the **polish pass** and **Phase 8** are currently editing. Three concurrent editors on those files = merge chaos.

1. **The detail/grounding polish pass is fully complete and approved** (through its six-chapter re-verify gate).
2. **Phase 8 (CTA/copy) is approved and its changes are settled.**

If either is still in flight, **stop and report** — do not add a third concurrent edit to these files. Run this after both, and before Phase 9's poster capture (so the poster reflects the final scene).

**You do not commit or push. Stop at every gate. Git is Najdi's.**

---

## 2. Hard constraints

- **Emphasis is matte, not a new glow.** Lift forward + a subtle brightness/scale/rim change within the *existing* lighting. The **care-path stays the only saturated emissive element** — do not add a glow, bloom, or emissive material to the frames (that would break the 90/10 rule and dethrone the care-path jewel). Palette tokens only.
- **Do NOT touch the camera.** No new dolly/truck/zoom. The camera choreography (Phase 5) is approved and off-limits. Emphasis is a per-frame transform/material effect driven by chapter progress, *not* a camera move. (Zooming the camera into each frame is a different, larger redesign and is explicitly out of scope here.)
- **Do NOT touch** motion easing (Phase 6), the copy card / its CSS / the CTA (Phase 7/8), the care-path, or `home.blade.php`.
- Reuse the existing chapter-progress mechanism (the same timeline state that already drives panel emergence, `monitorPower`, and light temperature). This is one more state channel on the existing pinned timeline — not a new animation system.
- Capture via `?nopost` (SAO/vignette/bloom deferred to post-on, as established).
- Docker only. No new dependencies.

---

## 3. Phase 1 — Recon only (READ-ONLY. STOP GATE.)

Do not edit. Report:
1. The three wall frames (Connect / Organize / Support): their geometry, positions, materials, and the existing panel-emergence animation (the 0.16-unit emergence from the polish/earlier work).
2. The chapter bands and how the copy maps to them. Specifically: the three frames currently all belong to the "wall" chapter ("Connect, organize, support"). Propose a **mapping** for emphasis — e.g. within the wall chapter, emphasize Connect → Organize → Support in sequence as scroll progresses; or a single synchronized lift of all three while that chapter is active. Recommend one and say why.
3. How chapter progress is exposed to the scene (the state channel used by `monitorPower` / panel emergence / temperature), so emphasis rides the same mechanism.
4. Confirm which chapters the frames are visible in (so emphasis only fires when they're actually on-screen and doesn't animate off-camera).

**STOP.** Report the mapping + the exact per-frame transform/material changes proposed (lift distance, brightness/scale delta, timing), and confirm no camera or care-path changes are needed. Wait for go-ahead.

---

## 4. Phase 2 — Implement frame emphasis (STOP GATE)

- Add a per-frame emphasis state driven by chapter/scroll progress on the existing timeline: the active frame lifts forward a small amount (a few cm in scene units) and gains a subtle matte highlight (a small brightness/scale/rim increase within existing lighting); inactive frames stay flush/recede.
- Keep it **subtle and eased** — this is a gentle "this one's being talked about now" cue, not a pop. Match the restraint of the rest of the scene.
- Ensure it reads at 1440 and mobile, and only fires while the frames are in view.

Acceptance: as each chapter plays, the matching frame is visibly the subject; the effect is subtle, matte (no new glow), and clearly tied to the card's copy.

**STOP.** Show stills of each emphasized state + a full-scroll `?nopost` recording. Wait for approval.

---

## 5. Phase 3 — Re-verify (STOP GATE)

- All six chapters at 1440 + a mobile pass: confirm the emphasis reads, nothing pops or jitters, frames return to flush cleanly, and the settled/final composition is unchanged (frames flush at rest, plinth still leads).
- Confirm the care-path is still the only glow, the camera path and easing are untouched, and the copy card is unchanged.
- Diff-check: only `home-workspace-scene.js` (+ `home-workspace.js` for the state channel) changed — no camera, no care-path, no card, no `home.blade.php`.
- Zero console/page errors.

**STOP.** Present six-chapter stills + recording + diff summary. **Do not commit or push.**

---

## Out of scope (deliberate — future decisions, not this task)

- **Text inside the frames (full diegetic look):** if you want the copy to *appear* inside a frame as the camera approaches, that is a **DOM-overlay** technique (a real HTML element pinned to the frame's screen-space position) — NOT text baked into WebGL. It's a separate, larger v2 with drift/jitter risk at steep angles, to be built after the current hero ships. Do not attempt it here.
- **Clickable frame → navigation (About/Contact portals):** making the frames link somewhere is a separate additive feature. Note that the three frames are *feature concepts* (Connect/Organize/Support), not About/Contact, so repurposing them as nav portals is a semantic/design decision to make deliberately, not fold in here.

---

## Rules

- **Frames get emphasis; text stays in the DOM card.** Never bake chapter copy into WebGL.
- **No new glow** — matte emphasis only; the care-path stays the single jewel; palette tokens only; 90/10 holds.
- **No camera changes** — emphasis is a per-frame transform/material effect on the existing timeline, not a dolly/zoom.
- **Preconditions:** polish pass + Phase 8 both approved and settled before starting; run before Phase 9's poster capture. If either is in flight, stop.
- **Do not touch** camera (Phase 5), easing (Phase 6), card/CTA/`home.blade.php` (Phase 7/8), or the care-path.
- **Reuse the existing chapter-progress state channel** — no new animation system.
- **Verify in the browser** via `?nopost` at every gate; mandatory six-chapter re-verify. No full test suite (baseline invalid).
- **Docker only; no new dependencies. Never commit, never push.** Flag any scope creep explicitly.
