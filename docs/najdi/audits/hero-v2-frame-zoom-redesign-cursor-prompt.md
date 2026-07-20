# TheraLink — Hero v2: Frame-Zoom Cinematic Redesign (Coding Agent Task)

> Save to: `docs/najdi/audits/hero-v2-frame-zoom-redesign-cursor-prompt.md`
> Scope: redesign the hero scroll so the camera zooms into each of three wall frames, with content appearing *inside* the frame (Policy / About Us / Contact Us), the middle chapter cards removed, plus chair-clip and lighting fixes, a clearer "link between therapist and patient," and stylized seated figures on the two chairs.

---

## 0. Read this first — what this is, and the two non-negotiables

This is a **v2 redesign of chapters 2–6**, not a polish tweak. It reopens the camera choreography (Phase 5), motion (Phase 6), the copy cards (Phase 7), and the frame semantics (Phase 8) of a hero that is otherwise finished. **Recommended: ship the current hero first, then run this as v2.** The two small fixes below (chair clipping, lighting) are safe to bank anytime; the frame-zoom rebuild is a real project — treat it as such.

**Two non-negotiables that override any literal reading of the scenario:**

1. **Frame content is a DOM overlay, NOT WebGL text.** The heading/line/button that appears "inside" each frame must be a real HTML element positioned over the frame's on-screen location as the camera zooms — so it looks embedded but stays crisp, reflows, is screen-reader accessible, and is search-indexable. **Never render the copy as a texture baked into the 3D frame** (that kills SEO + accessibility on a marketing site). The frame provides the *visual housing*; the text is real DOM tracked to it.

2. **Desktop-first ("for pc"); mobile gets a graceful fallback.** The frame-zoom + overlay-tracking cinematic is a desktop experience. On mobile, tiny angled frames and per-frame overlay tracking read poorly — so mobile falls back to a simpler layout (keep the opening card; present Policy/About/Contact as normal stacked cards/links; use the settled poster for the scene). Do not force the full cinematic onto phones.

---

## 1. Preconditions (do NOT start until all hold)

1. **Current hero is shipped/settled** (Phases 1–8 + polish approved), or Najdi has explicitly chosen to redesign now.
2. **The three destination pages exist and resolve:** `/contact` (Track C), `/about`, `/policies` (from the site-pages task). If any 404, that page-creation work must run first — flag and stop.
3. **No other agent is mid-edit** in `home-workspace-scene.js`, `home-workspace.js`, or `home.blade.php`.
4. **This task SUPERSEDES** the standalone frame-emphasis task and the frame-portal phase of the site-pages task. Do not run those alongside it.

**You do not commit or push. Stop at every gate. Git is Najdi's.**

---

## 2. Hard constraints

- **DOM-overlay for frame content** (per §0.1) — real HTML tracked to each frame's projected screen position; never baked WebGL text.
- **Desktop-first + mobile fallback** (per §0.2).
- **Frame destinations:** frame 1 → **Policies** (`/policies`), frame 2 → **About Us** (`/about`), frame 3 → **Contact Us** (`/contact`). Each shows a heading + one line + a button/link to its page.
  - *Marketing flag (state once, then proceed as Najdi directed):* repurposing the frames from feature concepts to nav destinations means the scroll no longer sells the product. Najdi has chosen this; note it in the report but implement as directed. Ensure the product story still lives somewhere (the opening card + the final reveal copy).
- **Accessibility:** the three pages must also be reachable via real navbar/footer `<a href>` links (the DOM-overlay buttons are diegetic but must be real, focusable links; keyboard + screen-reader users must reach every page).
- **Palette tokens only; care-path stays the only saturated glow; 90/10 holds.** New lighting/detail and avatars are matte and on-token — no second emissive element.
- **Avatars are stylized, not detailed** (per Phase 5 below) — the scene is procedural (primitives), and detailed low-poly humans read as mannequins and cheapen the scene. Abstract seated presence is the default; detailed figures only if explicitly approved at that gate.
- **Camera WILL change here** (this is the redesign) — but re-verify the care-path still occludes correctly and nothing clips through the new zoom moves.
- **Docker only. No new dependencies.** No commit/push. Gated.

