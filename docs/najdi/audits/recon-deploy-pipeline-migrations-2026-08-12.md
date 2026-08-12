# Recon: Deploy Pipeline Migrations

Date: 2026-08-12

## Scope

Read-only recon for why the `plans_purchase_enabled` migration did not run automatically after the normal `main` push / GitHub Actions deploy.

## Workflow That Deploys `main`

The only workflow that deploys on push to `main` is `.github/workflows/deploy.yml`.

Current trigger:

- Workflow name: `Deploy to VPS`
- Event: `push`
- Branch: `main`
- Job: `deploy`
- Runner: `ubuntu-latest`
- Deployment mechanism: `appleboy/ssh-action@v1.0.3`
- Secrets referenced by name only: `VPS_HOST`, `VPS_USER`, `VPS_SSH_KEY`

Current deploy script, step by step:

1. `set -e`
   - Stops the SSH script on a non-zero command exit.
2. `cd /root/therapist`
   - Uses the checked-out application directory on the VPS.
3. `git fetch origin main`
   - Fetches the latest `main`.
4. `git reset --hard origin/main`
   - Forces the VPS working tree to match `origin/main`.
5. `rsync -a --delete public/ nginx-public/ --exclude='build' --exclude='storage'`
   - Syncs public assets into the nginx-public directory while preserving excluded paths.
6. `docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml build app queue scheduler`
   - Builds the production `app`, `queue`, and `scheduler` images.
7. `docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml up -d --force-recreate app queue scheduler nginx`
   - Recreates and starts `app`, `queue`, `scheduler`, and `nginx`.
8. `docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan config:clear`
   - Clears Laravel config cache inside the `app` service.
9. `docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan view:clear`
   - Clears Laravel view cache inside the `app` service.

Note: the workflow references `docker-compose.traefik.yml`, but that file is not present in this local checkout. It may be VPS-only/untracked. I did not inspect VPS state.

## Migration Step Status

`php artisan migrate --force` is **not present** in `.github/workflows/deploy.yml`.

The only production deploy Artisan commands are:

- `php artisan config:clear`
- `php artisan view:clear`

Migration references found elsewhere:

- `.github/workflows/tests.yml` runs `php artisan migrate --force` for CI test database setup.
- `composer.json` includes migration commands in local/setup Composer scripts.
- `docker/SETUP.txt` documents a local Docker setup migration command.

Those are not part of the VPS deployment path.

## History Check

Git history for `.github/workflows/deploy.yml` shows the deploy workflow was introduced in commit `ca4e534e` and later changed only for SSH key handling and public asset sync.

Relevant history:

- `ca4e534e` introduced auto-deploy on push to `main`.
- `e1d296de`, `a3fc10b`, `e1f4d242`, `06d07b23` adjusted SSH key handling.
- `004bbbc9` added the `rsync public/ nginx-public/` step.

Historical grep results:

- No revision of `.github/workflows/deploy.yml` contains `migrate`.
- Historical `php artisan` lines in the deploy workflow are only `config:clear` and `view:clear`.

Conclusion: migrations have always been manual for the production deploy workflow as currently tracked in git.

## Referenced Deploy Scripts

No `deploy/` directory or `.github/scripts/` directory exists in this checkout.

The deploy workflow does not call a separate shell script; its SSH script is inline in `.github/workflows/deploy.yml`.

Other shell files checked:

- `docker/entrypoint.sh`
- `docker/app-healthcheck.sh`
- `docker/queue-workers.sh`
- `logbull-override/start-wrapper.sh`

None are referenced by the GitHub deploy workflow as migration runners.

## Why This Migration Stayed Pending

Because the deploy workflow never runs `php artisan migrate --force` on the VPS. The deploy did update code and recreate containers, but there was no migration execution step after the new code was present.

This was not caused by a failed migration step, wrong branch guard, or migration ordering issue in the tracked workflow; the step simply does not exist.

## Proposed Fix

Add an explicit migration step to `.github/workflows/deploy.yml` after the new `app` container has been recreated and before cache/view clear finishes the deploy.

Recommended shape:

```sh
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec -T app php artisan migrate --force
```

Rationale:

- Run after `git reset --hard origin/main`, build, and `up -d --force-recreate`, so the running `app` container has the new migration file.
- Use the same production env file and compose file set as build/up to avoid project/service mismatch.
- Use service `app`, which is the service already used for deploy-time Artisan commands and is defined in `docker-compose.prod.yml`.
- Keep `set -e` so a failed migration aborts the deploy instead of silently continuing.

Optional hardening for implementation phase:

- Use the same compose file flags consistently for `config:clear` and `view:clear` too, i.e. include both `docker-compose.prod.yml` and `docker-compose.traefik.yml`, unless Najdi confirms the single-file exec is intentional on the VPS.
- Consider adding `php artisan migrate:status` before or after migration for deploy logs.
- Consider `php artisan optimize:clear` instead of separate cache clears only if Najdi wants broader cache clearing; that is outside this recon.

## Stop Gate

No workflow changes were made. Awaiting Najdi sign-off before implementation.
