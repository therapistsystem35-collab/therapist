/**
 * PHP number_format($n) parity: thousands separator ",", no decimals.
 */
export function formatNumber(value: number): string {
  return Math.round(value).toLocaleString('en-US');
}
