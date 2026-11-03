# Node renderer service (docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md, S1):
# React pages, React Email and PDFs (headless Chromium). Internal network only.
#
# Local / CI: docker-compose.local.yml mounts the repo and runs the bundle that
# `npm run build` wrote to bootstrap/ssr/. Production builds the `renderer` stage
# of Dockerfile.prod instead, which bakes the bundle in.

FROM node:22-bookworm-slim

RUN apt-get update && apt-get install -y --no-install-recommends \
    chromium \
    fonts-noto-core \
    ca-certificates \
    && rm -rf /var/lib/apt/lists/*

ENV NODE_ENV=production \
    PUPPETEER_EXECUTABLE_PATH=/usr/bin/chromium \
    RENDERER_PORT=3100 \
    RENDERER_FONTS_DIR=/app/fonts

WORKDIR /app

COPY public/fonts/manrope ./fonts/manrope
COPY public/fonts/ibm-plex-sans-arabic ./fonts/ibm-plex-sans-arabic

USER node

EXPOSE 3100

CMD ["node", "bootstrap/ssr/renderer.mjs"]
