# PHP 8.4.27 security patch (local → staging → prod)

> **Progress rule:** When a step is finished and verified, mark it ✅ beside that step’s title. Do not mark a step until you have checked it. Do not start the next step until the current one is done.

**Why:** Critical unauthenticated RCE fixes — CVE-2026-109618, CVE-2026-109619 (“php2shell”).  
**Target:** PHP **≥ 8.4.27** (same minor; not a jump to 8.5).  
**How we run PHP:** Docker `FROM php:8.4-fpm-bookworm` in `Dockerfile` / `Dockerfile.prod`.  
**App impact:** Same-minor security/bugfix release — TheraLink features should not need code changes.  
**Related:** [PHP 8.4.27 announcement](https://www.php.net/releases/8_4_27.php) · CISA alert · optional later: `session.upload_progress.enabled=0` for CVE-2026-115560.

**Environments**

| Env | Branch / path | Verify |
|-----|---------------|--------|
| Local | Docker compose on your machine | `docker exec … php -v` |
| Staging | `dev` → Deploy staging to VPS | `https://staging.theralink.cloud` + `php -v` in staging app container |
| Production | `main` → Deploy to VPS | `https://theralink.cloud` + `php -v` in prod app container |

---

## Checklist

### 1. Confirm Docker Hub base image is 8.4.27+ ✅

```bash
docker pull php:8.4-fpm-bookworm
docker run --rm php:8.4-fpm-bookworm php -v
```

Expect **PHP 8.4.27** (or newer 8.4.x).  
If still &lt; 8.4.27, wait for the official tag to update — do not proceed.

### 2. Local — rebuild with a fresh base ✅

Rebuild the app image so the `FROM php:8.4-fpm-bookworm` layer is not stale (use `--pull` and, if needed, `--no-cache`).

### 3. Local — recreate PHP workers ✅

Recreate **app / queue / scheduler / reverb** (no `-v` — do not wipe volumes).

### 4. Local — verify `php -v` ✅

In the app container: expect **≥ 8.4.27**.

### 5. Local — smoke test ✅

Login · Livewire save · file upload · PDF export · one queue job.

### 6. Staging — trigger rebuild that pulls the new base ✅ (`pull: true` on `dev`; play merged into `dev` — watch Actions)

Push to `dev` (or manually run **Deploy staging to VPS**). Ensure the GHCR build does not reuse a stale PHP base layer (`--pull` / no-cache on the PHP stage if cache kept 8.4.26).

### 7. Staging — wait for green CI + deploy ✅

Green **tests** on `dev`, then **Deploy staging to VPS** completed.

### 8. Staging — verify `php -v` ✅

Staging app container reports **≥ 8.4.27**.

### 9. Staging — smoke test ✅

Same checks on https://staging.theralink.cloud.

### 10. Production — promote

PR / merge `dev` → `main` (same release path as usual). See [`staging-to-production.md`](./staging-to-production.md).

### 11. Production — wait for green CI + deploy

Green **tests** on `main`, then **Deploy to VPS** completed.

### 12. Production — verify `php -v`

Prod app container reports **≥ 8.4.27**.

### 13. Production — smoke test

Same checks on live.

### 14. Optional — session upload progress mitigation

Set `session.upload_progress.enabled=0` in PHP ini for local / staging / prod images, recreate PHP workers. Addresses CVE-2026-115560 until a later PHP release; TheraLink does not use PHP session upload progress (UI “upload progress” is Livewire/Alpine).

### 15. Done

Local + staging + prod all report **≥ 8.4.27**.

---

## Notes

- Do **not** upgrade the major/minor to PHP 8.5 for this patch — stay on **8.4.27+**.
- Composer `^8.2` remains valid; runtime must be the patched 8.4 patch level.
- Standard deploys do **not** wipe DB/Redis volumes; do not use `down -v` for this work.
- Official longer staging/prod guides: [`staging steps.md`](./staging%20steps.md), [`staging-to-production.md`](./staging-to-production.md).
