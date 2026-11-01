# Design system warning list

Phase 0 record of every current violation under `resources/js/spa/pages` and `resources/js/spa/shells`. The test fails when this file and the code disagree. It does not fail because these lines exist. Phases 5–7 empty the list, one portal at a time.

Rules: a raw `<button>`, `<input>`, `<select>`, or `<textarea>`; a `fi-btn` or `tm-btn` class; `className` passed to a design-system component.

Scanner: `tests/Unit/Architecture/DesignSystemContractGuardTest.php`. Plan: `6-design-system-plan.md`.

Count: 26

## `resources/js/spa/pages/_dev/ComponentsShowcase.tsx`

- L427 class tm-btn
- L427 raw <button>
- L431 class tm-btn
- L431 raw <button>
- L435 class tm-btn
- L435 raw <button>
- L438 class tm-btn
- L438 raw <button>
- L441 class tm-btn
- L441 raw <button>
- L515 class tm-btn
- L515 raw <button>
- L518 class tm-btn
- L518 raw <button>
- L529 class tm-btn
- L529 raw <button>
- L553 raw <button>
- L566 raw <textarea>
- L680 raw <button>
## `resources/js/spa/shells/PhysioShell.tsx`

- L86 raw <button>
## `resources/js/spa/shells/shared/AccountMenu.tsx`

- L24 raw <button>
- L31 raw <button>
## `resources/js/spa/shells/shared/LogoutForm.tsx`

- L11 raw <input>
## `resources/js/spa/shells/shared/PanelPageSearch.tsx`

- L106 raw <input>
- L137 raw <button>
## `resources/js/spa/shells/shared/SidebarAccountFooter.tsx`

- L34 raw <button>
