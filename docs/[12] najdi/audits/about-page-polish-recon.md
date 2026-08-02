# About Page Polish — Phase 1 Recon

Date: 2026-07-21 · Scope: `resources/views/public/about.blade.php`, `public/css/filament/public/about.css`
Task: typography / text size / responsive / medical-palette pass. Read-only audit; nothing changed yet.

Context: About includes only shared partials (`partials.public-nav`, `partials.public-footer`) — no
about-specific partials. It loads `home.css` (shared tokens + `.tl-btn`) then `about.css`. No inline
styles in the blade; the only colors in markup are the SVG gradient stops `#207FBF`/`#4CAF93`
(on-palette) and `theme-color #EBF5EE` (on-palette).

---

## 1. Typography & text size

### 1.1 Full font-size inventory (about.css)

| Line | Selector | Value | px @16 | Styles | Verdict |
|---|---|---|---|---|---|
| 40 | `.tl-about-eyebrow` | 0.78rem | 12.5 | uppercase kicker, 800, 0.17em tracking | OK (≥0.75 kicker floor) |
| 58 | `h1` | clamp(2.6rem, 5vw, 4.8rem) | 41.6–76.8 | hero heading | OK base; **broken ≤520 override, see 1.3** |
| 63 | `h2` | clamp(2rem, 3.6vw, 3.6rem) | 32–57.6 | section headings | OK |
| 70 | `h3` | clamp(1.25rem, 2vw, 1.5rem) | 20–24 | card headings | OK |
| 112 | `.tl-about-hero__lead` | clamp(1rem, 1.4vw, 1.125rem) | 16–18 | hero lead | OK (near-static; harmless) |
| 123 | `.tl-about-availability` | 1rem | 16 | availability note | OK |
| 231 | `.tl-connection-map__node` | 0.78rem | 12.5 | map node labels (bold 750, not uppercase) | **Below 0.8125 floor** → 0.8125rem |
| 302 | `.tl-connection-map__hub-mark` | 0.72rem | 11.5 | "TL" monogram in gradient disc (decorative, aria-hidden) | Below floor → 0.75rem (or accept as logo glyph) |
| 308 | `.tl-connection-map__hub strong` | 0.95rem | 15.2 | hub title "TheraLink" | OK |
| 314 | `.tl-connection-map__hub small` | **0.67rem** | **10.7** | hub caption "Connected care" | **Offender #1** → 0.8125rem (fits: ~90px at 13px inside the 142px hub; ~88px inside the 114px small-screen hub) |
| 338 | story/trust copy `p` | 1.0625rem | 17 | long-form body | OK (canonical body size) |
| 369 | `.tl-workflow-shift__heading h3` | 1.18rem | 18.9 | panel headings | One-off (undercuts h3 clamp) → remove, inherit 1.25rem |
| 396 | `.tl-workflow-shift li` | 0.97rem | 15.5 | checklist items | One-off → 1rem |
| 498 | `.tl-about-feature-card h2` | clamp(2rem, 3vw, 3rem) | 32–48 | mission/vision h2 | OK (legit card-context variant) |
| 507 | feature-card `p` | 1.0625rem | 17 | card body | OK |
| 553 | `.tl-about-card p` | 1rem | 16 | small-card body | OK |
| 596 | `.tl-about-link__copy p` | 1.1rem | 17.6 | dark-band body | One-off → 1.125rem |
| 647 | `.tl-about-link__principle span` | 0.75rem | 12 | "01/02/03" numeric kicker, 800, 0.12em | OK (kicker floor) |
| 654 | `.tl-about-link__principle strong` | 1rem | 16 | principle label | OK |
| 693 | `.tl-about-audience__note` | 0.98rem | 15.7 | availability note | One-off → 1rem |
| 703 | `.tl-about-audience__note span` | 0.7rem | 11.2 | uppercase badge, 800, 0.1em | **Below even the 0.75 kicker floor** → 0.75rem |
| 740 | `.tl-about-trust__list li` | 0.94rem | 15.04 | trust chips | One-off → 0.9375rem (15px exactly) |
| 781 | `.tl-about-final__copy h2` | clamp(2.1rem, 3.8vw, 3.45rem) | 33.6–55.2 | CTA heading | One-off clamp; acceptable, or adopt feature-card scale — see 1.2 |
| 789 | `.tl-about-final__copy p` | 1.05rem | 16.8 | CTA body | One-off → 1.0625rem |
| 978 | `h1` @≤520 | clamp(2.55rem, 12vw, 3.45rem) | 40.8–55.2 | mobile hero | **Broken — see 1.3** |
| 1023 | `.tl-connection-map__node` @≤520 | **0.67rem** | **10.7** | map labels on phones | **Offender #2** → 0.75rem (exception request: single-word bold labels beside 24px icons; strict floor is 0.8125 but nodes are space-constrained; ≤380 already hides support labels) |