---

## 3. Phase 1 — Recon + design reconciliation (READ-ONLY. STOP GATE.)

Do not edit. Report:
1. Current chapter structure (the six beats), which cards belong to which, the camera keyframes, and the care-path route/anchors.
2. The three frames: geometry, positions, current labels (Connect/Organize/Support), and the wall-chapter copy.
3. **The chair-desk clipping:** locate the patient chair and desk geometry and confirm the intersection (visible in reference stills) — report the positions and the fix (pull the chair out / reseat it) without disturbing the care-path anchors or camera framing.
4. The current lighting rig (key/fill/rim, exposure, AO) and where "more room detail" could be added on-token (wall/desk texture, a motivated window, trim) without a second glow.
5. **Avatar feasibility:** confirm the scene is procedural (no imported models); propose a **stylized seated-form** approach for patient + therapist (simplified low-poly presence, matte, on-token) and explicitly flag the mannequin risk of detailed figures. Recommend abstract.
6. Confirm `/policies`, `/about`, `/contact` all resolve.
7. **Propose the new scroll map:** opening card (kept) → zoom to frame 1 (Policy) → frame 2 (About) → frame 3 (Contact) → final pull-back reveal (two chairs + avatars + care-path as the link). Which existing cards get deleted, and the desktop DOM-overlay mechanic + the mobile fallback layout.

**STOP.** Present the new scroll map, the DOM-overlay + mobile-fallback plan, the chair-fix, the lighting/detail plan, and the avatar recommendation. **Wait for Najdi to confirm: (a) frames-as-nav, (b) avatars abstract vs detailed, (c) proceed now vs defer.** Do not implement until confirmed.

---

## 4. Phase 2 — Safe fixes first: chair clipping + lighting/detail (STOP GATE)

These are low-risk and independent of the redesign — bank them first.
- **Chair-desk clipping:** reseat the patient chair so it no longer intersects the desk, preserving the two-chairs-facing arrangement and the care-path anchors.
- **Lighting & detail:** warm/directional key with clearer falloff; add on-token room detail (subtle wall/desk material texture, optional motivated window) — matte, no second glow, care-path stays the jewel. Keep the Phase 3/4 grade intact; re-tune exposure only if needed.

**STOP.** Show before/after stills (enter + a mid beat + final). Wait for approval.

---

## 5. Phase 3 — Camera + chapter restructure (STOP GATE)

- Keep the **opening card** (beat 1) unchanged.
- **Delete the middle chapter cards** (the current chapters 2–4 copy cards).
- Add three **frame-zoom camera moves**: dolly/zoom to frame 1, then 2, then 3, each bringing the frame near-fullscreen at a readable, near-perpendicular angle (so the DOM overlay sits square, not skewed).
- End with the **final pull-back reveal** (chairs + care-path; avatars added in Phase 5).
- Tie moves to ScrollTrigger scrub with the existing damping; keep motion weighted (reuse the approved easing approach — camera on damping, no double-ease).

**STOP.** Full-scroll `?nopost` recording at 1440. Confirm care-path still occludes correctly and nothing clips through the new moves. Wait for approval.

---

## 6. Phase 4 — DOM-overlay frame content (STOP GATE)

- For each frame, a real HTML content block (kicker + heading + one line + a focusable button/link) pinned to the frame's **projected screen position**, appearing/fading as the camera settles on that frame and clearing as it moves on.
  - Frame 1 → Policies (button → `/policies`), Frame 2 → About (`/about`), Frame 3 → Contact (`/contact`).
