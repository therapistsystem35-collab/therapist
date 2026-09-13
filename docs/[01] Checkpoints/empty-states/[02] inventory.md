# Empty states inventory

Status: Phases 0–5 complete. Canonical: `<x-ui.empty-state>`.

| Pattern / class | Phase | Action |
|-----------------|-------|--------|
| Weak `*__empty` / `mh-empty-inline` / table cells | 1 | Migrated |
| Mid exercises / analytics / filter-empty / settings | 2 | Migrated |
| Premium leads / notif / dashboards / PAC / plans / etc. | 3 | Migrated |
| Chart wells (`analytics-chart-empty`, income charts) | 4 | Migrated (`size="compact"`) |
| Architecture guard | 5 | `EmptyStateComponentGuardTest` |

## Exempt (keep local)

| Pattern | Why |
|---------|-----|
| `*combobox__empty`, `*-picker__empty`, `__empty-option` | Typeahead micro-UX |
| Field-level `is-empty`, `exercise-details-block__empty`, `admin-masked-password__empty` | Placeholders, not list empties |
| JS-injected SurveyJS / calendar agenda empties | Outside Blade component tree |
| DomPDF `exports/` empties | Engine-exempt |
