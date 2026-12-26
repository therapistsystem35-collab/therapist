/**
 * Design tokens as literal values, for the Chromium header/footer templates (their own tiny
 * document: no stylesheet, no CSS variables). Generated at build time from styles/*.css by
 * scripts/tokens-export.mjs into resources/js/generated/tokens.json.
 */
interface TokenFile {
  base: Record<string, string>;
  font: { sans: string };
}

const files = import.meta.glob<TokenFile>('../generated/tokens.json', { eager: true, import: 'default' });

export function printToken(name: string): string {
  const file = Object.values(files)[0];
  if (file === undefined) {
    throw new Error('resources/js/generated/tokens.json is missing. Run npm run tokens:build (part of npm run build).');
  }

  return file.base[name] ?? '';
}

export function printFont(): string {
  return Object.values(files)[0]?.font.sans ?? 'sans-serif';
}
