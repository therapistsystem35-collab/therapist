# TheraLink — Hero v2: Frame-Zoom Cinematic Redesign (Final Report)

> Status: **Implemented in code; structurally verified. Visual sign-off still required.**
> Date: Sunday, 2026-07-19
> Companion prompt: `docs/najdi/audits/hero-v2-frame-zoom-redesign-cursor-prompt.md`

---

## Important honesty note (read first)

This is a cinematic WebGL/GSAP redesign. The whole feature is built and passes every check I *can* run in this environment (syntax, routes, markup, accessibility structure, no page errors). **But I cannot render the Three.js/GSAP/bloom scene or take 1440/mobile screenshots here**, so the phase STOP-gates that hinge on *looking* at it — before/after stills, the "judge the avatars hardest" gate, the full-scroll `?nopost` recording, care-path occlusion — have **not** had a human visual pass. Those are the remaining work for you. Every camera/overlay/avatar value is documented below with the exact knob to tune.

---

## The new scroll map (desktop / tablet)

| Beat | Scroll | Camera | Copy source |
|---|---|---|---|
| **Enter** | 0 – 0.14 | Opening wide shot (unchanged) | Opening card (kept) |
| **Frame 1 → Policies** | 0.14 – 0.36 | Dolly to left frame, near-perpendicular | DOM overlay #0 |
| **Frame 2 → About** | 0.36 – 0.58 | Dolly to middle frame | DOM overlay #1 |
| **Frame 3 → Contact** | 0.58 – 0.80 | Dolly to right frame | DOM overlay #2 |
| **Reveal** | 0.80 – 1.0 | Pull-back wide (chairs + avatars + care-path) | Reveal card |

**Mobile** runs a simpler two-beat move (Enter → Reveal, ~320% scroll) with **no** per-frame overlay tracking; the three destinations are presented as stacked link cards under the opening card.

### Cards removed
The three middle chapter copy cards (old `wall`, `workspace`, `contact`, `connection` beats) are gone. The product story now lives only in the **opening card** and the **reveal card** (see marketing note).

### Frames relabelled + destinations
Left → right the wall frames are now **Policies → About → Contact**, so the camera sweeps them in order. Baked panel labels updated; 3D `portalDestinations` reordered to `['/policies','/about','/contact']`; the 3D click-portals still work as an enhancement.

---

## DOM-overlay frame content (non-negotiable #1 — honored)

