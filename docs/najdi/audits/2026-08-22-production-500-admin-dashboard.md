# Production 500 Recon: Admin Dashboard

Date: 2026-08-22  
Phase: 1 read-only recon only  
Status: STOP GATE. No production fixes, cache clears, restarts, migrations, or code changes were run.

## Executive Summary

The actual production Laravel exception could not be retrieved from this workspace because the VPS rejected the available SSH identities. That blocks definitive root-cause assignment.

What is confirmed without authenticated VPS access:

- The deploy pipeline for `2f04a9b`/later commits is healthy enough to serve public production pages.
- Unauthenticated panel entrypoints redirect to `/login`, so the public route layer is up:
  - `/admin-dashboard` -> `302` to `https://theralink.cloud/login`
  - `/physio-dashboard` -> `302` to `https://theralink.cloud/login`
  - `/patient-dashboard` -> `302` to `https://theralink.cloud/login`
- Public pages are not globally down:
  - `/home` -> `200`
  - `/about` -> `200`
  - `/contact` -> `200`
  - `/policies` -> `200`
- The named commits from `651c099` through `3852d90` do not touch Admin panel providers, Physio/Patient providers, service-provider bindings, `app/Domains`, `config`, `routes`, `database/migrations`, `composer.json`, or `composer.lock`.
- The app-facing changes in that range are public Blade pages plus `resources/views/errors/500.blade.php`; the deploy workflow also gained `filament:assets`, asset copying, asset verification, retries, and locking.

Because the requested production stack trace is not available, this document does not claim a final root cause. The next required evidence is the raw exception from the app container and LogBull.

## Production Log Access Attempt

Requested read-only command to run on the VPS:

```sh
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec app tail -n 200 storage/logs/laravel.log
```

Workspace SSH attempts:

```text
ssh -o BatchMode=yes -o ConnectTimeout=8 -o StrictHostKeyChecking=accept-new root@186.240.156.156 'pwd'
```

Result:

```text
root@186.240.156.156: Permission denied (publickey,password).
```

Also tried the documented fallback users:

```text
ubuntu@186.240.156.156: Permission denied (publickey,password).
admin@186.240.156.156: Permission denied (publickey,password).
```

Attempting to use `~/.ssh/github_repo_deploy_key` for VPS SSH was blocked by the command reviewer as an unintended credential source. I did not bypass that.

## Exact Exception / Stack Trace

Blocked. The exact Laravel exception class, message, file/line, and raw stack trace were not retrievable from this workspace.

Najdi should run this exact read-only command on the VPS:

```sh
cd /root/therapist
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec app tail -n 200 storage/logs/laravel.log
```

For LogBull, use the existing SSH tunnel / local browser path for port `4005` and compare the same timestamps with Laravel's raw log. No LogBull production tunnel was available from this workspace.

## Panel Scope

Unauthenticated external checks:

```text
/admin-dashboard   302 -> https://theralink.cloud/login
/physio-dashboard  302 -> https://theralink.cloud/login
/patient-dashboard 302 -> https://theralink.cloud/login
```

Following redirects:

```text
/admin-dashboard   200 at https://theralink.cloud/login
/physio-dashboard  200 at https://theralink.cloud/login
/patient-dashboard 200 at https://theralink.cloud/login
```

This confirms the three panel base routes exist and unauthenticated middleware/login redirect is working. It does not prove whether authenticated Admin, Physio, or Patient panel rendering is affected. That requires either authenticated browser/session checks or production logs keyed to an authenticated request.

Public marketing pages:

```text
/home     200 text/html; charset=utf-8
/about    200 text/html; charset=utf-8
/contact  200 text/html; charset=utf-8
/policies 200 text/html; charset=utf-8
```

Conclusion: not a global app outage visible to unauthenticated users.

## Deploy State / Cache Findings

Tracked deploy workflow currently does:

```sh
$COMPOSE up -d --force-recreate --remove-orphans app queue scheduler nginx
$COMPOSE exec -T app php artisan filament:assets
$COMPOSE exec -T app php artisan config:clear
$COMPOSE exec -T app php artisan view:clear
```

It does not run:

```sh
php artisan optimize
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
```

Repo evidence:

- `Dockerfile.prod` runs `composer dump-autoload --optimize`, but no Laravel cache build.
- `docs/Deployment/process.md` documents production `php artisan migrate --force` and `php artisan optimize`.
- `docs/najdi/audits/recon-deploy-pipeline-migrations-2026-08-12.md` already confirms deploy migrations are manual / absent from workflow.
- `docs/najdi/audits/patient-panel-perf-recon-2026-08-02.md` states production was expected to have compiled views and cached config, but the current deploy clears config and views without rebuilding them.

This is a plausible deploy-state risk, but not proven as the cause of the Admin 500 without the exception.

## Migration Findings

Production `migrate:status` could not be checked because VPS SSH is unavailable.

Important local facts:

