# Lighthouse lab baseline (P9-02)

Lab scores for TheraLink’s five hot routes. Re-run with `scripts/run-lighthouse-baseline.sh` and store dated JSON under `lighthouse/YYYY-MM-DD/`.

## Hot routes

| Key | Path | Auth |
|-----|------|------|
| `marketing-home` | `/en/home` | none |
| `login` | `/login` | guest |
| `physio-patients` | `/physio-dashboard/patients` | physio session cookie |
| `physio-case-detail` | `/physio-dashboard/patients/case/{encryptedId}` | physio + `CASE_DETAIL_PATH` |
| `physio-analysis` | `/physio-dashboard/analysis` | physio session cookie |

## How to capture

```bash
# Against local Sail / php artisan serve
BASE_URL=http://127.0.0.1:8000 ./scripts/run-lighthouse-baseline.sh

# Against staging (set AUTH_COOKIE from a logged-in physio browser session)
BASE_URL=https://staging.example.com \
AUTH_COOKIE='laravel_session=…; XSRF-TOKEN=…' \
CASE_DETAIL_PATH='/physio-dashboard/patients/case/…' \
  ./scripts/run-lighthouse-baseline.sh
```

CI: `.github/workflows/lighthouse.yml` (`workflow_dispatch` only — not PR-blocking until staging secrets exist).

## Target budgets (lab, mobile preset)

| Metric | Good | Needs work |
|--------|------|------------|
| Performance category | ≥ 70 | < 50 |
| LCP | ≤ 2.5 s | > 4 s |
| CLS | ≤ 0.10 | > 0.25 |
| TBT | ≤ 300 ms | > 600 ms |

Panel routes will score lower than marketing pages (Filament + Livewire). Track **deltas** between runs more than absolute scores.

## Baseline runs

| Date | Env | Notes |
|------|-----|-------|
| _(pending)_ | — | First capture: run the script above and paste the summary table here. |

### Template for a completed run

| Route | Perf | A11y | BP | SEO | LCP | CLS | TBT |
|-------|-----:|-----:|---:|----:|----:|----:|----:|
| marketing-home | | | | | | | |
| login | | | | | | | |
| physio-patients | | | | | | | |
| physio-case-detail | | | | | | | |
| physio-analysis | | | | | | | |

## Top opportunities to watch

After each run, skim Lighthouse “Opportunities” / “Diagnostics” for:

1. Render-blocking CSS (panel chrome + `form-modal.css`)
2. Unused CSS/JS on first paint
3. Layout shift from late fonts / `#tl-css-gate`
4. Long main-thread tasks on Analysis (Chart.js) and calendar (FullCalendar)

Fix the top 1–2 issues in a dedicated PR; re-run and append a before/after row.
