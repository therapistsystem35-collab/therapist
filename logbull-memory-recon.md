# LogBull Memory Investigation — 2026-07-12

## Resolution

`mem_limit` raised from `512m` to `1g` in `docker-compose.yml` and applied via `docker compose up -d logbull`.

**Follow-up (1–2 days):** re-run `docker stats theralink_logbull --no-stream` to confirm usage settles comfortably under 1g (not just the old 96%-of-limit pattern at a higher ceiling). If OpenSearch GC warnings persist *and* LogBull UI/ingestion feels slow, bump `OPENSEARCH_HEAP_MB` in `start-wrapper.sh` — not preemptively.

## Original findings (recon)

- **Configured limit:** 512 MiB → usage ~494–498 MiB (96%)
- **OOMKilled:** never | **RestartCount:** 0
- **Trend:** flat / slight decline over 5×30s samples — not a leak
- **Root cause:** `start-wrapper.sh` pins 256 MiB OpenSearch heap + embedded PostgreSQL at 256 MiB = 512 MiB before OS/overhead
- **GC warnings:** OpenSearch JVM pressure within 256 MiB heap — separate from cgroup limit
- **Ingestion:** ~2107 app log lines/hr, 4 queue lines/hr

## Embedded services (sanity check)

`theralink_logbull` runs its **own** embedded stack, separate from `myproject-postgres-1`:

- **PostgreSQL 17** (internal port 5437, data under `./logbull-data`)
- **Valkey 8** (embedded cache)
- **OpenSearch** (256 MiB heap, pinned in `start-wrapper.sh`)

App data lives in `myproject-postgres-1`; LogBull metadata/logs live in the LogBull container's embedded Postgres.