- Real, crisp, accessible text — never baked into WebGL. Buttons are real `<a>` links.
- **Mobile fallback:** no per-frame overlay tracking; present the opening card + the three destinations as stacked cards/links, and the scene as the settled poster or a simplified static view.
- Handle drift/jitter: the overlay must track smoothly at the settled zoom; if it can't hold at steep angles, tune the camera to settle more perpendicular rather than letting the text skew.

**STOP.** Show each frame's content at 1440 + the mobile fallback; confirm buttons navigate to the right pages and are keyboard-focusable. Wait for approval.

---

## 7. Phase 5 — Care-path as link + stylized avatars (STOP GATE — the risk gate)

- **Care-path re-read as the link between two people:** adjust so the glowing path visibly connects the patient chair and the therapist chair (the "sign of link between therapist and patient"), not just an abstract arc. Route stays on-token, single jewel, no second glow.
- **Avatars — stylized, default abstract:** add a simplified seated **patient** figure and **therapist** figure on the two chairs. Start with **abstract low-poly presence** (soft simplified seated forms, matte, on-token) — enough to read as "two people in a care relationship," not detailed characters. Detailed/realistic figures only if Najdi explicitly approves at this gate (with a clear warning that they risk reading as mannequins in a procedural low-poly scene).
- The final reveal composition: chairs facing, two seated figures, care-path linking them, plinth still present.

**STOP.** Show the final reveal at 1440 + mobile. **This is the gate to judge hardest** — if the avatars read as crude/creepy, stop and switch to more abstract forms rather than adding detail. Wait for approval.

---

## 8. Phase 6 — Full re-verify + FINAL REPORT (STOP GATE)

- **Browser walkthrough** at 375/768/1440: full desktop scroll (opening → 3 frame zooms → final reveal); mobile fallback; every frame button navigates correctly; navbar/footer links still reach all pages; care-path occludes correctly; no clipping through any move; zero console/page errors.
- **Accessibility check:** keyboard-tab through the frame buttons and nav; confirm all three pages are reachable without a mouse and the frame text is real DOM (view-source / accessibility tree).
- `node --check` on touched JS; new pages render error-free. **No full PHP suite** (baseline invalid) — defer to batch time.
- **Poster:** if the settled composition changed, re-capture the settled-frame poster (real-GPU capture if bloom can't render in-environment — flag it).
- **FINAL REPORT (the deliverable):** the new scroll map; cards removed; frames relabelled + their destinations; DOM-overlay approach + mobile fallback; chair-fix; lighting/detail changes; care-path-as-link; avatar approach chosen; every file changed; accessibility confirmation; the marketing note (frames now nav, not product story); and what remains for Najdi (real Policies legal copy, real About copy, poster capture, batching, Fly deploy).

**STOP.** Present the final report. **Do not commit or push.** Najdi decides batching.

---

## Rules

- **DOM-overlay content, never baked WebGL text.** Real, crisp, indexable, accessible; buttons are real links.
- **Desktop-first; mobile falls back** to stacked cards/links + poster — no forced frame-zoom on phones.
- **Frames → Policies / About / Contact** as directed; product story must still live in the opening card + final reveal (marketing note in report).
- **Accessibility:** navbar/footer links reach all pages; frame buttons keyboard-focusable; pages reachable without JS/WebGL.
- **Avatars stylized/abstract by default;** detailed figures only on explicit approval, with the mannequin-risk warning. Judge the avatar gate hardest.
- **Care-path stays the single jewel;** new lighting/detail and avatars are matte, on-token, no second glow; 90/10 holds.
- **Camera changes are in scope here,** but re-verify care-path occlusion + no clipping after every move.
- **Bank the safe fixes first** (chair clip + lighting) so they're not hostage to the big rebuild.
- **Supersedes** the frame-emphasis + frame-portal tasks; don't run them alongside.
- **Docker only; no new dependencies. Verify in the browser** at every gate. **Never commit, never push.** Flag scope creep. **End with the FINAL REPORT.**
