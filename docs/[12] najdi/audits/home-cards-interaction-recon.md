# Home cards & plans — detail, depth & interaction recon

Date: 2026-07-21. Gate: Phase 0 + Phase 1 only. No implementation was
performed. The application was already running, so the live `/home` response
was inspected read-only; no container was started or changed and no test or
Artisan command was run.

The worktree was already dirty before this recon, including all existing home
scope files. Those changes are treated as the current Part 2 baseline and were
not modified. This document is the only file added by this phase.

## Phase 0 — render verification

The live route returned HTTP 200 and links the stylesheets in cascade order
`home.css`, `home-content-theme.css`, then `home-plans.css`
(`resources/views/public/home.blade.php:13-15`). Its rendered markup contains
the three editorial steps, both current plan cards, and the closing CTA. The
findings below therefore combine rendered-markup evidence with the exact rule
that wins in the source cascade.

| Item | Finding | File-and-line evidence |
|---|---|---|
| V-DARK | **SHIPPED.** The closing band is deep ink `#12202E`, not flat Medical Blue. | `home-content-theme.css:27` defines `--tl-ink: #12202E`; `:78-83` applies it as `.tl-section--cta` background. The section is present at `home.blade.php:248-261`. |
| Serif plan prices | **SHIPPED.** The amount uses the existing display serif, not the body sans. | `home.css:32-33` keeps `--tl-font` and defines the separate `--tl-display`; `home-plans.css:133-140` applies `font-family: var(--tl-display)` to `__price-amount`. The live response renders `$15` and `$30` inside that class. |
| Price-line cuts | **SHIPPED, with an important wording distinction.** The old separate `for 1 month` row and duplicated `$15 / month` monthly-note row are gone. The intended single statement still visually reads `$15 / month`: `$15` amount + `/ month` qualifier on one `<p>`. `1 month` remains only in the unavailable-state sentence, where it is functional rather than a duplicate price line. | Blade single statement: `public-subscription-plans.blade.php:77-85`; JS mirror: `home-plans.js:70-80`. Old `__price-period` and `__price-monthly` classes have no scoped-file matches. Unavailable copy is Blade `:70-74` and JS `:60-66`. The approved Part 2 after-state explicitly called for one `$15 / month` statement (`home-part2-luxury-recon.md:113-119`). |
| V-CARDS editorial rows | **SHIPPED.** How it works is three hairline-separated editorial rows, not bordered white cards. | Markup is numeral + body only at `home.blade.php:203-225`. `home-content-theme.css:140-176` gives the group and rows top/bottom hairlines, two-column editorial layout, and serif green numerals; there is no row background, radius, card border, or row shadow. |
| V-SHADOW | **SHIPPED.** Layered shadows are defined and consumed. | Three-layer base and hover tokens: `home-content-theme.css:19-26`; billing toggle consumes base at `home-plans.css:33-42`; plan cards consume base at `:85-96` and hover at `:222-227`. |
| V-BORDER | **SHIPPED.** Eight-percent ink hairlines are applied. | Token: `home-content-theme.css:18`; section boundaries `:72-76`, workflow rows `:141-152`, split `:193-195`, and CTA trust rule `:279-283`; plan toggle/card/price dividers at `home-plans.css:33-50`, `:85-95`, and `:111-115`. |

**Phase 0 bug fold-in:** none. All approved Part 2 items named in this gate are
present in source and in the live markup/cascade. A stale browser asset cache is
possible because the linked CSS URLs are not visibly versioned, but this recon
found no source or served-markup evidence that an approved item failed to ship.
That is an inference, not a diagnosed cache defect.

## Phase 1A — richer plan cards

Current data contract: the controller passes the active-only preview payload
(`app/Http/Controllers/PublicSite/HomeController.php:13-17`). The service owns
public sorting and exposes name, description, live price, patient/storage
limits, discounts, and period totals
(`app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php:27-45,
:48-63, :77-89, :160-192`). The live response currently contains:

- Starter — `$15 / month`; up to 50 patients; 1.0 GB storage.
- Basic — `$30 / month`; up to 150 patients; 3.0 GB storage.

These are observations, not implementation constants.

### A1 — curated four-row feature list (M, recommend)

Convert the existing limits sentence into the first checked feature row, then
add three concise product-capability rows. This preserves the required limits
line without repeating the same numbers elsewhere in the card:

**Starter (current live example)**