Buttons come from shared `home.css` (`.tl-btn` 0.95rem/700) — out of scope, size OK.

### 1.2 Heading scale coherence

The scale is mostly coherent: eyebrow 0.78 → h3 1.25–1.5 → h2 2–3.6 → h1 2.6–4.8, body 1–1.0625.
Two legit context variants of h2 exist (feature-card 2–3rem, final CTA 2.1–3.45rem). The final-CTA
clamp is a third slightly-different h2 and could adopt the feature-card clamp for one fewer one-off
(optional, cosmetic). The real scale noise is the six near-1rem one-offs (0.94 / 0.97 / 0.98 / 1.05 /
1.1 / 1.18) — proposals in the table above collapse them onto 0.9375 / 1 / 1.0625 / 1.125 / h3.

Near-duplicate across pages (document only, consolidation is a later cross-page task):
`.tl-about-eyebrow` (about.css:37) ≡ `.tl-contact-eyebrow` (contact.css:37, identical except
margin 14px vs 16px) ≈ `.tl-policies-eyebrow` (policies.css:47, 0.76rem/0.16em variant). No local
cleanup needed inside about.css — it has a single eyebrow rule already.

### 1.3 clamp() analysis — one real bug

- `h1` base `clamp(2.6rem, 5vw, 4.8rem)`: min pins until 832px, max reached at 1536px (72px at
  1440 — fine).
- **≤520 override `clamp(2.55rem, 12vw, 3.45rem)` overshoots**: at 521px the base rule gives
  41.6px, at 520px the override gives 55.2px (12vw capped). The headline **jumps 13.6px larger**
  when the viewport shrinks past 520, and stays larger than desktop-tablet size all the way down to
  ~345px. At 480px it renders 55.2px — oversized for a phone.
  **Proposed fix**: `clamp(2.35rem, 8vw, 2.6rem)` — exactly continuous at 520px (8vw = 41.6px),
  shrinking to 37.6px at 320px. (Alternatively delete the override; base then holds 41.6px at 320,
  slightly big but acceptable. Recommend the new clamp.)
- `h2 clamp(2rem, 3.6vw, 3.6rem)`: max only reached at 1600px (51.8px at 1440). Harmless
  undershoot; no change.
- `h3`, lead, feature-card h2, final h2: sane slopes, no under/overshoot worth fixing.

### 1.4 Line-height / letter-spacing

- Body line-heights use five near-identical values: 1.6, 1.65, 1.68, 1.7, 1.72. Optional
  normalization: 1.7 for long-form paragraphs, 1.6 for compact notes/chips. Low priority.
- h1 `line-height: 0.98` / h2 `1.02` with the serif display face — tight but intentional; multi-line
  h2s at small widths stay legible. No change proposed.
- Kicker letter-spacing varies: 0.17em (eyebrow), 0.12em (principle span), 0.1em (note badge).
  Optional: 0.12em for the two small badges, keep 0.17em for eyebrows. Low priority.
- Font-weights 650/750/850 are non-standard stops but Inter loads as a variable font (100–900), so
  they render — **however, see §4: the Inter webfont never actually applies on this site.**

---

## 2. Responsive

### 2.1 Current breakpoint map (about.css, all max-width)

| BP | What it does |
|---|---|
| 1100 | Hero grid narrows (map min 440→390px); story + trust grids → 1-col; four-card grid → 2-col; final CTA panel → 1-col, actions left-aligned |
| 900 | Hero → 1-col (map centered, max 620px); three-card grids → 2-col; link section → 1-col |
| 720 | Section side padding → 20px; all grids (mission, three, four, principles, trust) → 1-col; workflow panels stack with rotated arrow; audience note stacks |
| 520 | h1 mobile clamp (buggy, §1.3); buttons full-width; link mark shrinks; connection map compresses (aspect 0.94, hub 114px, nodes 0.67rem); card padding 24px; final panel compresses; **plus a dead duplicate of the base `padding-top` rule (969–971)** |
| 380 | Support-node labels hidden (icon-only 40px chips) |

Shared nav (home.css) collapses at **1080** (nav-height 72→68, mobile layout).

