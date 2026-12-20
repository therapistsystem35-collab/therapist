/** Arabic-Indic and Persian digits as 0 to 9, so an Arabic keyboard can type a phone or a code. */
export function toAsciiDigits(value: string): string {
  return value.replace(/[٠-٩۰-۹]/g, (digit) => String(digit.charCodeAt(0) & 0xf));
}
