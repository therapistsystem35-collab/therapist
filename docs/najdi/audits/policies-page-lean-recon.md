# Policies page — lean content + typography / responsive / palette recon

Date: 2026-07-21 · Phase 1 (read-only) · Author: Claude
Scope: `resources/views/public/policies.blade.php`, `public/css/filament/public/policies.css`, `public/js/filament/public/policies.js` (read-only)
Inputs: `docs/legal/policy-open-items.md`, `docs/legal/policy-data-inventory.md`, `docs/[04] Main/TheraLink-PRD.md`, `docs/najdi/audits/public-pages-ui-audit-2026-07-21.md`, `public/css/filament/public/home.css` (shared vars, read-only)

Approval codes: **K** = keep/condense, **A** = add, **C** = cut/do-not-add, **B** = banner, **V** = visual. Approve/reject by code at Gate 1.

---

## 0. Load-bearing recon facts

1. **The blade has NO draft banner, meta bar, tables, callouts, or counsel markers** — but policies.css already ships styles for all of them (`.tl-draft-notice`, `.tl-policy-meta`, `.tl-table-wrap`, `.tl-callout`, `.tl-counsel-item`, `.tl-process-list`, `.tl-responsibility-grid`, `.tl-visually-hidden`, `.tl-legal-section h4`). All are currently dead CSS from an earlier iteration. The meta bar and table styles are directly reusable; the red draft/counsel styles conflict with the palette doctrine (below).
2. **Canonical banner treatment** — `home.css:234-251` defines `.tl-notice`: *"Canonical informational notice — green-tinted card with a primary-blue accent border. Never red; red is reserved for genuine error/danger states."* The dead `.tl-draft-notice` in policies.css is red (`#dc2626`/`#fecaca`/`#fffafa`/`#991b1b`/`#fef2f2`) and violates this. The required draft banner should follow the `.tl-notice` treatment (§B).
3. **The two known `0.75rem` offenders** (`policies.css:232` meta `dt`, `:651` table `thead th`) are both in dead CSS — but the new content resurrects exactly those components (meta bar, cookie table), so they must be raised before reuse.
4. `home.css` (loaded by this page) sets `html { scroll-behavior: smooth }` with **no reduced-motion exemption**. home.css is out of scope; a page-local override in policies.css is possible (§V-04).
5. The data inventory (`policy-data-inventory.md`) supplies real technical expiries to anchor the retention section: session idle 120 min, recovery OTP 10 min, activation link 48 h, pending report-access request auto-declined at 7 days, upload reservation 5 min, Livewire temp uploads purged after 24 h. No business retention periods exist anywhere — all proposed numbers below are mine, marked `[PROPOSED — confirm]`.
6. **Factual discrepancy on the live page:** the third-parties section states **Mailtrap** as the email provider as fact. The inventory says the SMTP vendor "is not established" and open-items has "Identify the configured SMTP/email provider." Also **Cloudflare Turnstile is missing** from the third-party list even though it runs on sign-in/activation/recovery. Addressed in K-04.
7. PRD pricing: "Pricing will be determined after Phase 1 launch." Billing periods per plan flags: 1/3/6/12 months. Payment gateway is an in-repo **demo**. Refund text therefore cannot state amounts or currency — only period/renewal mechanics, all `[PROPOSED — confirm]`.
8. Prior audit items reconfirmed: no `/privacy` `/terms` aliases (routes — out of scope, backlog); no cache-busting query on policies.css/js (out of scope, backlog).

---

## 1A. Content plan

### Recommended structure (layered vs. flat)

**Recommendation: keep the current flat flow and slot new sections in.** A per-section "plain summary + detail" split would roughly double the length of a page whose whole premise is that the detail *is* short and plain-language. The existing pattern (one `tl-legal-lead` intro paragraph where a section needs it) already provides the layer. The overview pair-cards stay as the top-level layer.

**Final section order (11 TOC entries, was 7):**

| # | id | TOC label | Status |
|---|---|---|---|
| — | (meta bar, not a section) | — | NEW (A1) |
| 1 | `who-we-are` | Who Operates TheraLink | NEW (A5) |
| 2 | `information-we-collect` | What We Collect | KEEP (K1) |
| 3 | `who-can-see-it` | Who Can See It | KEEP + report-access add (K2/A7) |
| 4 | `data-storage` | Where It Is Stored | KEEP (K3) |
| 5 | `data-retention` | How Long We Keep It | NEW (A2) |
| 6 | `third-parties` | Third Parties | KEEP + Turnstile/Mailtrap fix (K4) |
| 7 | `cookies` | Cookies | NEW (A4) |
| 8 | `security-incidents` | Security Incidents | NEW (A3) |
| 9 | `children-guardians` | Guardians and Minors | KEEP (K5) |
| 10 | `policy-contact` | Your Choices and Contact | KEEP (K6) |
| 11 | `terms-of-service` | Terms of Service | KEEP + A6/A8 inside |

