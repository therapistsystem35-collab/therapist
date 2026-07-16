# syntax=docker/dockerfile:1
#
# Private LogBull runtime for Fly.io (thera-link-logbull).
# Embeds its own Postgres/Valkey/OpenSearch — keep this on a separate app
# from thera-link so it does not compete with web/worker machines.

FROM logbull/logbull:latest

COPY start-wrapper.sh /app/start-wrapper.sh
RUN chmod +x /app/start-wrapper.sh

ENTRYPOINT ["/app/start-wrapper.sh"]
