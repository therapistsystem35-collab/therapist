# Home Part 2 — Medical therapist theme modernization: recon findings & design proposal

Date: 2026-07-21 · Read-only phase. Scope: everything below/around the hero in
`home.blade.php`, non-loader/non-scene rules in `home.css`, all of
`home-content-theme.css`, `home-plans.css`, `home-plans.js` (ARIA only), and the
plans partial `partials/public-subscription-plans.blade.php`.

Locked and untouched by every proposal here: `public/js/vendor/*`,
`home-workspace*.js`, the hero's visual behavior (including the `.tl-hero` /
`.tl-hero__*` / `.tl-fallback-room*` visuals), the loader markup + noscript block
in the blade, `home-loader.js`, and the loader rules in home.css
(`812–872`, `1875–1884`, `2076–2080`).

**Cross-page caution discovered during recon:** `home.css` is also linked by
`about`, `contact`, and `policies` (it carries `:root` tokens, nav, buttons,
footer). All three sibling pages set their own `body`-class background at the
top of their page CSS, so changing the plain `body` background in home.css only
affects `/home` — but any change to the `:root` token block, `.tl-nav`,
`.tl-btn`, or `.tl-footer` is a four-page change. Flagged per item below.

---

## 1. Section inventory (below hero, DOM order)

| # | Section | Purpose | Current treatment | Medical read |
|---|---|---|---|---|
| 0 | `.tl-cinematic-destinations` (blade 165–184) | Accessible mirrors of the 3D scene's Policies/About/Contact destinations; sr-only on desktop, visible card stack in mobile static mode | White cards, blue/green left border | Neutral — a11y infrastructure tied to the scene; copy in scope, layout behavior effectively scene-coupled (treat as hands-off except copy) |
| 1 | `#features` (blade 262–317) | 3 pillars: Connect / Organize / Support, + "Physiotherapy first" availability notice, + link-mark SVG | Page-bg `#EBF5EE`, white cards, blue icon tiles, green capability chips | **Generic SaaS.** Pillar names fit any CRM; the availability notice is the only physio signal. Icons: link, folder-check, heart-hand |
| 2 | `#how-it-works` (blade 319–353) | 3 numbered steps joined by a green "care path" line | White band, blue step nodes, green icon tiles | Mostly generic; the care-path line is a good clinical metaphor but visually subtle |
| 3 | `#benefits` (blade 355–384) | Split value: For patients / For therapists | Solid Medical Blue band, two white panels | **Strongest medical section** — stethoscope + user-heart icons, patient/therapist framing |
| 4 | `#privacy-and-trust` (blade 386–418) | Access-boundary story: shield intro + 3 cards | White band containing a page-bg panel, green icon tiles | Medical-adjacent in copy ("clinical record"), visually generic |
| 5 | `#plans` (partial) | Billing-period toggle + plan cards | Page-bg band, white cards, blue prices, green badges | Generic SaaS pricing |
| 6 | `.tl-section--cta` (blade 422–441) | Final conversion | Solid Medical Blue band, white/outline buttons | Generic |
| 7 | Footer (partial) | Links + copyright | Centered plain text on body bg | Generic (shared component) |

Existing section rhythm is already palette-driven and good:
`#EBF5EE → white → blue → white → #EBF5EE → blue`. No restructuring needed —
the gap is iconography, micro-copy, and a handful of off-palette leftovers.

Heading outline of the full page:

```
h1  Run your practice. Keep care connected.        (hero copy card)
  h2 Policies / h2 About Us / h2 Contact           (sr-only cinematic destinations)
  h2 Essential practice tools, connected around care.
      h3 Connect · h3 Organize · h3 Support
  h2 A clear path from activation to progress.
      h3 Invite and connect · h3 Organize the practice · h3 Keep care moving
  h2 Useful context for patients. A clearer workflow for therapists.
      h2 The right care information in one place.      ← violation (should be h3)
      h2 Clinical work that stays organized.           ← violation (should be h3)
  h2 Clear access boundaries keep the workspace understandable.
      h3 Intentional patient access · h3 Complete practice context · h3 Recognizable account activation
  h2 Plans designed around the way your practice works.
      h3 <plan names>
  h2 Bring your therapy practice workflow into one clear space.
```

Confirms audit §3.5: the two Benefits `tl-panel` cards use `<h2>` (blade
`home.blade.php:366` and `:376`) under the section's own `<h2>` (`:358`).
Everything else is correct.

**CSS selectors that must follow the h2→h3 fix** (mechanical item 3):
- `home.css:907` (`.tl-panel h2` in the display-font group) and `home.css:1110`
  (size group)
- `home-content-theme.css:108` (`.tl-content-theme .tl-panel h2` in heading
  group), `:378` (panel-specific size), `:827` (600px media size)