Rationale for order: identity → what → who → where → how long → processors → cookies → incidents → guardians → rights → terms. `information-we-collect` keeps its id (it is the scroll-spy JS fallback literal, `policies.js` line 38 — no JS change needed).

Terms h3 order inside §11: Accounts and acceptance (merged K7+A8a) → Clinical record ownership (K8) → Subscriptions and billing (K9) → Cancellation and refunds (NEW A6) → Protect your account (K10) → Suspension (K11) → Medical decisions (K12) → Governing law and courts (K13+A8b) → Changes to this document (NEW A1c) → Contact (K14).

### KEEP — present, verified, condense proposals

All eleven items from the prior audit's "covers well" list are verified present. Most text is already lean; only three changes proposed.

- **K1 `information-we-collect`** — keep verbatim. No condensation needed.
- **K2 `who-can-see-it`** — keep both paragraphs verbatim; A7 appends one new paragraph (see ADD).
- **K3 `data-storage`** — keep verbatim.
- **K4 `third-parties` — CORRECTION + ADD bullet.**
  - Before (bullet 2): `**Mailtrap** — outbound email for contact enquiries, account messages, and recovery flows where email is used.`
  - After: `**Mailtrap** <mark>[PROPOSED — confirm email provider]</mark> — outbound email for contact enquiries, account messages, and recovery flows where email is used.`
  - New bullet (after Twilio): `**Cloudflare Turnstile** — bot protection on the sign-in, account-activation, and password-recovery forms.`
- **K5 `children-guardians`** — keep verbatim.
- **K6 `policy-contact`** — keep verbatim (heading, both paragraphs, contact `dl`).
- **K7 Terms / "Invite-only accounts" — CONDENSE-MERGE with A8a** into one h3 "Accounts and acceptance" (verbatim in A8a). Net: one h3 removed, acceptance clause gained, ~zero length change.
- **K8 "Clinical record ownership"** — keep verbatim.
- **K9 "Subscriptions and billing"** — keep verbatim.
- **K10 "Protect your account"** — keep verbatim.
- **K11 "Suspension"** — keep verbatim.
- **K12 "Medical decisions"** — keep verbatim.
- **K13 "Governing law" → "Governing law and courts"** — replaced by A8b.
- **K14 "Contact"** — keep verbatim.
- **K15 (micro) Overview privacy card description** — Before: `What we collect, who can see it, where it is stored, and your choices.` After: `What we collect, who can see it, where it is stored, how long we keep it, and your choices.`

### ADD — verbatim drafts

Markers render via a new inline element (see §B marker styling):
`<mark class="tl-policy-marker">[PROPOSED — confirm]</mark>` / `[PLACEHOLDER — …]`.

---

**A1 — Meta bar** (reuses `.tl-policy-meta`, placed directly under the draft banner, above the overview; included in print). Four cells:

> **Status** — Draft — pending legal review
> **Effective date** — [PLACEHOLDER — set on approval]
> **Last updated** — [PLACEHOLDER — date]
> **Version** — [PLACEHOLDER — e.g. 0.1-draft]

**A1c — Terms h3 "Changes to this document"** (one paragraph, near end of terms):

> We announce updates to this page by changing the "Last updated" date above. Material changes are announced to account holders in advance through the platform or by message, with at least [PROPOSED — confirm: 30 days] notice before they take effect.

---

**A2 — Section `data-retention` — "How long we keep data"** (TOC label "How Long We Keep It"):

> ## How long we keep data
>
> *(lead)* TheraLink keeps data only as long as it is needed for care records, account administration, and legal obligations. Every period below is a proposed default and must be confirmed before this policy is final.
>
> - **Account records** — kept while the account is active. After an account is closed, identity and account records are deleted or anonymized within [PROPOSED — confirm: 12 months].
> - **Clinical records** — kept while the treating practice's subscription is active. Clinical records belong to the practice, and professional recordkeeping rules may require the practice to keep them for longer minimum periods.
> - **When a practice ends its subscription** — the practice can export its records for [PROPOSED — confirm: 60 days] after termination. After the export window closes, records are deleted from live systems within [PROPOSED — confirm: 90 days].
> - **Audit logs** — records of who accessed or changed data are kept for [PROPOSED — confirm: 24 months] to support security and accountability.
> - **Operational logs** — technical logs are kept for [PROPOSED — confirm: 90 days].
> - **Contact form messages** — delivered by email and kept in the support mailbox for [PROPOSED — confirm: 12 months].
>
> Some data expires automatically much sooner: signed-in sessions end after 120 minutes of inactivity, password-recovery codes expire after 10 minutes, account-activation links expire after 48 hours, and temporary upload files are cleaned up within 24 hours.