### 2.2 Width walk

- **320**: everything 1-col, 20px padding. h1 currently 40.8px (would be 37.6 with the fixed clamp).
  Map: ~280×298, support labels hidden (≤380), person labels at 92px min-width — fits. OK.
- **380–520**: support labels reappear at 10.7px — the offender zone. Otherwise sound.
- **480**: **h1 renders 55.2px** (the §1.3 bug) — the worst visible artifact on the page.
  Buttons full-width ✓ (touch targets: `.tl-btn` min-height 50px everywhere ✓; map nodes are
  decorative, not interactive — no touch-target issues).
- **768**: 2-col card grids (~330px cards), hero stacked, map centered. Comfortable.
- **900–1080 (awkward zone)**: hero is still 2-col; at 901px the copy column is ~377px wide
  holding a 41.6px h1 → 2–3 words per line, heavy wrap against a 390px map. Cramped.
- **1081–1100 (nav desync band)**: nav is desktop, but About is already in its ≤1100 tablet state
  (story/trust stacked, 2-col principles). Merely different, not broken — but it is a 20px
  band where About restructures out of sync with the nav.
- **1280**: container caps at 1220, 3-col/4-col grids, all proportions fine.

No text-overflow risks found: `min-width: 0` is applied on grid children, `overflow: clip` on main,
nodes are `nowrap` but width-managed.

### 2.3 Breakpoint recommendation — **Option (a), re-anchor to 1080 / 768 / 480 (+ keep 380)**

Reasoning: About has only 5 media blocks and the two genuine layout problems (cramped 900–1080
hero, 1081–1100 nav desync) are both *caused* by the non-aligned 900/1100 pair. Fixing them under
option (b) means moving the hero-stack rule and renaming 1100→1080 anyway — that is 80% of the
migration, so (b) saves almost nothing. Consolidating now also drops the block count from 5 to 4.

Migration table (old → new):

| Old | New | Contents |
|---|---|---|
| 1100 + 900 | **1080** (merged) | Hero → 1-col with centered map (from 900) — the 2-col narrow-hero variant from 1100 is deleted (dead once hero stacks at 1080); story/trust → 1-col; four-grid → 2-col; three-grids → 2-col (from 900); link section → 1-col (from 900); final panel → 1-col. Everything restructures exactly where the nav collapses. |
| 720 | **768** | Unchanged contents: 20px padding, all grids 1-col, workflow stack + rotated arrow, note stacks. iPad-portrait (768) now gets the 1-col treatment — cards go full-width one BP earlier; acceptable and simpler. |
| 520 | **480** | Unchanged contents plus the fixed h1 clamp and node font-size 0.75rem. Between 481–520 phones now keep the base (tablet) styling — fine, nothing there depended on 520 except the buggy h1. |
| 380 | **380** (keep) | Icon-only support nodes. Outside the target trio but 8 lines and genuinely needed at 320. |

Note for the later cross-page task: home.css uses `max-width: 767px` / `1023px` internally; this
task uses the stated target values (`1080/768/480`) literally. Exact off-by-one alignment with the
nav's 767 can be settled in the shared-theme extraction.

Option (b) for completeness: keep 380/520/720/900/1100 and only (i) fix the h1 clamp, (ii) move
hero-stack + map centering from 900 → 1100, (iii) rename 1100 → 1080. Less churn on paper but
leaves 900 doing almost nothing and keeps five blocks. Not recommended.

### 2.4 Hover / reduced-motion gating

- `.tl-about-card:hover` / `.tl-about-feature-card:hover` — correctly gated behind
  `@media (hover: hover) and (pointer: fine)` ✓.
- `.tl-about-page .tl-btn--primary:hover` (about.css:154) is **ungated** — but the whole rule pair
  (150–156) byte-duplicates home.css `.tl-btn--primary` (207–216) and can simply be **deleted**
  (see §4 dead CSS). The shared `.tl-btn:hover` transform in home.css is also ungated — shared
  file, defer to cross-page task.
- `prefers-reduced-motion`: the global override (1080–1089) kills `tl-about-map-enter`,
  `tl-about-path-flow`, and all transitions. **Coverage complete** ✓.

---

## 3. Colors / medical palette

Shared tokens (home.css) resolve to: blue `#207FBF`, blue-dark `#1B6EA5`, green `#4CAF93`,
green-dark `#2B7359`, page-bg `#EBF5EE`, surface `#FFFFFF`, text `#1F2A37`, secondary `#6B7280`,
pale-blue `#EAF5FA`, pale-green `#EAF7F2` — all on-palette or direct tints.

