import type { ReactElement, SVGProps } from 'react';
import { CalendarDaysIcon, HeartPulseIcon } from '@/components/common/icons';

/*
 * The production Patient shell draws Heroicons (outline, 24px, 1.5 stroke) through blade-heroicons, and its own
 * stroke-2 glyphs for the sidebar toggle and the breadcrumb chevron. The SPA's icon set is Lucide, which draws
 * them differently, so the shell inlines the exact paths. Sizes come from the CSS tokens, not from here.
 */

function Outline({ d, ...props }: { d: string } & SVGProps<SVGSVGElement>) {
  return (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.5} aria-hidden="true" {...props}>
      <path strokeLinecap="round" strokeLinejoin="round" d={d} />
    </svg>
  );
}

const HOME = 'm2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25';
const BELL = 'M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0';
const USER_CIRCLE = 'M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z';
const SIGN_OUT = 'M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9';
const GLOBE =
  'M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418';

const BY_NAME: Record<string, string> = {
  'heroicon-o-home': HOME,
  'heroicon-o-bell': BELL,
  'heroicon-o-user-circle': USER_CIRCLE,
};

/** The nav item's `heroicon-o-*` name from the shell payload; null for a name the Patient nav does not use. */
export function NavGlyph({ name }: { name: string | null }): ReactElement | null {
  if (name === 'heroicon-o-calendar-days') return <CalendarDaysIcon aria-hidden="true" />;
  if (name === 'heroicon-o-heart') {
    // Lucide draws the heart first, then the ECG trace over it.
    return (
      <HeartPulseIcon
        aria-hidden="true"
        className="stroke-destructive-foreground [&>path:first-child]:fill-destructive [&>path:first-child]:stroke-destructive motion-safe:animate-pshell-heartbeat"
      />
    );
  }
  const d = name === null ? undefined : BY_NAME[name];
  return d === undefined ? null : <Outline d={d} />;
}

export const SignOutGlyph = () => <Outline d={SIGN_OUT} />;
export const GlobeGlyph = () => <Outline d={GLOBE} />;

/** The sidebar toggle: a framed panel with the divider on the sidebar's side. */
export const PanelGlyph = () => (
  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <rect width="18" height="18" x="3" y="3" rx="2" />
    <path d="M9 3v18" />
  </svg>
);

export const ChevronGlyph = () => (
  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <path d="m9 18 6-6-6-6" />
  </svg>
);
