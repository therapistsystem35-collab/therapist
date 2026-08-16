#!/usr/bin/env bash
# One-time WSL2 fix: clears stale docker-proxy/nginx holding localhost:8080, then starts the stack.
#
# Run from repo root:
#   sudo ./docker/fix-wsl-port-8080.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
  echo "Re-run with sudo: sudo $0"
  exit 1
fi

echo "Stopping orphaned Docker scope (stale port 8080 proxy)…"
systemctl stop 'docker-2c762ac47d5569427b0cf2e883a056ac3e785fbc88180e684fff7a0719bfba95.scope' 2>/dev/null || true

for port in 8080 6379 15432 9000; do
  for pid in $(pgrep -f "docker-proxy.*host-port ${port}" || true); do
    kill -9 "$pid" 2>/dev/null || true
  done
done

echo "Restarting Docker…"
if command -v snap >/dev/null 2>&1; then
  snap restart docker
else
  systemctl restart docker
fi

sleep 5

echo "Starting TheraLink stack on port 8080…"
docker rm -f theralink-8888 2>/dev/null || true

if ! docker image inspect logbull/logbull:latest >/dev/null 2>&1; then
  echo "Pulling logbull/logbull:latest (optional; skipped if offline)…"
  docker pull logbull/logbull:latest || echo "WARN: Could not pull LogBull — starting without it."
fi

profile_args=()
if docker image inspect logbull/logbull:latest >/dev/null 2>&1; then
  profile_args=(--profile observability)
fi

docker compose -f docker-compose.yml -f docker-compose.local.yml "${profile_args[@]}" up -d --remove-orphans --pull never

echo "Waiting for health…"
for _ in $(seq 1 30); do
  if curl -fsS -o /dev/null "http://127.0.0.1:8080/up"; then
    echo "OK: http://localhost:8080 is up (/up returned 200)."
    exit 0
  fi
  sleep 2
done

echo "WARN: /up did not return 200 yet. Check: docker compose -f docker-compose.yml -f docker-compose.local.yml ps"
exit 1