(The final paragraph states observed application behavior from the data inventory — facts, not proposals.)

---

**A3 — Section `security-incidents` — "Security incidents"**:

> ## Security incidents
>
> If we identify a security incident affecting personal or clinical data, we contain and investigate it, then notify the affected practices and account holders without undue delay — our target is within [PROPOSED — confirm: 72 hours] of confirming the incident — including what happened, what data was involved, and what we are doing about it. Where notification to an authority is legally required, we make it within the required timeframe.

---

**A4 — Section `cookies` — "Cookies"** (reuses `.tl-table-wrap`; wrapper gets `tabindex="0"` for keyboard scroll):

> ## Cookies
>
> TheraLink uses essential cookies only. There are no analytics, advertising, or tracking cookies, so no cookie consent banner is shown.
>
> | Cookie | What it does | How long it lasts |
> |---|---|---|
> | Session cookie | Keeps you signed in to your account | Expires after 120 minutes of inactivity |
> | `XSRF-TOKEN` | Protects forms against request forgery | Same lifetime as the session |
> | Cloudflare Turnstile | Distinguishes people from bots on sign-in, activation, and password-recovery forms | Set and managed by Cloudflare [PROPOSED — confirm configuration] |

(Table min-width will be reduced from the dead rule's 760px to 560px — 3 narrow columns don't need 760; see V-06.)

---

**A5 — Section `who-we-are` — "Who operates TheraLink"** (first section):

> ## Who operates TheraLink
>
> TheraLink is operated by [PLACEHOLDER — full legal entity name], [PLACEHOLDER — commercial registration number], with its registered address at [PLACEHOLDER — registered address], Lebanon. This entity is responsible for the platform and the data handling described on this page.

---

**A6 — Terms h3 "Cancellation and refunds"** (after "Subscriptions and billing"):

> ### Cancellation and refunds
>
> [PROPOSED — confirm] Subscriptions run for the agreed billing period (for example 1, 3, 6, or 12 months). Cancelling stops the next renewal; access continues until the end of the period already paid. Amounts already paid are not refunded for partial or unused periods, except where a billing error occurred or applicable law requires a refund. Exporting your records after termination is described in <a href="#data-retention">How long we keep data</a>.

---

**A7 — Report-access consent semantics** (third paragraph appended to `who-can-see-it`):

> Patients and linked guardians see clinical reports through the patient portal only after the patient or guardian approves a report-access request from their therapist. A request that is not answered is automatically declined after 7 days, and the therapist can send a new request later.

---

**A8a — Terms h3 "Accounts and acceptance"** (replaces "Invite-only accounts", merged per K7):

> ### Accounts and acceptance
>
> TheraLink accounts are created by invitation — there is no public sign-up. Admins create therapist accounts; therapists or admins create patient and guardian accounts linked to a practice. By activating your account, or by signing in and using the platform, you accept these terms — for guardian accounts, on behalf of the patient you are authorized to represent. [PROPOSED — confirm acceptance mechanics]

**A8b — Terms h3 "Governing law and courts"** (replaces "Governing law"):

> ### Governing law and courts
>
> These terms are governed by the laws of **Lebanon**, and the courts of [PLACEHOLDER — city, e.g. Beirut], Lebanon have jurisdiction over any dispute. [PROPOSED — confirm]

---

### CUT / DO NOT ADD — the argument for the lean page

Everything below is a deliberate exclusion from the public page, mapped to `policy-open-items.md`. Nothing here is dropped from the *process* — it stays on the counsel checklist; it just does not belong on the page (yet, or ever).

**Counsel-input only — publishing a guess is worse than absence:**
1. Law No. 81/2018 article citations, Article 98 references, Ministry declaration status — open-items explicitly requires counsel to confirm references first. (The prior audit suggested adding a lawful-basis mapping; deliberately rejected for the public page — `policy-data-inventory.md` is the counsel-review vehicle for it.)
2. Per-purpose lawful-basis table — same reason; "do not rely on one basis for all processing" cuts both ways: an unconfirmed table is a liability.
3. Controller / processor / joint-controller role statements — unresolved open item.
4. Cross-border transfer basis — open-items says verbatim "do not state one publicly until counsel confirms it."
5. Competent authority / Ministry complaint contact — name it only when counsel confirms which authority and when naming is appropriate.
6. Named privacy lead / DPO — open-items warns against calling anyone a DPO without a confirmed appointment.
7. Warranty, liability cap, and indemnity clauses — open-items: "do not publish aggressive generic boilerplate"; counsel drafts these.
8. Arbitration — "do not add unless expressly approved."
9. Guardian age thresholds, evidence-of-authority, contest/handoff rules — undefined; the current guardian section describes actual product behavior without inventing law.
10. Report versioning, correction-notification, approval-withdrawal semantics — undecided product+legal questions; A7 states only what the system verifiably does today.

