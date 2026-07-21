# Contact Page Polish — Recon (Phase 1, read-only)

Date: 2026-07-21 · Branch: `dev` · Scope: `/contact` visual/presentational only.
Form functional + a11y wiring and the entire Contact backend are untouchable.

Files inspected:

- `resources/views/public/contact.blade.php` (no contact-specific partials exist; nav/footer are shared and out of scope)
- `public/css/filament/public/contact.css` (403 lines, fully scoped `tl-contact-*`)
- `public/js/filament/public/contact.js` (focus-feedback + submit disable/re-enable only)
- Read-only context: `home.css` (`:root` tokens, `.tl-btn`), `public-nav.blade.php` (breakpoint only), `ProtectContactForm`, `ContactFormProtection`, `ContactController`, `ContactPageData`

**Headline discrepancy with the task brief:** the contact page does **not** render a
Turnstile widget. `components/turnstile-widget.blade.php` exists but is used only on
auth pages (login / activate / forgot-password). `/contact` protection is honeypot +
signed timed token + throttle only. There is nothing Turnstile-shaped to style or to
overflow at narrow widths — items referencing it are N/A and marked as such below.

---

## 1A. Design

### Section inventory (top → bottom)

| # | Block | Markup | Current treatment | Reads as |
|---|-------|--------|-------------------|----------|
| 1 | Shared nav | `partials.public-nav` | Fixed, collapses ≤1080px | Out of scope |
| 2 | Hero | `.tl-contact-hero` | Centered eyebrow ("CONTACT THERALINK") + serif display h1 + one line of secondary copy, flat `--tl-page-bg`, no imagery/device | Clean but generic — nothing visually medical; could open any SaaS contact page |
| 3 | Form panel | `.tl-contact-panel` (left, 1.85fr) | White card, `#E5E7EB` border, 12px radius, soft navy shadow, heading trio (eyebrow/h2/intro), alerts, 6-field form, green-edged privacy note, pill primary submit | Good bones; palette present via focus ring (green), submit (blue), privacy note (green edge) |
| 4 | Aside | `.tl-contact-aside` (right, minmax(300px,1fr)) | White card, same border, 3 icon info-blocks (Email / Account access / Safety and privacy) with pale-blue icon tiles, `#E5E7EB` divider rules | The strongest medical-identity block on the page (reassurance copy, safety guidance) |
| 5 | Shared footer | `partials.public-footer` | White, top border | Out of scope |

Overall: the composition (form + reassurance aside) is right for a medical product and
the aside already carries trust content. Weaknesses: the hero is bare text on flat
green-tinted bg with zero visual identity; both cards use the same non-palette gray
border; Healing Green appears only in the focus ring and one 4px border; there is no
response-time expectation anywhere ("as soon as possible" is the only promise); the two
cards are visually identical so the page reads as two gray-bordered boxes.

### Form design assessment

- **Field sizing / rhythm:** inputs 48px min-height, 20px form gap, 18px row gap, 7px
  label→input gap — solid. Textarea 168px min. No issues.
- **Focus state:** 3px green ring (`rgba(76,175,147,.34)`) + blue border + 1px blue
  box-shadow. Distinctive and on-palette. Slight oddity: ring is green, border is blue —
  two accent hues firing at once (see D6).
- **Error state:** `#B42318` border + `inset 4px 0 0` left bar on the field, red helper
  text below. Functional; the inset bar overlaps the 12px radius corner slightly at the
  top-left (minor visual artifact).
- **Label hierarchy:** 700-weight 0.9rem labels, `*` for required, "Optional" pill-less
  suffix for phone. Clear. The Optional marker is 0.78rem — below the text-size floor
  (see 1B).
- **Select:** native appearance — default OS chevron and padding clash with the custom
  12px-radius inputs around it. Most visible off-the-shelf element in the form.
- **Button:** shared `.tl-btn--primary` pill, blue, 50px, blue shadow. Fine. White on
  `#207FBF` is 4.33:1 — an existing site-wide contrast shortfall in shared `home.css`
  (out of scope here; reported in 1D).
- **Error summary:** icon + h3 + linked list, red-tinted card, focused on load. Works.
  Two presentational issues: (1) its focus outline is **blue** on a red alert;
  (2) **anchor links scroll the target field underneath the fixed nav** — `.tl-nav` is
  `position: fixed`, `scroll-behavior: smooth` is on, and no contact element sets
  `scroll-margin-top`. Clicking "Name is required" hides the Name field under the bar.
