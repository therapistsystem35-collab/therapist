# Production release report — `dev` → `main`

Candidate: `fda61ba9` (`the admin ai usage`) — same tip now on staging.  
Production `main` tip: `c489c70e`.  
Gap: **114 commits** on `dev` that prod has never run.  
`main` has **2 commits** `dev` does not (staging auto-deploy workflow only). The PR will be a merge, not a fast-forward. That is fine.

---

## Will production data be corrupted?

**No — not by the standard deploy.**

| What deploy does | What it does not do |
|---|---|
| `git reset --hard origin/main` in `/root/therapist` | Touch `/root/therapist-staging` |
| Rebuild app / queue / scheduler / reverb | `migrate:fresh` / `db:wipe` / `docker compose down -v` |
| `php artisan migrate --force` (pending only) | Copy staging DB / Redis / R2 / `APP_KEY` |
| Recreate those containers | Re-run old migrations already in prod’s `migrations` table |

Existing users, patients, cases, sessions, payments, exercises stay. New tables start **empty**.

The only writes to **existing** rows:

1. `appointment_schedules.timezone` — null/empty rows set to `Asia/Beirut`, then NOT NULL. Wall-clock times are not rewritten. Safe if prod already treats times as Lebanon local (it does).
2. `transactions.session_date` — optional backfill from `Session fee — YYYY-MM-DD` in the description. Amounts and rows are not deleted.

Six older migration *files* changed on `dev` (sessions, quota, waiting-list). Laravel **will not re-run** them on prod. File edits are a no-op for live data.

---

## New migrations that will run (pending on prod)

### New empty tables (no existing rows touched)

- `therapist_leads`, `system_errors`
- `expense_categories`, `company_expenses` (drop of receipt/recurrence is a no-op: those columns are never created)
- `therapist_exercise_pins`, `therapist_exercise_visibility`
- `admin_export_requests`
- `case_agent_briefs`, `_usages`, `_requests`, `_limits` (the `safety_attention` drop only hits this new empty table)

### Additive columns on existing tables (defaults / nullable)

| Table | Change | Existing rows |
|---|---|---|
| `patients` | `is_pinned` default false, `pinned_position` null + partial unique | Unchanged meaning |
| `therapist_profiles` | `timezone` default `Asia/Beirut`; `default_library_enabled` default **true** | Library stays on |
| `appointment_schedules` | `timezone` backfill (see above) | Times kept, labeled Beirut |
| `therapist_locations` | nullable `latitude` / `longitude` | Map pin empty until they set it |
| `transactions` | nullable `patient_id`, `session_date` + best-effort backfill | Money untouched |
| `exercise` | nullable unique `source_exercise_id` | Existing rows stay; Postgres allows many NULLs |

### Indexes only (no row changes)

`users.role`, `injuries` (status / dates), `audit_logs.created_at`, reminder batch indexes.

**After deploy you still must:** add `OPENAI_API_KEY` on prod (same lesson as staging), and enable case-brief limits per therapist in Admin. Empty `case_agent_brief_limits` means AI is off until you grant a therapist.

---

## What else this release ships (not just AI)

This is a **large** gap, not an AI-only hotfix:

- Exercise library (pins, visibility, bulk, performance)
- Clinic map pin
- Practice timezone + reminder re-arm
- Notifications / Reverb realtime
- Analytics correctness
- Templates (linear scale, builder)
- Admin AI usage + brief limits
- Staging stack files (committed examples only — not prod secrets)

---

## Prod env you must add **before** merge

Edit `/root/therapist/.env.production` only. **Never** copy `.env.staging`.

Required for case briefs (same as staging):

```
OPENAI_API_KEY=sk-...          # real key, not blank
OPENAI_MODEL=gpt-5.4-mini
OPENAI_BASE_URL=https://api.openai.com/v1
OPENAI_LOG_ENABLED=false
OPENAI_LOG_DAYS=14
OPENAI_BRIEF_REQUEST_LIMIT=40
```

Also check these exist and are **prod** values (not staging):

| Key | Prod must be |
|---|---|
| `APP_ENV` | `production` |
| `APP_URL` | `https://theralink.cloud` |
| `SESSION_DOMAIN` | `.theralink.cloud` |
| `SESSION_COOKIE` | **not** `theralink-staging-session` |
| `DB_DATABASE` | prod DB, not `theralink_staging` |
| R2 bucket | prod bucket, not `theralink-staging-documents` |
| `REVERB_*` | unique prod app id/key/secret (notifications). Do not reuse staging values |

After editing env: recreate **app + queue + scheduler + reverb** (no `-v`). If you add the key **before** the merge, the auto-deploy recreate picks it up.

---

## Steps (in order)

Do not skip ahead. Official longer guide: `docs/[11] Deployment/staging-to-production.md`.

1. **Freeze** — ship this SHA (`fda61ba9`) unless you push more to `dev` first.
2. **Staging already green** for that SHA — done.
3. **Soak** anything you have not tried on staging besides AI (login all 3 panels, one exercise edit, one appointment, notifications if you care).
4. **Prod env** — add OpenAI (+ Reverb if missing). Confirm isolation table above.
5. **PR** `dev` → `main` (no secret files).
6. **Merge** the PR.
7. Watch Actions: **`tests` on `main`** then **Deploy to VPS** (not “Deploy staging”).
8. **Verify prod** — login, existing patients still there, generate one brief, staging still separate.

If tests on `main` fail, prod does **not** auto-deploy. Do not force it.

---

## Hard rules

- Work only in `/root/therapist` for prod. Never run prod compose in the staging folder.
- No `migrate:fresh`, no `down -v`.
- No Actions “Deploy staging to VPS” for this.
- If deploy SSH fails mid-way: read the log before re-running. Partial rebuild is possible; data wipe is not.

---

## After merge — product, not schema

- Enable AI brief limits for the therapists who should have it (Admin).
- Existing therapists keep default exercise library **on**.
- Existing appointments keep their times; they now have timezone `Asia/Beirut`.
