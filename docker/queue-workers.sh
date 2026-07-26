#!/usr/bin/env bash
#
# Runs two `queue:work` processes in one container/machine:
#   - the existing 'default' queue on the standard 'redis' connection
#     (retry_after=90s, unchanged)
#   - the new 'exports' queue on its own 'exports' connection
#     (retry_after=2400s, config/queue.php)
#
# Two separate connections/processes are required because RedisQueue's
# retry_after is bound per connection instance, not per queue name — a
# single worker listening to both queue names via --queue=default,exports
# would apply one retry_after to both, which is either unsafely short for
# the multi-minute GenerateTherapistExportJob or unnecessarily long for the
# fast 'default' jobs (OTP, WhatsApp, etc.).
#
# If either process exits (crash, or the hourly --max-time cycle), this
# script exits too, so Docker's/Fly's restart policy relaunches both workers
# together — matching how a single queue:work process already behaves today.

set -uo pipefail

php artisan queue:work redis --queue=default --sleep=3 --tries=3 --max-time=3600 &
default_pid=$!

php artisan queue:work exports --queue=exports --sleep=3 --tries=1 --max-time=3600 &
exports_pid=$!

terminate() {
    kill -TERM "$default_pid" "$exports_pid" 2>/dev/null || true
    wait "$default_pid" "$exports_pid" 2>/dev/null || true
    exit 0
}
trap terminate TERM INT

wait -n "$default_pid" "$exports_pid"
exit_code=$?

kill -TERM "$default_pid" "$exports_pid" 2>/dev/null || true
wait "$default_pid" "$exports_pid" 2>/dev/null || true

exit "$exit_code"
