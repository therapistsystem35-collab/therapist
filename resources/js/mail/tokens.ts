/**
 * Design tokens as literal values for mail (clients have no CSS variables). Generated at build
 * time from styles/*.css by scripts/tokens-export.mjs into resources/js/generated/tokens.json;
 * the glob keeps typecheck working before the first build.
 */
export type MailPortal = 'admin' | 'physio' | 'patient' | 'public' | 'site';

interface TokenFile {
  base: Record<string, string>;
  font: { sans: string; radius: string };
  portals: Record<MailPortal, Record<string, string>>;
}

const files = import.meta.glob<TokenFile>('../generated/tokens.json', { eager: true, import: 'default' });

function tokenFile(): TokenFile {
  const file = Object.values(files)[0];
  if (file === undefined) {
    throw new Error('resources/js/generated/tokens.json is missing. Run npm run tokens:build (part of npm run build).');
  }

  return file;
}

export interface MailTokens {
  background: string;
  foreground: string;
  card: string;
  muted: string;
  mutedForeground: string;
  border: string;
  primary: string;
  primaryForeground: string;
  accent: string;
  success: string;
  destructive: string;
  surface: string;
  fontFamily: string;
  radius: string;
}

/** The resolved palette for one portal's mail (the brand color differs per portal). */
export function mailTokens(portal: MailPortal = 'site'): MailTokens {
  const file = tokenFile();
  const values = file.portals[portal];
  const pick = (name: string): string => values[name] ?? file.base[name] ?? '';

  return {
    background: pick('background'),
    foreground: pick('foreground'),
    card: pick('card'),
    muted: pick('muted'),
    mutedForeground: pick('muted-foreground'),
    border: pick('border'),
    primary: pick('primary'),
    primaryForeground: pick('primary-foreground'),
    accent: values['site-accent'] ?? pick('success'),
    success: pick('success'),
    destructive: pick('destructive'),
    surface: values['site-surface'] ?? pick('muted'),
    fontFamily: file.font.sans,
    radius: '12px',
  };
}