1. `Up to 50 patients · 1.0 GB storage` — both values remain payload-rendered.
2. `Appointments and patient records`
3. `Cases and session notes`
4. `Progress tracking and reports`

**Basic (current live example)**

1. `Up to 150 patients · 3.0 GB storage` — both values remain payload-rendered.
2. `Appointments and patient records`
3. `Cases and session notes`
4. `Progress tracking and reports`

**Any contact/custom tier** keeps its payload-sensitive existing first line,
`Capacity and storage tailored to your clinic.`, followed by the same three
capability rows. Those shared capabilities are sourced from the locked home
copy (`home.blade.php:150, 214-222, 240-241`), not invented tier entitlements.
The existing `#tl-icon-check` symbol (`home.blade.php:187-190`) is sufficient;
no new icon asset is needed.

Craft/noise verdict: **craft**. Four scan-friendly rows restore substance while
avoiding the old description + limits grid + duplicated checklist stack. It
does not claim capability differences the payload cannot substantiate.

### A2 — Basic as a quiet marketing recommendation (S, recommend)

Add a visible `Recommended` eyebrow to the canonical `Basic` tier, a 2px Medical
Blue top accent, and a blue-derived hairline border. At `min-width: 1080px`, use
only a `scale(1.015)` resting emphasis; no scale on smaller breakpoints. The
card remains in normal grid order and equal in content. This is a local
presentation mapping by exact plan name; if `Basic` is absent, no tier is
recommended. It must never inspect or label `is_active` and must never emit
`ACTIVE`.

Craft/noise verdict: **craft**, provided the label stays typographic and the
scale stays nearly imperceptible. A filled ribbon, badge pile, or “most popular”
claim would be unsupported noise.

### A3 — price hierarchy refinement (S, recommend)

Keep the shipped serif amount and single statement. Increase the gap between
the amount and qualifier slightly, keep the qualifier on the baseline, and
place the discount treatment directly below the statement with 10–12px
separation. A discounted state remains exactly: struck base total + serif
discounted total + one period qualifier + the existing honest discount label
and expiry. No monthly-equivalent line returns.

Craft/noise verdict: **craft**. It clarifies the existing hierarchy and adds no
new information.

### A4 — internal rhythm (S, recommend)

Use five deliberate zones inside each card:

1. Header — recommendation eyebrow (when present), then name; 8px internal gap.
2. Price — 20–24px below header; single price statement; discount immediately
   below it.
3. Divider — one `--tl-hairline`, 18–20px breathing room on both sides.
4. Features — four rows, 11–12px row gap, restrained 16px checkmarks.
5. CTA — `margin-top: auto`, 24–28px above, full width as today.

The current price block's top and bottom borders become one intentional divider
after pricing, preventing a boxed-in “section within a card.”

Craft/noise verdict: **craft**. This is spacing discipline, not added chrome.

## Phase 1B — material depth and section craft

### B1 — tuned card material system (M, recommend)

Keep the shipped layered shadow and extend it rather than replacing the visual
language:

- Base card: existing `--tl-shadow-layered` plus `inset 0 1px 0
  var(--tl-card-highlight)`.
- Hover card: existing `--tl-shadow-layered-hover`, with the same inset line.
- Border: existing `--tl-hairline`; recommended card uses
  `--tl-card-accent-border`.
- Radius: keep the content-system 12px radius for card and toggle; buttons keep
  their approved 10px radius. Change the toggle's current `0.9rem` to 12px so
  the surviving surfaces share one geometry.
- Surface: approve a barely perceptible top-to-bottom blend from white to
  `--tl-card-surface-low`. It should read as material only beside a flat white
  swatch. If it reads visibly green, it is too strong.

New palette derivations proposed for explicit approval:

```css
--tl-card-surface-low: color-mix(in srgb, var(--tl-surface) 96%, var(--tl-page-bg));
--tl-card-highlight: rgba(255, 255, 255, 0.88);
--tl-card-accent-border: rgba(32, 127, 191, 0.34);
--tl-card-sheen: rgba(32, 127, 191, 0.055);
```

All four derive only from approved surface, background, and Medical Blue.
`--tl-card-sheen` is consumed only if C2 is separately approved.

Craft/noise verdict: **craft at these values**. Stronger gradients, blur, or
glow would become generic-SaaS noise.

### B2 — editorial-row micro-craft (S, optional)

The rows already shipped correctly and need no structural repair. On fine
pointers only, let the numeral move 3px inline over 250ms and transition from
green-dark to Medical Blue; deepen only the row's bottom hairline to a 16%
blue derivation. No row background, box, icon, or shadow.

