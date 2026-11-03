# Asset build image (docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md, S3):
# Node for Vite plus a PHP CLI, because `npm run build` runs `php artisan i18n:export`
# first (lang/*.php is the only translation source; React reads the generated JSON).
#
# Used by the `vite-build` service in docker-compose.local.yml, which mounts the repo.
# Dockerfile.prod builds its `frontend` stage the same way.

FROM node:22-bookworm-slim AS node

FROM php:8.4-cli-bookworm

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && node --version && npm --version

WORKDIR /var/www/html
