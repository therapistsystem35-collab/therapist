# TheraLink — Add "Contact" to the Landing Navbar (Claude Code Task)

> Save to: `docs/najdi/audits/add-contact-navlink-cursor-prompt.md`
> Scope: add a single `Contact → /contact` link to the existing landing nav. Nothing else.

---

## 0. Preconditions — do NOT start until both are true

1. **The hero scene (Phases 1–10) is fully complete and approved.** This task edits `home.blade.php`, which the hero agent owns through Phase 10. Running before the hero is done will collide on that file. If the hero isn't finished, stop and report — do not proceed.
2. **The Contact page already exists.** Track C built `/contact` (route + page + form, approved at its Phase 4 gate). This task does **not** create, rebuild, or modify the contact page, its route, controller, form, mailable, or config. If `/contact` is not present in this checkout/branch, stop and report — the link would 404.

Run in the main checkout on `dev` (or wherever the completed hero + Track C code is batched together). **You do not commit or push. Git is Najdi's.**

---

## 1. The entire task

Add one navigation link — label **Contact**, destination **`/contact`** — to the hardcoded landing nav in `resources/views/public/home.blade.php`, placed consistently with the existing items (Features / Pricing / About), before the "Sign in" action.

That is the whole change. Explicitly **not** in scope:
- Do **not** extract a shared nav partial or refactor the nav (Najdi chose the quick inline link).
- Do **not** touch the contact page, its form, route, mailable, styles, or config.
- Do **not** touch `home-workspace-*.js`, `home.css` beyond what's strictly needed for the link to match existing nav styling (ideally nothing — reuse the existing nav item markup/classes verbatim).
- Do **not** touch nginx, backend, export tests, or anything else.

---

## 2. Phase 1 — Recon (READ-ONLY. STOP GATE.)

Do not edit. Report:
1. The exact nav markup block in `home.blade.php`: the existing Features/Pricing/About items, their classes, and the `href` pattern they use (bare path? `route()` helper? hash anchors like `/home#pricing`?).
2. Whether `/contact` currently resolves in this checkout (route present, page renders). If not, stop — precondition 2 fails.
3. Confirm the hero work is complete on this branch (preconditions). If uncertain, ask before proceeding.
4. Note whether the contact page's own nav already lists "Contact" and how it links back, so the landing nav stays consistent with it.

**STOP.** Report the exact markup you'll add and where. Wait for go-ahead.

---

## 3. Phase 2 — Add the link (STOP GATE)

- Insert the `Contact → /contact` item into the nav using the **same markup, classes, and href style** as the existing items (match Features/Pricing/About exactly — if they use bare `/home#x` anchors, use a bare `/contact`; do not introduce `route()` if the others don't).
- Place it logically in the sequence (e.g. Features / Pricing / About / Contact) before "Sign in".
- Change nothing else in the file.

**STOP.** Show the one-line diff and a screenshot of the nav at 375 / 768 / 1440 confirming the link appears, is styled identically to its neighbors, and doesn't wrap or overflow. Confirm clicking it reaches `/contact` (200, not 404). Wait for approval.

---

## Rules

- **Preconditions first:** hero fully done + `/contact` exists. If either is false, stop and report — never add a link that 404s or collide with in-flight hero work.
- **One link, inline.** No partial extraction, no nav refactor, no contact-page edits.
- **Match existing nav markup verbatim** — same classes, same href style. Ideally zero CSS changes.
- **Touch only `home.blade.php`.** Nothing else — not the hero JS/CSS, not backend, not nginx.
- **Verify in the browser** at all three widths and confirm the link resolves to `/contact`.
- **Never commit, never push.** Stop at every gate. Git is Najdi's.