Craft/noise verdict: **small craft gain**. Optional because the current static
editorial treatment is already successful; anything more would turn rows back
into cards.

### B3 — curated iconography decision (S, recommend “stay removed”)

Do not restore medical/physio icon tiles below the hero. The surviving sections
communicate care through precise nouns and editorial hierarchy; decorative
stethoscopes or joints would compete with that restraint and imply clinical
functionality not differentiated by plan. Restore only functional checkmarks
inside feature lists (A1), using the existing symbol.

Craft/noise verdict: **avoids noise**. The checkmarks earn their place as scan
aids; decorative medical tiles do not.

## Phase 1C — advanced interaction

### C1 — composed CSS card hover (S, recommend)

The current hover already lifts 3px, but its `transform` duration is only 120ms.
Refine it to 250ms with a restrained ease such as
`cubic-bezier(.2,.75,.25,1)`, lift at most 4px, move the hairline toward the
approved blue accent border, and use the shipped layered hover shadow. Apply
only inside `(hover: hover) and (pointer: fine)` and neutralize transforms and
transition time under `prefers-reduced-motion: reduce`.

Craft/noise verdict: **craft**. It makes the existing interaction coherent;
larger movement would feel promotional.

### C2 — pointer-tracking soft sheen, no tilt (M, recommend)

On plan cards only, use one pseudo-element with a soft radial highlight centered
on CSS custom properties `--tl-pointer-x/y`. Vanilla JS updates those two
properties through one coalesced `requestAnimationFrame` for the currently
hovered card. Opacity tops out with `--tl-card-sheen` (5.5% Medical Blue) and
returns to zero on pointer leave.

Guards: initialize only when both `(hover: hover) and (pointer: fine)` and
`(prefers-reduced-motion: no-preference)` match; bail if no plan cards or no
`requestAnimationFrame`; use passive pointer movement; cancel a pending frame
on teardown/media-query change. The pseudo-element is `pointer-events:none`.
No JS leaves a normal card, and no touch device receives sticky hover state.

Craft/noise verdict: **craft if nearly subliminal**. It provides the requested
JS-shaped premium response without moving content. It must be removed if the
highlight reads as a visible spotlight.

### C3 — 3D tilt (L, recommend skip)

A capped `rotateX/rotateY` implementation is technically feasible, but it
competes with the hero's real 3D behavior, complicates the recommended card's
resting scale, and makes pricing feel like a product tile. Do not implement it.

Craft/noise verdict: **noise for this page**.

### C4 — CTA arrow and shadow micro-interaction (S, recommend)

Within `.tl-content-theme` only, add a decorative inline arrow to the plan CTA
and closing primary `Request access` CTA. On fine-pointer hover, nudge it 3px
inline and deepen the already approved button shadow slightly; keep the button's
existing 1px lift. Do not add an arrow to `Sign in`, nav, or hero actions. Under
reduced motion, the arrow remains static and the shadow can change without
movement.

Craft/noise verdict: **craft**. It adds directional feedback to conversion
actions without changing locked words. Applying it to every button would be
noise.

### C5 — billing price-change transition (M, recommend)

Use the interaction layer to listen around billing-toggle activation and, after
the existing `home-plans.js` synchronous render, animate only the newly rendered
pricing and discount roots from `opacity: .35; translateY(3px)` to their static
state over about 220ms. Do not animate numbers by counting (currency and
discount semantics make that misleading). Feature rows and card height stay
stable. If Web Animations support is absent, bail and retain the current snap;
the toggle remains native and functional.

The listener follows the same fine-pointer and reduced-motion guards requested
for this task. Keyboard activation on a fine-pointer desktop receives the same
polish; touch remains static.

Craft/noise verdict: **craft**. A short crossfade communicates state change;
odometer numerals or card reflow animation would be noise.

### C6 — delivery: one new vanilla interaction file (S, recommend)

Create at most one file, `public/js/filament/public/home-interactions.js`, loaded
after `home-plans.js`. Keep `home-reveal.js` focused on one-shot GSAP scroll
reveals: it currently exits entirely when GSAP/ScrollTrigger or reveal targets
are absent (`home-reveal.js:9-15`), which is the wrong lifecycle for independent
card input. The new layer uses vanilla DOM, matchMedia, rAF, and optional Web
Animations only—no dependency and no business logic. `home-plans.js` remains a
pricing-markup mirror; no interaction behavior is added there.