**Internal ops / DPA material — wrong audience:**
11. Backup/snapshot inventory, restoration access, deletion propagation — internal records governance.
12. Audit-log deletion authority, device-fingerprint retention detail, token-purge schedules — internal retention schedule detail; the page states outcomes (A2), not runbooks.
13. Twilio region/templates/subprocessors, LogBull topology, Turnstile widget configuration, SMTP provider processing locations — subprocessor-register and DPA material.
14. Subprocessor change-notification process — internal register process; A1c covers user-facing announcements.
15. Detailed security-measures description — open-items wants a public description that does not expose implementation detail; the existing one-sentence summary in `data-storage` plus A3 is that description.

**Premature before launch scale / real billing:**
16. Pricing, currency, taxes, invoicing detail — PRD: pricing TBD after Phase 1; the gateway is a demo that must be replaced before any real billing representation. A6 covers mechanics only.
17. Service availability / SLA / maintenance-window commitments — no commitments exist; do not manufacture them.
18. Professional-license verification requirements — unconfirmed.
19. Storage/patient-limit consequence details, grace periods — plan-specific, communicated at account setup per K9.
20. Coordinated vulnerability-disclosure process — not offered yet; add when real.

**Duplicative / not needed:**
21. Cookie consent banner — essential-only cookies (A4); open-items: "do not add one unless nonessential technology or counsel requires it."
22. IP-ownership clauses beyond K8's simple statement — counsel item; the short ownership statement suffices for a draft.
23. U.S. protected-health terminology (HIPAA-style language) — publication-gate item explicitly forbids it; verified absent, keep it that way.

---

## 1B. Draft banner (required)

**Placement:** first element inside `.tl-policies-intro` (the container right under the hero), full content-width like the old dead notice, pulled up over the hero border with a small negative margin — visually "stamped" on the document before anything else. Above the overview cards, above the meta bar (A1). Present in **print** (recommended: yes — a printed copy circulating without the draft mark is exactly the failure mode the legal gate exists to prevent).

**Styling — palette-compliant, per the `.tl-notice` doctrine (green tint + primary-blue left border, never red):**