- **Turnstile:** N/A — not rendered on this page (see headline note).

### Ranked design proposals (presentational only; all wiring preserved)

| # | Effort | Proposal |
|---|--------|----------|
| D1 | S | **Anchor-jump fix:** `scroll-margin-top: calc(var(--tl-nav-height) + 16px)` on `.tl-contact-field input/select/textarea` (and the alerts). Pure CSS, fixes the fixed-nav overlap above. Highest value-per-line on the page. |
| D2 | S | **Palette-align borders:** replace the four `#E5E7EB` literals (panel, aside, info-block dividers, footer border) with the existing navy-derived token `var(--tl-border)` (`rgba(31,42,55,.1)`). Kills the biggest off-palette repeat. |
| D3 | S | **Custom select chevron:** `appearance: none` + inline data-URI SVG chevron (stroke `#6B7280`), right padding 40px. Makes the select match its siblings. No behavior change. |
| D4 | S | **Error-summary focus ring → red:** reuse the error hue at low alpha (`rgba(180,35,24,.35)`) for `.tl-contact-alert--error:focus`; keep blue ring for the success alert. |
| D5 | S | **Optional-marker & error red cleanup:** bump `.tl-contact-optional` to 0.8125rem (1B item), consolidate all error literals on the `#B42318` family (1D item). Listed here because they land in the same form-styling block. |
| D6 | S | **Unify focus accent:** make the input focus ring blue-based (`rgba(32,127,191,.30)`) to match the blue focus border, reserving Healing Green for success/reassurance (privacy note, success alert). Alternative: keep green ring, make focus border green. Either way, one hue per state. |
| D7 | M | **Hero identity wash:** CSS-only layered radial gradients on `.tl-contact-hero` using existing `--tl-blue-tint` / `--tl-green-tint` (7% alpha tokens), fading to `--tl-page-bg`. Adds depth and the two brand hues without imagery. Optionally a small `+`-cross or heart-pulse inline SVG watermark at very low opacity — flag if wanted, default is gradients only. |
| D8 | M | **Aside "Response time" block + card differentiation:** add a 4th info-block (clock icon) stating a reply expectation — copy below needs approval — and give the aside a `--tl-pale-green` header strip or left green edge so form-card (blue accents) and info-card (green accents) read as distinct roles. |
| D9 | M | **Submit affordance polish:** small paper-airplane heroicon before the label (decorative, `aria-hidden`), pairs naturally with the spinner work in 1E-1. Markup addition inside the existing `<span data-submit-label>`'s sibling position only; no wiring change. |
| D10 | L | **Two-column hero with illustration/photo.** Not recommended — cost/benefit is poor, D7+D8 get the identity uplift without new assets. Listed for completeness. |

Recommended set: **D1–D6 + D7 + D8** (D9 optional, D10 rejected).

### Copy proposals (verbatim, need Gate-1 approval)

**C1 — new aside block (D8), no "before" (addition):**

> **Response time**
> We aim to reply within two business days. If your enquiry is urgent and relates to an existing account, email us directly.

**C2 — hero support line (optional, only if you want the response promise moved up):**

- Before: `Ask about access, plans, or the platform. We’ll respond as soon as possible.`
- After: `Ask about access, plans, or the platform — our team reads every message and aims to reply within two business days.`

If C2 is approved, C1's second sentence stays as the aside detail. If only C1 is
approved, the hero line stays untouched. No other copy changes proposed.

### Touch targets (mobile)

| Element | Size | Verdict |
|---|---|---|
| Inputs / select | 48px min-height | ✅ |
| Textarea | 168px | ✅ |
| Submit | 50px, full-width ≤640 | ✅ |
| Privacy-note link, aside links, error-summary links, alert mailto | Inline text links | WCAG 2.5.8 inline exception applies; optional S: `padding-block: 2px` + `display:inline-block` on the aside links for comfort (not flagged as a defect) |

---

## 1B. Typography & text size

Floor: 0.8125rem (13px) readable text; 0.75rem (12px) only for spaced uppercase kickers.

### Every `font-size` in contact.css

