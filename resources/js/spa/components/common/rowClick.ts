import type { MouseEvent } from 'react';

/** The controls inside a clickable row that keep their own action. */
const CONTROLS = 'a, button, input, select, textarea, label, [role="button"]';

/**
 * Whether a click on a clickable table row should open its record (DataTable `onRowClick`, RecordTableRow `onOpen`).
 * Not on one of the row's own controls, and only inside the row: React bubbles clicks from portals (a row's action
 * menu, a dialog it opens) up to the row.
 */
export function opensRow(event: MouseEvent<HTMLElement>): boolean {
  const target = event.target;
  return target instanceof Element && event.currentTarget.contains(target) && target.closest(CONTROLS) === null;
}
