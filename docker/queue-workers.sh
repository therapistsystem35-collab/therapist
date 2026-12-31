#!/usr/bin/env bash
#
# Runs eight `queue:work` processes in one container/machine:
#   - the existing 'default' queue on the standard 'redis' connection
#     (retry_after=90s, unchanged)
#   - 'exports' x2 on its own 'exports' connection (retry_after=2400s,
#     config/queue.php). Two workers, so one long therapist export never
#     holds every other PDF request behind it; each job claims its pending
#     request row and writes its own temp files, so they never collide.
#   - 'long': jobs whose $timeout is above 90s but that must not wait behind
#     an export (case brief, booking sweeps, notification fan out, monthly
#     report), retry_after=720s
#   - 'long-bulk' on the same 'long' connection: the admin exercise library
#     import, wipe and image backfill chunks. A worker of its own, so a batch
#     of many 600s chunks never sits in front of the 'long' jobs above.
#   - 'whatsapp-otp': login codes and lockout notices, with a worker of their
#     own so a reminder batch never sits in front of them
#   - 'whatsapp' x2: every other WhatsApp send (reminders, activation, login
#     ready, subscription expiry). Two workers, so a noon batch from many
#     therapists clears in a few minutes; the shared send budget
#     (config/whatsapp.php) caps the rate whatever the worker count.
#
# Two separate connections/processes are required because RedisQueue's
# retry_after is bound per connection instance, not per queue name — a
# single worker listening to both queue names via --queue=default,exports
# would apply one retry_after to both, which is either unsafely short for
# the multi-minute GenerateTherapistExportJob or unnecessarily long for the
# fast 'default' jobs.
#
# The WhatsApp jobs set their own $tries, which override --tries here.
#
# If any process exits (crash, or the hourly --max-time cycle), this
# script exits too, so Docker's/Fly's restart policy relaunches all workers
# together — matching how a single queue:work process already behaves today.

set -uo pipefail

php artisan queue:work redis --queue=default --sleep=3 --tries=3 --max-time=3600 &
default_pid=$!

php artisan queue:work exports --queue=exports --sleep=3 --tries=1 --max-time=3600 &
exports_a_pid=$!

php artisan queue:work exports --queue=exports --sleep=3 --tries=1 --max-time=3600 &
exports_b_pid=$!

php artisan queue:work long --queue=long --sleep=3 --tries=1 --max-time=3600 &
long_pid=$!

php artisan queue:work long --queue=long-bulk --sleep=3 --tries=1 --max-time=3600 &
long_bulk_pid=$!

php artisan queue:work redis --queue=whatsapp-otp --sleep=1 --tries=1 --max-time=3600 &
whatsapp_otp_pid=$!

php artisan queue:work redis --queue=whatsapp --sleep=3 --tries=3 --max-time=3600 &
whatsapp_a_pid=$!

php artisan queue:work redis --queue=whatsapp --sleep=3 --tries=3 --max-time=3600 &
whatsapp_b_pid=$!

pids=("$default_pid" "$exports_a_pid" "$exports_b_pid" "$long_pid" "$long_bulk_pid" "$whatsapp_otp_pid" "$whatsapp_a_pid" "$whatsapp_b_pid")

terminate() {
    kill -TERM "${pids[@]}" 2>/dev/null || true
    wait "${pids[@]}" 2>/dev/null || true
    exit 0
}
trap terminate TERM INT

wait -n "${pids[@]}"
exit_code=$?

kill -TERM "${pids[@]}" 2>/dev/null || true
wait "${pids[@]}" 2>/dev/null || true

exit "$exit_code"