| Line | Selector | Value | px @16 | Styles | Verdict |
|---|---|---|---|---|---|
| 40 | `.tl-contact-eyebrow` | 0.78rem | 12.48 | Uppercase spaced kickers ×3 | OK (kicker ≥0.75rem). Near-triplet: about.css 0.78rem / policies.css 0.76rem — **document only**, consolidation is the cross-page task |
| 59 | `.tl-contact-hero h1` | clamp(2.45rem, 5vw, 4.25rem) | 39.2–68 | Hero h1 | OK |
| 67 | `.tl-contact-hero__copy` | clamp(1rem, 1.4vw, 1.125rem) | 16–18 | Hero support line | OK (contrast issue → 1D) |
| 101 | `.tl-contact-panel h2, .tl-contact-aside h2` | clamp(1.9rem, 3vw, 2.65rem) | 30.4–42.4 | Section h2s | OK |
| 131 | `.tl-contact-field label` | 0.9rem | 14.4 | Field labels | OK |
| 139 | `.tl-contact-optional` | 0.78rem | 12.48 | "Optional" marker | ❌ **Below floor** — mixed-case microcopy at 12.5px. Propose 0.8125rem |
| 154 | field `input/select/textarea` | 1rem | 16 | Input text | OK (also ≥16px ⇒ no iOS focus-zoom) |
| 187 | `.tl-contact-field__error` | 0.84rem | 13.44 | Per-field errors | OK (above floor; 650 weight helps) |
| 199 | `.tl-contact-privacy-note` | 0.88rem | 14.08 | Privacy helper | OK |
| 279 | `.tl-contact-validation-summary h3` | 1rem | 16 | Summary heading | OK |
| 332 | `.tl-contact-info-block h3` | 1rem | 16 | Aside block titles | OK |
| 338 | `.tl-contact-info-block p` | 0.92rem | 14.72 | Aside body | OK |
| 346 | `.tl-contact-info-block p + a` | 0.9rem | 14.4 | Aside links | OK |
| 352 | `.tl-contact-email` | 0.94rem | 15.04 | Email link | OK |
| 375 | `.tl-contact-hero h1` (≤640) | clamp(2.2rem, 11vw, 3rem) | 35.2–48 | Mobile h1 | OK |

Blade has no inline font sizes. **One violation total: `.tl-contact-optional`.**
(`home.css` `.tl-btn` at 0.95rem also applies to the submit — OK, shared, untouched.)

### Heading scale coherence

68 → 42 → 16 (h3s) → 16 body → 13–14 small. h1/h2 in the serif display face, the rest
Inter. Coherent; the h2→h3 drop is steep but both aside h3 and summary h3 are
functional headings, not display — acceptable. No change proposed.

### clamp() sanity

- h1 base: 320px ⇒ 5vw = 16px < 2.45rem min ⇒ 39.2px (but ≤640 override wins: 11vw = 35.2px = its own min — exact). 1440px ⇒ 72px, capped 68px. Sane.
- Hero copy: 320 ⇒ min 16px; 1440 ⇒ 20.2px capped 18px. Sane.
- h2: 320 ⇒ 30.4px; 1440 ⇒ 43.2 capped 42.4px. Sane.
- Padding clamps all resolve sensibly at both ends. No clamp issues.

### Line-heights

Labels 1.4 ✅ · inputs 1.45 ✅ · errors 1.45 ✅ · privacy note 1.6 ✅ · hero copy 1.7 ✅ ·
alerts 1.55 ✅ · h1 `1` — very tight, but display-serif at 39–68px with
`letter-spacing:-0.045em` is intentional; two-line wrap at ~380px still doesn't collide.
No changes proposed.

---

## 1C. Responsive

### Current breakpoints (2)

| Query | Effects |
|---|---|
| `max-width: 960px` | `.tl-contact-grid` 2-col → 1-col (aside drops below form) |
| `max-width: 640px` | Hero/section padding tightened, hero h1 re-clamped, panel/aside padding 22/18px, field rows 2-col → 1-col, submit full-width |

`prefers-reduced-motion` block: input transitions only (site-wide `.tl-btn` transition
gating lives in home.css — covered).

### Width walk

