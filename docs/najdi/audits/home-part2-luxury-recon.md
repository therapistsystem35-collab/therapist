# Home Part 2 — Luxury Medical Redesign + Content Slimming: Recon (Phase 1, read-only)

Date: 2026-07-21 · Branch: `dev` · Guiding principle: luxury is subtraction.

Scope files confirmed: `resources/views/public/home.blade.php` (below-hero) +
`resources/views/partials/public-subscription-plans.blade.php`,
`public/css/filament/public/home.css` (non-loader/non-scene),
`home-content-theme.css`, `home-plans.css`, `home-plans.js`.

Locked, zero diffs: `public/js/vendor/*`, all `home-workspace*.js`, hero visual
behavior, loader markup + noscript block, `home-loader.js`, loader CSS
(home.css 812–872, 1875–1884, 2076–2080), the `--tl-font` declaration
(home.css:31).

Companion doc: `home-part2-theme-recon.md` (same date) holds the palette-literal
cleanup (C1–C5), dead-CSS inventory (~330 lines), and the plans-toggle
`role=tab`→`aria-pressed` downgrade. This doc does not re-gate those; where a
luxury item supersedes one of them I say so inline.

**Cross-page caution (re-confirmed):** `home.css` is linked by all four public
pages. Anything touching `:root` tokens, `.tl-kicker`, `.tl-btn*`, `.tl-nav*`,
or `.tl-footer` is a four-page change. Flagged per item.

---

## 1A. Content audit — the lean page

### Current below-hero inventory (full copy)

| # | Section | Copy (verbatim, abridged only where marked) |
|---|---------|---------------------------------------------|
| 1 | `#features` | Kicker "Features" + link-mark SVG. H2 "Essential practice tools, connected around care." P "TheraLink keeps day-to-day therapy practice work in one clear workspace, with focused access for patients where it supports their care." Availability card: "**Physiotherapy first.** TheraLink is launching first for physiotherapy practices. The platform is designed to expand across therapy disciplines as additional modules become available." 3 cards: **Connect** "Activate patient accounts through WhatsApp and give patients limited portal access to the care information prepared for them." + chips [WhatsApp activation, Patient portal] · **Organize** "Keep the operational details of care easy to find, from the next appointment to the complete clinical record." + chips [Appointments, Patient records, Cases, Sessions] · **Support** "Record progress over time and prepare reports that help the practice keep each course of care understandable." + chips [Reports, Progress tracking] |
| 2 | `#how-it-works` | Kicker "How it works". H2 "A clear path from activation to progress." P "Each step stays tied to a real part of the TheraLink workflow, without adding another disconnected tool." Steps: **01 Invite and connect** "Create the patient record, then use WhatsApp account activation to help the patient access their limited portal." · **02 Organize the practice** "Manage appointments, patient records, cases, and sessions as part of one organized clinical workflow." · **03 Keep care moving** "Track progress, prepare reports, and make the appropriate information available through the patient portal." |
| 3 | `#benefits` (blue band) | Kicker "Benefits". H2 "Useful context for patients. A clearer workflow for therapists." P "Each side sees the part of the care journey that helps them act, while the practice keeps the complete working record together." Panel **For patients / "The right care information in one place."**: "Limited portal access keeps the patient experience focused." / "Shared reports and progress information remain easy to revisit." / "WhatsApp activation makes the account-start process familiar." Panel **For therapists / "Clinical work that stays organized."**: "Appointments, records, cases, and sessions follow one workflow." / "Progress tracking keeps changes visible across the course of care." / "Reports can be prepared from the information already kept in TheraLink." |
| 4 | `#privacy-and-trust` | Kicker "Privacy and trust". H2 "Clear access boundaries keep the workspace understandable." P "The practice keeps the working clinical record, while patients receive limited portal access to the information made available to them." 3 cards: **Intentional patient access** "The portal is deliberately limited, helping patients focus on the care information prepared for them." · **Complete practice context** "Patient records, cases, sessions, reports, and progress remain available to the practice workflow." · **Recognizable account activation** "WhatsApp activation gives patients a clear route into their TheraLink account." |
| 5 | `#plans` | Kicker "Plans". H2 "Plans designed around the way your practice works." P "Only plans currently available from TheraLink are shown." Billing toggle. Per card: name, DB `desc`, badge "Active", price block ("$15" + "for 1 month" + "$15 / month"), limits grid (MAX PATIENTS "Up to 50" / STORAGE "1 GB"), checklist ("Up to 50 patients", "1 GB total storage"), CTA "Discuss this plan" |
| 6 | `.tl-section--cta` (blue band) | Link-mark SVG. Kicker "Start a conversation". H2 "Bring your therapy practice workflow into one clear space." P "Ask about TheraLink or sign in to continue with appointments, records, cases, sessions, reports, and progress tracking." Buttons "Request access" / "Sign in" |

