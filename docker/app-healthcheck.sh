#!/bin/sh
set -e

# The app container runs PHP-FPM only (no HTTP listener on localhost).
# /up is served by nginx → app:9000; probe via nginx or APP_HEALTHCHECK_URL (local host-network nginx).
url="${APP_HEALTHCHECK_URL:-http://nginx/up}"
curl -fsS "$url" > /dev/null
