# TheraLink — Land the Contact Page on `dev` (Claude Code Task)

> Save to: `docs/najdi/audits/land-contact-page-on-dev-cursor-prompt.md`
> Scope: bring the **already-built, already-approved** Track C contact-page code from the `track/contact-page` worktree into the `dev` checkout so `/contact` resolves. This is a **batching task, not a build task.**

---

## 0. Read this first — do NOT rebuild the page

The `/contact` page (route, controller, form, DTO, Action, Mailable, views, CSS, config) **already exists and passed its Phase 4 gate** on the `track/contact-page` branch / `/home/user/theralink-contact` worktree. It 404s on `dev` only because that code has not been batched into `dev` yet.

**Do NOT create, rewrite, or regenerate any contact-page file.** Your job is to move the existing files onto `dev` faithfully, add the required env vars, and verify the route resolves. If a file already differs on `dev`, stop and report rather than overwriting.

**You do not push. You may stage a commit only if explicitly told to at the gate — otherwise you stop and let Najdi commit.** Git history is Najdi's.

---

## 1. Phase 1 — Recon only (READ-ONLY. STOP GATE.)

Do not modify anything. Report:

1. Confirm which branch the `dev` checkout is on and that it is clean or, if not, exactly what is already modified/untracked (there is known unrelated in-flight work — hero files, possibly others — do NOT disturb it).
2. List the **exact set of files** Track C added/changed, from the worktree. Cross-check against Track C's approved Phase 4 file list:
   - `routes/web.php` (the GET/POST `/contact` routes + throttle/honeypot middleware registration)
   - `app/Http/Controllers/PublicSite/ContactController.php`
   - `app/Http/Requests/PublicSite/ContactSubmissionRequest.php`
   - `app/Http/Middleware/RejectContactHoneypot.php`
   - `app/Domains/Contact/DTO/ContactSubmissionData.php`
   - `app/Domains/Contact/Actions/SendContactSubmissionAction.php`
   - `app/Domains/Contact/Mail/ContactSubmissionMail.php`
   - `resources/views/public/contact.blade.php`
   - `resources/views/mail/contact-submission.blade.php`
   - `public/css/filament/public/contact.css`
   - `config/theralink.php`
   - `.env.example` (corrected From + blank fail-closed inbox placeholder)
   - `tests/Contact/ContactSubmissionTest.php`
   - any middleware alias / registration edit (e.g. in `bootstrap/app.php`) needed for the honeypot middleware
3. Flag any of the above that **already exist on `dev`** or would conflict — especially `routes/web.php`, `.env.example`, and `bootstrap/app.php`, which are shared files where Track C's change must be **merged in, not overwritten wholesale**.
4. Confirm `routes/web.php` on `dev` does not already define a `/contact` route.
5. Note that `.env` (real values) is git-ignored and will be handled manually in Phase 2 — it is NOT copied from the worktree.

**STOP.** Present the precise file list, the merge strategy for the shared files (`routes/web.php`, `.env.example`, `bootstrap/app.php` — surgical insertion of Track C's lines, not file replacement), and any conflicts. Wait for go-ahead. Do not use `git merge track/contact-page` blindly — that branch may carry the worktree's cross-mounted-vendor artifacts; prefer copying the enumerated files + surgically applying the shared-file diffs.

---

## 2. Phase 2 — Land the files + env (STOP GATE)

Apply only what was approved in Phase 1:

1. Copy the **new** Track C files (controllers, requests, middleware, DTO, action, mailable, views, CSS, config, test) into `dev` at their identical paths, byte-for-byte from the worktree. Do not "improve" them.
2. For the **shared** files, surgically insert Track C's additions only:
   - `routes/web.php`: add the `/contact` GET/POST routes + throttle/honeypot middleware exactly as in the worktree, without disturbing existing routes.
   - `.env.example`: add the `CONTACT_INBOX_ADDRESS=` placeholder line and correct `MAIL_FROM_ADDRESS` to the `theralink.site` domain.
   - `bootstrap/app.php` (or wherever middleware is registered): add the honeypot middleware alias only, if Track C requires one.
3. **Local `.env` (git-ignored, edit directly — do not commit):** add `CONTACT_INBOX_ADDRESS=theralink2026@gmail.com` and confirm `MAIL_FROM_ADDRESS=noreply@theralink.site` (fix if it's the stale `.com`). State clearly that this file is not staged.
4. Run `php artisan config:clear` / `route:clear` in Docker if needed so the new route registers.

**STOP.** Show the applied diffs. Wait for approval before verifying.

---

## 3. Phase 3 — Verify `/contact` resolves (STOP GATE)

- In Docker: `php artisan route:list | grep contact` → confirm GET and POST `/contact` are registered.
- Load `http://localhost:8080/contact` → confirm **200**, the page renders (nav, form, three fields, submit), CSP intact, no console/request errors, at 375 / 768 / 1440.
- Run the scoped Contact tests only (`tests/Contact/`, outside the RefreshDatabase globs) in Docker → confirm 4 passed / 0 failed, exactly as at Track C's Phase 4 gate. **Do NOT run the full suite** — its harness baseline is currently invalid and separate.
- Confirm no unrelated in-flight work (hero files, etc.) was modified or staged by this task.

**STOP.** Present: `route:list` output, the 200 + screenshots, the 4/4 scoped test result, and the exact list of files changed/staged. **Do not commit or push unless Najdi explicitly says so at this gate.**

---

## Rules

- **Batch, don't build.** Never regenerate or rewrite an existing Track C file. Copy faithfully; surgically merge shared files.
- **No blind `git merge`** of the worktree branch — enumerated file copy + surgical shared-file diffs only, to avoid dragging in cross-mounted-vendor artifacts.
- **Shared files (`routes/web.php`, `.env.example`, `bootstrap/app.php`) are insert-only** — preserve everything already there.
- **Real `.env` is edited manually and never staged.** Recipient gmail lives only in `.env` / Fly secrets, never in committed PHP.
- **Do not disturb unrelated in-flight work** (hero files or anything else already modified on `dev`).
- **Scoped tests only** (`tests/Contact/`). Do not run or "fix" the full suite — its baseline is invalid and out of scope.
- **Docker only** for artisan/test commands.
- **Never push. Commit only if explicitly authorized at the Phase 3 gate**; otherwise stop and let Najdi commit. Flag any scope creep explicitly.
