# Play → dev (staging)

Goal: get current `play` onto staging without wiping data. Production is not touched.

We do **one step at a time**. Do not skip ahead.

---

## Phase 1 — OpenAI env on the VPS

`.env.staging` is only on the server. Git will not add the key. Add it **before** the merge so the auto-deploy picks it up.

| Step | What |
|------|------|
| 1.1 | SSH into the VPS and open `/root/therapist-staging/.env.staging` |
| 1.2 | Confirm `OPENAI_API_KEY` is missing or empty |
| 1.3 | Paste the OpenAI block and save |
| 1.4 | Confirm the file has a non-empty key (do not paste the key into chat) |

Need in `.env.staging`:

```
OPENAI_API_KEY=sk-...
OPENAI_MODEL=gpt-5.4-mini
OPENAI_BASE_URL=https://api.openai.com/v1
OPENAI_LOG_ENABLED=false
OPENAI_LOG_DAYS=14
OPENAI_BRIEF_REQUEST_LIMIT=40
```

---

## Phase 2 — Merge `play` into `dev` and push

Local `dev` is stale. Always pull `origin/dev` first.

| Step | What |
|------|------|
| 2.1 | `git fetch origin` |
| 2.2 | Checkout `dev` and pull `origin/dev` |
| 2.3 | Merge `play` into `dev` |
| 2.4 | Push `origin/dev` |

Pushing `play` alone does nothing on staging.

---

## Phase 3 — Wait for CI + auto-deploy

Push to `dev` → **tests** → if green → **Deploy staging to VPS**.

That job already: hard-resets staging to `origin/dev`, rebuilds app/queue/scheduler/reverb, runs `migrate --force`, recreates containers.

| Step | What |
|------|------|
| 3.1 | Confirm **tests** is green on the `dev` push |
| 3.2 | Confirm **Deploy staging to VPS** is green |

If tests fail, staging stays on the old code. Do not migrate or rebuild by hand.

---

## Phase 4 — Smoke staging

| Step | What |
|------|------|
| 4.1 | Open https://staging.theralink.cloud — login still works |
| 4.2 | Existing patients / cases still there |
| 4.3 | Generate one case brief (proves key is in app + queue) |

---

## Rules

- Do not run `migrate:fresh`, `db:wipe`, or `docker compose down -v`.
- Do not touch `/root/therapist` (production).
- Do not push `main`.
- Existing staging rows stay. New brief tables are created empty.
