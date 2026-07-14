#!/bin/sh
set -e

# The app container runs PHP-FPM only (no HTTP listener on localhost).
# /up is served by nginx → app:9000; probe the same route via the nginx service.
curl -fsS http://nginx/up > /dev/null