### 3.1 Color literal inventory (about.css; blade has none beyond the on-palette SVG stops)

| Value | Lines | Classification | Proposal |
|---|---|---|---|
| `rgba(32,127,191,…)` ×~14 | throughout | blue alpha tint — on-palette | keep |
| `rgba(76,175,147,…)` ×~9 | throughout | green alpha tint — on-palette | keep |
| `rgba(31,42,55,…)` ×~8 | shadows/borders | text-navy alpha — neutral derivation | keep |
| `rgba(255,255,255,…)` ×~8 | dark band, hub halo | white alpha — on-palette | keep (except the two contrast fixes below) |
| `#596273` | 111, 691, 787 | ≈77% blend of `#1F2A37`/`#6B7280` — neutral derivation, **not tokenized** | keep the value, promote to local token `--tl-about-ink-soft: #596273` (it exists because `#6B7280` fails 4.5:1 on tinted backgrounds — see 3.3; it also becomes the fix for the workflow-panel failure) |
| `#9CA3AF` | 10 (`--tl-about-faint`) | off-palette gray (Tailwind gray-400); decorative only (status dot, list dashes) | replace with `rgba(31, 42, 55, 0.4)` — same optical value, derived from text navy |
| `#E5E7EB` | 11 (`--tl-about-border`) | off-palette gray-200 border | replace with `var(--tl-border)` (`rgba(31,42,55,0.1)` ≈ `#E9EAEB` on white — visually identical) |
| `#F9FAFB` | 353 (before-panel bg) | off-palette blue-gray-50 | replace with `color-mix(in srgb, var(--tl-page-bg) 25%, var(--tl-surface))` ≈ `#FAFCFB` — same lightness, leans mint instead of SaaS blue-gray |
| `#F7FAF9` | 710 (trust bg), 841 (footer strip) | off-palette near-white green-gray | replace with `color-mix(in srgb, var(--tl-page-bg) 45%, var(--tl-surface))` ≈ `#F6FAF7` — visually identical, palette-derived; tokenize as `--tl-about-bg-faint` |
| `#207FBF`, `#4CAF93` | blade SVG gradient stops | on-palette | keep |

### 3.2 Medical-therapist read / section rhythm

The rhythm is coherent and already reads clinical-calm: tinted hero (`#EBF5EE` + blue/green
radials) → white story → pale-blue mission → white capabilities → **blue-dark brand band** →
`#EBF5EE` principles → white audience → green-tinted trust → white CTA with pale-blue/green
gradient panel. Blue leads, green accents (availability dot, after-panel, audience card tops,
note badge) — consistent with the PRD hierarchy. No generic-SaaS drift except the two gray-50
literals above, which lean blue-gray instead of the page's mint neutrals.

Ranked adjustments:
1. **S** — swap `#F9FAFB` / `#F7FAF9` to the page-bg-derived mixes above (§3.1).
2. **S** — swap `#9CA3AF` / `#E5E7EB` to navy-derived neutrals (§3.1).
3. **S** — tokenize `#596273` (§3.1). No M/L work warranted — the composition is right.

### 3.3 Contrast audit (WCAG AA, 4.5:1 for all these sizes)

Failures (existing):

| Pairing | Ratio | Fix → new ratio |
|---|---|---|
| `.tl-about-link__copy p` — `rgba(255,255,255,0.84)` on `#1B6EA5` | **4.40** | raise alpha to `0.92` → 4.91 |
| `.tl-about-link .tl-about-eyebrow` + `__principle span` — `--tl-green-soft` (28% green mix) on `#1B6EA5` | **4.28** | local `color-mix(in srgb, var(--tl-green) 18%, white)` → 4.69 (ring `--green` stays 28% — decorative) |
| `.tl-workflow-shift__panel--after li` — `#6B7280` on `#EAF7F2` | **4.39** | use `--tl-about-ink-soft` (`#596273`) → 5.58 |
| `.tl-btn--primary` — white on `#207FBF` | **4.33** | **shared home.css component** — flag only; local override would fork the brand button. Options for the cross-page task: darken button bg to `#1B6EA5` (5.50) or accept as brand exception. Deleting about.css's redundant re-declaration (§2.4) is independent of this. |

