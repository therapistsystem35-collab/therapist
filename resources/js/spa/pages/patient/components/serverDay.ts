/**
 * The API prints "Oct 1, 2026" (`M j, Y`); production printed the case page's session and header dates as `M d, Y`
 * ("Oct 01, 2026"). English zero-pads the day here; Arabic reprints from the ISO date instead.
 */
export function padServerDay(label: string): string {
  return label.replace(/^([A-Za-z]{3}) (\d),/, '$1 0$2,');
}