### Redundancy map — every repeated claim, and the ONE proposed owner

| Claim | Appears today in | Proposed owner (only) |
|-------|------------------|-----------------------|
| WhatsApp activation | Features/Connect + chip, Step 01, Benefits patient bullet 3, Privacy card 3 | **Step 01** |
| Patient portal / limited access | Features/Connect + chip, Step 01, Step 03, Benefits headline+patient bullets, Privacy intro + card 1 | **Discretion section, patient column** |
| Appointments/records/cases/sessions in one place | Hero support, Features/Organize + 4 chips, Step 02, Benefits therapist bullet 1, Privacy card 2, CTA paragraph | **Step 02** (hero keeps its own line — hero is locked) |
| Reports + progress tracking | Features/Support + chips, Step 03, Benefits both panels, CTA paragraph | **Step 03** |
| Physiotherapy-first | Hero body, availability notice | **Hero only** (already locked in) |
| Complete record stays with the practice | Benefits intro, Privacy intro + card 2 | **Discretion section, therapist column** |

Features vs Steps is a 1:1 duplicate (Connect≈01, Organize≈02, Support≈03).
Benefits vs Privacy both tell the who-sees-what story. Two merges follow.

### Proposed final section order (6 → 4)

1. **How it works** (`#how-it-works`) — absorbs Features. Editorial numbered
   steps, no cards, no chips, no availability notice, no icon tiles.
2. **Privacy and trust** (`#privacy-and-trust`) — absorbs Benefits. Two lean
   columns on white, no stat cards. The blue Benefits band dies.
3. **Plans** (`#plans`) — cleaned cards (the only card section left).
4. **Closing invitation** (`.tl-section--cta`) — V-DARK band + trust line.

Anchor note: `#features` and `#benefits` ids disappear. Grep shows one internal
link to `#features` — `about.blade.php:41` "Explore the platform" → retarget to
`#how-it-works` (one-line about.blade.php diff, flagged for approval since it's
outside the expected file list).

### KEEP / CONDENSE / CUT — verbatim before → after

**CUT outright (strings must be absent from rendered page in Phase 3):**

- Entire availability card: "Physiotherapy first. TheraLink is launching first
  for physiotherapy practices. The platform is designed to expand across
  therapy disciplines as additional modules become available." (hero already
  owns this fact)
- Features H2 + support + all 3 card bodies + all 8 capability chips (claims
  re-homed into steps)
- Benefits H2 "Useful context for patients. A clearer workflow for therapists."
  + support + both panel headings + all 6 bullets (condensed into Discretion)
- Privacy support paragraph + all 3 stat cards (titles and bodies)
- Plans: "Only plans currently available from TheraLink are shown." · "Active"
  badge · the DB `desc` line under the plan name · the "MAX PATIENTS / STORAGE"
  labeled grid **or** the checklist (kill the grid, keep one quiet line — see
  below) · "$15 / month" third price line · "for 1 month" second price line
- CTA H2 + paragraph (replaced by invitation copy)
- Both `tl-link-mark` squiggle SVGs (features heading + CTA) — decorative
  clutter; the wordmark carries the brand
- Steps support paragraph "Each step stays tied to a real part of the TheraLink
  workflow, without adding another disconnected tool."

**Section 1 — How it works (condense):**

| Before | After |
|--------|-------|
| "A clear path from activation to progress." | "One workspace for the whole course of care." |
| 01 "Invite and connect" / "Create the patient record, then use WhatsApp account activation to help the patient access their limited portal." | 01 "Invite" / "Create the patient's record and invite them personally, over WhatsApp." |
| 02 "Organize the practice" / "Manage appointments, patient records, cases, and sessions as part of one organized clinical workflow." | 02 "Organize" / "Appointments, cases, and sessions stay together in one clinical record." |
| 03 "Keep care moving" / "Track progress, prepare reports, and make the appropriate information available through the patient portal." | 03 "Progress" / "Track progress and prepare reports from work already recorded." |

