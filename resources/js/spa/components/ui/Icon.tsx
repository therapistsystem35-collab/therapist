import type { SVGProps } from 'react';
import { UI_ICON_DEFAULT_PATH, UI_ICON_PATHS } from './iconPaths';

/**
 * Icon — React port of resources/views/components/ui/icon.blade.php (<x-ui.icon name="…">).
 * Own path set (46 names, see iconPaths.ts — generated from the Blade). Unknown names fall back to "bell",
 * like the Blade `default` arm. 1em × 1em, stroke 1.5, aria-hidden; extra props land on the <svg>.
 *
 * For Heroicons used directly in Blade (<x-heroicon-o-*>), import from '@heroicons/react/24/outline'
 * (or '/24/solid' for <x-heroicon-s-*>) and keep the same `className` (size-4, size-5, …).
 */
export interface IconProps extends SVGProps<SVGSVGElement> {
  name?: string;
}

export function Icon({ name = 'bell', ...rest }: IconProps) {
  const path = UI_ICON_PATHS[name] ?? UI_ICON_DEFAULT_PATH;

  return (
    <svg viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true" {...rest}>
      <path d={path} strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
