# Design system warning list

Phase 0 record of every current violation under `resources/js/spa/pages` and `resources/js/spa/shells`. The test fails when this file and the code disagree. It does not fail because these lines exist. Phases 5–7 empty the list, one portal at a time.

Rules: a raw `<button>`, `<input>`, `<select>`, or `<textarea>`; a `fi-btn` or `tm-btn` class; `className` passed to a design-system component.

Scanner: `tests/Unit/Architecture/DesignSystemContractGuardTest.php`. Plan: `6-design-system-plan.md`.

Count: 19

## `resources/js/spa/pages/_dev/ComponentsShowcase.tsx`

- L425 class tm-btn
- L425 raw <button>
- L429 class tm-btn
- L429 raw <button>
- L433 class tm-btn
- L433 raw <button>
- L436 class tm-btn
- L436 raw <button>
- L439 class tm-btn
- L439 raw <button>
- L513 class tm-btn
- L513 raw <button>
- L516 class tm-btn
- L516 raw <button>
- L527 class tm-btn
- L527 raw <button>
- L551 raw <button>
- L564 raw <textarea>
- L678 raw <button>
