# Fly.io Deletion Results — Phase 3a

**Date:** 2026-08-08  
**Scope:** Delete 9 Fly.io-only artifacts (no other file edits).  
**Reference:** `docs/najdi/audits/flyio-removal-audit-2026-08-08.md`

---

## Phase 1 — Pre-delete verification

Grep confirmed no unexpected consumers outside the Fly stack and historical docs.

| File | Consumers found | Safe to delete? |
|------|-----------------|-----------------|
| `dev-testing/fly.toml` | Self; `Dockerfile.fly` `[build]`; `.github/workflows/fly-deploy.yml`; audit/historical docs only | **Yes** |
| `dev-testing/logbull/fly.toml` | Self; `docs/logbull-fly-access.md` (also deleted); audit docs only | **Yes** |
| `dev-testing/Dockerfile.fly` | Referenced only from `dev-testing/fly.toml`; audit docs only | **Yes** |
| `dev-testing/docker/nginx/fly.conf` | **Only** `dev-testing/Dockerfile.fly:87` — not root `Dockerfile` or Compose | **Yes** |
| `dev-testing/docker/supervisord.conf` | **Only** `dev-testing/Dockerfile.fly:88,98` — not root `Dockerfile` or Compose | **Yes** |
| `dev-testing/logbull/Dockerfile` | **Only** `dev-testing/logbull/fly.toml`; not `docker-compose.yml` / `docker-compose.local.yml` | **Yes** |
| `dev-testing/logbull/start-wrapper.sh` | **Only** Fly LogBull path; Compose uses `logbull-override/start-wrapper.sh` | **Yes** |
| `docs/logbull-fly-access.md` | Docs links only (`.env.example`, `docs/local-docker.md`, etc. — not edited in this task) | **Yes** |
| `.github/workflows/fly-deploy.yml` | Self-contained; references `dev-testing/fly.toml` | **Yes** |

**Compose / local Docker:** `docker-compose.yml`, `docker-compose.local.yml`, and root `Dockerfile` have **zero** references to any of the 9 files.

**Preserved (not deleted):** `logbull-override/start-wrapper.sh` — still present, mounted by `docker-compose.local.yml`.

---

## Phase 2 — Files deleted (9/9)

| # | Path | Status |
|---|------|--------|
| 1 | `dev-testing/fly.toml` | **Deleted** |
| 2 | `dev-testing/logbull/fly.toml` | **Deleted** |
| 3 | `dev-testing/Dockerfile.fly` | **Deleted** |
| 4 | `dev-testing/docker/nginx/fly.conf` | **Deleted** |
| 5 | `dev-testing/docker/supervisord.conf` | **Deleted** |
| 6 | `dev-testing/logbull/Dockerfile` | **Deleted** |
| 7 | `dev-testing/logbull/start-wrapper.sh` | **Deleted** |
| 8 | `docs/logbull-fly-access.md` | **Deleted** |
| 9 | `.github/workflows/fly-deploy.yml` | **Deleted** |

No other files were modified or deleted.

### Remaining `dev-testing/` layout

After deletion, `dev-testing/` contains **only empty directory scaffolding** (no files):

```
dev-testing/
├── docker/
│   └── nginx/          (empty)
└── logbull/            (empty)
```

Parent directories were **not** removed (per instructions — ask Najdi before deleting empty dirs).

### Remaining `.github/workflows/`

```
.github/workflows/
├── lint.yml
└── tests.yml
```

(`fly-deploy.yml` removed.)

---

## Phase 3 — Verification

### Local Docker Compose boot

Stack was already running; endpoints checked after deletion:

| Check | Result |
|-------|--------|
| `GET http://localhost:8080/login` | **HTTP 200** |
| `GET http://localhost:8080/up` | **HTTP 200** |
| LogBull container (`theralink_logbull`) | **Up (healthy)** — uses `logbull/logbull:latest` + `logbull-override/start-wrapper.sh`, not deleted files |

**Conclusion:** Deletion had **zero effect** on local dev Compose path.

### Full test suite (after deletion)

**Command:**

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test
```

**Environment:** Docker PHP app container, both compose files, no `--parallel`.

| Metric | After deletion (2026-08-08) |
|--------|---------------------------|
| **Passed** | **2787** |
| **Failed** | **3** |
| **Skipped** | **3** |
| **Assertions** | 15199 |
| **Duration** | 423.19s |

### Failures (all pre-existing — not caused by this deletion)

All 3 failures are in `tests/Feature/Public/PoliciesPageTest.php` — stale assertions vs current `policies.blade.php` (identified in Phase 1 audit):

1. `it renders the policies page…` — expects `Frankfurt, Germany` (line 13)
2. `it states essential privacy boundaries…` — expects `DRAFT` (line 32)
3. `it lists the essential third-party providers` — expects `Fly.io` (line 50)

**No failures reference deleted Fly artifacts.**

### Baseline comparison

| Metric | Baseline (audit note) | After deletion |
|--------|----------------------|----------------|
| Passed | ~2773 | **2787** |
| Failed | 1 (`ClosedCaseReadOnlyTest` noted pre-existing) | **3** (`PoliciesPageTest` only) |
| Skipped | 3 | **3** |

**Notes:**

- `ClosedCaseReadOnlyTest` **passed** in this run (baseline failure may have been fixed since audit).
- The 3 `PoliciesPageTest` failures pre-date this deletion (policies page copy was updated; tests were not — separate follow-up task).
- **No regression attributable to deleting the 9 Fly-only files.**

---

## Summary

- All 9 Fly.io-only artifacts removed successfully.
- `logbull-override/start-wrapper.sh` and local Compose stack unaffected.
- `dev-testing/` left as empty directory tree — Najdi to decide whether to remove empty dirs.
- Remaining Fly references in `.env.example`, `config/logging.php`, docs, and tests are **unchanged** — separate follow-up task.

**No commits or pushes.**
