# TheraLink E2E

Browser journeys for the live UI (Filament + Livewire 3 + Alpine + custom Blade).  
This folder is the source of truth for **how we introduce E2E without breaking the existing Pest suite**.

| Doc | Purpose |
|-----|---------|
| [`[01] phased-e2e-plan.md`](./[01]%20phased-e2e-plan.md) | Tooling, isolation rules, phases, exit criteria |
| [`[02] conventions.md`](./[02]%20conventions.md) | Selectors, helpers, what E2E must / must not test |
| [`[03] coverage-map.md`](./[03]%20coverage-map.md) | Journeys vs existing Feature tests vs phase |

**Current status:** Phases 0–8 landed (`e2e-phase-0` … `e2e-phase-8`: auth → public → patient → physio clinical/calendar → physio library/finance → admin people/ops). Next: Phase 9 cross-panel.

**Existing automated tests (do not replace):** Pest Unit + Feature (`tests/Unit`, `tests/Feature`), CI job `./vendor/bin/pest --testsuite=Unit --testsuite=Feature` in `.github/workflows/tests.yml`.