Plan: add `.tl-panel h3` alongside (or replace, since no other `tl-panel h2`
exists anywhere) in those five selector groups. No other page uses `tl-panel`.

---

## 2. Color audit

### 2.1 On-palette (no action)
`#207FBF`, `#4CAF93`, `#EBF5EE`, `#FFFFFF`, `#1F2A37`, `#6B7280`, and every
`rgba()` built from 32/127/191 (blue), 76/175/147 (green), 31/42/55 (text), or
255/255/255 (surface). `color-mix()` uses derive from palette vars — fine.

### 2.2 Neutral / palette derivations (no action, keep)
- `--tl-blue-dark #1B6EA5`, `--tl-green-dark #2B7359` — darkened primary/accent
  (hover + AA-contrast shades). Derivations, keep.
- `--tl-pale-blue #EAF5FA`, `--tl-pale-green #EAF7F2` — tints of blue/green.
- `--tl-input-border #D1D5DB`, `--tl-content-border #e5e7eb`
  (home-content-theme.css:15), `--tl-about-border/faint` equivalents — neutral
  gray derivations, allowed. Optional consolidation only.
- `rgba(246,248,247,…)` family (= `--tl-ivory`) in nav/hero ambient — neutral
  near-white. Nav is shared 4 pages → leave in this task.
- `--tl-danger #DC2626` — declared, zero uses on the public pages. Semantic
  reserve (never decorative). Keep the token.

### 2.3 Scene-exempt (hero fallback room — proposing zero diffs)
All the wood/floor/charcoal literals live exclusively inside `.tl-fallback-room*`
(home.css 506–791 and the 767px block 1541–1612): `#c89a72`, `#8d6548`,
`rgba(183,137,97…)`, `rgba(139,101,72…)`, `rgba(141,103,75…)`,
`rgba(111,84,63…)`, `rgba(78,56,38…)`, `rgba(217,204,190…)`,
`rgba(203,191,177…)`, `rgba(241,237,229…)`, `rgba(248,247,243…)`,
`rgba(38,54,59…)`, and the furniture grays (`rgba(157–221, …)` family). These
are representational colors for the therapy-room mock (desk, floor, chairs,
bezel) that mirrors the locked 3D scene. Recoloring them would desync the
fallback from the scene. **Proposal: exempt as part of "the hero's visual
behavior."** Same for the hero background stops `#f8f8f4`/`#eef2ee`
(home.css:425–428).

### 2.4 Off-palette — replacement proposals (the actual worklist)

