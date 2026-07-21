# Public pages — full UI/UX audit & test report

Date: 2026-07-21 · Scope: `/home`, `/about`, `/contact`, `/policies`, `/login` (+ root `/`)
Method: live testing against local nginx (`localhost:8080`) with curl (routes, assets, form POSTs, headers) plus full static analysis of every public Blade view, CSS file, and JS file. No headless browser is installed in this environment, so viewport checks are CSS-analysis based, not screenshot based. Framed against the checklist areas in `docs/[07] Skills/ui-audit.md`.

---

## 1. Live test results (all pass unless noted)

| Check | Result |
|---|---|
| `/` | 302 → `/login` (intentional "auth-first", see finding 2.1) |
| `/home`, `/about`, `/contact`, `/policies`, `/login` | 200, all under 40 ms locally |
| `/terms`, `/privacy` | 404 — no redirect to `/policies` anchors |
| Every CSS/JS/font/image referenced by all five pages | 200 — zero broken assets |
| Contact form invalid POST | 302 back with per-field errors + summary rendered, typed input preserved ✔ |
| Contact form protections | CSRF + honeypot + signed timed token (min 2 s, max 2 h, 6 per session) + `throttle:contact` (5/min) all active ✔ |
| Security headers | CSP with nonces, `frame-ancestors 'self'`, `X-Content-Type-Options: nosniff` ✔ |
| Cache busting | login.css uses `?v=filemtime`; public CSS/JS has **no version query** — stale-cache risk after deploys |

**Contact form silent-failure edge case:** when the bot-protection token fails legitimately (page open > 2 hours, more than 6 tabs, back-button resubmit), `ProtectContactForm::neutralResponse()` silently 303s back to a blank form. A real user loses their whole message with no explanation. Deliberate for bots, but consider flashing a neutral "Please try sending again" and repopulating input on that path.

---

## 2. Cross-site findings

### 2.1 Root URL never shows the marketing site (decision to confirm)
`routes/web.php:19` — `/` redirects to `/login` with the comment "Auth-first: root must redirect to login (no public pages)". But a full public marketing site now exists and the nav, footer, about, and policies pages all link to `/home` (registered via the Filament public panel). Anyone typing the bare domain lands on a login card and never discovers the home page, pricing, or contact. If the public site is meant to be seen, `/` should render the home page (or at least redirect to `/home`); if auth-first is still the intent, that's fine, but it's contradictory to invest in a cinematic home page most visitors can't reach.

### 2.2 No `/privacy` and `/terms` aliases
People and external forms habitually link `/privacy` and `/terms`. Add redirects → `/policies#information-we-collect` and `/policies#terms-of-service`.

### 2.3 Public asset versioning
All public CSS/JS is referenced bare (`asset('css/filament/public/home.css')`). After a deploy, returning visitors can get stale CSS against new HTML. Use the same `?v=filemtime` trick already used by login.css, or Vite.

---

## 3. Home page & the cinematic 3D opening

### What's genuinely good
The scene has a proper capability ladder (`home-workspace.js`): static tier for `prefers-reduced-motion`, `Save-Data`, missing WebGL, and low-memory phones/tablets; mobile/tablet/desktop quality tiers; post-processing only loaded after first paint on capable machines; a 5-second init watchdog that falls back to static; `webglcontextlost` and render-exception handlers that tear down to the static CSS room; rendering pauses when the hero is off-screen or the tab is hidden. The CSS fallback room means "static" still looks intentional. This is far above typical.

### Fixes needed (ordered by severity)

1. **JS disabled = permanently blank page (blocker).** `.tl-home-loader` is `position: fixed; inset: 0; z-index: 1000` with an opaque background, and only JS ever dismisses it. With JS off (or blocked by an extension/corporate proxy) the entire home page is unreachable forever. The nav partial already has a `<noscript>` style block — add one in `home.blade.php` that hides `[data-home-loader]` (`display:none`).

2. **No watchdog inside `home-loader.js` (high).** The loader dismisses only when `data-scene` becomes `ready`/`static` — a state only `home-workspace.js` sets. If that one file fails to load (network hiccup, 404 after a bad deploy) while `home-loader.js` loaded fine, the loader covers the page forever. The scene's own 5 s timeout can't help because it never ran. Add an independent `setTimeout` (~8 s) in `home-loader.js` that force-dismisses.

3. **Loader shimmer ignores reduced motion (low).** `tl-home-loader-reveal` runs `2.2s ease-in-out infinite`; the `prefers-reduced-motion` block in home.css (line 2068) covers nav/canvas/buttons but not the loader. Add `.tl-home-loader__logo-img--color { animation: none; }` under that query.

