# 2.6 Queue container fix (patch, pre-approved)

## Cause
Before the 16:29 reboot `myproject-queue-1` crash-looped (256+ restarts, exit 127): `bash: docker/queue-workers.sh: No such file or directory`.
The file exists in the checkout. The container runs `bash docker/queue-workers.sh` with the checkout bind-mounted at `/var/www/html`, and the mount source is `\\wsl.localhost\Ubuntu\home\user\myproject`. After a Windows reboot Docker Desktop starts the container before that WSL share is ready, so the mount is empty and the command fails at once. `restart: unless-stopped` then retried every second or so.
The entrypoint (`docker/entrypoint.sh`) is baked into the image and the script it would wait for is on the same mount, so the wait has to live in the compose `command`, not in a file on the mount.

## Fix
One file: `docker-compose.yml`, service `queue`. `command` is now an inline bash loop:
- waits until `docker/queue-workers.sh` and `artisan` exist, 2 s apart, at most 120 tries (4 min, override with `QUEUE_WAIT_TRIES`);
- logs `queue: waiting for docker/queue-workers.sh (bind mount not ready), try N` every 5th try;
- on timeout logs `queue: docker/queue-workers.sh still missing after N tries; exiting ...` and exits 1, so the existing restart policy retries (a restart re-resolves the mount);
- when the file appears, `exec bash docker/queue-workers.sh` (same process tree as before, signals still reach the script).
No image rebuild. `docker-compose.local.yml` does not override `command`, so it applies to local and production. `$$` is compose escaping for `$`.
Limit: if Docker Desktop kept a permanently stale mount for the life of the container, only a recreate fixes it. After the timeout the container exits and a restart re-mounts, which is the best compose can do. If it still loops, `docker compose up -d --force-recreate queue`.

## Proof
Throwaway containers from `therapist-system-app:latest`, names `r3-queue-throwaway-*`, `--network none` (cannot reach Postgres or Redis at all), `DB_DATABASE=therapist_testing_queue`, `REDIS_HOST=127.0.0.1`, no env file, `--rm`. The command text was extracted from the patched YAML (`$$` to `$`). `myproject-*` containers were not stopped or restarted. Nothing was started with the dev DB; the main checkout was not mounted.

| Case | Result |
|---|---|
| 1a. Empty mount, `QUEUE_WAIT_TRIES=3` | Logged "waiting ... try 1", then "still missing after 4 tries", exit 1 after about 7 s |
| 1b. Empty mount, files created 8 s later | Logged "waiting ... try 1", then ran the script as soon as it appeared (dummy script printed `DB_DATABASE=therapist_testing_queue`), exit 0 |
| 2. Real `docker/queue-workers.sh` copy plus a stub `artisan` (prints its args and `DB_DATABASE`, no connections), guard that aborts unless `DB_DATABASE` matches `therapist_testing*` | All five workers launched with the right queues (`default`, `exports`, `whatsapp-otp`, `whatsapp` x2), each saw `DB_DATABASE=therapist_testing_queue` |

I used a stub `artisan` for case 2 on purpose: a real worker against the checkout could not be proven isolated, and the point is that the wrapper hands over to the real script. Two earlier attempts mounted the main checkout read-only (entrypoint chown/chmod errors, nothing written); they were dropped. All throwaway containers are gone (`docker ps -a --filter name=r3-queue` is empty).

## Apply
Patch: `/home/user/playwright-verify/locks/overnight/queue-fix.patch` (list in `queue-fix.files`), made in worktree `.worktrees/queue-fix` (base HEAD `0f9f58ceb`; `docker-compose.yml` has no other local change).
1. `git apply /home/user/playwright-verify/locks/overnight/queue-fix.patch`
2. `docker compose -f docker-compose.yml -f docker-compose.local.yml up -d queue` (recreates only the queue container with the new command; do it at a quiet moment, it restarts the workers).
3. Check `docker logs myproject-queue-1`: workers start; no "waiting" line when the mount is ready.
Revert: `git apply -R` the same patch.
Commit message suggestion: `fix(docker): queue waits for its bind-mounted worker script`.
