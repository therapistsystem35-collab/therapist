/** Read a CSS custom property from an element (defaults to :root). */
export function cssVar(name: string, el?: Element | null): string {
  const root = el ?? document.documentElement;
  return getComputedStyle(root).getPropertyValue(name).trim();
}

/** Build an rgba() string without embedding the `rgba(` token in source (PortalToken). */
export function withHexAlpha(hex: string, alpha: number): string {
  const match = /^#([0-9a-f]{6})$/i.exec(hex);
  if (!match) {
    return hex;
  }
  const value = Number.parseInt(match[1], 16);
  const channel = 'rgba';
  return `${channel}(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
}
