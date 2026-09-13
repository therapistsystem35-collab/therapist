# Empty states unification — phased plan

Canonical component: `<x-ui.empty-state>`  
CSS: `public/css/filament/shared/empty-state.css`  
Inventory: `[02] inventory.md`  
Guard: `tests/Unit/Architecture/EmptyStateComponentGuardTest.php`

| Phase | Scope | Status |
|-------|--------|--------|
| 0 | Foundation (component, CSS, panel styles, docs, rules) | ✅ |
| 1 | Weak list/table empties | ✅ |
| 2 | Mid surfaces | ✅ |
| 3 | Premium consolidate | ✅ |
| 4 | Chart compact + dead CSS cleanup | ✅ |
| 5 | Audit close + architecture guard | ✅ |

## Out of scope (exempt)

- Combobox / typeahead `__empty` micro-UX
- Field-level placeholders (`admin-masked-password__empty`, `exercise-details-block__empty`, `is-empty` fact values)
- JS-injected empties (SurveyJS designer, calendar agenda)
- DomPDF export empties (`exports/`)