4. **Script weight is paid even on the static tier (medium perf).** `three.min.js` (~600 KB class of asset), GSAP + ScrollTrigger, the 94 KB scene file and 44 KB orchestrator are all loaded with plain `<script>` tags before the capability check runs. A reduced-motion phone on Save-Data downloads all of it and then renders the CSS room. Consider having a small bootstrap run `resolveQualityTier()` first and inject the heavy scripts only when tier ≠ static.

5. **Heading hierarchy nit:** in the Benefits section the two `tl-panel` cards use `<h2>` under the section's own `<h2>` — they should be `<h3>` (same for consistency with the Feature cards, which correctly use `<h3>`).

6. **Plans billing toggle ARIA (a11y).** The period switcher uses `role="tablist"`/`role="tab"` but `home-plans.js` implements no arrow-key navigation, and there are no `tabpanel` associations. Either implement the keyboard pattern or (simpler, honest) drop the tab roles and treat them as toggle buttons with `aria-pressed`.

---

## 4. Responsive design

Verdict: **well covered, but every page invents its own breakpoints.**

| File | Breakpoints used |
|---|---|
| home.css | 380, 520, 767, 1023, 1080, 1119 (+ two `max-height` queries for short laptops — nice touch) |
| about.css | 380, 520, 720, 900, 1100 |
| contact.css | 640, 960 |
| policies.css | 479, 767, 1023, 1150 |
| login.css | 480 only |
| home-content-theme / home-plans | 600, 640, 768, 900 |

- Nothing is broken per-page (each layout collapses sensibly; grids go single-column; the policies sidebar TOC swaps to a mobile `<details>` disclosure), but the nav collapses at **1080** while page grids collapse at 900–1150, so at in-between widths pages restructure at different moments. Standardize on one shared set (suggest 480 / 768 / 1080).
- Mobile nav: JS-enhanced hamburger with `aria-expanded`, Escape, outside-click close, focus restore, and a `<noscript>` fallback that shows the menu inline — very good.
- Hover effects correctly gated behind `@media (hover: hover) and (pointer: fine)` so touch devices don't get sticky hover states.
- `prefers-reduced-motion` block exists in **all seven** public CSS files (only the home-loader gap noted above).
- Login page has a single 480 px breakpoint; the card is max-width constrained so it holds up, but tall content (Turnstile widget + errors) on short phones is untested — worth one real-device pass.
- Not present anywhere: `env(safe-area-inset-*)` / `viewport-fit=cover`. Low priority since there are no fixed bottom bars.

---

## 5. Typography & text size

- **Fluid type is done right**: all page heroes/headings use `clamp()` (122 usages across the public CSS) with sane vw slopes, anchored to ~1rem body. No heading will be oversized on mobile or undersized on desktop.
- **Too-small text (fix these):**
  - `about.css`: two uses of `font-size: 0.67rem` (≈10.7 px) — below any comfortable floor.
  - `home.css`: `0.72rem`, `0.76rem`, `0.78rem` (≈11.5–12.5 px); `policies.css`: `0.75rem` ×2.
  - Recommend a floor of `0.8125rem` (13 px) for anything users must read, `0.75rem` absolute minimum for uppercase kickers with generous letter-spacing.
- **No shared scale**: home.css alone has ~25 distinct font-size values, and each page's CSS re-declares its own eyebrow/hero/lead sizes (`tl-about-eyebrow`, `tl-contact-eyebrow`, `tl-policies-eyebrow` are near-identical triplets). Consolidate into a shared `public-theme.css` with custom-property type tokens (display / h1–h4 / body / small / caption) — this is exactly ui-audit prompt #21, and it would also shrink the per-page CSS.
- Inter is self-hosted via the Filament font bundle on every page — consistent family, no external font requests, no FOUT issue observed.
- Line lengths are constrained by containers throughout; the policies legal text column reads comfortably.

---

## 6. Per-page notes

**About** — strongest page. Semantic sections, `aria-labelledby` everywhere, the connection-map graphic has a proper `role="img"` + label with decorative children hidden. Only issues: the 0.67rem text and its own breakpoint set.

**Contact** — best-practice form: real `<label>`s, `aria-invalid` + `aria-describedby` wiring, error summary with anchor links that is focused on load, `autocomplete`/`inputmode` attributes, required-vs-Optional marked, honeypot hidden from AT, submit disabled during send with `pageshow` re-enable (handles bfcache). Gaps: the silent bot-token failure path (§1) and the submit button's loading state (§7).

**Policies** — good structure: hero, overview cards, desktop TOC with IntersectionObserver scroll-spy (`aria-current="location"`), mobile `<details>` TOC, print stylesheet. Content gaps in §8.