Kicker stays "How it works". No support paragraph — the headline is the idea.

**Section 2 — Privacy and trust (merge + condense):**

| Before | After |
|--------|-------|
| "Clear access boundaries keep the workspace understandable." | "Each side sees exactly what serves the care." |
| (intro paragraph + 2 panels × 3 bullets + 3 stat cards) | Column "For patients" — "A private portal with the reports and progress prepared for them. Nothing more, by design." · Column "For therapists" — "The complete working record — every appointment, case, session, and report in one place." |

Kicker stays "Privacy and trust". Two columns split by a vertical hairline
(V-CARDS), no cards, no icons.

**Section 3 — Plans (condense):**

| Before | After |
|--------|-------|
| "Plans designed around the way your practice works." | "A plan for the size of your practice." |
| "Only plans currently available from TheraLink are shown." | — (cut) |
| Card: name + desc + ACTIVE + "$15" / "for 1 month" / "$15 / month" + labeled limits grid + 2-item checklist | Card: name · **one** price statement in the display face — "$15 / month" when 1 mo is selected, "$45 for 3 months" (etc.) otherwise; discount keeps struck original + discounted total only · one quiet limits line "Up to 50 patients · 1 GB storage" · CTA "Discuss this plan" |
| Custom plan: "Custom-built for clinics — contact us to discuss your needs." + Custom/Custom grid + 3-item checklist | "Contact us" price line · one line "Capacity and storage tailored to your clinic." |
| Discount card "Valid until Mar 1, 2027" style | keep (functional, honest) |

"Discuss this plan" stays — it already reads concierge.

⚠️ Scope note requiring your approval: the price block is re-rendered by
`home-plans.js` `renderPricing()` on every toggle click (home-plans.js:55–90),
mirroring the blade markup. The single-price treatment therefore **requires
editing `renderPricing()`**, beyond the "toggle ARIA only" expectation. It's a
markup-string mirror, no logic change; the ARIA downgrade from the theme recon
is unaffected. Approve or the plans card keeps its current price block.

**Section 4 — Closing invitation (rewrite, on V-DARK):**

| Before | After |
|--------|-------|
| Kicker "Start a conversation" | Kicker "By invitation" |
| "Bring your therapy practice workflow into one clear space." | "TheraLink is joined by invitation." |
| "Ask about TheraLink or sign in to continue with appointments, records, cases, sessions, reports, and progress tracking." | "We onboard a small number of practices at a time and set each workspace up personally. Tell us about yours." |
| Buttons "Request access" / "Sign in" | unchanged — keeps parity with the hero and stays honest |

**Trust line (approval item, exact wording):** one small-caps caption line
under the closing buttons, no icons, no badges:

> Encrypted records · Hosted in Frankfurt · Built for Lebanese practices

Every fact is already public on /policies (encryption in transit and at rest,
Fly.io Frankfurt, Lebanon-based operation — policies.blade.php:179–182, 147).
Caution: the policies page is still marked with legal placeholders; the trust
line makes no claim the policies page doesn't already make.

### ⚠️ Plan data mismatch — source report (no fix; your call, data-side)

Rendered numbers are **live database rows**, not view copy. Chain:
`HomeController` → `SubscriptionPlanPreviewService::buildPreviewPayload(activeOnly: true)`
→ `ISubscriptionPlanRepository::listAll()` → `subscription_plans` table →
partial. Nothing is hardcoded in the blade or JS.

The local/demo numbers come from `database/seeders/SubscriptionPlanSeeder.php:23–48`:
Starter $15 · **50** patients · **1024 MB**; Basic $30 · **150** patients ·
**3072 MB** — exactly the "wrong" values on the page, one tier off from your
PRD figures (Starter 150/3 GB, Basic 500/10 GB). I could not find the PRD-side
figures anywhere in the repo docs (the checked-in PRD doesn't enumerate tier
limits), so the correction source lives outside the repo.

Two knock-ons for whenever you correct the data:
1. The seeder is `updateOrCreate` keyed by `name` — re-seeding **overwrites**
   any admin-panel edits to these rows. Correct the seeder too or it will
   revert on the next seed.
