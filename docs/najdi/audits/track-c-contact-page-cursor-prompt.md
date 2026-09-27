# TheraLink — Track C: Public "Contact Us" Page + Form (Claude Code Task)

> Save to: `docs/najdi/audits/track-c-contact-page-cursor-prompt.md`
> Scope: a new public `/contact` page with a form that emails submissions to the TheraLink inbox.
> Runs on its **own git worktree**, independent of the landing-hero agent and Tracks A/B.

---

## 0. Mission

Add a public **Contact Us** page at `/contact` with a form (name, email, message) that, on submit, sends the message by email to **`theralink2026@gmail.com`** and shows the user a confirmation. This is the real destination for the landing hero's "Request access" CTA (Phase 8), replacing the dead-end `noreply@` problem.

This is a **small backend feature**, not landing-page polish — it touches routing, a public page/view, validation, and mail. It must respect TheraLink's DDD conventions and must not touch the hero scene, Track A (nginx), or Track B (export tests).

**Worktree setup (run once):**
```
git worktree add ../theralink-contact -b track/contact-page dev
```
Work entirely inside `../theralink-contact`.

**You do not commit or push. Git is Najdi's. Stop at every gate.**

---

## 1. Hard constraints

- **Recipient inbox:** `theralink2026@gmail.com`. Do **not** hardcode it in a committed PHP file. Put it in `.env` as `CONTACT_INBOX_ADDRESS=theralink2026@gmail.com` (and a placeholder in `.env.example`), read via a config key (e.g. `config('theralink.contact_inbox')` or an added `config/services.php` entry). This keeps it changeable without a code edit.
- **DDD:** Livewire component / controller holds **no business logic**. The send routes through an Action → Service (or a Mailable dispatched from an Action), with interface + ServiceProvider binding if you introduce a service. Match the repo's existing patterns — discover them in recon, don't invent a new one.
- **Mail deliverability (critical — flag at recon):** the app sends via Mailtrap on verified domain **`theralink.site`**, but `.env` currently has `MAIL_FROM_ADDRESS=noreply@theralink.com` (wrong domain). The Mailable's **From** must be a verified-domain address (e.g. `noreply@theralink.site`) or Mailtrap will fail DKIM/reject it; set **Reply-To** to the submitter's email so you can reply directly; **To** is the contact inbox. Report the from-address mismatch at the recon gate before wiring mail.
- **Spam protection is required** on a public form: a honeypot field + route rate-limiting (throttle, e.g. a few submits/min/IP). reCAPTCHA is optional and adds a third-party script + CSP domain — do **not** add it without approval; honeypot + throttle is the baseline.
- **PII discipline:** do not log the message body or submitter email in plaintext to any external logging surface — route through `LogRedactor` if anything is logged at all. An `AuditLogService` entry for submissions is optional; propose it, don't assume it.
- **CSP:** `/home` is served by the Filament public panel with nonce-based CSP. Keep `/contact` consistent (same panel/layout if that's the clean fit) so nav, branding, and CSP behave identically. Any inline script needs the nonce.
- **Files you MUST NOT touch:** the hero's five landing files (`home.blade.php`, `home-workspace-*.js`, `home.css`, `home-workspace-post.js`), any nginx config (Track A), any export/test code (Track B).
- **Docker only** for all `artisan`/`composer`/PHP/test commands. Note the sandbox PHP 8.3 vs project 8.4 mismatch — flag any version-sensitive change.

---

## 2. Phase 1 — Recon only (READ-ONLY. STOP GATE.)

Do not edit anything. Report:

1. How `/home` is wired as a public page (the `PublicPanelProvider` + `Home` page pattern) — determine the cleanest way to add `/contact` **consistently** (a second public panel page vs. a plain route + Livewire component). Recommend one, with reasoning.
2. The mail stack: current `MAIL_*` config, the Mailtrap setup, and the verified sending domain. Confirm the `noreply@theralink.com` vs `theralink.site` mismatch and state the correct From address to use.
3. Existing form/validation patterns in the repo (a Livewire form + FormRequest, an Action that sends a Mailable, etc.) so the new form matches house style rather than introducing a new convention.
4. Existing rate-limit / throttle patterns and honeypot usage, if any, to reuse.
5. The public nav/footer markup so "Contact" can be added to navigation consistently (without touching the hero's `home.blade.php` — determine whether nav is shared/partial or per-page).
6. Confirm the test baseline with **two consecutive `php artisan test` runs** in Docker; state exact pass/skip/fail.

**STOP.** Report findings + a proposed file-by-file plan (route, page/view, form component, Action/Service, Mailable, config/.env, nav link, tests) and the recommended page pattern. Wait for go-ahead.

---

## 3. Phase 2 — Page, route & form UI (STOP GATE)

- Add the `/contact` route + page consistent with the recon-chosen pattern, using the same public panel/layout, nav, and branding as `/home` (TheraLink palette tokens, `tl-` CSS prefix, raw `@media` — no Tailwind responsive utilities).
- Build the form UI: name, email, message, a submit button, a hidden honeypot field, and clear success/error states. Accessible labels, sane field constraints.
- Add a "Contact" link to the public nav consistently (without editing the hero's `home.blade.php` if nav is a shared partial; if it isn't, flag how nav is structured before touching anything shared).

**STOP.** Show the page at 375/768/1440. Wait for approval.

---

## 4. Phase 3 — Validation + send pipeline + spam protection (STOP GATE)

- Server-side validation: name (required, length-bounded), email (required, valid), message (required, length-bounded). Mirror client-side where sensible but never trust it.
- Send pipeline through the DDD layer: component → Action → Mailable. **To** = `config('theralink.contact_inbox')`; **From** = verified-domain address; **Reply-To** = submitter email. Subject clearly identifies it as a website contact submission.
- Spam protection: reject when the honeypot is filled; apply route throttling. Fail closed and quietly on honeypot hits.
- Config/env: `CONTACT_INBOX_ADDRESS` in `.env` + placeholder in `.env.example`; the config key reads it. No hardcoded gmail in committed PHP.
- On success show a confirmation and clear the form; on failure show a graceful error without leaking internals.

**STOP.** Show the diff and explain the layering. Wait for approval before verifying sends.

---

## 5. Phase 4 — Verify & report (STOP GATE)

- **Prove the email actually sends** in Docker: submit the form against the local mail transport (Mailtrap sandbox or `log` driver — state which), and show the captured message with correct To (`theralink2026@gmail.com`), From (verified domain), Reply-To (submitter), and body.
- Validation walkthrough: empty fields, bad email, honeypot-filled, and a throttle trip — each behaves correctly.
- Browser walkthrough at 375/768/1440: submit, success state, error state.
- Add tests (Pest, `expect()` API): a passing submit dispatches the Mailable to the configured inbox; validation failures block the send; honeypot blocks the send. Run the **full suite twice** in Docker; report exact pass/skip/fail vs the recon baseline — no new failures, exact arithmetic.
- Flag the PHP 8.3/8.4 note if any change is version-sensitive.

**STOP.** Present: the captured test email, the validation/spam results, and the before/after test table. **Do not commit or push.** Najdi decides batching.

---

## Rules

- **Recon before code.** Phase 1 is read-only and ends at a gate.
- **DDD:** no business logic in the Livewire component/controller; Action → Service/Mailable, interfaces + bindings for any new service.
- **Recipient in config/env, never hardcoded** in committed PHP. `From` = verified `theralink.site` domain; `Reply-To` = submitter; `To` = the contact inbox.
- **Spam protection mandatory:** honeypot + throttle. No reCAPTCHA without approval.
- **PII:** never log message body/email in plaintext; `LogRedactor` if logged at all.
- **Palette + CSS convention:** TheraLink tokens, `tl-` prefix, raw `@media`/`@container`, no Tailwind responsive utilities.
- **Never touch** the hero's five landing files, nginx config (Track A), or export/test code (Track B).
- **Docker only** for all commands; flag the 8.3/8.4 mismatch on version-sensitive changes.
- **Two consecutive clean test runs** for any baseline; exact counts; "pre-existing" claims need stash-and-compare proof.
- **Never commit, never push, never branch onto `dev`.** Stop at every gate. Git is Najdi's.
- **Verify by real submit + running tests**, not by reading code. Flag any scope creep explicitly.