**Login** — clean card, working password visibility toggle, Turnstile-gated submit with a status line, distinctive ECG loading animation with a correct reduced-motion fallback (freezes to a static line — nicely done). Gaps: no `<h1>` (the "Therapist Management System" tagline is a `<p>`; make it the h1 or add a visually-hidden one); no link back to the public site from the card (dead end for someone who landed on `/` by typing the domain — at minimum link the logo to `/home`); placeholder `••••••••` is fine but the email placeholder duplicates the label.

---

## 7. Loading spinners / loading states

| Surface | Current state | Verdict |
|---|---|---|
| Home initial load | Full-viewport logo shimmer loader, dismissed on scene ready/static | Good concept — fix the two dismissal gaps (§3.1, §3.2) |
| Login submit | Button disables + ECG sweep animation, reduced-motion safe | Done, no changes |
| Contact submit | Button disables, label → "Sending…" — text change only | Add a small inline spinner (SVG circle, `currentColor`) next to the label; keep the text |
| About / Policies | None (static pages) | Correct — nothing needed |
| Plans period switch | Instant DOM swap | Fine; a 150 ms fade would be polish, not necessity |

No skeletons are needed on the public site — the only async content is the plans preview, which is server-rendered.

---

## 8. Policies & terms: are they done, and what belongs inside?

**Status: content is well-written but NOT "done" — and it's publicly presented as final when your own legal checklist says it must not be.**

`docs/legal/policy-open-items.md` (reviewed 2026-07-20) states: *"The public Policies page must remain marked `DRAFT — PENDING LEGAL REVIEW` until every publication-blocking item is resolved and qualified Lebanese counsel approves the final text."* The live page has **no draft banner, no effective date, no last-updated date, and no version**. Either add the draft marker or get the sign-off — right now the page contradicts your own publication gate.

What the page already covers well: data categories, role-based access, storage locations (Fly.io Frankfurt, Cloudflare R2), named subprocessors (Twilio, Mailtrap), guardian/minor scoping, invite-only accounts, record ownership, subscription/suspension rules, medical-decision disclaimer, governing law (Lebanon), contact routes.

**Missing content you should add (prioritized):**
1. **Effective date + last-updated + how changes are announced** — every policy page needs this; currently absent.
2. **Legal entity identification** — full legal name, registration, registered address (open item; placeholder until confirmed).
3. **Data retention** — how long account data, clinical records, logs, and contact submissions are kept, and what happens on account/practice termination (export, deletion). Biggest substantive gap for a health-data product.
4. **Breach/incident notification** — what you do and whom you notify if patient data is exposed.
5. **Cookies section** — you set a session cookie, XSRF token, and Turnstile clearance cookies; a short "essential cookies only, no tracking" table is enough (no banner needed if that stays true).
6. **Lawful basis / Law No. 81 of 2018 mapping** — required for Lebanese counsel review; per-purpose basis, not one blanket basis.
7. **Complaints route** — competent Ministry/authority once counsel confirms which.
8. **Subscription refunds/cancellation specifics** — terms mention billing but not refund or cancellation rules.
9. **Report-access consent semantics** — the 7-day auto-decline behavior in the patient portal is user-facing but unexplained here.
10. Courts of jurisdiction (not just governing law), and Terms-acceptance mechanics for invited accounts.

The full 90-item checklist lives in `docs/legal/policy-open-items.md`; the above are the ones a visitor or regulator would notice first.

---

## 9. Prioritized action list

**Blockers / high**
1. Home: `<noscript>` escape hatch for the full-page loader.
2. Home: independent ~8 s failsafe dismissal in `home-loader.js`.
3. Policies: add draft banner (or obtain counsel sign-off) + effective/updated dates.
4. Decide the `/` question: render home vs. keep auth-first (and if auth-first, link login → public site).

**Medium**
5. Raise sub-12 px text (0.67–0.78 rem) to ≥ 0.8125 rem.
6. Add `/privacy` + `/terms` redirects.
7. Contact: friendly message + input preservation on the neutral bot-check redirect; inline spinner on submit.
8. Cache-bust public CSS/JS.
9. Gate three.js/GSAP loading behind the capability check on the static tier.
10. Policies content: retention, cookies, breach notification (top three content gaps).

**Low / polish**
11. Standardize breakpoints (480/768/1080) and extract shared type tokens into one public theme file.
12. Plans toggle: real tabs keyboard pattern or downgrade to `aria-pressed` buttons.
13. Home loader shimmer under `prefers-reduced-motion`; benefits panels h2→h3; login `<h1>` + logo link to `/home`.