Passes (verified): text `#1F2A37` on page-bg 13.03; `#6B7280` on white 4.83, on `#F9FAFB` 4.63, on
`#F7FAF9` 4.60; `#596273` on page-bg 5.51 / pale-green 5.58 / `#EAF5FA` 5.54; blue-dark eyebrow on
every background it sits on 4.93–5.50; note badge `#2B7359` on pale-green 5.16; white h2 on
blue-dark 5.50.

Caution for implementation: `#6B7280` on `#EBF5EE` is 4.33 — no current text pairs them directly,
and none of the proposed changes may introduce that pairing.

---

## 4. Anything else found (report-only)

1. **Inter webfont never applies — site-wide.** `fonts/filament/filament/inter/index.css` declares
   the family as `"Inter Variable"`, but `--tl-font` (home.css:31) is `"Inter", "Segoe UI",
   sans-serif`. Nothing anywhere references `"Inter Variable"`, so every public page renders in
   Segoe UI / system sans while downloading ~7 unused woff2 files. One-line fix in **home.css**
   (`--tl-font: "Inter Variable", "Inter", …`) — shared file, **out of this task's scope**; flagging
   for a decision (approve as scoped exception, or defer to the cross-page task). Related: the
   odd 650/750/850 weights in about.css only render as designed once the variable font applies.
2. **Dead/duplicate CSS in about.css**:
   - 969–971: `@media (max-width:520px) .tl-about-main { padding-top: … }` — byte-identical to the
     base rule (line 19). Delete.
   - 150–156: `.tl-about-page .tl-btn--primary` + `:hover` — exact duplicate of home.css 207–216.
     Delete (also removes the ungated hover noted in §2.4).
   - 861–864 (≤1100 hero narrow variant) becomes dead under breakpoint option (a) — deleted as
     part of the merge.
3. **aria-label on non-landmark `div`s** — `.tl-workflow-shift` (blade:112) and
   `.tl-about-link__principles` (blade:238) carry `aria-label` on plain `div`s, which most AT
   ignores. Minimal fix preserving structure: add `role="group"` to both.
4. **`aria-hidden="true"` on visible text** — the "Current availability" badge (blade:327) is real,
   meaningful text hidden from AT. Propose removing the attribute (no copy change).
5. `--tl-display` is a system-serif stack (Iowan Old Style / Palatino) — renders differently per
   OS. Intentional-looking; no action, just noting.
6. No copy issues found; no business logic in the view; heroicon usage and the connection-map
   `role="img"` treatment are correct and will be preserved.

---

## 5. Ranked issue list (for Gate 1)

| # | Impact | Issue | Proposed fix |
|---|---|---|---|
| 1 | High | h1 mobile clamp jumps 41.6→55.2px below 520px (§1.3) | `clamp(2.35rem, 8vw, 2.6rem)` |
| 2 | High | `0.67rem` text ×2 + node base 0.78rem below floor (§1.1) | hub small → 0.8125rem; node base → 0.8125rem; node ≤480 → 0.75rem (exception) |
| 3 | High | 3 contrast failures in About's own CSS (§3.3) | alpha 0.92; green-mix 18%; ink-soft token |
| 4 | High | Cramped 900–1080 hero + 1081–1100 nav desync (§2.2) | breakpoint option (a): 1080/768/480/380 |
| 5 | Med | Off-palette literals: `#9CA3AF`, `#E5E7EB`, `#F9FAFB`, `#F7FAF9`, untokenized `#596273` (§3.1) | palette-derived replacements per table |
| 6 | Med | Six one-off font sizes 0.94–1.18rem (§1.1) | normalize to 0.9375/1/1.0625/1.125/inherit-h3 |
| 7 | Med | `0.7rem` badge + `0.72rem` hub-mark (§1.1) | both → 0.75rem |
| 8 | Med | Dead CSS: dup padding-top, dup `.tl-btn--primary` (§4.2) | delete |
| 9 | Low | `aria-label` on plain divs; `aria-hidden` on visible badge text (§4.3–4.4) | `role="group"` ×2; drop the aria-hidden |
| 10 | Low | Line-height (5 variants) + kicker tracking (3 variants) (§1.4) | optional normalize: 1.7/1.6; 0.12em badges |
| 11 | Flag | Primary button white-on-`#207FBF` 4.33 — shared component (§3.3) | defer to cross-page or approve exception |
| 12 | Flag | Inter webfont never applies — `--tl-font` family mismatch in shared home.css (§4.1) | one-line fix, needs scope exception or deferral |
| 13 | Flag | Eyebrow near-triplet across about/contact/policies (§1.2) | defer to shared-theme task (no local cleanup needed) |