| # | Value | Where | Proposal |
|---|---|---|---|
| C1 | `#f8f8f4 / #f3f5f2 / #eef2ef` | `body` gradient, home.css:49–52 | `linear-gradient(180deg, #FFFFFF 0%, var(--tl-page-bg) 100%)` (keep the two blue/green radial tints). Only `/home` renders this (siblings override) |
| C2 | `rgba(15, 23, 42, 0.2)` | copy-card shadow, home.css:888 | `rgba(31, 42, 55, 0.2)` (navy-alpha; visually identical) |
| C3 | `rgba(18, 68, 101, 0.18)` | CTA primary button shadow, home-content-theme.css:665 | `rgba(27, 110, 165, 0.18)` (blue-dark alpha) |
| C4 | `#9ca3af` ×3 | home-plans.css:159 (strikethrough price), :183 (monthly note), :197 ("Not offered") | `var(--tl-text-secondary)` — also fixes weak contrast on readable text |
| C5 | Unused tokens `--tl-wood`, `--tl-walnut`, `--tl-floor`, `--tl-charcoal`, `--tl-soft-gray`, `--tl-ivory`, `--tl-blue-soft` | home.css:9–20 — grep shows **zero `var()` uses** of any of them across all public CSS/views (`--tl-green-soft` has 5 uses and stays) | Delete the dead declarations (shrinks the token block to what's real). `--tl-danger` stays as semantic reserve |

Consolidation (mechanical item 1): repeated literals in scope files that already
equal an existing token get re-pointed at it (e.g. `rgba(32,127,191,0.07)` →
`var(--tl-blue-tint)` where it appears verbatim). No new theme file; the
existing `:root` block in home.css remains the single token layer.

---

## 3. Typography audit — everything below 0.8125rem

Uppercase kickers with wide letter-spacing exist throughout (`.tl-kicker` at
0.18em/0.13em spacing, plan/meta labels at 0.08–0.14em), so the audit's
**0.75rem absolute floor for uppercase-kicker-style text** is justified; plain
readable text gets the 0.8125rem floor.

| # | File:line | Selector | Current | Style | Proposed |
|---|---|---|---|---|---|
| T1 | home.css:178 | `.tl-kicker` | 0.78 | uppercase, ls 0.18em | keep (≥0.75 kicker floor) |
| T2 | home.css:1011 | `.tl-cinematic-destination__kicker` | 0.72 | uppercase, ls 0.15em | **0.75** |
| T3 | home.css:1660 | same, ≤767px | 0.62 | uppercase | **0.75** |
| T4 | home.css:1666 | `.tl-cinematic-destination > p`, ≤767px | 0.76 | body text | **0.8125** |
| T5 | home.css:1673 | `.tl-cinematic-destination a`, ≤767px | 0.78 | link text | **0.8125** |
| T6 | home.css:1736 | `.tl-copy-card .tl-kicker`, ≤767px | 0.68 | uppercase, ls 0.14em | **0.75** (copy-card content is in scope per task; pure CSS, no scene impact) |
| T7 | content-theme:101 | `.tl-content-theme .tl-kicker` | 0.78 | uppercase, ls 0.13em | keep |
| T8 | content-theme:344 | `.tl-step__node` (01/02/03 badge) | 0.75 | w800, ls 0.08em | keep (at floor) |
| T9 | content-theme:516 | `.tl-plan-card__label` | 0.74 | uppercase | dead CSS (see §6 removals) — else 0.75 |
| T10 | content-theme:535 | `.tl-plan-card__badge` | 0.76 | badge | dead CSS — else 0.8125 |
| T11 | home-plans.css:27 | `__billing-label` | 0.72 | uppercase, ls 0.12em | **0.75** |
| T12 | home-plans.css:128 | `__badge` ("Active") | 0.72 | uppercase pill | **0.75** |
| T13 | home-plans.css:183 | `__price-monthly` | 0.78 | body text | **0.8125** (+C4 color) |
| T14 | home-plans.css:241 | `__discount-expiry` | 0.75 | body text, not uppercase | **0.8125** |
| T15 | home-plans.css:253 | `__meta-label` | 0.72 | uppercase, ls 0.08em | **0.75** |

(T3/T4/T5 sit in the mobile static-mode destination cards — visible UI, not
sr-only, so they're real fixes.)

---

## 4. Plans toggle — downgrade to `aria-pressed` buttons

Confirmed current state: container `role="tablist"` + `aria-label` (blade
partial :36–40), buttons `role="tab"` + `aria-selected` (:42–48), and
`home-plans.js:147–148` re-applies `role="tab"`/`aria-selected` on every
re-render. No arrow-key handling, no `tabpanel`, no `id`/`aria-controls`
anywhere — the tab semantics are a lie to screen readers. Downgrade plan
(audit's "simpler, honest" option):

**Blade (`public-subscription-plans.blade.php`)**
- Container div: `role="tablist"` → `role="group"` (keeps the `aria-label`
  valid on a `<div>`).
- Buttons: drop `role="tab"`; `aria-selected="…"` → `aria-pressed="…"`.

**JS (`home-plans.js` `renderToggle()`)**
- Delete `button.setAttribute('role', 'tab');`
- `aria-selected` → `aria-pressed` (same true/false logic).
- Click handler, `--active` class, and render flow unchanged — zero visual or
  behavioral difference.

**CSS re-anchoring: none needed.** Grep confirms no `[role=…]` selectors exist
in any public CSS; all styling hangs off
`.tl-public-plans__billing-toggle-btn(--active)`.

Native `<button>`s already give correct Tab/Enter/Space keyboard behavior, so
no key handlers are added.

---

## 5. Medical identity gap analysis — ranked design proposal

Diagnosis: the page's *copy* says physiotherapy; its *visuals* say generic SaaS.
The palette rhythm is already clinical — the misses are (a) no physio signal in
the first screen beyond one kicker, (b) interchangeable pillar icons/names,
(c) the one unmistakably medical motif on the page (stethoscope, care path,
"Physiotherapy first") each appears exactly once and small.

Every copy change is quoted verbatim for approval. Ranked by impact-per-effort:

### D1 — Hero copy-card kicker names the discipline (S, high impact)
The first legible words on the page are the kicker. Copy change:
- Before: `For modern therapy practices`
- After: `Physiotherapy practice management`
CSS-free, one blade line (`home.blade.php:147`). No hero visuals touched.

### D2 — Section kickers become clinical anchors (S, high impact)
Kickers set the vocabulary of every section. Copy changes, verbatim:
- Features (blade:264): `Features` → `Clinical toolkit`
- How it works (blade:321): `How it works` → `The care pathway`
- Plans (partial:27): `Plans` → `Practice plans`
- Unchanged: `Benefits`, `Privacy and trust`, `Start a conversation`.

### D3 — ECG pulse motif on the care path + section dividers (M, high impact)
The single most recognizable "medical" visual primitive. Two placements:
1. The workflow `.tl-care-path` line (currently a flat 2px green rule) becomes
   a repeating inline-SVG ECG trace (Healing Green on white), static by
   default — no animation, so no reduced-motion concern.
2. The existing `.tl-link-mark` SVG in the Features/CTA headings gets a small
   pulse-blip added to its center path (one extra `<path>`, same palette).
All inline SVG in the blade + `tl-` prefixed CSS; no new JS, no images.

### D4 — Physio-specific feature-card icons (M, medium-high impact)
Replace the two most generic sprite symbols (used only below the hero):
- `#tl-icon-link` (Connect card) → a WhatsApp-style message bubble with a
  heart/plus (`tl-icon-message-care`) — the card is literally about WhatsApp
  activation.
- `#tl-icon-folder-check` (Organize card) → clipboard with pulse line
  (`tl-icon-clipboard-pulse`) — clinical record, not file storage.
- Keep `heart-hand`, `stethoscope`, `user-heart`, `shield-lock` (already right).
New symbols added to the existing inline sprite, same 24px stroke style.

### D5 — "Physiotherapy first" notice promoted to a discipline badge row (S, medium impact)
The availability notice (blade:278–284) is the page's clearest physio claim but
is styled as a generic info callout. Restyle (CSS only, same markup): Healing
Green accent border + stethoscope icon instead of the ⓘ info icon, and bold the
discipline line. Copy change in the same block:
- Before: `TheraLink is launching first for physiotherapy practices. The platform is designed to expand across therapy disciplines as additional modules become available.`
- After: `TheraLink is built for physiotherapy clinics first — appointments, cases, sessions, and progress in one clinical record. More therapy disciplines will follow.`

### D6 — Trust strip above the footer CTA (M, medium impact)
Three short, *true* claims (all already stated on the page/policies) as a quiet
single-row strip on `#EBF5EE` before the CTA band, `tl-trust-strip`:
`Role-based access` · `Patients see only what you share` · `Your practice owns its records`
No certification logos, no invented badges. New markup + ~40 lines CSS.

### D7 — Nav tagline (S, low-medium impact) — **cross-page: touches shared nav partial**
A muted `Physiotherapy practice management` line under/beside the logo. Honest
caveat: the nav partial and `.tl-nav` CSS are shared by about/contact/policies,
which the task frames as a separate cross-page effort. Recommend **deferring**
unless you want the 4-page change now.

### D8 — Removals / simplification (S, medium impact — see §6)
Dead CSS out, dead tokens out (C5). Less noise, smaller file, and the token
block ends up describing only the real palette.

**Recommended package: D1 + D2 + D5 + D8 (all S) + D3 + D4 (the two M items).
Defer D7. D6 optional.**

---

## 6. Removal candidates (dead code found during recon)

Grep across all views + app code shows these classes are referenced **nowhere**
(leftovers from a pre-`tl-content-theme` homepage iteration):

- home.css: `.tl-card--pricing` (1193), `.tl-card--featured` (1200),
  `.tl-plan-label` (1207), `.tl-price` (1216), `.tl-about`/`.tl-about__accent`
  block (1224–1263; distinct from the about *page's* `tl-about-*` classes,
  which live in about.css), `.tl-section--value` (1291), `.tl-value-grid/card`
  (1295–1336), `.tl-trust-grid/card/badge/quote/attribution` (1338–1394),
  `.tl-faq*` (1396–1464), `.tl-pricing-grid` (grid group 1115–1122 — remove
  from the selector list only), plus their responsive mentions (1515–1529,
  1837–1839).
- home-content-theme.css: `.tl-plan-grid*` (471–495) and `.tl-plan-card*`
  (497–617, plus :81 width rule and :801–804 media rule) — superseded by
  `tl-public-plans__*` in home-plans.css.
- `.tl-notice` (home.css:239) is also unused but is documented as the canonical
  reusable callout — **keep** unless you say otherwise.

Roughly 330 lines of CSS gone; zero rendered pixels change (verified by class
grep, will re-verify with rendered-HTML grep in Phase 3).

---

## 7. Phase 2 mechanical checklist (pre-approved items, restated)

1. Palette: C1–C5 (§2.4) + literal→token consolidation in scope files.
2. Type floor: T2–T6, T11–T15 (§3); T9/T10 vanish with dead-CSS removal if D8
   approved, else raised.
3. Benefits `h2`→`h3` in blade + the five CSS selector groups listed in §1.
4. Plans toggle downgrade per §4.

Constraints honored: raw `@media` only at existing breakpoints; hover gated
behind `(hover: hover) and (pointer: fine)`; reduced-motion additions go into
the existing blocks; `tl-` prefixes; no new JS deps; no script-order changes;
no test runs; no commits.
