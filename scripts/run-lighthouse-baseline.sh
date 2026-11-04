#!/usr/bin/env bash
# P9-02 — Capture Lighthouse lab scores for the five hot routes.
#
# Usage:
#   BASE_URL=https://staging.example.com AUTH_COOKIE='filament_session=...' \
#     ./scripts/run-lighthouse-baseline.sh
#
# Public routes (login, home) need no cookie. Panel routes need a physio session cookie.
# Writes JSON + markdown summary under docs/[01] Checkpoints/performance audit/lighthouse/.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT_DIR="${ROOT}/docs/[01] Checkpoints/performance audit/lighthouse"
BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
DATE_STAMP="$(date -u +%Y-%m-%d)"
RUN_DIR="${OUT_DIR}/${DATE_STAMP}"

mkdir -p "${RUN_DIR}"

if ! command -v npx >/dev/null 2>&1; then
  echo "npx is required (Node.js)." >&2
  exit 1
fi

declare -a ROUTES=(
  "marketing-home|/en/home|"
  "login|/login|"
  "physio-patients|/physio-dashboard/patients|${AUTH_COOKIE:-}"
  "physio-analysis|/physio-dashboard/analysis|${AUTH_COOKIE:-}"
)

# Case detail needs a real encrypted id — set CASE_DETAIL_PATH to override.
if [[ -n "${CASE_DETAIL_PATH:-}" ]]; then
  ROUTES+=("physio-case-detail|${CASE_DETAIL_PATH}|${AUTH_COOKIE:-}")
fi

SUMMARY="${RUN_DIR}/summary.md"
{
  echo "# Lighthouse lab run — ${DATE_STAMP}"
  echo
  echo "- Base URL: \`${BASE_URL}\`"
  echo "- Tool: \`lighthouse\` via npx (mobile preset)"
  echo
  echo "| Route | Performance | Accessibility | Best practices | SEO | LCP (ms) | CLS | TBT (ms) |"
  echo "|-------|------------:|--------------:|---------------:|----:|---------:|----:|---------:|"
} > "${SUMMARY}"

for entry in "${ROUTES[@]}"; do
  IFS='|' read -r name path cookie <<< "${entry}"
  url="${BASE_URL}${path}"
  out_json="${RUN_DIR}/${name}.json"
  echo "Running Lighthouse for ${name} → ${url}"

  EXTRA_HEADERS=()
  if [[ -n "${cookie}" ]]; then
    EXTRA_HEADERS=(--extra-headers "{\"Cookie\":\"${cookie}\"}")
  fi

  npx --yes lighthouse@12 "${url}" \
    --quiet \
    --chrome-flags="--headless --no-sandbox" \
    --only-categories=performance,accessibility,best-practices,seo \
    --output=json \
    --output-path="${out_json}" \
    "${EXTRA_HEADERS[@]+"${EXTRA_HEADERS[@]}"}" || true

  if [[ ! -f "${out_json}" ]]; then
    echo "| ${name} | — | — | — | — | — | — | — |" >> "${SUMMARY}"
    continue
  fi

  node -e "
    const fs = require('fs');
    const r = JSON.parse(fs.readFileSync(process.argv[1], 'utf8'));
    const cats = r.categories || {};
    const audits = r.audits || {};
    const score = (k) => cats[k]?.score == null ? '—' : Math.round(cats[k].score * 100);
    const ms = (k) => audits[k]?.numericValue == null ? '—' : Math.round(audits[k].numericValue);
    const cls = audits['cumulative-layout-shift']?.numericValue;
    const clsStr = cls == null ? '—' : Number(cls).toFixed(3);
    console.log('| ${name} | ' + score('performance') + ' | ' + score('accessibility') + ' | ' + score('best-practices') + ' | ' + score('seo') + ' | ' + ms('largest-contentful-paint') + ' | ' + clsStr + ' | ' + ms('total-blocking-time') + ' |');
  " "${out_json}" >> "${SUMMARY}"
done

echo
echo "Wrote ${SUMMARY}"
echo "Paste notable before/after into lighthouse-baseline.md after reviewing."