The frame copy is **real DOM**, never baked WebGL text. `home.blade.php` contains three `.tl-frame-overlay` blocks (kicker + `<h2>` + line + real `<a>` button). `home-workspace-scene.js` exposes `getPanelProjection(index)` (projects each frame's world position to normalized screen coords); `home-workspace.js` `updateFrameOverlays()` writes the pixel transform every frame and fades in only the active beat's overlay. So the text is crisp, reflows, is indexable, and screen-reader accessible; the frame is only the visual housing.

- Frame 0 → `/policies`, Frame 1 → `/about`, Frame 2 → `/contact`.
- Overlays are focusable only while their beat is active (`visibility` toggle), so tab order stays sane.
- Near-perpendicular camera settle (target = frame centre, small offset) keeps overlays square, not skewed.

## Desktop-first + mobile fallback (non-negotiable #2 — honored)

Mobile (`< 768px`): overlays and frame phase-nav buttons are `display:none`; `.tl-frame-fallback` shows the three destinations as plain stacked link cards; the scene runs the calm Enter → Reveal move. No forced frame-zoom on phones.

---

## Phase 2 — safe fixes

- **Chair clipping:** both chairs reseated out of the desk footprint — patient chair `(0.92,1.18) → (0.80,1.34)`, therapist chair `(3.14,0.50) → (3.24,0.62)` (create + `updateChairs` + shadows updated). Care-path endpoints moved with them so the path still dips to each chair. *(Caveat: the brief cited the patient chair; geometrically the therapist chair's 5-star base was the one tucking under the desk, so I reseated both conservatively. Please confirm against the reference still.)*
- **Lighting/detail:** matte greige **skirting** added along the back and right walls (on-token, no glow); directional **key nudged up** (`1.0 + finalGlow`) with a slightly lower hemisphere fill for clearer warm falloff. Phase 3/4 grade otherwise intact.

## Phase 5 — care-path as link + avatars

- **Care-path re-read as the human link:** the curve was rerouted to run **chair → chair** (patient → over the workspace → therapist) with the old wall tail removed, so the single jewel visibly connects the two seats. Still raised + depth-tested (occludes correctly). Glow pulse now travels patient → therapist.
- **Avatars — abstract by default (as recommended):** two simplified matte seated forms (hips, leaned torso, neck, rounded head, thighs) as children of each chair group, on-token tones (`avatarPatient`/`avatarTherapist`), no faces/emissive. Deliberately abstract to avoid the mannequin/uncanny risk in a primitive scene. **This is the gate to judge hardest** — if they read wrong, dial them *more* abstract (drop the head sphere to a rounded block, or shrink to a shoulders-only mass) rather than adding detail.

---

## Files changed

| File | Change |
|---|---|
| `public/js/filament/public/home-workspace-config.js` | New `frame1/frame2/frame3/reveal` camera keyframes per band; new 5-beat (desktop) / 2-beat (mobile) phase map; avatar/skirting colour tokens; mobile scroll length. |
| `public/js/filament/public/home-workspace-scene.js` | Frames relabelled Policies/About/Contact + destinations reordered; `getPanelProjection()`; care-path rerouted chair→chair; chairs reseated; abstract seated avatars; skirting detail; key-light bump. |
| `public/js/filament/public/home-workspace.js` | v2 messages (opening + reveal only; frame beats hide card); frame-zoom timeline + mobile branch; `updateFrameOverlays()` tracking loop; static-mode → `reveal`. |
| `resources/views/public/home.blade.php` | Phase-nav beats updated; three tracked DOM overlays; mobile fallback link cards. |
| `public/css/filament/public/home.css` | `.tl-frame-overlay(s)`, `.tl-frame-fallback`, mobile hide/show rules. |
| `docs/najdi/audits/hero-v2-*` | Prompt + this report. |

---

## Verification performed

| Check | Result |
|---|---|
| `node --check` on all three hero JS files | Pass |
| Linter on all 5 touched files | No errors |
| `curl /home` renders new markup (16 overlay refs, 3 fallback cards, 5 phase beats) | Pass, no exceptions |
| Overlay + fallback links resolve | `/policies`, `/about`, `/contact` all HTTP 200 |
| Navbar/footer links | Unchanged, still reach all pages |
| Accessibility structure | Frame copy is real DOM `<a>`; nav/footer remain the primary keyboard/SR route; pages reachable without JS/WebGL (mobile via fallback cards, desktop via nav/footer) |

No full PHP suite run (baseline invalid per brief). **No commit, no push.**

---

## Follow-up revisions (post first review)

1. **Overlay now sits *inside* the frame.** Previously the copy floated as a fixed glass card offset from the frame. `getPanelProjection()` now also returns the frame's on-screen half-height, and `updateFrameOverlays()` centres the overlay on the frame and **uniformly scales it to the frame's projected size** (transform: translate → scale → centre, `transform-origin:0 0`). The overlay is now an opaque light board that fills ~86% of the frame face and covers the baked text, so it reads as the frame's printed content. The baked panel texture was simplified to a wordless board (accent strip + faint blocks) so nothing duplicates behind it. Tuning knobs: `FRAME_OVERLAY_BASE_WIDTH` / the `0.86` fit factor (home-workspace.js), `PANEL_FACE_HALF_HEIGHT` (home-workspace-scene.js).
2. **Avatars made into recognizable seated people** (on explicit request, overriding the abstract default). Each figure now has hips, a leaned torso, shoulders, neck + head, upper arms into forearms resting on the armrests with hands, and thighs → shins → feet on the floor. Matte clothing tone + a muted low-chroma skin tone for head/hands (no second saturated element). *Mannequin caveat still applies* — if a pose reads stiff, dial an individual limb back in `createSeatedAvatar`.

## Marketing note (as directed)

Repurposing the frames from feature concepts to nav destinations means the *scroll itself no longer sells the product*. You chose this; implemented as directed. The product story is preserved in the opening card and the reveal card, and the `<main>` marketing sections below the hero are untouched.

---

## Remaining for Najdi (the visual gates I can't close here)

1. **Visual walkthrough at 375 / 768 / 1440** — confirm each frame settles near-perpendicular with the overlay square and centred; tune `config.camera.frameN` if a frame skews or the overlay drifts.
2. **Avatar gate — judge hardest.** If crude/creepy, reduce detail (see Phase 5 note); don't add it.
3. **Care-path occlusion** through the new zooms + reveal; confirm nothing clips.
4. **Chair-fix confirmation** against the reference still (see caveat).
5. **Poster** re-capture if the settled composition changed (real-GPU capture if bloom can't render in-env).
6. Real Policies legal copy, real About copy, batching, Fly deploy — all still yours.