| Width | State | Verdict |
|---|---|---|
| 320 | 1-col everything, 18px card padding, inputs ~264px, h1 35px | ✅ fine |
| 380 | same | ✅ |
| 480 | same | ✅ |
| **641–767** | Field rows snap back to 2-col; panel is full-width so each input is ~ (width − ~80px)/2 ≈ **260–320px** — "Email address" + a real email gets tight; select option text can ellipse | ⚠️ cramped zone |
| 768 | 2-col rows ~320px each | ✅ borderline-fine |
| 900 | 1-col grid, wide panel, comfortable | ✅ |
| **961–1080** | Contact grid goes desktop 2-col while the **nav is still hamburger** (collapses ≤1080) — desktop page body under a mobile header | ⚠️ out-of-sync zone (nav restructure itself is the later cross-page task; the contact-side fix is moving the 960 grid break) |
| 1080–1280 | 2-col grid, form column ~700–790px, fields ~330px each | ✅ |
| 1280–1440+ | Container caps at 1220px; full-width subject/message ≈ 660px | ✅ acceptable (75ch-ish; no cap needed) |
| Turnstile overflow | N/A — no widget on this page | — |
| Error summary | Single flex row, wraps fine at 320 | ✅ |

### Recommendation: option (a) — re-anchor to 480 / 768 / 1080 now

Only two media queries exist, so migration is trivial and it fixes both ⚠️ zones in one
move. Migration table:

| Current rule | Current break | New break | Effect of move |
|---|---|---|---|
| Grid 2-col → 1-col | ≤960 | **≤1080** | Kills the 961–1080 desktop-body/mobile-nav mismatch; aside stacks a little earlier (harmless — panel gets wider) |
| Field rows → 1-col | ≤640 | **≤768** | Kills the 641–767 cramped 2-col zone; single-column fields up to 768 |
| Hero h1 re-clamp, tightened paddings, card padding 22/18, submit full-width | ≤640 | **≤480** | True-phone styling only on phones. 481–640 falls back to the base clamps — verified sane at 560px (section padding 28px, hero h1 39.2px, card padding ~24px). Submit reverts to auto-width above 480 (min-width 154px stays) |

Option (b) (patch the two zones, keep 640/960) is workable but leaves the page on
breakpoints the cross-page task will move anyway. **Recommend (a).** Your call at the gate.

### Hover gating + reduced motion

- **No `@media (hover: hover) and (pointer: fine)` gating exists anywhere** in
  contact.css (or home.css). contact.css's only hover rule (line 208) is a no-op —
  see 1F. Proposal: any hover styles added/kept in this pass get gated; shared home.css
  hovers stay untouched.
- `prefers-reduced-motion`: covered for inputs (contact.css) and buttons (home.css).
  The new spinner (1E-1) ships with its own RM variant. `scroll-behavior: smooth` in
  home.css is **not** RM-gated — shared file, report only.

---

## 1D. Colors / medical palette

Blade inline styles: none in contact.blade.php. All literals live in contact.css.

### Every color literal in contact.css

| Lines | Value | Used for | Classification | Proposal |
|---|---|---|---|---|
| 85, 309, 361 | `#E5E7EB` | Panel/aside border, info dividers, footer border | Off-palette (Tailwind gray-200) | → `var(--tl-border)` (= `rgba(31,42,55,.1)`, navy-derived, already a token) — D2 |
| 92 | `rgba(31, 42, 55, 0.07)` | Panel shadow | Neutral derivation (navy) | Keep |
| 171 | `rgba(76, 175, 147, 0.34)` | Focus ring | On-palette (green) | Keep, or swap to blue per D6 (`rgba(32,127,191,.30)`) |
| 181, 182, 186, 266 | `#B42318` | Invalid border/bar, error text, alert edge | Off-palette — **semantic error** | **Adopt as the approved error exception** (see below) |
| 197 | `#4B5563` | Privacy-note text | Neutral derivation (gray-600 one-off) | Keep — exists because `--tl-text-secondary` fails contrast on `--tl-page-bg` (4.33:1); this passes at 6.78:1 |
| 265 | `rgba(180, 35, 24, 0.3)` | Error alert border | Error derivation | Keep (part of the exception family) |
| 267 | `#7A271A` | Error alert text | Error derivation (dark) | Keep (9.33:1) |
| 268 | `#FFF7F6` | Error alert bg | Error derivation (tint) | Keep |
| 248 | `rgba(32, 127, 191, 0.35)` | Alert focus ring | On-palette (blue) | Keep for success; error alert gets red ring per D4 |
| 217 | `rgba(32, 127, 191, 0.2)` | Submit shadow | On-palette (blue) | Keep |
| 318 | `rgba(32, 127, 191, 0.16)` | Icon tile border | On-palette (blue) | Keep |
| var() refs | `--tl-page-bg/-surface/-text/-text-secondary/-blue/-blue-dark/-green/-green-dark/-pale-blue/-input-border` | Everywhere | On-palette / neutral tokens | Keep |