2. The `desc` column embeds the numbers as prose ("Starter plan — up to 50
   patients and 1 GB storage."). With the card-desc line cut (above) that text
   stops rendering publicly, but the column still needs updating for admin
   surfaces.
3. `subscription-flow-report.md:480` suggests other environments have differently
   named rows ("epic", "trail") — verify the production DB, not just the seeder.

---

## 1B. Typography & text size

### Serif-system break — diagnosed

home.css:906–916 applies `font-family: var(--tl-display)` to
`.tl-copy-card h1, .tl-section__heading h2, .tl-panel h2, .tl-about__copy h2, .tl-cta h2`.
The Privacy headline sits in `.tl-privacy__intro > h2` (blade :391) — **no
`.tl-section__heading` wrapper anywhere in that section** — so it falls through
to the body `--tl-font` (Inter): the confirmed heavy-sans break. Fix: with the
Benefits+Privacy merge the new section uses a standard `.tl-section__heading`,
which fixes it structurally; belt-and-braces, `.tl-privacy h2` is also added to
the home.css:907 selector list so the face can never regress.

### Benefits h2→h3 (audit §3.5) — confirmed

Blade :366 and :376 use `<h2>` inside `tl-panel` under the section's own h2.
The merged Discretion section replaces the panels; its column labels become
`<h3>`. If the merge is not approved, the standalone fix is blade h2→h3 ×2 plus
selector updates at home.css:908/1109 and content-theme:108/378.

### Proposed editorial type scale (custom properties local to home.css, consumed by the content-theme layer)

Declared on `.tl-content-theme` (below-hero only; hero untouched):

| Token | Value | 320px | 768px | 1440px | Notes |
|-------|-------|-------|-------|--------|-------|
| `--tl-type-display` | `clamp(2.2rem, 1.1rem + 4.5vw, 4.2rem)` | 35.2px (floor) | 52.2px | 67.2px (cap from ~1103px) | section headlines, serif, lh 1.04, ls −0.045em |
| `--tl-type-h2` | `clamp(1.55rem, 1.2rem + 1.5vw, 2.1rem)` | 24.8px | 30.7px | 33.6px | column/panel heads, serif |
| `--tl-type-h3` | `clamp(1.15rem, 1.05rem + 0.45vw, 1.35rem)` | 18.4px | 20.3px | 21.6px | step titles, card names |
| `--tl-type-lead` | `clamp(1.02rem, 0.95rem + 0.35vw, 1.18rem)` | 16.3px | 17.9px | 18.9px | section support lines |
| `--tl-type-body` | `1rem` | 16px | — | — | |
| `--tl-type-small` | `0.875rem` | 14px | — | — | secondary rows |
| `--tl-type-caption` | `0.8125rem` | 13px | — | — | **readable-text floor** |
| `--tl-type-kicker` | `0.75rem` | 12px | — | — | **only** spaced uppercase (ls ≥ 0.12em) |
| `--tl-type-price` | `clamp(2.2rem, 1.5rem + 2.2vw, 3.2rem)` | 35.2px | 41.9px | 51.2px (cap from ~1236px) | serif plan price |

clamp() sanity: every fluid token is floor-bound at 320 and cap-bound by
1440 — no runaway values, all mins ≥ their static predecessors' mobile values.
Display headline gains real contrast: current cap 3.35rem → 4.2rem while
sub-heads shrink slightly; more surrounding space comes from bumping
section-heading bottom margin clamp(32,4vw,48) → clamp(40px, 5vw, 64px).

The existing mobile override `content-theme:775` (`clamp(1.9rem, 9vw, 2.55rem)`
≤600px) is deleted — the new display clamp already behaves at 320px.

Site-wide token extraction stays the later cross-page task; these names are
declared and consumed only in the home scope files.

### Serif pricing numerals

`--tl-public-plans__price-amount` (plans.css:165) moves to
`font-family: var(--tl-display); font-size: var(--tl-type-price); font-weight: 700`,
`font-variant-numeric` stays tabular. Precedent exists: the dead legacy
`.tl-price` rule (home.css:1216–1222) already did exactly this. Stated once per
the content plan.

### Full font-size inventory (scope files) — value · px@16 · what · verdict

**home.css** (│L│ = locked/hero/scene-adjacent, no change; │†│ = dead CSS per theme-recon §6, removed there)

| Line | Sel | Value (px) | Styles | Verdict |
|------|-----|-----------|--------|---------|
| 178 | `.tl-kicker` | 0.78 (12.5) | shared 4-page kicker | keep (≥0.75, uppercase, shared) |
| 192 | `.tl-btn` | 0.95 (15.2) | shared buttons | keep |
| 282 / 334 | nav logo / links | 1.2 / 0.95 | shared nav | keep |
| 919, 946, 1508, 1655†…, 1729–1747, 1795 | hero copy card + tablet/mobile | — | hero | │L│ (except 1736 kicker 0.68 → 0.75: pure CSS, no scene impact — optional, flagged) |
| 940 | shared p rule | 1 (16) | hero + section paragraphs | keep = `--tl-type-body` |
| 1011 | cinematic kicker | 0.72 (11.5) | sr-only desktop / visible mobile static | **0.75** |
| 1021 / 1028 / 1035 | cinematic h2/p/a | 1.45 / 0.88 / 0.9 | static-mode cards | keep / keep / keep |
| 1112 | section-h2 group | clamp 2.2–3.6 | superseded below hero by content-theme:113 | replaced by `--tl-type-display` |
| 1146 | `.tl-card h3` | 1.22 | features cards | dies with Features merge |
| 1154† 1190† 1210† 1219† 1327† 1334† 1368† 1386† 1419† | legacy pricing/value/trust/faq | — | referenced nowhere | dead — removed via theme-recon §6 |
| 1470 | `.tl-footer` | 0.9 (14.4) | shared footer | keep |
| 1660 | cinematic kicker ≤767 | 0.62 (9.9) | visible in static mode | **0.75** |
| 1666 / 1673 | cinematic p / a ≤767 | 0.76 / 0.78 | readable text | **0.8125** both |
| 1812 | webgl note ≤767 | 0.82 (13.1) | fallback status note | keep (≥ floor) |
| 1920 | mobile menu links | 0.96 | shared nav | keep |

**home-content-theme.css**

| Line | Sel | Value | Verdict |
|------|-----|-------|---------|
| 101 | kicker | 0.78 | → `--tl-type-kicker` (0.75, uppercase ls .13em) |
| 113 | section h2 | clamp 2.05–3.35 | → `--tl-type-display` |
| 123 | heading p | clamp 1–1.12 | → `--tl-type-lead` |
| 247 | card/step/stat h3 | clamp 1.22–1.42 | → `--tl-type-h3` |
| 275 | capability chips | 0.82 | dies (chips cut) |
| 344 | step node 01/02/03 | 0.75 | keep (at kicker floor) — restyle per V-CARDS |
| 380 | panel h2 | clamp 1.75–2.45 | → `--tl-type-h2` (Discretion columns) |
| 432 | privacy h2 | clamp 2–3 | → `--tl-type-display` (merged heading) |
| 468 | stat h3 | 1 | dies (stat cards cut) |
| 516† / 525† / 535† / 562† / 570† / 580† / 604† | `.tl-plan-card*` legacy set (0.74 / … / 0.76 / …) | dead | removed via theme-recon §6 |
| 645 | cta p | clamp 1–1.1 | → `--tl-type-lead` |
| 775 / 829 | ≤600 display/panel overrides | clamp | deleted — new clamps behave at 320 |

**home-plans.css**

| Line | Sel | Value | Verdict |
|------|-----|-------|---------|
| 27 | billing label | 0.72 | **0.75** (`--tl-type-kicker`) |
| 51 | toggle btn | 0.82 | → 0.875 (`--tl-type-small`) — tap-target text |
| 111 | card name | clamp 1.22–1.42 | → `--tl-type-h3` |
| 120 | card desc | 0.9 | dies (desc cut) |
| 128 | "Active" badge | 0.72 | dies (badge cut) |
| 160 | struck original | 0.95 | keep + `--tl-text-secondary` (theme-recon C4) |
| 167 | price amount | clamp 1.8–2.35 | → serif `--tl-type-price` |
| 177 | price period | 0.82 | absorbed into single price line (`--tl-type-caption` if kept as suffix) |
| 183 | monthly note | 0.78 | dies (third price line cut) |
| 192 | contact price | clamp 1.45–1.8 | → serif, `--tl-type-h2` size |
| 198 / 205 | "Not offered" title/copy | 0.95 / 0.82 | 0.95 keep / **0.8125** |
| 235 / 241 | discount label/expiry | 0.82 / 0.75 | 0.875 / **0.8125** |
| 253 | meta label | 0.72 | dies (labeled grid cut; single limits line at `--tl-type-small`) |
| 263 / 281 | meta value / feature | 0.9 / 0.88 | merged into the one limits line, `--tl-type-small` |

Result: zero readable text below 0.8125rem; 0.75rem appears only on spaced
uppercase kickers. All known offenders (0.72 ×4, 0.76, 0.78 ×3, plus found
0.62, 0.68, 0.74) located and dispositioned above.

---

## 1C. Visual/material system — gate items

### V-DARK — closing band on deepened navy

- Background `--tl-ink: #12202E` — a deepened, slightly cooler derivation of
  `#1F2A37` (per the PRD gate allowance). Applied to `.tl-section--cta` only;
  the Benefits blue band already dies in the merge, so **both** identical flat
  blue bands are gone.
- Text pairings (contrast on `#12202E`):
  - Headline ivory `#F6F8F7` (existing `--tl-ivory` token) — **15.5:1** (serif display)
  - Support text `#9FB0BE` (lightened text-secondary blend) — **7.4:1**
  - Kicker Healing Green `#4CAF93` — **6.2:1** (0.75rem uppercase, passes AA at any size)
  - Trust line `#9FB0BE` small-caps — 7.4:1
  - Primary button: white surface, `#1B6EA5` text — **5.5:1** (per V-BTN)
  - Secondary button: ivory text 15.5:1, border `rgba(246,248,247,0.35)`
  - Hairline rules `rgba(246,248,247,0.14)` (decorative)
- One hairline rule above the trust line; generous padding
  (`clamp(88px, 10vw, 140px)` vertical). No gradients, no glow.

### V-SHADOW — layered soft shadows

Local property replacing `--tl-content-shadow` (currently one flat
`0 14px 36px rgba(31,42,55,0.08)`):

```css
--tl-shadow-layered:
    0 1px 2px rgba(31, 42, 55, 0.05),
    0 8px 24px rgba(31, 42, 55, 0.06),
    0 24px 64px rgba(31, 42, 55, 0.07);
```

Hover variant deepens only the two large layers (0.08/0.10). Consumers: plan
cards + billing toggle (the only surviving cards). CTA-band button shadow keeps
its own single soft shadow (on dark, stacked shadows mud).

### V-BORDER — hairlines

`--tl-hairline: rgba(31, 42, 55, 0.08)` (8% of text color) replaces
`--tl-content-border: #e5e7eb` everywhere in the content theme: card borders,
pricing separators, toggle border, section top-borders. The green-tinted
privacy panel border dies with the section merge.

### V-CARDS — card monotony broken

- **How it works**: cards → gone. Editorial rows: a serif two-digit numeral
  (`01`, display face, `--tl-type-h2` size, Healing Green) + h3 + one sentence,
  separated by hairlines, on white. The blue circle nodes, care-path line, icon
  tiles, and `.tl-step__body` cards are all removed.
- **Privacy and trust**: cards → gone. Two columns split by a vertical hairline
  on white; kicker-style column labels; no icons.
- **Plans**: keeps cards (only card section → cards in 1 of 4 sections, beats
  the ≤half target).
- **Closing**: no cards.
- Icon tiles: the sparse-tile problem is resolved by subtraction — every
  below-hero icon tile is removed. The sprite stays for the plans check/tag
  glyphs. Icon color rule, stated and applied: **blue = structural/interface
  marks (checks, toggles), green = care/progress accents (discount tag, step
  numerals)**.

### V-MOTION — scroll reveals

- Elements (few, exactly): each section's heading group (kicker+h2+lead as one
  unit) ×4; the three step rows (single 80ms stagger); the two Discretion
  columns (one group); the plans grid (one group); the closing band inner (one
  group). Nothing else — no per-card, no footer, no nav.