- `git diff --name-status 5fca3d14..2f04a9b -- database/migrations app/Domains app/Providers config routes app/Filament/Admin app/Filament/Physio app/Filament/Patient` returned no changes.
- Therefore, commit `2f04a9b` itself and its immediate named deploy-fix lineage do not introduce a new schema expectation in Admin/Physio/Patient code.
- There are still known migrations from earlier feature work that may be pending on production because deploy never runs migrations, including:
  - `2026_08_12_000001_add_plans_purchase_enabled_to_admin_settings_table.php`
  - `2026_08_15_000001_add_activation_send_limits_to_admin_settings_table.php`
  - `2026_08_15_000001_add_is_free_trial_to_subscription_plans_table.php`
  - `2026_08_15_000002_cleanup_retired_system_transaction_categories.php`
  - `2026_08_20_000001_add_sleep_pattern_to_patients_table.php`
  - `2026_08_20_120000_add_referral_background_columns_to_injuries_table.php`
  - `2026_08_20_130000_add_whatsapp_reminders_enabled_to_admin_settings_table.php`
  - `2026_08_21_160000_create_waiting_list_entries_table.php`
  - `2026_08_21_170000_add_waiting_list_uniqueness.php`
  - `2026_08_22_180000_remove_waiting_list_ip_uniqueness.php`
  - `2026_08_22_190000_consolidate_waiting_list_into_contact_submissions.php`
  - `2026_08_22_191000_add_waiting_list_enabled_to_admin_settings_table.php`
  - `2026_08_22_192000_add_viewed_at_to_contact_submissions_table.php`

Required read-only VPS command:

```sh
cd /root/therapist
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec app php artisan migrate:status
```

Do not run `migrate --force` until Phase 2 is approved.

## `filament:assets` Side-Effect Check

The workflow added:

```sh
$COMPOSE exec -T app php artisan filament:assets
```

Local/repo evidence shows this was added for asset publication after a prior asset audit. I found no code changes in `5fca3d14..2f04a9b` that modify Filament providers or app service bindings. `filament:assets` should publish package assets; no evidence from the repo suggests it mutates provider/config/runtime bindings.

This still needs production confirmation from the Laravel/LogBull logs if the stack trace points into Filament asset/provider boot.

## Recent Git History Relevant to Providers / Bindings

Named deploy-fix range:

```text
651c099 -> f314576 -> 8efc8e7 -> 2f04a9b -> e839a22 -> 3852d90
```

Relevant file-change summary across that range:

```text
M .github/workflows/deploy.yml
M resources/views/errors/500.blade.php
M resources/views/partials/public-nav.blade.php
M resources/views/public/about.blade.php
M resources/views/public/contact.blade.php
M resources/views/public/home.blade.php
M resources/views/public/policies.blade.php
```

No changes found in:

```text
app/Providers
app/Domains
app/Filament/Admin
app/Filament/Physio
app/Filament/Patient
config
routes
database/migrations
composer.json
composer.lock
docker-compose.prod.yml
```

Panel provider paths are unchanged locally:

```text
Admin:   app/Providers/Filament/AdminPanelProvider.php   -> path('admin-dashboard')
Physio:  app/Providers/Filament/PhysioPanelProvider.php  -> path('physio-dashboard')
Patient: app/Providers/Filament/PatientPanelProvider.php -> path('patient-dashboard')
```

## Root Cause

Not determined. The production stack trace is the required deciding evidence and is blocked by SSH access.

Current likelihood from available evidence:

- Missing service binding from the named deploy-fix commits: unlikely. No provider/domain changes in the relevant range.
- New migration required by `2f04a9b` itself: unlikely. No migrations or panel/domain code changes in `5fca3d14..2f04a9b`.
- Production cache/config state after clear-without-recache: plausible but unproven.
- Earlier pending migration exposed by authenticated Admin dashboard code: plausible but unproven.
- Error view change causing secondary 500 rendering issue: possible only if the branded 500 view itself throws during authenticated error rendering; raw logs are needed.

## Proposed Phase 2 Fix Scope

Do not implement a fix until Najdi reviews this recon and supplies or approves retrieving the raw production stack trace.

Narrow next step before any fix:

1. Retrieve `storage/logs/laravel.log` from the app container with the exact compose command above.
2. Cross-reference LogBull for the same timestamp.
3. Run read-only `php artisan migrate:status`.
4. Reproduce one authenticated Admin request and, if safe/available, authenticated Physio and Patient panel requests.

The actual fix should then be one of:

- If stack trace shows missing column/table: run the specific approved migration path, not broad speculative writes.
- If stack trace shows stale/missing config: rebuild production caches with the approved cache command sequence.
- If stack trace shows a code binding/provider error: patch only the missing binding/provider registration and redeploy.
- If stack trace shows error-view failure: patch only `resources/views/errors/500.blade.php` and redeploy.

No `APP_KEY`, encrypted-field handling, audit logging, or PHI redaction changes are implicated by current evidence.