- Container: background `var(--tl-pale-green)`, `border: 1px solid rgba(76, 175, 147, 0.35)`, `border-left: 4px solid var(--tl-blue)`, radius `var(--policy-radius)`, same grid-with-icon layout as the dead notice (icon: `document-text` or `pencil-square` heroicon in `--tl-blue-dark` on white chip).
- Badge pill: `DRAFT — PENDING LEGAL REVIEW` — uppercase, `0.8125rem`, weight 800, letter-spacing 0.08em, color `var(--tl-blue-dark)`, background `#fff`, `1px solid rgba(32, 127, 191, 0.3)` border, radius 999px.
- Body text `var(--policy-text)` / secondary `#465362` (7.85:1 on the tint's near-white, passes).
- The dead red `.tl-draft-notice` / `.tl-draft-badge` / `.tl-callout--draft` / `.tl-counsel-item` rules are **replaced** (red family removed from policies.css).

**Exact wording:**

> **DRAFT — PENDING LEGAL REVIEW**
>
> **This page is a working draft, not a final legal document.**
>
> It describes how TheraLink is built to operate, but it has not yet been reviewed or approved by legal counsel. Anything marked [PLACEHOLDER] or [PROPOSED — confirm] is still to be decided. Do not rely on this page until the draft notice is removed.

**Print stylesheet:** banner kept visible; box-shadow already stripped; add `border-left` kept (prints as solid gray on b/w — still reads as a flag) and ensure the badge pill border prints.

**[PROPOSED]/[PLACEHOLDER] marker styling** (`mark.tl-policy-marker`): background `var(--tl-pale-blue)`, color `var(--tl-blue-dark)` (4.96:1 ✓), `1px dashed rgba(32, 127, 191, 0.45)` border, radius 5px, padding 1px 6px, `font-size: 0.8125rem`, weight 650, `white-space: normal`. Subtle but unmistakably provisional; prints as a bordered chip.

---

## 1C. Typography & text size

### Full `font-size` inventory (policies.css, 39 declarations; 1rem = 16px)

| Line | Selector | Value | px | Verdict |
|---|---|---|---|---|
| 51 | `.tl-policies-eyebrow`, `.tl-legal-section__eyebrow` | 0.76rem | 12.2 | OK as spaced-uppercase kicker (0.16em); ≥0.75 floor for kickers |
| 103 | hero h1 | clamp(2.5rem, 5vw, 4.6rem) | 40–73.6 | OK |
| 114 | hero lead | clamp(1rem, 1.4vw, 1.14rem) | 16–18.2 | OK |
| 187 | `.tl-draft-badge` (dead) | 0.72rem | 11.5 | **Below absolute floor** — restyled to 0.8125 in §B |
| 194 | `.tl-draft-notice h2` (dead) | 1.16rem | 18.6 | OK (reused by banner) |
| 202 | `.tl-draft-notice p` (dead) | 0.96rem | 15.4 | OK |
| 232 | `.tl-policy-meta dt` (dead→reused) | **0.75rem** | 12 | **Offender #1** — readable label, only 0.06em spacing → raise to 0.8125rem |
| 241 | `.tl-policy-meta dd` (dead→reused) | 0.91rem | 14.6 | OK |
| 258 | overview h2 | clamp(1.8rem, 3vw, 2.7rem) | 28.8–43.2 | OK |
| 319 | overview card strong | 1rem | 16 | OK |
| 325 | overview card desc | 0.88rem | 14.1 | OK |
| 335 | overview card link | 0.82rem | 13.1 | OK (≥13px) |
| 369 | `.tl-policy-toc__title` | 0.76rem | 12.2 | OK as kicker (0.1em spacing) |
| 390 | `.tl-policy-toc a` | 0.83rem | 13.3 | OK |
| 436 | legal h2 | clamp(1.6rem, 2.6vw, 2.4rem) | 25.6–38.4 | OK |
| 443 | legal h2 --major | clamp(1.9rem, 3vw, 2.65rem) | 30.4–42.4 | OK |
| 449 | legal h3 | clamp(1.2rem, 1.8vw, 1.42rem) | 19.2–22.7 | OK |
| 457 | legal h4 (dead) | 1rem | 16 | OK (unused; keep for future) |
| 464 | legal p/li/dd | clamp(1rem, 1.1vw, 1.0625rem) | 16–17 | See reading-comfort note — clamp preferred term inert below 1454px viewport |
| 479 | `.tl-legal-lead` | clamp(1.06rem, 1.3vw, 1.16rem) | 17–18.6 | OK |
| 554 | callout h3 (dead) | 1.08rem | 17.3 | OK |
| 558 | callout p/li (dead) | 0.95rem | 15.2 | OK |
| 600 | process ::before (dead) | 0.78rem | 12.5 | Numeral badge, not resurrected — moot |
| 606/612 | process strong/span (dead) | 0.96/0.95rem | 15.4/15.2 | Moot |
| 636 | `.tl-table-wrap table` (dead→reused) | 0.86rem | 13.8 | OK |
| 651 | `.tl-table-wrap thead th` (dead→reused) | **0.75rem** | 12 | **Offender #2** — 0.035em spacing is not "generous kicker" spacing → raise to 0.8125rem |
| 680 | table `code` (dead→reused) | 0.82rem | 13.1 | OK |
| 687 | `.tl-table-note` (dead) | 0.88rem | 14.1 | OK |
| 707 | responsibility p (dead) | 0.94rem | 15 | Moot |
| 723 | `.tl-counsel-item strong` (dead) | 0.78rem | 12.5 | Removed with red family |
| 730 | counsel p (dead) | 0.96rem | 15.4 | Removed with red family |
| 757 | confirmation dt | 0.82rem | 13.1 | OK |
| 766 | confirmation dd | 0.89rem | 14.2 | OK |
| 793 | contact h2 | clamp(1.65rem, 2.6vw, 2.3rem) | 26.4–36.8 | OK |
| 873 | mobile TOC summary | 0.93rem | 14.9 | OK |
| 891 | summary ::after | 1.2rem | 19.2 | OK (glyph) |
| 915 | mobile TOC a | 0.82rem | 13.1 | OK |
| 951 | hero h1 ≤767 | clamp(2.5rem, 11vw, 3.5rem) | 40–56 | OK |
| 1073 | hero h1 ≤479 | clamp(2.42rem, 12.3vw, 3.15rem) | 38.7–50.4 | OK at 320 (12.3vw = 39.4px) |

**Below-floor summary:** 0.72rem ×1 (dead badge — replaced), 0.75rem ×2 (dead but resurrected — raise to 0.8125rem). Everything actually rendered today is ≥ 0.82rem body / 0.76rem kickers. Floor after Phase 2: **0.8125rem readable / 0.76rem kickers**.

### Long-form reading comfort (V-07)

- Body is effectively **16px** for every viewport below 1454px (the clamp's `1.1vw` preferred term only exceeds the 1rem min above that width) — the clamp is inert for nearly all readers.
- **Line length is the real problem:** the article column is 820px; at ≥1024px section padding is up to 62px per side → ~696px of text at 16px ≈ **85–90 characters per line**. Comfortable long-form range is 60–75ch. Fewer, better sections deserve this fix.
- **Proposal:** `font-size: 1.0625rem` (17px, fixed — drop the inert clamp), `line-height: 1.75`, and `max-width: 70ch` on `p`, `ul`, `ol`, `dl` inside `.tl-legal-section` (tables/callouts stay full-width). Paragraph spacing 18px → keep. `tl-legal-lead` unchanged (already 17–18.6px).

### Heading scale & eyebrow triplet

- Scale h1 73.6 → section h2 38.4 (major 42.4) → h3 22.7 → body 17: coherent, ratios ~1.7–1.9. No change proposed. The `--major` h2 variant is a nice terms-vs-privacy distinction — keep.
- `tl-policies-eyebrow` / `tl-about-eyebrow` / `tl-contact-eyebrow` triplet confirmed near-identical (documented only — consolidation is the later cross-page task; **no change here**).

### clamp() sanity — 320px and 1440px

All clamps evaluated at both ends (table above): no inversion, no sub-minimum results. Hero h1 at 320px = 39.4px (fits ~2 words/line with the balanced wrap — acceptable, matches other pages). At 1440px hero h1 = 72px within its 850px max-width — fine.

### Print stylesheet — current + impact

Current: hides nav/TOC/overview/contact/footer, flattens hero, keeps `.tl-draft-notice` and `.tl-policy-meta` rules (both dead — they will finally do something). Gaps the new content exposes:
- `.tl-table-wrap` has `overflow-x: auto` + `min-width: 760px` table → the cookie table would clip on A4 portrait. Add print rule: `.tl-table-wrap { overflow: visible; } .tl-table-wrap table { min-width: 0; }`.
- Banner: keep visible in print (per §B). Marker chips print with their dashed border — provisional values stay flagged on paper. ✔
- `break-inside: avoid-page` per section still correct with the larger section count.

---

## 1D. Responsive

### Current breakpoint map

| Breakpoint | What changes | Notes |
|---|---|---|
| ≤1150 | 4-col overview grid → 2 (selector `:not(--pair)` — **dead**, markup only has the pair grid); card min-heights; TOC layout 260→238px | Almost entirely dead/minor |
| ≤1023 | Hero icon shrinks; **desktop sidebar TOC hidden, mobile `<details>` TOC shown (3-col link grid)**; article un-grids | The TOC swap point |
| ≤767 | Container gutter 28px; hero goes single-col, icon hidden; overview 1-col; mobile TOC 2-col; section padding 34/22; contact stacks | |
| ≤479 | Gutter 24px; hero h1 smaller; mobile TOC 1-col; section padding 32/19; buttons full-width | |

### Walkthrough 320 → 1280

- **320:** container 296px; section text width 258px — fine at 16–17px. Cookie table scrolls inside wrapper (needs `tabindex="0"`). Hero h1 39px OK. Mobile TOC 1-col, 11 links × 44px = tall but collapsed by default — fine.
- **380/480:** no issues; 480 sits just above the 479 cut — gutter jumps 24→28px, invisible.
- **768:** mobile TOC 3-col with 11 links = 4 rows — fine. Overview cards 2-up OK.
- **900:** same zone, comfortable.
- **1024–1080 — the broken zone:** desktop sidebar TOC appears at 1024, but the **nav collapses to hamburger below 1080** (public-nav) → for 56px of widths you get desktop TOC + mobile hamburger nav, restructuring out of sync. Layout math: 260+820+48gap = 1128 > 1024 viewport−40 gutter = 984 → the 1150 rule's 238+720+40 = 998 also overflows 984 by 14px… mitigated only by grid minmax shrinking the 720 column. Cramped.
- **1080–1150:** 238+720+40 = 998 fits ≥1038. OK but the narrower column is applied needlessly up to 1150.
- **1280:** full 260+820 layout, comfortable.

### TOC with the new section set

11 entries at 38px min-height ≈ 460px sticky column — fits the `max-height: calc(100vh − nav − 48px)` scroll guard on short laptops (scrolls internally if not). Labels stay ≤ 3 words. Mobile `<details>`: 11 links, 3-col/2-col/1-col grids — all fine. **Verdict: current TOC pattern holds with the new structure.**

### Touch targets

- Mobile TOC links `min-height: 44px` ✔; summary 52px ✔.
- Desktop sidebar TOC links 38px — desktop-pointer context, acceptable (and would become 44px-safe zone only at the cost of a taller sticky column; no change proposed).

### Breakpoint recommendation — **Option (a): re-anchor to 480/768/1080 now**

This page's 1150 block is mostly dead and its 1023 block is exactly the out-of-sync problem; re-anchoring is nearly free here and fixes the 1024–1080 broken zone by moving the TOC swap to the same point the nav collapses.

| Current | New | Contents |
|---|---|---|
| ≤1150 | **≤1080** (merged) | Drop dead `:not(--pair)` rules; keep card min-heights if still relevant; narrow-layout rule becomes moot (below) |
| ≤1023 | **≤1080** | TOC swap, hero icon shrink, article un-grid — now aligned with nav collapse |
| ≤767 | **≤768** | Unchanged contents |
| ≤479 | **≤480** | Unchanged contents |

Net: 4 blocks → 3 (`1080 / 768 / 480`), no zone where nav and page disagree, and the cramped 1024–1080 sidebar zone disappears entirely (sidebar only renders ≥1081 where 260+820+48 = 1128 fits 1081−40… **check: 1041 < 1128** — so the ≥1081 zone needs the grid to shrink: keep `grid-template-columns: 238px minmax(0, 1fr)` between 1081–1150 → simplest is to make the base layout `260px minmax(0, 820px)` with `justify-content: center` (already) and let minmax absorb it; at 1081 the article gets ~743px — fine). Implementation detail noted for Phase 2.

### Hover gating + reduced motion

- **policies.css has NO `(hover: hover)` gating** — `.tl-policy-overview-card:hover` and `.tl-policy-toc a:hover` stick on touch. (The prior audit's "hover correctly gated" finding was about other files.) Proposal V-03: wrap both in `@media (hover: hover) and (pointer: fine)`.
- `prefers-reduced-motion` block exists for the card transition ✔, but **smooth scrolling is not covered**: `home.css` sets `html { scroll-behavior: smooth }` un-gated, and TOC anchor jumps animate for reduced-motion users. home.css is out of scope → page-local fix in policies.css: `@media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } }` (policies.css loads only on this page, so the effect is page-local). Proposal V-04.

---

## 1E. Colors / medical palette

### Full color-literal inventory (policies.css; blade has zero inline styles/colors ✔)

| Value | Where | Classification | Action |
|---|---|---|---|
| `var(--tl-blue/green/pale-*/surface/page-bg/text/text-secondary/blue-dark/green-dark)` | throughout | **On-palette** (PRD + shared derivations) | keep |
| `#9ca3af` (`--policy-muted`) | meta dt (dead) | PRD "null/placeholder" neutral — but **2.54:1 on white, fails for text** | never use for readable text; meta dt → `var(--tl-text-secondary)` (4.83 ✓) |
| `#e5e7eb` (`--policy-border`) | borders | neutral derivation | keep |
| `#dc2626` (`--policy-danger`) | dead draft notice | PRD semantic danger — **wrong use** (informational banner) | removed with red family |
| `#fecaca` `#fffafa` `#fef2f2` `#991b1b` `#f2a6a6` | dead draft/counsel rules | **off-palette red family** | removed; banner restyled per §B |
| `#536170` | TOC links, mobile TOC, (dead) process span | neutral blue-gray derivation of `#1F2A37` | keep (5.72 on pale blue ✓, 6.34 on white ✓) |
| `#465362` | legal body text | neutral derivation | keep (7.85 ✓) |
| `#344453` | legal lead, table head text | neutral derivation | keep (10.01 ✓ / 9.03 on pale blue ✓) |
| `#4b5563` | dead draft p | neutral derivation | inherits banner restyle |
| `#f8fcfb` `#fbfcfc` `#f8fafc` | hero gradient stop, zebra rows, neutral callout | near-white neutrals | keep |
| `#fff` / `rgba(255,255,255,.76/.94)` | chips, nav | surface | keep |
| `rgba(32,127,191,*)` ×~12 | borders, tints, focus, shadows | blue derivations | keep |
| `rgba(76,175,147,*)` | hero tint, (new banner border) | green derivations | keep |
| `rgba(31,42,55,*)` | shadows | text-color shadows | keep |

### Contrast results (computed, WCAG 2.x)

Passing (all currently-rendered text): body `#465362`/white 7.85 · lead 10.01 · TOC `#536170`/pale-blue 5.72 · links `#1B6EA5`/white 5.50 · eyebrows `#1B6EA5`/pale-blue 4.96, /page-bg 4.93 · secondary `#6B7280`/white 4.83, /page-bg 4.33 (≥18.6px bold or large only — used for hero lead at 16–18px… lead is 16px+ regular → **4.33 on page-bg technically < 4.5**; but the hero lead sits on the hero gradient (near-white `#f8fcfb`→pale tints ≈ 4.7–4.8) — borderline. Flag: hero lead could darken to `#5a6672` or `#536170` (V-08, small).
Failures (dead CSS only): `#9ca3af` meta dt 2.54 — fixed by resurrection rule above. White-on-`#4CAF93` (hero lock chip, 2.67) is a decorative icon, not text — acceptable, no change.
Banner pairings (new): badge `#1B6EA5` on white 5.50 ✓; body `#465362` on `--tl-pale-green` ≈ 7.3 ✓; marker `#1B6EA5` on `--tl-pale-blue` 4.96 ✓.

### Section rhythm & drift

Hero (tinted gradient) → page-bg `#EBF5EE` → white document card with blue/green accents → gradient contact card: rhythm is right, on-brand, no generic-SaaS drift found. Blue = structure/links, green = positive/secondary accents, consistently. **No L-sized proposals.** Print degrades to white/gray correctly (backgrounds stripped by print block + browser default).

---

## 1F. Anything else (report-only)

1. **Dead CSS inventory** (unused by current blade): `.tl-visually-hidden`, `.tl-draft-notice*`, `.tl-draft-badge`, `.tl-policy-meta*`, `.tl-callout*` (4 variants), `.tl-process-list*`, `.tl-table-wrap*`, `.tl-table-note`, `.tl-responsibility-grid*`, `.tl-counsel-item*`, `.tl-legal-section h4`, `.tl-table-wrap tbody th` etc. Phase 2 reuses meta/table/callout; red family + process-list + responsibility-grid + counsel-item stay dead → propose removing unrecovered dead rules (V-06).
2. **Duplicate declaration:** `.tl-policies-hero__icon` has `overflow: hidden;` twice (lines 124–125).
3. **Dead media rules:** the ≤1150 `:not(--pair)` overview-grid rules target markup that doesn't exist.
4. **Scroll-spy edge cases:** fallback literal `'information-we-collect'` in policies.js survives (id kept). Clicking a link sets `aria-current` immediately and the observer may briefly re-assign during smooth scroll — cosmetic, known IO pattern, no change. With 11 sections the `-14%/-72%` rootMargin band still selects sensibly (shortest new section, `who-we-are`, is one paragraph — it can be skipped over at large viewports if it never enters the band; acceptable, it's the first section and selected by default/fallback).
5. **Anchor targets:** `scroll-margin-top` on sections ✔ — new sections inherit via `.tl-legal-section`.
6. **`.tl-table-wrap` keyboard access:** focus-visible style exists but scrollable region needs `tabindex="0"` in markup (Phase 2 blade detail) — otherwise keyboard users can't scroll the cookie table.
7. Backlog (out of scope, already in prior audit): `/privacy`+`/terms` redirects; asset cache-busting; nav collapse at 1080 lives in shared home.css (this task only aligns policies.css *to* it).

---

## Ranked visual proposal list

| # | Size | Proposal |
|---|---|---|
| V-01 | S | Raise resurrected `0.75rem` → `0.8125rem` (meta dt, table thead th); dead 0.72 badge superseded by §B badge at 0.8125 |
| V-02 | S | Meta `dt` color `#9ca3af` → `var(--tl-text-secondary)` (contrast fix) |
| V-03 | S | Gate `:hover` rules behind `@media (hover: hover) and (pointer: fine)` |
| V-04 | S | Page-local `@media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } }` |
| V-05 | S | Remove duplicate `overflow: hidden`; remove dead `:not(--pair)` grid rules |
| V-06 | S | Remove unrecovered dead CSS (red family, process-list, responsibility-grid, counsel-item); cookie-table `min-width` 760→560px; print table fix (`overflow: visible; min-width: 0`) |
| V-07 | M | Reading comfort: body `1.0625rem`/`1.75` fixed (drop inert clamp), `max-width: 70ch` on legal text blocks |
| V-08 | S | Hero lead color `#6B7280` → `#536170` (borderline 4.33 → ~5.8) |
| V-09 | M | Breakpoint re-anchor to 480/768/1080 (Option a, migration table in §1D) |
| V-10 | M | Draft banner + marker styles per §B (replaces red draft CSS) |

---

*Phase 1 complete. Awaiting Gate 1 approval — item by item (K/A/C/B/V codes).*

---

## Phase 2 addenda (2026-07-21)

### Counsel agenda (per Gate 1 — C1/C2/C5)

- **C1/C2 correction:** this recon originally said `policy-data-inventory.md` "is the counsel-review vehicle" for the lawful-basis mapping. Verified during Phase 2: the inventory records a **purpose** per data category (raw input material) but contains **no lawful-basis column or mapping**. Counsel must derive the per-purpose basis mapping from the inventory — add "produce lawful-basis mapping from data inventory" explicitly to the counsel review agenda; it does not yet exist anywhere.
- **C5:** the competent Ministry/authority for complaints is a question only counsel can answer — carry to the counsel agenda; do not name any authority on the public page until confirmed.

### V-04 supersession note

`policies.css` now carries a page-local `@media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } }` that patches home.css's un-gated `html { scroll-behavior: smooth }`. When the cross-page consolidation task gates smooth scrolling at source in home.css, **remove the policies.css override** (it becomes redundant, not harmful).