- Spec: `opacity 0→1`, `y 8px→0`, 700ms, `power2.out`, `once: true`,
  ScrollTrigger `start: "top 82%"`, using the **already-loaded** GSAP 3.12.5 +
  ScrollTrigger. Zero scene-file changes.
- Delivery: one new file `public/js/filament/public/home-reveal.js` (plain
  script tag after the existing ScrollTrigger include; no nonce needed for
  external src; no new dependency). Guards: bails unless
  `window.gsap && window.ScrollTrigger`; wrapped in
  `gsap.matchMedia('(prefers-reduced-motion: no-preference)')` so
  reduced-motion users get static content; initial hidden state is applied by
  JS only (`html.tl-motion` class + CSS), so no-JS never hides content.

### V-GRAIN — proposed: **skip**

The tinted surfaces are very light (`#EBF5EE`); an inline-SVG turbulence layer
at the 2–3% opacity that stays tasteful is near-invisible there, and at higher
opacity it reads as dirt on a medical page. On the dark band it competes with
the trust line. Subtraction wins — recommend skip. (If wanted anyway: inline
`feTurbulence` data-URI, `background-blend-mode: soft-light`, 0.025 opacity,
dark band only.)

### V-BTN — mandatory contrast fix (four-page)

- Base: `.tl-btn--primary` background `var(--tl-blue)` → `var(--tl-blue-dark)`
  (#1B6EA5) — white text goes 4.33:1 → **5.50:1**.
- Hover: currently `--tl-blue-dark`; becomes new derived token
  `--tl-blue-deep: #175E8D` (darkened Medical Blue blend) — **6.95:1**.
- Shadows re-tinted to blue-dark alpha (`rgba(27,110,165,0.24/0.32)`).
- Same fix applied to the mobile-menu `.tl-btn--nav` fill (home.css:1937–1943,
  currently white on `--tl-blue`, same 4.33:1 failure).
- Knock-on surfaces: home hero copy-card buttons (shared class — the hero CTAs
  repaint; this is the shared a11y fix, not a scene edit), plans "Discuss this
  plan", about ×2, contact submit, policies ×1, mobile nav "Sign in". The CTA
  band's white-surface primary is unaffected. Auth pages use separate
  `login.css` — out of scope, noted for the cross-page task.

### V-SHOT — product shot on the dark band (decision item)

- **Option A — prepared slot:** frame CSS ships now (`.tl-shot`: 16:10 figure,
  radius 16px, 1px `rgba(246,248,247,0.16)` hairline, layered dark shadow,
  faint top inner highlight; sits right of the closing copy ≥1080px, above it
  stacked below), markup lands commented-out in the blade until you drop a
  screenshot at an agreed path; I wire it in a follow-up one-liner.
- **Option B — defer entirely:** nothing ships; the closing band stays pure
  typography; the frame spec above is banked in this doc.
- **Recommendation: B.** An empty slot serves nobody, the band is stronger as
  pure type until a *good* screenshot exists, and enabling A later is a
  10-minute change.

## 1D. Constraint check on everything proposed

No gold/metallic · no stock photos · no new fonts (serif = existing
`--tl-display` stack) · no new gradients (dark band is flat; existing body
gradient untouched by this doc) · no animation loops (reveals are `once:true`)
· no new JS libraries (home-reveal.js uses vendored GSAP) · no glass beyond the
existing nav blur (no new glass proposed) · raw `@media` at existing
breakpoints only · hover gated `(hover: hover) and (pointer: fine)` · all
motion behind `prefers-reduced-motion` · plan numbers untouched · typo columns
untouched · no business logic in views (plans partial keeps presentation-only
PHP) · git untouched.

---

## STOP GATE 1 — approval sheet

| Item | Contents | Approve? |
|------|----------|----------|
| CONTENT-1 | Section merges + final order (6→4), all CUTs listed in 1A | ☐ |
| CONTENT-2 | Verbatim copy: How it works / Discretion / Plans / Closing | ☐ |
| CONTENT-3 | Trust line exact wording | ☐ |
| CONTENT-4 | `about.blade.php:41` anchor retarget `#features`→`#how-it-works` (1 line, outside expected files) | ☐ |
| CONTENT-5 | Plans single-price requires `home-plans.js renderPricing()` edit (markup mirror only) | ☐ |
| TYPE-1 | Type scale tokens + mappings + floors (1B tables) | ☐ |
| TYPE-2 | Serif fix (`.tl-privacy h2` + merged structure), h2→h3, serif prices | ☐ |
| V-DARK | `#12202E` band + pairings | ☐ |
| V-SHADOW | layered shadow token | ☐ |
| V-BORDER | 8%-alpha hairlines | ☐ |
| V-CARDS | card removal map + icon rule | ☐ |
| V-MOTION | reveal list + new `home-reveal.js` | ☐ |
| V-GRAIN | recommend **skip** | ☐ |
| V-BTN | blue-dark base / blue-deep hover, incl. `.tl-btn--nav` | ☐ |
| V-SHOT | recommend **defer** (Option B) | ☐ |

Plan-data mismatch: reported in 1A — data-side, your decision, no page edit
proposed. Phase 2 proceeds only on the approved subset, character-for-character.