### Proposed semantic error exception

Standardize on the **`#B42318` family** already in use: `#B42318` text/border,
`#7A271A` alert strong text, `#FFF7F6` alert tint, `rgba(180,35,24,.3)` border. It
out-performs the house `--tl-danger` (`#DC2626`: 4.83:1 on white, 4.57:1 on `#FFF7F6`
vs 6.57 / 6.23 for `#B42318`) and is already the only red on the page. Optionally
promote to local custom properties at the top of contact.css
(`--tl-contact-error`, `--tl-contact-error-strong`, `--tl-contact-error-tint`) —
local file, no shared-file extraction.

### Contrast results (WCAG 4.5:1 text / 3:1 UI)

| Pair | Ratio | Verdict |
|---|---|---|
| Hero copy `#6B7280` on `#EBF5EE` | **4.33** | ❌ **Existing failure** (16–18px normal). Fix: `.tl-contact-hero__copy` → `#4B5563` (6.78:1, already the page's helper gray). This is the only place contact.css puts `--tl-text-secondary` on `--tl-page-bg` |
| `#6B7280` on `#FFFFFF` (panel intro, aside body, Optional) | 4.83 | ✅ |
| `#4B5563` on `#EBF5EE` (privacy note) | 6.78 | ✅ |
| `#B42318` on `#FFFFFF` / `#FFF7F6` | 6.57 / 6.23 | ✅ |
| `#7A271A` on `#FFF7F6` | 9.33 | ✅ |
| `#1B6EA5` eyebrow/links on `#EBF5EE` / `#FFFFFF` | 4.93 / 5.50 | ✅ |
| `#2B7359` success text on `#EBF5EE` | 5.09 | ✅ |
| `#1F2A37` on both backgrounds | 13.0–14.5 | ✅ |
| Submit: `#FFFFFF` on `#207FBF` | **4.33** | ❌ Existing failure, **shared** `.tl-btn--primary` in home.css (15.2px/700 — below the 18.66px-bold large-text bar). Out of scope; report only. A contact-local override to `--tl-blue-dark` bg (5.50:1) is possible if you want it — flagging as an optional gate item |
| Placeholder text | — | N/A — no placeholders anywhere in the form (good) |
| Disabled submit (opacity .68 ⇒ eff. white on `#61A5CE`) | 2.70 | ℹ️ WCAG-exempt (disabled). The "Sending…" label is briefly low-contrast; the 1E-1 spinner adds a non-text cue. No change required |
| Input border `#D1D5DB` on white | 1.47 | ⚠️ Below the 3:1 non-text guideline (WCAG 1.4.11 applies it to boundaries that are the only identifier). Optional fix: darken locally to `#8A94A0` (3.08:1). Flagging as optional — this matches the whole site's input treatment, so changing only contact may look inconsistent |

---

## 1E. Audit follow-ups

### 1E-1. Inline submit spinner (plan — exact diff shape)

Behavior today: submit handler disables the button and swaps label text to "Sending…";
`pageshow` re-enables (bfcache). Plan keeps every line of that logic; adds one element,
two JS statements, one CSS block.

**Markup** (`contact.blade.php`, inside the existing button, before the label span):

```html
<button type="submit" class="tl-btn tl-btn--primary tl-contact-submit" data-contact-submit>
    <span class="tl-contact-submit__spinner" data-submit-spinner hidden aria-hidden="true">
        <svg viewBox="0 0 16 16" width="16" height="16" fill="none">
            <circle class="tl-contact-submit__spinner-ring" cx="8" cy="8" r="6.25"
                stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                stroke-dasharray="29.5 9.8" />
            <circle class="tl-contact-submit__spinner-dot" cx="8" cy="8" r="3"
                fill="currentColor" />
        </svg>
    </span>
    <span data-submit-label>Send message</span>
</button>
```

`currentColor` ⇒ inherits the button's white. `hidden` + `aria-hidden` ⇒ zero AT
footprint; the accessible name remains the label text ("Sending…" during send, exactly
as today).

**JS** (`contact.js` — two statements, no logic changes):

```js
// in the submit handler, next to the existing label swap:
var spinner = form.querySelector('[data-submit-spinner]');
if (spinner) spinner.hidden = false;

// in enableSubmit(), next to the existing label reset:
var spinner = form.querySelector('[data-submit-spinner]');
if (spinner) spinner.hidden = true;
```

**CSS** (`contact.css`):

```css
.tl-contact-submit { gap: 9px; } /* .tl-btn is already inline-flex + centered */

.tl-contact-submit__spinner { display: inline-flex; }
.tl-contact-submit__spinner[hidden] { display: none; }

.tl-contact-submit__spinner svg { animation: tl-contact-spin 0.8s linear infinite; }
.tl-contact-submit__spinner-dot { display: none; }

@keyframes tl-contact-spin { to { transform: rotate(360deg); } }
@keyframes tl-contact-pulse { 0%, 100% { opacity: 0.45; } 50% { opacity: 1; } }

@media (prefers-reduced-motion: reduce) {
    .tl-contact-submit__spinner svg { animation: none; }
    .tl-contact-submit__spinner-ring { display: none; }
    .tl-contact-submit__spinner-dot {
        display: block;
        animation: tl-contact-pulse 1.8s ease-in-out infinite;
    }
}
```

Reduced-motion users get a gently pulsing dot (opacity-only, no movement) instead of
rotation; if you prefer fully static, drop the pulse animation line — say which at
the gate. Verified against wiring: no attribute the a11y audit protects is touched;
disable/re-enable and `pageshow` paths unchanged.

### 1E-2. Silent bot-token failure path (design proposal ONLY — nothing implemented)

**Problem.** `ProtectContactForm` 303s to a blank form (`neutralResponse()`) whenever
the `_contact_token` fails `verifyAndConsume()`. Three of those failures are legitimate
users, and they lose a fully-typed message with no explanation:

1. Tab open > 2h (`MAXIMUM_AGE_SECONDS = 7200`)
2. > 6 contact tabs (`MAX_ACTIVE_TOKENS = 6` slices oldest nonces out of the session)
3. Back-button resubmit (nonce already consumed — `unset` on first verify)

Also caught: submit < 2s after load (`MINIMUM_AGE_SECONDS`) — fast legitimate users
retrying after a validation fix, though `old()` input makes this rarer.

**Key observation:** the *display side already exists.* The view reads
`session('contact_error')` (renders the error alert with a mailto fallback) and
`$formValues` (repopulates fields via `ContactPageData::make()`, which whitelists with
`Arr::only`). The mail-failure path in `ContactController::store()` already does
`->withInput(...)->with('contact_error', ...)`. The fix is confined to making the
middleware use the same pattern for *trustworthy* failures.

**Proposed shape (DDD-compliant):**

1. **Domain (`app/Domains/Contact/Support/`):** change `ContactFormProtection::verifyAndConsume()`
   to return a verdict instead of `bool` — new enum
   `app/Domains/Contact/Enums/ContactTokenVerdict.php`:
   `Valid | Expired | Consumed | TooFast | Invalid`. (`Expired`/`Consumed`/`TooFast`
   are only reachable **after** the HMAC signature and session-nonce checks pass, so
   they cannot be forged by a bot fabricating tokens; `Invalid` covers bad/missing
   signature, malformed payload, unknown nonce.)
2. **HTTP (`ProtectContactForm`):** map verdicts:
   - Honeypot filled, or `Invalid` → current `neutralResponse()` unchanged (no signal
     to bots).
   - `Expired | Consumed | TooFast` → `redirect()->route('contact.show', status: 303)
     ->withInput($request->except(['website', '_contact_token', '_token']))
     ->with('contact_error', <friendly message>)`. Old input flows into the fields via
     the view's existing `old(..., $values[...])` chain; the whitelist in
     `ContactPageData` / `Arr::only` keeps junk keys out.
3. **Copy (needs approval when that task runs):** e.g. "Your form session expired, but
   your message is still below — please press Send again." (`Consumed` via back-button
   might deserve "It looks like this message was already submitted — if you didn't
   receive a confirmation, press Send again.")
4. **Untouched:** token format, HMAC, nonce store, age limits, throttle, controller,
   action/service/DTO/repository, view markup.

**Risk assessment:** differentiating only signature-valid failures leaks nothing useful
to bots (they'd need a real signed token from a real session first, at which point they
can already submit once). Session-copy of input is standard `withInput` flash — same
exposure as the existing mail-failure path. **Testing** (when implemented — by you):
unit-test the verdict enum boundaries; feature-test each redirect branch.

Effort if spun into its own task: S/M — 1 new enum, 2 edited files, tests.
**Nothing from this section is implemented in the current task.**

---

## 1F. Anything else (report only)

1. **Dead/no-op CSS:** `.tl-contact-page a:not(.tl-btn):hover` (contact.css:208) sets
   the same `--tl-blue-dark` as the non-hover rule — a no-op. Either delete or make it
   a real hover affordance (e.g. `text-decoration-thickness`), gated per 1C.
2. **Anchor targets under fixed nav** — promoted to D1 (the most user-visible defect
   found). Also affects the initial `#contact-...` focus jump from summary links.
3. **Error alert focus ring is blue** on a red alert (contact.css:248 applies one blue
   ring to all alerts) — promoted to D4.
4. **Aside `display: grid; gap: 0`** (contact.css:293-294) — `gap: 0` is inert; grid
   with default single column is just block flow. Harmless; could drop 2 lines.
5. **Invalid-state inset bar vs. border-radius:** the `inset 4px 0 0` red bar clips
   against the 12px radius at corners — cosmetic, visible on close look. If D5's error
   cleanup lands, consider `border-left-width: 4px` + reduced left radius instead;
   otherwise leave.
6. **Honeypot verified sound:** `aria-hidden` wrapper, `tabindex="-1"`,
   `autocomplete="off"`, fixed off-screen 1×1 with `pointer-events: none` — hidden from
   AT and keyboard. **Do not touch.**
7. **`aria-describedby` chains verified:** every `contact-*-error` id renders exactly
   when referenced; `contact-message` correctly carries `contact-privacy-note` in both
   branches; every `label[for]` matches an input id; summary anchors
   (`str_replace('_','-')`) match ids incl. `contact-enquiry-type`. Baseline is clean —
   Phase 3 re-verifies after edits.
8. **No dev server currently running** (`curl` to :8000 refused) — Phase 3's curl
   verification will need the app started (`php artisan serve` or your usual runner —
   not a test command).
9. **`scroll-behavior: smooth`** (home.css:40) isn't `prefers-reduced-motion`-gated —
   shared file, out of scope, noting for the cross-page pass.
10. **Eyebrow near-triplet** documented in 1B (0.78 / 0.78 / 0.76 rem + differing
    letter-spacing/margins across contact/about/policies) — consolidation deferred to
    the cross-page task as instructed.

---

## Gate 1 — items awaiting your decision

| Item | Ref | Recommendation |
|---|---|---|
| Anchor-jump `scroll-margin-top` | D1 | Approve |
| `#E5E7EB` → `var(--tl-border)` | D2 | Approve |
| Custom select chevron | D3 | Approve |
| Red focus ring on error alert | D4 | Approve |
| Optional-marker 0.78 → 0.8125rem | D5/1B | Approve |
| Error red standardized on `#B42318` family (+ optional local vars) | D5/1D | Approve |
| One-hue focus state (blue ring proposed) | D6 | Approve (pick blue or green) |
| Hero gradient wash | D7 | Approve (gradients only; watermark = say so) |
| Aside "Response time" block + card differentiation | D8 + C1 | Approve C1 verbatim |
| Hero copy change | C2 | Optional — your call |
| Submit icon | D9 | Optional |
| Two-column hero | D10 | Reject |
| Hero copy `#6B7280` → `#4B5563` (contrast fail fix) | 1D | Approve |
| Breakpoints: option (a) re-anchor 480/768/1080 | 1C | Approve (a) |
| Hover gating for any touched hover styles | 1C | Approve |
| Input border darken `#D1D5DB` → `#8A94A0` (contact-only) | 1D | Optional — site-consistency trade-off |
| Contact-local submit bg → `--tl-blue-dark` (4.33:1 shared-button fail) | 1D | Optional — else defer to cross-page |
| Inline spinner per 1E-1 plan (pulse vs static RM fallback) | 1E-1 | Approve (pulse) |
| Bot-token path: spin proposal into own task? | 1E-2 | Your call — design only, nothing implemented either way |