Craft/noise verdict: **craft through separation and resilient fallback**. It
also keeps the existing reveal behavior and hero scripts untouched.

## Ranked package

Rank here means recommended implementation order (impact relative to effort),
while each item remains independently approvable.

| Rank | Item | Size | Recommendation | Craft or noise? |
|---:|---|:---:|---|---|
| 1 | A1 curated features | M | Approve | Restores meaningful substance; craft. |
| 2 | A4 internal rhythm | S | Approve | Makes added detail calm; craft. |
| 3 | B1 material system + derivations | M | Approve | Fixes flat-white-box read; craft at proposed values. |
| 4 | A2 Basic recommendation | S | Approve | Useful hierarchy; craft if quiet. |
| 5 | C1 composed card hover | S | Approve | Coherent tactile response; craft. |
| 6 | C5 billing transition | M | Approve | Makes a functional change legible; craft. |
| 7 | C2 pointer sheen | M | Approve | Advanced but restrained; craft only while subliminal. |
| 8 | A3 price refinement | S | Approve | Clarifies shipped hierarchy; craft. |
| 9 | C4 CTA micro-interaction | S | Approve | Directional polish; craft in limited scope. |
| 10 | B2 workflow row hover | S | Optional | Small craft gain; easiest item to omit. |
| 11 | B3 keep icons removed | S | Approve decision | Prevents decorative noise. |
| 12 | C6 new-file delivery | S | Approve with any C2/C5 interaction | Clean separation and fallback. |
| 13 | C3 3D tilt | L | **Skip** | Noise and interaction conflict. |

## Constraint and scope check

- Four content sections remain four; all Part 2 headlines and body paragraphs
  remain unchanged. Only approved feature/checkmark and recommendation-label
  presentation would be added.
- No new font, gold/metallic, photo, loop, library, Tailwind responsive utility,
  or more than one JS file.
- Raw media queries only. Hover/input effects are fine-pointer gated; motion is
  reduced-motion-safe; no-JS content stays visible and controls stay functional.
- Price, discount, patient-limit, and storage numbers remain live payload data.
- No vendor, `home-workspace*.js`, hero visual behavior, loader shell,
  `--tl-font`, typo column, or business/domain logic change is proposed.
- `home-plans.js` remains limited to its server-markup mirror. No commit, push,
  stage, or test run is part of this task.

## Approval sheet — Stop Gate 1

Phase 0 findings:

| ID | Finding | Status | Approve/acknowledge |
|---|---|---|---|
| P0-DARK | CTA is `#12202E` | SHIPPED | ☐ |
| P0-SERIF | Plan amounts use `--tl-display` | SHIPPED | ☐ |
| P0-PRICE | Old duplicate price rows are gone; one `$15 / month` statement remains by design | SHIPPED | ☐ |
| P0-CARDS | Workflow uses editorial hairline rows | SHIPPED | ☐ |
| P0-SHADOW | Layered shadows are applied | SHIPPED | ☐ |
| P0-BORDER | Hairlines are applied | SHIPPED | ☐ |
| P0-BUGS | Phase 0 bug fixes to fold in | **None** | ☐ |

Separately approvable Phase 1 items:

| ID | Proposal | Default recommendation | Approve |
|---|---|---|---|
| A1 | Four-row curated feature list; existing live limits become row one | Approve | ☐ |
| A2 | Quiet `Recommended` treatment on canonical Basic only | Approve | ☐ |
| A3 | Refine shipped single-price hierarchy/discount spacing | Approve | ☐ |
| A4 | Five-zone card rhythm and single divider | Approve | ☐ |
| B1 | Material depth system + four listed palette derivations | Approve | ☐ |
| B2 | Editorial-row numeral/hairline hover | Optional | ☐ |
| B3 | Keep decorative icons removed; checks only | Approve | ☐ |
| C1 | 250ms composed lift/border/shadow hover | Approve | ☐ |
| C2 | rAF pointer-tracking soft sheen; no tilt | Approve | ☐ |
| C3 | 3D tilt | **Skip** | ☐ |
| C4 | Scoped CTA arrow nudge + shadow bloom | Approve | ☐ |
| C5 | 220ms billing price/discount crossfade | Approve | ☐ |
| C6 | One new vanilla `home-interactions.js`; keep reveal isolated | Approve with C2/C5 | ☐ |

**Gate:** stop here. Phase 2 must implement only the explicitly approved IDs,
character-for-character where this document specifies labels or values.
