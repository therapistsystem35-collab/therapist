# Design system warning list

Phase 0 record of every current violation under `resources/js/spa/pages` and `resources/js/spa/shells`. The test fails when this file and the code disagree. It does not fail because these lines exist. Phases 5–7 empty the list, one portal at a time.

Rules: a raw `<button>`, `<input>`, `<select>`, or `<textarea>`; a `fi-btn` or `tm-btn` class; `className` passed to a design-system component.

Scanner: `tests/Unit/Architecture/DesignSystemContractGuardTest.php`. Plan: `6-design-system-plan.md`.

Count: 0

