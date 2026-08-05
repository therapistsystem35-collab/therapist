# Local Docker development (WSL2)

TheraLink splits Docker Compose into an environment-agnostic base and a local-only override so Compose hostnames, ports, and bind-mounts cannot leak into Fly.io deploys.

## Start the stack

Set `COMPOSE_FILE=docker-compose.yml:docker-compose.local.yml` in `.env` (see `.env.example`) so a plain `docker compose up -d` merges the local override — required for LogBull UI on host port **4005**.

```bash
docker compose up -d
```

Or pass both files explicitly:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d
```

Optional profiles:

```bash
# Vite HMR
docker compose -f docker-compose.yml -f docker-compose.local.yml --profile vite up -d

# One-off production asset build
docker compose -f docker-compose.yml -f docker-compose.local.yml --profile assets run --rm vite-build
```

## Host ports (local override only)

| Service  | Host port |
|----------|-----------|
| App (nginx) | `${APP_PORT:-8080}` |
| Postgres | `${POSTGRES_PORT:-15432}` (container internal `5432`) |
| Redis    | `6379` |
| LogBull UI | `4005` (local only — see also [LogBull on Fly](logbull-fly-access.md)) |
| Vite     | `${VITE_PORT:-5173}` (profile `vite`) |

## Common commands

```bash
# Run tests
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test

# Queue + scheduler
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d scheduler queue

# Artisan
docker compose -f docker-compose.yml -f docker-compose.local.yml exec app php artisan migrate
```

## Files

| File | Purpose |
|------|---------|
| `docker-compose.yml` | Service topology, images, healthchecks, internal networking — no host ports or Compose-specific env |
| `docker-compose.local.yml` | Bind-mounts, exposed ports, `postgres`/`redis`/`logbull` hostnames, Vite profiles |
| `docker-compose.yml.bak` | Pre-split snapshot — remove after the new setup is verified |

Real environment values live in `.env` (gitignored). See `.env.example` for the variable contract.
