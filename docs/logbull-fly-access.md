# LogBull on Fly (private access)

TheraLink ships operational logs to a **private** LogBull app on Fly. The UI is not on the public internet.

| Piece | Value |
|-------|--------|
| Fly app | `thera-link-logbull` |
| Ingestion URL (app → LogBull) | `http://thera-link-logbull.internal:4005` |
| Data volume | `logbull_data` → `/logbull-data` |
| VM | `shared-cpu-1x` / **2gb** (Compose 512m is too tight on Fly for OpenSearch cold-start) |
| Config | `dev-testing/logbull/` |

## Why `.internal` (not `.flycast`)

`.internal` is direct Machine-to-Machine 6PN DNS for started Machines. LogBull stays always-on with one Machine, so we do not need Fly Proxy features (autostart, load balancing). Use `.flycast` only if you later want proxied private routing or scale-to-zero.

Do **not** set `LOGBULL_UI_URL` on Fly to a public hostname.

## Open the UI (admin workstation)

Requires [`flyctl`](https://fly.io/docs/flyctl/install/) logged into the same org as `thera-link`.

```bash
fly proxy 4005:4005 -a thera-link-logbull
```

Leave that process running. In the admin panel, **Logs** (or **Check logs** on the dashboard) opens **http://127.0.0.1:4005/** in a new tab. You can also open that URL manually.

LogBull’s own login is required (separate from TheraLink admin auth):

| Field | Value |
|-------|--------|
| Username / email | `admin` |
| Password | Fly secret `LOGBULL_ADMIN_PASSWORD` on app **`thera-link-logbull`** |

Same posture as Twilio/R2/etc.: real credentials live in **`fly secrets`** (or a private password manager), never in git or `.env.example`. Operators who need the value retrieve it from whoever set the secret — Fly does not reveal secret values after set.

Optional: SSH into the LogBull Machine for debugging:

```bash
fly ssh console -a thera-link-logbull
```

## App secrets

### `thera-link` (ingestion)

| Secret | Purpose |
|--------|---------|
| `LOGBULL_PROJECT_ID` | LogBull project UUID |
| `LOGBULL_URL` | `http://thera-link-logbull.internal:4005` (ingestion only) |

`LOGBULL_UI_URL` stays unset in production (browser open target defaults to `http://127.0.0.1:4005/`). The admin **Logs** nav item and dashboard quick link open that URL (new tab) — run `fly proxy` first.

### `thera-link-logbull` (UI login)

| Secret | Purpose |
|--------|---------|
| `LOGBULL_ADMIN_PASSWORD` | Password for LogBull UI user `admin` (set via LogBull `POST /api/v1/users/admin/set-password`; min 8 chars) |

Task 22 deliberately did **not** add an in-app reverse proxy — keep Option A (`fly proxy`) as the access model.

## Deploy / update LogBull

From `dev-testing/logbull`:

```bash
fly deploy -a thera-link-logbull
```

Volume must already exist in `fra` (created once):

```bash
fly volumes create logbull_data -a thera-link-logbull -r fra -s 1
```

Keep the Machine always-on (`.internal` only resolves started Machines):

```bash
fly machine update <id> -a thera-link-logbull --autostop=off --restart always -y
```

### First-time project bootstrap

A fresh LogBull volume has no projects. Create the TheraLink project with the same UUID as `LOGBULL_PROJECT_ID` on `thera-link` (SQL against LogBull’s embedded Postgres on port 5437), then restart is optional — the receiving API reads from DB:

```sql
INSERT INTO projects (id, name, is_api_key_required, is_filter_by_domain, is_filter_by_ip,
  allowed_domains_raw, allowed_ips_raw, logs_per_second_limit, max_logs_amount,
  max_logs_size_mb, max_logs_life_days, max_log_size_kb)
VALUES ('<LOGBULL_PROJECT_ID>', 'TheraLink', false, false, false, '', '', 1000, 10000000, 1024, 30, 256)
ON CONFLICT (id) DO NOTHING;

INSERT INTO project_memberships (project_id, user_id, role)
SELECT '<LOGBULL_PROJECT_ID>', id, 'OWNER' FROM users WHERE role = 'ADMIN' LIMIT 1
ON CONFLICT DO NOTHING;
```

### Why not 512mb

Local Compose `mem_limit: 512m` works on Docker Desktop/WSL with different cgroup behaviour. On Fly, the upstream start wrapper also mis-read host memory as MB (fixed in `start-wrapper.sh`). Use **2gb** so OpenSearch cold-starts finish within the ready budget.

## Local Docker

Compose still runs LogBull on host port **4005** (`docs/local-docker.md`). Set `LOGBULL_UI_URL=http://localhost:4005` locally only.
