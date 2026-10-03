# TheraLink E2E

Browser journeys for the live UI (Filament + Livewire 3 + Alpine + custom Blade).  
This folder is the source of truth for **how we introduce E2E without breaking the existing Pest suite**.

| Doc | Purpose |
|-----|---------|
| [`[01] phased-e2e-plan.md`](./[01]%20phased-e2e-plan.md) | Tooling, isolation rules, phases, exit criteria |
| [`[02] conventions.md`](./[02]%20conventions.md) | Selectors, helpers, what E2E must / must not test |
| [`[03] coverage-map.md`](./[03]%20coverage-map.md) | Journeys vs existing Feature tests vs phase |
| [`[04] physio-list-manual-checklist.md`](./[04]%20physio-list-manual-checklist.md) | Manual QA: physio lists + template designer, admin live users & AI usage |

**Current status:** Phases 0–10 complete — Browser E2E on PR after Feature (`tests.yml` `e2e` job), Playwright cache, 375px login/case smokes. Shards deferred until suite &gt; ~10m.

**Existing automated tests (do not replace):** Pest Unit + Feature (`tests/Unit`, `tests/Feature`). CI runs them as parallel jobs (`Unit (parallel)` / `Feature (parallel)`) in `.github/workflows/tests.yml` — Browser/Playwright is not in CI yet.
